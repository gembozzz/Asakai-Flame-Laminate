<?php

namespace App\Services;

use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Support\JoinFabricScanType;
use App\Support\SchProdSliceType;
use App\Support\UrgentPositionLabel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SchProdDisplayService
{
    public function prepare(Collection $headers): Collection
    {
        return $headers->each(function (SchProdHeader $header): void {
            $header->setRelation('displayRows', $this->rows(
                $header->items,
                $this->configurationForShift(
                    $header->shift,
                    $header->overtime_start,
                    $header->overtime_end,
                    $header->schedule_mode,
                ),
            ));
        });
    }

    /**
     * @param EloquentCollection<int, SchProd> $items
     * @param array<string, mixed> $configuration
     */
    private function rows(EloquentCollection $items, array $configuration): Collection
    {
        $events = [];
        $pauseKeys = [];
        $fabricActuals = $this->fabricActuals($items);
        $displayedProductUids = [];
        $urgentLabels = $this->urgentLabels($items);
        $latestProductFinish = $this->latestProductFinishMinute($items, $configuration);

        foreach ($configuration['pauses'] ?? [] as $pause) {
            if (! ($pause['always'] ?? false)) {
                continue;
            }

            $events[] = [
                'minute' => $this->minute($pause['start']),
                'priority' => 0,
                'row' => $this->pauseRow($pause),
            ];
            $pauseKeys[$pause['start'].'|'.$pause['end']] = true;
        }

        foreach ($items as $item) {
            if ($item->row_type === 'break') {
                if (! $this->shouldDisplayBreak($item, $configuration, $latestProductFinish)) {
                    continue;
                }
                $start = substr((string) $item->start_time, 0, 5);
                $finish = substr((string) $item->finish_time, 0, 5);
                $key = $start.'|'.$finish;
                if (! isset($pauseKeys[$key])) {
                    $events[] = [
                        'minute' => $this->minute($start),
                        'priority' => 0,
                        'row' => clone $item,
                    ];
                    $pauseKeys[$key] = true;
                }

                continue;
            }

            if ($item->production_type === 'trial') {
                $row = clone $item;
                $actuals = $this->fabricActualsFor($item, $fabricActuals);
                $row->setAttribute('actual_meter', $actuals['actual_meter']);
                $row->setAttribute('actual_roll', $actuals['actual_roll']);
                $row->setAttribute('repair_actual_meter', $actuals['repair_actual_meter']);
                $row->setAttribute('repair_actual_roll', $actuals['repair_actual_roll']);
                $row->setAttribute('repair_remark', $actuals['repair_remark']);
                $row->setAttribute('repair_notes', $actuals['repair_notes']);
                $row->setAttribute('fabric_actual_meter', $actuals['actual_meter']);
                $row->setAttribute('fabric_actual_roll', $actuals['actual_roll']);
                $row->setRelation('joinWip', null);
                $events[] = [
                    'minute' => $item->start_time ? $this->minute(substr((string) $item->start_time, 0, 5)) : PHP_INT_MAX,
                    'priority' => 1,
                    'row' => $row,
                ];

                continue;
            }

            $slices = $item->slices;
            if ($slices->isNotEmpty()) {
                $this->appendSliceEvents(
                    $events,
                    $item,
                    $slices,
                    $fabricActuals,
                    $displayedProductUids,
                    $urgentLabels,
                    $pauseKeys,
                    $configuration,
                );
                continue;
            }

            $uid = (string) ($item->product_uid ?? '');
            $hasUidActuals = $uid !== '' && $fabricActuals?->has($uid);
            $isRepeatedUid = $uid !== '' && isset($displayedProductUids[$uid]);
            if ($uid !== '') {
                $displayedProductUids[$uid] = true;
            }
            $actuals = $hasUidActuals
                ? $this->fabricActualsFor($item, $fabricActuals)
                : $this->storedFabricActuals($item);
            $actualMeter = $actuals['actual_meter'];
            $actualRoll = $actuals['actual_roll'];
            $repairActualMeter = $actuals['repair_actual_meter'];
            $repairActualRoll = $actuals['repair_actual_roll'];
            $repairRemark = $actuals['repair_remark'];
            $repairNotes = $actuals['repair_notes'];
            if ($isRepeatedUid) {
                $actualMeter = null;
                $actualRoll = null;
                $repairActualMeter = null;
                $repairActualRoll = null;
                $repairRemark = null;
                $repairNotes = '';
            }

            $segments = $item->segments->isNotEmpty()
                ? $this->mergeContiguousSegments($item->segments->map(fn ($segment): array => [
                    'start_time' => substr((string) $segment->start_time, 0, 5),
                    'finish_time' => substr((string) $segment->finish_time, 0, 5),
                    'meter' => $segment->meter,
                    'roll' => $segment->roll,
                ])->all())
                : $this->splitLegacyProduct($item, $pauseKeys, $events, $configuration);

            foreach ($segments as $index => $segment) {
                $row = clone $item;
                $row->setAttribute('start_time', $segment['start_time']);
                $row->setAttribute('finish_time', $segment['finish_time']);
                $row->setAttribute('meter', $segment['meter']);
                $row->setAttribute('roll', $segment['roll']);
                $row->setAttribute('actual_meter', $actualMeter);
                $row->setAttribute('actual_roll', $actualRoll);
                $row->setAttribute('repair_actual_meter', $repairActualMeter);
                $row->setAttribute('repair_actual_roll', $repairActualRoll);
                $row->setAttribute('repair_remark', $repairRemark);
                $row->setAttribute('repair_notes', $repairNotes);
                $row->setAttribute('display_continuation', $index > 0);
                if ($index > 0) {
                    $row->setAttribute('actual_meter', null);
                    $row->setAttribute('actual_roll', null);
                    $row->setAttribute('repair_actual_meter', null);
                    $row->setAttribute('repair_actual_roll', null);
                    $row->setAttribute('repair_remark', null);
                    $row->setAttribute('repair_notes', '');
                    $row->setAttribute('fabric_actual_roll', null);
                    $row->setAttribute('fabric_actual_meter', null);
                    $row->setRelation('joinWip', null);
                }
                $events[] = [
                    'minute' => $segment['start_time'] ? $this->minute($segment['start_time']) : PHP_INT_MAX,
                    'priority' => 1,
                    'row' => $row,
                ];
            }

            if ($segments === []) {
                $row = clone $item;
                $row->setAttribute('actual_meter', $actualMeter);
                $row->setAttribute('actual_roll', $actualRoll);
                $row->setAttribute('repair_actual_meter', $repairActualMeter);
                $row->setAttribute('repair_actual_roll', $repairActualRoll);
                $row->setAttribute('repair_remark', $repairRemark);
                $row->setAttribute('repair_notes', $repairNotes);
                $events[] = ['minute' => PHP_INT_MAX, 'priority' => 1, 'row' => $row];
            }
        }

        return collect($events)
            ->sortBy(fn (array $event): string => sprintf('%08d-%d', $event['minute'], $event['priority']))
            ->values()
            ->map(function (array $event, int $index): SchProd {
                $event['row']->setAttribute('no_urut', $index + 1);

                return $event['row'];
            });
    }

    /**
     * @param array<int, array{minute: int, priority: int, row: SchProd}> $events
     * @param Collection<int, array{base_no_urut: int|string|null, label: string}> $urgentLabels
     * @param array<string, mixed> $configuration
     */
    private function appendSliceEvents(
        array &$events,
        SchProd $item,
        Collection $slices,
        ?Collection $fabricActuals,
        array &$displayedProductUids,
        Collection $urgentLabels,
        array &$pauseKeys,
        array $configuration,
    ): void {
        $uid = (string) ($item->product_uid ?? '');
        $actuals = $uid !== '' ? $fabricActuals?->get($uid) : null;
        $actuals = $actuals !== null
            ? $this->fabricActualsFor($item, $fabricActuals)
            : $this->storedFabricActuals($item);
        $actualMeter = $actuals['actual_meter'];
        $actualRoll = $actuals['actual_roll'];
        $repairActualMeter = $actuals['repair_actual_meter'];
        $repairActualRoll = $actuals['repair_actual_roll'];
        $repairRemark = $actuals['repair_remark'];
        $repairNotes = $actuals['repair_notes'];
        $actualShown = $uid === '' || ! isset($displayedProductUids[$uid]);
        if ($uid !== '') {
            $displayedProductUids[$uid] = true;
        }

        foreach ($slices as $sliceIndex => $slice) {
            if ($slice->segments->isNotEmpty()) {
                $segments = $this->mergeContiguousSegments($slice->segments->map(fn ($segment): array => [
                    'start_time' => substr((string) $segment->start_time, 0, 5),
                    'finish_time' => substr((string) $segment->finish_time, 0, 5),
                    'meter' => $segment->meter,
                    'roll' => $segment->roll,
                ])->all());
            } elseif (
                $slice->slice_type === SchProdSliceType::REGULAR
                && (int) $slice->slot_start === 1
                && (int) $slice->slot_end >= max((int) $item->roll, 1)
            ) {
                $segments = $this->splitLegacyProduct($item, $pauseKeys, $events, $configuration);
            } else {
                $segments = [[
                    'start_time' => $slice->start_time ? substr((string) $slice->start_time, 0, 5) : null,
                    'finish_time' => $slice->finish_time ? substr((string) $slice->finish_time, 0, 5) : null,
                    'meter' => $slice->meter,
                    'roll' => $slice->roll,
                ]];
            }

            if ($segments === []) {
                $segments = [[
                    'start_time' => $slice->start_time
                        ? substr((string) $slice->start_time, 0, 5)
                        : ($item->start_time ? substr((string) $item->start_time, 0, 5) : null),
                    'finish_time' => $slice->finish_time
                        ? substr((string) $slice->finish_time, 0, 5)
                        : ($item->finish_time ? substr((string) $item->finish_time, 0, 5) : null),
                    'meter' => $slice->meter ?? $item->meter,
                    'roll' => $slice->roll ?? $item->roll,
                ]];
            }

            foreach ($segments as $segmentIndex => $segment) {
                $row = clone $item;
                $row->setAttribute('start_time', $segment['start_time']);
                $row->setAttribute('finish_time', $segment['finish_time']);
                $row->setAttribute('meter', $segment['meter']);
                $row->setAttribute('roll', $segment['roll']);
                $row->setAttribute('is_urgent', $slice->slice_type === SchProdSliceType::URGENT);
                $row->setAttribute(
                    'display_no_urut',
                    $urgentLabels->get((int) $slice->getKey())['label'] ?? $slice->base_no_urut,
                );
                $isContinuation = ! $actualShown || $sliceIndex > 0 || $segmentIndex > 0;
                $row->setAttribute('actual_meter', $isContinuation ? null : $actualMeter);
                $row->setAttribute('actual_roll', $isContinuation ? null : $actualRoll);
                $row->setAttribute('repair_actual_meter', $isContinuation ? null : $repairActualMeter);
                $row->setAttribute('repair_actual_roll', $isContinuation ? null : $repairActualRoll);
                $row->setAttribute('repair_remark', $isContinuation ? null : $repairRemark);
                $row->setAttribute('repair_notes', $isContinuation ? '' : $repairNotes);
                $row->setAttribute('display_continuation', $isContinuation);
                if ($isContinuation) {
                    $row->setAttribute('fabric_actual_roll', null);
                    $row->setAttribute('fabric_actual_meter', null);
                    $row->setRelation('joinWip', null);
                } else {
                    $actualShown = false;
                }

                $events[] = [
                    'minute' => $segment['start_time'] ? $this->minute($segment['start_time']) : PHP_INT_MAX,
                    'priority' => 1,
                    'row' => $row,
                ];
            }
        }
    }

    /**
     * @return Collection<int, array{base_no_urut: int|string|null, label: string}>
     */
    private function urgentLabels(EloquentCollection $items): Collection
    {
        $nextSuffix = [];
        $reservedSuffixes = [];
        $labels = [];
        $slices = $items->flatMap(fn (SchProd $item) => $item->slices)
            ->sortBy('slice_order')
            ->values();
        $regularNumber = 0;
        foreach ($slices->where('slice_type', SchProdSliceType::URGENT) as $slice) {
            if ($slice->urgent_label_suffix) {
                $key = (string) $slice->anchor_product_uid.':'.(int) $slice->anchor_slot_no;
                $reservedSuffixes[$key][UrgentPositionLabel::suffixIndex($slice->urgent_label_suffix)] = true;
            }
        }

        foreach ($slices as $slice) {
            if ($slice->slice_type === SchProdSliceType::REGULAR) {
                $startNumber = $regularNumber + 1;
                $regularNumber += max((int) $slice->roll, 0);
                $labels[$slice->getKey()] = [
                    'base_no_urut' => $startNumber,
                    'label' => (string) $startNumber,
                ];

                continue;
            }

            $key = (string) $slice->anchor_product_uid.':'.(int) $slice->anchor_slot_no;
            if ($slice->urgent_label_suffix) {
                $suffix = $slice->urgent_label_suffix;
                $nextSuffix[$key] = max(
                    $nextSuffix[$key] ?? 1,
                    UrgentPositionLabel::suffixIndex($suffix) + 1,
                );
            } else {
                $suffixIndex = $nextSuffix[$key] ?? 1;
                while (isset($reservedSuffixes[$key][$suffixIndex])) {
                    $suffixIndex++;
                }
                $suffix = UrgentPositionLabel::suffixForIndex($suffixIndex);
                $nextSuffix[$key] = $suffixIndex + 1;
            }
            $labels[$slice->getKey()] = [
                'base_no_urut' => $regularNumber,
                'label' => $regularNumber.$suffix,
            ];
        }

        return collect($labels);
    }

    private function fabricActuals(EloquentCollection $items): ?Collection
    {
        if (! Schema::hasTable('join_fabric_scans') || ! Schema::hasColumn('join_fabric_scans', 'product_uid')) {
            return null;
        }

        $uids = $items->pluck('product_uid')->filter()->unique()->values();
        if ($uids->isEmpty()) {
            return collect();
        }

        $hasScanType = Schema::hasColumn('join_fabric_scans', 'scan_type');
        $productionCondition = $hasScanType
            ? "join_fabric_scans.scan_type = '".JoinFabricScanType::REGULAR."' AND "
            : '1 = 1 AND ';
        $manualCondition = $hasScanType
            ? "join_fabric_scans.scan_type = '".JoinFabricScanType::MANUAL."' AND "
            : '1 = 0 AND ';
        $hasRepairQuantity = Schema::hasColumn('join_fabric_scans', 'remark')
            && Schema::hasColumn('join_fabric_scans', 'repair_qty');
        $repairFlag = $hasRepairQuantity
            ? ($hasScanType
                ? "(join_fabric_scans.remark = 'repair' OR join_fabric_scans.scan_type = '".JoinFabricScanType::REPAIR."')"
                : "join_fabric_scans.remark = 'repair'")
            : ($hasScanType
                ? "join_fabric_scans.scan_type = '".JoinFabricScanType::REPAIR."'"
                : '1 = 0');
        $repairQuantity = $hasRepairQuantity
            ? 'COALESCE(join_fabric_scans.repair_qty, join_fabric_scans.qty_fabric)'
            : 'join_fabric_scans.qty_fabric';
        $repairCondition = $repairFlag.' AND ';
        if ($hasRepairQuantity) {
            $productionCondition .= "(join_fabric_scans.remark IS NULL OR join_fabric_scans.remark != 'repair') AND ";
        }

        $query = DB::table('join_fabric_scans')
            ->whereIn('product_uid', $uids)
            ->select('product_uid')
            ->selectRaw("SUM(CASE WHEN {$productionCondition}join_fabric_scans.canceled_at IS NULL THEN 1 ELSE 0 END) as regular_actual_roll")
            ->selectRaw("COALESCE(SUM(CASE WHEN {$productionCondition}join_fabric_scans.canceled_at IS NULL THEN join_fabric_scans.qty_fabric ELSE 0 END), 0) as regular_actual_meter")
            ->selectRaw("SUM(CASE WHEN {$repairCondition}join_fabric_scans.canceled_at IS NULL THEN 1 ELSE 0 END) as repair_actual_roll")
            ->selectRaw("COALESCE(SUM(CASE WHEN {$repairCondition}join_fabric_scans.canceled_at IS NULL THEN {$repairQuantity} ELSE 0 END), 0) as repair_actual_meter")
            ->selectRaw("SUM(CASE WHEN {$manualCondition}join_fabric_scans.canceled_at IS NULL THEN 1 ELSE 0 END) as manual_actual_roll")
            ->selectRaw("COALESCE(SUM(CASE WHEN {$manualCondition}join_fabric_scans.canceled_at IS NULL THEN join_fabric_scans.qty_fabric ELSE 0 END), 0) as manual_actual_meter")
            ->groupBy('product_uid');
        if (Schema::hasColumn('join_fabric_scans', 'deleted_at')) {
            $query->whereNull('join_fabric_scans.deleted_at');
        }

        $repairNotes = collect();
        if (Schema::hasColumn('join_fabric_scans', 'repair_note')) {
            $notesQuery = DB::table('join_fabric_scans')
                ->whereIn('product_uid', $uids)
                ->whereRaw($repairFlag)
                ->whereNull('canceled_at')
                ->whereNotNull('repair_note')
                ->where('repair_note', '!=', '')
                ->orderBy('scanned_at')
                ->orderBy('id');
            if (Schema::hasColumn('join_fabric_scans', 'deleted_at')) {
                $notesQuery->whereNull('deleted_at');
            }
            $repairNotes = $notesQuery->get(['product_uid', 'repair_note'])
                ->groupBy('product_uid')
                ->map(fn (Collection $notes): string => $notes->pluck('repair_note')->implode("\n"));
        }

        return $query->get()
            ->keyBy('product_uid')
            ->map(function (object $row) use ($repairNotes): array {
                $repairActualRoll = (int) $row->repair_actual_roll;
                $repairActualMeter = (float) $row->repair_actual_meter;

                return [
                    'regular_actual_roll' => (int) $row->regular_actual_roll,
                    'regular_actual_meter' => (float) $row->regular_actual_meter,
                    'repair_actual_roll' => $repairActualRoll,
                    'repair_actual_meter' => $repairActualMeter,
                    'repair_remark' => $this->formatRepairRemark($repairActualRoll, $repairActualMeter),
                    'repair_notes' => (string) $repairNotes->get((string) $row->product_uid, ''),
                    'manual_actual_roll' => (int) $row->manual_actual_roll,
                    'manual_actual_meter' => (float) $row->manual_actual_meter,
                ];
            });
    }

    /**
     * @return array{actual_meter: float|null, actual_roll: int|null, repair_actual_meter: float|null, repair_actual_roll: int|null, repair_remark: string|null, repair_notes: string}
     */
    private function fabricActualsFor(SchProd $item, ?Collection $fabricActuals): array
    {
        $uid = (string) ($item->product_uid ?? '');
        $actuals = $uid !== '' ? $fabricActuals?->get($uid) : null;
        if ($actuals === null) {
            return $this->storedFabricActuals($item);
        }

        $isTrial = $item->production_type === 'trial';
        $meter = (float) $actuals[$isTrial ? 'manual_actual_meter' : 'regular_actual_meter'];
        $roll = (int) $actuals[$isTrial ? 'manual_actual_roll' : 'regular_actual_roll'];

        return [
            'actual_meter' => $meter > 0 ? $meter : null,
            'actual_roll' => $roll > 0 ? $roll : null,
            'repair_actual_meter' => ! $isTrial && (float) $actuals['repair_actual_meter'] > 0
                ? (float) $actuals['repair_actual_meter']
                : null,
            'repair_actual_roll' => ! $isTrial && (int) $actuals['repair_actual_roll'] > 0
                ? (int) $actuals['repair_actual_roll']
                : null,
            'repair_remark' => ! $isTrial ? $actuals['repair_remark'] : null,
            'repair_notes' => ! $isTrial ? $actuals['repair_notes'] : '',
        ];
    }

    /**
     * @return array{actual_meter: float|null, actual_roll: int|null, repair_actual_meter: float|null, repair_actual_roll: int|null, repair_remark: string|null, repair_notes: string}
     */
    private function storedFabricActuals(SchProd $item): array
    {
        $meter = (float) ($item->fabric_actual_meter ?? 0);
        $roll = (int) ($item->fabric_actual_roll ?? 0);

        return [
            'actual_meter' => $meter > 0 ? $meter : null,
            'actual_roll' => $roll > 0 ? $roll : null,
            'repair_actual_meter' => null,
            'repair_actual_roll' => null,
            'repair_remark' => null,
            'repair_notes' => '',
        ];
    }

    private function formatRepairRemark(int $repairRolls, float $repairMeter): ?string
    {
        if ($repairRolls <= 0) {
            return null;
        }

        $meter = rtrim(rtrim(number_format($repairMeter, 2, '.', ''), '0'), '.');

        return $repairRolls === 1
            ? "Repair {$meter} M"
            : "Repair {$repairRolls}× · {$meter} M";
    }

    private function splitLegacyProduct(
        SchProd $item,
        array &$pauseKeys,
        array &$events,
        array $configuration,
    ): array {
        $start = $item->start_time ? substr((string) $item->start_time, 0, 5) : null;
        $finish = $item->finish_time ? substr((string) $item->finish_time, 0, 5) : null;
        if (! $start || ! $finish || $this->minute($finish) <= $this->minute($start)) {
            return [];
        }

        $startMinute = $this->minute($start);
        $finishMinute = $this->minute($finish);
        if ($finishMinute < $startMinute) {
            $finishMinute += 1440;
        }
        $cursor = $startMinute;
        $intervals = [];

        foreach ($configuration['pauses'] ?? [] as $pause) {
            if ($pause['always'] ?? false) {
                continue;
            }

            $pauseStart = $this->minute(
                $pause['start'],
                (int) ($pause['start_day_offset'] ?? 0),
            );
            $pauseEnd = $this->minute(
                $pause['end'],
                (int) ($pause['end_day_offset'] ?? 0),
            );
            if ($pauseStart >= $finishMinute || $pauseEnd <= $startMinute) {
                continue;
            }

            if ($cursor < $pauseStart) {
                $intervals[] = [
                    'start' => $cursor,
                    'finish' => min($pauseStart, $finishMinute),
                ];
            }
            $overlapStart = max($pauseStart, $startMinute);
            $overlapEnd = min($pauseEnd, $finishMinute);
            if ($overlapStart < $overlapEnd) {
                $key = $pause['start'].'|'.$pause['end'];
                if (! isset($pauseKeys[$key])) {
                    $events[] = [
                        'minute' => $pauseStart,
                        'priority' => 0,
                        'row' => $this->pauseRow($pause),
                    ];
                    $pauseKeys[$key] = true;
                }
                $cursor = $overlapEnd;
            }
        }

        if ($cursor < $finishMinute) {
            $intervals[] = ['start' => $cursor, 'finish' => $finishMinute];
        }

        $totalDuration = array_sum(array_map(
            fn (array $interval): int => $interval['finish'] - $interval['start'],
            $intervals,
        ));
        if ($totalDuration < 1) {
            return [];
        }

        $meterTotal = is_numeric($item->meter) ? (float) $item->meter : null;
        $rollTotal = is_numeric($item->roll) ? (int) $item->roll : null;
        $quantityPerRoll = is_numeric($item->qty_roll) && (float) $item->qty_roll > 0
            ? (float) $item->qty_roll
            : null;
        $remainingMeter = $meterTotal;
        $remainingRoll = $rollTotal;
        $segments = [];

        foreach ($intervals as $index => $interval) {
            $duration = $interval['finish'] - $interval['start'];
            $last = $index === array_key_last($intervals);
            $roll = $rollTotal === null
                ? null
                : ($last ? $remainingRoll : min(
                    $remainingRoll,
                    (int) round(($duration / $totalDuration) * $rollTotal),
                ));
            if (! $last && $quantityPerRoll !== null && $remainingMeter !== null) {
                $roll = min($roll, (int) floor(max($remainingMeter, 0) / $quantityPerRoll));
            }
            $meter = $last
                ? $remainingMeter
                : ($quantityPerRoll !== null && $meterTotal !== null && $roll !== null
                    ? round($roll * $quantityPerRoll, 2)
                    : ($meterTotal === null ? null : round(($duration / $totalDuration) * $meterTotal, 2)));

            if (($meter ?? 0) > 0 || ($roll ?? 0) > 0) {
                $segments[] = [
                    'start_time' => $this->formatTime($interval['start']),
                    'finish_time' => $this->formatTime($interval['finish']),
                    'meter' => $meter,
                    'roll' => $roll,
                ];
            }
            if ($remainingMeter !== null && $meter !== null) {
                $remainingMeter = round($remainingMeter - $meter, 2);
            }
            if ($remainingRoll !== null && $roll !== null) {
                $remainingRoll -= $roll;
            }
        }

        if ($segments !== []) {
            $lastIndex = array_key_last($segments);
            $segments[$lastIndex]['meter'] = $meterTotal === null
                ? null
                : round($meterTotal - collect($segments)->slice(0, $lastIndex)->sum('meter'), 2);
            $segments[$lastIndex]['roll'] = $rollTotal === null
                ? null
                : $rollTotal - (int) collect($segments)->slice(0, $lastIndex)->sum('roll');
        }

        return $segments;
    }

    private function configurationForShift(
        ?string $shift,
        ?string $overtimeStart = null,
        ?string $overtimeEnd = null,
        ?string $scheduleMode = null,
    ): array
    {
        $configuration = config('sch_prod', []);
        $resolvedMode = $scheduleMode ?? ($configuration['mode'] ?? 'one-shift');
        if ($scheduleMode === null
            && $overtimeStart !== null
            && $overtimeEnd !== null
            && substr((string) $overtimeStart, 0, 5) === '16:00'
            && substr((string) $overtimeEnd, 0, 5) === '24:00') {
            $resolvedMode = 'one-shift';
        }
        if ($resolvedMode === 'one-shift'
            && is_array($configuration['modes']['one-shift'] ?? null)) {
            $configuration = array_replace($configuration, $configuration['modes']['one-shift']);
        } elseif ($shift !== null && is_array($configuration['shifts'][$shift] ?? null)) {
            $configuration = array_replace($configuration, $configuration['shifts'][$shift]);
        }
        $configuration['mode'] = $resolvedMode;
        if ($resolvedMode !== 'one-shift'
            && $shift === 'Shift 2'
            && $overtimeStart !== null) {
            $configuration['overtime_start'] = $overtimeStart;
        }
        if ($resolvedMode !== 'one-shift'
            && $shift === 'Shift 2'
            && $overtimeEnd !== null) {
            $configuration['overtime_end'] = $overtimeEnd;
        }

        return $configuration;
    }

    /**
     * @param EloquentCollection<int, SchProd> $items
     * @param array<string, mixed> $configuration
     */
    private function latestProductFinishMinute(EloquentCollection $items, array $configuration): ?int
    {
        $startMinute = $this->minute((string) ($configuration['start_time'] ?? '07:30'));
        $finishMinutes = $items
            ->reject(fn (SchProd $item): bool => $item->row_type === 'break')
            ->map(fn (SchProd $item): ?int => $item->finish_time
                ? $this->minute(substr((string) $item->finish_time, 0, 5))
                : null)
            ->filter()
            ->map(fn (int $minute): int => $minute < $startMinute ? $minute + 1440 : $minute);

        return $finishMinutes->isEmpty() ? null : $finishMinutes->max();
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function shouldDisplayBreak(
        SchProd $item,
        array $configuration,
        ?int $latestProductFinishMinute,
    ): bool {
        $start = substr((string) $item->start_time, 0, 5);
        $pause = collect($configuration['pauses'] ?? [])
            ->first(fn (array $pause): bool => $pause['start'] === $start
                && $pause['label'] === $item->break_label);

        if ($pause === null) {
            return true;
        }

        if ($pause['always'] ?? false) {
            return true;
        }

        if ($latestProductFinishMinute === null) {
            return false;
        }

        $pauseStart = $this->minute(
            (string) $pause['start'],
            (int) ($pause['start_day_offset'] ?? 0),
        );

        return $latestProductFinishMinute > $pauseStart;
    }

    private function mergeContiguousSegments(array $segments): array
    {
        $merged = [];
        foreach ($segments as $segment) {
            $previousIndex = array_key_last($merged);
            if ($previousIndex !== null && $merged[$previousIndex]['finish_time'] === $segment['start_time']) {
                $merged[$previousIndex]['finish_time'] = $segment['finish_time'];
                $merged[$previousIndex]['meter'] = is_numeric($merged[$previousIndex]['meter']) && is_numeric($segment['meter'])
                    ? round((float) $merged[$previousIndex]['meter'] + (float) $segment['meter'], 2)
                    : null;
                $merged[$previousIndex]['roll'] = is_numeric($merged[$previousIndex]['roll']) && is_numeric($segment['roll'])
                    ? (int) $merged[$previousIndex]['roll'] + (int) $segment['roll']
                    : null;

                continue;
            }

            $merged[] = $segment;
        }

        return $merged;
    }

    private function pauseRow(array $pause): SchProd
    {
        $row = new SchProd;
        $row->setAttribute('row_type', 'break');
        $row->setAttribute('break_label', $pause['label']);
        $row->setAttribute('start_time', $pause['start']);
        $row->setAttribute('finish_time', $pause['end']);
        $row->setAttribute('meter', null);
        $row->setAttribute('roll', null);

        return $row;
    }

    private function minute(string $time, int $dayOffset = 0): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute + $dayOffset * 1440;
    }

    private function formatTime(int $minute): string
    {
        if ($minute === 1440) {
            return '24:00';
        }

        $normalized = (($minute % 1440) + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($normalized, 60), $normalized % 60);
    }
}
