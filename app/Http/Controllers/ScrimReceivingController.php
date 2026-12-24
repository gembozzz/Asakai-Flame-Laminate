<?php

namespace App\Http\Controllers;

use App\Exports\ScrimReceivingExport;
use App\Models\ScrimReceiving;
use App\Models\WarehouseScrim;
use App\Models\WarehouseScrimMovement;
use App\Services\ScrimReceivingService;
use App\Services\ReceivingNumberGenerator;
use App\Support\PdfReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScrimReceivingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validatedDateFilters($request);
        $query = ScrimReceiving::query()
            ->with('createdBy:id,name')
            ->when(isset($filters['start_date']), fn ($builder) => $builder->whereDate('created_at', '>=', $filters['start_date']))
            ->when(isset($filters['end_date']), fn ($builder) => $builder->whereDate('created_at', '<=', $filters['end_date']));

        return view('scrim-receiving.scrim-receiving', [
            'receivings' => $query->orderByDesc('created_at')->orderByDesc('id')->get(),
            'filters' => $filters,
            'totalCount' => (clone $query)->count(),
            'totalQty' => (float) (clone $query)->sum('qty'),
            'nextReceivingNo' => app(ScrimReceivingService::class)->activeBatch(
                $request->user()?->getAuthIdentifier(),
            )?->receiving_no ?? app(ReceivingNumberGenerator::class)->peekScrim(),
        ]);
    }

    public function itemMasterSearch(Request $request): JsonResponse
    {
        $query = $request->query('q', '');
        if (! is_string($query)) {
            return response()->json([]);
        }
        $query = trim($query);

        if ($query === '') {
            return response()->json([]);
        }

        $items = DB::table('item_masters')
            ->select(['scrim_code', 'scrim_width', 'backing'])
            ->whereNotNull('scrim_code')
            ->whereRaw("TRIM(scrim_code) <> ''")
            ->whereRaw('LOWER(scrim_code) LIKE ?', ['%' . mb_strtolower($query) . '%'])
            ->groupBy('scrim_code', 'scrim_width', 'backing')
            ->orderBy('scrim_code')
            ->limit(20)
            ->get()
            ->map(static function (object $item): array {
                $parts = array_filter(
                    [$item->scrim_code, $item->scrim_width, $item->backing],
                    static fn (mixed $value): bool => $value !== null && trim((string) $value) !== '',
                );

                return [
                    'scrim_code' => $item->scrim_code,
                    'scrim_width' => $item->scrim_width,
                    'scrim_type' => $item->backing,
                    'label' => implode(' · ', $parts),
                ];
            });

        return response()->json($items);
    }

    public function store(Request $request): RedirectResponse
    {
        $batchData = $request->validate([
            'continuing_batch_id' => ['nullable', 'integer', 'min:1'],
            'submit_action' => ['nullable', Rule::in(['save', 'add_another'])],
        ]);
        $validated = $this->validatedReceiving($request);
        $completeBatch = ($batchData['submit_action'] ?? 'save') !== 'add_another';
        $receiving = app(ScrimReceivingService::class)->receive(
            $validated,
            $request->user()->getAuthIdentifier(),
            isset($batchData['continuing_batch_id']) ? (int) $batchData['continuing_batch_id'] : null,
            $completeBatch,
        );

        $redirect = redirect()
            ->route('scrim-receiving.index')
            ->with('success', "Receiving {$receiving->receiving_no} tersimpan");

        if (! $completeBatch) {
            $input = $request->except(['_token', 'submit_action']);
            $input['continuing_batch_id'] = $receiving->receiving_batch_id;
            $input['receiving_no'] = $receiving->receiving_no;
            $input['scrim_code'] = '';
            $input['scrim_type'] = '';
            $input['scrim_width'] = '';
            $input['lot_production'] = '';
            $input['roll_no'] = '';
            $input['qty'] = '';

            return $redirect
                ->withInput($input)
                ->with('add_another', true);
        }

        return $redirect;
    }

    public function nextNumber(Request $request): JsonResponse
    {
        $batch = app(ScrimReceivingService::class)->activeBatch(
            $request->user()?->getAuthIdentifier(),
        );

        return response()
            ->json([
                'receiving_no' => $batch?->receiving_no ?? app(ReceivingNumberGenerator::class)->peekScrim(),
                'batch_id' => $batch?->id,
            ])
            ->header('Cache-Control', 'no-store');
    }

    public function completeBatch(Request $request, int $batchId): JsonResponse
    {
        app(ScrimReceivingService::class)->completeBatch(
            $batchId,
            (int) $request->user()->getAuthIdentifier(),
        );

        return response()->json([
            'message' => 'Batch Scrim Receiving selesai.',
            'receiving_no' => app(ReceivingNumberGenerator::class)->peekScrim(),
            'batch_id' => null,
        ]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id): void {
            $receiving = ScrimReceiving::query()->lockForUpdate()->findOrFail($id);
            $validated = $this->validatedReceiving($request, $receiving->scrim_code);
            $warehouseScrim = WarehouseScrim::query()
                ->where('scrim_receiving_id', $receiving->id)
                ->lockForUpdate()
                ->firstOrFail();
            $hasNonInboundMovement = $warehouseScrim->movements()
                ->where('type', '!=', WarehouseScrimMovement::TYPE_IN)
                ->exists();
            $quantityChanged = ! $this->sameQuantity($validated['qty'], $receiving->qty);

            if ($hasNonInboundMovement && $quantityChanged) {
                throw ValidationException::withMessages([
                    'qty' => 'Qty tidak dapat diubah karena roll scrim sudah memiliki movement selain penerimaan awal.',
                ]);
            }

            $previousRemaining = (float) $warehouseScrim->qty_remaining;
            $receiving->fill($validated);
            $receiving->save();

            $warehouseScrim->scrim_code = $receiving->scrim_code;
            $warehouseScrim->scrim_type = $receiving->scrim_type;
            $warehouseScrim->scrim_width = $receiving->scrim_width;
            $warehouseScrim->lot_production = $receiving->lot_production;
            $warehouseScrim->roll_no = $receiving->roll_no;
            if (! $hasNonInboundMovement) {
                $warehouseScrim->qty = $receiving->qty;
                $warehouseScrim->setRemainingQuantity($receiving->qty);
            }
            $warehouseScrim->save();
            if ($quantityChanged) {
                $nextQty = (float) $receiving->qty;
                WarehouseScrimMovement::query()->create([
                    'warehouse_scrim_id' => $warehouseScrim->id,
                    'type' => WarehouseScrimMovement::TYPE_ADJUSTMENT,
                    'qty' => abs($nextQty - $previousRemaining),
                    'qty_before' => $previousRemaining,
                    'qty_after' => $nextQty,
                    'note' => 'Penyesuaian qty pada Scrim Receiving.',
                    'user_id' => $request->user()->getKey(),
                    'created_at' => now(),
                ]);
            }
        });

        return redirect()
            ->route('scrim-receiving.index')
            ->with('success', 'Scrim receiving berhasil diperbarui.');
    }

    public function destroy(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {
            $receiving = ScrimReceiving::query()->lockForUpdate()->findOrFail($id);
            $warehouseScrim = WarehouseScrim::query()
                ->where('scrim_receiving_id', $receiving->id)
                ->lockForUpdate()
                ->firstOrFail();

            $operationalMovement = $warehouseScrim->movements()
                ->where('type', '!=', WarehouseScrimMovement::TYPE_IN)
                ->exists();
            $qtyIsFull = abs((float) $warehouseScrim->qty_remaining - (float) $warehouseScrim->qty) <= 0.000001;

            if ($operationalMovement || ! $qtyIsFull) {
                throw ValidationException::withMessages([
                    'receiving' => 'Receiving tidak dapat dihapus karena roll scrim masih dipakai atau memiliki movement selain penerimaan awal.',
                ]);
            }

            WarehouseScrimMovement::query()
                ->where('warehouse_scrim_id', $warehouseScrim->id)
                ->delete();
            $warehouseScrim->delete();
            $receiving->delete();
        });

        return redirect()
            ->route('scrim-receiving.index')
            ->with('success', 'Scrim receiving berhasil dihapus.');
    }

    public function export(Request $request): BinaryFileResponse|JsonResponse
    {
        $export = new ScrimReceivingExport($this->validatedDateFilters($request));

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download(
            $export,
            'scrim-receiving.xlsx',
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $filters = $this->validatedDateFilters($request);
        $export = new ScrimReceivingExport($filters);
        $rows = $pdf->mappedRows(
            $export->query(),
            fn (ScrimReceiving $receiving): array => $export->map($receiving),
        );

        return $pdf->stream('pdf.reports.scrim-receiving', [
            'filters' => $filters,
            'rows' => $rows,
            'summary' => [
                'Jumlah data' => count($rows),
                'Total qty' => array_sum(array_column($rows, 7)),
            ],
        ], 'Laporan Scrim Receiving');
    }

    private function validatedReceiving(Request $request, ?string $currentScrimCode = null): array
    {
        $scrimCodeRules = ['required', 'string', 'max:255'];
        if ($currentScrimCode === null || $request->input('scrim_code') !== $currentScrimCode) {
            $scrimCodeRules[] = Rule::exists('item_masters', 'scrim_code');
        }

        return $request->validate([
            'scrim_code' => $scrimCodeRules,
            'scrim_type' => ['required', 'string', 'max:255'],
            'scrim_width' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'lot_production' => ['required', 'string', 'max:255'],
            'roll_no' => ['nullable', 'string', 'max:50'],
            'qty' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ], [
            'scrim_code.exists' => 'Scrim code tidak ditemukan di Item Master.',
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
