<?php

namespace App\Services;

use App\Models\ItemMaster;
use App\Models\JoinFabricUrgentLog;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\SchProdSegment;
use App\Models\SchProdSlice;
use App\Support\JoinFabricUrgentEvent;
use App\Support\UrgentPositionLabel;
use App\Support\SchProdSliceType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JoinFabricUrgentScheduleService
{
    private const SNAPSHOT_FIELDS = [
        'production_type',
        'id_barang',
        'no_setting',
        'customer',
        'model',
        'fabric_code',
        'fabric',
        'color',
        'ft',
        'foam',
        'size_foam',
        'tricot',
        'wip_code',
        'foam_code',
        'foam_alt',
        'scrim_code',
        'qty_roll',
        'speed',
    ];

    public function __construct(
        private readonly SchProdScheduleService $scheduleService,
        private readonly SchProdTimeCalculator $timeCalculator,
        private readonly SchJoinWipSyncService $joinWipSync,
    ) {}

    /**
     * @param  array{rolls: int, position?: string, anchor_product_uid?: string|null, anchor_slot_no?: int, preparation_menit?: int, note?: string|null}  $parameters
     */
    public function insert(
        SchProdHeader $header,
        ItemMaster $item,
        array $parameters,
        int $userId,
    ): SchProdHeader {
        $products = $this->groupedProducts($header);
        $positionLabel = isset($parameters['position'])
            ? trim((string) $parameters['position'])
            : null;
        $position = $positionLabel !== null
            ? UrgentPositionLabel::parse($positionLabel)
            : null;
        if ($positionLabel !== null && $position === null) {
            throw ValidationException::withMessages([
                'urgent.position' => 'Urutan urgent harus berupa nomor diikuti huruf, misalnya 36A atau 37b.',
            ]);
        }
        if ($position !== null) {
            [$anchorUid, $anchorSlot] = $this->anchorForRegularNumber($products, $position['number']);
            $labelSuffix = $position['suffix'];
        } else {
            $anchorUid = $parameters['anchor_product_uid'] ?? null;
            $anchorSlot = (int) ($parameters['anchor_slot_no'] ?? 0);
            $labelSuffix = null;
        }
        $this->assertValidAnchor(
            $products,
            $anchorUid,
            $anchorSlot,
        );

        $rolls = (int) $parameters['rolls'];
        $qtyPerRoll = (float) $item->qty_roll;
        if ($rolls < 1 || $qtyPerRoll <= 0 || (float) $item->speed <= 0) {
            throw ValidationException::withMessages([
                'barcode' => 'Item Master harus memiliki Qty/Roll dan Speed positif untuk dijadwalkan sebagai urgent.',
            ]);
        }

        $payloadItems = $products->map(fn (Collection $rows): array => $this->scheduleItem($rows, $header))
            ->values()
            ->all();
        $currentUrgentPlacements = $this->urgentPlacements($products);
        if ($labelSuffix === null) {
            $labelSuffix = UrgentPositionLabel::nextSuffix(
                $currentUrgentPlacements
                    ->filter(fn (array $placement): bool => (
                        $placement['anchor_uid'] === $anchorUid
                        && (int) $placement['anchor_slot'] === $anchorSlot
                    ))
                    ->pluck('label_suffix')
                    ->all(),
            );
        }
        if ($labelSuffix !== null) {
            $suffixIndex = UrgentPositionLabel::suffixIndex($labelSuffix);
            foreach ($currentUrgentPlacements as $placement) {
                if (
                    $placement['anchor_uid'] === $anchorUid
                    && (int) $placement['anchor_slot'] === $anchorSlot
                    && UrgentPositionLabel::suffixIndex($placement['label_suffix']) === $suffixIndex
                ) {
                    throw ValidationException::withMessages([
                        'urgent.position' => 'Urutan tersebut sudah digunakan produk urgent lain.',
                    ]);
                }
            }
        }
        $anchorNo = $anchorUid === null
            ? 0
            : (int) ($products->get($anchorUid)?->first()?->no_urut ?? 0);
        $urgentItem = [
            ...array_fill_keys(self::SNAPSHOT_FIELDS, null),
            'production_type' => 'regular',
            'id_barang' => $item->id_barang,
            'no_setting' => $item->id_setting ?: '-',
            'customer' => $item->customer,
            'model' => $item->model,
            'fabric_code' => $item->fabric_code,
            'fabric' => $item->fabric,
            'color' => $item->color,
            'ft' => $item->ft,
            'foam' => $item->foam,
            'size_foam' => $item->foam_width,
            'tricot' => $item->backing,
            'wip_code' => $item->wip_code,
            'foam_code' => $item->foam_code,
            'foam_alt' => $item->foam_alt,
            'scrim_code' => $item->scrim_code,
            'qty_roll' => $qtyPerRoll,
            'speed' => $item->speed,
            'meter' => (int) round($qtyPerRoll * $rolls),
            'total_meter' => (int) round($qtyPerRoll * $rolls),
            'roll' => $rolls,
            'total_roll' => $rolls,
            'preparation_menit' => max(0, (int) ($parameters['preparation_menit'] ?? 0)),
            'preparation_segments' => [max(0, (int) ($parameters['preparation_menit'] ?? 0))],
            'no_urut' => $anchorNo,
            'is_urgent' => true,
            'urgent_note' => trim((string) ($parameters['note'] ?? '')) ?: null,
        ];

        $insertIndex = $anchorUid === null
            ? 0
            : $products->keys()->search($anchorUid) + 1;
        foreach ($payloadItems as $index => $payloadItem) {
            $placement = $currentUrgentPlacements->get((string) ($payloadItem['product_uid'] ?? ''));
            if (
                $placement === null
                || $placement['anchor_uid'] !== $anchorUid
                || (int) $placement['anchor_slot'] !== $anchorSlot
            ) {
                continue;
            }
            if (
                $labelSuffix !== null
                && UrgentPositionLabel::suffixIndex($placement['label_suffix'])
                    > UrgentPositionLabel::suffixIndex($labelSuffix)
            ) {
                $insertIndex = $index;
                break;
            }
            $insertIndex = $index + 1;
        }
        array_splice($payloadItems, $insertIndex, 0, [$urgentItem]);
        $urgentReasonNote = trim((string) ($parameters['note'] ?? ''));
        $nextHeader = $this->scheduleService->revise($header, [
            'schedule_date' => $header->schedule_date->toDateString(),
            'shift' => $header->shift,
            'base_revision' => (int) $header->revisi,
            'base_schedule_version' => (int) $header->schedule_version,
            'revision_reason' => mb_substr(
                'Barang urgent: '.$item->id_barang.($urgentReasonNote !== '' ? ' · '.$urgentReasonNote : ''),
                0,
                1000,
            ),
            'items' => $payloadItems,
        ], $userId, true, false, true);

        $newUrgent = $nextHeader->products()
            ->where('is_urgent', true)
            ->where('id_barang', $item->id_barang)
            ->orderByDesc('id')
            ->firstOrFail();
        $sourceLineNumbers = $this->baseLineNumbers($products);
        $urgentPlacements = $this->urgentPlacements($products);
        $urgentPlacements->put($newUrgent->product_uid, [
            'anchor_uid' => $anchorUid,
            'anchor_slot' => $anchorSlot,
            'label_suffix' => $labelSuffix,
        ]);
        $this->rebuildSlices($nextHeader, $urgentPlacements, $userId, $sourceLineNumbers);

        JoinFabricUrgentLog::query()->create([
            'sch_prod_header_id' => $nextHeader->getKey(),
            'product_uid' => $newUrgent->product_uid,
            'event_type' => JoinFabricUrgentEvent::CREATED,
            'anchor_product_uid' => $anchorUid,
            'anchor_slot_no' => $anchorSlot,
            'roll_delta' => $rolls,
            'note' => $urgentItem['urgent_note'],
            'user_id' => $userId,
        ]);

        return $nextHeader->fresh();
    }

    public function recalculate(SchProdHeader $header, ?int $userId = null): SchProdHeader
    {
        return DB::transaction(function () use ($header, $userId): SchProdHeader {
            $latestHeader = SchProdHeader::query()
                ->whereDate('schedule_date', $header->schedule_date->toDateString())
                ->where('shift', $header->shift)
                ->orderByDesc('revisi')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();
            if (
                (int) $latestHeader->getKey() !== (int) $header->getKey()
                || (int) $latestHeader->schedule_version !== (int) $header->schedule_version
            ) {
                throw ValidationException::withMessages([
                    'schedule_code' => 'Jadwal sudah berubah. Muat ulang sebelum menghitung ulang.',
                ]);
            }

            $products = $this->groupedProducts($latestHeader);
            if ($products->every(fn (Collection $rows): bool => ! (bool) $rows->first()->is_urgent)) {
                throw ValidationException::withMessages([
                    'schedule_code' => 'Jadwal ini tidak memiliki item urgent untuk dihitung ulang.',
                ]);
            }

            $placements = $this->urgentPlacements($products);
            foreach ($placements as $placement) {
                $this->assertValidAnchor($products, $placement['anchor_uid'], (int) $placement['anchor_slot']);
            }
            $sourceLineNumbers = $this->baseLineNumbers($products);
            $nextHeader = $this->scheduleService->revise($latestHeader, [
                'schedule_date' => $latestHeader->schedule_date->toDateString(),
                'shift' => $latestHeader->shift,
                'base_revision' => (int) $latestHeader->revisi,
                'base_schedule_version' => (int) $latestHeader->schedule_version,
                'revision_reason' => 'Koreksi kalkulasi durasi dan perpanjangan item urgent.',
                'items' => $products->map(
                    fn (Collection $rows): array => $this->scheduleItem($rows, $latestHeader),
                )->values()->all(),
            ], $userId, true, false, true);

            $this->rebuildSlices($nextHeader, $placements, $userId, $sourceLineNumbers);

            return $nextHeader->fresh();
        });
    }

    public function movePosition(
        SchProdHeader $header,
        string $urgentProductUid,
        string $positionLabel,
        int $userId,
        int $expectedRevision,
        int $expectedScheduleVersion,
    ): SchProdHeader {
        $position = UrgentPositionLabel::parse($positionLabel);
        if ($position === null) {
            throw ValidationException::withMessages([
                'position' => 'Urutan urgent harus berupa nomor diikuti huruf, misalnya 36A atau 37b.',
            ]);
        }

        return DB::transaction(function () use (
            $header,
            $urgentProductUid,
            $position,
            $userId,
            $expectedRevision,
            $expectedScheduleVersion,
        ): SchProdHeader {
            $latestHeader = SchProdHeader::query()
                ->whereDate('schedule_date', $header->schedule_date->toDateString())
                ->where('shift', $header->shift)
                ->orderByDesc('revisi')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();
            if (
                (int) $latestHeader->revisi !== $expectedRevision
                || (int) $latestHeader->schedule_version !== $expectedScheduleVersion
            ) {
                throw ValidationException::withMessages([
                    'schedule_code' => 'Jadwal sudah berubah. Muat ulang untuk melihat perubahan.',
                ]);
            }
            $header = $latestHeader;
            $products = $this->groupedProducts($header);
            $urgentRows = $products->get($urgentProductUid);
            $urgent = $urgentRows?->first();
            if ($urgent === null || ! $urgent->is_urgent) {
                throw ValidationException::withMessages([
                    'product_uid' => 'Produk urgent tidak ditemukan pada jadwal terbaru.',
                ]);
            }
            [$anchorProductUid, $anchorSlotNo] = $this->anchorForRegularNumber(
                $products,
                $position['number'],
            );
            if ($anchorProductUid === $urgentProductUid) {
                throw ValidationException::withMessages([
                    'anchor_product_uid' => 'Produk urgent tidak dapat menjadi anchor posisinya sendiri.',
                ]);
            }
            $this->assertValidAnchor($products, $anchorProductUid, $anchorSlotNo);
            $placements = $this->urgentPlacements($products);
            $previous = $placements->get($urgentProductUid, ['anchor_uid' => null, 'anchor_slot' => 0]);
            $suffixIndex = UrgentPositionLabel::suffixIndex($position['suffix']);
            foreach ($placements->except($urgentProductUid) as $placement) {
                if (
                    $placement['anchor_uid'] === $anchorProductUid
                    && (int) $placement['anchor_slot'] === $anchorSlotNo
                    && UrgentPositionLabel::suffixIndex($placement['label_suffix']) === $suffixIndex
                ) {
                    throw ValidationException::withMessages([
                        'position' => 'Urutan tersebut sudah digunakan produk urgent lain.',
                    ]);
                }
            }
            $placements->put($urgentProductUid, [
                'anchor_uid' => $anchorProductUid,
                'anchor_slot' => $anchorSlotNo,
                'label_suffix' => $position['suffix'],
            ]);
            $sourceLineNumbers = $this->baseLineNumbers($products);
            $nextHeader = $this->scheduleService->revise($header, [
                'schedule_date' => $header->schedule_date->toDateString(),
                'shift' => $header->shift,
                'base_revision' => (int) $header->revisi,
                'base_schedule_version' => (int) $header->schedule_version,
                'revision_reason' => 'Perubahan posisi produk urgent.',
                'items' => $products->map(
                    fn (Collection $rows): array => $this->scheduleItem($rows, $header),
                )
                    ->values()
                    ->all(),
            ], $userId, false, false, true);

            $this->rebuildSlices($nextHeader, $placements, $userId, $sourceLineNumbers);
            JoinFabricUrgentLog::query()->create([
                'sch_prod_header_id' => $nextHeader->getKey(),
                'product_uid' => $urgentProductUid,
                'event_type' => JoinFabricUrgentEvent::POSITION_CHANGED,
                'anchor_product_uid' => $anchorProductUid,
                'anchor_slot_no' => $anchorSlotNo,
                'previous_anchor_product_uid' => $previous['anchor_uid'],
                'previous_anchor_slot_no' => $previous['anchor_slot'],
                'note' => $urgent->urgent_note,
                'user_id' => $userId,
            ]);

            return $nextHeader->fresh();
        });
    }

    public function removeUrgent(
        SchProdHeader $header,
        string $urgentProductUid,
        int $userId,
    ): SchProdHeader {
        return DB::transaction(function () use ($header, $urgentProductUid, $userId): SchProdHeader {
            $latestHeader = SchProdHeader::query()
                ->whereDate('schedule_date', $header->schedule_date->toDateString())
                ->where('shift', $header->shift)
                ->orderByDesc('revisi')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();
            $products = $this->groupedProducts($latestHeader);
            $urgentRows = $products->get($urgentProductUid);
            $urgent = $urgentRows?->first();
            if ($urgent === null || ! $urgent->is_urgent) {
                throw ValidationException::withMessages([
                    'product_uid' => 'Produk urgent tidak ditemukan pada jadwal terbaru.',
                ]);
            }

            $placements = $this->urgentPlacements($products);
            $placements->forget($urgentProductUid);
            $sourceLineNumbers = $this->baseLineNumbers($products);
            $items = $products
                ->reject(fn (Collection $rows, string $uid): bool => $uid === $urgentProductUid)
                ->map(fn (Collection $rows): array => $this->scheduleItem($rows, $latestHeader))
                ->values()
                ->all();
            $nextHeader = $this->scheduleService->revise($latestHeader, [
                'schedule_date' => $latestHeader->schedule_date->toDateString(),
                'shift' => $latestHeader->shift,
                'base_revision' => (int) $latestHeader->revisi,
                'base_schedule_version' => (int) $latestHeader->schedule_version,
                'revision_reason' => 'Pembatalan produk urgent ID '.$urgent->id_barang.'.',
                'items' => $items,
            ], $userId, true, true, true);

            $this->rebuildSlices($nextHeader, $placements, $userId, $sourceLineNumbers);
            JoinFabricUrgentLog::query()->create([
                'sch_prod_header_id' => $nextHeader->getKey(),
                'product_uid' => $urgentProductUid,
                'event_type' => JoinFabricUrgentEvent::CANCELED,
                'note' => $urgent->urgent_note,
                'user_id' => $userId,
            ]);

            return $nextHeader->fresh();
        });
    }

    public function rebuildRevision(SchProdHeader $sourceHeader, SchProdHeader $revision, int $userId): void
    {
        $sourceProducts = $this->groupedProducts($sourceHeader);
        $products = $this->groupedProducts($revision);
        if ($products->every(fn (Collection $rows): bool => ! (bool) $rows->first()->is_urgent)) {
            return;
        }

        $oldPlacements = $this->urgentPlacements($sourceProducts);
        $placements = $this->urgentPlacements($products);
        foreach ($placements as $placement) {
            $this->assertValidAnchor($products, $placement['anchor_uid'], (int) $placement['anchor_slot']);
        }
        $sourceLineNumbers = $this->baseLineNumbers($products);
        $this->rebuildSlices($revision, $placements, $userId, $sourceLineNumbers);

        foreach ($placements as $productUid => $placement) {
            $previous = $oldPlacements->get($productUid, ['anchor_uid' => null, 'anchor_slot' => 0]);
            if (
                $previous['anchor_uid'] === $placement['anchor_uid']
                && (int) $previous['anchor_slot'] === (int) $placement['anchor_slot']
            ) {
                continue;
            }

            JoinFabricUrgentLog::query()->create([
                'sch_prod_header_id' => $revision->getKey(),
                'product_uid' => $productUid,
                'event_type' => JoinFabricUrgentEvent::POSITION_CHANGED,
                'anchor_product_uid' => $placement['anchor_uid'],
                'anchor_slot_no' => $placement['anchor_slot'],
                'previous_anchor_product_uid' => $previous['anchor_uid'],
                'previous_anchor_slot_no' => $previous['anchor_slot'],
                'note' => $products->get($productUid)?->first()?->urgent_note,
                'user_id' => $userId,
            ]);
        }
    }

    public function addRoll(SchProdHeader $header, SchProd $urgentProduct, int $userId): void
    {
        $product = SchProd::query()->lockForUpdate()->findOrFail($urgentProduct->getKey());
        if (! $product->is_urgent) {
            throw ValidationException::withMessages([
                'barcode' => 'Roll tambahan otomatis hanya tersedia untuk produk urgent.',
            ]);
        }

        $oldRoll = max((int) $product->roll, 0);
        $newRoll = $oldRoll + 1;
        $meterPerRoll = (float) $product->qty_roll > 0
            ? (float) $product->qty_roll
            : ((float) $product->meter > 0 && $oldRoll > 0 ? (float) $product->meter / $oldRoll : 0);
        if ($meterPerRoll <= 0) {
            throw ValidationException::withMessages([
                'barcode' => 'Qty/Roll atau meter rencana produk urgent tidak valid untuk menambah slot.',
            ]);
        }

        $product->forceFill([
            'roll' => $newRoll,
            'meter' => round((float) $product->meter + $meterPerRoll),
        ])->save();
        $this->joinWipSync->sync($product);
        $urgentSlices = $product->slices()->where('slice_type', SchProdSliceType::URGENT)->orderBy('slice_order')->get();
        $anchor = $urgentSlices->first();
        $anchorSlicesQuery = $header->slices()
            ->where('slice_type', SchProdSliceType::URGENT)
            ->where('anchor_slot_no', (int) ($anchor?->anchor_slot_no ?? 0));
        if ($anchor?->anchor_product_uid === null) {
            $anchorSlicesQuery->whereNull('anchor_product_uid');
        } else {
            $anchorSlicesQuery->where('anchor_product_uid', $anchor->anchor_product_uid);
        }
        $labelSuffix = UrgentPositionLabel::nextSuffix(
            $anchorSlicesQuery->orderBy('slice_order')->pluck('urgent_label_suffix')->all(),
        );
        $slice = SchProdSlice::query()->create([
            'sch_prod_header_id' => $header->getKey(),
            'sch_prod_id' => $product->getKey(),
            'product_uid' => $product->product_uid,
            'slice_order' => 0,
            'base_no_urut' => $anchor?->base_no_urut ?? 0,
            'slot_start' => $newRoll,
            'slot_end' => $newRoll,
            'slice_type' => SchProdSliceType::URGENT,
            'anchor_product_uid' => $anchor?->anchor_product_uid,
            'anchor_slot_no' => $anchor?->anchor_slot_no,
            'urgent_label_suffix' => $labelSuffix,
            'meter' => round($meterPerRoll, 2),
            'roll' => 1,
            'preparation_minutes' => 0,
            'time_status' => 'scheduled',
            'created_by' => $userId,
        ]);

        $ordered = $header->slices()
            ->orderBy('slice_order')
            ->orderBy('id')
            ->get()
            ->reject(fn (SchProdSlice $candidate): bool => $candidate->getKey() === $slice->getKey())
            ->values();
        $insertAfter = null;
        foreach ($ordered as $position => $candidate) {
            if (
                $candidate->slice_type === SchProdSliceType::URGENT
                && $candidate->anchor_product_uid === $slice->anchor_product_uid
                && (int) $candidate->anchor_slot_no === (int) $slice->anchor_slot_no
            ) {
                $insertAfter = $position;
            }
        }
        if ($insertAfter === null && $slice->anchor_product_uid !== null) {
            $anchorIndex = $ordered->search(fn (SchProdSlice $candidate): bool => (
                $candidate->slice_type === SchProdSliceType::REGULAR
                && $candidate->product_uid === $slice->anchor_product_uid
                && (int) $candidate->slot_start <= (int) $slice->anchor_slot_no
                && (int) $candidate->slot_end >= (int) $slice->anchor_slot_no
            ));
            $insertAfter = $anchorIndex === false ? $ordered->count() - 1 : $anchorIndex;
        }
        $ordered->splice(($insertAfter ?? -1) + 1, 0, [$slice]);
        $temporaryOrder = (int) $ordered->max('slice_order') + $ordered->count() + 1;
        foreach ($ordered as $position => $candidate) {
            $candidate->forceFill(['slice_order' => $temporaryOrder + $position])->save();
        }
        foreach ($ordered as $position => $candidate) {
            $candidate->forceFill(['slice_order' => $position + 1])->save();
        }

        $this->recalculateSlices($header, $userId);
        $header->forceFill(['schedule_version' => (int) $header->schedule_version + 1])->save();
        JoinFabricUrgentLog::query()->create([
            'sch_prod_header_id' => $header->getKey(),
            'product_uid' => $product->product_uid,
            'event_type' => JoinFabricUrgentEvent::ROLLS_ADDED,
            'anchor_product_uid' => $slice->anchor_product_uid,
            'anchor_slot_no' => $slice->anchor_slot_no,
            'roll_delta' => 1,
            'note' => $product->urgent_note,
            'user_id' => $userId,
        ]);
    }

    private function rebuildSlices(
        SchProdHeader $header,
        Collection $urgentPlacements,
        ?int $userId,
        Collection $sourceLineNumbers,
    ): void {
        $products = $header->products()->with('slices')->orderBy('no_urut')->orderBy('id')->get();

        $regularProducts = $products
            ->filter(fn (SchProd $product): bool => $product->production_type !== 'trial' && ! $product->is_urgent)
            ->values();
        $sliceSpecs = [];
        $urgentAt = $products
            ->filter(fn (SchProd $product): bool => (bool) $product->is_urgent)
            ->map(function (SchProd $row) use ($urgentPlacements): array {
                $placement = $urgentPlacements->get($row->product_uid, [
                    'anchor_uid' => null,
                    'anchor_slot' => 0,
                    'label_suffix' => 'a',
                ]);

                return [
                    'row' => $row,
                    'anchor_uid' => $placement['anchor_uid'],
                    'anchor_slot' => (int) $placement['anchor_slot'],
                    'label_suffix' => $placement['label_suffix'],
                ];
            })
            ->groupBy(fn (array $entry): string => (string) $entry['anchor_uid'].':'.$entry['anchor_slot'])
            ->map(fn (Collection $entries): Collection => $entries
                ->sortBy(fn (array $entry): int => UrgentPositionLabel::suffixIndex($entry['label_suffix']))
                ->values());

        foreach ($urgentAt->get(':0', collect()) as $entry) {
            $this->appendUrgentRollSlices(
                $sliceSpecs,
                $entry['row'],
                null,
                0,
                $entry['label_suffix'],
            );
        }

        foreach ($regularProducts as $product) {
            $totalRoll = max((int) $product->roll, 0);
            $anchors = $urgentAt
                ->filter(fn (Collection $entries, string $key): bool => str_starts_with($key, (string) $product->product_uid.':'))
                ->sortBy(fn (Collection $entries): int => (int) $entries->first()['anchor_slot']);
            $cursor = 1;
            foreach ($anchors as $entries) {
                $slot = (int) $entries->first()['anchor_slot'];
                if ($slot > 0 && $slot >= $cursor) {
                    $sliceEnd = min($slot, $totalRoll);
                    if ($sliceEnd >= $cursor) {
                        $sliceSpecs[] = $this->regularSliceSpec($product, $cursor, $sliceEnd, $cursor === 1);
                        $cursor = $sliceEnd + 1;
                    }
                }
                foreach ($entries as $entry) {
                    $this->appendUrgentRollSlices(
                        $sliceSpecs,
                        $entry['row'],
                        $entry['anchor_uid'],
                        $entry['anchor_slot'],
                        $entry['label_suffix'],
                    );
                }
            }

            if ($cursor <= $totalRoll) {
                $sliceSpecs[] = $this->regularSliceSpec($product, $cursor, max($totalRoll, 1), $cursor === 1);
            } elseif ($totalRoll === 0 && $anchors->isEmpty()) {
                $sliceSpecs[] = $this->regularSliceSpec($product, 1, 1, true);
            }
        }

        $this->persistSlices($header, $sliceSpecs, $userId, $sourceLineNumbers);
    }

    private function appendUrgentRollSlices(
        array &$specs,
        SchProd $product,
        ?string $anchorUid,
        int $anchorSlot,
        ?string $labelSuffix = null,
    ): void
    {
        $rolls = max((int) $product->roll, 0);
        $meterRemaining = (float) $product->meter;
        $meterPerRoll = (float) $product->qty_roll > 0
            ? (float) $product->qty_roll
            : ($rolls > 0 ? (float) $product->meter / $rolls : 0);

        for ($slot = 1; $slot <= $rolls; $slot++) {
            $meter = $slot === $rolls ? $meterRemaining : min($meterRemaining, $meterPerRoll);
            $meterRemaining -= $meter;
            $specs[] = [
                'product' => $product,
                'slot_start' => $slot,
                'slot_end' => $slot,
                'slice_type' => SchProdSliceType::URGENT,
                'anchor_product_uid' => $anchorUid,
                'anchor_slot_no' => $anchorSlot,
                'urgent_label_suffix' => $labelSuffix === null
                    ? null
                    : UrgentPositionLabel::incrementSuffix($labelSuffix, $slot - 1),
                'meter' => round($meter, 2),
                'roll' => 1,
                'preparation_minutes' => $slot === 1 ? (int) $product->preparation_menit : 0,
            ];
        }
    }

    /**
     * @return array{product: SchProd, slot_start: int, slot_end: int, slice_type: string, anchor_product_uid: null, anchor_slot_no: null, meter: float, roll: int, preparation_minutes: int}
     */
    private function regularSliceSpec(SchProd $product, int $slotStart, int $slotEnd, bool $first): array
    {
        $totalRoll = max((int) $product->roll, 0);
        $sliceRoll = max($slotEnd - $slotStart + 1, 0);
        $totalMeter = (float) $product->meter;
        if ($totalRoll > 0) {
            $meterPerRoll = (float) $product->qty_roll;
            $meterBefore = $meterPerRoll > 0
                ? min($totalMeter, $meterPerRoll * ($slotStart - 1))
                : $totalMeter * (($slotStart - 1) / $totalRoll);
            $meterThrough = $slotEnd >= $totalRoll
                ? $totalMeter
                : ($meterPerRoll > 0
                    ? min($totalMeter, $meterPerRoll * $slotEnd)
                    : $totalMeter * ($slotEnd / $totalRoll));
            $meter = $meterThrough - $meterBefore;
        } else {
            $meter = $totalMeter;
        }

        return [
            'product' => $product,
            'slot_start' => $slotStart,
            'slot_end' => $slotEnd,
            'slice_type' => SchProdSliceType::REGULAR,
            'anchor_product_uid' => null,
            'anchor_slot_no' => null,
            'meter' => round($meter, 2),
            'roll' => $sliceRoll,
            'preparation_minutes' => $first ? (int) $product->preparation_menit : 0,
        ];
    }

    private function persistSlices(
        SchProdHeader $header,
        array $specs,
        ?int $userId,
        ?Collection $sourceLineNumbers = null,
    ): void {
        $productIds = $header->products()->pluck('id');
        $anchorUids = collect($specs)
            ->pluck('anchor_product_uid')
            ->filter()
            ->unique()
            ->values();
        $anchorNumbers = $anchorUids->isEmpty()
            ? collect()
            : $header->products()
                ->whereIn('product_uid', $anchorUids)
                ->pluck('no_urut', 'product_uid');
        SchProdSegment::query()->whereIn('sch_prod_id', $productIds)->delete();
        SchProdSlice::query()->where('sch_prod_header_id', $header->getKey())->delete();
        $timeline = $this->scheduleTimeline(
            $specs,
            $header->products()->where('production_type', 'trial')->orderBy('no_urut')->orderBy('id')->get(),
        );
        $schedule = $this->timeCalculator->calculate(array_column($timeline, 'item'));
        $timesByProduct = [];
        $segmentSequences = [];

        foreach ($timeline as $index => $event) {
            if ($event['type'] === 'trial') {
                $timesByProduct[$event['product']->getKey()][] = $schedule['products'][$index];

                continue;
            }
            $spec = $specs[$event['spec_index']];
            $product = $spec['product'];
            $time = $schedule['products'][$index];
            $slice = SchProdSlice::query()->create([
                'sch_prod_header_id' => $header->getKey(),
                'sch_prod_id' => $product->getKey(),
                'product_uid' => $product->product_uid,
                'slice_order' => $index + 1,
                'base_no_urut' => $spec['slice_type'] === SchProdSliceType::URGENT
                    ? (int) ($anchorNumbers->get($spec['anchor_product_uid']) ?? 0)
                    : ($sourceLineNumbers?->get($product->product_uid) ?? $product->no_urut),
                'slot_start' => $spec['slot_start'],
                'slot_end' => $spec['slot_end'],
                'slice_type' => $spec['slice_type'],
                'anchor_product_uid' => $spec['anchor_product_uid'],
                'anchor_slot_no' => $spec['anchor_slot_no'],
                'urgent_label_suffix' => $spec['urgent_label_suffix'] ?? null,
                'meter' => $spec['meter'],
                'roll' => $spec['roll'],
                'preparation_minutes' => $spec['preparation_minutes'],
                'start_time' => $time['start_time'],
                'finish_time' => $time['finish_time'],
                'time_status' => $time['time_status'],
                'created_by' => $userId,
            ]);
            $this->createSegmentsForSlice($product, $slice, $time['segments'], $segmentSequences);

            $timesByProduct[$product->getKey()][] = $time;
        }

        foreach ($header->products()->get() as $product) {
            $times = $timesByProduct[$product->getKey()] ?? [];
            $product->forceFill([
                'start_time' => collect($times)->pluck('start_time')->filter()->first(),
                'finish_time' => collect($times)->pluck('finish_time')->filter()->last(),
                'time_status' => collect($times)->contains(fn (array $time): bool => $time['time_status'] === 'needs_reschedule')
                    ? 'needs_reschedule'
                    : 'scheduled',
            ])->save();
        }

        SchProd::query()->where('schprod_id', $header->prod_id)->where('row_type', 'break')->delete();
        foreach ($schedule['pauses'] as $pause) {
            $header->items()->create([
                'no_urut' => null,
                'row_type' => 'break',
                'break_label' => $pause['label'],
                'start_time' => $pause['start_time'],
                'finish_time' => $pause['finish_time'],
                'time_status' => 'scheduled',
                'created_by' => $userId,
            ]);
        }
    }

    private function recalculateSlices(SchProdHeader $header, int $userId): void
    {
        $slices = $header->slices()->with('productionRow')->orderBy('slice_order')->get();
        $specs = $slices->map(fn (SchProdSlice $slice): array => [
            'slice' => $slice,
            'product' => $slice->productionRow,
            'meter' => (float) $slice->meter,
            'roll' => (int) $slice->roll,
            'preparation_minutes' => (int) $slice->preparation_minutes,
        ])->all();
        $productIds = $header->products()->pluck('id');
        SchProdSegment::query()->whereIn('sch_prod_id', $productIds)->delete();
        $timeline = $this->scheduleTimeline(
            $specs,
            $header->products()->where('production_type', 'trial')->orderBy('no_urut')->orderBy('id')->get(),
        );
        $schedule = $this->timeCalculator->calculate(array_column($timeline, 'item'));
        $timesByProduct = [];
        $segmentSequences = [];
        foreach ($timeline as $index => $event) {
            if ($event['type'] === 'trial') {
                $timesByProduct[$event['product']->getKey()][] = $schedule['products'][$index];

                continue;
            }
            $spec = $specs[$event['spec_index']];
            $time = $schedule['products'][$index];
            $spec['slice']->forceFill([
                'start_time' => $time['start_time'],
                'finish_time' => $time['finish_time'],
                'time_status' => $time['time_status'],
            ])->save();
            $this->createSegmentsForSlice(
                $spec['product'],
                $spec['slice'],
                $time['segments'],
                $segmentSequences,
            );
            $timesByProduct[$spec['product']->getKey()][] = $time;
        }

        foreach ($header->products()->get() as $product) {
            $times = $timesByProduct[$product->getKey()] ?? [];
            $product->forceFill([
                'start_time' => collect($times)->pluck('start_time')->filter()->first(),
                'finish_time' => collect($times)->pluck('finish_time')->filter()->last(),
                'time_status' => collect($times)->contains(fn (array $time): bool => $time['time_status'] === 'needs_reschedule')
                    ? 'needs_reschedule'
                    : 'scheduled',
            ])->save();
        }

        SchProd::query()->where('schprod_id', $header->prod_id)->where('row_type', 'break')->delete();
        foreach ($schedule['pauses'] as $pause) {
            $header->items()->create([
                'no_urut' => null,
                'row_type' => 'break',
                'break_label' => $pause['label'],
                'start_time' => $pause['start_time'],
                'finish_time' => $pause['finish_time'],
                'time_status' => 'scheduled',
                'created_by' => $userId,
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $segments
     * @param  array<int, int>  $sequences
     */
    private function createSegmentsForSlice(
        SchProd $product,
        SchProdSlice $slice,
        array $segments,
        array &$sequences,
    ): void {
        $sequence = $sequences[$product->getKey()] ?? 0;
        $product->segments()->createMany(array_map(
            static function (array $segment) use ($slice, &$sequence): array {
                return [
                    ...$segment,
                    'seq' => ++$sequence,
                    'sch_prod_slice_id' => $slice->getKey(),
                ];
            },
            $segments,
        ));
        $sequences[$product->getKey()] = $sequence;
    }

    /**
     * Keeps manual Trial rows in the timing sequence without creating production slices for them.
     *
     * @param array<int, array<string, mixed>> $specs
     * @return array<int, array{type: string, item: array<string, mixed>, spec_index?: int, product?: SchProd}>
     */
    private function scheduleTimeline(array $specs, Collection $trialRows): array
    {
        $timeline = [];
        $trialIndex = 0;
        $trials = $trialRows->values();
        $processMinutesBySpec = $this->manualProcessMinutesBySpec($specs);

        foreach ($specs as $specIndex => $spec) {
            while (
                $trialIndex < $trials->count()
                && (int) $trials[$trialIndex]->no_urut < (int) $spec['product']->no_urut
            ) {
                $trial = $trials[$trialIndex++];
                $timeline[] = [
                    'type' => 'trial',
                    'product' => $trial,
                    'item' => [
                        'production_type' => 'trial',
                        'start_time' => $trial->start_time ? substr((string) $trial->start_time, 0, 5) : null,
                        'finish_time' => $trial->finish_time ? substr((string) $trial->finish_time, 0, 5) : null,
                        'preparation_menit' => (int) $trial->preparation_menit,
                        'process_minutes' => max(
                            0,
                            (int) $trial->duration_minutes - (int) $trial->preparation_menit,
                        ),
                        'duration_minutes' => $trial->duration_minutes,
                        'meter' => $trial->meter,
                        'roll' => $trial->roll,
                    ],
                ];
            }
            $item = [
                'meter' => $spec['meter'],
                'roll' => $spec['roll'],
                'speed' => $spec['product']->speed,
                'preparation_menit' => $spec['preparation_minutes'],
                'preparation_segments' => [$spec['preparation_minutes']],
                'is_urgent' => (bool) $spec['product']->is_urgent,
            ];
            if (array_key_exists($specIndex, $processMinutesBySpec)) {
                $item['process_minutes'] = $processMinutesBySpec[$specIndex];
                $item['no_setting'] = $spec['product']->no_setting;
                $item['qty_roll'] = $spec['product']->qty_roll;
            }

            $timeline[] = [
                'type' => 'slice',
                'spec_index' => $specIndex,
                'item' => $item,
            ];
        }

        while ($trialIndex < $trials->count()) {
            $trial = $trials[$trialIndex++];
            $timeline[] = [
                'type' => 'trial',
                'product' => $trial,
                'item' => [
                    'production_type' => 'trial',
                    'start_time' => $trial->start_time ? substr((string) $trial->start_time, 0, 5) : null,
                    'finish_time' => $trial->finish_time ? substr((string) $trial->finish_time, 0, 5) : null,
                    'preparation_menit' => (int) $trial->preparation_menit,
                    'process_minutes' => max(
                        0,
                        (int) $trial->duration_minutes - (int) $trial->preparation_menit,
                    ),
                    'duration_minutes' => $trial->duration_minutes,
                    'meter' => $trial->meter,
                    'roll' => $trial->roll,
                ],
            ];
        }

        return $timeline;
    }

    /**
     * @param array<int, array{product: SchProd, meter: float, roll: int, preparation_minutes: int}> $specs
     * @return array<int, int>
     */
    private function manualProcessMinutesBySpec(array $specs): array
    {
        $minutesBySpec = [];
        $specsByProduct = collect($specs)->groupBy(
            fn (array $spec): int => (int) $spec['product']->getKey(),
            true,
        );

        foreach ($specsByProduct as $productSpecs) {
            $product = $productSpecs->first()['product'];
            if (! is_numeric($product->duration_minutes)) {
                continue;
            }

            $processMinutes = max(
                0,
                (int) $product->duration_minutes - (int) $productSpecs->sum('preparation_minutes'),
            );
            if ($processMinutes === 0) {
                continue;
            }

            $weights = $productSpecs->map(fn (array $spec): float => max((float) $spec['meter'], 0));
            if ($weights->sum() <= 0) {
                $weights = $productSpecs->map(fn (array $spec): float => max((int) $spec['roll'], 0));
            }
            if ($weights->sum() <= 0) {
                $weights = $productSpecs->map(fn (): float => 1);
            }

            $allocations = [];
            if ($processMinutes < $productSpecs->count()) {
                foreach ($productSpecs->keys() as $specIndex) {
                    $allocations[$specIndex] = 1;
                }
            }

            if ($allocations !== []) {
                foreach ($allocations as $specIndex => $minutes) {
                    $minutesBySpec[$specIndex] = $minutes;
                }

                continue;
            }

            foreach ($productSpecs as $specIndex => $spec) {
                $allocation = (int) floor($processMinutes * $weights->get($specIndex) / $weights->sum());
                $allocations[$specIndex] = $allocation;
            }

            if ($processMinutes >= $productSpecs->count()) {
                foreach ($allocations as $specIndex => $allocation) {
                    if ($allocation > 0) {
                        continue;
                    }

                    $donorIndex = null;
                    foreach ($allocations as $candidateIndex => $candidateMinutes) {
                        if ($candidateMinutes > 1
                            && ($donorIndex === null || $candidateMinutes > $allocations[$donorIndex])) {
                            $donorIndex = $candidateIndex;
                        }
                    }
                    if ($donorIndex === null) {
                        break;
                    }

                    $allocations[$donorIndex]--;
                    $allocations[$specIndex]++;
                }
            }

            $allocatedMinutes = array_sum($allocations);
            $lastSpecIndex = $productSpecs->keys()->last();
            $allocations[$lastSpecIndex] += max(0, $processMinutes - $allocatedMinutes);
            foreach ($allocations as $specIndex => $minutes) {
                $minutesBySpec[$specIndex] = $minutes;
            }
        }

        return $minutesBySpec;
    }

    private function groupedProducts(SchProdHeader $header): Collection
    {
        return $header->products()
            ->with(['segments', 'slices'])
            ->orderBy('no_urut')
            ->get()
            ->groupBy(fn (SchProd $row): string => (string) ($row->product_uid ?: 'row-'.$row->getKey()));
    }

    private function scheduleItem(Collection $rows, SchProdHeader $header): array
    {
        $item = $rows->first();
        $preparation = (int) $rows->sum('preparation_menit');
        $slices = $rows->flatMap(fn (SchProd $row) => $row->slices);
        $urgentSlice = $slices->first(fn (SchProdSlice $slice): bool => $slice->slice_type === SchProdSliceType::URGENT);
        $meter = $item->production_type === 'trial' ? $item->meter : $rows->sum('meter');
        $roll = $item->production_type === 'trial' ? $item->roll : $rows->sum('roll');
        $duration = $item->duration_minutes ?? $this->historicalManualDuration($item, $header);
        $snapshotChanged = false;
        $snapshot = array_combine(
            self::SNAPSHOT_FIELDS,
            array_map(fn (string $field): mixed => $item->{$field}, self::SNAPSHOT_FIELDS),
        );
        if ($item->is_urgent && blank($snapshot['no_setting'])) {
            $noSetting = ItemMaster::query()
                ->whereKey($item->id_barang)
                ->value('id_setting') ?: '-';
            $snapshotChanged = $snapshot['no_setting'] !== $noSetting;
            $snapshot['no_setting'] = $noSetting;
        }

        return [
            'production_type' => $item->production_type ?: 'regular',
            ...$snapshot,
            'product_uid' => $item->product_uid,
            'no_urut' => $item->no_urut,
            'start_time' => $item->production_type === 'trial' && $item->start_time
                ? substr((string) $item->start_time, 0, 5)
                : null,
            'finish_time' => $item->production_type === 'trial' && $item->finish_time
                ? substr((string) $item->finish_time, 0, 5)
                : null,
            'process_minutes' => $duration !== null
                ? max(0, (int) $duration - $preparation)
                : null,
            'duration_minutes' => $duration,
            'meter' => $meter,
            'total_meter' => $meter,
            'roll' => $roll,
            'total_roll' => $roll,
            'preparation_menit' => $preparation,
            'preparation_segments' => [$preparation],
            'remark' => $item->remark,
            'is_urgent' => (bool) $item->is_urgent,
            'urgent_note' => $item->urgent_note,
            'anchor_product_uid' => $urgentSlice?->anchor_product_uid,
            'anchor_slot_no' => $urgentSlice?->anchor_slot_no,
            'confirm_history_change' => $snapshotChanged,
        ];
    }

    private function historicalManualDuration(SchProd $item, SchProdHeader $header): ?int
    {
        $positive = static fn ($value): bool => is_numeric($value) && (float) $value > 0;
        $requiresManualTime = $item->production_type === 'trial'
            || blank($item->no_setting)
            || ! $positive($item->qty_roll)
            || ! $positive($item->meter)
            || ! $positive($item->speed);
        if (! $requiresManualTime || blank($item->product_uid)) {
            return null;
        }

        $duration = DB::table('sch_prods as old_items')
            ->join('sch_prod_headers as old_headers', 'old_items.schprod_id', '=', 'old_headers.prod_id')
            ->where('old_items.product_uid', $item->product_uid)
            ->whereNotNull('old_items.duration_minutes')
            ->whereDate('old_headers.schedule_date', $header->schedule_date->toDateString())
            ->where('old_headers.shift', $header->shift)
            ->where('old_headers.revisi', '<', $header->revisi)
            ->orderByDesc('old_headers.revisi')
            ->value('old_items.duration_minutes');

        return is_numeric($duration) ? (int) $duration : null;
    }

    private function assertValidAnchor(Collection $products, ?string $uid, int $slot): void
    {
        if ($slot === 0 && $uid === null) {
            return;
        }

        $anchor = $uid === null ? null : $products->get($uid)?->first();
        if ($anchor === null || $anchor->production_type === 'trial' || $anchor->is_urgent
            || $slot < 0 || $slot > (int) $anchor->roll) {
            throw ValidationException::withMessages([
                'barcode' => 'Posisi sisip tidak lagi berlaku. Muat ulang jadwal dan pilih posisi kembali.',
            ]);
        }
    }

    /**
     * @return array{0: string|null, 1: int}
     */
    private function anchorForRegularNumber(Collection $products, int $number): array
    {
        if ($number === 0) {
            return [null, 0];
        }

        $regularNumber = 0;
        foreach ($products as $uid => $rows) {
            $product = $rows->first();
            if ($product->production_type === 'trial' || $product->is_urgent) {
                continue;
            }

            for ($slot = 1; $slot <= max((int) $product->roll, 0); $slot++) {
                if (++$regularNumber === $number) {
                    return [(string) $uid, $slot];
                }
            }
        }

        throw ValidationException::withMessages([
            'urgent.position' => "Nomor dasar {$number} tidak ditemukan pada jadwal.",
        ]);
    }

    private function urgentPlacements(Collection $products): Collection
    {
        $slices = $products
            ->flatMap(fn (Collection $rows) => $rows->flatMap(fn (SchProd $row) => $row->slices))
            ->filter(fn (SchProdSlice $slice): bool => $slice->slice_type === SchProdSliceType::URGENT)
            ->sortBy('slice_order')
            ->values();
        $reservedSuffixes = [];
        foreach ($slices as $slice) {
            if ($slice->urgent_label_suffix) {
                $key = (string) $slice->anchor_product_uid.':'.(int) $slice->anchor_slot_no;
                $reservedSuffixes[$key][UrgentPositionLabel::suffixIndex($slice->urgent_label_suffix)] = true;
            }
        }
        $nextSuffixes = [];
        $suffixesByProduct = [];
        foreach ($slices as $slice) {
            $key = (string) $slice->anchor_product_uid.':'.(int) $slice->anchor_slot_no;
            $suffix = $slice->urgent_label_suffix;
            if (! $suffix) {
                $index = $nextSuffixes[$key] ?? 1;
                while (isset($reservedSuffixes[$key][$index])) {
                    $index++;
                }
                $suffix = UrgentPositionLabel::suffixForIndex($index);
                $nextSuffixes[$key] = $index + 1;
            } else {
                $nextSuffixes[$key] = max(
                    $nextSuffixes[$key] ?? 1,
                    UrgentPositionLabel::suffixIndex($suffix) + 1,
                );
            }
            $suffixesByProduct[$slice->product_uid] ??= $suffix;
        }

        return $products
            ->filter(fn (Collection $rows): bool => (bool) $rows->first()->is_urgent)
            ->mapWithKeys(function (Collection $rows) use ($suffixesByProduct): array {
                $slice = $rows->flatMap(fn (SchProd $row) => $row->slices)
                    ->first(fn (SchProdSlice $candidate): bool => $candidate->slice_type === SchProdSliceType::URGENT);

                return [$rows->first()->product_uid => [
                    'anchor_uid' => $slice?->anchor_product_uid,
                    'anchor_slot' => (int) ($slice?->anchor_slot_no ?? 0),
                    'label_suffix' => $suffixesByProduct[$rows->first()->product_uid] ?? 'a',
                ]];
            });
    }

    private function baseLineNumbers(Collection $products): Collection
    {
        return $products->map(function (Collection $rows): int {
            $product = $rows->first();
            $slice = $rows->flatMap(fn (SchProd $row) => $row->slices)
                ->first(fn (SchProdSlice $candidate): bool => $candidate->slice_type === SchProdSliceType::REGULAR);

            return (int) ($slice?->base_no_urut ?? $product->no_urut);
        });
    }
}
