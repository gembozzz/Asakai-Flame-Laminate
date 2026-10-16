<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    /**
     * Default Production Achievement: kemarin sampai hari ini; chart harian lainnya memakai kemarin.
     * Kecelakaan kerja Safety memakai bulan berjalan, sedangkan Work Accident di Ringkasan
     * memakai rentang pekan Senin sampai Minggu.
     * Rentang > 62 hari dikelompokkan per bulan, selain itu per hari.
     */
    private function range(Request $request, string $prefix, bool $useRequestRange = true): array
    {
        $today = now('Asia/Jakarta');
        $defaultEnd = match ($prefix) {
            'acc' => $today->copy()->endOfMonth()->startOfDay(),
            'acc_summary' => $today->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay(),
            'prod' => $today->copy()->startOfDay(),
            default => $today->copy()->subDay()->startOfDay(),
        };
        $defaultStart = match ($prefix) {
            'acc' => $today->copy()->startOfMonth(),
            'acc_summary' => $today->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(),
            'prod' => $defaultEnd->copy()->subDay(),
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
    private function fill(array $range, $data): array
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
            'labels'   => $rows->map(fn($row) => $range['keys'][$row->k] ?? $row->k)->values()->all(),
            'schedule' => $rows->map(fn($row) => (int) $row->target)->values()->all(),
            'achievementSchedule' => (int) $rows->sum('achievement_target'),
            'actual'   => $rows->map(fn($row) => (int) $row->realization)->values()->all(),
            'variance' => $rows->map(fn($row) => (int) $row->variance)->values()->all(),
        ];
    }

    // Rekap qty per defect type per bucket: [tipe => [qty bucket 1, qty bucket 2, ...]]
    private function byType($rows, array $range): array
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

    /* ===================== HALAMAN & ENDPOINT ===================== */

    public function index(Request $request)
    {
        $customRanges = explode(',', (string) $request->query('ranges', ''));
        $hasCustomRange = fn(string $prefix) => in_array($prefix, $customRanges, true);

        $prodR = $this->range($request, 'prod', $hasCustomRange('prod'));
        $flowR = $this->range($request, 'flow', $hasCustomRange('flow'));
        $accR  = $this->range($request, 'acc', $hasCustomRange('acc'));
        $accSummaryR = $this->range($request, 'acc_summary', $hasCustomRange('acc_summary'));
        $absR  = $this->range($request, 'abs', $hasCustomRange('abs'));

        $prod = $this->prodData($prodR);
        $flow = $this->flowData($flowR);
        $acc  = $this->accData($accR);
        $accSummary = $this->accData($accSummaryR);

        // 4) Karyawan tidak hadir pada tanggal terpilih
        $absent   = $this->absentData($absR);
        $absLabel = $this->rangeLabel($absR);

        return view('dashboard.dashboard', compact('absR', 'absLabel', 'prodR', 'flowR', 'accR', 'accSummaryR', 'prod', 'flow', 'acc', 'accSummary', 'absent'));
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

    private function wipActualExpression(): string
    {
        return 'CASE WHEN COALESCE(sch_wips.actual_roll, 0) > 0 '
            .'THEN COALESCE(sch_wips.actual_meter, 0) '
            .'ELSE COALESCE(sch_wips.actual, 0) END';
    }

    private function wipTotals(string $date): object
    {
        $actualExpression = $this->wipActualExpression();

        return DB::table('sch_wip_headers')
            ->leftJoin('sch_wips', 'sch_wips.schwip_id', '=', 'sch_wip_headers.wip_id')
            ->where('sch_wip_headers.schedule_date', $date)
            ->selectRaw('COALESCE(SUM(sch_wips.meter), 0) AS schedule')
            ->selectRaw("COALESCE(SUM($actualExpression), 0) AS actual")
            ->selectRaw('COUNT(sch_wips.id) AS item_count')
            ->first();
    }

    public function productionAchievement()
    {
        $today = Carbon::today('Asia/Jakarta');
        $earliestDate = $today->copy()->subDays(31)->toDateString();
        $todayDate = $today->toDateString();

        $wipDate = DB::table('sch_wip_headers as headers')
            ->where('headers.schedule_date', '>=', $earliestDate)
            ->where('headers.schedule_date', '<', $todayDate)
            ->whereExists(function ($query) {
                $query->selectRaw('1')
                    ->from('sch_wips')
                    ->whereColumn('sch_wips.schwip_id', 'headers.wip_id')
                    ->groupBy('sch_wips.schwip_id')
                    ->havingRaw('SUM(COALESCE(sch_wips.meter, 0)) > 0');
            })
            ->max('headers.schedule_date');
        $achievementDate = DB::table('prod_achievs')
            ->where('prod_date', '>=', $earliestDate)
            ->where('prod_date', '<', $todayDate)
            ->where('prod_target', '>', 0)
            ->max('prod_date');
        $date = max(array_filter([$wipDate, $achievementDate]) ?: [null]);

        if ($date === null) {
            return response()->json([
                'tanggal' => null,
                'is_yesterday' => false,
                'has_data' => false,
                'schedule' => 0,
                'actual' => 0,
                'balance' => 0,
                'achievement' => 0,
            ]);
        }

        $totals = DB::table('prod_achievs')
            ->whereDate('prod_date', $date)
            ->selectRaw('COALESCE(SUM(prod_target), 0) AS schedule')
            ->selectRaw('COALESCE(SUM(prod_realization), 0) AS actual')
            ->first();
        $schedule = (float) $totals->schedule;
        $actual = (float) $totals->actual;

        if ($schedule <= 0) {
            $wipTotals = $this->wipTotals((string) $date);
            $schedule = (float) $wipTotals->schedule;
            $actual = (float) $wipTotals->actual;
        }
        $balance = $actual > 0 ? $actual - $schedule : 0;

        return response()->json([
            'tanggal' => (string) $date,
            'is_yesterday' => (string) $date === $today->copy()->subDay()->toDateString(),
            'has_data' => $schedule > 0,
            'schedule' => $schedule,
            'actual' => $actual,
            'balance' => $balance,
            'achievement' => $schedule > 0 ? ($actual / $schedule) * 100 : 0,
        ]);
    }

    public function productionToday()
    {
        $today = Carbon::today('Asia/Jakarta')->toDateString();
        $actualExpression = $this->wipActualExpression();

        $totals = $this->wipTotals($today);
        $rows = DB::table('sch_wip_headers')
            ->join('sch_wips', 'sch_wips.schwip_id', '=', 'sch_wip_headers.wip_id')
            ->where('sch_wip_headers.schedule_date', $today)
            ->select('sch_wips.id', 'sch_wips.wip_code')
            ->selectRaw('COALESCE(SUM(sch_wips.meter), 0) AS schedule')
            ->selectRaw("COALESCE(SUM($actualExpression), 0) AS actual")
            ->groupBy('sch_wips.id', 'sch_wips.wip_code')
            ->orderByDesc('schedule')
            ->orderBy('sch_wips.id')
            ->limit(8)
            ->get();

        if ((float) $totals->schedule <= 0) {
            $achievement = DB::table('prod_achievs')
                ->whereDate('prod_date', $today)
                ->selectRaw('COALESCE(SUM(prod_target), 0) AS schedule')
                ->selectRaw('COALESCE(SUM(prod_realization), 0) AS actual')
                ->first();
            $schedule = (float) $achievement->schedule;
            $actual = (float) $achievement->actual;

            return response()->json([
                'tanggal' => $today,
                'has_data' => $schedule > 0,
                'schedule' => $schedule,
                'actual' => $actual,
                'balance' => $actual > 0 ? $actual - $schedule : 0,
                'items' => $schedule > 0 ? [[
                    'label' => 'Schedule Produksi',
                    'schedule' => $schedule,
                    'actual' => $actual,
                    'balance' => $actual > 0 ? $actual - $schedule : 0,
                ]] : [],
            ]);
        }

        $items = $rows->map(fn ($row) => [
            'label' => trim((string) $row->wip_code) !== '' ? $row->wip_code : 'WIP '.$row->id,
            'schedule' => (float) $row->schedule,
            'actual' => (float) $row->actual,
            'balance' => (float) $row->actual > 0
                ? (float) $row->actual - (float) $row->schedule
                : 0,
        ])->values();

        if ((int) $totals->item_count > 8) {
            $items->push([
                'label' => 'Lainnya',
                'schedule' => max(0, (float) $totals->schedule - (float) $rows->sum('schedule')),
                'actual' => max(0, (float) $totals->actual - (float) $rows->sum('actual')),
                'balance' => max(0, (float) $totals->actual - (float) $rows->sum('actual')) > 0
                    ? max(0, (float) $totals->actual - (float) $rows->sum('actual'))
                        - max(0, (float) $totals->schedule - (float) $rows->sum('schedule'))
                    : 0,
            ]);
        }

        return response()->json([
            'tanggal' => $today,
            'has_data' => (float) $totals->schedule > 0,
            'schedule' => (float) $totals->schedule,
            'actual' => (float) $totals->actual,
            'balance' => (float) $totals->actual > 0
                ? (float) $totals->actual - (float) $totals->schedule
                : 0,
            'items' => $items,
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
        ]);

        $range = $this->range($request, 'abs');
        $rows  = $this->absentData($range);

        return response()->json([
            'label' => $this->rangeLabel($range),
            'count' => $rows->count(),
            'rows'  => $rows->values(),
        ]);
    }

    public function photos(Request $request)
    {
        $range = $this->range($request, 'flow');
        [$start, $end] = $range['between'];

        $source = in_array($request->input('source'), ['internal', 'outflow']) ? $request->input('source') : 'all';
        $type   = $request->input('type');
        $limit  = max(1, min((int) $request->input('limit', 12), 48));
        $offset = max(0, (int) $request->input('offset', 0));

        // Paginate defect records so each record appears once, regardless of photo count.
        $photoQuery = function (string $table, string $foreignKey, string $label) use ($start, $end, $type) {
            return DB::table($table . ' as r')
                ->join('defect_photos as p', 'p.' . $foreignKey, '=', 'r.id')
                ->select(
                    DB::raw("'{$label}' AS source"),
                    DB::raw('MIN(p.id) AS id'),
                    'r.id as record_id',
                    'r.finding_date',
                    'r.defect_type',
                    'r.defect_qty'
                )
                ->whereBetween('r.finding_date', [$start, $end])
                ->when($type, fn($q) => $q->where('r.defect_type', $type))
                ->groupBy('r.id', 'r.finding_date', 'r.defect_type', 'r.defect_qty');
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
            'i.id_barang as item_id',
            'i.customer',
            'i.model',
            'i.fabric',
            'i.color',
            'i.foam',
            'i.ft',
            'i.backing',
            'i.wip_code',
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
                'defect_type'  => $r->defect_type,
                'defect_qty'   => (float) $r->defect_qty,
                'finding_date' => Carbon::parse($r->finding_date)->format('d M Y'),
                'photo_url'    => $photos[0] ?? null,
                'photos'       => $photos,
                'item'         => $d && $d->item_id ? [
                    'id_barang' => $d->item_id,
                    'customer'  => $d->customer,
                    'model'     => $d->model,
                    'fabric'    => $d->fabric,
                    'color'     => $d->color,
                    'foam'      => $d->foam,
                    'ft'        => $d->ft,
                    'backing'   => $d->backing,
                    'wip_code'  => $d->wip_code,
                ] : null,
                'employee'     => $isInternal && $d && $d->employee_name ? [
                    'name' => $d->employee_name,
                    'nik'  => $d->nik,
                    'dept' => $d->departement,
                ] : null,
                'location'     => $isInternal ? null : ($d->location ?? null),
                'notes'        => $isInternal ? null : ($d->notes ?? null),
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
