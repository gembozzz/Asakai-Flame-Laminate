<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseScrimExport;
use App\Models\WarehouseScrim;
use App\Support\PdfReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarehouseScrimController extends Controller
{
    public function index(): View
    {
        return view('warehouse-scrim.index');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $items = $this->filteredQuery($filters)
            ->with('createdBy:id,name')
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WarehouseScrim $scrim): array => $this->serializeScrim($scrim))
            ->values();

        $inStock = WarehouseScrim::query()->where('status', WarehouseScrim::STATUS_IN_STOCK);

        return response()->json([
            'items' => $items,
            'summary' => [
                'available_count' => (clone $inStock)->count(),
                'available_qty' => (float) (clone $inStock)->sum('qty_remaining'),
                'exhausted_count' => WarehouseScrim::query()->where('status', WarehouseScrim::STATUS_ISSUED)->count(),
            ],
        ]);
    }

    public function updateLocation(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['present', 'nullable', 'string', 'max:50'],
        ]);

        $scrim = DB::transaction(function () use ($id, $validated): WarehouseScrim {
            $scrim = WarehouseScrim::query()->lockForUpdate()->findOrFail($id);
            $scrim->location = $validated['location'];
            $scrim->save();

            return $scrim;
        });

        return response()->json([
            'message' => 'Lokasi scrim berhasil diperbarui.',
            'item' => $this->serializeScrim($scrim),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new WarehouseScrimExport($this->validatedFilters($request)),
            'warehouse-scrim.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $filters = $this->validatedFilters($request);
        $export = new WarehouseScrimExport($filters);
        $rows = $pdf->mappedRows($export->query(), fn (WarehouseScrim $scrim): array => $export->map($scrim));

        return $pdf->stream('pdf.reports.warehouse-scrim', [
            'filters' => $filters,
            'rows' => $rows,
            'summary' => [
                'Jumlah data' => count($rows),
                'Data tersedia' => count(array_filter($rows, fn (array $row): bool => $row[8] === 'Tersedia')),
                'Total qty sisa' => array_sum(array_column($rows, 6)),
            ],
        ], 'Laporan Warehouse Scrim');
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:in_stock,issued'],
            'scrim_code' => ['nullable', 'string', 'max:255'],
            'lot_production' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function filteredQuery(array $filters): Builder
    {
        return WarehouseScrim::query()
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('received_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('received_at', '<=', $filters['end_date']))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['scrim_code']), fn (Builder $query) => $query->where('scrim_code', $filters['scrim_code']))
            ->when(isset($filters['lot_production']), fn (Builder $query) => $query->where('lot_production', $filters['lot_production']));
    }

    private function serializeScrim(WarehouseScrim $scrim): array
    {
        return [
            'id' => $scrim->id,
            'scrim_code' => $scrim->scrim_code,
            'scrim_type' => $scrim->scrim_type,
            'scrim_width' => (float) $scrim->scrim_width,
            'lot_production' => $scrim->lot_production,
            'qty' => (float) $scrim->qty,
            'qty_remaining' => (float) $scrim->qty_remaining,
            'is_partial' => (float) $scrim->qty_remaining > 0 && (float) $scrim->qty_remaining < (float) $scrim->qty,
            'location' => $scrim->location,
            'status' => $scrim->status,
            'received_at' => $scrim->received_at->timestamp * 1000,
            'received_at_display' => $scrim->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
        ];
    }
}
