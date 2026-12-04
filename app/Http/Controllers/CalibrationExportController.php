<?php

namespace App\Http\Controllers;

use App\Exports\CalibrationRowsExport;
use App\Models\CalibrationInstrument;
use App\Models\CalibrationPlan;
use App\Models\CalibrationRecord;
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

    public function internal(Request $request): BinaryFileResponse
    {
        [$headings, $rows] = $this->internalRows($request);

        return Excel::download(new CalibrationRowsExport($headings, $rows), 'schedule-kalibrasi-internal.xlsx');
    }

    public function internalPdf(Request $request, PdfReport $pdf): Response
    {
        [$headings, $rows] = $this->internalRows($request);

        return $pdf->stream('pdf.reports.calibration', [
            'headings' => $headings, 'rows' => $rows, 'filters' => $request->only(['year', 'filter', 'search']),
        ], 'Schedule Kalibrasi Internal');
    }

    public function external(Request $request): BinaryFileResponse
    {
        [$headings, $rows] = $this->externalRows($request);

        return Excel::download(new CalibrationRowsExport($headings, $rows), 'schedule-kalibrasi-external.xlsx');
    }

    public function externalPdf(Request $request, PdfReport $pdf): Response
    {
        [$headings, $rows] = $this->externalRows($request);

        return $pdf->stream('pdf.reports.calibration', [
            'headings' => $headings, 'rows' => $rows, 'filters' => $request->only(['year', 'filter', 'search']),
        ], 'Schedule Kalibrasi External');
    }

    private function masterRows(Request $request): array
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:all,internal,external'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);
        $query = CalibrationInstrument::query()->where('is_active', true);
        $this->applyType($query, $filters['type'] ?? 'all');
        $this->applySearch($query, $filters['search'] ?? '', ['inst_no', 'inst_no_new', 'name', 'brand', 'department', 'location']);
        $rows = $query->orderByRaw('COALESCE(inst_no_new, inst_no)')->get()->map(function (CalibrationInstrument $instrument, int $index): array {
            $internalMonths = $instrument->calibration_type === 'internal' && $instrument->first_plan_month
                ? app(\App\Services\CalibrationScheduleService::class)->internalMonths((int) $instrument->first_plan_month)
                : [];
            $nextDate = $instrument->calibration_type === 'external'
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
                ucfirst($instrument->calibration_type),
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
        $query = CalibrationInstrument::query()->where('is_active', true)->where('calibration_type', 'internal');
        $this->applySearch($query, $filters['search'] ?? '', ['inst_no', 'inst_no_new', 'name', 'brand', 'department']);
        if (($filters['filter'] ?? 'all') === 'month') {
            $month = $year > $today->year ? 1 : $today->month;
            $query->whereHas('plans', fn (Builder $builder) => $builder->where('plan_year', $year)->where('plan_month', $month)->whereDoesntHave('record'));
        } elseif (($filters['filter'] ?? 'all') === 'late') {
            $query->whereHas('plans', function (Builder $builder) use ($today): void {
                $builder->where(fn (Builder $builder) => $builder->where('plan_year', '<', $today->year)
                    ->orWhere(fn (Builder $builder) => $builder->where('plan_year', $today->year)->where('plan_month', '<', $today->month)))
                    ->whereDoesntHave('record');
            });
        }
        $instruments = $query->orderByRaw('COALESCE(inst_no_new, inst_no)')->get();
        $headings = ['No.', 'Inst No. Baru', 'Nama Alat', 'Merk', 'Kapasitas', 'Dept'];
        foreach (range(1, 12) as $month) {
            $headings[] = CalibrationController::monthShort($month);
        }
        $headings[] = 'Sertifikat';
        $rows = [];
        foreach ($instruments as $index => $instrument) {
            $plans = $instrument->plans()->with('record')->where('plan_year', $year)->get()->keyBy('plan_month');
            $actuals = $instrument->records()
                ->with('plan')
                ->whereYear('calibrated_at', $year)
                ->orderByDesc('calibrated_at')
                ->get()
                ->groupBy(fn (CalibrationRecord $record): int => (int) $record->calibrated_at->month);
            $cells = [];
            foreach (range(1, 12) as $month) {
                $plan = $plans->get($month);
                $parts = [];
                if ($plan) {
                    $parts[] = $plan->record
                        ? 'Plan'
                        : (CarbonImmutable::create($year, $month, 1)->lt($today->startOfMonth()) ? 'Terlambat' : 'Plan');
                }
                $actual = $actuals->get($month)?->first();
                if ($actual) {
                    $parts[] = $actual->calibrated_at->format('d/m');
                }
                $cells[] = $parts ? implode(' · ', $parts) : '-';
            }
            $latest = $instrument->records()->whereYear('calibrated_at', $year)->orderByDesc('calibrated_at')->first();
            $rows[] = [
                $index + 1,
                $instrument->inst_no_new ?: '-',
                $instrument->name,
                $instrument->brand ?: '-',
                $instrument->capacity ?: '-',
                $instrument->department,
                ...$cells,
                ! $latest ? '-' : (($latest->certificate_path || $latest->certificate_legacy) ? 'Ada' : 'Belum upload'),
            ];
        }

        return [$headings, $rows];
    }

    private function externalRows(Request $request): array
    {
        $filters = $request->validate([
            'year' => ['nullable', 'integer', 'between:2020,2100'],
            'filter' => ['nullable', 'in:all,late,soon,scheduled,nocert'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);
        $year = (int) ($filters['year'] ?? now()->year);
        $today = CarbonImmutable::today();
        $query = CalibrationInstrument::query()
            ->with(['records' => fn ($builder) => $builder->orderByDesc('calibrated_at')])
            ->where('is_active', true)
            ->where('calibration_type', 'external');
        $this->applySearch($query, $filters['search'] ?? '', ['inst_no', 'inst_no_new', 'name', 'brand', 'department', 'location']);
        $data = $query->get()->map(function (CalibrationInstrument $instrument) use ($today, $year): array {
            $record = $instrument->records->first();
            $nextDate = app(\App\Services\CalibrationScheduleService::class)->nextExternalDate($instrument);
            $days = $nextDate ? (int) $today->diffInDays($nextDate, false) : null;
            $status = $days === null ? 'Data kosong' : ($days < 0 ? 'Terlambat' : ($days <= 90 ? 'Segera' : 'Terjadwal'));
            $certificate = $record && ($record->certificate_path || $record->certificate_legacy);
            $recordsByMonth = $instrument->records
                ->filter(fn (CalibrationRecord $item): bool => (int) $item->calibrated_at->year === $year)
                ->groupBy(fn (CalibrationRecord $item): int => (int) $item->calibrated_at->month);
            $months = collect(range(1, 12))->map(function (int $month) use ($recordsByMonth, $nextDate, $today, $year): string {
                $actual = $recordsByMonth->get($month)?->first();
                if ($actual) {
                    return $actual->calibrated_at->format('d/m');
                }
                if (! $nextDate || $nextDate->year !== $year || $nextDate->month !== $month) {
                    return '-';
                }

                return CarbonImmutable::create($year, $month, 1)->lt($today->startOfMonth()) ? 'Terlambat' : 'Plan';
            })->all();

            return [
                'instrument' => $instrument,
                'next_date' => $nextDate,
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
        $headings = ['No.', 'Inst No. Baru', 'Nama Alat', 'Merk', 'Kapasitas', 'Dept', 'Lokasi'];
        foreach (range(1, 12) as $month) {
            $headings[] = CalibrationController::monthShort($month);
        }
        $headings[] = 'Sertifikat';
        $rows = $data->map(function (array $row, int $index): array {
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
                ...$row['months'],
                ! $row['has_record'] ? '-' : ($row['certificate'] ? 'Ada' : 'Belum upload'),
            ];
        })->all();

        return [$headings, $rows];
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
