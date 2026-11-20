<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseWipSummaryExport;
use App\Exports\WarehouseWipSummaryLotsSheet;
use App\Exports\WarehouseWipSummarySheet;
use App\Models\WarehouseWip;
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

class WarehouseWipSummaryController extends Controller
{
    public function index(): View
    {
        return view('warehouse-wip.summary');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $rows = $this->summaryQuery($filters)->orderBy('wip_code')->get();

        return response()->json([
            'items' => $rows->map(fn (object $row): array => $this->serializeSummary($row))->values(),
            'wip_codes' => $this->wipCodeOptions(),
            'summary' => [
                'wip_codes' => $rows->count(),
                'available_rolls' => (int) $rows->sum(fn (object $row): int => (int) $row->available_rolls),
                'available_qty' => (float) $rows->sum(fn (object $row): float => (float) $row->available_qty),
                'exhausted_rolls' => (int) $rows->sum(fn (object $row): int => (int) $row->exhausted_rolls),
                'auto_lots' => (clone $this->filteredRowsQuery($filters))->where('source', WarehouseWip::SOURCE_AUTO_SCAN)->count(),
            ],
        ]);
    }

    public function detail(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $group = $request->validate([
            'wip_code' => ['required', 'string', 'max:255'],
        ]);

        $rows = $this->filteredRowsQuery($filters)
            ->where('wip_code', $group['wip_code'])
            ->select('lot_production')
            ->selectRaw('COUNT(*) as total_rolls')
            ->selectRaw('COUNT(CASE WHEN status = ? AND qty_remaining > 0 THEN 1 END) as available_rolls', [WarehouseWip::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseWip::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_rolls', [WarehouseWip::STATUS_ISSUED])
            ->selectRaw('MIN(produced_at) as oldest_produced_at')
            ->selectRaw('MAX(produced_at) as newest_produced_at')
            ->groupBy('lot_production')
            ->orderBy('lot_production')
            ->get()
            ->map(fn (object $row): array => [
                'lot_production' => $row->lot_production,
                'total_rolls' => (int) $row->total_rolls,
                'available_rolls' => (int) $row->available_rolls,
                'available_qty' => (float) $row->available_qty,
                'exhausted_rolls' => (int) $row->exhausted_rolls,
                'oldest_produced_at' => $this->formatDate($row->oldest_produced_at),
                'newest_produced_at' => $this->formatDate($row->newest_produced_at),
            ])
            ->values();

        return response()->json(['lots' => $rows]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new WarehouseWipSummaryExport($this->validatedFilters($request)),
            'warehouse-wip-summary.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): Response
    {
        $filters = $this->validatedFilters($request);
        $summarySheet = new WarehouseWipSummarySheet($filters);
        $lotsSheet = new WarehouseWipSummaryLotsSheet($filters);
        $rows = $pdf->mappedRows($summarySheet->query(), fn (object $row): array => $summarySheet->map($row));
        $lotRows = $pdf->mappedRows($lotsSheet->query(), fn (object $row): array => $lotsSheet->map($row));
        $pdf->assertRowCount(count($rows) + count($lotRows));

        return $pdf->stream('pdf.reports.warehouse-wip-summary', [
            'filters' => $filters,
            'rows' => $rows,
            'lotRows' => $lotRows,
            'summary' => [
                'WIP Code' => count($rows),
                'Roll tersedia' => array_sum(array_column($rows, 3)),
                'Meter tersedia' => array_sum(array_column($rows, 4)),
                'Roll habis' => array_sum(array_column($rows, 5)),
            ],
        ], 'Laporan Warehouse WIP Summary');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'wip_code' => ['nullable', 'string', 'max:255'],
            'stock' => ['nullable', 'in:available,empty,all'],
        ]);
        $validated['stock'] ??= 'available';

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function summaryQuery(array $filters): Builder
    {
        $query = $this->filteredRowsQuery($filters)
            ->select('wip_code')
            ->selectRaw('COUNT(DISTINCT lot_production) as lot_count')
            ->selectRaw('COUNT(CASE WHEN status = ? AND qty_remaining > 0 THEN 1 END) as available_rolls', [WarehouseWip::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseWip::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_rolls', [WarehouseWip::STATUS_ISSUED])
            ->selectRaw('MIN(produced_at) as oldest_produced_at')
            ->selectRaw('MAX(produced_at) as newest_produced_at')
            ->groupBy('wip_code');

        if ($filters['stock'] === 'available') {
            $query->havingRaw(
                'COUNT(CASE WHEN status = ? AND qty_remaining > 0 THEN 1 END) > 0',
                [WarehouseWip::STATUS_IN_STOCK],
            );
        } elseif ($filters['stock'] === 'empty') {
            $query->havingRaw(
                'COUNT(CASE WHEN status = ? AND qty_remaining > 0 THEN 1 END) = 0',
                [WarehouseWip::STATUS_IN_STOCK],
            );
        }

        return $query;
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function filteredRowsQuery(array $filters): Builder
    {
        $query = DB::table('warehouse_wips')
            ->where('status', '!=', WarehouseWip::STATUS_CANCELLED);

        if (isset($filters['start_date'])) {
            $query->whereDate('produced_at', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date'])) {
            $query->whereDate('produced_at', '<=', $filters['end_date']);
        }
        if (isset($filters['wip_code'])) {
            $query->where('wip_code', $filters['wip_code']);
        }

        return $query;
    }

    private function wipCodeOptions(): Collection
    {
        return DB::table('warehouse_wips')
            ->where('status', '!=', WarehouseWip::STATUS_CANCELLED)
            ->select('wip_code')
            ->distinct()
            ->orderBy('wip_code')
            ->pluck('wip_code');
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSummary(object $row): array
    {
        return [
            'wip_code' => $row->wip_code,
            'lot_count' => (int) $row->lot_count,
            'available_rolls' => (int) $row->available_rolls,
            'available_qty' => (float) $row->available_qty,
            'exhausted_rolls' => (int) $row->exhausted_rolls,
            'oldest_produced_at' => $this->formatDate($row->oldest_produced_at),
            'newest_produced_at' => $this->formatDate($row->newest_produced_at),
        ];
    }

    private function formatDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '';
    }
}
