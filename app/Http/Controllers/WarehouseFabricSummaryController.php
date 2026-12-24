<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseFabricSummaryExport;
use App\Exports\WarehouseFabricSummaryLotsSheet;
use App\Exports\WarehouseFabricSummarySheet;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Support\PdfReport;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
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

    public function correctionOptions(Request $request): JsonResponse
    {
        $item = $this->validatedItem($request);
        $rolls = $this->itemRows($item)
            ->where('status', WarehouseFabric::STATUS_IN_STOCK)
            ->where('qty_remaining', '>', 0)
            ->orderBy('received_at')
            ->orderBy('id')
            ->get(['id', 'lot_production', 'roll_no', 'qty', 'qty_remaining', 'location', 'received_at']);

        return response()->json([
            'rolls' => $rolls->map(fn (WarehouseFabric $roll): array => [
                'id' => (int) $roll->id,
                'qty' => (float) $roll->qty,
                'qty_remaining' => (float) $roll->qty_remaining,
                'label' => trim($roll->lot_production.' · '.($roll->roll_no ? 'Roll '.$roll->roll_no.' · ' : '').number_format((float) $roll->qty_remaining, 2).' m'),
            ]),
        ]);
    }

    public function correct(Request $request): JsonResponse
    {
        $item = $this->validatedItem($request);
        $validated = $request->validate([
            'action' => ['required', 'in:add,remove'],
            'quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,2', 'lte:99999999.99'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $quantity = round((float) $validated['quantity'], 2);
        $reason = trim($validated['reason']);
        $userId = (int) $request->user()->getAuthIdentifier();

        $roll = DB::transaction(function () use ($request, $item, $validated, $quantity, $reason, $userId): WarehouseFabric {
            if ($validated['action'] === 'add') {
                $details = $request->validate([
                    'lot_production' => ['required', 'string', 'max:255'],
                    'roll_no' => ['nullable', 'string', 'max:50'],
                    'location' => ['nullable', 'string', 'max:50'],
                    'received_at' => ['nullable', 'date_format:Y-m-d'],
                ]);
                $roll = WarehouseFabric::query()->create([
                    'fabric_receiving_id' => null,
                    'fabric_code' => $item['fabric_code'],
                    'fabric' => $item['fabric'],
                    'color' => $item['color'],
                    'lot_production' => trim($details['lot_production']),
                    'roll_no' => $details['roll_no'] ?? null,
                    'qty' => $quantity,
                    'qty_remaining' => $quantity,
                    'location' => $details['location'] ?? null,
                    'received_at' => filled($details['received_at'] ?? null)
                        ? Carbon::parse($details['received_at'])->startOfDay()
                        : now(),
                    'created_by' => $userId,
                    'source' => WarehouseFabric::SOURCE_MANUAL,
                ]);
                WarehouseFabricMovement::query()->create([
                    'warehouse_fabric_id' => $roll->getKey(),
                    'type' => WarehouseFabricMovement::TYPE_IN,
                    'qty' => $quantity,
                    'qty_before' => 0,
                    'qty_after' => $quantity,
                    'note' => 'Penambahan stok dari Summary Fabric: '.$reason,
                    'user_id' => $userId,
                    'created_at' => now(),
                ]);

                return $roll;
            }

            $rollId = $request->validate(['roll_id' => ['required', 'integer']])['roll_id'];
            $roll = WarehouseFabric::query()->whereKey($rollId)->lockForUpdate()->firstOrFail();
            abort_unless($this->sameItem($roll, $item), 422, 'Roll tidak termasuk dalam item Summary Fabric yang dipilih.');
            $before = (float) $roll->qty_remaining;
            if ($quantity > $before) {
                throw ValidationException::withMessages(['quantity' => 'Jumlah pengurangan tidak boleh melebihi sisa roll.']);
            }
            $after = round($before - $quantity, 2);
            $roll->setRemainingQuantity($after);
            $roll->save();
            WarehouseFabricMovement::query()->create([
                'warehouse_fabric_id' => $roll->getKey(),
                'type' => WarehouseFabricMovement::TYPE_ADJUSTMENT,
                'qty' => -$quantity,
                'qty_before' => $before,
                'qty_after' => $after,
                'note' => 'Pengurangan stok dari Summary Fabric: '.$reason,
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $roll;
        }, attempts: 3);

        return response()->json([
            'message' => $validated['action'] === 'add' ? 'Penambahan roll fabric berhasil dicatat.' : 'Pengurangan stok fabric berhasil dicatat.',
            'item_id' => $roll->getKey(),
        ]);
    }

    public function updateThreshold(Request $request): JsonResponse
    {
        $item = $this->validatedItem($request);
        $threshold = $request->validate([
            'minimum' => ['nullable', 'numeric', 'gte:0', 'decimal:0,2'],
            'maximum' => ['nullable', 'numeric', 'gte:0', 'decimal:0,2'],
        ]);
        $minimum = isset($threshold['minimum']) ? round((float) $threshold['minimum'], 2) : null;
        $maximum = isset($threshold['maximum']) ? round((float) $threshold['maximum'], 2) : null;
        if ($minimum !== null && $maximum !== null && $minimum > $maximum) {
            throw ValidationException::withMessages(['minimum' => 'Stok minimum tidak boleh melebihi stok maksimum.']);
        }

        DB::table('app_settings')->updateOrInsert(
            ['key' => $this->thresholdKey($item)],
            ['value' => json_encode(['minimum' => $minimum, 'maximum' => $maximum]), 'created_at' => now(), 'updated_at' => now()],
        );

        return response()->json(['message' => 'Pengaturan ambang stok fabric berhasil disimpan.']);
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
            'threshold' => $this->thresholdFor([
                'fabric_code' => $row->fabric_code,
                'fabric' => $row->fabric,
                'color' => $row->color,
            ]),
        ];
    }

    private function validatedItem(Request $request): array
    {
        return $request->validate([
            'fabric_code' => ['required', 'string', 'max:255'],
            'fabric' => ['required', 'string', 'max:255'],
            'color' => ['required', 'string', 'max:255'],
        ]);
    }

    private function itemRows(array $item): \Illuminate\Database\Eloquent\Builder
    {
        return WarehouseFabric::query()
            ->where('fabric_code', $item['fabric_code'])
            ->where('fabric', $item['fabric'])
            ->where('color', $item['color']);
    }

    private function sameItem(WarehouseFabric $roll, array $item): bool
    {
        return $roll->fabric_code === $item['fabric_code']
            && $roll->fabric === $item['fabric']
            && $roll->color === $item['color'];
    }

    private function thresholdKey(array $item): string
    {
        return 'warehouse_fabric_threshold:'.hash('sha256', implode('|', [
            $item['fabric_code'],
            $item['fabric'],
            $item['color'],
        ]));
    }

    private function thresholdFor(array $item): ?array
    {
        if (! Schema::hasTable('app_settings')) {
            return null;
        }

        $stored = DB::table('app_settings')->where('key', $this->thresholdKey($item))->value('value');
        $decoded = is_string($stored) ? json_decode($stored, true) : null;
        if (! is_array($decoded)) {
            return null;
        }

        return [
            'minimum' => isset($decoded['minimum']) ? (float) $decoded['minimum'] : null,
            'maximum' => isset($decoded['maximum']) ? (float) $decoded['maximum'] : null,
        ];
    }

    private function formatDate(?string $date): string
    {
        return $date
            ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
            : '';
    }
}
