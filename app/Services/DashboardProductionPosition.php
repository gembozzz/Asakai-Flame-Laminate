<?php

namespace App\Services;

use Carbon\CarbonImmutable;

class DashboardProductionPosition
{
    public function resolve(
        array $items,
        CarbonImmutable $scheduleDate,
        CarbonImmutable $today,
        CarbonImmutable $now,
        ?float $lineActual = null,
        ?int $latestScannedItemIndex = null,
        bool $hasScansToday = false,
        int $nextItemToleranceMinutes = 15,
    ): array {
        $isCurrentDate = $scheduleDate->toDateString() === $today->toDateString();
        $isFutureDate = $scheduleDate->toDateString() > $today->toDateString();
        $timeline = $this->timeline($items);
        $currentMinute = $this->currentMinute($scheduleDate, $now, $timeline);
        $productionIndexes = [];

        foreach ($items as $index => &$item) {
            $item['is_production'] = (bool) ($item['is_production'] ?? false);
            $item['is_running'] = false;
            $item['is_schedule_now'] = false;
            $item['is_estimated'] = false;
            $item['schedule_note'] = null;
            $item['late_by'] = null;
            if ($item['is_production']) {
                $productionIndexes[] = $index;
            }
        }
        unset($item);

        $runningIndex = null;
        $isEstimated = false;
        $scheduleIndex = null;
        if ($isCurrentDate) {
            foreach ($productionIndexes as $index) {
                $interval = $timeline[$index] ?? null;
                if ($interval === null) {
                    continue;
                }

                if ($scheduleIndex === null
                    && $interval['start'] <= $currentMinute
                    && $currentMinute < $interval['finish']) {
                    $scheduleIndex = $index;
                }
            }

            if ($latestScannedItemIndex !== null
                && in_array($latestScannedItemIndex, $productionIndexes, true)
                && (float) ($items[$latestScannedItemIndex]['actual'] ?? 0)
                    < (float) ($items[$latestScannedItemIndex]['meter'] ?? 0)) {
                $runningIndex = $latestScannedItemIndex;
            } elseif ($latestScannedItemIndex !== null
                && in_array($latestScannedItemIndex, $productionIndexes, true)) {
                $latestPosition = array_search($latestScannedItemIndex, $productionIndexes, true);
                foreach (array_slice($productionIndexes, $latestPosition + 1) as $index) {
                    if ((float) ($items[$index]['actual'] ?? 0) >= (float) ($items[$index]['meter'] ?? 0)) {
                        continue;
                    }

                    $interval = $timeline[$index] ?? null;
                    if ($interval !== null
                        && $interval['start'] <= $currentMinute + max(0, $nextItemToleranceMinutes)) {
                        $runningIndex = $index;
                    }
                    break;
                }
            } elseif (! $hasScansToday) {
                foreach ($productionIndexes as $index) {
                    $interval = $timeline[$index] ?? null;
                    if ($interval !== null
                        && $interval['start'] <= $currentMinute
                        && (float) ($items[$index]['actual'] ?? 0) < (float) ($items[$index]['meter'] ?? 0)) {
                        $runningIndex = $index;
                        $isEstimated = true;
                        break;
                    }
                }
            }
        }

        $counts = [
            'Selesai' => 0,
            'Berjalan' => 0,
            'Terlewat' => 0,
            'Terlambat' => 0,
            'Menunggu' => 0,
            'Ditunda' => 0,
        ];
        $missedMeters = 0.0;
        $runningPosition = $runningIndex === null
            ? null
            : array_search($runningIndex, $productionIndexes, true);
        foreach ($productionIndexes as $index) {
            $item = &$items[$index];
            $target = (float) ($item['meter'] ?? 0);
            $actual = (float) ($item['actual'] ?? 0);
            $itemPosition = array_search($index, $productionIndexes, true);

            if ($isFutureDate) {
                $item['status'] = 'Menunggu';
            } elseif ($actual >= $target) {
                $item['status'] = 'Selesai';
            } elseif (! $isCurrentDate) {
                $item['status'] = 'Terlewat';
            } elseif ($index === $runningIndex) {
                $item['status'] = 'Berjalan';
                $item['is_running'] = true;
                $item['is_estimated'] = $isEstimated;
                $finish = $timeline[$index]['finish'] ?? null;
                if ($finish !== null && $currentMinute > $finish) {
                    $lateMinutes = max(1, (int) floor($currentMinute - $finish));
                    $item['late_by'] = $this->durationLabel($lateMinutes);
                }
            } elseif ($runningPosition !== null && $itemPosition < $runningPosition) {
                $item['status'] = 'Terlewat';
            } else {
                $finish = $timeline[$index]['finish'] ?? null;
                $item['status'] = $finish !== null && $finish <= $currentMinute
                    ? 'Terlambat'
                    : 'Menunggu';
            }

            if ($item['status'] === 'Terlewat') {
                $missedMeters += max(0.0, $target - $actual);
            }
            if ($index === $scheduleIndex) {
                $item['is_schedule_now'] = true;
                $item['schedule_note'] = $index === $runningIndex
                    ? 'Sesuai jadwal'
                    : 'Seharusnya berjalan';
            }
            $counts[$item['status']]++;
            unset($item);
        }

        $schedulePosition = $scheduleIndex === null
            ? null
            : $this->schedulePosition($items[$scheduleIndex], $scheduleIndex === $runningIndex);
        $lineStatus = $this->lineStatus(
            $items,
            $productionIndexes,
            $timeline,
            $currentMinute,
            $isCurrentDate,
            $isFutureDate,
            $lineActual,
        );
        $lineActivity = $this->lineActivity(
            $items,
            $productionIndexes,
            $timeline,
            $runningIndex,
            $currentMinute,
            $isCurrentDate,
            $isFutureDate,
        );

        return [
            'items' => $items,
            'item_counts' => $counts,
            'missed_meters' => round($missedMeters, 2),
            'running_item' => $runningIndex === null ? null : $items[$runningIndex],
            'schedule_position' => $schedulePosition,
            'schedule_now_time' => $isCurrentDate ? $now->format('H:i') : null,
            'is_estimated_running' => $isEstimated && $runningIndex !== null,
            'line_status' => $lineStatus,
            'line_activity' => $lineActivity,
        ];
    }

