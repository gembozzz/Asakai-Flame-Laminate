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
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class ReportExportController extends Controller
{
    public function qualityInternal(Request $request)
    {
        [$start, $end] = $this->validatedPeriod($request);
        $hasData = InternalReject::query()
            ->whereBetween('finding_date', [$start, $end])
            ->exists();

        $export = new QualityInternalExport($start, $end, $request->user()->name, $this->printedAt(), $hasData);

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download($export, "quality-internal_{$start}_{$end}.xlsx");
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

    private function printedAt(): CarbonImmutable
    {
        return CarbonImmutable::now('Asia/Jakarta');
    }
}
