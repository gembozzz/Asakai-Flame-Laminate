<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseWipExport;
use App\Models\JoinFoamScan;
use App\Models\SchWip;
use App\Models\WarehouseScrimMovement;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipMovement;
use App\Services\WarehouseWipService;
use App\Support\PdfReport;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class WarehouseWipController extends Controller
{
    public function index(): View
    {
        return view('warehouse-wip.index');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $items = $this->filteredQuery($filters)
            ->with('autoReference')
            ->orderByDesc('produced_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WarehouseWip $wip): array => $this->serializeWip($wip))
            ->values();

        $available = WarehouseWip::query()->where('status', WarehouseWip::STATUS_IN_STOCK);

        return response()->json([
            'items' => $items,
            'summary' => [
                'available_rolls' => (clone $available)->count(),
                'available_qty' => (float) (clone $available)->sum('qty_remaining'),
                'exhausted_rolls' => WarehouseWip::query()->where('status', WarehouseWip::STATUS_ISSUED)->count(),
                'auto_lots' => WarehouseWip::query()->where('source', WarehouseWip::SOURCE_AUTO_SCAN)->count(),
            ],
        ]);
    }

    public function updateLocation(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['present', 'nullable', 'string', 'max:50'],
        ]);

        $wip = DB::transaction(function () use ($id, $validated): WarehouseWip {
            $wip = WarehouseWip::query()->lockForUpdate()->findOrFail($id);
            $wip->location = $validated['location'];
            $wip->save();

            return $wip;
        });

        return response()->json([
            'message' => 'Lokasi WIP berhasil diperbarui.',
            'item' => $this->serializeWip($wip),
        ]);
    }

    public function adjust(Request $request, int $id, WarehouseWipService $stock): JsonResponse
    {
        $validated = $request->validate([
            'qty_counted' => ['required', 'numeric', 'decimal:0,2', 'between:0,99999999.99'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $wip = $stock->correctQuantity(
            WarehouseWip::query()->findOrFail($id),
            (float) $validated['qty_counted'],
            $validated['reason'],
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json([
            'message' => 'Koreksi stok WIP berhasil dicatat.',
            'item' => $this->serializeWip($wip),
        ]);
    }

    public function completeAuto(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'location' => ['nullable', 'string', 'max:50'],
            'produced_at' => ['nullable', 'date_format:Y-m-d'],
        ]);
        if (! collect($validated)->contains(fn ($value): bool => filled($value))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['auto' => 'Isi minimal satu data sebelum menyimpan pelengkapan.']);
        }
        $wip = DB::transaction(function () use ($id, $validated): WarehouseWip {
            $wip = WarehouseWip::query()->lockForUpdate()->findOrFail($id);
            abort_unless($wip->source === WarehouseWip::SOURCE_AUTO_SCAN, 422);
            foreach (['location', 'produced_at'] as $field) {
                if (($wip->{$field} === null || trim((string) $wip->{$field}) === '') && filled($validated[$field] ?? null)) {
                    $wip->{$field} = $validated[$field];
                }
            }
            $wip->completed_at = now();
            $wip->save();

            return $wip;
        });

        return response()->json(['message' => 'Data stok otomatis berhasil dilengkapi.', 'item' => $this->serializeWip($wip)]);
    }

    public function movements(int $id): JsonResponse
    {
        $wip = WarehouseWip::query()
            ->with('scheduleItem')
            ->findOrFail($id);
        $movements = $wip->movements()
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (WarehouseWipMovement $movement): array => [
                'id' => $movement->getKey(),
                'type' => match ($movement->type) {
                    WarehouseWipMovement::TYPE_IN => 'Masuk',
                    WarehouseWipMovement::TYPE_OUT => 'Keluar',
                    WarehouseWipMovement::TYPE_REVERSE => 'Pembatalan',
                    WarehouseWipMovement::TYPE_ADJUSTMENT => 'Penyesuaian',
                    default => $movement->type,
                },
                'qty' => (float) $movement->qty,
                'qty_before' => (float) $movement->qty_before,
                'qty_after' => (float) $movement->qty_after,
                'reference' => $this->referenceLabel($wip, $movement),
                'note' => $movement->note ?? '-',
                'user' => $movement->user?->name ?? '-',
                'created_at' => $movement->created_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
            ]);

        return response()->json([
            'wip' => [
                'wip_code' => $wip->wip_code,
                'roll_no' => $wip->roll_no,
                'lot_production' => $wip->lot_production,
            ],
            'movements' => $movements,
        ]);
    }

    public function materials(int $id): JsonResponse
    {
        $wip = WarehouseWip::query()
            ->with('scheduleItem')
            ->findOrFail($id);
        $sourceIds = $wip->sources()
            ->pluck('join_foam_scan_id')
            ->filter()
            ->unique()
            ->values();
        $scans = $sourceIds->isEmpty()
            ? collect()
            : JoinFoamScan::query()
                ->with('warehouseFoam:id,lot_looper,lot_foaming')
                ->whereIn('id', $sourceIds)
                ->orderBy('scanned_at')
                ->orderBy('id')
                ->get();
        $scanMap = $scans->keyBy(fn (JoinFoamScan $scan): int => (int) $scan->getKey());
        $scanPayload = $scans->map(fn (JoinFoamScan $scan): array => [
            'id' => $scan->getKey(),
            'foam_code_scan' => $scan->foam_code_scan,
            'is_alt' => (bool) $scan->is_alt,
            'lot_looper' => $scan->lot_looper ?: $scan->warehouseFoam?->lot_looper,
            'lot_foaming' => $scan->warehouseFoam?->lot_foaming ?: $scan->lot_produksi,
            'aktual' => (float) $scan->aktual,
            'scanned_at' => $scan->scanned_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
            'warehouse_foam_id' => $scan->warehouse_foam_id,
            'scrim_shortage' => (float) $scan->scrim_shortage,
        ])->values();

        $scrimMovements = $sourceIds->isEmpty()
            ? collect()
            : WarehouseScrimMovement::query()
                ->with('warehouseScrim:id,scrim_code,lot_production,roll_no')
                ->where('reference_type', (new JoinFoamScan)->getMorphClass())
                ->whereIn('reference_id', $sourceIds)
                ->whereIn('type', [WarehouseScrimMovement::TYPE_OUT, WarehouseScrimMovement::TYPE_REVERSE])
                ->orderBy('id')
                ->get();
        $outMovements = $scrimMovements->where('type', WarehouseScrimMovement::TYPE_OUT);
        $scrimRolls = $outMovements
            ->groupBy('warehouse_scrim_id')
            ->map(function ($rollMovements, $rollId) use ($scrimMovements, $scanMap): array {
                $reverseMovements = $scrimMovements
                    ->where('warehouse_scrim_id', $rollId)
                    ->where('type', WarehouseScrimMovement::TYPE_REVERSE);
                $roll = $rollMovements->first()->warehouseScrim;
                $sourceScans = $rollMovements
                    ->pluck('reference_id')
                    ->unique()
                    ->map(fn ($scanId): ?JoinFoamScan => $scanMap->get((int) $scanId))
                    ->filter()
                    ->map(fn (JoinFoamScan $scan): array => [
                        'foam_code_scan' => $scan->foam_code_scan,
                        'scanned_at' => $scan->scanned_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
                    ])
                    ->values();

                return [
                    'scrim_code' => $roll?->scrim_code,
                    'lot_production' => $roll?->lot_production,
                    'roll_no' => $roll?->roll_no,
                    'meters_used' => round(
                        (float) $rollMovements->sum(fn (WarehouseScrimMovement $movement): float => (float) $movement->qty)
                        - (float) $reverseMovements->sum(fn (WarehouseScrimMovement $movement): float => (float) $movement->qty),
                        2,
                    ),
                    'source_scans' => $sourceScans,
                ];
            })
            ->values();
        $movementScanIds = $outMovements->pluck('reference_id')->map(fn ($id): int => (int) $id)->unique();
        $warnings = $scans->flatMap(function (JoinFoamScan $scan) use ($movementScanIds): array {
            $scanWarnings = [];
            if ((float) $scan->scrim_shortage > 0) {
                $scanWarnings[] = [
                    'type' => 'shortage',
                    'foam_code_scan' => $scan->foam_code_scan,
                    'scanned_at' => $scan->scanned_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
                    'meters' => (float) $scan->scrim_shortage,
                ];
            }
            if (! $movementScanIds->contains((int) $scan->getKey())) {
                $scanWarnings[] = [
                    'type' => 'missing_movement',
                    'foam_code_scan' => $scan->foam_code_scan,
                    'scanned_at' => $scan->scanned_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
                    'meters' => null,
                ];
            }

            return $scanWarnings;
        })->values();
        $foamMeters = (float) $scans->sum(fn (JoinFoamScan $scan): float => (float) $scan->aktual);
        $scrimMeters = (float) $scrimRolls->sum('meters_used');

        return response()->json([
            'wip' => [
                'wip_code' => $wip->wip_code,
                'roll_no' => $wip->roll_no,
                'qty' => (float) $wip->qty,
                'lot_production' => $wip->lot_production,
                'schedule' => $wip->scheduleItem?->schwip_id ?? $wip->schwip_id,
            ],
            'foam' => $scanPayload,
            'scrim' => $scrimRolls,
            'totals' => [
                'foam_rolls' => $scans->pluck('warehouse_foam_id')->filter()->unique()->count(),
                'foam_meters' => round($foamMeters, 3),
                'scrim_rolls' => $scrimRolls->count(),
                'scrim_meters' => round($scrimMeters, 2),
                'difference' => round($foamMeters - $scrimMeters, 2),
            ],
            'warnings' => $warnings,
            'message' => $scans->isEmpty()
                ? 'Data sumber scan tidak tersedia untuk roll WIP ini.'
                : null,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new WarehouseWipExport($this->validatedFilters($request)),
            'warehouse-wip.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): Response
    {
        $filters = $this->validatedFilters($request);
        $export = new WarehouseWipExport($filters);
        $rows = $pdf->mappedRows($export->query(), fn (WarehouseWip $wip): array => $export->map($wip));

        return $pdf->stream('pdf.reports.warehouse-wip', [
            'filters' => $filters,
            'rows' => $rows,
            'summary' => [
                'Jumlah data' => count($rows),
                'Roll tersedia' => count(array_filter($rows, fn (array $row): bool => $row[8] === 'Tersedia')),
                'Meter tersedia' => array_sum(array_map(
                    fn (array $row): float => $row[8] === 'Tersedia' ? (float) $row[4] : 0.0,
                    $rows,
                )),
            ],
        ], 'Laporan Warehouse WIP');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:in_stock,issued'],
            'source' => ['nullable', 'in:manual,auto_scan'],
            'stock' => ['nullable', 'in:available,empty,all'],
            'wip_code' => ['nullable', 'string', 'max:255'],
            'lot_production' => ['nullable', 'string', 'max:255'],
            'show_cancelled' => ['nullable', 'boolean'],
        ]);
        $hasLegacyFilters = $request->query->has('status') || ($validated['show_cancelled'] ?? false);
        if (! isset($validated['stock']) && ($validated['source'] ?? null) === WarehouseWip::SOURCE_AUTO_SCAN) {
            $validated['stock'] = 'all';
        }
        $validated['stock'] ??= match ($validated['status'] ?? null) {
            WarehouseWip::STATUS_IN_STOCK => 'available',
            WarehouseWip::STATUS_ISSUED => 'empty',
            default => $hasLegacyFilters ? 'all' : 'available',
        };
        unset($validated['status']);

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<WarehouseWip>
     */
    public function filteredQuery(array $filters): Builder
    {
        return WarehouseWip::query()
            ->when(! ($filters['show_cancelled'] ?? false), fn (Builder $query) => $query->where('status', '!=', WarehouseWip::STATUS_CANCELLED))
            ->when(isset($filters['start_date']), fn (Builder $query) => $query->whereDate('produced_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn (Builder $query) => $query->whereDate('produced_at', '<=', $filters['end_date']))
            ->when(
                isset($filters['stock']) && $filters['stock'] !== 'all',
                fn (Builder $query) => $query->where(
                    'status',
                    $filters['stock'] === 'empty'
                        ? WarehouseWip::STATUS_ISSUED
                        : WarehouseWip::STATUS_IN_STOCK,
                ),
            )
            ->when(
                ! isset($filters['stock']) && isset($filters['status']),
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(isset($filters['wip_code']), fn (Builder $query) => $query->where('wip_code', $filters['wip_code']))
            ->when(isset($filters['lot_production']), fn (Builder $query) => $query->where('lot_production', $filters['lot_production']))
            ->when(isset($filters['source']), fn (Builder $query) => $query->where('source', $filters['source']));
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeWip(WarehouseWip $wip): array
    {
        return [
            'id' => $wip->getKey(),
            'wip_code' => $wip->wip_code,
            'roll_no' => $wip->roll_no,
            'qty' => (float) $wip->qty,
            'qty_remaining' => (float) $wip->qty_remaining,
            'lot_production' => $wip->lot_production,
            'schwip_id' => $wip->schwip_id,
            'location' => $wip->location,
            'status' => $wip->status,
            'source' => $wip->source,
            'auto_ref' => $wip->auto_ref,
            'auto_reference_label' => $wip->autoReference ? 'Join WIP Entry #'.$wip->autoReference->getKey() : null,
            'completed_at' => $wip->completed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            'produced_at' => $wip->produced_at?->timestamp,
            'produced_at_display' => $wip->produced_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '-',
            'is_partial' => (float) $wip->qty_remaining > 0 && (float) $wip->qty_remaining < (float) $wip->qty,
        ];
    }

    private function referenceLabel(WarehouseWip $wip, WarehouseWipMovement $movement): string
    {
        $item = $wip->scheduleItem;
        if ($item instanceof SchWip) {
            return 'Join Foam · '.$item->schwip_id.' · '.($item->wip_code ?: $wip->wip_code);
        }

        if ($movement->reference_type === (new JoinFoamScan)->getMorphClass()) {
            return 'Join Foam · '.$wip->schwip_id.' · '.$wip->wip_code;
        }

        return '-';
    }
}
