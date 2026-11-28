<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseFoamExport;
use App\Models\JoinFoamScan;
use App\Models\JoinFoamTrialUsage;
use App\Models\WarehouseFoam;
use App\Models\WarehouseFoamMovement;
use App\Services\WarehouseFoamStockService;
use App\Support\PdfReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarehouseFoamController extends Controller
{
    public function index(): View
    {
        return view('warehouse-foam.index');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $query = $this->filteredQuery($filters)->with('autoReference');
        $items = $query
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WarehouseFoam $foam): array => $this->serializeFoam($foam))
            ->values();

        $inStock = WarehouseFoam::query()
            ->where('status', WarehouseFoam::STATUS_IN_STOCK);
        $issuedCount = WarehouseFoam::query()
            ->where('status', WarehouseFoam::STATUS_ISSUED)
            ->count();

        return response()->json([
            'items' => $items,
            'summary' => [
                'in_stock_rolls' => (clone $inStock)->count(),
                'in_stock_qty' => (float) (clone $inStock)->sum('qty_remaining'),
                'issued_rolls' => $issuedCount,
                'auto_lots' => WarehouseFoam::query()->where('source', WarehouseFoam::SOURCE_AUTO_SCAN)->count(),
            ],
        ]);
    }

    public function movements(int $id): JsonResponse
    {
        $foam = WarehouseFoam::query()->findOrFail($id);
        $movements = $foam->movements()
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $scanIds = $movements
            ->where('reference_type', (new JoinFoamScan())->getMorphClass())
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();
        $scanReferences = $scanIds->isEmpty()
            ? collect()
            : JoinFoamScan::query()
                ->with('wipScheduleItem.header')
                ->whereIn('id', $scanIds)
                ->get()
                ->keyBy('id');

        $trialUsageType = (new JoinFoamTrialUsage())->getMorphClass();
        $trialUsageIds = $movements
            ->where('reference_type', $trialUsageType)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();
        $trialUsageReferences = $trialUsageIds->isEmpty()
            ? collect()
            : JoinFoamTrialUsage::query()
                ->with('wipScheduleItem.header')
                ->whereIn('id', $trialUsageIds)
                ->get()
                ->keyBy('id');

        $movements = $movements
            ->map(fn (WarehouseFoamMovement $movement): array => [
                'id' => $movement->id,
                'created_at' => $movement->created_at
                    ? $movement->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
                    : '',
                'type' => $movement->type,
                'qty' => (float) $movement->qty,
                'qty_before' => (float) $movement->qty_before,
                'qty_after' => (float) $movement->qty_after,
                'reference_type' => $movement->reference_type,
                'reference_id' => $movement->reference_id,
                'reference_label' => $this->movementReferenceLabel(
                    $movement,
                    $scanReferences->get($movement->reference_id),
                    $trialUsageReferences->get($movement->reference_id),
                ),
                'note' => $movement->note,
                'user' => $movement->user?->name ?? '-',
            ])
            ->values();

        return response()->json([
            'foam' => [
                'foam_code' => $foam->foam_code,
                'lot_looper' => $foam->lot_looper,
                'lot_foaming' => $foam->lot_foaming,
            ],
            'movements' => $movements,
        ]);
    }

    private function movementReferenceLabel(
        WarehouseFoamMovement $movement,
        ?JoinFoamScan $scan,
        ?JoinFoamTrialUsage $trialUsage,
    ): string {
        if ($movement->reference_type === (new JoinFoamScan())->getMorphClass()) {
            $item = $scan?->wipScheduleItem;
            $wipId = $item?->header?->wip_id;

            return $item && $wipId
                ? "Join Foam · {$wipId} · {$item->wip_code}"
                : '-';
        }

        if ($movement->reference_type === (new JoinFoamTrialUsage())->getMorphClass()) {
            $item = $trialUsage?->wipScheduleItem;
            $wipId = $item?->header?->wip_id;

            return $item && $wipId
                ? "Trial · {$wipId} · {$item->wip_code}"
                : '-';
        }

        return '-';
    }

    public function updateLocation(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['present', 'nullable', 'string', 'max:50'],
        ]);

        $foam = DB::transaction(function () use ($id, $validated): WarehouseFoam {
            $foam = WarehouseFoam::query()->lockForUpdate()->findOrFail($id);
            $foam->location = $validated['location'];
            $foam->save();

            return $foam;
        });

        return response()->json([
            'message' => 'Lokasi berhasil diperbarui.',
            'item' => $this->serializeFoam($foam),
        ]);
    }

    public function adjust(Request $request, int $id, WarehouseFoamStockService $stock): JsonResponse
    {
        $validated = $request->validate([
            'qty_counted' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $foam = $stock->correctQuantity(
            WarehouseFoam::query()->findOrFail($id),
            (float) $validated['qty_counted'],
            $validated['reason'],
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json([
            'message' => 'Koreksi stok foam berhasil dicatat.',
            'item' => $this->serializeFoam($foam),
        ]);
    }

    public function completeAuto(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'type_foam' => ['nullable', 'string', 'max:255'],
            'size_foam' => ['nullable', 'string', 'max:255'],
            'location' => ['nullable', 'string', 'max:50'],
            'received_at' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (! collect($validated)->contains(fn ($value): bool => filled($value))) {
            throw ValidationException::withMessages(['auto' => 'Isi minimal satu data sebelum menyimpan pelengkapan.']);
        }
        $foam = DB::transaction(function () use ($id, $validated): WarehouseFoam {
            $foam = WarehouseFoam::query()->lockForUpdate()->findOrFail($id);
            abort_unless($foam->source === WarehouseFoam::SOURCE_AUTO_SCAN, 422);
            foreach (['type_foam', 'size_foam', 'location', 'received_at'] as $field) {
                if (($foam->{$field} === null || trim((string) $foam->{$field}) === '') && filled($validated[$field] ?? null)) {
                    $foam->{$field} = $validated[$field];
                }
            }
            $foam->completed_at = now();
            $foam->save();

            return $foam;
        });

        return response()->json(['message' => 'Data stok otomatis berhasil dilengkapi.', 'item' => $this->serializeFoam($foam)]);
    }

    public function issue(Request $request, int $id): JsonResponse
    {
        $foam = WarehouseFoam::query()->findOrFail($id);
        if ($foam->status !== WarehouseFoam::STATUS_IN_STOCK) {
            throw ValidationException::withMessages([
                'status' => 'Roll ini tidak memiliki stok yang bisa dikeluarkan.',
            ]);
        }

        $movement = app(WarehouseFoamStockService::class)->consume(
            $foam->id,
            (string) $foam->qty_remaining,
            null,
            $request->user()->getAuthIdentifier(),
            'Pengeluaran manual dari Warehouse Foam.',
        );
        $foam = $movement->warehouseFoam()->firstOrFail();

        return response()->json([
            'message' => 'Roll berhasil dikeluarkan.',
            'item' => $this->serializeFoam($foam),
        ]);
    }

    public function undoIssue(Request $request, int $id): JsonResponse
    {
        $foam = WarehouseFoam::query()->findOrFail($id);
        if ($foam->status !== WarehouseFoam::STATUS_ISSUED) {
            throw ValidationException::withMessages([
                'status' => 'Roll ini belum berstatus issued.',
            ]);
        }

        $movement = $foam->movements()
            ->where('type', WarehouseFoamMovement::TYPE_OUT)
            ->whereNull('reference_type')
            ->whereNull('reference_id')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('warehouse_foam_movements as reversals')
                    ->where('reversals.type', WarehouseFoamMovement::TYPE_REVERSE)
                    ->where('reversals.reference_type', WarehouseFoamMovement::REFERENCE_MOVEMENT)
                    ->whereColumn('reversals.reference_id', 'warehouse_foam_movements.id');
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
        if (! $movement) {
            throw ValidationException::withMessages([
                'status' => 'Tidak ditemukan pengeluaran manual yang bisa dibatalkan untuk roll ini.',
            ]);
        }

        $reversal = app(WarehouseFoamStockService::class)->reverse(
            $movement->id,
            $request->user()->getAuthIdentifier(),
        );
        $foam = $reversal->warehouseFoam()->firstOrFail();

        return response()->json([
            'message' => 'Roll berhasil dikembalikan ke stok.',
            'item' => $this->serializeFoam($foam),
        ]);
    }

    private function serializeFoam(WarehouseFoam $foam): array
    {
        $partial = (float) $foam->qty_remaining < (float) $foam->qty;

        return [
            'id' => $foam->id,
            'DT_RowId' => "warehouse-foam-row-{$foam->id}",
            'foam_code' => $foam->foam_code,
            'lot_looper' => $foam->lot_looper,
            'type_foam' => $foam->type_foam,
            'qty' => (float) $foam->qty,
            'qty_remaining' => (float) $foam->qty_remaining,
            'is_partial' => $partial,
            'size_foam' => $foam->size_foam,
            'width_foam' => $foam->width_foam,
            'lot_foaming' => $foam->lot_foaming,
            'location' => $foam->location,
            'status' => $foam->status,
            'source' => $foam->source,
            'auto_ref' => $foam->auto_ref,
            'auto_reference_label' => $foam->autoReference ? 'Join Foam Scan #'.$foam->autoReference->getKey() : null,
            'completed_at' => $foam->completed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            'received_at' => $foam->received_at?->timestamp * 1000 ?? 0,
            'received_at_display' => $foam->received_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
        ];
    }

    public function export(Request $request): BinaryFileResponse
    {
        $filters = $this->validatedFilters($request);

        return Excel::download(new WarehouseFoamExport($filters), 'warehouse-foam.xlsx');
    }

    public function exportPdf(Request $request, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $filters = $this->validatedFilters($request);
        $export = new WarehouseFoamExport($filters);
        $rows = $pdf->mappedRows($export->query(), fn (WarehouseFoam $foam): array => $export->map($foam));

        return $pdf->stream('pdf.reports.warehouse-foam', [
            'filters' => $filters,
            'rows' => $rows,
            'summary' => [
                'Jumlah roll' => count($rows),
                'Roll in stock' => count(array_filter($rows, fn (array $row): bool => $row[10] === 'In Stock')),
                'Total qty sisa' => array_sum(array_column($rows, 5)),
            ],
        ], 'Laporan Warehouse Foam');
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:in_stock,issued'],
            'source' => ['nullable', 'in:manual,auto_scan'],
            'foam_code' => ['nullable', 'string', 'max:255'],
            'lot_foaming' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function filteredQuery(array $filters): Builder
    {
        $query = WarehouseFoam::query();

        if (isset($filters['start_date'])) {
            $query->whereDate('received_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('received_at', '<=', $filters['end_date']);
        }

        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (isset($filters['source'])) {
            $query->where('source', $filters['source']);
        }

        if (isset($filters['foam_code'])) {
            $query->where('foam_code', $filters['foam_code']);
        }

        if (isset($filters['lot_foaming'])) {
            $query->where('lot_foaming', $filters['lot_foaming']);
        }

        return $query;
    }

}
