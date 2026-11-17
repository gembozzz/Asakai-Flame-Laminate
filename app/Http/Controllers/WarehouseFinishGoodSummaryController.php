<?php

namespace App\Http\Controllers;

use App\Exports\FinishGoodSummaryExport;
use App\Services\FinishGoodSummaryData;
use App\Support\PdfReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class WarehouseFinishGoodSummaryController extends Controller
{
    public function index(): View
    {
        return view('warehouse-finish-good.summary');
    }

    public function data(Request $request, FinishGoodSummaryData $summary): JsonResponse
    {
        return response()->json($summary->build($this->validatedFilters($request)));
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new FinishGoodSummaryExport($this->validatedFilters($request)),
            'summary-finish-good.xlsx',
        );
    }

    public function exportPdf(Request $request, FinishGoodSummaryData $summary, PdfReport $pdf): Response
    {
        $filters = $this->validatedFilters($request);
        $data = $summary->build($filters);

        return $pdf->stream('pdf.reports.warehouse-finish-good-summary', [
            'filters' => $filters,
            ...$data,
        ], 'Summary Warehouse Finish Good');
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'customer' => ['nullable', 'string', 'max:255'],
            'quality_status' => ['nullable', 'in:ok,hold,repair,ng'],
            'source_type' => ['nullable', 'in:regular,trial'],
        ]);
    }
}
