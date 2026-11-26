<?php

namespace App\Services;

use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Support\JoinFabricScanType;
use App\Support\SchProdSliceType;
use App\Support\UrgentPositionLabel;
use Illuminate\Database\Eloquent\Builder;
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
        $urgentNextSuffix = [];
        $urgentReservedSuffixes = [];
        $urgentLabels = [];
        $regularNumber = 0;
        foreach ($slices->where('slice_type', SchProdSliceType::URGENT) as $slice) {
            $anchorKey = (string) $slice->anchor_product_uid.':'.(int) $slice->anchor_slot_no;
            if ($slice->urgent_label_suffix) {
                $urgentReservedSuffixes[$anchorKey][UrgentPositionLabel::suffixIndex($slice->urgent_label_suffix)] = true;
            }
        }
        foreach ($slices as $slice) {
            if ($slice->slice_type === SchProdSliceType::URGENT) {
                $anchorKey = (string) $slice->anchor_product_uid.':'.(int) $slice->anchor_slot_no;
                if ($slice->urgent_label_suffix) {
                    $suffix = $slice->urgent_label_suffix;
                    $urgentNextSuffix[$anchorKey] = max(
                        $urgentNextSuffix[$anchorKey] ?? 1,
                        UrgentPositionLabel::suffixIndex($suffix) + 1,
                    );
                } else {
                    $suffixIndex = $urgentNextSuffix[$anchorKey] ?? 1;
                    while (isset($urgentReservedSuffixes[$anchorKey][$suffixIndex])) {
                        $suffixIndex++;
                    }
                    $suffix = UrgentPositionLabel::suffixForIndex($suffixIndex);
                    $urgentNextSuffix[$anchorKey] = $suffixIndex + 1;
                }
                $urgentLabels[$slice->getKey()] = $regularNumber.$suffix;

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
            'target_meter' => round((float) $allProducts->sum(
                fn (SchProd $product): float => max((float) $product->meter, 0),
            ), 2),
            'actual_meter' => 0.0,
            'repair_roll' => 0,
            'repair_meter' => 0.0,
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
        $legacyRepairs = JoinFabricScan::query()
            ->whereIn('repair_header_id', $headerIds)
            ->where('scan_type', JoinFabricScanType::REPAIR)
            ->whereNull('canceled_at')
            ->with(['user', 'repairSource.scheduleProduct.header'])
            ->orderBy('scanned_at')
            ->orderBy('id')
            ->get();
        $legacyRepairsByProduct = [];
        $unattachedRepairs = collect();
        $legacyRepairNumbers = [];
        foreach ($legacyRepairs as $repair) {
            $sourceProduct = $repair->repairSource?->scheduleProduct;
            $matchingProduct = $products->first(
                fn (SchProd $product): bool => filled($repair->product_uid)
                    && $product->product_uid === $repair->product_uid,
            ) ?? $products->first(
                fn (SchProd $product): bool => filled($sourceProduct?->product_uid)
                    && $product->product_uid === $sourceProduct->product_uid,
            ) ?? $products->first(
                fn (SchProd $product): bool => $product->id_barang === $repair->id_barang,
            );
            $sourceId = (string) ($repair->repair_of_scan_id ?: $repair->getKey());
            $legacyRepairNumbers[$sourceId] = ($legacyRepairNumbers[$sourceId] ?? 0) + 1;
            $repair->setAttribute(
                'display_repair_seq',
                $repair->repair_seq ?: $legacyRepairNumbers[$sourceId],
            );
            if ($matchingProduct === null) {
                $unattachedRepairs->push($repair);
                continue;
            }

            $productKey = (string) ($matchingProduct->product_uid ?: 'row-'.$matchingProduct->getKey());
            $legacyRepairsByProduct[$productKey][] = $repair;
        }

        $regularProductUids = $products->pluck('product_uid')->filter()->unique()->values();
        $regularProductsWithoutUid = $products->filter(fn (SchProd $product): bool => blank($product->product_uid));
        $scanQuery = JoinFabricScan::query()
            ->whereNull('canceled_at')
            ->where('scan_type', JoinFabricScanType::REGULAR)
            ->with(['user', 'warehouseFabric', 'repairSource.scheduleProduct.header'])
            ->orderBy('slot_no');
        if ($regularProductUids->isNotEmpty() || $regularProductsWithoutUid->isNotEmpty()) {
            $scans = $scanQuery
                ->where(function (Builder $query) use ($regularProductUids, $regularProductsWithoutUid): void {
                    if ($regularProductUids->isNotEmpty()) {
                        $query->whereIn('product_uid', $regularProductUids);
                    }
                    if ($regularProductsWithoutUid->isNotEmpty()) {
                        $productIds = $regularProductsWithoutUid->pluck('id');
                        if ($regularProductUids->isEmpty()) {
                            $query->whereIn('sch_prod_id', $productIds);
                        } else {
                            $query->orWhereIn('sch_prod_id', $productIds);
                        }
                    }
                })
                ->get();
            $scansByProductUid = $scans->filter(fn (JoinFabricScan $scan): bool => filled($scan->product_uid))
                ->groupBy('product_uid');
            $scansByScheduleProductId = $scans->groupBy('sch_prod_id');
        } else {
            $scansByProductUid = collect();
            $scansByScheduleProductId = collect();
        }

        foreach ($products as $product) {
            $totalSlots = max((int) $product->roll, 0);
            $productSlices = $slicesByProduct->get($product->product_uid, collect());
            $scans = $product->product_uid
                ? $scansByProductUid->get($product->product_uid, collect())
                : $scansByScheduleProductId->get($product->getKey(), collect());
            $scansBySlot = $scans->keyBy('slot_no');
            $productKey = (string) ($product->product_uid ?: 'row-'.$product->getKey());
            $productLegacyRepairs = collect($legacyRepairsByProduct[$productKey] ?? []);
            $repairScans = $scans->filter(fn (JoinFabricScan $scan): bool => $scan->remark === 'repair');
            $productionScans = $scans->reject(fn (JoinFabricScan $scan): bool => $scan->remark === 'repair');
            $actualRolls = $productionScans->count();
            $actualMeter = (float) $productionScans->sum(fn (JoinFabricScan $scan): float => (float) $scan->qty_fabric);
            $repairRolls = $repairScans->count() + $productLegacyRepairs->count();
            $repairMeter = (float) $repairScans->sum(fn (JoinFabricScan $scan): float => $scan->actualQuantity())
                + (float) $productLegacyRepairs->sum(fn (JoinFabricScan $scan): float => $scan->actualQuantity());
            $displaySlots = max($totalSlots, (int) $scans->max('slot_no'));
            $status = $totalSlots > 0 && $actualRolls >= $totalSlots ? 'Selesai' : 'Belum mulai';

            for ($slotNo = 1; $slotNo <= $displaySlots; $slotNo++) {
                $scan = $scansBySlot->get($slotNo);
                $snapshot = $scan?->product_snapshot ?? [];
                $slice = $productSlices->first(fn ($candidate): bool => (
                    (int) $candidate->slot_start <= $slotNo
                    && (int) $candidate->slot_end >= $slotNo
                ));
                $isUrgent = $slice?->slice_type === SchProdSliceType::URGENT;
                $repairSource = $scan?->remark === 'repair' ? $scan->repairSource : null;
                $repairSourceProduct = $repairSource?->scheduleProduct;
                $repairSourceHeader = $repairSourceProduct?->header;
                $isRepair = $scan?->remark === 'repair';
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
                    'display_no_urut' => $hasScheduleSlices
                        ? ($isUrgent
                            ? ($urgentLabels[$slice->getKey()] ?? null)
                            : ($slotNumbers[$product->product_uid.':'.$slotNo] ?? null))
                        : null,
                    'is_urgent' => $isUrgent,
                    'urgent_label' => $isUrgent ? ($urgentLabels[$slice->getKey()] ?? null) : null,
                    'anchor_product_uid' => $isUrgent ? $slice->anchor_product_uid : null,
                    'anchor_slot_no' => $isUrgent ? $slice->anchor_slot_no : null,
                    'urgent_created_at' => $isUrgent ? $product->urgent_created_at?->format('d/m/Y H:i') : null,
                    'urgent_created_by' => $isUrgent ? $product->urgentCreator?->name : null,
                    'urgent_note' => $isUrgent ? $product->urgent_note : null,
                    'slot_no' => $slotNo,
                    'scan_id' => $scan?->getKey(),
                    'remark' => $isRepair ? 'repair' : null,
                    'repair_qty' => $scan?->remark === 'repair' ? (float) $scan->repair_qty : null,
                    'repair_note' => $scan?->repair_note,
                    'repair_seq' => $scan?->repair_seq,
                    'repair_of_scan_id' => $scan?->repair_of_scan_id,
                    'repair_source_schedule_date' => $repairSourceHeader?->schedule_date?->toDateString(),
                    'repair_source_no' => $repairSourceProduct?->no_urut,
                    'repair_count' => $repairRolls,
                    'repair_total_qty' => round($repairMeter, 2),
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
                    'scan_user' => $scan?->user?->name,
                    'lot_fabric' => $scan?->lot_fabric,
                    'qty_fabric' => $scan ? $scan->actualQuantity() : null,
                    'label_qty_fabric' => $scan ? (float) $scan->qty_fabric : null,
                    'product_actual_roll' => $actualRolls,
                    'product_actual_meter' => round($actualMeter, 2),
                    'product_target_roll' => $totalSlots,
                    'status' => $status,
                    'filled' => $scan !== null,
                ];
            }
            $repairDisplayOrder = $productSlices->isEmpty()
                ? 100000 + ((int) $product->no_urut * 100) + $displaySlots + 0.5
                : (int) $productSlices->max('slice_order') + 0.999;
            foreach ($productLegacyRepairs as $index => $repair) {
                $items[] = [
                    ...$this->legacyRepairItem($repair, $product, $repairRolls, round($repairMeter, 2)),
                    '_display_order' => $repairDisplayOrder + ($index / 10000),
                ];
            }

            $summary['actual_roll'] += $actualRolls;
            $summary['target_roll'] += $totalSlots;
            $summary['actual_meter'] += $actualMeter;
            $summary['repair_roll'] += $repairRolls;
            $summary['repair_meter'] += $repairMeter;
        }

        foreach ($unattachedRepairs as $index => $repair) {
            $items[] = [
                ...$this->legacyRepairItem($repair, null, $legacyRepairs->count(), (float) $legacyRepairs->sum(
                    fn (JoinFabricScan $scan): float => $scan->actualQuantity(),
                )),
                '_display_order' => PHP_INT_MAX - 1000 + $index,
            ];
        }
        $summary['repair_roll'] += $unattachedRepairs->count();
        $summary['repair_meter'] += (float) $unattachedRepairs->sum(
            fn (JoinFabricScan $scan): float => $scan->actualQuantity(),
        );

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

        usort($items, static fn (array $left, array $right): int => (
            $left['_display_order'] <=> $right['_display_order']
        ));
        foreach ($items as &$item) {
            unset($item['_display_order']);
        }
        unset($item);

        $summary['actual_meter'] = round($summary['actual_meter'] + $summary['trial_actual_meter'], 2);
        $summary['repair_meter'] = round($summary['repair_meter'], 2);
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
    private function legacyRepairItem(
        JoinFabricScan $repair,
        ?SchProd $product,
        int $repairCount,
        float $repairTotalQty,
    ): array {
        $snapshot = $repair->product_snapshot ?? [];
        $sourceProduct = $repair->repairSource?->scheduleProduct;

        return [
            'row_key' => 'legacy_repair_'.$repair->getKey(),
            'id' => $product?->getKey(),
            'product_id' => $product?->getKey(),
            'product_uid' => $repair->product_uid ?: $product?->product_uid,
            'no_urut' => $product?->no_urut,
            'is_urgent' => false,
            'slot_no' => null,
            'scan_id' => $repair->getKey(),
            'remark' => 'repair',
            'repair_qty' => (float) ($repair->repair_qty ?? $repair->qty_fabric),
            'repair_note' => null,
            'repair_seq' => $repair->display_repair_seq,
            'repair_of_scan_id' => $repair->repair_of_scan_id,
            'repair_source_schedule_date' => $sourceProduct?->header?->schedule_date?->toDateString(),
            'repair_source_no' => $sourceProduct?->no_urut,
            'repair_count' => $repairCount,
            'repair_total_qty' => round($repairTotalQty, 2),
            'scan_type' => JoinFabricScanType::REPAIR,
            'warehouse_fabric_id' => null,
            'warehouse_auto_stock' => false,
            'warehouse_auto_ref' => null,
            'id_barang' => $snapshot['id_barang'] ?? $repair->id_barang,
            'customer' => $snapshot['customer'] ?? $product?->customer ?? '',
            'fabric_code' => $snapshot['fabric_code'] ?? $product?->fabric_code ?? '',
            'fabric' => $snapshot['fabric'] ?? $product?->fabric ?? '',
            'color' => $snapshot['color'] ?? $product?->color ?? '',
            'ft' => $snapshot['ft'] ?? $product?->ft ?? '',
            'foam' => $snapshot['foam'] ?? $product?->foam ?? '',
            'size_foam' => $snapshot['size_foam'] ?? $product?->size_foam ?? '',
            'scrim' => ($snapshot['tricot'] ?? null) ?: ($product?->tricot ?? ''),
            'wip_code' => $snapshot['wip_code'] ?? $product?->wip_code ?? '',
            'foam_code' => $snapshot['foam_code'] ?? $product?->foam_code ?? '',
            'scrim_code' => $snapshot['scrim_code'] ?? $product?->scrim_code ?? '',
            'scanned_at' => $repair->scanned_at?->format('H:i:s'),
            'lot_fabric' => $repair->lot_fabric,
            'qty_fabric' => $repair->actualQuantity(),
            'label_qty_fabric' => (float) $repair->qty_fabric,
            'product_actual_roll' => 0,
            'product_actual_meter' => 0.0,
            'product_target_roll' => max((int) ($product?->roll ?? 0), 0),
            'status' => 'Selesai',
            'filled' => true,
        ];
    }
}
