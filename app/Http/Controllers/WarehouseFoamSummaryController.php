<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseFoamSummaryExport;
use App\Exports\WarehouseFoamSummaryLotsSheet;
use App\Exports\WarehouseFoamSummarySheet;
use App\Models\WarehouseFoam;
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
use Symfony\Component\HttpFoundation\Response;

class WarehouseFoamSummaryController extends Controller
{
    public function index(): View
    {
        return view('warehouse-foam.summary');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $rows = $this->summaryQuery($filters)
            ->orderBy('foam_code')
            ->orderBy('type_foam')
            ->orderBy('size_foam')
            ->get();

        if ($filters['stock'] === 'available') {
            $rows = $rows->filter(fn (object $row): bool => (int) $row->roll_in_stock > 0)->values();
        } elseif ($filters['stock'] === 'empty') {
            $rows = $rows->filter(fn (object $row): bool => (int) $row->roll_in_stock === 0)->values();
        }

        return response()->json([
            'items' => $rows->map(fn (object $row): array => $this->serializeSummary($row))->values(),
            'types' => $this->typeOptions(),
            'summary' => [
                'foam_types' => $rows->count(),
                'in_stock_rolls' => (int) $rows->sum(fn (object $row): int => (int) $row->roll_in_stock),
                'in_stock_qty' => (float) $rows->sum(fn (object $row): float => (float) $row->qty_in_stock),
                'auto_lots' => (clone $this->filteredRowsQuery($filters))->where('source', WarehouseFoam::SOURCE_AUTO_SCAN)->count(),
            ],
        ]);
    }

    public function detail(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $validated = $request->validate([
            'foam_code' => ['required', 'string', 'max:255'],
            'type_foam' => ['nullable', 'string', 'max:255'],
            'size_foam' => ['required', 'string', 'max:255'],
        ]);

        $query = $this->filteredRowsQuery($filters)
            ->where('foam_code', $validated['foam_code'])
            ->where('size_foam', $validated['size_foam']);

        if (($validated['type_foam'] ?? null) === '__empty__' || ! isset($validated['type_foam'])) {
            $query->whereNull('type_foam');
        } else {
            $query->where('type_foam', $validated['type_foam']);
        }

        $rows = $query
            ->select('lot_foaming')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as roll_in_stock', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? AND qty_remaining < qty THEN 1 END) as roll_partial', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as qty_in_stock', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as roll_issued', [WarehouseFoam::STATUS_ISSUED])
            ->selectRaw('MIN(CASE WHEN status = ? THEN received_at END) as oldest_received_at', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('MIN(received_at) as fifo_received_at')
            ->groupBy('lot_foaming')
            ->orderBy('fifo_received_at')
            ->get()
            ->map(fn (object $row): array => [
                'lot_foaming' => $row->lot_foaming,
                'roll_in_stock' => (int) $row->roll_in_stock,
                'roll_partial' => (int) $row->roll_partial,
                'qty_in_stock' => (float) $row->qty_in_stock,
                'roll_issued' => (int) $row->roll_issued,
                'oldest_received_at' => $row->oldest_received_at
                    ? Carbon::parse($row->oldest_received_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
                    : '',
            ])
            ->values();

        return response()->json(['lots' => $rows]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->validatedFilters($request);

        return Excel::download(
            new WarehouseFoamSummaryExport($filters),
            'warehouse-foam-summary.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): Response
    {
        $filters = $this->validatedFilters($request);
        $summarySheet = new WarehouseFoamSummarySheet($filters);
        $lotsSheet = new WarehouseFoamSummaryLotsSheet($filters);
        $summaryRows = $pdf->mappedRows($summarySheet->query(), fn (object $row): array => $summarySheet->map($row));
        $lotRows = $pdf->mappedRows($lotsSheet->query(), fn (object $row): array => $lotsSheet->map($row));
        $pdf->assertRowCount(count($summaryRows) + count($lotRows));

        return $pdf->stream('pdf.reports.warehouse-foam-summary', [
            'filters' => $filters,
            'rows' => $summaryRows,
            'lotRows' => $lotRows,
            'summary' => [
                'Jenis foam' => count($summaryRows),
                'Total roll in stock' => array_sum(array_column($summaryRows, 5)),
                'Total roll sisa' => array_sum(array_column($summaryRows, 6)),
                'Total qty in stock' => array_sum(array_column($summaryRows, 7)),
            ],
        ], 'Laporan Warehouse Foam Summary');
    }

    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'type_foam' => ['nullable', 'string', 'max:255'],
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
        return $this->filteredRowsQuery($filters)
            ->select('foam_code', 'type_foam', 'size_foam')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as roll_in_stock', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? AND qty_remaining < qty THEN 1 END) as roll_partial', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as qty_in_stock', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('COUNT(DISTINCT CASE WHEN status = ? THEN lot_foaming END) as lot_count', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as roll_issued', [WarehouseFoam::STATUS_ISSUED])
            ->selectRaw('MIN(CASE WHEN status = ? THEN received_at END) as oldest_received_at', [WarehouseFoam::STATUS_IN_STOCK])
            ->selectRaw('MAX(CASE WHEN status = ? THEN received_at END) as newest_received_at', [WarehouseFoam::STATUS_IN_STOCK])
            ->groupBy('foam_code', 'type_foam', 'size_foam');
    }

    private function filteredRowsQuery(array $filters): Builder
    {
        $query = DB::table('warehouse_foams');

        if (isset($filters['start_date'])) {
            $query->whereDate('received_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('received_at', '<=', $filters['end_date']);
        }

        if (isset($filters['type_foam'])) {
            if ($filters['type_foam'] === '__empty__') {
                $query->whereNull('type_foam');
            } else {
                $query->where('type_foam', $filters['type_foam']);
            }
        }

        return $query;
    }

    private function typeOptions(): Collection
    {
        return DB::table('warehouse_foams')
            ->select('type_foam')
            ->distinct()
            ->orderBy('type_foam')
            ->pluck('type_foam');
    }

    private function serializeSummary(object $row): array
    {
        return [
            'foam_code' => $row->foam_code,
            'type_foam' => $row->type_foam,
            'size_foam' => $row->size_foam,
            'lot_count' => (int) $row->lot_count,
            'roll_in_stock' => (int) $row->roll_in_stock,
            'roll_partial' => (int) $row->roll_partial,
            'qty_in_stock' => (float) $row->qty_in_stock,
            'roll_issued' => (int) $row->roll_issued,
            'oldest_received_at' => $row->oldest_received_at
                ? Carbon::parse($row->oldest_received_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
                : '',
            'newest_received_at' => $row->newest_received_at
                ? Carbon::parse($row->newest_received_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
                : '',
        ];
    }
}
