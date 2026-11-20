<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseFabricSummaryExport;
use App\Exports\WarehouseFabricSummaryLotsSheet;
use App\Exports\WarehouseFabricSummarySheet;
use App\Models\WarehouseFabric;
use App\Support\PdfReport;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class WarehouseFabricSummaryController extends Controller
{
    public function index(): View
    {
        return view('warehouse-fabric.summary');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $rows = $this->summaryQuery($filters)
            ->orderBy('fabric_code')
            ->orderBy('fabric')
            ->orderBy('color')
            ->get();

        return response()->json([
            'items' => $rows->map(fn (object $row): array => $this->serializeSummary($row))->values(),
            'summary' => [
                'fabric_types' => $rows->count(),
                'available_count' => (int) $rows->sum(fn (object $row): int => (int) $row->available_count),
                'available_qty' => (float) $rows->sum(fn (object $row): float => (float) $row->available_qty),
                'auto_lots' => (clone $this->filteredRowsQuery($filters))->where('source', WarehouseFabric::SOURCE_AUTO_SCAN)->count(),
            ],
        ]);
    }

    public function detail(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $group = $request->validate([
            'fabric_code' => ['required', 'string', 'max:255'],
            'fabric' => ['required', 'string', 'max:255'],
            'color' => ['required', 'string', 'max:255'],
        ]);

        $lots = $this->filteredRowsQuery($filters)
            ->where('fabric_code', $group['fabric_code'])
            ->where('fabric', $group['fabric'])
            ->where('color', $group['color'])
            ->select('lot_production')
            ->selectRaw('COUNT(*) as roll_count')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as available_count', [WarehouseFabric::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseFabric::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_count', [WarehouseFabric::STATUS_ISSUED])
            ->selectRaw('MIN(received_at) as oldest_received_at')
            ->groupBy('lot_production')
            ->orderBy('lot_production')
            ->get()
            ->map(fn (object $row): array => [
                'lot_production' => $row->lot_production,
                'roll_count' => (int) $row->roll_count,
                'available_count' => (int) $row->available_count,
                'available_qty' => (float) $row->available_qty,
                'exhausted_count' => (int) $row->exhausted_count,
                'oldest_received_at' => $this->formatDate($row->oldest_received_at),
            ])
            ->values();

        return response()->json(['lots' => $lots]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new WarehouseFabricSummaryExport($this->validatedFilters($request)),
            'warehouse-fabric-summary.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): Response
    {
        $filters = $this->validatedFilters($request);
        $summarySheet = new WarehouseFabricSummarySheet($filters);
        $lotsSheet = new WarehouseFabricSummaryLotsSheet($filters);
        $rows = $pdf->mappedRows($summarySheet->query(), fn (object $row): array => $summarySheet->map($row));
        $lotRows = $pdf->mappedRows($lotsSheet->query(), fn (object $row): array => $lotsSheet->map($row));
        $pdf->assertRowCount(count($rows) + count($lotRows));

        return $pdf->stream('pdf.reports.warehouse-fabric-summary', [
            'filters' => $filters,
            'rows' => $rows,
            'rollRows' => $lotRows,
            'summary' => [
                'Jenis fabric' => count($rows),
                'Roll tersedia' => array_sum(array_column($rows, 5)),
                'Total meter tersedia' => array_sum(array_column($rows, 6)),
                'Roll habis' => array_sum(array_column($rows, 7)),
            ],
        ], 'Laporan Warehouse Fabric Summary');
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'fabric_code' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:255'],
            'stock' => ['nullable', 'in:available,empty,all'],
            'show_zero' => ['nullable', 'boolean'],
            'show_empty' => ['nullable', 'boolean'],
        ]);
        $validated['stock'] ??= ($validated['show_zero'] ?? $validated['show_empty'] ?? false)
            ? 'all'
            : 'available';
        unset($validated['show_zero'], $validated['show_empty']);

        return $validated;
    }

    private function summaryQuery(array $filters): Builder
    {
        $query = $this->filteredRowsQuery($filters)
            ->select('fabric_code', 'fabric', 'color')
            ->selectRaw('COUNT(DISTINCT lot_production) as lot_count')
            ->selectRaw('COUNT(*) as roll_count')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as available_count', [WarehouseFabric::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseFabric::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_count', [WarehouseFabric::STATUS_ISSUED])
            ->selectRaw('MIN(received_at) as oldest_received_at')
            ->selectRaw('MAX(received_at) as newest_received_at')
            ->groupBy('fabric_code', 'fabric', 'color');

        if ($filters['stock'] === 'available') {
            $query->havingRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) > 0', [WarehouseFabric::STATUS_IN_STOCK]);
        } elseif ($filters['stock'] === 'empty') {
            $query->havingRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) = 0', [WarehouseFabric::STATUS_IN_STOCK]);
        }

        return $query;
    }

    private function filteredRowsQuery(array $filters): Builder
    {
        return DB::table('warehouse_fabrics')
            ->whereNull('deleted_at')
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('received_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('received_at', '<=', $filters['end_date']))
            ->when(isset($filters['fabric_code']), fn (Builder $query) => $query->where('fabric_code', $filters['fabric_code']))
            ->when(isset($filters['color']), fn (Builder $query) => $query->where('color', $filters['color']));
    }

    private function serializeSummary(object $row): array
    {
        return [
            'fabric_code' => $row->fabric_code,
            'fabric' => $row->fabric,
            'color' => $row->color,
            'lot_count' => (int) $row->lot_count,
            'roll_count' => (int) $row->roll_count,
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
