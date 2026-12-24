<?php

namespace App\Http\Controllers;

use App\Exports\CalibrationRowsExport;
use App\Models\CalibrationInstrument;
use App\Reports\CalibrationExternalReport;
use App\Reports\CalibrationInternalReport;
use App\Reports\CalibrationMasterReport;
use App\Services\CalibrationScheduleService;
use App\Support\CalibrationScheduleReportRenderer;
use App\Support\PdfReport;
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

    public function internal(
        Request $request,
        CalibrationInternalReport $builder,
        CalibrationScheduleReportRenderer $renderer,
    ): BinaryFileResponse {
        return $renderer->downloadExcel($builder->build($request));
    }

    public function internalPdf(
        Request $request,
        CalibrationInternalReport $builder,
        CalibrationScheduleReportRenderer $renderer,
    ): Response {
        return $renderer->downloadPdf($builder->build($request));
    }

    public function external(
        Request $request,
        CalibrationExternalReport $builder,
        CalibrationScheduleReportRenderer $renderer,
    ): BinaryFileResponse {
        return $renderer->downloadExcel($builder->build($request));
    }

    public function externalPdf(
        Request $request,
        CalibrationExternalReport $builder,
        CalibrationScheduleReportRenderer $renderer,
    ): Response {
        return $renderer->downloadPdf($builder->build($request));
    }

    public function masterSchedule(
        Request $request,
        CalibrationMasterReport $builder,
        CalibrationScheduleReportRenderer $renderer,
    ): BinaryFileResponse {
        return $renderer->downloadExcel($builder->build($request));
    }

    public function masterSchedulePdf(
        Request $request,
        CalibrationMasterReport $builder,
        CalibrationScheduleReportRenderer $renderer,
    ): Response {
        return $renderer->downloadPdf($builder->build($request));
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
                ? app(CalibrationScheduleService::class)->internalMonths((int) $instrument->first_plan_month)
                : [];
            $nextDate = in_array($instrument->calibration_type, ['external', 'master'], true)
                ? app(CalibrationScheduleService::class)->nextExternalDate($instrument)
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
