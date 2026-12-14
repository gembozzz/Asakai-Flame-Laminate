<?php

namespace App\Http\Controllers;

use App\Exports\CalibrationRowsExport;
use App\Models\CalibrationInstrument;
use App\Models\CalibrationPlan;
use App\Models\CalibrationRecord;
use App\Services\CalibrationScheduleService;
use App\Support\CalibrationScheduleWorkbook;
use App\Support\PdfReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class CalibrationExportController extends Controller
{
    public function master(Request $request): BinaryFileResponse
    {
        [$headings, $rows] = $this->masterRows($request);

        return Excel::download(new CalibrationRowsExport($headings, $rows), 'master-alat-kalibrasi.xlsx');
    }

    public function masterPdf(Request $request, PdfReport $pdf): Response
    {
        [$headings, $rows] = $this->masterRows($request);

        return $pdf->stream('pdf.reports.calibration', [
            'headings' => $headings, 'rows' => $rows, 'filters' => $request->only(['type', 'search']),
        ], 'Master Alat Kalibrasi');
    }

    public function internal(Request $request, CalibrationScheduleWorkbook $workbook): BinaryFileResponse
    {
        [$rows, $year] = $this->internalRows($request);

        return $workbook->downloadExcel('internal', $year, $rows, 'schedule-kalibrasi-internal.xlsx');
    }

    public function internalPdf(Request $request, CalibrationScheduleWorkbook $workbook): BinaryFileResponse
    {
        [$rows, $year] = $this->internalRows($request);

        return $workbook->downloadPdf('internal', $year, $rows, 'schedule-kalibrasi-internal.pdf');
    }

    public function external(Request $request, CalibrationScheduleWorkbook $workbook): BinaryFileResponse
    {
        [$rows, $year] = $this->intervalScheduleRows($request);

        return $workbook->downloadExcel('external', $year, $rows, 'schedule-kalibrasi-external.xlsx');
    }

    public function externalPdf(Request $request, CalibrationScheduleWorkbook $workbook): BinaryFileResponse
    {
        [$rows, $year] = $this->intervalScheduleRows($request);

        return $workbook->downloadPdf('external', $year, $rows, 'schedule-kalibrasi-external.pdf');
    }

    public function masterSchedule(Request $request, CalibrationScheduleWorkbook $workbook): BinaryFileResponse
    {
        [$rows, $year] = $this->intervalScheduleRows($request, 'master');

        return $workbook->downloadExcel('master', $year, $rows, 'schedule-kalibrasi-master-alat.xlsx');
    }

    public function masterSchedulePdf(Request $request, CalibrationScheduleWorkbook $workbook): BinaryFileResponse
    {
        [$rows, $year] = $this->intervalScheduleRows($request, 'master');

        return $workbook->downloadPdf('master', $year, $rows, 'schedule-kalibrasi-master-alat.pdf');
    }

    private function masterRows(Request $request): array
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:all,internal,external,master'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);
        $query = CalibrationInstrument::query()->where('is_active', true);
        $this->applyType($query, $filters['type'] ?? 'all');
        $this->applySearch($query, $filters['search'] ?? '', ['inst_no', 'inst_no_new', 'name', 'brand', 'department', 'location']);
        $rows = $query->orderByRaw('COALESCE(inst_no_new, inst_no)')->get()->map(function (CalibrationInstrument $instrument, int $index): array {
            $internalMonths = $instrument->calibration_type === 'internal' && $instrument->first_plan_month
                ? app(\App\Services\CalibrationScheduleService::class)->internalMonths((int) $instrument->first_plan_month)
                : [];
            $nextDate = in_array($instrument->calibration_type, ['external', 'master'], true)
                ? app(\App\Services\CalibrationScheduleService::class)->nextExternalDate($instrument)
                : null;

            return [
                $index + 1,
                $instrument->inst_no_new ?: $instrument->inst_no ?: '-',
                $instrument->name,
                $instrument->brand ?: '-',
                $instrument->capacity ?: '-',
                $instrument->department,
                $instrument->location,
                match ($instrument->calibration_type) {
                    'internal' => 'Internal',
                    'master' => 'Master Alat',
                    default => 'External',
                },
                $instrument->calibration_type === 'internal' ? '2× / tahun · 6 bln' : '1× per '.((int) $instrument->interval_months / 12).' tahun',
                $instrument->calibration_type === 'internal'
                    ? collect($internalMonths)->map(fn (int $month) => CalibrationController::monthShort($month))->implode(' · ')
                    : ($nextDate ? CalibrationController::monthShort($nextDate->month).' '.$nextDate->year : 'Belum ada data'),
            ];
        })->all();

        return [[
            'No.', 'Inst No.', 'Nama Alat', 'Merk', 'Kapasitas', 'Dept', 'Lokasi', 'Tipe', 'Frekuensi', 'Plan',
        ], $rows];
    }

    private function internalRows(Request $request): array
    {
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:2020,2100'],
            'filter' => ['nullable', 'in:all,month,late'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);
        $year = (int) ($filters['year'] ?? now()->year);
        $today = CarbonImmutable::today();
        $schedules = app(CalibrationScheduleService::class);
        $query = CalibrationInstrument::query()->where('is_active', true)->where('calibration_type', 'internal');
        $this->applySearch($query, $filters['search'] ?? '', ['inst_no', 'inst_no_new', 'name', 'brand', 'department']);
        if (($filters['filter'] ?? 'all') === 'month') {
            $month = $year > $today->year ? 1 : $today->month;
            $query->whereHas('plans', fn (Builder $builder) => $builder->where('plan_year', $year)->where('plan_month', $month)->whereDoesntHave('record'));
        }
        $instruments = $query->with('plans.record')->orderByRaw('COALESCE(inst_no_new, inst_no)')->get();
        if (($filters['filter'] ?? 'all') === 'late') {
            $instruments = $instruments->filter(fn (CalibrationInstrument $instrument): bool => $instrument->plans
                ->contains(fn (CalibrationPlan $plan): bool => (int) $plan->plan_year === $year
                    && $plan->record === null
                    && $schedules->isLate(
                        $schedules->internalPlanDate($plan),
                        'internal',
                        $today,
                    )));
        }
        $rows = [];
        foreach ($instruments as $index => $instrument) {
            $plans = $instrument->plans()->with('record')->where('plan_year', $year)->get()->groupBy('plan_month');
            $actuals = $instrument->records()
                ->with('plan')
                ->whereYear('calibrated_at', $year)
                ->orderByDesc('calibrated_at')
                ->get()
                ->groupBy(fn (CalibrationRecord $record): int => (int) $record->calibrated_at->month);
            $cells = [];
            foreach (range(1, 12) as $month) {
                $monthPlans = $plans->get($month, collect());
                $actual = $actuals->get($month)?->first();
                $cells[] = $monthPlans->isNotEmpty() ? 'o' : '';
                $cells[] = $actual ? 'o' : '';
            }
            $latest = $instrument->records()->whereYear('calibrated_at', $year)->orderByDesc('calibrated_at')->first();
            $rows[] = [
                $index + 1,
                $instrument->inst_no_new ?: '-',
                $instrument->name,
                $instrument->brand ?: '-',
                $instrument->capacity ?: '-',
                $instrument->department,
                $instrument->location,
                '6 Bln',
                'Internal',
                ...$cells,
                ! $latest ? '-' : (($latest->certificate_path || $latest->certificate_legacy) ? 'Ada' : 'Belum upload'),
            ];
        }

        return [$rows, $year];
    }

    private function intervalScheduleRows(Request $request, string $type = 'external'): array
    {
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:2020,2100'],
            'filter' => ['nullable', 'in:all,late,soon,scheduled,nocert'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);
        $year = (int) ($filters['year'] ?? now()->year);
        $today = CarbonImmutable::today();
        $schedules = app(CalibrationScheduleService::class);
        $query = CalibrationInstrument::query()
            ->with(['records' => fn ($builder) => $builder->orderByDesc('calibrated_at')])
            ->where('is_active', true)
            ->where('calibration_type', $type);
        $this->applySearch($query, $filters['search'] ?? '', ['inst_no', 'inst_no_new', 'name', 'brand', 'department', 'location']);
        $data = $query->get()->map(function (CalibrationInstrument $instrument) use ($today, $year, $schedules, $type): array {
            $record = $instrument->records->first();
            $nextDate = $schedules->nextExternalDate($instrument);
            $days = $nextDate ? (int) $today->diffInDays($nextDate, false) : null;
            $late = $nextDate && $schedules->isLate(
                $nextDate,
                $type,
                $today,
            );
            $status = $days === null ? 'Data kosong' : ($late ? 'Terlambat' : ($days <= 90 ? 'Segera' : 'Terjadwal'));
            $certificate = $record && ($record->certificate_path || $record->certificate_legacy);
            $recordsByMonth = $instrument->records
                ->filter(fn (CalibrationRecord $item): bool => (int) $item->calibrated_at->year === $year)
                ->groupBy(fn (CalibrationRecord $item): int => (int) $item->calibrated_at->month);
            $months = collect(range(1, 12))->map(function (int $month) use ($recordsByMonth, $nextDate, $year): array {
                $actual = $recordsByMonth->get($month)?->first();
                $planned = $nextDate && $nextDate->year === $year && $nextDate->month === $month;

                return [
                    $planned ? 'o' : '',
                    $actual ? 'o' : '',
                ];
            })->all();

            return [
                'instrument' => $instrument,
                'next_date' => $nextDate,
                'last_date' => ($record?->calibrated_at ?: $instrument->last_calibrated_at)?->format('Y-m-d'),
                'days' => $days,
                'status' => $status,
                'certificate' => $certificate,
                'has_record' => (bool) $record,
                'months' => $months,
            ];
        })->filter(function (array $row) use ($filters): bool {
            return match ($filters['filter'] ?? 'all') {
                'late' => $row['status'] === 'Terlambat',
                'soon' => $row['status'] === 'Segera',
                'scheduled' => $row['status'] === 'Terjadwal',
                'nocert' => ! $row['certificate'],
                default => true,
            };
        })->sortBy(fn (array $row) => $row['next_date']?->format('Y-m-d') ?? '9999-12-31')->values();
        $rows = $data->map(function (array $row, int $index) use ($year): array {
            /** @var CalibrationInstrument $instrument */
            $instrument = $row['instrument'];

            return [
                $index + 1,
                $instrument->inst_no_new ?: '-',
                $instrument->name,
                $instrument->brand ?: '-',
                $instrument->capacity ?: '-',
                $instrument->department,
                $instrument->location,
                ((int) ($instrument->interval_months ?: 12) / 12).' Tahun',
                $row['last_date'],
                ...collect($row['months'])->flatten()->all(),
                $row['next_date']?->year === $year + 1 ? 'o' : '',
                ! $row['has_record'] ? '-' : ($row['certificate'] ? 'Ada' : 'Belum upload'),
            ];
        })->all();

        return [$rows, $year];
    }

    private function applyType(Builder $query, string $type): void
    {
        if ($type !== 'all') {
            $query->where('calibration_type', $type);
        }
    }

    private function applySearch(Builder $query, string $search, array $columns): void
    {
        if ($search === '') {
            return;
        }
        $query->where(function (Builder $builder) use ($search, $columns): void {
            foreach ($columns as $column) {
                $builder->orWhere($column, 'like', '%'.$search.'%');
            }
        });
    }
}