    private function timeline(array $items): array
    {
        $timeline = [];
        $previousStart = null;

        foreach ($items as $index => $item) {
            $rawStart = $this->minute((string) ($item['start'] ?? ''));
            $rawFinish = $this->minute((string) ($item['finish'] ?? ''));
            if ($rawStart === null || $rawFinish === null) {
                continue;
            }

            $start = $rawStart;
            while ($previousStart !== null && $start < $previousStart) {
                $start += 1440;
            }
            $dayOffset = intdiv($start, 1440) * 1440;
            $finish = $rawFinish + $dayOffset;
            if ($finish < $start) {
                $finish += 1440;
            }

            $timeline[$index] = ['start' => $start, 'finish' => $finish];
            $previousStart = $start;
        }

        return $timeline;
    }

    private function currentMinute(CarbonImmutable $scheduleDate, CarbonImmutable $now, array $timeline): float
    {
        $minute = ((int) $now->format('H') * 60)
            + (int) $now->format('i')
            + ((int) $now->format('s') / 60);
        $crossesMidnight = false;
        foreach ($timeline as $interval) {
            if ($interval['finish'] >= 1440) {
                $crossesMidnight = true;
                break;
            }
        }

        if ($crossesMidnight && $now->toDateString() > $scheduleDate->toDateString()) {
            $minute += 1440;
        }

        return $minute;
    }

    private function lineStatus(
        array $items,
        array $productionIndexes,
        array $timeline,
        float $currentMinute,
        bool $isCurrentDate,
        bool $isFutureDate,
        ?float $lineActual,
    ): array {
        if (! $isCurrentDate) {
            $label = $isFutureDate ? 'Jadwal mendatang' : 'Tanggal lampau';

            return ['state' => $isFutureDate ? 'future' : 'past', 'label' => $label];
        }
        if ($productionIndexes === []) {
            return ['state' => 'empty', 'label' => 'Tidak ada jadwal produksi'];
        }

        $actual = $lineActual ?? array_sum(array_map(
            fn (int $index): float => max(0.0, (float) ($items[$index]['actual'] ?? 0)),
            $productionIndexes,
        ));
        $position = $this->scheduleMinuteForActual($items, $productionIndexes, $timeline, $actual);
        if ($position === null) {
            return ['state' => 'empty', 'label' => 'Tidak ada jadwal produksi'];
        }

        $delta = $currentMinute - $position;
        if ($delta < 0) {
            $label = 'Lebih cepat '.$this->durationLabel(max(1, (int) floor(abs($delta))))
                .' (setara jadwal '.$this->clock($position).')';
            $state = 'ahead';
        } elseif ($delta <= 5) {
            $label = 'Sesuai jadwal';
            $state = 'on-time';
        } else {
            $label = 'Tertinggal '.$this->durationLabel((int) floor($delta))
                .' (setara jadwal '.$this->clock($position).')';
            $state = 'late';
        }

        return [
            'state' => $state,
            'label' => $label,
            'delta_minutes' => round($delta, 2),
            'schedule_time' => $this->clock($position),
        ];
    }

