<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseScrimExport;
use App\Models\JoinFoamScan;
use App\Models\JoinFoamTrialUsage;
use App\Models\SchWip;
use App\Models\WarehouseScrim;
use App\Models\WarehouseScrimMovement;
use App\Services\WarehouseScrimStockService;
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

    public function completeAuto(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'lot_production' => ['required', 'string', 'max:255'],
        ]);

        $scrim = DB::transaction(function () use ($id, $validated): WarehouseScrim {
            $scrim = WarehouseScrim::query()->lockForUpdate()->findOrFail($id);
            abort_unless($scrim->source === WarehouseScrim::SOURCE_AUTO_SCAN, 422);

            if (blank($scrim->lot_production)) {
                $scrim->lot_production = trim($validated['lot_production']);
            }
            $scrim->completed_at = filled($scrim->lot_production) ? now() : null;
            $scrim->save();

            return $scrim;
        });

        return response()->json([
            'message' => 'Data stok scrim otomatis berhasil dilengkapi.',
            'item' => $this->serializeScrim($scrim),
        ]);
    }

    public function adjust(Request $request, int $id, WarehouseScrimStockService $stock): JsonResponse
    {
        $validated = $request->validate([
            'qty_counted' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $roll = $stock->correctQuantity(
            WarehouseScrim::query()->findOrFail($id),
            (float) $validated['qty_counted'],
            $validated['reason'],
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json([
            'message' => 'Koreksi stok scrim berhasil dicatat.',
            'item' => $this->serializeScrim($roll),
        ]);
    }

    public function movements(int $id): JsonResponse
    {
        $roll = WarehouseScrim::query()->findOrFail($id);
        $movements = WarehouseScrimMovement::query()
            ->where('warehouse_scrim_id', $roll->id)
            ->with(['user:id,name', 'reference', 'warehouseScrim:id,scrim_code'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
        $itemIds = $movements
            ->map(fn (WarehouseScrimMovement $movement): ?int => $movement->reference?->wip_schedule_item_id)
            ->filter()
            ->unique()
            ->values();
        $itemsById = $itemIds->isEmpty()
            ? collect()
            : SchWip::query()->whereIn('id', $itemIds)->get(['id', 'schwip_id', 'wip_code'])->keyBy('id');

        return response()->json([
            'roll' => [
                'id' => $roll->id,
                'label' => app(\App\Services\WarehouseScrimStockService::class)->labelRoll($roll),
                'scrim_code' => $roll->scrim_code,
            ],
            'movements' => $movements->map(function (WarehouseScrimMovement $movement) use ($itemsById): array {
                $reference = $movement->reference;
                $type = match ($movement->type) {
                    WarehouseScrimMovement::TYPE_IN => 'Masuk',
                    WarehouseScrimMovement::TYPE_OUT => 'Keluar',
                    WarehouseScrimMovement::TYPE_REVERSE => 'Pembatalan',
                    WarehouseScrimMovement::TYPE_ADJUSTMENT => 'Penyesuaian',
                    default => $movement->type,
                };
                $referenceLabel = trim((string) $movement->note);
                if ($reference instanceof JoinFoamScan || $reference instanceof JoinFoamTrialUsage) {
                    $item = $itemsById->get($reference->wip_schedule_item_id);
                    $scheduleCode = (string) ($item?->schwip_id ?? '-');
                    $scrimCode = (string) ($reference->scrim_code_used ?? $movement->warehouseScrim?->scrim_code ?? '-');
                    $prefix = $reference instanceof JoinFoamTrialUsage ? 'Trial' : 'Join Foam';
                    $referenceLabel = $prefix.' · '.$scheduleCode.' · '.$scrimCode;
                } elseif ($movement->type === WarehouseScrimMovement::TYPE_IN) {
                    $referenceLabel = 'Scrim Receiving';
                }

                return [
                    'id' => $movement->id,
                    'type' => $type,
                    'qty' => (float) $movement->qty,
                    'qty_before' => (float) $movement->qty_before,
                    'qty_after' => (float) $movement->qty_after,
                    'reference' => $referenceLabel !== '' ? $referenceLabel : '-',
                    'user' => $movement->user?->name ?? '-',
                    'note' => $movement->note ?? '-',
                    'created_at' => $movement->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
                ];
            })->values(),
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
                'Roll tersedia' => count(array_filter($rows, fn (array $row): bool => $row[9] === 'Tersedia')),
                'Total meter tersedia' => array_sum(array_column($rows, 7)),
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
            'roll_no' => ['nullable', 'string', 'max:50'],
        ]);
    }

    private function filteredQuery(array $filters): Builder
    {
        return WarehouseScrim::query()
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('received_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('received_at', '<=', $filters['end_date']))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['scrim_code']), fn (Builder $query) => $query->where('scrim_code', $filters['scrim_code']))
            ->when(isset($filters['lot_production']), fn (Builder $query) => $query->where('lot_production', $filters['lot_production']))
            ->when(isset($filters['roll_no']), fn (Builder $query) => $query->where('roll_no', $filters['roll_no']));
    }

    private function serializeScrim(WarehouseScrim $scrim): array
    {
        return [
            'id' => $scrim->id,
            'scrim_code' => $scrim->scrim_code,
            'scrim_type' => $scrim->scrim_type,
            'scrim_width' => $scrim->scrim_width === null ? null : (float) $scrim->scrim_width,
            'lot_production' => $scrim->lot_production,
            'roll_no' => $scrim->roll_no,
            'qty' => (float) $scrim->qty,
            'qty_remaining' => (float) $scrim->qty_remaining,
            'is_partial' => (float) $scrim->qty_remaining > 0 && (float) $scrim->qty_remaining < (float) $scrim->qty,
            'location' => $scrim->location,
            'status' => $scrim->status,
            'received_at' => $scrim->received_at->timestamp * 1000,
            'received_at_display' => $scrim->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            'source' => $scrim->source ?? WarehouseScrim::SOURCE_MANUAL,
            'auto_ref' => $scrim->auto_ref,
            'completed_at' => $scrim->completed_at?->timestamp,
        ];
    }
}
