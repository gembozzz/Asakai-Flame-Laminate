<?php

namespace App\Services;

class SchProdTimeCalculator
{
    /**
     * @param array<int, array{roll?: int|null, speed: int|float|string|null, meter?: int|float|string|null, preparation_menit?: int|string|null}> $items
     * @return array{products: array<int, array{start_time: string|null, finish_time: string|null, time_status: string, process_minutes: int|null, preparation_minutes: int, duration_minutes: int|null, segments: array<int, array{seq: int, segment_type: string, start_time: string, finish_time: string, meter: float|null, roll: int|null, preparation_minutes: int, process_minutes: int, duration_minutes: int}>}>, pauses: array<int, array{start_time: string, finish_time: string, label: string, class: string}>, finish_time: string|null, overtime: bool}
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

            $meter = $item['meter'] ?? null;
            $speed = $item['speed'] ?? null;
            if (! is_numeric($meter) || (float) $meter <= 0 || ! is_numeric($speed) || (float) $speed <= 0) {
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

            $meter = (int) round((float) $meter);
            $processDuration = $this->safeCeil($meter / (float) $speed);
            $preparationDuration = is_numeric($item['preparation_menit'] ?? null)
                ? max(0, (int) $item['preparation_menit'])
                : 0;
            $preparationPlan = array_values(array_map(
                static fn ($minutes): int => max(0, (int) $minutes),
                $item['preparation_segments'] ?? [$preparationDuration],
            ));
            $totalPreparation = array_sum($preparationPlan);
            $preparationRemaining = $totalPreparation;
            $processRemaining = $processDuration;
            $remaining = $preparationRemaining + $processRemaining;
            $rawSegments = [];
            $windowIndex = 0;
            $carriedPreparation = 0;

            while (($preparationRemaining > 0 || $processRemaining > 0) && $cursor < $overtimeEnd) {
                $beforePause = $cursor;
                $this->skipPauseAtCursor($cursor, $configuredPauses, $pauses);
                if ($cursor > $beforePause) {
                    $windowIndex++;
                }
                if ($cursor >= $overtimeEnd) {
                    break;
                }

                $nextPause = $configuredPauses->first(
                    fn (array $pause): bool => $pause['start_minute'] > $cursor,
                );
                $plannedPreparation = $preparationPlan[$windowIndex] ?? 0;
                $preparationPlan[$windowIndex] = 0;
                if ($nextPause !== null && $nextPause['start_minute'] - $cursor >= 1
                    && $nextPause['start_minute'] - $cursor <= 3) {
                    $pauses[] = $this->pauseResult($nextPause);
                    $carriedPreparation += $plannedPreparation;
                    $cursor = $nextPause['end_minute'];
                    $beforePause = $cursor;
                    $this->skipPauseAtCursor($cursor, $configuredPauses, $pauses);
                    $windowIndex++;
                    continue;
                }

                $limit = min($nextPause['start_minute'] ?? $overtimeEnd, $overtimeEnd);
                $available = $limit - $cursor;
                $preparationToSchedule = $carriedPreparation + $plannedPreparation;
                $workedPreparation = min($preparationToSchedule, $available);
                $carriedPreparation = $preparationToSchedule - $workedPreparation;
                $workedProcess = min($processRemaining, $available - $workedPreparation);
                $worked = $workedPreparation + $workedProcess;

                if ($worked === 0) {
                    if ($nextPause !== null) {
                        $cursor = $nextPause['start_minute'];
                        continue;
                    }
                    break;
                }

                $rawSegments[] = [
                    'start_minute' => $cursor,
                    'finish_minute' => $cursor + $worked,
                    'duration' => $worked,
                    'preparation_minutes' => $workedPreparation,
                    'process_minutes' => $workedProcess,
                ];
                $cursor += $worked;
                $preparationRemaining -= $workedPreparation;
                $processRemaining -= $workedProcess;
                $remaining = $preparationRemaining + $processRemaining;
            }

            $duration = $processDuration + $totalPreparation;
            $segments = $this->allocateSegments($rawSegments, $processDuration, $item);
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
                'process_minutes' => $processDuration,
                'preparation_minutes' => $totalPreparation,
                'duration_minutes' => $duration,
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

    private function allocateSegments(array $rawSegments, int $totalProcessDuration, array $item): array
    {
        if ($rawSegments === []) {
            return [];
        }

        $rollTotal = is_numeric($item['roll'] ?? null) ? (int) $item['roll'] : null;
        $meterTotal = is_numeric($item['meter'] ?? null) ? (int) round((float) $item['meter']) : null;
        $remainingRoll = $rollTotal;
        $remainingMeter = $meterTotal;
        $segments = [];
        $processSegmentCount = count(array_filter(
            $rawSegments,
            fn (array $segment): bool => $segment['process_minutes'] > 0,
        ));
        $processSegmentIndex = 0;

        foreach ($rawSegments as $segment) {
            $hasProcess = $segment['process_minutes'] > 0;
            $processSegmentIndex += $hasProcess ? 1 : 0;
            $lastProcessSegment = $hasProcess && $processSegmentIndex === $processSegmentCount;
            $roll = $rollTotal === null
                ? null
                : (! $hasProcess
                    ? 0
                    : ($lastProcessSegment
                        ? $remainingRoll
                        : min($remainingRoll, (int) round(($segment['process_minutes'] / $totalProcessDuration) * $rollTotal))));
            $meter = $meterTotal === null
                ? null
                : (! $hasProcess
                    ? 0
                    : ($lastProcessSegment
                        ? $remainingMeter
                        : min(
                            max($remainingMeter, 0),
                            (int) round(($segment['process_minutes'] / $totalProcessDuration) * $meterTotal),
                        )));
            if ($meter !== null) {
                $remainingMeter -= $meter;
            }
            if ($roll !== null) {
                $remainingRoll -= $roll;
            }
            $segments[] = [
                'seq' => count($segments) + 1,
                'segment_type' => 'process',
                'start_time' => $this->formatTime($segment['start_minute']),
                'finish_time' => $this->formatTime($segment['finish_minute']),
                'meter' => $meter,
                'roll' => $roll,
                'preparation_minutes' => $segment['preparation_minutes'],
                'process_minutes' => $segment['process_minutes'],
                'duration_minutes' => $segment['duration'],
            ];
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

    private function safeCeil(float $value): int
    {
        return (int) ceil(max(1, $value - 1e-9));
    }

    private function emptyResult(string $status): array
    {
        return [
            'start_time' => null,
            'finish_time' => null,
            'time_status' => $status,
            'process_minutes' => null,
            'preparation_minutes' => 0,
            'duration_minutes' => null,
            'segments' => [],
        ];
    }
}