    private function scheduleMinuteForActual(array $items, array $indexes, array $timeline, float $actual): ?float
    {
        $cumulative = 0.0;
        $position = null;
        $lastFinish = null;

        foreach ($indexes as $index) {
            $interval = $timeline[$index] ?? null;
            if ($interval === null || $interval['finish'] <= $interval['start']) {
                continue;
            }

            $target = max(0.0, (float) ($items[$index]['meter'] ?? 0));
            if ($actual < $cumulative - 0.000001) {
                break;
            }
            if (abs($actual - $cumulative) <= 0.000001) {
                $position = (float) $interval['start'];
            }

            $nextCumulative = $cumulative + $target;
            if ($actual > $cumulative && $actual < $nextCumulative) {
                $fraction = ($actual - $cumulative) / $target;

                return $interval['start'] + (($interval['finish'] - $interval['start']) * $fraction);
            }
            if ($actual >= $nextCumulative) {
                $position = (float) $interval['finish'];
            }
            $cumulative = $nextCumulative;
            $lastFinish = (float) $interval['finish'];
        }

        return $position ?? $lastFinish;
    }

    private function lineActivity(
        array $items,
        array $productionIndexes,
        array $timeline,
        ?int $runningIndex,
        float $currentMinute,
        bool $isCurrentDate,
        bool $isFutureDate,
    ): array {
        if ($runningIndex !== null) {
            return ['type' => 'running', 'label' => 'Sedang berjalan'];
        }
        if (! $isCurrentDate) {
            return [
                'type' => $isFutureDate ? 'future' : 'past',
                'label' => $isFutureDate ? 'Jadwal belum dimulai' : 'Tidak ada item berjalan untuk tanggal ini',
            ];
        }

        foreach ($items as $index => $item) {
            if (! ($item['is_break'] ?? false) || ! isset($timeline[$index])) {
                continue;
            }
            $interval = $timeline[$index];
            if ($interval['start'] <= $currentMinute && $currentMinute < $interval['finish']) {
                $label = trim((string) ($item['remark'] ?? '')) ?: 'BREAK';

                return ['type' => 'break', 'label' => 'Sedang '.$label];
            }
        }

        foreach ($productionIndexes as $index) {
            if ((float) ($items[$index]['actual'] ?? 0) >= (float) ($items[$index]['meter'] ?? 0)) {
                continue;
            }
            $interval = $timeline[$index] ?? null;
            if ($interval !== null && $interval['start'] > $currentMinute) {
                return [
                    'type' => 'waiting',
                    'label' => 'Menunggu item berikutnya '.(string) ($items[$index]['start'] ?? ''),
                ];
            }
        }

        return ['type' => 'waiting', 'label' => 'Menunggu item berikutnya'];
    }

    private function schedulePosition(array $item, bool $isRunning): array
    {
        return [
            'no' => (string) ($item['no'] ?? ''),
            'id' => (string) ($item['id'] ?? ''),
            'fabric' => (string) ($item['fabric'] ?? ''),
            'start' => (string) ($item['start'] ?? ''),
            'finish' => (string) ($item['finish'] ?? ''),
            'is_running' => $isRunning,
        ];
    }

    private function minute(string $time): ?int
    {
        if (! preg_match('/^(\d{1,2}):([0-5]\d)/', trim($time), $matches)) {
            return null;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }

    private function clock(float $minute): string
    {
        $rounded = ((int) round($minute) % 1440 + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($rounded, 60), $rounded % 60);
    }

    private function durationLabel(int $minutes): string
    {
        $minutes = max(0, $minutes);
        $hours = intdiv($minutes, 60);
        $remainder = $minutes % 60;

        return $hours > 0 ? $hours.'j '.$remainder.'m' : $remainder.'m';
    }
}
