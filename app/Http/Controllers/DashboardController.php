<?php

namespace App\Http\Controllers;

use App\Http\Requests\QualityTrendRequest;
use App\Models\Downtime;
use App\Support\DefectTrendPeriod;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    /**
     * Production, External/Internal Ringkasan, attendance, and Safety default to the current calendar month.
     * Quality Internal/External detail defaults to the previous working day.
     * Kecelakaan kerja Safety memakai bulan berjalan, sedangkan Work Accident di Ringkasan
     * memakai rentang pekan Senin sampai Minggu.
     * Rentang > 62 hari dikelompokkan per bulan, selain itu per hari.
     */
    private function range(Request $request, string $prefix, bool $useRequestRange = true): array
    {
        $today = now('Asia/Jakarta');
        $defaultEnd = match ($prefix) {
            'prod', 'flow', 'acc', 'abs' => $today->copy()->endOfMonth()->startOfDay(),
            'quality' => $today->copy()->subDay()->startOfDay(),
            'morality' => $today->copy()->startOfDay(),
            'acc_summary' => $today->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay(),
            default => $today->copy()->subDay()->startOfDay(),
        };
        if ($prefix === 'quality') {
            while ($defaultEnd->isWeekend()) {
                $defaultEnd->subDay();
            }
        }
        $defaultStart = match ($prefix) {
            'prod', 'flow', 'acc', 'abs' => $today->copy()->startOfMonth(),
            'quality' => $defaultEnd->copy(),
            'morality' => $defaultEnd->copy(),
            'acc_summary' => $today->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(),
            default => $defaultEnd->copy(),
        };
        $startInput = $useRequestRange ? $request->input("{$prefix}_start") : null;
        $endInput = $useRequestRange ? $request->input("{$prefix}_end") : null;
        $start = Carbon::parse($startInput ?? $defaultStart->toDateString())->startOfDay();
        $end   = Carbon::parse($endInput ?? $defaultEnd->toDateString())->startOfDay();
        if ($start->gt($end)) {
            [$start, $end] = [$end, $start];
        }

        $perMonth = $start->copy()->addDays(62)->lt($end);

        // Daftar bucket: key => label
        $keys = [];
        if ($perMonth) {
            for ($d = $start->copy()->startOfMonth(); $d->lte($end); $d->addMonth()) {
                $keys[$d->format('Y-m')] = $d->translatedFormat('M Y');
            }
        } else {
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                $keys[$d->toDateString()] = $d->format('d M');
            }
        }

        return [
            'start'    => $start,
            'end'      => $end,
            'between'  => [$start->toDateString(), $end->toDateString()],
            'perMonth' => $perMonth,
            'fmt'      => $perMonth ? '%Y-%m' : '%Y-%m-%d',
            'keys'     => $keys,
        ];
    }

    // Isi nilai tiap bucket, yang tidak ada datanya = 0
    private function fill(array $range, Collection $data): array
    {
        return array_map(fn($k) => (int) ($data[$k] ?? 0), array_keys($range['keys']));
    }

    /* ===================== DATA PER CHART ===================== */

    // 1) Production achievement
    private function prodData(array $range): array
    {
        $today = now('Asia/Jakarta')->toDateString();
        $rows = DB::table('prod_achievs')
            ->selectRaw(
                "DATE_FORMAT(prod_date, '{$range['fmt']}') AS k, SUM(prod_target) AS target, SUM(CASE WHEN prod_date <> ? THEN prod_target ELSE 0 END) AS achievement_target, SUM(CASE WHEN prod_date <> ? THEN prod_realization ELSE 0 END) AS realization, SUM(CASE WHEN prod_date <> ? THEN prod_variance ELSE 0 END) AS variance",
                [$today, $today, $today]
            )
            ->whereBetween('prod_date', $range['between'])
            ->groupBy('k')
            ->orderBy('k')
            ->get();

        return [
            'dates' => $rows->map(fn($row) => (string) $row->k)->values()->all(),
            'labels'   => $rows->map(fn($row) => $range['keys'][$row->k] ?? $row->k)->values()->all(),
            'schedule' => $rows->map(fn($row) => (int) $row->target)->values()->all(),
            'achievementSchedule' => (int) $rows->sum('achievement_target'),
            'actual'   => $rows->map(fn($row) => (int) $row->realization)->values()->all(),
            'variance' => $rows->map(fn($row) => (int) $row->variance)->values()->all(),
        ];
    }

    // Rekap qty per defect type per bucket: [tipe => [qty bucket 1, qty bucket 2, ...]]
    private function byType(Collection $rows, array $range): array
    {
        $pos  = array_flip(array_keys($range['keys']));
        $zero = array_fill(0, count($pos), 0.0);
        $out  = [];

        foreach ($rows as $row) {
            if (!isset($pos[$row->k])) {
                continue;
            }
            $out[$row->t] ??= $zero;
            $out[$row->t][$pos[$row->k]] += (float) $row->qty;
        }

        return $out;
    }

    // 2) Outflow & internal reject, per defect type
    // Tipe diurutkan dari total (internal + outflow) terbesar; matriks internal/outflow
    // mengikuti urutan 'types': internal[tipe][bucket].
    private function flowData(array $range): array
    {
        $rows = fn(string $table) => DB::table($table)
            ->selectRaw("DATE_FORMAT(finding_date, '{$range['fmt']}') AS k, COALESCE(NULLIF(LOWER(TRIM(defect_type)), ''), 'tidak diketahui') AS t, SUM(defect_qty) AS qty")
            ->whereBetween('finding_date', $range['between'])
            ->groupBy('k', 't')
            ->get();

        $internal = $this->byType($rows('internal_rejects'), $range);
        $outflow  = $this->byType($rows('outflow_defects'), $range);

        $zero  = array_fill(0, count($range['keys']), 0.0);
        $types = array_values(array_unique(array_merge(array_keys($internal), array_keys($outflow))));
        $total = fn($t) => array_sum($internal[$t] ?? $zero) + array_sum($outflow[$t] ?? $zero);
        usort($types, fn($a, $b) => $total($b) <=> $total($a));

        return [
            'labels'   => array_values($range['keys']),
            'types'    => array_map(fn($t) => Str::ucfirst((string) $t), $types),
            'internal' => array_map(fn($t) => $internal[$t] ?? $zero, $types),
            'outflow'  => array_map(fn($t) => $outflow[$t] ?? $zero, $types),
        ];
    }

    // 3) Work accident
    private function accData(array $range): array
    {
        $rows = DB::table('work_accidents')
            ->selectRaw("DATE_FORMAT(date_of_accident, '{$range['fmt']}') AS k, COUNT(*) AS total")
            ->whereBetween('date_of_accident', $range['between'])
            ->groupBy('k')
            ->pluck('total', 'k');

        $periods = array_map(function (string $key) use ($range) {
            $start = $range['perMonth']
                ? Carbon::parse($key . '-01')->startOfMonth()
                : Carbon::parse($key)->startOfDay();
            $end = $range['perMonth'] ? $start->copy()->endOfMonth() : $start->copy();

            if ($start->lt($range['start'])) {
                $start = $range['start']->copy();
            }
            if ($end->gt($range['end'])) {
                $end = $range['end']->copy();
            }

            return [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
            ];
        }, array_keys($range['keys']));

        return [
            'labels' => array_values($range['keys']),
            'data'   => $this->fill($range, $rows),
            'periods' => $periods,
        ];
    }

    // 4) Karyawan tidak hadir: status => [label, kelas badge]
    private const ABSENT_STATUS = [
        'absent'   => ['Cuti', 'b-cuti'],
        'sick'     => ['Sakit', 'b-sakit'],
        'dispense' => ['Dispen', 'b-izin'],
        'permit'   => ['Izin', 'b-izin'],
        'leave'    => ['Cuti', 'b-cuti'],
    ];

    private function absentData(array $range)
    {
        return DB::table('attendances')
            ->join('employees', 'employees.id', '=', 'attendances.employee_id')
            ->whereDate('attendances.attendance_date', '>=', $range['between'][0])
            ->whereDate('attendances.attendance_date', '<=', $range['between'][1])
            ->where('attendances.status', '!=', 'present')
            ->select(
                'attendances.attendance_date',
                'employees.nik',
                'employees.employee_name',
                'employees.departement',
                'employees.employee_photo',
                'attendances.status',
                'attendances.notes'
            )
            ->orderBy('attendances.attendance_date')
            ->orderBy('employees.employee_name')
            ->get()
            ->map(function ($row) {
                [$row->label, $row->cls] = self::ABSENT_STATUS[$row->status] ?? [ucfirst($row->status), 'b-alpha'];
                $row->notes = $row->notes ?: '-';
                $row->date  = Carbon::parse($row->attendance_date)->format('d M Y');
                $row->photo_url = $row->employee_photo
                    ? asset('storage/' . $row->employee_photo)
                    : null;
                return $row;
            });
    }

    // Teks rentang untuk subjudul tabel: "05 Okt 2026 - 11 Okt 2026" (atau 1 tanggal saja)
    private function rangeLabel(array $range): string
    {
        return $range['start']->equalTo($range['end'])
            ? $range['start']->translatedFormat('d F Y')
            : $range['start']->translatedFormat('d M Y') . ' - ' . $range['end']->translatedFormat('d M Y');
    }

    private function todayRange(): array
    {
        $today = Carbon::today('Asia/Jakarta');

        return [
            'start' => $today,
            'end' => $today->copy(),
            'between' => [$today->toDateString(), $today->toDateString()],
        ];
    }

    /* ===================== HALAMAN & ENDPOINT ===================== */

    public function index(Request $request)
    {
        $customRanges = explode(',', (string) $request->query('ranges', ''));
        $hasCustomRange = fn(string $prefix) => in_array($prefix, $customRanges, true);

        $prodR = $this->range($request, 'prod', $hasCustomRange('prod'));
        $flowR = $this->range($request, 'flow', $hasCustomRange('flow'));
        $qualityR = $this->range($request, 'quality', $hasCustomRange('quality'));
        $accR  = $this->range($request, 'acc', $hasCustomRange('acc'));
        $accSummaryR = $this->range($request, 'acc_summary', $hasCustomRange('acc_summary'));
        $absR  = $this->range($request, 'abs', $hasCustomRange('abs'));
        $moralityR = $this->range($request, 'morality', $hasCustomRange('morality'));

        $prod = $this->prodData($prodR);
        $today = Carbon::today('Asia/Jakarta');
        $productionAchievementInitial = $this->productionAchievementPayload();
        $productionTodayInitial = $this->productionTodayPayload($today->toDateString());
        $monthStart = $today->copy()->startOfMonth()->toDateString();
        $monthEnd = $today->copy()->endOfMonth()->toDateString();
        $productionMonthlyInitial = null;
        if (! $prodR['perMonth'] && $prodR['between'] === [$monthStart, $monthEnd]) {
            $scheduleTotal = (float) $prod['achievementSchedule'];
            $actualTotal = (float) array_sum($prod['actual']);
            $productionMonthlyInitial = [
                'start' => $monthStart,
                'end' => $monthEnd,
                'labels' => $prod['dates'],
                'schedule' => $prod['schedule'],
                'actual' => $prod['actual'],
                'balance' => array_map(
                    fn (int $actual, int $schedule): int => $actual - $schedule,
                    $prod['actual'],
                    $prod['schedule'],
                ),
                'achievement' => array_map(
                    fn (string $date, int $actual, int $schedule): float =>
                        $date !== $today->toDateString() && $schedule > 0
                            ? ($actual / $schedule) * 100
                            : 0,
                    $prod['dates'],
                    $prod['actual'],
                    $prod['schedule'],
                ),
                'totals' => [
                    'schedule' => $scheduleTotal,
                    'actual' => $actualTotal,
                    'balance' => $actualTotal - $scheduleTotal,
                    'achievement' => $scheduleTotal > 0
                        ? ($actualTotal / $scheduleTotal) * 100
                        : 0,
                ],
            ];
        }
        $flow = $this->flowData($flowR);
        $quality = $this->flowData($qualityR);
        $qualityParetoMonth = $today->format('Y-m');
        $qualityParetoInitial = [
            'month' => $qualityParetoMonth,
            'internal' => $this->qualityParetoPayload('internal', $qualityParetoMonth),
            'outflow' => $this->qualityParetoPayload('outflow', $qualityParetoMonth),
        ];
        $acc  = $this->accData($accR);
        $accSummary = $this->accData($accSummaryR);

        // 4) Karyawan tidak hadir pada tanggal terpilih
        $absent   = $this->absentData($absR);
        $absLabel = $this->rangeLabel($absR);
        $moralityAbsent = $this->absentData($moralityR);
        $moralityAbsLabel = $this->rangeLabel($moralityR);

        return view('dashboard.dashboard', compact('absR', 'absLabel', 'moralityR', 'moralityAbsLabel', 'moralityAbsent', 'prodR', 'flowR', 'qualityR', 'accR', 'accSummaryR', 'prod', 'productionAchievementInitial', 'productionTodayInitial', 'productionMonthlyInitial', 'qualityParetoInitial', 'flow', 'quality', 'acc', 'accSummary', 'absent'));
    }

    /**
     * Endpoint AJAX untuk chart dengan parameter rentang masing-masing.
     * Mengembalikan data satu chart saja dalam JSON.
     */
    public function chart(Request $request, string $chart)
    {
        $builders = [
            'prod' => 'prodData',
            'flow' => 'flowData',
            'quality' => 'flowData',
            'acc'  => 'accData',
            'acc_summary' => 'accData',
        ];
        abort_unless(isset($builders[$chart]), 404);

        $request->validate([
            "{$chart}_start" => 'nullable|date',
            "{$chart}_end"   => 'nullable|date',
        ]);

        $range = $this->range($request, $chart);

        return response()->json(
            $this->{$builders[$chart]}($range) + ['perMonth' => $range['perMonth']]
        );
    }

    public function qualityPareto(Request $request)
    {
        $validated = $request->validate([
            'source' => ['required', Rule::in(['internal', 'outflow'])],
            'month' => ['required', 'date_format:Y-m'],
        ]);

        return response()->json($this->qualityParetoPayload(
            $validated['source'],
            $validated['month'],
        ));
    }

    private function qualityParetoPayload(string $source, string $month): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month, 'Asia/Jakarta')->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $table = $source === 'internal' ? 'internal_rejects' : 'outflow_defects';
        $rows = DB::table($table)
            ->selectRaw("COALESCE(NULLIF(LOWER(TRIM(defect_type)), ''), 'tidak diketahui') AS defect_type, SUM(defect_qty) AS qty")
            ->whereBetween('finding_date', [$start->toDateString(), $end->toDateString()])
            ->groupByRaw("COALESCE(NULLIF(LOWER(TRIM(defect_type)), ''), 'tidak diketahui')")
            ->orderByDesc('qty')
            ->orderBy('defect_type')
            ->get();

        $total = (float) $rows->sum('qty');
        $runningTotal = 0.0;
        $cumulative = $rows->map(function ($row) use (&$runningTotal, $total): float {
            $runningTotal += (float) $row->qty;

            return $total > 0 ? round(($runningTotal / $total) * 100, 1) : 0.0;
        });

        return [
            'labels' => $rows->map(fn ($row): string => Str::ucfirst((string) $row->defect_type))->values()->all(),
            'values' => $rows->map(fn ($row): float => (float) $row->qty)->values()->all(),
            'cumulative' => $cumulative->values()->all(),
            'total' => $total,
        ];
    }

    public function qualityTrend(QualityTrendRequest $request)
    {
        $validated = $request->validated();
        $types = array_values(array_unique(array_map(
            fn (string $type): string => $this->normalizeDefectType($type),
            $validated['types']
        )));
        $compare = $request->boolean('compare');
        $today = Carbon::today('Asia/Jakarta');
        $table = $validated['source'] === 'internal' ? 'internal_rejects' : 'outflow_defects';
        $firstYear = null;
        if ($validated['period'] === 'yearly' && !isset($validated['year_from'])) {
            $firstDate = DB::table($table)->min('finding_date');
            $firstYear = $firstDate ? Carbon::parse($firstDate, 'Asia/Jakarta')->year : $today->year;
        }
        $period = DefectTrendPeriod::make($validated['period'], $validated, $today, $firstYear);
        $normalizedType = "COALESCE(NULLIF(LOWER(TRIM(defect_type)), ''), 'tidak diketahui')";
        $cacheKey = 'dashboard_quality_trend:' . sha1(json_encode([
            $validated['source'],
            $types,
            $validated['period'],
            $validated['year'] ?? null,
            $validated['month'] ?? null,
            $period->yearFrom,
            $period->yearTo,
            $period->firstYear,
            $compare,
            $today->toDateString(),
        ]));

        $result = Cache::remember($cacheKey, 60, function () use (
            $table,
            $types,
            $period,
            $compare,
            $normalizedType,
            $today
        ): array {
            $currentIndexes = [];
            $comparisonIndexes = [];
            $allRanges = array_merge($period->buckets, $period->comparisonBuckets);
            foreach ($period->buckets as $bucket) {
                for ($date = Carbon::parse($bucket['start'], 'Asia/Jakarta');
                    $date->lte(Carbon::parse($bucket['end'], 'Asia/Jakarta'));
                    $date->addDay()) {
                    $currentIndexes[$date->toDateString()] = $bucket['slot'];
                }
            }
            foreach ($period->comparisonBuckets as $bucket) {
                for ($date = Carbon::parse($bucket['start'], 'Asia/Jakarta');
                    $date->lte(Carbon::parse($bucket['end'], 'Asia/Jakarta'));
                    $date->addDay()) {
                    $comparisonIndexes[$date->toDateString()] = $bucket['slot'];
                }
            }

            $queryStart = collect($allRanges)->min('start');
            $queryEnd = collect($allRanges)->max('end');
            $queryEnd = min($queryEnd, $today->toDateString());
            $rows = $queryEnd >= $queryStart
                ? DB::table($table)
                    ->selectRaw("DATE(finding_date) AS finding_date, {$normalizedType} AS defect_type, SUM(defect_qty) AS qty")
                    ->whereBetween('finding_date', [$queryStart, $queryEnd])
                    ->whereIn(DB::raw($normalizedType), $types)
                    ->groupByRaw("DATE(finding_date), {$normalizedType}")
                    ->get()
                : collect();

            $valuesByType = [];
            foreach ($types as $type) {
                $valuesByType[$type] = array_map(
                    fn (array $bucket): float|int|null => $bucket['running'] ? 0.0 : null,
                    $period->buckets
                );
            }
            $previousByType = [];
            foreach ($types as $type) {
                $previousByType[$type] = array_fill(0, count($period->buckets), null);
            }
            foreach ($period->comparisonBuckets as $bucket) {
                foreach ($types as $type) {
                    if ($bucket['running']) {
                        $previousByType[$type][$bucket['slot']] = 0.0;
                    }
                }
            }

            $hasData = false;
            $compareAvailable = false;
            foreach ($rows as $row) {
                $type = (string) $row->defect_type;
                if (!array_key_exists($type, $valuesByType)) {
                    continue;
                }
                $date = (string) $row->finding_date;
                if (array_key_exists($date, $currentIndexes)) {
                    $slot = $currentIndexes[$date];
                    if ($valuesByType[$type][$slot] !== null) {
                        $valuesByType[$type][$slot] += (float) $row->qty;
                        $hasData = true;
                    }
                } elseif (array_key_exists($date, $comparisonIndexes)) {
                    $slot = $comparisonIndexes[$date];
                    if ($previousByType[$type][$slot] !== null) {
                        $previousByType[$type][$slot] += (float) $row->qty;
                        $compareAvailable = true;
                    }
                }
            }

            $series = [];
            foreach ($types as $type) {
                $values = $valuesByType[$type];
                $validValues = array_values(array_filter($values, fn ($value): bool => $value !== null));
                $total = array_sum($validValues);
                $peakValue = $validValues ? max($validValues) : null;
                $peakIndex = $peakValue === null ? false : array_search($peakValue, $values, true);
                $series[] = [
                    'type' => $type,
                    'values' => $values,
                    'total' => $total,
                    'average' => count($validValues) ? $total / count($validValues) : 0.0,
                    'peak' => [
                        'label' => $peakIndex === false ? '-' : $period->buckets[$peakIndex]['label'],
                        'tooltip' => $peakIndex === false ? '-' : $period->buckets[$peakIndex]['tooltip'],
                        'value' => $peakIndex === false ? null : $values[$peakIndex],
                    ],
                    'trend' => $this->qualityTrendChange($validValues),
                ];
            }

            $allValues = array_fill(0, count($period->buckets), null);
            foreach ($valuesByType as $values) {
                foreach ($values as $index => $value) {
                    if ($value !== null) {
                        $allValues[$index] = ($allValues[$index] ?? 0) + $value;
                    }
                }
            }
            $validAllValues = array_values(array_filter($allValues, fn ($value): bool => $value !== null));
            $runningBucketCount = count($validAllValues);
            $total = array_sum($validAllValues);
            $peakValue = $validAllValues ? max($validAllValues) : null;
            $peakIndex = $peakValue === null ? false : array_search($peakValue, $allValues, true);

            $response = [
                'period' => $period->period,
                'subtitle' => $period->subtitle,
                'unit' => $period->unit,
                'labels' => array_column($period->buckets, 'label'),
                'tooltips' => array_column($period->buckets, 'tooltip'),
                'keys' => array_column($period->buckets, 'start'),
                'bucket_ranges' => array_map(fn (array $bucket): array => [$bucket['start'], $bucket['end']], $period->buckets),
                'series' => $series,
                'summary' => [
                    'total' => $total,
                    'average' => $runningBucketCount ? $total / $runningBucketCount : 0.0,
                    'running_buckets' => $runningBucketCount,
                    'peak' => [
                        'label' => $peakIndex === false ? '-' : $period->buckets[$peakIndex]['label'],
                        'tooltip' => $peakIndex === false ? '-' : $period->buckets[$peakIndex]['tooltip'],
                        'value' => $peakIndex === false ? null : $allValues[$peakIndex],
                    ],
                    'trend' => $this->qualityTrendChange($validAllValues),
                ],
                'total_all' => $total,
                'average_all' => $runningBucketCount ? $total / $runningBucketCount : 0.0,
                'trend' => $this->qualityTrendChange($validAllValues),
                'has_data' => $hasData,
                'compare_available' => $compareAvailable,
                'compare_label' => $period->compareLabel,
            ];
            if ($compare) {
                $response['values_previous'] = $compareAvailable ? $previousByType[$types[0]] : [];
            }
            if ($period->period === 'yearly') {
                $response['year_from'] = $period->yearFrom;
                $response['year_to'] = $period->yearTo;
                $response['first_year'] = $period->firstYear;
            }

            return $response;
        });

        return response()->json($result);
    }

    public function qualityTrendTypes(Request $request)
    {
        $validated = $request->validate([
            'source' => ['required', Rule::in(['internal', 'outflow'])],
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);
        $table = $validated['source'] === 'internal' ? 'internal_rejects' : 'outflow_defects';
        $normalizedType = "COALESCE(NULLIF(LOWER(TRIM(defect_type)), ''), 'tidak diketahui')";
        $rows = DB::table($table)
            ->selectRaw("{$normalizedType} AS type, SUM(defect_qty) AS total")
            ->whereBetween('finding_date', [$validated['start'], $validated['end']])
            ->groupByRaw($normalizedType)
            ->orderByDesc('total')
            ->orderBy('type')
            ->limit(50)
            ->get();

        return response()->json([
            'types' => $rows->map(fn ($row): array => [
                'type' => (string) $row->type,
                'total' => (float) $row->total,
            ])->values(),
        ]);
    }

    private function normalizeDefectType(string $type): string
    {
        return trim(Str::lower($type)) ?: 'tidak diketahui';
    }

    private function qualityTrendChange(array $values): array
    {
        $half = intdiv(count($values), 2);
        if ($half === 0) {
            return ['percent' => null, 'direction' => null];
        }
        $previous = array_sum(array_slice($values, count($values) - ($half * 2), $half));
        $current = array_sum(array_slice($values, -$half));
        if ($previous === 0.0) {
            return ['percent' => null, 'direction' => null];
        }
        $percent = (($current - $previous) / $previous) * 100;

        return [
            'percent' => round($percent, 1),
            'direction' => $current > $previous ? 'up' : ($current < $previous ? 'down' : 'stable'),
        ];
    }

    public function productionAchievement(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ]);
        return response()->json($this->productionAchievementPayload($validated['tanggal'] ?? null));
    }

    private function productionAchievementPayload(?string $selectedDate = null): array
    {
        $today = Carbon::today('Asia/Jakarta');
        $earliestDate = $today->copy()->subDays(31)->toDateString();
        $todayDate = $today->toDateString();

        $date = $selectedDate ?? DB::table('prod_achievs')
                ->where('prod_date', '>=', $earliestDate)
                ->where('prod_date', '<', $todayDate)
                ->where('prod_target', '>', 0)
                ->max('prod_date');

        if ($date === null) {
            return [
                'tanggal' => $selectedDate,
                'is_yesterday' => false,
                'has_data' => false,
                'schedule' => 0,
                'actual' => 0,
                'balance' => 0,
                'achievement' => 0,
            ];
        }

        $totals = DB::table('prod_achievs')
            ->whereDate('prod_date', $date)
            ->selectRaw('COALESCE(SUM(prod_target), 0) AS schedule')
            ->selectRaw('COALESCE(SUM(prod_realization), 0) AS actual')
            ->first();
        $schedule = (float) $totals->schedule;
        $actual = (float) $totals->actual;

        $balance = $actual > 0 ? $actual - $schedule : 0;

        return [
            'tanggal' => (string) $date,
            'is_yesterday' => (string) $date === $today->copy()->subDay()->toDateString(),
            'has_data' => $schedule > 0,
            'schedule' => $schedule,
            'actual' => $actual,
            'balance' => $balance,
            'achievement' => $schedule > 0 ? ($actual / $schedule) * 100 : 0,
        ];
    }

    public function productionToday(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $today = $validated['tanggal'] ?? Carbon::today('Asia/Jakarta')->toDateString();
        return response()->json($this->productionTodayPayload($today));
    }

    private function productionTodayPayload(string $date): array
    {
        $totals = DB::table('prod_achievs')
            ->whereDate('prod_date', $date)
            ->selectRaw('COALESCE(SUM(prod_target), 0) AS schedule')
            ->selectRaw('COALESCE(SUM(prod_realization), 0) AS actual')
            ->first();
        $schedule = (float) $totals->schedule;
        $actual = (float) $totals->actual;
        $hasData = $schedule > 0;

        return [
            'tanggal' => $date,
            'has_data' => $hasData,
            'schedule' => $schedule,
            'actual' => $actual,
            'balance' => $actual > 0 ? $actual - $schedule : 0,
            'items' => $hasData ? [[
                'label' => 'Pencapaian Produksi',
                'schedule' => $schedule,
                'actual' => $actual,
                'balance' => $actual > 0 ? $actual - $schedule : 0,
            ]] : [],
        ];
    }

    public function productionDowntime(Request $request)
    {
        $validated = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $today = Carbon::today('Asia/Jakarta');
        $todayDate = $today->toDateString();
        $isDateSelected = isset($validated['tanggal']);
        $usedDate = $validated['tanggal'] ?? null;
        $isFallback = false;

        if (! $isDateSelected) {
            $achievementDate = DB::table('prod_achievs')
                ->where('prod_date', '>=', $today->copy()->subDays(31)->toDateString())
                ->where('prod_date', '<', $todayDate)
                ->where('prod_target', '>', 0)
                ->max('prod_date');

            $usedDate = $achievementDate === null ? null : (string) $achievementDate;
        }

        if ($usedDate === null) {
            return response()->json([
                'tanggal' => $validated['tanggal'] ?? null,
                'is_fallback' => false,
                'total_duration_minutes' => 0,
                'incident_count' => 0,
                'factor_totals' => [],
                'items' => [],
            ]);
        }

        $downtimes = Downtime::query()
            ->whereDate('tanggal', $usedDate)
            ->orderByDesc('start_time')
            ->orderByDesc('id')
            ->get([
                'machine',
                'faktor_4m1e',
                'problem',
                'start_time',
                'end_time',
                'duration_minutes',
                'tanggal',
            ]);

        $factorTotals = collect(Downtime::FAKTOR_4M1E)
            ->mapWithKeys(fn (string $factor): array => [
                $factor => (int) $downtimes
                    ->where('faktor_4m1e', $factor)
                    ->sum('duration_minutes'),
            ])
            ->all();

        return response()->json([
            'tanggal' => Carbon::parse($usedDate, 'Asia/Jakarta')->toDateString(),
            'is_fallback' => $isFallback,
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
                'tanggal' => $downtime->tanggal->toDateString(),
            ])->all(),
        ]);
    }

    public function productionMonthly(Request $request)
    {
        $validated = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);
        $start = Carbon::createFromFormat('!Y-m-d', $validated['start'], 'Asia/Jakarta');
        $end = Carbon::createFromFormat('!Y-m-d', $validated['end'], 'Asia/Jakarta');

        if ($start->diffInDays($end) > 365) {
            return response()->json([
                'message' => 'Rentang tanggal maksimal 366 hari.',
                'errors' => ['end' => ['Rentang tanggal maksimal 366 hari.']],
            ], 422);
        }

        $today = Carbon::today('Asia/Jakarta')->toDateString();
        $dailyRows = DB::table('prod_achievs')
            ->whereBetween('prod_date', [$start->toDateString(), $end->toDateString()])
            ->select('prod_date')
            ->selectRaw('COALESCE(SUM(prod_target), 0) AS schedule')
            ->selectRaw(
                'COALESCE(SUM(CASE WHEN prod_date <> ? THEN prod_realization ELSE 0 END), 0) AS actual',
                [$today]
            )
            ->groupBy('prod_date')
            ->orderBy('prod_date')
            ->get()
            ->keyBy(fn ($row) => Carbon::parse($row->prod_date)->toDateString());
        $scheduleTotal = (float) $dailyRows
            ->reject(fn ($row) => Carbon::parse($row->prod_date)->toDateString() === $today)
            ->sum('schedule');
        $actualTotal = (float) $dailyRows->sum('actual');
        $balanceTotal = $actualTotal - $scheduleTotal;
        $achievementScheduleTotal = $scheduleTotal;

        $labels = [];
        $schedule = [];
        $actual = [];
        $balance = [];
        $achievement = [];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $dateKey = $date->toDateString();
            $row = $dailyRows->get($dateKey);
            if ($row === null) {
                continue;
            }

            $scheduledMeters = (float) ($row->schedule ?? 0);
            $actualMeters = (float) ($row->actual ?? 0);
            $labels[] = $dateKey;
            $schedule[] = $scheduledMeters;
            $actual[] = $actualMeters;
            $balance[] = $actualMeters - $scheduledMeters;
            $achievementSchedule = $dateKey === $today ? 0 : $scheduledMeters;
            $achievement[] = $achievementSchedule > 0 ? ($actualMeters / $achievementSchedule) * 100 : 0;
        }

        return response()->json([
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'labels' => $labels,
            'schedule' => $schedule,
            'actual' => $actual,
            'balance' => $balance,
            'achievement' => $achievement,
            'totals' => [
                'schedule' => $scheduleTotal,
                'actual' => $actualTotal,
                'balance' => $balanceTotal,
                'achievement' => $achievementScheduleTotal > 0
                    ? ($actualTotal / $achievementScheduleTotal) * 100
                    : 0,
            ],
        ]);
    }

    public function qualityCalendar(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', Rule::in(['internal', 'external'])],
            'month' => ['required', 'date_format:Y-m'],
        ]);

        $monthStart = Carbon::createFromFormat('!Y-m', $validated['month'], 'Asia/Jakarta');
        abort_if(
            $monthStart === false || $monthStart->format('Y-m') !== $validated['month'],
            422,
            'Bulan kalender tidak valid.'
        );

        $monthEnd = $monthStart->copy()->endOfMonth();
        $cacheKey = "dashboard:quality-calendar:v2:{$validated['type']}:{$validated['month']}";

        $calendarData = Cache::remember($cacheKey, 60, function () use ($validated, $monthStart, $monthEnd) {
            $dateRange = [
                $monthStart->toDateString(),
                $monthEnd->toDateString(),
            ];

            if ($validated['type'] === 'external') {
                $rows = DB::table('outflow_defects')
                    ->whereBetween('finding_date', $dateRange)
                    ->select('finding_date', 'status')
                    ->orderBy('finding_date')
                    ->get()
                    ->groupBy(fn($row) => (string) $row->finding_date);

                $statusDates = $rows->map(function ($dayRows) {
                    $statuses = $dayRows->pluck('status')->all();

                    if (in_array('claim', $statuses, true)) {
                        return 'claim';
                    }

                    if (in_array('complain', $statuses, true)) {
                        return 'complain';
                    }

                    return 'normal';
                })->all();

                return [
                    'defect_dates' => array_keys($statusDates),
                    'status_dates' => $statusDates,
                ];
            }

            $defectDates = DB::table('internal_rejects')
                ->whereBetween('finding_date', $dateRange)
                ->select('finding_date')
                ->distinct()
                ->orderBy('finding_date')
                ->pluck('finding_date')
                ->map(fn($date) => (string) $date)
                ->values()
                ->all();

            return [
                'defect_dates' => $defectDates,
                'status_dates' => [],
            ];
        });

        $holidayDates = [];
        for ($date = $monthStart->copy(); $date->lte($monthEnd); $date->addDay()) {
            if ($date->isSunday()) {
                $holidayDates[] = $date->toDateString();
            }
        }

        return response()->json([
            'month' => $validated['month'],
            'defect_dates' => $calendarData['defect_dates'],
            'status_dates' => (object) $calendarData['status_dates'],
            'holiday_dates' => $holidayDates,
        ]);
    }

    /**
     * Endpoint AJAX: GET /dashboard/absent?abs_start=YYYY-MM-DD&abs_end=YYYY-MM-DD
     * Mengembalikan daftar karyawan tidak hadir pada rentang tsb dalam JSON.
     */
    public function absent(Request $request)
    {
        $request->validate([
            'abs_start' => 'nullable|date',
            'abs_end'   => 'nullable|date',
            'morality_start' => 'nullable|date',
            'morality_end'   => 'nullable|date|after_or_equal:morality_start',
            'scope' => 'nullable|in:morality',
        ]);

        $isMorality = $request->input('scope') === 'morality';
        $range = $this->range($request, $isMorality ? 'morality' : 'abs');
        $rows  = $this->absentData($range);

        return response()->json([
            'label' => $this->rangeLabel($range),
            'count' => $rows->count(),
            'rows'  => $rows->values(),
        ]);
    }

    public function photos(Request $request)
    {
        $rangeRule = $request->exists('start') || $request->exists('end')
            ? 'required'
            : 'sometimes';
        $validated = $request->validate([
            'start' => [$rangeRule, 'date_format:Y-m-d'],
            'end' => [$rangeRule, 'date_format:Y-m-d', 'after_or_equal:start'],
            'types' => ['sometimes', 'array', 'min:1', 'max:6'],
            'types.*' => ['required', 'string'],
        ]);
        if (isset($validated['start'], $validated['end'])) {
            $start = $validated['start'];
            $end = $validated['end'];
        } else {
            $range = $this->range($request, 'quality');
            [$start, $end] = $range['between'];
        }

        $source = in_array($request->input('source'), ['internal', 'outflow']) ? $request->input('source') : 'all';
        $type   = $request->input('type');
        $types = isset($validated['types'])
            ? array_values(array_unique(array_map(
                fn (string $value): string => $this->normalizeDefectType($value),
                $validated['types']
            )))
            : [];
        $limit  = max(1, min((int) $request->input('limit', 12), 48));
        $offset = max(0, (int) $request->input('offset', 0));

        // Paginate defect records so each record appears once, regardless of photo count.
        $photoQuery = function (string $table, string $foreignKey, string $label) use ($start, $end, $type, $types) {
            return DB::table($table . ' as r')
                ->join('defect_photos as p', 'p.' . $foreignKey, '=', 'r.id')
                ->select(
                    DB::raw("'{$label}' AS source"),
                    DB::raw('MIN(p.id) AS id'),
                    'r.id as record_id',
                    'r.finding_date',
                    'r.defect_type',
                    'r.defect_qty',
                    'r.production_type',
                    'r.notes'
                )
                ->whereBetween('r.finding_date', [$start, $end])
                ->when($types, function ($query) use ($types) {
                    $normalizedType = "COALESCE(NULLIF(LOWER(TRIM(r.defect_type)), ''), 'tidak diketahui')";
                    $query->whereIn(DB::raw($normalizedType), $types);
                }, fn ($query) => $query->when($type, fn ($q) => $q->where('r.defect_type', $type)))
                ->groupBy('r.id', 'r.finding_date', 'r.defect_type', 'r.defect_qty', 'r.production_type', 'r.notes');
        };

        $internal = $photoQuery('internal_rejects', 'internal_reject_id', 'internal');
        $outflow  = $photoQuery('outflow_defects', 'outflow_defect_id', 'outflow');

        $union = match ($source) {
            'internal' => $internal,
            'outflow'  => $outflow,
            default    => $internal->unionAll($outflow),
        };

        $total = DB::query()->fromSub($union, 'p')->count();

        $rows = DB::query()->fromSub($union, 'p')
            ->orderByDesc('finding_date')
            ->orderByDesc('id')
            ->orderByDesc('source')
            ->offset($offset)
            ->limit($limit)
            ->get();

        $itemCols = [
            'r.id_barang as item_id',
            DB::raw("COALESCE(NULLIF(r.item_customer, ''), i.customer) as customer"),
            DB::raw("COALESCE(NULLIF(r.item_model, ''), i.model) as model"),
            DB::raw("COALESCE(NULLIF(r.item_fabric_code, ''), i.fabric_code) as fabric_code"),
            DB::raw("COALESCE(NULLIF(r.item_fabric, ''), i.fabric) as fabric"),
            DB::raw("COALESCE(NULLIF(r.item_color, ''), i.color) as color"),
            DB::raw("COALESCE(NULLIF(r.item_foam, ''), i.foam) as foam"),
            DB::raw("COALESCE(NULLIF(r.item_ft, ''), i.ft) as ft"),
            DB::raw("COALESCE(NULLIF(r.item_backing, ''), i.backing) as backing"),
            DB::raw("COALESCE(NULLIF(r.item_wip_code, ''), i.wip_code) as wip_code"),
        ];

        // Detail internal reject (+ item master + karyawan)
        $internalIds = $rows->where('source', 'internal')->pluck('record_id')->unique()->all();
        $internalDetail = $internalIds
            ? DB::table('internal_rejects as r')
            ->leftJoin('item_masters as i', 'i.id_barang', '=', 'r.id_barang')
            ->leftJoin('employees as e', 'e.id', '=', 'r.employee_id')
            ->whereIn('r.id', $internalIds)
            ->select(array_merge(
                ['r.id', 'e.nik', 'e.employee_name', 'e.departement'],
                $itemCols
            ))
            ->get()->keyBy('id')
            : collect();

        // Detail outflow (+ item master)
        $outflowIds = $rows->where('source', 'outflow')->pluck('record_id')->unique()->all();
        $outflowDetail = $outflowIds
            ? DB::table('outflow_defects as r')
            ->leftJoin('item_masters as i', 'i.id_barang', '=', 'r.id_barang')
            ->whereIn('r.id', $outflowIds)
            ->select(array_merge(['r.id', 'r.location', 'r.notes'], $itemCols))
            ->get()->keyBy('id')
            : collect();

        $internalPhotos = $internalIds
            ? DB::table('defect_photos')
            ->whereIn('internal_reject_id', $internalIds)
            ->orderBy('id')
            ->get(['internal_reject_id', 'path'])
            ->groupBy('internal_reject_id')
            ->map(fn($photos) => $photos->map(fn($photo) => asset('storage/' . $photo->path))->values())
            : collect();

        $outflowPhotos = $outflowIds
            ? DB::table('defect_photos')
            ->whereIn('outflow_defect_id', $outflowIds)
            ->orderBy('id')
            ->get(['outflow_defect_id', 'path'])
            ->groupBy('outflow_defect_id')
            ->map(fn($photos) => $photos->map(fn($photo) => asset('storage/' . $photo->path))->values())
            : collect();

        $items = $rows->map(function ($r) use ($internalDetail, $outflowDetail, $internalPhotos, $outflowPhotos) {
            $isInternal = $r->source === 'internal';
            $d = ($isInternal ? $internalDetail : $outflowDetail)->get($r->record_id);
            $photos = ($isInternal ? $internalPhotos : $outflowPhotos)->get($r->record_id, collect())->all();

            return [
                'source'       => $r->source,
                'production_type' => $r->production_type ?? 'regular',
                'defect_type'  => $r->defect_type,
                'defect_qty'   => (float) $r->defect_qty,
                'finding_date' => Carbon::parse($r->finding_date)->format('d M Y'),
                'photo_url'    => $photos[0] ?? null,
                'photos'       => $photos,
                'item'         => $d ? [
                    'id_barang' => $d->item_id ?? '-',
                    'customer'  => $d->customer ?? '-',
                    'model'     => $d->model ?? '-',
                    'fabric_code' => $d->fabric_code ?? '-',
                    'fabric'    => $d->fabric ?? '-',
                    'color'     => $d->color ?? '-',
                    'foam'      => $d->foam ?? '-',
                    'ft'        => $d->ft ?? '-',
                    'backing'   => $d->backing ?? '-',
                    'wip_code'  => $d->wip_code ?? '-',
                ] : null,
                'employee'     => $isInternal && $d && $d->employee_name ? [
                    'name' => $d->employee_name,
                    'nik'  => $d->nik,
                    'dept' => $d->departement,
                ] : null,
                'location'     => $isInternal ? null : ($d->location ?? null),
                'notes'        => $r->notes ?? null,
            ];
        })->values();

        // Defect terbanyak pada rentang yang sama (mengikuti filter sumber, tidak mengikuti filter jenis)
        $sumQuery = fn(string $table) => DB::table($table)
            ->select('defect_type', DB::raw('SUM(defect_qty) AS qty'))
            ->whereBetween('finding_date', [$start, $end])
            ->groupBy('defect_type');

        $sumUnion = match ($source) {
            'internal' => $sumQuery('internal_rejects'),
            'outflow'  => $sumQuery('outflow_defects'),
            default    => $sumQuery('internal_rejects')->unionAll($sumQuery('outflow_defects')),
        };

        $top = DB::query()->fromSub($sumUnion, 'x')
            ->select('defect_type', DB::raw('SUM(qty) AS qty'))
            ->groupBy('defect_type')
            ->orderByDesc(DB::raw('SUM(qty)'))
            ->first();

        return response()->json([
            'items' => $items,
            'total' => $total,
            'top'   => $top ? ['defect_type' => $top->defect_type, 'qty' => (float) $top->qty] : null,
        ]);
    }

    /**
     * KPI slide Safety.
     * GET /dashboard/safety?acc_start=&acc_end=
     */
    public function safety(Request $request)
    {
        $range = $this->range($request, 'acc');
        [$start, $end] = $range['between'];

        // Jumlah kecelakaan per jenis pada rentang terpilih
        $byType = DB::table('work_accidents')
            ->selectRaw('types_of_accident AS t, COUNT(*) AS total')
            ->whereBetween('date_of_accident', [$start, $end])
            ->groupBy('t')
            ->pluck('total', 't');

        // KPI ini memakai tanggal kalender lokal dan tidak terpengaruh rentang filter chart.
        $today = Carbon::today('Asia/Jakarta');
        $lastWork = DB::table('work_accidents')
            ->where('types_of_accident', 'work_accident')
            ->where('date_of_accident', '<=', $today->toDateString())
            ->max('date_of_accident');
        $lastWorkDay = $lastWork ? Carbon::parse($lastWork, 'Asia/Jakarta')->startOfDay() : null;
        $ppeByType = DB::table('ppes')
            ->select('ppe_name', 'ppe_description', 'ppe_photo', 'ppe_type')
            ->whereIn('ppe_type', ['work_ppe', 'traffic_ppe'])
            ->orderBy('ppe_name')
            ->get()
            ->map(function ($ppe) {
                $ppe->photo_url = $ppe->ppe_photo ? asset('storage/' . $ppe->ppe_photo) : null;

                return $ppe;
            })
            ->groupBy('ppe_type');

        return response()->json([
            'total'      => (int) $byType->sum(),
            'work'       => (int) ($byType['work_accident'] ?? 0),
            'traffic'    => (int) ($byType['traffic_accident'] ?? 0),
            'last_date'  => $lastWorkDay?->format('d M Y'),
            'days_since' => $lastWorkDay ? (int) $lastWorkDay->diffInDays($today) : null,
            'ppe_work'   => $ppeByType->get('work_ppe', collect())->values(),
            'ppe_traffic' => $ppeByType->get('traffic_ppe', collect())->values(),
        ]);
    }

    public function safetyAccidents(Request $request)
    {
        $validated = $request->validate([
            'start' => ['required', 'date'],
            'end' => ['required', 'date', 'after_or_equal:start'],
        ]);

        $start = Carbon::parse($validated['start'])->toDateString();
        $end = Carbon::parse($validated['end'])->toDateString();
        $items = DB::table('work_accidents as accidents')
            ->join('employees', 'employees.id', '=', 'accidents.employee_id')
            ->whereBetween('accidents.date_of_accident', [$start, $end])
            ->orderBy('accidents.date_of_accident')
            ->orderBy('employees.employee_name')
            ->select([
                'accidents.date_of_accident',
                'accidents.types_of_accident',
                'accidents.location_of_accident',
                'accidents.chronology',
                'accidents.type_of_injury',
                'accidents.treatment',
                'accidents.status',
                'employees.employee_name',
                'employees.nik',
                'employees.departement',
                'employees.employee_photo',
            ])
            ->get()
            ->map(fn($accident) => [
                'date' => Carbon::parse($accident->date_of_accident)->translatedFormat('d M Y'),
                'type' => $accident->types_of_accident === 'work_accident'
                    ? 'Kecelakaan kerja'
                    : 'Kecelakaan lalu lintas',
                'employee' => $accident->employee_name,
                'nik' => $accident->nik,
                'departement' => $accident->departement,
                'photo_url' => $accident->employee_photo
                    ? asset('storage/' . $accident->employee_photo)
                    : null,
                'location' => $accident->location_of_accident,
                'chronology' => $accident->chronology,
                'injury' => $accident->type_of_injury,
                'treatment' => $accident->treatment,
                'status' => match ($accident->status) {
                    'handled' => 'Selesai ditangani',
                    'being handled' => 'Sedang ditangani',
                    default => 'Belum diisi',
                },
            ])
            ->values();

        return response()->json([
            'period' => $start === $end
                ? Carbon::parse($start)->translatedFormat('d M Y')
                : Carbon::parse($start)->translatedFormat('d M Y') . ' - ' . Carbon::parse($end)->translatedFormat('d M Y'),
            'items' => $items,
        ]);
    }
}
