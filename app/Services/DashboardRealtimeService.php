<?php

namespace App\Services;

use App\Models\Downtime;
use App\Models\ItemMaster;
use App\Models\MaketoryScan;
use App\Models\SchProdHeader;
use App\Support\MaketoryProductionDay;
use App\Support\MaketoryShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DashboardRealtimeService
{
    public function __construct(
        private readonly MaketoryProductionDay $productionDay,
        private readonly MaketoryShift $shiftResolver,
        private readonly SchProdDisplayService $displayService,
        private readonly SchProdPrintFormatter $printFormatter,
        private readonly DashboardProductionPosition $productionPosition,
    ) {}

    public function get(?string $date = null, ?string $shift = null): array
    {
        $timezone = (string) config('maketory.timezone', 'Asia/Jakarta');
        $selectedDate = $date
            ? CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->startOfDay()
            : $this->productionDay->today();

        $headers = SchProdHeader::query()
            ->whereDate('schedule_date', $selectedDate->toDateString())
            ->whereNull('archived_at')
            ->with(['items' => fn ($query) => $query
                ->with(['joinWip', 'segments', 'slices.segments'])
                ->orderBy('start_time')
                ->orderBy('no_urut')])
            ->get();

        $availableShiftKeys = $headers->pluck('shift')->filter()->unique()->values();
        $availableShifts = $availableShiftKeys->map(function ($key): array {
            $key = (string) $key;
            $definition = $this->shiftResolver->definitions()[$this->maketoryShiftKey($key)] ?? null;

            return [
                'key' => $key,
                'label' => $definition['label'] ?? $key,
            ];
        })->sortBy('key')->values()->all();

        $isToday = $selectedDate->toDateString() === $this->productionDay->today()->toDateString();
        $selectedShift = $shift;
        if (! is_string($selectedShift) || ! $availableShiftKeys->contains($selectedShift)) {
            $active = $isToday ? $this->shiftResolver->active() : null;
            $selectedShift = $active ? (string) $active['key'] : ($availableShiftKeys->first());
            if ($selectedShift !== null && ! $availableShiftKeys->contains($selectedShift)) {
                $selectedShift = $availableShiftKeys->first();
            }
        }

        $header = $selectedShift === null
            ? null
            : $headers
                ->where('shift', (string) $selectedShift)
                ->sortByDesc('revisi')
                ->sortByDesc('id')
                ->first();

        $cacheKey = 'production-realtime:'.($selectedDate->toDateString()).':'.($selectedShift ?? 'none').':'.($header?->revisi ?? 'none');
        $ttl = max(1, (int) config('dashboard_realtime.cache_seconds', 5));

        return Cache::remember($cacheKey, now()->addSeconds($ttl), function () use (
            $selectedDate,
            $selectedShift,
            $availableShifts,
            $header,
            $timezone,
        ): array {
            if ($header === null) {
                return [
                    'meta' => [
                        'tanggal' => $selectedDate->toDateString(),
                        'shift' => null,
                        'revisi' => null,
                        'daftar_shift' => $availableShifts,
                        'waktu_server' => CarbonImmutable::now($timezone)->toIso8601String(),
                    ],
                    'kpi' => [
                        'target' => 0,
                        'actual' => 0,
                        'achievement' => 0,
                        'gap' => 0,
                        'scan_count' => 0,
                        'last_scan' => null,
                    ],
                    'hourly' => ['kategori' => [], 'target' => [], 'actual' => []],
                    'rows' => [],
                    'totals' => ['meter' => 0, 'roll' => 0, 'act' => 0],
                ];
            }

            $this->displayService->prepare(collect([$header]));
            $schedule = $this->printFormatter->prepare(collect([$header]))->first();
            $rows = array_values($schedule['rows']->all());

            $target = (float) $schedule['total_meter'];
            $actualQuery = MaketoryScan::query()->whereDate('scan_date', $selectedDate->toDateString());
            $this->shiftResolver->filter($actualQuery, $this->maketoryShiftKey($selectedShift));
            $actual = (float) (clone $actualQuery)->sum('qty');
            $actual = round($actual, 2);
            $scanCount = (clone $actualQuery)->count();
            $lastScan = (clone $actualQuery)->orderByDesc('scanned_at')->first();

            $achievement = $target > 0 ? round($actual / $target * 100, 1) : 0.0;
            $gap = max(0.0, round($target - $actual, 2));

            $definition = $this->shiftResolver->definitions()[
                $this->maketoryShiftKey((string) $selectedShift)
            ] ?? null;
            $start = $definition['start'] ?? ($rows[0]['start'] ?? '07:00');
            $finish = $definition['end'] ?? ($rows[array_key_last($rows)]['finish'] ?? $start);
            [$categories, $targetByHour] = $this->hourlyTarget($rows, $start, $finish);
            $actualByHour = $this->hourlyActual($selectedDate, (string) $selectedShift, $categories);

            $actTotal = 0.0;
            foreach ($rows as $row) {
                if (is_numeric($row['act'] ?? null)) {
                    $actTotal += (float) $row['act'];
                }
            }

            return [
                'meta' => [
                    'tanggal' => $selectedDate->toDateString(),
                    'shift' => (string) $selectedShift,
                    'revisi' => (int) $header->revisi,
                    'daftar_shift' => $availableShifts,
                    'waktu_server' => CarbonImmutable::now($timezone)->toIso8601String(),
                    'shift_label' => $definition['label'] ?? (string) $selectedShift,
                    'revisions' => range(0, (int) $header->revisi),
                    'date_label' => mb_strtoupper(CarbonImmutable::parse($selectedDate)->locale('id')->translatedFormat('l / d F Y'), 'UTF-8'),
                ],
                'kpi' => [
                    'target' => round($target, 2),
                    'actual' => $actual,
                    'achievement' => $achievement,
                    'gap' => $gap,
                    'scan_count' => $scanCount,
                    'last_scan' => $lastScan?->scanned_at?->toIso8601String(),
                ],
                'hourly' => [
                    'kategori' => $categories,
                    'target' => $targetByHour,
                    'actual' => $actualByHour,
                ],
                'rows' => $rows,
                'totals' => [
                    'meter' => round($target, 2),
                    'roll' => (int) $schedule['total_roll'],
                    'act' => round($actTotal, 2),
                ],
            ];
        });
    }

    public function production(?string $date = null): array
    {
        $timezone = (string) config('maketory.timezone', 'Asia/Jakarta');
        $now = CarbonImmutable::now($timezone);
        $selectedDate = $date
            ? CarbonImmutable::createFromFormat('Y-m-d', $date, $timezone)->startOfDay()
            : $this->productionDay->today();

        $base = $this->get($selectedDate->toDateString(), null);
        $meta = $base['meta'];
        $shift = $meta['shift'];
        $rows = $base['rows'];
        $schedule = (float) $base['kpi']['target'];
        $actualQuery = MaketoryScan::query()
            ->whereDate('scan_date', $selectedDate->toDateString());
        $actual = round((float) (clone $actualQuery)->sum('qty'), 2);
        $achievement = $schedule > 0 ? round($actual / $schedule * 100, 1) : null;
        $remaining = max(0.0, round($schedule - $actual, 2));
        $downtime = $this->downtimeForDate($selectedDate);

        $scanModels = (clone $actualQuery)
            ->orderByDesc('scanned_at')
            ->orderByDesc('id')
            ->get(['id', 'fabric_id', 'lot', 'qty', 'scanned_at']);

        $itemMasters = ItemMaster::query()
            ->whereIn('id_barang', $scanModels->pluck('fabric_id')->filter()->unique()->all())
            ->get(['id_barang', 'customer', 'fabric', 'color', 'ft'])
            ->keyBy('id_barang');

        $recentScans = $scanModels->take(1)->map(function (MaketoryScan $scan) use ($itemMasters, $timezone): array {
            $master = $itemMasters->get((string) $scan->fabric_id);
            $scannedAt = CarbonImmutable::instance($scan->scanned_at)->setTimezone($timezone);

            return [
                'scan_id' => (int) $scan->getKey(),
                'time' => $scannedAt->format('H:i:s'),
                'id' => (string) $scan->fabric_id,
                'lot' => (string) $scan->lot,
                'qty' => (float) $scan->qty,
                'customer' => (string) ($master?->customer ?? ''),
                'fabric' => (string) ($master?->fabric ?? ''),
                'color' => (string) ($master?->color ?? ''),
                'ft' => (string) ($master?->ft ?? ''),
            ];
        })->values()->all();

        $categories = $base['hourly']['kategori'];
        $planByHour = $base['hourly']['target'];
        $actualByHour = $this->hourlyActual($selectedDate, null, $categories);
        $hourly = [];
        $cumPlan = 0.0;
        $cumActual = 0.0;
        foreach ($categories as $index => $hour) {
            $plan = (float) ($planByHour[$index] ?? 0);
            $actualHour = $actualByHour[$index] === null ? null : (float) $actualByHour[$index];
            $cumPlan += $plan;
            $cumActual += $actualHour ?? 0;
            $hourValue = str_pad((string) $hour, 2, '0', STR_PAD_LEFT).':00';
            $status = 'gray';
            $isCurrent = $selectedDate->toDateString() === $this->productionDay->today()->toDateString()
                && (int) $now->format('H') === (int) $hour;

            if ($actualHour !== null) {
                $ratio = $plan > 0 ? $actualHour / $plan : 0;
                $status = $ratio >= 1 ? 'green' : ($ratio >= 0.8 ? 'amber' : 'red');
            } elseif ($plan <= 0) {
                $status = 'gray';
            }
            $hourly[] = [
                'hour' => $hourValue,
                'plan' => round($plan, 2),
                'actual' => $actualHour,
                'cum_plan' => round($cumPlan, 2),
                'cum_actual' => round($cumActual, 2),
                'status' => $status,
                'is_current' => $isCurrent,
            ];
        }

        $planToNow = 0.0;
        $isToday = $selectedDate->toDateString() === $this->productionDay->today()->toDateString();
        if ($isToday) {
            $currentMinute = (int) $now->format('H') * 60 + (int) $now->format('i');
            foreach ($rows as $row) {
                if (($row['is_break'] ?? false) || ! is_numeric($row['meter'] ?? null)) {
                    continue;
                }
                $startMinute = $this->minute((string) ($row['start'] ?? ''));
                $finishMinute = $this->minute((string) ($row['finish'] ?? ''));
                if ($startMinute < 0 || $finishMinute < 0) {
                    continue;
                }
                if ($finishMinute <= $startMinute) {
                    $finishMinute += 1440;
                }
                $elapsedStart = max($startMinute, $startMinute);
                $elapsedEnd = min($finishMinute, $currentMinute);
                if ($elapsedEnd > $elapsedStart) {
                    $planToNow += (float) $row['meter'] * ($elapsedEnd - $elapsedStart) / ($finishMinute - $startMinute);
                }
            }
            $planToNow = round($planToNow, 2);
        } else {
            $planToNow = $schedule;
        }

        $actualByFabric = (clone $actualQuery)
            ->selectRaw('fabric_id, SUM(qty) as qty')
            ->groupBy('fabric_id')
            ->get()
            ->mapWithKeys(fn (object $item): array => [(string) $item->fabric_id => (float) $item->qty]);

        $allocationMode = (string) config('dashboard.allocation_mode', 'nearest_time');
        if (! in_array($allocationMode, ['fifo', 'nearest_time'], true)) {
            throw new \InvalidArgumentException('Mode alokasi dashboard tidak didukung: '.$allocationMode);
        }
        $allocation = $this->allocateMaketoryScans(
            $rows,
            $scanModels->reverse()->values(),
            $selectedDate,
            $timezone,
            $allocationMode,
        );

        $items = [];
        $outsideActual = (clone $actualByFabric);
        foreach ($rows as $index => $row) {
            if ($row['is_break'] ?? false) {
                $items[] = [
                    'no' => '',
                    'start' => (string) $row['start'],
                    'finish' => (string) $row['finish'],
                    'id' => '',
                    'customer' => '',
                    'fabric' => '',
                    'color' => '',
                    'ft' => '',
                    'meter' => 0.0,
                    'roll' => 0,
                    'actual' => 0.0,
                    'progress' => 0.0,
                    'status' => 'Menunggu',
                    'remark' => (string) ($row['remark'] ?? ''),
                    'is_trial' => false,
                    'is_break' => true,
                    'is_production' => false,
                ];
                continue;
            }

            $fabricId = (string) ($row['id'] ?? '');
            $isTrial = (bool) ($row['is_trial'] ?? false);
            $target = is_numeric($row['meter'] ?? null) ? (float) $row['meter'] : 0.0;
            if ($isTrial) {
                $trialActual = $row['technical']['actual_meter'] ?? null;
                $itemActual = is_numeric($trialActual)
                    ? round(min($target, max(0.0, (float) $trialActual)), 2)
                    : 0.0;
            } else {
                $itemActual = round((float) ($allocation['actuals'][$index] ?? 0), 2);
                $outsideActual->forget($fabricId);
            }

            $items[] = [
                'no' => (string) ($row['no'] ?? ''),
                'start' => (string) ($row['start'] ?? ''),
                'finish' => (string) ($row['finish'] ?? ''),
                'id' => $fabricId,
                'customer' => (string) ($row['customer'] ?? ''),
                'fabric' => (string) ($row['fabric'] ?? ''),
                'color' => (string) ($row['color'] ?? ''),
                'ft' => (string) ($row['ft'] ?? ''),
                'foam' => (string) ($row['foam'] ?? ''),
                'size_foam' => (string) ($row['size_foam'] ?? ''),
                'tricot' => (string) ($row['tricot'] ?? ''),
                'setting' => (string) ($row['setting'] ?? ''),
                'meter' => $target,
                'roll' => (int) ($row['roll'] ?? 0),
                'actual' => $itemActual,
                'progress' => $target > 0 ? round(min(1, $itemActual / $target), 4) : 0,
                'status' => 'Menunggu',
                'remark' => (string) ($row['remark'] ?? ''),
                'is_trial' => $isTrial,
                'is_break' => false,
                'is_production' => $fabricId !== '',
            ];
        }

        foreach ($outsideActual as $fabricId => $outsideQty) {
            $outsideQty = (float) $outsideQty;
            if ($outsideQty <= 0) continue;
            $master = $itemMasters->get((string) $fabricId);
            $items[] = [
                'no' => '',
                'start' => '',
                'finish' => '',
                'id' => (string) $fabricId,
                'customer' => (string) ($master?->customer ?? ''),
                'fabric' => (string) ($master?->fabric ?? ''),
                'color' => (string) ($master?->color ?? ''),
                'ft' => (string) ($master?->ft ?? ''),
                'meter' => 0.0,
                'roll' => 0,
                'actual' => $outsideQty,
                'progress' => 0.0,
                'status' => 'Di luar schedule',
                'remark' => 'Di luar schedule',
                'is_trial' => false,
                'is_break' => false,
                'is_production' => false,
            ];
        }

        $byCustomer = collect($scanModels)->groupBy(function (MaketoryScan $scan) use ($itemMasters): string {
            $master = $itemMasters->get((string) $scan->fabric_id);
            return trim((string) ($master?->customer ?: 'Tidak diketahui'));
        })->map(fn ($scans, $customer): array => [
            'customer' => (string) $customer,
            'meter' => (float) $scans->sum('qty'),
        ])->sortByDesc('meter')->take(5)->values()->all();

        $lastScanMinutes = $scanModels->isEmpty()
            ? null
            : (int) CarbonImmutable::instance($scanModels->first()->scanned_at)
                ->setTimezone($timezone)
                ->diffInMinutes($now, true);
        $staleScanThreshold = max(0, (int) config('dashboard.stale_scan_minutes', 30));
        $isCurrentDate = $selectedDate->toDateString() === $this->productionDay->today()->toDateString();
        $rowKeys = array_keys($rows);
        $latestScannedItemIndex = $allocation['latest_row_key'] === null
            ? null
            : array_search($allocation['latest_row_key'], $rowKeys, true);
        if ($latestScannedItemIndex === false) {
            $latestScannedItemIndex = null;
        }

        $productionState = $this->productionPosition->resolve(
            $items,
            $selectedDate,
            $this->productionDay->today(),
            $now,
            $actual,
            $latestScannedItemIndex,
            $scanModels->isNotEmpty(),
            max(0, (int) config('dashboard.next_item_tolerance_min', 15)),
        );
        $items = $productionState['items'];

        return [
            'server_time' => $now->format('Y-m-d H:i:s'),
            'date' => $selectedDate->toDateString(),
            'shift' => $meta['shift_label'] ?? ($shift ? (string) $shift : '-'),
            'connection_ok' => true,
            'kpi' => [
                'schedule' => round($schedule, 2),
                'actual' => round($actual, 2),
                'achievement' => $achievement,
                'remaining' => $remaining,
                'scan_count' => (clone $actualQuery)->count(),
                'plan_to_now' => $planToNow,
                'delta_to_plan' => round($actual - $planToNow, 2),
            ],
            'hourly' => $hourly,
            'recent_scans' => $recentScans,
            'by_customer' => $byCustomer,
            'last_scan_minutes_ago' => $lastScanMinutes,
            'scan_is_stale' => $isCurrentDate
                && $lastScanMinutes !== null
                && $lastScanMinutes > $staleScanThreshold,
            'allocation_mode' => $allocationMode,
            'items' => $items,
            'item_counts' => $productionState['item_counts'],
            'missed_meters' => $productionState['missed_meters'],
            'running_item' => $productionState['running_item'],
            'schedule_position' => $productionState['schedule_position'],
            'schedule_now_time' => $productionState['schedule_now_time'],
            'line_status' => $productionState['line_status'],
            'line_activity' => $productionState['line_activity'],
            'downtime' => $downtime,
        ];
    }

    private function downtimeForDate(CarbonImmutable $date): array
    {
        $downtimes = Downtime::query()
            ->whereDate('tanggal', $date->toDateString())
            ->orderByDesc('start_time')
            ->orderByDesc('id')
            ->get([
                'machine',
                'faktor_4m1e',
                'problem',
                'start_time',
                'end_time',
                'duration_minutes',
                'loss_meter',
                'tanggal',
            ]);

        $factorTotals = collect(Downtime::FAKTOR_4M1E)
            ->mapWithKeys(fn (string $factor): array => [
                $factor => (int) $downtimes
                    ->where('faktor_4m1e', $factor)
                    ->sum('duration_minutes'),
            ])
            ->all();

        return [
            'tanggal' => $date->toDateString(),
            'total_duration_minutes' => (int) $downtimes->sum('duration_minutes'),
            'incident_count' => $downtimes->count(),
            'factor_totals' => $factorTotals,
            'items' => $downtimes->map(fn (Downtime $downtime): array => [
                'machine' => $downtime->machine,
                'faktor_4m1e' => $downtime->faktor_4m1e,
                'problem' => $downtime->problem,
                'start' => $downtime->start_time === null ? null : substr((string) $downtime->start_time, 0, 5),
                'end' => $downtime->end_time === null ? null : substr((string) $downtime->end_time, 0, 5),
                'duration' => $downtime->duration_minutes,
                'loss_meter' => $downtime->loss_meter === null ? null : (float) $downtime->loss_meter,
                'tanggal' => $downtime->tanggal->toDateString(),
            ])->all(),
        ];
    }

    /**
     * Hitung target per jam dengan membagi meter item secara proporsional per menit
     * pada rentang Start-Finish. Pembulatan per bucket menggunakan sisa pada jam terakhir
     * agar jumlah semua Target sama dengan total meter schedule.
     */
    public function hourlyTarget(array $rows, string $start, string $finish): array
    {
        $shiftStart = $this->minute($start);
        $shiftEnd = $this->minute($finish);
        if ($shiftEnd <= $shiftStart) {
            $shiftEnd += 1440;
        }

        $scheduledRows = [];
        $rangeEnd = $shiftEnd;
        foreach ($rows as $row) {
            if (($row['is_break'] ?? false) || ! is_numeric($row['meter'] ?? null)) {
                continue;
            }

            $itemStart = $this->minute((string) ($row['start'] ?? ''));
            $itemFinish = $this->minute((string) ($row['finish'] ?? ''));
            if ($itemStart < 0 || $itemFinish < 0) {
                continue;
            }
            if ($itemStart < $shiftStart) {
                $itemStart += 1440;
            }
            if ($itemFinish <= $itemStart) {
                $itemFinish += 1440;
            }

            $scheduledRows[] = [
                'start' => $itemStart,
                'finish' => $itemFinish,
                'meter' => (float) $row['meter'],
            ];
            $rangeEnd = max($rangeEnd, $itemFinish);
        }

        $categories = [];
        for ($minute = $shiftStart; $minute < $rangeEnd; $minute += 60) {
            $categories[] = sprintf('%02d', intdiv($minute, 60) % 24);
        }

        $targets = array_fill(0, count($categories), 0.0);
        $lastTargetIndex = null;
        foreach ($scheduledRows as $row) {
            $itemStart = $row['start'];
            $itemFinish = $row['finish'];
            $duration = max(1, $itemFinish - $itemStart);
            for ($index = 0; $index < count($categories); $index++) {
                $bucketStart = $shiftStart + $index * 60;
                $bucketFinish = $bucketStart + 60;
                $overlap = max(0, min($itemFinish, $bucketFinish) - max($itemStart, $bucketStart));
                if ($overlap > 0) {
                    $targets[$index] += $row['meter'] * $overlap / $duration;
                    $lastTargetIndex = $index;
                }
            }
        }

        $total = (float) array_sum(array_map(fn ($value) => (float) $value, $targets));
        $scheduleTotal = (float) array_sum(array_column($scheduledRows, 'meter'));
        if ($lastTargetIndex !== null) {
            $targets = array_map(fn ($value) => round((float) $value, 2), $targets);
            $roundedTotal = (float) array_sum($targets);
            $targets[$lastTargetIndex] = round(
                (float) $targets[$lastTargetIndex] + ($scheduleTotal - $roundedTotal),
                2,
            );
        }

        return [$categories, $targets];
    }

    /**
     * @return array{actuals: array<int|string, float>, latest_row_key: int|string|null}
     */
    private function allocateMaketoryScans(
        array $rows,
        Collection $scans,
        CarbonImmutable $scheduleDate,
        string $timezone,
        string $mode,
    ): array {
        $intervals = $this->scheduleIntervals($rows);
        $candidatesById = [];
        $actuals = [];
        $order = 0;

        foreach ($rows as $rowKey => $row) {
            $id = (string) ($row['id'] ?? '');
            $target = is_numeric($row['meter'] ?? null) ? max(0.0, (float) $row['meter']) : 0.0;
            if (($row['is_break'] ?? false)
                || ($row['is_trial'] ?? false)
                || trim($id) === ''
                || $target <= 0
                || ($row['override_state'] ?? null) === 'skipped') {
                continue;
            }

            $actuals[$rowKey] = 0.0;
            $candidatesById[$id][] = [
                'row_key' => $rowKey,
                'target' => $target,
                'interval' => $intervals[$rowKey] ?? null,
                'order' => $order++,
            ];
        }

        $latestRowKey = null;
        $dayStart = $scheduleDate->startOfDay();
        foreach ($scans as $scan) {
            $id = (string) $scan->fabric_id;
            $remaining = max(0.0, (float) $scan->qty);
            if ($remaining <= 0 || ! isset($candidatesById[$id])) {
                continue;
            }

            $scannedAt = $scan->scanned_at
                ? CarbonImmutable::instance($scan->scanned_at)->setTimezone($timezone)
                : CarbonImmutable::parse((string) $scan->scan_date, $timezone);
            $scanMinute = ($scannedAt->getTimestamp() - $dayStart->getTimestamp()) / 60;

            while ($remaining > 0.000001) {
                $available = array_values(array_filter(
                    $candidatesById[$id],
                    fn (array $candidate): bool => $actuals[$candidate['row_key']]
                        < $candidate['target'] - 0.000001,
                ));
                if ($available === []) {
                    break;
                }

                if ($mode === 'nearest_time') {
                    usort($available, function (array $left, array $right) use ($scanMinute): int {
                        $distance = $this->intervalDistance($scanMinute, $left['interval'])
                            <=> $this->intervalDistance($scanMinute, $right['interval']);

                        return $distance !== 0 ? $distance : $left['order'] <=> $right['order'];
                    });
                }

                $candidate = $available[0];
                $rowKey = $candidate['row_key'];
                $capacity = $candidate['target'] - $actuals[$rowKey];
                $allocated = min($remaining, $capacity);
                $actuals[$rowKey] += $allocated;
                $remaining -= $allocated;
                $latestRowKey = $rowKey;
            }
        }

        return ['actuals' => $actuals, 'latest_row_key' => $latestRowKey];
    }

    /**
     * @return array<int|string, array{start: int, finish: int}>
     */
    private function scheduleIntervals(array $rows): array
    {
        $intervals = [];
        $previousStart = null;

        foreach ($rows as $rowKey => $row) {
            $rawStart = $this->minute((string) ($row['start'] ?? ''));
            $rawFinish = $this->minute((string) ($row['finish'] ?? ''));
            if ($rawStart < 0 || $rawFinish < 0) {
                continue;
            }

            $start = $rawStart;
            while ($previousStart !== null && $start < $previousStart) {
                $start += 1440;
            }
            $finish = $rawFinish + intdiv($start, 1440) * 1440;
            if ($finish < $start) {
                $finish += 1440;
            }
            $intervals[$rowKey] = ['start' => $start, 'finish' => $finish];
            $previousStart = $start;
        }

        return $intervals;
    }

    /**
     * @param array{start: int, finish: int}|null $interval
     */
    private function intervalDistance(float $minute, ?array $interval): float
    {
        if ($interval === null) {
            return INF;
        }
        if ($minute < $interval['start']) {
            return $interval['start'] - $minute;
        }
        if ($minute > $interval['finish']) {
            return $minute - $interval['finish'];
        }

        return 0.0;
    }

    private function hourlyActual(CarbonImmutable $date, ?string $shift, array $categories): array
    {
        $actual = array_fill(0, count($categories), null);
        $query = MaketoryScan::query()->whereDate('scan_date', $date->toDateString());
        if ($shift !== null) {
            $this->shiftResolver->filter($query, $this->maketoryShiftKey($shift));
        }
        $rows = $query->get(['qty', 'scanned_at']);

        $indexByHour = [];
        foreach ($categories as $index => $hour) {
            $indexByHour[(int) $hour] = $index;
        }
        foreach ($rows as $row) {
            $hour = (int) CarbonImmutable::parse($row->scanned_at, config('maketory.timezone', 'Asia/Jakarta'))->format('H');
            $index = $indexByHour[$hour] ?? null;
            if ($index !== null) {
                $actual[$index] = round(((float) ($actual[$index] ?? 0)) + (float) $row->qty, 2);
            }
        }

        return $actual;
    }

    private function maketoryShiftKey(string $shift): string
    {
        $shift = trim($shift);
        if (str_starts_with($shift, 'shift-')) {
            return $shift;
        }
        if (preg_match('/\b(\d+)\b/', $shift, $matches)) {
            return 'shift-'.$matches[1];
        }
        foreach ($this->shiftResolver->definitions() as $key => $definition) {
            if (mb_strtolower(trim((string) ($definition['label'] ?? ''))) === mb_strtolower($shift)) {
                return (string) $key;
            }
        }
        return 'shift-'.$shift;
    }

    private function minute(string $time): int
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})/', trim($time), $matches)) {
            return -1;
        }

        return ((int) $matches[1] * 60) + (int) $matches[2];
    }
}
