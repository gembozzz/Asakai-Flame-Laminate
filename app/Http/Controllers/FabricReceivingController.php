<?php

namespace App\Http\Controllers;

use App\Exports\FabricReceivingExport;
use App\Models\FabricReceiving;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Services\WarehouseFabricStockService;
use App\Support\PdfReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FabricReceivingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validatedDateFilters($request);
        $query = FabricReceiving::query()
            ->with('createdBy:id,name')
            ->when(isset($filters['start_date']), fn (Builder $builder) => $builder->whereDate('created_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $builder) => $builder->whereDate('created_at', '<=', $filters['end_date']));

        return view('fabric-receiving.fabric-receiving', [
            'receivings' => $query->orderByDesc('created_at')->orderByDesc('id')->get(),
            'filters' => $filters,
            'totalCount' => (clone $query)->count(),
            'totalQty' => (float) (clone $query)->sum('qty'),
        ]);
    }

    public function itemMasterSearch(Request $request): JsonResponse
    {
        $query = $request->query('q', '');
        if (! is_string($query) || trim($query) === '') {
            return response()->json([]);
        }

        $search = '%'.mb_strtolower(trim($query)).'%';
        $items = DB::table('item_masters')
            ->select(['fabric_code', 'fabric', 'color'])
            ->whereNotNull('fabric_code')
            ->whereRaw("TRIM(fabric_code) <> ''")
            ->where(function ($builder) use ($search): void {
                $builder->whereRaw('LOWER(fabric_code) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(fabric) LIKE ?', [$search])
                    ->orWhereRaw('LOWER(color) LIKE ?', [$search]);
            })
            ->groupBy('fabric_code', 'fabric', 'color')
            ->orderBy('fabric_code')
            ->limit(20)
            ->get()
            ->map(static function (object $item): array {
                $parts = array_filter(
                    [$item->fabric_code, $item->fabric, $item->color],
                    static fn (mixed $value): bool => $value !== null && trim((string) $value) !== '',
                );

                return [
                    'fabric_code' => $item->fabric_code,
                    'fabric' => $item->fabric,
                    'color' => $item->color,
                    'label' => implode(' · ', $parts),
                ];
            });

        return response()->json($items);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validatedReceiving($request);

        DB::transaction(function () use ($request, $validated): void {
            $receiving = FabricReceiving::query()->create([
                ...$validated,
                'created_by' => $request->user()->getAuthIdentifier(),
            ]);

            $roll = WarehouseFabric::query()->create([
                'fabric_receiving_id' => $receiving->id,
                'fabric_code' => $receiving->fabric_code,
                'fabric' => $receiving->fabric,
                'color' => $receiving->color,
                'lot_production' => $receiving->lot_production,
                'roll_no' => $receiving->roll_no,
                'qty' => $receiving->qty,
                'qty_remaining' => $receiving->qty,
                'location' => null,
                'received_at' => $receiving->created_at,
                'created_by' => $receiving->created_by,
            ]);

            app(WarehouseFabricStockService::class)->recordInbound($roll, $request->user()->getKey());
        });

        return redirect()
            ->route('fabric-receiving.index')
            ->with('success', 'Fabric receiving berhasil ditambahkan.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id): void {
            $receiving = FabricReceiving::query()->lockForUpdate()->findOrFail($id);
            $validated = $this->validatedReceiving($request, $receiving->fabric_code);
            $warehouseFabric = WarehouseFabric::query()
                ->where('fabric_receiving_id', $receiving->id)
                ->lockForUpdate()
                ->firstOrFail();
            $hasNonInboundMovement = $warehouseFabric->movements()
                ->where('type', '!=', WarehouseFabricMovement::TYPE_IN)
                ->exists();
            $quantityChanged = ! $this->sameQuantity($validated['qty'], $receiving->qty);

            if ($hasNonInboundMovement && $quantityChanged) {
                throw ValidationException::withMessages([
                    'qty' => 'Qty tidak dapat diubah karena roll fabric sudah memiliki movement selain penerimaan awal.',
                ]);
            }

            $previousRemaining = (float) $warehouseFabric->qty_remaining;
            $receiving->fill($validated);
            $receiving->save();

            $warehouseFabric->fabric_code = $receiving->fabric_code;
            $warehouseFabric->fabric = $receiving->fabric;
            $warehouseFabric->color = $receiving->color;
            $warehouseFabric->lot_production = $receiving->lot_production;
            $warehouseFabric->roll_no = $receiving->roll_no;
            if (! $hasNonInboundMovement) {
                $warehouseFabric->qty = $receiving->qty;
                $warehouseFabric->setRemainingQuantity($receiving->qty);
            }
            $warehouseFabric->save();

            if ($quantityChanged) {
                WarehouseFabricMovement::query()->create([
                    'warehouse_fabric_id' => $warehouseFabric->id,
                    'type' => WarehouseFabricMovement::TYPE_ADJUSTMENT,
                    'qty' => abs((float) $receiving->qty - $previousRemaining),
                    'qty_before' => $previousRemaining,
                    'qty_after' => (float) $receiving->qty,
                    'note' => 'Penyesuaian qty pada Fabric Receiving.',
                    'user_id' => $request->user()->getKey(),
                    'created_at' => now(),
                ]);
            }
        });

        return redirect()
            ->route('fabric-receiving.index')
            ->with('success', 'Fabric receiving berhasil diperbarui.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id): void {
            $receiving = FabricReceiving::query()->lockForUpdate()->findOrFail($id);
            $warehouseFabric = WarehouseFabric::query()
                ->where('fabric_receiving_id', $receiving->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($warehouseFabric->movements()->where('type', '!=', WarehouseFabricMovement::TYPE_IN)->exists()) {
                throw ValidationException::withMessages([
                    'receiving' => 'Receiving tidak dapat dihapus karena roll fabric sudah memiliki movement selain penerimaan awal.',
                ]);
            }

            $remaining = (float) $warehouseFabric->qty_remaining;
            if ($remaining > 0) {
                WarehouseFabricMovement::query()->create([
                    'warehouse_fabric_id' => $warehouseFabric->id,
                    'type' => WarehouseFabricMovement::TYPE_ADJUSTMENT,
                    'qty' => $remaining,
                    'qty_before' => $remaining,
                    'qty_after' => 0,
                    'note' => 'Receiving diarsipkan; stok roll ditutup.',
                    'user_id' => $request->user()->getKey(),
                    'created_at' => now(),
                ]);
                $warehouseFabric->setRemainingQuantity(0);
                $warehouseFabric->save();
            }

            $warehouseFabric->delete();
            $receiving->delete();
        });

        return redirect()
            ->route('fabric-receiving.index')
            ->with('success', 'Fabric receiving berhasil diarsipkan.');
    }

    public function export(Request $request): BinaryFileResponse|JsonResponse
    {
        $export = new FabricReceivingExport($this->validatedDateFilters($request));

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download($export, 'fabric-receiving.xlsx');
    }

    public function exportPdf(Request $request, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $filters = $this->validatedDateFilters($request);
        $export = new FabricReceivingExport($filters);
        $rows = $pdf->mappedRows(
            $export->query(),
            fn (FabricReceiving $receiving): array => $export->map($receiving),
        );

        return $pdf->stream('pdf.reports.fabric-receiving', [
            'filters' => $filters,
            'rows' => $rows,
            'summary' => [
                'Jumlah roll' => count($rows),
                'Total qty' => array_sum(array_column($rows, 6)),
            ],
        ], 'Laporan Fabric Receiving');
    }

    private function validatedReceiving(Request $request, ?string $currentFabricCode = null): array
    {
        foreach (['fabric_code', 'fabric', 'color', 'lot_production', 'roll_no'] as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                $request->merge([$field => trim($value)]);
            }
        }

        $fabricCodeRules = ['required', 'string', 'max:255'];
        if ($currentFabricCode === null || $request->input('fabric_code') !== trim($currentFabricCode)) {
            $fabricCodeRules[] = Rule::exists('item_masters', 'fabric_code');
        }

        return $request->validate([
            'fabric_code' => $fabricCodeRules,
            'fabric' => ['required', 'string', 'max:255'],
            'color' => ['required', 'string', 'max:255'],
            'lot_production' => ['required', 'string', 'max:255'],
            'roll_no' => ['nullable', 'string', 'max:50'],
            'qty' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ], [
            'fabric_code.exists' => 'Fabric code tidak ditemukan di Item Master.',
        ]);
    }

    private function validatedDateFilters(Request $request): array
    {
        $request->merge([
            'start' => $request->input('start', $request->input('start_date')),
            'end' => $request->input('end', $request->input('end_date')),
        ]);

        $validated = $request->validate([
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
        ]);

        return array_filter([
            'start_date' => $validated['start'] ?? null,
            'end_date' => $validated['end'] ?? null,
        ], static fn (?string $date): bool => $date !== null);
    }

    private function sameQuantity(string|int|float $left, string|int|float $right): bool
    {
        return number_format((float) $left, 2, '.', '') === number_format((float) $right, 2, '.', '');
    }
}
