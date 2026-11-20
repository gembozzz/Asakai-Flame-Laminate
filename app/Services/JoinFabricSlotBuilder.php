<?php

namespace App\Services;

use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Support\JoinFabricScanType;
use App\Support\SchProdSliceType;
use Illuminate\Support\Collection;

class JoinFabricSlotBuilder
{
    /**
     * @return array{items: array<int, array<string, mixed>>, summary: array<string, int|float>, manual_history: array<int, array<string, mixed>>}
     */
    public function build(SchProdHeader $header): array
    {
        $slices = $header->slices()->orderBy('slice_order')->get();
        $slotNumbers = [];
        $urgentCounts = [];
        $urgentLabels = [];
        $regularNumber = 0;
        foreach ($slices->where('slice_type', SchProdSliceType::URGENT) as $slice) {
            $anchorKey = (string) $slice->anchor_product_uid.':'.(int) $slice->anchor_slot_no;
            $urgentCounts[$anchorKey] = 0;
        }
        foreach ($slices as $slice) {
            if ($slice->slice_type === SchProdSliceType::URGENT) {
                $anchorKey = (string) $slice->anchor_product_uid.':'.(int) $slice->anchor_slot_no;
                $urgentCounts[$anchorKey]++;
                $urgentLabels[$slice->getKey()] = $this->numberLabel(
                    $regularNumber,
                    $urgentCounts[$anchorKey],
                );

                continue;
            }

            $sliceRoll = max((int) $slice->roll, 0);
            $lastSlot = min(
                (int) $slice->slot_end,
                (int) $slice->slot_start + $sliceRoll - 1,
            );
            for ($slotNo = (int) $slice->slot_start; $slotNo <= $lastSlot; $slotNo++) {
                $slotNumbers[$slice->product_uid.':'.$slotNo] = ++$regularNumber;
            }
        }
        $slicesByProduct = $slices->groupBy('product_uid');
        $hasScheduleSlices = $slices->isNotEmpty();
        $allProducts = $header->products()
            ->where('row_type', 'product')
            ->with('urgentCreator')
            ->orderBy('no_urut')
            ->get()
            ->groupBy(fn ($product): string => (string) ($product->product_uid ?: 'row-'.$product->getKey()))
            ->map(function (Collection $rows): SchProd {
                $product = clone $rows->first();
                $rollValues = $rows->pluck('roll')->filter(fn ($roll): bool => $roll !== null);
                $product->setAttribute(
                    'roll',
                    $product->production_type === 'trial' && $rollValues->isEmpty()
                        ? null
                        : $rows->sum('roll'),
                );
                if ($product->production_type === 'trial') {
                    $meterValues = $rows->pluck('meter')->filter(fn ($meter): bool => $meter !== null);
                    $product->setAttribute('meter', $meterValues->isEmpty() ? null : $meterValues->sum());
                }

                return $product;
            })
            ->values();
        $products = $allProducts->where('production_type', 'regular')->values();
        $trialProducts = $allProducts->where('production_type', 'trial')->values();

        $items = [];
        $summary = [
            'product_count' => $allProducts->count(),
            'actual_roll' => 0,
            'target_roll' => 0,
            'actual_meter' => 0.0,
            'repair_roll' => 0,
            'trial_actual_roll' => 0,
            'trial_target_roll' => $trialProducts->sum(
                fn (SchProd $product): int => max((int) $product->roll, 1),
            ),
            'trial_actual_meter' => 0.0,
        ];
        $productUids = $allProducts->pluck('product_uid')->filter()->unique()->values();
        $manualScans = $productUids->isEmpty()
            ? collect()
            : JoinFabricScan::query()
                ->whereIn('product_uid', $productUids)
                ->where('scan_type', JoinFabricScanType::MANUAL)
                ->with(['user', 'canceledBy'])
                ->orderBy('scanned_at')
                ->orderBy('id')
                ->get();
        $manualHistory = $manualScans->map(fn (JoinFabricScan $scan): array => $this->manualEntryPayload($scan))->all();
        $manualScansByProduct = $manualScans->groupBy('product_uid');

        $headerIds = SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim($header->shift))])
            ->pluck('id');
        $repairs = JoinFabricScan::query()
            ->whereIn('repair_header_id', $headerIds)
            ->where('scan_type', JoinFabricScanType::REPAIR)
            ->whereNull('canceled_at')
            ->with('repairSource')
            ->orderBy('scanned_at')
            ->get();
        $repairSourceIds = $repairs
            ->pluck('repair_of_scan_id')
            ->filter()
            ->map(fn ($scanId): int => (int) $scanId)
            ->unique()
            ->flip();
        $repairsByProduct = [];
        $unattachedRepairs = collect();
        foreach ($repairs as $repair) {
            $matchingProduct = $products->first(
                fn (SchProd $product): bool => filled($repair->product_uid)
                    && $product->product_uid === $repair->product_uid,
            ) ?? $products->first(
                fn (SchProd $product): bool => $product->id_barang === $repair->id_barang,
            );

            if ($matchingProduct === null) {
                $unattachedRepairs->push($repair);

                continue;
            }

            $productKey = (string) ($matchingProduct->product_uid ?: 'row-'.$matchingProduct->getKey());
            $repairsByProduct[$productKey][] = $repair;
        }
        $attachedRepairIds = [];

        foreach ($products as $product) {
            $totalSlots = max((int) $product->roll, 0);
            $productSlices = $slicesByProduct->get($product->product_uid, collect());
            $scanQuery = JoinFabricScan::query()
                ->whereNull('canceled_at')
                ->where('scan_type', JoinFabricScanType::REGULAR)
                ->with(['user', 'warehouseFabric'])
                ->orderBy('slot_no');
            $scans = $product->product_uid
                ? $scanQuery->where('product_uid', $product->product_uid)->get()
                : $scanQuery->where('sch_prod_id', $product->getKey())->get();
            $scansBySlot = $scans->keyBy('slot_no');
            $actualRolls = $scansBySlot->count();
            $actualMeter = (float) $scansBySlot->sum(fn ($scan): float => (float) $scan->qty_fabric);
            $status = $totalSlots > 0 && $actualRolls >= $totalSlots ? 'Selesai' : 'Belum mulai';

            for ($slotNo = 1; $slotNo <= $totalSlots; $slotNo++) {
                $scan = $scansBySlot->get($slotNo);
                $snapshot = $scan?->product_snapshot ?? [];
                $slice = $productSlices->first(fn ($candidate): bool => (
                    (int) $candidate->slot_start <= $slotNo
                    && (int) $candidate->slot_end >= $slotNo
                ));
                $isUrgent = $slice?->slice_type === SchProdSliceType::URGENT;
                $items[] = [
                    'row_key' => ($product->product_uid ?: $product->getKey()).'_'.$slotNo,
                    '_display_order' => ! $hasScheduleSlices
                        ? 100000 + ((int) $product->no_urut * 100) + $slotNo
                        : ($slice === null
                            ? PHP_INT_MAX
                            : (int) $slice->slice_order
                                + ((int) $slotNo - (int) $slice->slot_start)
                                    / max((int) $slice->roll, 1)),
                    'id' => $product->getKey(),
                    'product_id' => $product->getKey(),
                    'product_uid' => $product->product_uid,
                    'no_urut' => $slotNumbers[$product->product_uid.':'.$slotNo] ?? $slotNo,
                    'is_urgent' => $isUrgent,
                    'urgent_label' => $isUrgent ? ($urgentLabels[$slice->getKey()] ?? null) : null,
                    'anchor_product_uid' => $isUrgent ? $slice->anchor_product_uid : null,
                    'anchor_slot_no' => $isUrgent ? $slice->anchor_slot_no : null,
                    'urgent_created_at' => $isUrgent ? $product->urgent_created_at?->format('d/m/Y H:i') : null,
                    'urgent_created_by' => $isUrgent ? $product->urgentCreator?->name : null,
                    'urgent_note' => $isUrgent ? $product->urgent_note : null,
                    'slot_no' => $slotNo,
                    'scan_id' => $scan?->getKey(),
                    'has_repair' => $scan !== null && isset($repairSourceIds[$scan->getKey()]),
                    'scan_type' => JoinFabricScanType::REGULAR,
                    'warehouse_fabric_id' => $scan?->warehouse_fabric_id,
                    'warehouse_auto_stock' => $scan?->warehouseFabric?->source === 'auto_scan',
                    'warehouse_auto_ref' => $scan?->warehouseFabric?->auto_ref,
                    'id_barang' => $snapshot['id_barang'] ?? $product->id_barang,
                    'customer' => $snapshot['customer'] ?? $product->customer,
                    'fabric_code' => $snapshot['fabric_code'] ?? $product->fabric_code,
                    'fabric' => $snapshot['fabric'] ?? $product->fabric,
                    'color' => $snapshot['color'] ?? $product->color,
                    'ft' => $snapshot['ft'] ?? $product->ft,
                    'foam' => $snapshot['foam'] ?? $product->foam,
                    'size_foam' => $snapshot['size_foam'] ?? $product->size_foam,
                    'scrim' => ($snapshot['tricot'] ?? null) ?: ($product->tricot ?? ''),
                    'wip_code' => $snapshot['wip_code'] ?? $product->wip_code,
                    'foam_code' => $snapshot['foam_code'] ?? $product->foam_code,
                    'scrim_code' => $snapshot['scrim_code'] ?? $product->scrim_code,
                    'scanned_at' => $scan?->scanned_at?->format('H:i:s'),
                    'lot_fabric' => $scan?->lot_fabric,
                    'qty_fabric' => $scan ? (float) $scan->qty_fabric : null,
                    'product_actual_roll' => $actualRolls,
                    'product_actual_meter' => round($actualMeter, 2),
                    'product_target_roll' => $totalSlots,
                    'status' => $status,
                    'filled' => $scan !== null,
                ];
            }

            $productKey = (string) ($product->product_uid ?: 'row-'.$product->getKey());
            $repairDisplayOrder = $productSlices->isEmpty()
                ? PHP_INT_MAX
                : (int) $productSlices->max('slice_order') + 0.9999;
            foreach ($repairsByProduct[$productKey] ?? [] as $index => $repair) {
                $items[] = [
                    ...$this->repairItem($repair, $product, $index + 1),
                    '_display_order' => $repairDisplayOrder,
                ];
                $attachedRepairIds[$repair->getKey()] = true;
            }

            $summary['actual_roll'] += $actualRolls;
            $summary['target_roll'] += $totalSlots;
            $summary['actual_meter'] += $actualMeter;
        }

        foreach ($trialProducts as $product) {
            $productKey = (string) ($product->product_uid ?: 'row-'.$product->getKey());
            $allEntries = $manualScansByProduct->get((string) $product->product_uid, collect());
            $activeEntries = $allEntries->whereNull('canceled_at')->values();
            $manualQty = (float) $activeEntries->sum('qty_fabric');
            $latestEntry = $activeEntries->sortByDesc('scanned_at')->first();
            $lots = $activeEntries->pluck('lot_fabric')->filter()->unique()->values();
            $items[] = [
                'row_key' => $productKey.'_trial',
                '_display_order' => $this->trialDisplayOrder(
                    $product,
                    $products,
                    $slicesByProduct,
                    $slices->max('slice_order') ?? 0,
                    $hasScheduleSlices,
                ),
                'id' => $product->getKey(),
                'product_id' => $product->getKey(),
                'product_uid' => $product->product_uid,
                'no_urut' => $product->no_urut,
                'is_trial' => true,
                'is_urgent' => false,
                'slot_no' => null,
                'scan_id' => null,
                'scan_type' => JoinFabricScanType::MANUAL,
                'warehouse_fabric_id' => null,
                'id_barang' => $product->id_barang,
                'customer' => $product->customer,
                'fabric_code' => $product->fabric_code,
                'fabric' => $product->fabric,
                'color' => $product->color,
                'ft' => $product->ft,
                'foam' => $product->foam,
                'size_foam' => $product->size_foam,
                'scrim' => $product->tricot,
                'wip_code' => $product->wip_code,
                'foam_code' => $product->foam_code,
                'scrim_code' => $product->scrim_code,
                'schedule_time' => substr((string) $product->start_time, 0, 5) ?: null,
                'schedule_meter' => $product->meter === null ? null : (float) $product->meter,
                'schedule_roll' => $product->roll === null ? null : (int) $product->roll,
                'scanned_at' => $latestEntry?->scanned_at?->format('H:i:s'),
                'lot_fabric' => $lots->implode(', '),
                'qty_fabric' => $activeEntries->isEmpty() ? null : round($manualQty, 2),
                'manual_entries' => $activeEntries
                    ->map(fn (JoinFabricScan $scan): array => $this->manualEntryPayload($scan))
                    ->all(),
                'manual_entry_count' => $activeEntries->count(),
                'manual_total_qty' => round($manualQty, 2),
                'product_actual_roll' => $activeEntries->count(),
                'product_actual_meter' => round($manualQty, 2),
                'product_target_roll' => max((int) $product->roll, 1),
                'status' => $activeEntries->isNotEmpty() ? 'Sudah diinput' : 'Belum diinput',
                'filled' => $activeEntries->isNotEmpty(),
            ];
            $summary['trial_actual_roll'] += $activeEntries->count();
            $summary['trial_actual_meter'] += $manualQty;
        }

        $orphanRepairNumbers = [];
        foreach ($unattachedRepairs as $repair) {
            if (isset($attachedRepairIds[$repair->getKey()])) {
                continue;
            }

            $repairGroup = (string) ($repair->product_uid ?: 'scan-'.$repair->getKey());
            $orphanRepairNumbers[$repairGroup] = ($orphanRepairNumbers[$repairGroup] ?? 0) + 1;
            $items[] = [
                ...$this->repairItem($repair, null, $orphanRepairNumbers[$repairGroup]),
                '_display_order' => PHP_INT_MAX,
            ];
        }
        usort($items, static fn (array $left, array $right): int => (
            $left['_display_order'] <=> $right['_display_order']
        ));
        foreach ($items as &$item) {
            unset($item['_display_order']);
        }
        unset($item);

        $summary['repair_roll'] = $repairs->count();
        $summary['actual_meter'] = round($summary['actual_meter'] + $summary['trial_actual_meter'], 2);
        $summary['trial_actual_meter'] = round($summary['trial_actual_meter'], 2);

        return [
            'items' => $items,
            'summary' => $summary,
            'manual_history' => $manualHistory,
        ];
    }

    private function trialDisplayOrder(
        SchProd $trial,
        Collection $regularProducts,
        Collection $slicesByProduct,
        int $lastSliceOrder,
        bool $hasScheduleSlices,
    ): float {
        if (! $hasScheduleSlices) {
            return 100000 + ((int) $trial->no_urut * 100);
        }

        $nextSliceOrder = $regularProducts
            ->filter(fn (SchProd $product): bool => (int) $product->no_urut > (int) $trial->no_urut)
            ->sortBy('no_urut')
            ->map(fn (SchProd $product) => $slicesByProduct->get($product->product_uid, collect())->min('slice_order'))
            ->filter(fn ($order): bool => $order !== null)
            ->first();

        if ($nextSliceOrder !== null) {
            return (int) $nextSliceOrder - 0.5 + ((int) $trial->no_urut / 1000000);
        }

        $previousSliceOrder = $regularProducts
            ->filter(fn (SchProd $product): bool => (int) $product->no_urut <= (int) $trial->no_urut)
            ->sortByDesc('no_urut')
            ->map(fn (SchProd $product) => $slicesByProduct->get($product->product_uid, collect())->max('slice_order'))
            ->filter(fn ($order): bool => $order !== null)
            ->first();

        return $previousSliceOrder === null
            ? $lastSliceOrder + 0.5 + ((int) $trial->no_urut / 1000000)
            : (int) $previousSliceOrder + 0.999 + ((int) $trial->no_urut / 1000000);
    }

    /**
     * @return array<string, mixed>
     */
    private function manualEntryPayload(JoinFabricScan $scan): array
    {
        $snapshot = $scan->product_snapshot ?? [];

        return [
            'id' => $scan->getKey(),
            'product_uid' => $scan->product_uid,
            'id_barang' => $snapshot['id_barang'] ?? $scan->id_barang,
            'customer' => $snapshot['customer'] ?? '',
            'fabric' => $snapshot['fabric'] ?? '',
            'color' => $snapshot['color'] ?? '',
            'lot_fabric' => $scan->lot_fabric,
            'qty_fabric' => (float) $scan->qty_fabric,
            'notes' => $scan->notes,
            'user' => $scan->user?->name,
            'scanned_at' => $scan->scanned_at?->format('d/m/Y H:i'),
            'canceled_at' => $scan->canceled_at?->format('d/m/Y H:i'),
            'canceled_by' => $scan->canceledBy?->name,
            'status' => $scan->canceled_at === null ? 'Aktif' : 'Dibatalkan',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function repairItem(JoinFabricScan $repair, ?SchProd $product, int $number): array
    {
        $snapshot = $repair->product_snapshot ?? [];
        $sourceSnapshot = $repair->repairSource?->product_snapshot ?? [];

        return [
            'row_key' => 'repair_'.$repair->getKey(),
            'id' => null,
            'product_id' => null,
            'product_uid' => $repair->product_uid,
            'no_urut' => null,
            'repair_no' => $number,
            'slot_no' => null,
            'scan_id' => $repair->getKey(),
            'scan_type' => JoinFabricScanType::REPAIR,
            'warehouse_fabric_id' => null,
            'id_barang' => $snapshot['id_barang'] ?? $repair->id_barang,
            'customer' => $snapshot['customer'] ?? '',
            'fabric_code' => $snapshot['fabric_code'] ?? '',
            'fabric' => $snapshot['fabric'] ?? '',
            'color' => $snapshot['color'] ?? '',
            'ft' => $snapshot['ft'] ?? '',
            'foam' => $snapshot['foam'] ?? '',
            'size_foam' => $snapshot['size_foam'] ?? '',
            'scrim' => ($snapshot['tricot'] ?? null)
                ?: ($sourceSnapshot['tricot'] ?? null)
                ?: ($product?->tricot ?? ''),
            'wip_code' => $snapshot['wip_code'] ?? '',
            'foam_code' => $snapshot['foam_code'] ?? '',
            'scrim_code' => $snapshot['scrim_code'] ?? '',
            'scanned_at' => $repair->scanned_at?->format('H:i:s'),
            'lot_fabric' => $repair->lot_fabric,
            'qty_fabric' => (float) $repair->qty_fabric,
            'product_actual_roll' => null,
            'product_actual_meter' => null,
            'product_target_roll' => null,
            'status' => JoinFabricScanType::REPAIR,
            'filled' => true,
        ];
    }

    private function numberLabel(int $baseNumber, int $suffixIndex): string
    {
        $suffix = '';
        while ($suffixIndex > 0) {
            $suffixIndex--;
            $suffix = chr(97 + ($suffixIndex % 26)).$suffix;
            $suffixIndex = intdiv($suffixIndex, 26);
        }

        return $baseNumber.$suffix;
    }
}
