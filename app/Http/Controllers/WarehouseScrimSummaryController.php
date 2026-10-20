<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseScrimSummaryExport;
use App\Exports\WarehouseScrimSummarySheet;
use App\Exports\WarehouseScrimSummaryLotsSheet;
use App\Models\WarehouseScrim;
use App\Support\PdfReport;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarehouseScrimSummaryController extends Controller
{
    public function index(): View
    {
        return view('warehouse-scrim.summary');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $rows = $this->summaryQuery($filters)
            ->orderBy('scrim_code')
            ->orderBy('scrim_type')
            ->orderBy('scrim_width')
            ->get();

        return response()->json([
            'items' => $rows->map(fn (object $row): array => $this->serializeSummary($row))->values(),
            'types' => $this->typeOptions(),
            'summary' => [
                'scrim_types' => $rows->count(),
                'available_count' => (int) $rows->sum(fn (object $row): int => (int) $row->available_count),
                'available_qty' => (float) $rows->sum(fn (object $row): float => (float) $row->available_qty),
                'exhausted_count' => (int) $rows->sum(fn (object $row): int => (int) $row->exhausted_count),
            ],
        ]);
    }

    public function detail(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $group = $request->validate([
            'scrim_code' => ['required', 'string', 'max:255'],
            'scrim_type' => ['required', 'string', 'max:255'],
            'scrim_width' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ]);

        $lots = $this->filteredRowsQuery($filters)
            ->where('scrim_code', $group['scrim_code'])
            ->where('scrim_type', $group['scrim_type'])
            ->where('scrim_width', $group['scrim_width'])
            ->select('lot_production')
            ->selectRaw('COUNT(*) as data_count')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as available_count', [WarehouseScrim::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_count', [WarehouseScrim::STATUS_ISSUED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseScrim::STATUS_IN_STOCK])
            ->selectRaw('MIN(received_at) as oldest_received_at')
            ->selectRaw('MAX(received_at) as newest_received_at')
            ->groupBy('lot_production')
            ->orderBy('lot_production')
            ->get()
            ->map(fn (object $row): array => [
                'lot_production' => $row->lot_production,
                'data_count' => (int) $row->data_count,
                'available_count' => (int) $row->available_count,
                'exhausted_count' => (int) $row->exhausted_count,
                'available_qty' => (float) $row->available_qty,
                'oldest_received_at' => $this->formatDate($row->oldest_received_at),
                'newest_received_at' => $this->formatDate($row->newest_received_at),
            ])
            ->values();

        return response()->json(['lots' => $lots]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new WarehouseScrimSummaryExport($this->validatedFilters($request)),
            'warehouse-scrim-summary.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $filters = $this->validatedFilters($request);
        $summarySheet = new WarehouseScrimSummarySheet($filters);
        $lotsSheet = new WarehouseScrimSummaryLotsSheet($filters);
        $summaryRows = $pdf->mappedRows($summarySheet->query(), fn (object $row): array => $summarySheet->map($row));
        $lotRows = $pdf->mappedRows($lotsSheet->query(), fn (object $row): array => $lotsSheet->map($row));
        $pdf->assertRowCount(count($summaryRows) + count($lotRows));

        return $pdf->stream('pdf.reports.warehouse-scrim-summary', [
            'filters' => $filters,
            'rows' => $summaryRows,
            'lotRows' => $lotRows,
            'summary' => [
                'Jenis scrim' => count($summaryRows),
                'Data tersedia' => array_sum(array_column($summaryRows, 5)),
                'Qty tersedia' => array_sum(array_column($summaryRows, 6)),
                'Data habis' => array_sum(array_column($summaryRows, 7)),
            ],
        ], 'Laporan Warehouse Scrim Summary');
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'scrim_type' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function summaryQuery(array $filters): Builder
    {
        return $this->filteredRowsQuery($filters)
            ->select('scrim_code', 'scrim_type', 'scrim_width')
            ->selectRaw('COUNT(DISTINCT lot_production) as lot_count')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as available_count', [WarehouseScrim::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseScrim::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_count', [WarehouseScrim::STATUS_ISSUED])
            ->selectRaw('MIN(received_at) as oldest_received_at')
            ->selectRaw('MAX(received_at) as newest_received_at')
            ->groupBy('scrim_code', 'scrim_type', 'scrim_width');
    }

    private function filteredRowsQuery(array $filters): Builder
    {
        $query = DB::table('warehouse_scrims');

        if (isset($filters['start_date'])) {
            $query->whereDate('received_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('received_at', '<=', $filters['end_date']);
        }

        if (isset($filters['scrim_type'])) {
            $query->where('scrim_type', $filters['scrim_type']);
        }

        return $query;
    }

    private function typeOptions(): Collection
    {
        return DB::table('warehouse_scrims')
            ->select('scrim_type')
            ->distinct()
            ->orderBy('scrim_type')
            ->pluck('scrim_type');
    }

    private function serializeSummary(object $row): array
    {
        return [
            'scrim_code' => $row->scrim_code,
            'scrim_type' => $row->scrim_type,
            'scrim_width' => (float) $row->scrim_width,
            'lot_count' => (int) $row->lot_count,
            'available_count' => (int) $row->available_count,
            'available_qty' => (float) $row->available_qty,
            'exhausted_count' => (int) $row->exhausted_count,
            'oldest_received_at' => $this->formatDate($row->oldest_received_at),
            'newest_received_at' => $this->formatDate($row->newest_received_at),
        ];
    }

    private function formatDate(?string $date): string
    {
        return $date
            ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
            : '';
    }
}
