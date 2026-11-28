<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseFabricExport;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Services\WarehouseFabricStockService;
use App\Support\PdfReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarehouseFabricController extends Controller
{
    public function index(): View
    {
        return view('warehouse-fabric.index');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $items = $this->filteredQuery($filters)
            ->with(['createdBy:id,name', 'autoReference'])
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WarehouseFabric $fabric): array => $this->serializeFabric($fabric))
            ->values();
        $inStock = WarehouseFabric::query()->where('status', WarehouseFabric::STATUS_IN_STOCK);

        return response()->json([
            'items' => $items,
            'summary' => [
                'available_count' => (clone $inStock)->count(),
                'available_qty' => (float) (clone $inStock)->sum('qty_remaining'),
                'exhausted_count' => WarehouseFabric::query()->where('status', WarehouseFabric::STATUS_ISSUED)->count(),
                'auto_lots' => WarehouseFabric::query()->where('source', WarehouseFabric::SOURCE_AUTO_SCAN)->count(),
            ],
        ]);
    }

    public function updateLocation(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['present', 'nullable', 'string', 'max:50'],
        ]);

        $fabric = DB::transaction(function () use ($id, $validated): WarehouseFabric {
            $fabric = WarehouseFabric::query()->lockForUpdate()->findOrFail($id);
            $fabric->location = $validated['location'];
            $fabric->save();

            return $fabric;
        });

        return response()->json([
            'message' => 'Lokasi fabric berhasil diperbarui.',
            'item' => $this->serializeFabric($fabric),
        ]);
    }

    public function adjust(Request $request, int $id, WarehouseFabricStockService $stock): JsonResponse
    {
        $validated = $request->validate([
            'qty_counted' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $roll = $stock->correctQuantity(
            WarehouseFabric::query()->findOrFail($id),
            (float) $validated['qty_counted'],
            $validated['reason'],
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json([
            'message' => 'Koreksi stok fabric berhasil dicatat.',
            'item' => $this->serializeFabric($roll),
        ]);
    }

    public function completeAuto(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'roll_no' => ['nullable', 'string', 'max:50'],
            'location' => ['nullable', 'string', 'max:50'],
            'received_at' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (! collect($validated)->contains(fn ($value): bool => filled($value))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['auto' => 'Isi minimal satu data sebelum menyimpan pelengkapan.']);
        }
        $fabric = DB::transaction(function () use ($id, $validated): WarehouseFabric {
            $fabric = WarehouseFabric::query()->lockForUpdate()->findOrFail($id);
            abort_unless($fabric->source === WarehouseFabric::SOURCE_AUTO_SCAN, 422);
            foreach (['roll_no', 'location', 'received_at'] as $field) {
                if (($fabric->{$field} === null || trim((string) $fabric->{$field}) === '') && filled($validated[$field] ?? null)) {
                    $fabric->{$field} = $validated[$field];
                }
            }
            $fabric->completed_at = now();
            $fabric->save();

            return $fabric;
        });

        return response()->json(['message' => 'Data stok otomatis berhasil dilengkapi.', 'item' => $this->serializeFabric($fabric)]);
    }

    public function movements(int $id): JsonResponse
    {
        $roll = WarehouseFabric::query()->findOrFail($id);
        $movements = WarehouseFabricMovement::query()
            ->where('warehouse_fabric_id', $roll->id)
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'roll' => [
                'id' => $roll->id,
                'label' => $this->labelRoll($roll),
                'fabric_code' => $roll->fabric_code,
                'fabric' => $roll->fabric,
                'color' => $roll->color,
            ],
            'movements' => $movements->map(fn (WarehouseFabricMovement $movement): array => [
                'id' => $movement->id,
                'type' => match ($movement->type) {
                    WarehouseFabricMovement::TYPE_IN => 'Masuk',
                    WarehouseFabricMovement::TYPE_OUT => 'Keluar',
                    WarehouseFabricMovement::TYPE_REVERSE => 'Pembatalan',
                    WarehouseFabricMovement::TYPE_ADJUSTMENT => 'Penyesuaian',
                    default => $movement->type,
                },
                'qty' => (float) $movement->qty,
                'qty_before' => (float) $movement->qty_before,
                'qty_after' => (float) $movement->qty_after,
                'reference' => $this->referenceLabel($movement),
                'user' => $movement->user?->name ?? '-',
                'note' => $movement->note ?? '-',
                'created_at' => $movement->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
            ])->values(),
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new WarehouseFabricExport($this->validatedFilters($request)),
            'warehouse-fabric.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $filters = $this->validatedFilters($request);
        $export = new WarehouseFabricExport($filters);
        $rows = $pdf->mappedRows($export->query(), fn (WarehouseFabric $fabric): array => $export->map($fabric));

        return $pdf->stream('pdf.reports.warehouse-fabric', [
            'filters' => $filters,
            'rows' => $rows,
            'summary' => [
                'Jumlah roll' => count($rows),
                'Roll tersedia' => count(array_filter($rows, fn (array $row): bool => $row[9] === 'Tersedia')),
                'Total meter tersedia' => array_sum(array_column($rows, 7)),
            ],
        ], 'Laporan Warehouse Fabric');
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:in_stock,issued'],
            'source' => ['nullable', 'in:manual,auto_scan'],
            'fabric_code' => ['nullable', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:255'],
            'lot_production' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function filteredQuery(array $filters): Builder
    {
        return WarehouseFabric::query()
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('received_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('received_at', '<=', $filters['end_date']))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(isset($filters['source']), fn (Builder $query) => $query->where('source', $filters['source']))
            ->when(isset($filters['fabric_code']), fn (Builder $query) => $query->where('fabric_code', $filters['fabric_code']))
            ->when(isset($filters['color']), fn (Builder $query) => $query->where('color', $filters['color']))
            ->when(isset($filters['lot_production']), fn (Builder $query) => $query->where('lot_production', $filters['lot_production']));
    }

    private function serializeFabric(WarehouseFabric $fabric): array
    {
        return [
            'id' => $fabric->id,
            'fabric_code' => $fabric->fabric_code,
            'fabric' => $fabric->fabric,
            'color' => $fabric->color,
            'lot_production' => $fabric->lot_production,
            'roll_no' => $fabric->roll_no,
            'qty' => (float) $fabric->qty,
            'qty_remaining' => (float) $fabric->qty_remaining,
            'is_partial' => (float) $fabric->qty_remaining > 0 && (float) $fabric->qty_remaining < (float) $fabric->qty,
            'location' => $fabric->location,
            'status' => $fabric->status,
            'source' => $fabric->source,
            'auto_ref' => $fabric->auto_ref,
            'auto_reference_label' => $fabric->autoReference ? 'Join Fabric Scan #'.$fabric->autoReference->getKey() : null,
            'completed_at' => $fabric->completed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            'received_at' => $fabric->received_at?->timestamp * 1000 ?? 0,
            'received_at_display' => $fabric->received_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
            'created_by' => $fabric->createdBy?->name ?? '-',
        ];
    }

    private function labelRoll(WarehouseFabric $roll): string
    {
        $parts = [$roll->lot_production];
        if (trim((string) $roll->roll_no) !== '') {
            $parts[] = 'Roll '.$roll->roll_no;
        }
        $parts[] = 'sisa '.rtrim(rtrim(number_format((float) $roll->qty_remaining, 2, '.', ''), '0'), '.').' m';

        return implode(' · ', $parts);
    }

    private function referenceLabel(WarehouseFabricMovement $movement): string
    {
        if ($movement->type === WarehouseFabricMovement::TYPE_IN) {
            return 'Fabric Receiving';
        }

        $note = trim((string) $movement->note);
        if ($note !== '') {
            return $note;
        }

        return $movement->reference_id
            ? 'Referensi #'.$movement->reference_id
            : '-';
    }
}
