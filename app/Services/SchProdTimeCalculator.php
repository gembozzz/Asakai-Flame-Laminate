<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class SchProdTimeCalculator
{
    public function hasPauseGapBetweenSegments(iterable $segments): bool
    {
        $previousFinish = null;

        foreach ($this->standaloneSegments($segments) as $segment) {
            $start = substr((string) ($segment['process_start_time'] ?? $segment['start_time'] ?? ''), 0, 5);
            $finish = substr((string) ($segment['finish_time'] ?? ''), 0, 5);
            $startMinute = $this->minuteOrNull($start);
            $finishMinute = $this->minuteOrNull($finish);

            if ($previousFinish !== null && $startMinute !== null && $startMinute > $previousFinish) {
                return true;
            }

            $previousFinish = $finishMinute;
        }

        return false;
    }

    public function standaloneSegments(iterable $segments): array
    {
        $standaloneSegments = [];
        $pending = [
            'start_time' => null,
            'finish_time' => null,
            'preparation_minutes' => 0,
            'process_minutes' => 0,
        ];

        foreach ($segments as $segment) {
            $values = is_array($segment) ? $segment : $segment->toArray();
            $preparation = max(0, (int) ($values['preparation_minutes'] ?? 0));
            $process = max(0, (int) ($values['process_minutes'] ?? 0));
            $meter = is_numeric($values['meter'] ?? null) ? (float) $values['meter'] : 0;
            $roll = is_numeric($values['roll'] ?? null) ? (float) $values['roll'] : 0;
            $hasMeter = is_numeric($values['meter'] ?? null);
            $hasProductionOutput = $hasMeter ? $meter > 0 : $roll > 0;
            $start = substr((string) ($values['start_time'] ?? ''), 0, 5);
            $finish = substr((string) ($values['finish_time'] ?? ''), 0, 5);

            if ($process <= 0 || ! $hasProductionOutput) {
                $pending['start_time'] ??= $start;
                $pending['finish_time'] = $finish;
                $pending['preparation_minutes'] += $preparation;
                $pending['process_minutes'] += $process;

                continue;
            }

            $values['process_start_time'] = $values['process_start_time'] ?? $start;
            $values['start_time'] = $pending['start_time'] ?? $start;
            $values['preparation_minutes'] = $preparation + $pending['preparation_minutes'];
            $values['process_minutes'] = $process + $pending['process_minutes'];
            $values['duration_minutes'] = $values['preparation_minutes'] + $values['process_minutes'];
            $standaloneSegments[] = $values;
            $pending = [
                'start_time' => null,
                'finish_time' => null,
                'preparation_minutes' => 0,
                'process_minutes' => 0,
            ];
        }

        if ($standaloneSegments !== [] && ($pending['preparation_minutes'] > 0 || $pending['process_minutes'] > 0)) {
            $lastIndex = array_key_last($standaloneSegments);
            $standaloneSegments[$lastIndex]['preparation_minutes'] += $pending['preparation_minutes'];
            $standaloneSegments[$lastIndex]['process_minutes'] += $pending['process_minutes'];
            $standaloneSegments[$lastIndex]['duration_minutes'] =
                $standaloneSegments[$lastIndex]['preparation_minutes']
                + $standaloneSegments[$lastIndex]['process_minutes'];
            $standaloneSegments[$lastIndex]['finish_time'] = $pending['finish_time']
                ?: $standaloneSegments[$lastIndex]['finish_time'];
        }

        return $standaloneSegments;
    }

    /**
     * @param array<int, array{roll?: int|null, speed: int|float|string|null, meter?: int|float|string|null, preparation_menit?: int|string|null}> $items
     * @return array{products: array<int, array{start_time: string|null, finish_time: string|null, time_status: string, process_minutes: int|null, preparation_minutes: int, duration_minutes: int|null, segments: array<int, array{seq: int, segment_type: string, start_time: string, finish_time: string, meter: float|null, roll: int|null, preparation_minutes: int, process_minutes: int, duration_minutes: int}>}>, pauses: array<int, array{start_time: string, finish_time: string, label: string, class: string}>, finish_time: string|null, overtime: bool}
     */
    public function calculate(
        array $items,
        ?string $scheduleDate = null,
        ?string $shift = null,
        ?string $overtimeStart = null,
        ?string $overtimeEnd = null,
        ?string $scheduleMode = null,
    ): array
    {
        $configuration = $this->configurationForShift(
            $shift,
            $overtimeStart,
            $overtimeEnd,
            $scheduleMode,
        );
        $normalSchedule = $this->calculateAtStart(
            $items,
            $scheduleDate,
            $configuration,
            (string) ($configuration['start_time'] ?? '07:30'),
        );
        if (($scheduleMode ?? $configuration['mode'] ?? 'one-shift') !== 'one-shift'
            && $normalSchedule['overtime']
            && isset($configuration['overtime_start'])) {
            $overtimeSchedule = $this->calculateAtStart(
                $items,
                $scheduleDate,
                $configuration,
                (string) $configuration['overtime_start'],
            );
            $overtimeSchedule['overtime'] = true;

            return $overtimeSchedule;
        }

        return $normalSchedule;
    }

    /**
     * @param array<int, array{roll?: int|null, speed: int|float|string|null, meter?: int|float|string|null, preparation_menit?: int|string|null}> $items
     * @param array<string, mixed> $configuration
     * @return array{products: array<int, array{start_time: string|null, finish_time: string|null, time_status: string, process_minutes: int|null, preparation_minutes: int, duration_minutes: int|null, segments: array<int, array{seq: int, segment_type: string, start_time: string, finish_time: string, meter: float|null, roll: int|null, preparation_minutes: int, process_minutes: int, duration_minutes: int}>}>, pauses: array<int, array{start_time: string, finish_time: string, label: string, class: string}>, finish_time: string|null, overtime: bool}
     */
    private function calculateAtStart(
        array $items,
        ?string $scheduleDate,
        array $configuration,
        string $startTime,
    ): array {
        $startMinute = $this->minute($startTime);
        $regularEnd = isset($configuration['regular_end'])
            ? $this->minute(
                (string) $configuration['regular_end'],
                (int) ($configuration['regular_end_day_offset'] ?? 0),
            )
            : null;
        $overtimeEnd = isset($configuration['overtime_end'])
            ? $this->minute(
                (string) $configuration['overtime_end'],
                (int) ($configuration['overtime_end_day_offset'] ?? 0),
            )
            : PHP_INT_MAX;
        $isFriday = $scheduleDate !== null && Carbon::parse($scheduleDate)->isFriday();
        $configuredPauses = collect($configuration['pauses'] ?? [])
            ->map(function (array $pause) use ($isFriday): array {
                $fridayOverride = $pause['friday'] ?? [];
                unset($pause['friday']);

                return $isFriday ? array_replace($pause, $fridayOverride) : $pause;
            })
            ->map(fn (array $pause): array => [
                ...$pause,
                'start_minute' => $this->minute(
                    $pause['start'],
                    (int) ($pause['start_day_offset'] ?? 0),
                ),
                'end_minute' => $this->minute(
                    $pause['end'],
                    (int) ($pause['end_day_offset'] ?? 0),
                ),
            ])
            ->sortBy('start_minute')
            ->values();
        $pauses = $configuredPauses
            ->filter(fn (array $pause): bool => $pause['always'] ?? false)
            ->map(fn (array $pause): array => $this->pauseResult($pause))
            ->all();
        $cursor = $startMinute;
        $blockedStatus = null;
        $previousProductFinish = null;
        $products = [];

        foreach ($items as $index => $item) {
            $ignoreSavedContinuation = isset($configuration['mode'])
                && $configuration['mode'] === 'one-shift';
            if (! $ignoreSavedContinuation
                && (int) ($item['continuation_index'] ?? 0) > 0
                && is_string($item['start_time'] ?? null)
                && preg_match('/^\d{2}:\d{2}$/', $item['start_time'])) {
                $startMinute = $this->scheduleMinute($item['start_time'], $startMinute);
                $finishMinute = is_string($item['finish_time'] ?? null)
                    && preg_match('/^\d{2}:\d{2}$/', $item['finish_time'])
                    ? $this->minute($item['finish_time'])
                    : $startMinute + max(0, (int) ($item['process_minutes'] ?? 0))
                        + max(0, (int) ($item['preparation_menit'] ?? 0));
                $processMinutes = max(0, (int) ($item['process_minutes'] ?? 0));
                $preparationMinutes = max(0, (int) ($item['preparation_menit'] ?? 0));
                $products[] = [
                    'start_time' => $this->formatTime($startMinute),
                    'finish_time' => $this->formatTime($finishMinute),
                    'time_status' => 'scheduled',
                    'process_minutes' => $processMinutes,
                    'preparation_minutes' => $preparationMinutes,
                    'duration_minutes' => $processMinutes + $preparationMinutes,
                    'segments' => [[
                        'seq' => 1,
                        'segment_type' => 'process',
                        'start_time' => $this->formatTime($startMinute),
                        'finish_time' => $this->formatTime($finishMinute),
                        'meter' => $item['meter'] ?? null,
                        'roll' => $item['roll'] ?? null,
                        'preparation_minutes' => $preparationMinutes,
                        'process_minutes' => $processMinutes,
                        'duration_minutes' => $processMinutes + $preparationMinutes,
                    ]],
                ];
                $cursor = max($cursor, $finishMinute);
                $previousProductFinish = $finishMinute;
                $blockedStatus = null;
                continue;
            }
            if (($item['production_type'] ?? 'regular') === 'trial') {
                $manual = $this->trialResult($item, $cursor, $previousProductFinish, $index);
                $products[] = $manual['result'];
                $cursor = $manual['finish_minute'];
                $previousProductFinish = $manual['finish_minute'];
                $blockedStatus = null;
                foreach ($configuredPauses as $pause) {
                    if ($manual['start_minute'] < $pause['end_minute']
                        && $manual['finish_minute'] > $pause['start_minute']) {
                        $pauses[] = $this->pauseResult($pause);
                    }
                }

                continue;
            }

            if ($blockedStatus !== null) {
                $products[] = $this->emptyResult($blockedStatus);
                continue;
            }

            $manualProcess = $this->requiresManualProcess($item);
            $meter = $item['meter'] ?? null;
            $speed = $item['speed'] ?? null;
            $manualProcessDuration = $manualProcess && is_numeric($item['process_minutes'] ?? null)
                ? max(0, (int) $item['process_minutes'])
                : null;
            if ($manualProcess
                ? $manualProcessDuration === null || $manualProcessDuration === 0
                : ! is_numeric($meter) || (float) $meter <= 0 || ! is_numeric($speed) || (float) $speed <= 0) {
                $blockedStatus = 'blocked';
                $products[] = $this->emptyResult('incomplete');
                continue;
            }

            $this->skipPauseAtCursor($cursor, $configuredPauses, $pauses);
            $meter = is_numeric($meter) && (float) $meter > 0
                ? (int) round((float) $meter)
                : null;
            $processDuration = $manualProcessDuration ?? $this->safeCeil($meter / (float) $speed);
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
                    && $nextPause['start_minute'] - $cursor <= 3
                    && $remaining > $nextPause['start_minute'] - $cursor) {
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
            $products[] = [
                'start_time' => $rawSegments === [] ? null : $this->formatTime($rawSegments[0]['start_minute']),
                'finish_time' => $remaining > 0 || $rawSegments === []
                    ? null
                    : $this->formatTime($rawSegments[array_key_last($rawSegments)]['finish_minute']),
                'time_status' => 'scheduled',
                'process_minutes' => $processDuration,
                'preparation_minutes' => $totalPreparation,
                'duration_minutes' => $duration,
                'segments' => $segments,
            ];
            $previousProductFinish = $rawSegments === []
                ? $previousProductFinish
                : $rawSegments[array_key_last($rawSegments)]['finish_minute'];
        }

        $lastFinish = collect($products)->pluck('finish_time')->filter()->last();
        $lastFinishMinute = $previousProductFinish;
        foreach ($configuredPauses as $index => $pause) {
            $previousPause = $configuredPauses[$index - 1] ?? null;
            $showWithPrevious = ($pause['show_with_previous'] ?? false)
                && $previousPause !== null
                && collect($pauses)->contains(
                    fn (array $visiblePause): bool => $visiblePause['start_time'] === $previousPause['start']
                        && $visiblePause['finish_time'] === $previousPause['end'],
                );

            $reachedPause = $regularEnd !== null
                && $pause['start_minute'] >= $regularEnd
                    ? $lastFinishMinute !== null && $lastFinishMinute > $pause['start_minute']
                    : $lastFinishMinute !== null
                        && $lastFinishMinute >= $pause['start_minute'] - 1;

            if (($pause['always'] ?? false)
                || $lastFinishMinute === null
                || (!$reachedPause && !$showWithPrevious)) {
                continue;
            }

            $pauses[] = $this->pauseResult($pause);
        }

        return [
            'products' => $products,
            'pauses' => collect($pauses)
                ->unique(fn (array $pause): string => $pause['start_time'].'|'.$pause['finish_time'])
                ->sortBy('start_time')
                ->values()
                ->all(),
            'finish_time' => $lastFinish,
            'overtime' => $regularEnd !== null && $cursor > $regularEnd,
        ];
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
            && $overtimeStart === '16:00'
            && $overtimeEnd !== null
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

    private function urgentOvertimeMinutes(array $items): int
    {
        $extension = 0;
        foreach ($items as $item) {
            if (! filter_var($item['is_urgent'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            if (($item['production_type'] ?? 'regular') === 'trial') {
                $processMinutes = max(0, (int) ($item['process_minutes'] ?? 0));
            } elseif ($this->requiresManualProcess($item)) {
                $processMinutes = max(0, (int) ($item['process_minutes'] ?? 0));
            } else {
                $meter = $item['meter'] ?? null;
                $speed = $item['speed'] ?? null;
                $processMinutes = is_numeric($meter) && (float) $meter > 0
                    && is_numeric($speed) && (float) $speed > 0
                    ? $this->safeCeil((float) $meter / (float) $speed)
                    : 0;
            }

            $preparation = is_array($item['preparation_segments'] ?? null)
                ? array_sum(array_map(
                    static fn ($minutes): int => max(0, (int) $minutes),
                    $item['preparation_segments'],
                ))
                : max(0, (int) ($item['preparation_menit'] ?? 0));
            $extension += $processMinutes + $preparation;
        }

        return $extension;
    }

    /**
     * @return array{result: array<string, mixed>, start_minute: int, finish_minute: int}
     */
    private function trialResult(array $item, int $cursor, ?int $previousFinish, int $index): array
    {
        $start = $this->scheduleMinute($item['start_time'] ?? null, $cursor);
        $preparation = is_numeric($item['preparation_menit'] ?? null)
            ? max(0, (int) $item['preparation_menit'])
            : 0;
        $process = is_numeric($item['process_minutes'] ?? null)
            ? max(0, (int) $item['process_minutes'])
            : null;
        if ($process === null || $process === 0) {
            if (($item['allow_unscheduled_trial'] ?? false) === true) {
                return [
                    'result' => [
                        'start_time' => null,
                        'finish_time' => null,
                        'time_status' => 'scheduled',
                        'process_minutes' => 0,
                        'preparation_minutes' => 0,
                        'duration_minutes' => null,
                        'segments' => [],
                    ],
                    'start_minute' => $cursor,
                    'finish_minute' => $cursor,
                ];
            }

            throw ValidationException::withMessages([
                "items.$index.process_minutes" => 'Isi durasi proses untuk baris Trial.',
            ]);
        }

        $duration = $preparation + $process;
        $finish = $start + $duration;

        if ($previousFinish !== null && $start < $previousFinish) {
            throw ValidationException::withMessages([
                "items.$index.start_time" => 'Waktu Trial bertumpang tindih dengan baris sebelumnya.',
            ]);
        }

        $duration = $finish - $start;
        $formattedStart = $this->formatTime($start);
        $formattedFinish = $this->formatTime($finish);

        return [
            'start_minute' => $start,
            'finish_minute' => $finish,
            'result' => [
                'start_time' => $formattedStart,
                'finish_time' => $formattedFinish,
                'time_status' => 'scheduled',
                'process_minutes' => $process,
                'preparation_minutes' => $preparation,
                'duration_minutes' => $duration,
                'segments' => [[
                    'seq' => 1,
                    'segment_type' => 'process',
                    'start_time' => $formattedStart,
                    'finish_time' => $formattedFinish,
                    'meter' => $item['meter'] ?? null,
                    'roll' => $item['roll'] ?? null,
                    'preparation_minutes' => $preparation,
                    'process_minutes' => $process,
                    'duration_minutes' => $duration,
                ]],
            ],
        ];
    }

    private function minuteOrNull(mixed $time): ?int
    {
        if (! is_string($time) || ! preg_match('/^\d{2}:\d{2}$/', $time)) {
            return null;
        }

        return $this->minute($time);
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

    /**
     * @param \Illuminate\Support\Collection<int, array<string, mixed>> $configuredPauses
     * @param array<int, array{start_time: string, finish_time: string, label: string, class: string}> $pauses
     */
    private function skipPauseAtCursor(int &$cursor, Collection $configuredPauses, array &$pauses): void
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

    private function minute(string $time, int $dayOffset = 0): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute + $dayOffset * 1440;
    }

    private function scheduleMinute(mixed $time, int $referenceMinute): int
    {
        $minute = $this->minuteOrNull($time);
        if ($minute === null) {
            return $referenceMinute;
        }

        return $minute < $referenceMinute ? $minute + 1440 : $minute;
    }

    private function requiresManualProcess(array $item): bool
    {
        $hasPositiveValue = static fn ($value): bool => is_numeric($value) && (float) $value > 0;

        return (array_key_exists('no_setting', $item) && trim((string) $item['no_setting']) === '')
            || (array_key_exists('qty_roll', $item) && ! $hasPositiveValue($item['qty_roll']))
            || ! $hasPositiveValue($item['meter'] ?? null)
            || ! $hasPositiveValue($item['speed'] ?? null);
    }

    private function formatTime(int $minute): string
    {
        if ($minute === 1440) {
            return '24:00';
        }

        $normalized = (($minute % 1440) + 1440) % 1440;

        return sprintf('%02d:%02d', intdiv($normalized, 60), $normalized % 60);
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
