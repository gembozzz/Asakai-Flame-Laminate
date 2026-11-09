<?php

namespace App\Http\Controllers;

use App\Exports\AttendanceExport;
use App\Exports\DowntimeExport;
use App\Exports\ProductionAchievementExport;
use App\Exports\QualityExternalExport;
use App\Exports\QualityInternalExport;
use App\Models\Attendance;
use App\Models\Downtime;
use App\Models\InternalReject;
use App\Models\OutflowDefect;
use App\Models\ProdAchiev;
use App\Services\InternalRejectColumnFilter;
use App\Support\PdfReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class ReportExportController extends Controller
{
    public function qualityInternal(Request $request, InternalRejectColumnFilter $columnFilter)
    {
        [$start, $end] = $this->validatedPeriod($request);
        [$filters, $globalSearch] = $this->validatedQualityInternalFilters($request, $columnFilter);
        $query = InternalReject::query()->whereBetween('finding_date', [$start, $end]);
        $columnFilter->applyGlobalSearch($query, $globalSearch);
        $columnFilter->applyFilters($query, $filters);
        $hasData = $query->exists();

        $export = new QualityInternalExport(
            $start,
            $end,
            $request->user()->name,
            $this->printedAt(),
            $hasData,
            $filters,
            $globalSearch,
            $columnFilter,
        );

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download($export, "quality-internal_{$start}_{$end}.xlsx");
    }

    public function qualityInternalPdf(
        Request $request,
        PdfReport $pdf,
        InternalRejectColumnFilter $columnFilter,
    )
    {
        [$start, $end] = $this->validatedPeriod($request);
        [$filters, $globalSearch] = $this->validatedQualityInternalFilters($request, $columnFilter);
        $query = InternalReject::query()->whereBetween('finding_date', [$start, $end]);
        $columnFilter->applyGlobalSearch($query, $globalSearch);
        $columnFilter->applyFilters($query, $filters);
        $export = new QualityInternalExport(
            $start,
            $end,
            $request->user()->name,
            $this->printedAt(),
            $query->exists(),
            $filters,
            $globalSearch,
            $columnFilter,
        );
        $rows = $pdf->mappedRows($export->query(), function (InternalReject $reject) use ($export): array {
            $row = $export->map($reject);
            $row[1] = CarbonImmutable::parse($reject->finding_date, 'Asia/Jakarta')->format('d/m/Y');

            return $row;
        });

        return $pdf->stream('pdf.reports.quality-internal', [
            'filters' => ['start' => $start, 'end' => $end],
            'rows' => $rows,
            'summary' => ['Jumlah data' => count($rows), 'Total defect qty' => array_sum(array_column($rows, 15))],
        ], 'Laporan Quality Internal');
    }

    public function qualityExternal(Request $request)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $hasData = OutflowDefect::query()
            ->whereBetween('finding_date', [$start, $end])
            ->exists();

        $export = new QualityExternalExport($start, $end, $request->user()->name, $this->printedAt(), $hasData);

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download($export, "quality-external_{$start}_{$end}.xlsx");
    }

    public function qualityExternalPdf(Request $request, PdfReport $pdf)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $export = new QualityExternalExport($start, $end, $request->user()->name, $this->printedAt(), true);
        $rows = $pdf->mappedRows($export->query(), function (OutflowDefect $defect) use ($export): array {
            $row = $export->map($defect);
            $row[1] = CarbonImmutable::parse($defect->finding_date, 'Asia/Jakarta')->format('d/m/Y');

            return $row;
        });

        return $pdf->stream('pdf.reports.quality-external', [
            'filters' => ['start' => $start, 'end' => $end],
            'rows' => $rows,
            'summary' => ['Jumlah data' => count($rows), 'Total defect qty' => array_sum(array_column($rows, 15))],
        ], 'Laporan Quality External');
    }

    public function productionAchievement(Request $request)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $hasProductionData = ProdAchiev::query()
            ->whereBetween('prod_date', [$start, $end])
            ->exists();
        $export = new ProductionAchievementExport(
            $start,
            $end,
            $request->user()->name,
            $this->printedAt(),
            $hasProductionData
        );

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download($export, "production-achievement_{$start}_{$end}.xlsx");
    }

    public function productionAchievementPdf(Request $request, PdfReport $pdf)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $export = new ProductionAchievementExport($start, $end, $request->user()->name, $this->printedAt(), true);
        $dailyRows = $export->collection();
        $pdf->assertRowCount($dailyRows->count());
        $rows = $dailyRows->map(function (object $dailyRow) use ($export): array {
            $row = $export->map($dailyRow);
            $row[0] = CarbonImmutable::parse($dailyRow->date, 'Asia/Jakarta')->format('d/m/Y');

            return $row;
        })->all();
        $schedule = array_sum(array_column($rows, 1));
        $actual = array_sum(array_column($rows, 2));

        return $pdf->stream('pdf.reports.production-achievement', [
            'filters' => ['start' => $start, 'end' => $end],
            'rows' => $rows,
            'summary' => [
                'Total schedule' => $schedule,
                'Total aktual' => $actual,
                'Total balance' => $actual > 0 ? $actual - $schedule : 0,
                'Pencapaian' => $schedule > 0 ? number_format($actual / $schedule * 100, 1).'%' : '-',
            ],
        ], 'Laporan Pencapaian Produksi', 'portrait');
    }

    public function downtime(Request $request)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $query = Downtime::query()
            ->whereBetween('tanggal', [$start, $end]);
        $hasData = (clone $query)->exists();
        $export = new DowntimeExport(
            $start,
            $end,
            $request->user()->name,
            $this->printedAt(),
            $hasData
        );

        if ($request->boolean('preview')) {
            return response()->json([
                'headings' => $export->headings(),
                'rows' => $query->with('reporter:id,name')->limit(10)->get()->map(
                    fn (Downtime $downtime): array => $export->map($downtime)
                ),
                'total' => (clone $query)->count(),
            ]);
        }

        return Excel::download($export, "downtime_{$start}_{$end}.xlsx");
    }

    public function downtimePdf(Request $request, PdfReport $pdf)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $export = new DowntimeExport($start, $end, $request->user()->name, $this->printedAt(), true);
        $rows = $pdf->mappedRows($export->query(), function (Downtime $downtime) use ($export): array {
            $row = $export->map($downtime);
            $row[1] = CarbonImmutable::parse($downtime->tanggal, 'Asia/Jakarta')->format('d/m/Y');

            return $row;
        });

        return $pdf->stream('pdf.reports.downtime', [
            'filters' => ['start' => $start, 'end' => $end],
            'rows' => $rows,
            'summary' => [
                'Jumlah data' => count($rows),
                'Total durasi (menit)' => array_sum(array_column($rows, 7)),
                'Total loss (m)' => array_sum(array_column($rows, 8)),
            ],
        ], 'Laporan Downtime');
    }

    public function attendance(Request $request)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $hasData = Attendance::query()
            ->whereBetween('attendance_date', [$start, $end])
            ->exists();

        $export = new AttendanceExport($start, $end, $request->user()->name, $this->printedAt(), $hasData);

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download($export, "attendance_{$start}_{$end}.xlsx");
    }

    public function attendancePdf(Request $request, PdfReport $pdf)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $export = new AttendanceExport($start, $end, $request->user()->name, $this->printedAt(), true);
        $rows = $pdf->mappedRows($export->query(), function (Attendance $attendance) use ($export): array {
            $row = $export->map($attendance);
            $row[3] = CarbonImmutable::parse($attendance->attendance_date, 'Asia/Jakarta')->format('d/m/Y');

            return $row;
        });

        return $pdf->stream('pdf.reports.attendance', [
            'filters' => ['start' => $start, 'end' => $end],
            'rows' => $rows,
            'summary' => ['Jumlah data' => count($rows)],
        ], 'Laporan Attendance', 'portrait');
    }

    private function validatedPeriod(Request $request): array
    {
        $validated = $request->validate([
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
        ], [
            'start.required' => 'Tanggal mulai wajib diisi.',
            'start.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end.required' => 'Tanggal akhir wajib diisi.',
            'end.date_format' => 'Format tanggal akhir harus YYYY-MM-DD.',
            'end.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
        ]);

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $validated['start'], 'Asia/Jakarta');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $validated['end'], 'Asia/Jakarta');

        if ($start->diffInDays($end) >= 366) {
            throw ValidationException::withMessages([
                'end' => 'Rentang tanggal maksimal 366 hari.',
            ]);
        }

        return [$validated['start'], $validated['end']];
    }

    private function validatedQualityInternalFilters(
        Request $request,
        InternalRejectColumnFilter $columnFilter,
    ): array {
        $request->validate([
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
            'global_search' => ['nullable', 'string', 'max:200'],
        ]);

        $filters = $request->input('filters', []);
        $columnFilter->applyFilters(InternalReject::query(), $filters);

        return [$filters, trim((string) $request->input('global_search', ''))];
    }

    private function printedAt(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Jakarta');
    }
}
