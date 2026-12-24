<?php

namespace App\Http\Controllers;

use App\Exports\WarehouseScrimSummaryExport;
use App\Exports\WarehouseScrimSummarySheet;
use App\Exports\WarehouseScrimSummaryLotsSheet;
use App\Models\WarehouseScrim;
use App\Models\WarehouseScrimMovement;
use App\Support\PdfReport;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WarehouseScrimSummaryController extends Controller
{
    public function index(): View
    {
        return view('warehouse-scrim.summary');
    }

    public function data(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $rows = $this->summaryQuery($filters)
            ->orderBy('scrim_code')
            ->orderBy('scrim_type')
            ->orderBy('scrim_width')
            ->get();

        return response()->json([
            'items' => $rows->map(fn (object $row): array => $this->serializeSummary($row))->values(),
            'types' => $this->typeOptions(),
            'summary' => [
                'scrim_types' => $rows->count(),
                'available_count' => (int) $rows->sum(fn (object $row): int => (int) $row->available_count),
                'available_qty' => (float) $rows->sum(fn (object $row): float => (float) $row->available_qty),
                'exhausted_count' => (int) $rows->sum(fn (object $row): int => (int) $row->exhausted_count),
            ],
        ]);
    }

    public function detail(Request $request): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $group = $request->validate([
            'scrim_code' => ['required', 'string', 'max:255'],
            'scrim_type' => ['required', 'string', 'max:255'],
            'scrim_width' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ]);

        $rolls = $this->filteredRowsQuery($filters)
            ->where('scrim_code', $group['scrim_code'])
            ->where('scrim_type', $group['scrim_type'])
            ->where('scrim_width', $group['scrim_width'])
            ->select('id', 'lot_production', 'roll_no', 'status', 'qty_remaining', 'received_at')
            ->orderBy('lot_production')
            ->orderBy('roll_no')
            ->orderBy('id')
            ->get()
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'lot_production' => $row->lot_production,
                'roll_no' => $row->roll_no,
                'data_count' => 1,
                'available_count' => $row->status === WarehouseScrim::STATUS_IN_STOCK ? 1 : 0,
                'exhausted_count' => $row->status === WarehouseScrim::STATUS_ISSUED ? 1 : 0,
                'available_qty' => $row->status === WarehouseScrim::STATUS_IN_STOCK ? (float) $row->qty_remaining : 0.0,
                'oldest_received_at' => $this->formatDate($row->received_at),
                'newest_received_at' => $this->formatDate($row->received_at),
            ])
            ->values();

        return response()->json(['rolls' => $rolls]);
    }

    public function correctionOptions(Request $request): JsonResponse
    {
        $item = $this->validatedItem($request);
        $rolls = $this->itemRows($item)
            ->where('status', WarehouseScrim::STATUS_IN_STOCK)
            ->where('qty_remaining', '>', 0)
            ->orderBy('received_at')
            ->orderBy('id')
            ->get(['id', 'lot_production', 'roll_no', 'qty', 'qty_remaining', 'location', 'received_at']);

        return response()->json([
            'rolls' => $rolls->map(fn (WarehouseScrim $roll): array => [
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

        $roll = DB::transaction(function () use ($request, $item, $validated, $quantity, $reason, $userId): WarehouseScrim {
            if ($validated['action'] === 'add') {
                $details = $request->validate([
                    'lot_production' => ['required', 'string', 'max:255'],
                    'roll_no' => ['nullable', 'string', 'max:50'],
                    'location' => ['nullable', 'string', 'max:50'],
                    'received_at' => ['nullable', 'date_format:Y-m-d'],
                ]);
                $roll = WarehouseScrim::query()->create([
                    'scrim_receiving_id' => null,
                    'scrim_code' => $item['scrim_code'],
                    'scrim_type' => $item['scrim_type'],
                    'scrim_width' => $item['scrim_width'],
                    'lot_production' => trim($details['lot_production']),
                    'roll_no' => $details['roll_no'] ?? null,
                    'qty' => $quantity,
                    'qty_remaining' => $quantity,
                    'location' => $details['location'] ?? null,
                    'received_at' => filled($details['received_at'] ?? null)
                        ? Carbon::parse($details['received_at'])->startOfDay()
                        : now(),
                    'created_by' => $userId,
                    'source' => WarehouseScrim::SOURCE_MANUAL,
                ]);
                WarehouseScrimMovement::query()->create([
                    'warehouse_scrim_id' => $roll->getKey(),
                    'type' => WarehouseScrimMovement::TYPE_IN,
                    'qty' => $quantity,
                    'qty_before' => 0,
                    'qty_after' => $quantity,
                    'note' => 'Penambahan stok dari Summary Scrim: '.$reason,
                    'user_id' => $userId,
                    'created_at' => now(),
                ]);

                return $roll;
            }

            $rollId = $request->validate(['roll_id' => ['required', 'integer']])['roll_id'];
            $roll = WarehouseScrim::query()->whereKey($rollId)->lockForUpdate()->firstOrFail();
            abort_unless($this->sameItem($roll, $item), 422, 'Roll tidak termasuk dalam item Summary Scrim yang dipilih.');
            $before = (float) $roll->qty_remaining;
            if ($quantity > $before) {
                throw ValidationException::withMessages(['quantity' => 'Jumlah pengurangan tidak boleh melebihi sisa roll.']);
            }
            $after = round($before - $quantity, 2);
            $roll->setRemainingQuantity($after);
            $roll->save();
            WarehouseScrimMovement::query()->create([
                'warehouse_scrim_id' => $roll->getKey(),
                'type' => WarehouseScrimMovement::TYPE_ADJUSTMENT,
                'qty' => -$quantity,
                'qty_before' => $before,
                'qty_after' => $after,
                'note' => 'Pengurangan stok dari Summary Scrim: '.$reason,
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $roll;
        }, attempts: 3);

        return response()->json([
            'message' => $validated['action'] === 'add' ? 'Penambahan roll scrim berhasil dicatat.' : 'Pengurangan stok scrim berhasil dicatat.',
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

        return response()->json(['message' => 'Pengaturan ambang stok scrim berhasil disimpan.']);
    }

    public function export(Request $request): BinaryFileResponse
    {
        return Excel::download(
            new WarehouseScrimSummaryExport($this->validatedFilters($request)),
            'warehouse-scrim-summary.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $filters = $this->validatedFilters($request);
        $summarySheet = new WarehouseScrimSummarySheet($filters);
        $lotsSheet = new WarehouseScrimSummaryLotsSheet($filters);
        $summaryRows = $pdf->mappedRows($summarySheet->query(), fn (object $row): array => $summarySheet->map($row));
        $lotRows = $pdf->mappedRows($lotsSheet->query(), fn (object $row): array => $lotsSheet->map($row));
        $pdf->assertRowCount(count($summaryRows) + count($lotRows));

        return $pdf->stream('pdf.reports.warehouse-scrim-summary', [
            'filters' => $filters,
            'rows' => $summaryRows,
            'rollRows' => $lotRows,
            'summary' => [
                'Jenis scrim' => count($summaryRows),
                'Roll tersedia' => array_sum(array_column($summaryRows, 5)),
                'Total meter tersedia' => array_sum(array_column($summaryRows, 6)),
                'Roll habis' => array_sum(array_column($summaryRows, 7)),
            ],
        ], 'Laporan Warehouse Scrim Summary');
    }

    private function validatedFilters(Request $request): array
    {
        return $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'scrim_type' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function summaryQuery(array $filters): Builder
    {
        return $this->filteredRowsQuery($filters)
            ->select('scrim_code', 'scrim_type', 'scrim_width')
            ->selectRaw('COUNT(*) as roll_count')
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as available_count', [WarehouseScrim::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseScrim::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_count', [WarehouseScrim::STATUS_ISSUED])
            ->selectRaw('MIN(received_at) as oldest_received_at')
            ->selectRaw('MAX(received_at) as newest_received_at')
            ->groupBy('scrim_code', 'scrim_type', 'scrim_width');
    }

    private function filteredRowsQuery(array $filters): Builder
    {
        $query = DB::table('warehouse_scrims')
            ->whereNotNull('scrim_type')
            ->whereNotNull('scrim_width');

        if (isset($filters['start_date'])) {
            $query->whereDate('received_at', '>=', $filters['start_date']);
        }

        if (isset($filters['end_date'])) {
            $query->whereDate('received_at', '<=', $filters['end_date']);
        }

        if (isset($filters['scrim_type'])) {
            $query->where('scrim_type', $filters['scrim_type']);
        }

        return $query;
    }

    private function typeOptions(): Collection
    {
        return DB::table('warehouse_scrims')
            ->whereNotNull('scrim_type')
            ->whereNotNull('scrim_width')
            ->select('scrim_type')
            ->distinct()
            ->orderBy('scrim_type')
            ->pluck('scrim_type');
    }

    private function serializeSummary(object $row): array
    {
        return [
            'scrim_code' => $row->scrim_code,
            'scrim_type' => $row->scrim_type,
            'scrim_width' => (float) $row->scrim_width,
            'roll_count' => (int) $row->roll_count,
            'available_count' => (int) $row->available_count,
            'available_qty' => (float) $row->available_qty,
            'exhausted_count' => (int) $row->exhausted_count,
            'oldest_received_at' => $this->formatDate($row->oldest_received_at),
            'newest_received_at' => $this->formatDate($row->newest_received_at),
            'threshold' => $this->thresholdFor([
                'scrim_code' => $row->scrim_code,
                'scrim_type' => $row->scrim_type,
                'scrim_width' => $row->scrim_width,
            ]),
        ];
    }

    private function validatedItem(Request $request): array
    {
        $item = $request->validate([
            'scrim_code' => ['required', 'string', 'max:255'],
            'scrim_type' => ['required', 'string', 'max:255'],
            'scrim_width' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ]);
        $item['scrim_width'] = number_format((float) $item['scrim_width'], 2, '.', '');

        return $item;
    }

    private function itemRows(array $item): \Illuminate\Database\Eloquent\Builder
    {
        return WarehouseScrim::query()
            ->where('scrim_code', $item['scrim_code'])
            ->where('scrim_type', $item['scrim_type'])
            ->where('scrim_width', $item['scrim_width']);
    }

    private function sameItem(WarehouseScrim $roll, array $item): bool
    {
        return $roll->scrim_code === $item['scrim_code']
            && $roll->scrim_type === $item['scrim_type']
            && (float) $roll->scrim_width === (float) $item['scrim_width'];
    }

    private function thresholdKey(array $item): string
    {
        return 'warehouse_scrim_threshold:'.hash('sha256', implode('|', [
            $item['scrim_code'],
            $item['scrim_type'],
            number_format((float) $item['scrim_width'], 2, '.', ''),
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
