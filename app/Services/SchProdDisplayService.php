<?php

namespace App\Services;

use App\Models\SchProd;
use App\Models\SchProdHeader;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class SchProdDisplayService
{
    public function prepare(Collection $headers): Collection
    {
        return $headers->each(function (SchProdHeader $header): void {
            $header->setRelation('displayRows', $this->rows($header->items));
        });
    }

    private function rows(EloquentCollection $items): Collection
    {
        $events = [];
        $pauseKeys = [];
        $fabricActuals = $this->fabricActuals($items);
        $displayedProductUids = [];

        foreach (config('sch_prod.pauses', []) as $pause) {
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

            $uid = (string) ($item->product_uid ?? '');
            $hasUidActuals = $uid !== '' && $fabricActuals?->has($uid);
            $isRepeatedUid = $uid !== '' && isset($displayedProductUids[$uid]);
            if ($uid !== '') {
                $displayedProductUids[$uid] = true;
            }
            $actualMeter = $hasUidActuals
                ? (float) ($fabricActuals->get($uid)['actual_meter'] ?? 0)
                : $item->fabric_actual_meter;
            $actualRoll = $hasUidActuals
                ? (int) ($fabricActuals->get($uid)['actual_roll'] ?? 0)
                : $item->fabric_actual_roll;
            if ($isRepeatedUid) {
                $actualMeter = null;
                $actualRoll = null;
            }

            $segments = $item->segments->isNotEmpty()
                ? $this->mergeContiguousSegments($item->segments->map(fn ($segment): array => [
                    'start_time' => substr((string) $segment->start_time, 0, 5),
                    'finish_time' => substr((string) $segment->finish_time, 0, 5),
                    'meter' => $segment->meter,
                    'roll' => $segment->roll,
                ])->all())
                : $this->splitLegacyProduct($item, $pauseKeys, $events);

            foreach ($segments as $index => $segment) {
                $row = clone $item;
                $row->setAttribute('start_time', $segment['start_time']);
                $row->setAttribute('finish_time', $segment['finish_time']);
                $row->setAttribute('meter', $segment['meter']);
                $row->setAttribute('roll', $segment['roll']);
                $row->setAttribute('actual_meter', $actualMeter);
                $row->setAttribute('actual_roll', $actualRoll);
                $row->setAttribute('display_continuation', $index > 0);
                if ($index > 0) {
                    $row->setAttribute('actual_meter', null);
                    $row->setAttribute('actual_roll', null);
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

    private function fabricActuals(EloquentCollection $items): ?Collection
    {
        if (! Schema::hasTable('join_fabric_scans') || ! Schema::hasColumn('join_fabric_scans', 'product_uid')) {
            return null;
        }

        $uids = $items->pluck('product_uid')->filter()->unique()->values();
        if ($uids->isEmpty()) {
            return collect();
        }

        return DB::table('join_fabric_scans')
            ->whereIn('product_uid', $uids)
            ->select('product_uid')
            ->selectRaw('SUM(CASE WHEN canceled_at IS NULL THEN 1 ELSE 0 END) as actual_roll')
            ->selectRaw('COALESCE(SUM(CASE WHEN canceled_at IS NULL THEN qty_fabric ELSE 0 END), 0) as actual_meter')
            ->groupBy('product_uid')
            ->get()
            ->keyBy('product_uid')
            ->map(fn (object $row): array => [
                'actual_roll' => (int) $row->actual_roll,
                'actual_meter' => (float) $row->actual_meter,
            ]);
    }

    private function splitLegacyProduct(SchProd $item, array &$pauseKeys, array &$events): array
    {
        $start = $item->start_time ? substr((string) $item->start_time, 0, 5) : null;
        $finish = $item->finish_time ? substr((string) $item->finish_time, 0, 5) : null;
        if (! $start || ! $finish || $this->minute($finish) <= $this->minute($start)) {
            return [];
        }

        $startMinute = $this->minute($start);
        $finishMinute = $this->minute($finish);
        $cursor = $startMinute;
        $intervals = [];

        foreach (config('sch_prod.pauses', []) as $pause) {
            if ($pause['always'] ?? false) {
                continue;
            }

            $pauseStart = $this->minute($pause['start']);
            $pauseEnd = $this->minute($pause['end']);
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

    private function minute(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }

    private function formatTime(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
