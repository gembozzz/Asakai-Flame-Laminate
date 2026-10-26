<?php

namespace App\Services;

class SchProdTimeCalculator
{
    /**
     * @param array<int, array{roll: int|null, speed: int|float|string|null, meter?: int|float|string|null, qty_roll?: int|float|string|null}> $items
     * @return array{products: array<int, array{start_time: string|null, finish_time: string|null, time_status: string, segments: array<int, array{seq: int, start_time: string, finish_time: string, meter: float|null, roll: int|null}>}>, pauses: array<int, array{start_time: string, finish_time: string, label: string, class: string}>, finish_time: string|null, overtime: bool}
     */
    public function calculate(array $items): array
    {
        $startMinute = $this->minute((string) config('sch_prod.start_time', '07:30'));
        $overtimeEnd = $this->minute((string) config('sch_prod.overtime_end', '18:00'));
        $configuredPauses = collect(config('sch_prod.pauses', []))
            ->map(fn (array $pause): array => [
                ...$pause,
                'start_minute' => $this->minute($pause['start']),
                'end_minute' => $this->minute($pause['end']),
            ])
            ->sortBy('start_minute')
            ->values();
        $pauses = $configuredPauses
            ->filter(fn (array $pause): bool => $pause['always'] ?? false)
            ->map(fn (array $pause): array => $this->pauseResult($pause))
            ->all();
        $cursor = $startMinute;
        $blockedStatus = null;
        $products = [];
        $overtime = false;

        foreach ($items as $item) {
            if ($blockedStatus !== null) {
                $products[] = $this->emptyResult($blockedStatus);
                continue;
            }

            $roll = $item['roll'] ?? null;
            $speed = $item['speed'] ?? null;
            if (! is_numeric($roll) || (int) $roll < 1 || ! is_numeric($speed) || (float) $speed <= 0) {
                $blockedStatus = 'blocked';
                $products[] = $this->emptyResult('incomplete');
                continue;
            }

            $this->skipPauseAtCursor($cursor, $configuredPauses, $pauses);
            if ($cursor >= $overtimeEnd) {
                $blockedStatus = 'needs_reschedule';
                $overtime = true;
                $products[] = $this->emptyResult($blockedStatus);
                continue;
            }

            $duration = (int) ceil(((int) $roll / (float) $speed) * 60);
            $remaining = $duration;
            $rawSegments = [];

            while ($remaining > 0 && $cursor < $overtimeEnd) {
                $this->skipPauseAtCursor($cursor, $configuredPauses, $pauses);
                if ($cursor >= $overtimeEnd) {
                    break;
                }

                $nextPause = $configuredPauses->first(
                    fn (array $pause): bool => $pause['start_minute'] > $cursor,
                );
                $limit = min($nextPause['start_minute'] ?? $overtimeEnd, $overtimeEnd);
                $worked = min($remaining, $limit - $cursor);
                if ($worked <= 0) {
                    break;
                }

                $rawSegments[] = [
                    'start_minute' => $cursor,
                    'finish_minute' => $cursor + $worked,
                    'duration' => $worked,
                ];
                $cursor += $worked;
                $remaining -= $worked;
            }

            $segments = $this->allocateSegments($rawSegments, $duration, $item);
            if ($remaining > 0) {
                $blockedStatus = 'needs_reschedule';
                $overtime = true;
            }

            $products[] = [
                'start_time' => $rawSegments === [] ? null : $this->formatTime($rawSegments[0]['start_minute']),
                'finish_time' => $remaining > 0 || $rawSegments === []
                    ? null
                    : $this->formatTime($rawSegments[array_key_last($rawSegments)]['finish_minute']),
                'time_status' => $remaining > 0 ? 'needs_reschedule' : 'scheduled',
                'segments' => $segments,
            ];
        }

        $lastFinish = collect($products)->pluck('finish_time')->filter()->last();

        return [
            'products' => $products,
            'pauses' => collect($pauses)
                ->unique(fn (array $pause): string => $pause['start_time'].'|'.$pause['finish_time'])
                ->sortBy('start_time')
                ->values()
                ->all(),
            'finish_time' => $lastFinish,
            'overtime' => $overtime,
        ];
    }

    private function allocateSegments(array $rawSegments, int $totalDuration, array $item): array
    {
        if ($rawSegments === []) {
            return [];
        }

        $rollTotal = (int) $item['roll'];
        $meterTotal = is_numeric($item['meter'] ?? null) ? (float) $item['meter'] : null;
        $quantityPerRoll = is_numeric($item['qty_roll'] ?? null) && (float) $item['qty_roll'] > 0
            ? (float) $item['qty_roll']
            : null;
        $remainingRoll = $rollTotal;
        $remainingMeter = $meterTotal;
        $segments = [];

        foreach ($rawSegments as $index => $segment) {
            $last = $index === array_key_last($rawSegments);
            $roll = $last
                ? $remainingRoll
                : min($remainingRoll, (int) round(($segment['duration'] / $totalDuration) * $rollTotal));

            if (! $last && $quantityPerRoll !== null && $remainingMeter !== null) {
                $roll = min($roll, (int) floor(max($remainingMeter, 0) / $quantityPerRoll));
            }

            $meter = $last
                ? $remainingMeter
                : ($quantityPerRoll !== null && $meterTotal !== null
                    ? round($roll * $quantityPerRoll, 2)
                    : ($meterTotal === null ? null : round(($segment['duration'] / $totalDuration) * $meterTotal, 2)));

            if ($meter !== null) {
                $remainingMeter = round($remainingMeter - $meter, 2);
            }
            $remainingRoll -= $roll;

            if (($meter ?? 0) <= 0 && $roll <= 0) {
                continue;
            }

            $segments[] = [
                'seq' => count($segments) + 1,
                'start_time' => $this->formatTime($segment['start_minute']),
                'finish_time' => $this->formatTime($segment['finish_minute']),
                'meter' => $meter,
                'roll' => $roll,
            ];
        }

        if ($segments !== []) {
            $lastIndex = array_key_last($segments);
            $segments[$lastIndex]['meter'] = $meterTotal === null
                ? null
                : round($meterTotal - collect($segments)->slice(0, $lastIndex)->sum('meter'), 2);
            $segments[$lastIndex]['roll'] = $rollTotal - (int) collect($segments)->slice(0, $lastIndex)->sum('roll');
        }

        return $segments;
    }

    private function skipPauseAtCursor(int &$cursor, $configuredPauses, array &$pauses): void
    {
        foreach ($configuredPauses as $pause) {
            if ($cursor >= $pause['start_minute'] && $cursor < $pause['end_minute']) {
                $pauses[] = $this->pauseResult($pause);
                $cursor = $pause['end_minute'];
            }
        }
    }

    private function pauseResult(array $pause): array
    {
        return [
            'start_time' => $pause['start'],
            'finish_time' => $pause['end'],
            'label' => $pause['label'],
            'class' => $pause['class'],
        ];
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

    private function emptyResult(string $status): array
    {
        return [
            'start_time' => null,
            'finish_time' => null,
            'time_status' => $status,
            'segments' => [],
        ];
    }
}
