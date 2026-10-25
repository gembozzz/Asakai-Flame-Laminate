<?php

namespace App\Services;

class SchProdTimeCalculator
{
    private const START_MINUTE = 7 * 60 + 30;

    private const OVERTIME_END_MINUTE = 18 * 60;

    private const BREAKS = [
        [10 * 60, 10 * 60 + 25],
        [12 * 60 + 5, 13 * 60 + 20],
        [16 * 60, 16 * 60 + 25],
    ];

    /**
     * @param array<int, array{roll: int|null, speed: int|float|string|null}> $items
     * @return array<int, array{start_time: string|null, finish_time: string|null, time_status: string}>
     */
    public function calculate(array $items): array
    {
        $cursor = self::START_MINUTE;
        $blockedStatus = null;
        $results = [];

        foreach ($items as $item) {
            if ($blockedStatus !== null) {
                $results[] = $this->emptyResult($blockedStatus);
                continue;
            }

            $roll = $item['roll'];
            $speed = $item['speed'];
            if (! is_numeric($roll) || (int) $roll < 1 || ! is_numeric($speed) || (float) $speed <= 0) {
                $blockedStatus = 'blocked';
                $results[] = $this->emptyResult('incomplete');
                continue;
            }

            $cursor = $this->movePastBreak($cursor);
            if ($cursor >= self::OVERTIME_END_MINUTE) {
                $blockedStatus = 'needs_reschedule';
                $results[] = $this->emptyResult($blockedStatus);
                continue;
            }

            $start = $cursor;
            $remaining = (int) ceil(((int) $roll / (float) $speed) * 60);

            while ($remaining > 0 && $cursor < self::OVERTIME_END_MINUTE) {
                $cursor = $this->movePastBreak($cursor);
                if ($cursor >= self::OVERTIME_END_MINUTE) {
                    break;
                }

                $nextBreakStart = $this->nextBreakStart($cursor);
                $available = min($nextBreakStart, self::OVERTIME_END_MINUTE) - $cursor;
                $worked = min($remaining, $available);
                $cursor += $worked;
                $remaining -= $worked;
            }

            if ($remaining > 0) {
                $blockedStatus = 'needs_reschedule';
                $results[] = [
                    'start_time' => $this->formatTime($start),
                    'finish_time' => null,
                    'time_status' => $blockedStatus,
                ];
                continue;
            }

            $results[] = [
                'start_time' => $this->formatTime($start),
                'finish_time' => $this->formatTime($cursor),
                'time_status' => 'scheduled',
            ];
        }

        return $results;
    }

    private function movePastBreak(int $minute): int
    {
        foreach (self::BREAKS as [$start, $end]) {
            if ($minute >= $start && $minute < $end) {
                return $end;
            }
        }

        return $minute;
    }

    private function nextBreakStart(int $minute): int
    {
        foreach (self::BREAKS as [$start]) {
            if ($start > $minute) {
                return $start;
            }
        }

        return self::OVERTIME_END_MINUTE;
    }

    private function formatTime(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }

    /**
     * @return array{start_time: null, finish_time: null, time_status: string}
     */
    private function emptyResult(string $status): array
    {
        return [
            'start_time' => null,
            'finish_time' => null,
            'time_status' => $status,
        ];
    }
}
