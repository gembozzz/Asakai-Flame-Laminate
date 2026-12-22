<?php

namespace App\Http\Controllers;

use App\Exports\FabricReceivingExport;
use App\Models\FabricReceiving;
use App\Models\FabricReceivingBatch;
use App\Models\ItemMaster;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Services\FabricReceivingNumberGenerator;
use App\Services\FabricReceivingService;
use App\Services\FabricReceivingTableFilter;
use App\Support\FabricReceivingQrCode;
use App\Support\FabricReceivingQrPayload;
use App\Support\PdfReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class FabricReceivingController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $query = app(FabricReceivingTableFilter::class)->baseQuery($filters);
        $latestLabelBatch = $this->labelBatchOptionsQuery()->first(['id', 'receiving_no']);

        return view('fabric-receiving.fabric-receiving', [
            'receivings' => collect(),
            'filters' => $filters,
            'initialLabelBatch' => $latestLabelBatch
                ? $this->labelBatchOptionData($latestLabelBatch)
                : null,
            'initialLabelPreview' => $latestLabelBatch
                ? $this->labelBatchPreviewPayload($latestLabelBatch)
                : null,
            'oldItemMaster' => old('item_id')
                ? ItemMaster::query()->find(old('item_id'))
                : null,
            'totalCount' => (clone $query)->count(),
            'totalQty' => (float) (clone $query)->sum('qty'),
        ]);
    }

    public function data(Request $request, FabricReceivingTableFilter $tableFilter): JsonResponse
    {
        $request->validate([
            'draw' => ['nullable', 'integer', 'min:0'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:-1'],
            'search.value' => ['nullable', 'string', 'max:200'],
            'order' => ['nullable', 'array'],
            'order.*.column' => ['required_with:order', 'integer', 'min:0', 'max:12'],
            'order.*.dir' => ['required_with:order', 'in:asc,desc'],
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
        ]);
        $filters = $this->validatedFilters($request);
        $baseQuery = $tableFilter->baseQuery($filters);
        $recordsTotal = (clone $baseQuery)->count('fabric_receivings.id');

        $filteredQuery = clone $baseQuery;
        $tableFilter->applyGlobalSearch($filteredQuery, (string) $request->input('search.value', ''));
        $tableFilter->applyFilters($filteredQuery, $request->input('filters', []));
        $recordsFiltered = (clone $filteredQuery)->count('fabric_receivings.id');
        $totalQtyFiltered = (float) (clone $filteredQuery)->sum('fabric_receivings.qty');

        $sortableColumns = [
            1 => 'fabric_receivings.receiving_no',
            2 => 'fabric_receivings.created_at',
            3 => 'fabric_receivings.fabric_status',
            4 => 'fabric_receivings.item_id',
            5 => 'fabric_receivings.fabric_code',
            6 => 'fabric_receivings.fabric',
            7 => 'fabric_receivings.color',
            8 => 'fabric_receivings.lot_production',
            9 => 'fabric_receivings.roll_no',
            10 => 'fabric_receivings.qty',
        ];
        $ordered = false;
        foreach ($request->input('order', []) as $order) {
            $column = (int) ($order['column'] ?? -1);
            $direction = ($order['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

            if (isset($sortableColumns[$column])) {
                $filteredQuery->orderBy($sortableColumns[$column], $direction);
                $ordered = true;
            } elseif ($column === 11) {
                $filteredQuery->orderBy(
                    \App\Models\User::query()
                        ->select('name')
                        ->whereColumn('users.id', 'fabric_receivings.created_by'),
                    $direction,
                );
                $ordered = true;
            }
        }
        if (! $ordered) {
            $filteredQuery->orderByDesc('fabric_receivings.created_at')->orderByDesc('fabric_receivings.id');
        }

        $length = min(max((int) $request->input('length', 10), 1), 100);
        $startRow = max(0, (int) $request->input('start', 0));
        $rows = $filteredQuery
            ->with([
                'createdBy:id,name',
                'itemMaster:id_barang,customer,model,fabric_code,fabric,color,foam,ft,foam_width,scrim_code',
            ])
            ->offset($startRow)
            ->limit($length)
            ->get()
            ->map(fn (FabricReceiving $receiving): array => $this->mapDataTableRow(
                $receiving,
                $request->user()->can('fabric-receiving.edit'),
                $request->user()->can('fabric-receiving.delete'),
            ));

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'totalQtyFiltered' => $totalQtyFiltered,
            'data' => $rows,
        ]);
    }

    public function filterOptions(Request $request, FabricReceivingTableFilter $tableFilter): JsonResponse
    {
        $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'status' => ['nullable', Rule::in(['plan', 'common', 'trial'])],
            'column' => ['required', 'string', Rule::in(FabricReceivingTableFilter::FILTERABLE_COLUMNS)],
            'option_search' => ['nullable', 'string', 'max:200'],
            'global_search' => ['nullable', 'string', 'max:200'],
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
        ]);
        $filters = $this->validatedFilters($request);
        $query = $tableFilter->baseQuery($filters);
        $tableFilter->applyGlobalSearch($query, (string) $request->input('global_search', ''));
        $tableFilter->applyFilters(
            $query,
            $request->input('filters', []),
            $request->string('column')->toString(),
        );

        return response()->json($tableFilter->options(
            $query,
            $request->string('column')->toString(),
            (string) $request->input('option_search', ''),
        ));
    }

    public function itemMasterSearch(Request $request): JsonResponse
    {
        $query = $request->query('q', '');
        if (! is_string($query) || trim($query) === '') {
            return response()->json([]);
        }

        $search = '%'.mb_strtolower(trim($query)).'%';
        if ($request->query('type') === 'items') {
            $items = ItemMaster::query()
                ->whereNotNull('fabric_code')
                ->whereRaw("TRIM(fabric_code) <> ''")
                ->where(function (Builder $builder) use ($search): void {
                    $builder->whereRaw('LOWER(id_barang) LIKE ?', [$search])
                        ->orWhereRaw('LOWER(customer) LIKE ?', [$search])
                        ->orWhereRaw('LOWER(model) LIKE ?', [$search])
                        ->orWhereRaw('LOWER(fabric) LIKE ?', [$search])
                        ->orWhereRaw('LOWER(color) LIKE ?', [$search]);
                })
                ->orderBy('id_barang')
                ->limit(20)
                ->get([
                    'id_barang',
                    'customer',
                    'model',
                    'fabric_code',
                    'fabric',
                    'color',
                    'foam',
                    'ft',
                    'foam_width',
                    'scrim_code',
                ])
                ->map(static function (ItemMaster $item): array {
                    $label = implode(' · ', array_filter([
                        $item->id_barang,
                        $item->customer,
                        $item->model,
                    ], static fn (mixed $value): bool => $value !== null && trim((string) $value) !== ''));

                    return [
                        'item_id' => (string) $item->id_barang,
                        'customer' => $item->customer,
                        'model' => $item->model,
                        'fabric_code' => $item->fabric_code,
                        'fabric' => $item->fabric,
                        'color' => $item->color,
                        'foam_type' => $item->foam,
                        'ft' => $item->ft,
                        'size_foam' => $item->foam_width,
                        'scrim' => $item->scrim_code,
                        'label' => $label,
                    ];
                });

            return response()->json($items);
        }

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

    public function nextNumber(): JsonResponse
    {
        return response()
            ->json(['receiving_no' => app(FabricReceivingNumberGenerator::class)->peek()])
            ->header('Cache-Control', 'no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'receiving_no' => ['required', 'string', 'max:32'],
            'continuing_batch_id' => ['nullable', 'integer', 'min:1'],
            'submit_action' => ['nullable', Rule::in(['save', 'add_another', 'print'])],
        ]);
        $submitAction = $validated['submit_action'] ?? 'save';
        $receivingData = $this->validatedReceiving($request);
        $receiving = app(FabricReceivingService::class)->receive(
            $receivingData,
            (int) $request->user()->getAuthIdentifier(),
            $validated['receiving_no'],
            $validated['continuing_batch_id'] ?? null,
            $submitAction !== 'add_another',
        );

        if ($submitAction === 'print') {
            return redirect()->route('fabric-receiving.label-batch-print', $receiving->receiving_no);
        }

        $redirect = redirect()
            ->route('fabric-receiving.index')
            ->with('success', "Receiving {$receiving->receiving_no} tersimpan");

        if ($request->input('submit_action') === 'add_another') {
            $input = $request->except(['_token', 'submit_action']);
            $input['receiving_no'] = $receiving->receiving_no;
            $input['continuing_batch_id'] = $receiving->receiving_batch_id;
            $input['lot_production'] = '';
            $input['roll_no'] = '';
            $input['qty'] = '';

            return $redirect
                ->withInput($input)
                ->with('add_another', true);
        }

        return $redirect->with('print_receiving_id', $receiving->id);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $receiving = DB::transaction(function () use ($request, $id): FabricReceiving {
            $receiving = FabricReceiving::query()->lockForUpdate()->findOrFail($id);
            $validated = $this->validatedReceiving($request);
            app(FabricReceivingService::class)->assertUniqueQrPayload($validated, $receiving->id);
            $warehouseFabric = WarehouseFabric::query()
                ->where('fabric_receiving_id', $receiving->id)
                ->lockForUpdate()
                ->firstOrFail();
            $quantityChanged = ! $this->sameQuantity($validated['qty'], $receiving->qty);
            $previousRemaining = (float) $warehouseFabric->qty_remaining;
            $quantityDifference = round((float) $validated['qty'] - (float) $receiving->qty, 2);
            $updatedRemaining = round($previousRemaining + $quantityDifference, 2);

            if ($updatedRemaining < 0) {
                throw ValidationException::withMessages([
                    'qty' => 'Qty baru terlalu kecil untuk saldo dan pemakaian roll saat ini.',
                ]);
            }

            $receiving->fill($validated);
            $receiving->save();

            $warehouseFabric->fabric_code = $receiving->fabric_code;
            $warehouseFabric->fabric = $receiving->fabric;
            $warehouseFabric->color = $receiving->color;
            $warehouseFabric->lot_production = $receiving->lot_production;
            $warehouseFabric->roll_no = $receiving->roll_no;
            $warehouseFabric->qty = $receiving->qty;
            $warehouseFabric->setRemainingQuantity($updatedRemaining);
            $warehouseFabric->save();

            if ($quantityChanged) {
                WarehouseFabricMovement::query()->create([
                    'warehouse_fabric_id' => $warehouseFabric->id,
                    'type' => WarehouseFabricMovement::TYPE_ADJUSTMENT,
                    'qty' => $quantityDifference,
                    'qty_before' => $previousRemaining,
                    'qty_after' => $updatedRemaining,
                    'note' => 'Penyesuaian qty pada Fabric Receiving.',
                    'user_id' => $request->user()->getKey(),
                    'created_at' => now(),
                ]);
            }

            return $receiving;
        });

        return redirect()
            ->route('fabric-receiving.index')
            ->with('success', "Receiving {$receiving->receiving_no} diperbarui. Cetak ulang label jika QR berubah.")
            ->with('print_receiving_id', $receiving->id);
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        DB::transaction(function () use ($request, $id): void {
            $receiving = FabricReceiving::query()->lockForUpdate()->findOrFail($id);
            $warehouseFabric = WarehouseFabric::query()
                ->where('fabric_receiving_id', $receiving->id)
                ->lockForUpdate()
                ->firstOrFail();

            $activeScanReference = Schema::hasTable('join_fabric_scans')
                ? DB::table('join_fabric_scans')
                    ->where('warehouse_fabric_id', $warehouseFabric->id)
                    ->whereNull('canceled_at')
                    ->when(Schema::hasColumn('join_fabric_scans', 'deleted_at'), fn ($query) => $query->whereNull('deleted_at'))
                    ->exists()
                : false;
            $operationalMovement = $warehouseFabric->movements()
                ->where('type', '!=', WarehouseFabricMovement::TYPE_IN)
                ->exists();
            $qtyIsFull = abs((float) $warehouseFabric->qty_remaining - (float) $warehouseFabric->qty) <= 0.000001;

            if ($activeScanReference || $operationalMovement || ! $qtyIsFull) {
                throw ValidationException::withMessages([
                    'receiving' => 'Receiving tidak dapat dihapus karena roll fabric masih dipakai atau memiliki movement selain penerimaan awal.',
                ]);
            }

            if (Schema::hasTable('join_fabric_scans')) {
                DB::table('join_fabric_scans')
                    ->where('warehouse_fabric_id', $warehouseFabric->id)
                    ->whereNotNull('canceled_at')
                    ->update(['warehouse_fabric_id' => null]);
            }

            WarehouseFabricMovement::query()
                ->where('warehouse_fabric_id', $warehouseFabric->id)
                ->delete();
            $warehouseFabric->delete();
            $receiving->delete();
        });

        return redirect()
            ->route('fabric-receiving.index')
            ->with('success', 'Fabric receiving berhasil diarsipkan.');
    }

    public function export(Request $request): BinaryFileResponse|JsonResponse
    {
        $export = new FabricReceivingExport($this->validatedFilters($request));

        if ($request->boolean('preview')) {
            return response()->json($export->preview());
        }

        return Excel::download($export, 'fabric-receiving.xlsx');
    }

    public function exportPdf(Request $request, PdfReport $pdf): Response
    {
        $filters = $this->validatedFilters($request);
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
                'Total qty' => array_sum(array_column($rows, 10)),
            ],
        ], 'Laporan Fabric Receiving');
    }

    public function label(Request $request, int $id): Response
    {
        $validated = $request->validate([
            'copies' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $receiving = FabricReceiving::query()
            ->with('itemMaster:id_barang,customer,model,fabric_code,fabric,color,foam,ft,foam_width,scrim_code')
            ->findOrFail($id);
        $label = $this->labelData($receiving);

        if ($request->boolean('preview')) {
            return response()->json($label + [
                'url' => route('fabric-receiving.label', $receiving->id),
            ]);
        }

        return Pdf::loadView('pdf.reports.fabric-receiving-label', [
            'labels' => array_fill(0, (int) ($validated['copies'] ?? 1), $label),
        ])->setPaper([0, 0, 283.4646, 141.7323])->stream($receiving->receiving_no.'.pdf');
    }

    public function labelBatches(): JsonResponse
    {
        $batches = $this->labelBatchOptionsQuery()
            ->get(['id', 'receiving_no'])
            ->map(fn (FabricReceivingBatch $batch): array => $this->labelBatchOptionData($batch))
            ->values();

        return response()->json([
            'batches' => $batches,
            'default_receiving_no' => $batches->first()['receiving_no'] ?? null,
        ]);
    }

    public function labelBatchPreview(string $receivingNo): JsonResponse
    {
        $batch = $this->findLabelBatch($receivingNo);
        return response()->json($this->labelBatchPreviewPayload($batch));
    }

    private function labelBatchOptionsQuery(): Builder
    {
        return FabricReceivingBatch::query()
            ->whereHas('receivings')
            ->withCount('receivings')
            ->withSum('receivings', 'qty')
            ->withMax('receivings', 'created_at')
            ->orderByDesc('receivings_max_created_at')
            ->orderByDesc('id');
    }

    private function labelBatchOptionData(FabricReceivingBatch $batch): array
    {
        return [
            'receiving_no' => $batch->receiving_no,
            'item_count' => (int) $batch->receivings_count,
            'total_qty' => (float) $batch->receivings_sum_qty,
            'label' => $batch->receiving_no.' ('.$batch->receivings_count.' item, '
                .number_format((float) $batch->receivings_sum_qty, 2, '.', ',').' mtr)',
        ];
    }

    private function labelBatchPreviewPayload(FabricReceivingBatch $batch): array
    {
        $receivings = $batch->receivings()
            ->with('itemMaster:id_barang,fabric,color')
            ->orderBy('id')
            ->get();
        $items = $receivings
            ->map(fn (FabricReceiving $receiving): array => $this->labelPreviewData($receiving))
            ->values();

        return [
            'receiving_no' => $batch->receiving_no,
            'item_count' => $items->count(),
            'total_qty' => (float) $receivings->sum(fn (FabricReceiving $receiving): float => (float) $receiving->qty),
            'items' => $items,
            'print_url' => route('fabric-receiving.label-batch-print', $batch->receiving_no),
        ];
    }

    public function labelBatchPrint(string $receivingNo): Response
    {
        $batch = $this->findLabelBatch($receivingNo);
        $labels = $batch->receivings()
            ->with('itemMaster:id_barang,customer,model,fabric_code,fabric,color,foam,ft,foam_width,scrim_code')
            ->orderBy('id')
            ->get()
            ->map(fn (FabricReceiving $receiving): array => $this->labelData($receiving))
            ->all();

        return Pdf::loadView('pdf.reports.fabric-receiving-label', [
            'labels' => $labels,
        ])->setPaper([0, 0, 283.4646, 141.7323])->stream($batch->receiving_no.'-labels.pdf');
    }

    private function validatedReceiving(Request $request): array
    {
        $textFields = [
            'fabric_status',
            'item_id',
            'fabric_code',
            'fabric',
            'color',
            'lot_production',
            'roll_no',
            'trial_id',
            'trial_customer',
            'trial_model',
            'trial_fabric_name',
            'trial_color',
            'trial_foam_type',
            'trial_ft',
            'trial_size_foam',
            'trial_scrim',
        ];

        foreach ($textFields as $field) {
            $value = $request->input($field);
            if (is_string($value)) {
                if (str_contains($value, '|') || preg_match('/[\r\n]/', $value) === 1) {
                    throw ValidationException::withMessages([
                        $field => 'Karakter | tidak diperbolehkan karena dipakai sebagai pemisah QR',
                    ]);
                }
                $request->merge([$field => trim($value)]);
            }
        }

        $qty = $request->input('qty');
        if (is_string($qty) && preg_match('/^\d+(?:[,.]\d{1,2})?$/', trim($qty)) === 1) {
            $request->merge(['qty' => str_replace(',', '.', trim($qty))]);
        }

        $status = $request->input('fabric_status');
        $rules = [
            'fabric_status' => ['required', Rule::in(['plan', 'common', 'trial'])],
            'lot_production' => ['required', 'string', 'max:255'],
            'roll_no' => ['nullable', 'string', 'max:50'],
            'qty' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ];

        if ($status === 'plan') {
            $rules['item_id'] = ['required', 'string', 'max:255', Rule::exists('item_masters', 'id_barang')];
        } elseif ($status === 'common') {
            $rules['fabric_code'] = ['required', 'string', 'max:255', Rule::exists('item_masters', 'fabric_code')];
            $rules['fabric'] = ['required', 'string', 'max:255'];
            $rules['color'] = ['required', 'string', 'max:255'];
        } elseif ($status === 'trial') {
            foreach ([
                'trial_id',
                'trial_customer',
                'trial_model',
                'trial_fabric_name',
                'trial_color',
                'trial_foam_type',
                'trial_ft',
                'trial_size_foam',
                'trial_scrim',
            ] as $field) {
                $rules[$field] = ['required', 'string', 'max:255'];
            }
        }

        $validated = $request->validate($rules, [
            'fabric_code.exists' => 'Fabric code tidak ditemukan di Item Master.',
            'item_id.exists' => 'Item tidak ditemukan di Item Master.',
        ]);

        $item = null;
        if ($status === 'plan') {
            $item = ItemMaster::query()->findOrFail($validated['item_id']);
        } elseif ($status === 'common') {
            $item = ItemMaster::query()
                ->where('fabric_code', $validated['fabric_code'])
                ->where('fabric', $validated['fabric'])
                ->where('color', $validated['color'])
                ->first();

            if ($item === null) {
                throw ValidationException::withMessages([
                    'fabric_code' => 'Pilih Fabric Code, Fabric, dan Color yang sama dari Item Master.',
                ]);
            }
        }

        $itemFields = $item === null ? [] : [
            'id_barang' => $item->id_barang,
            'customer' => $item->customer,
            'model' => $item->model,
            'fabric_code' => $item->fabric_code,
            'fabric' => $item->fabric,
            'color' => $item->color,
            'foam' => $item->foam,
            'ft' => $item->ft,
            'foam_width' => $item->foam_width,
            'scrim_code' => $item->scrim_code,
        ];
        foreach ($itemFields as $field => $value) {
            if (is_string($value) && (str_contains($value, '|') || preg_match('/[\r\n]/', $value) === 1)) {
                throw ValidationException::withMessages([
                    'item_id' => 'Item Master berisi karakter | atau baris baru yang tidak dapat dipakai pada QR.',
                ]);
            }
        }

        $trialFields = [
            'trial_id',
            'trial_customer',
            'trial_model',
            'trial_fabric_name',
            'trial_color',
            'trial_foam_type',
            'trial_ft',
            'trial_size_foam',
            'trial_scrim',
        ];
        $data = [
            'fabric_status' => $status,
            'item_id' => $status === 'plan' ? (string) $item->id_barang : null,
            'trial_id' => $status === 'trial' ? $validated['trial_id'] : null,
            'trial_customer' => $status === 'trial' ? $validated['trial_customer'] : null,
            'trial_model' => $status === 'trial' ? $validated['trial_model'] : null,
            'trial_fabric_name' => $status === 'trial' ? $validated['trial_fabric_name'] : null,
            'trial_color' => $status === 'trial' ? $validated['trial_color'] : null,
            'trial_foam_type' => $status === 'trial' ? $validated['trial_foam_type'] : null,
            'trial_ft' => $status === 'trial' ? $validated['trial_ft'] : null,
            'trial_size_foam' => $status === 'trial' ? $validated['trial_size_foam'] : null,
            'trial_scrim' => $status === 'trial' ? $validated['trial_scrim'] : null,
            'fabric_code' => $status === 'trial' ? $validated['trial_id'] : $item->fabric_code,
            'fabric' => $status === 'trial' ? $validated['trial_fabric_name'] : $item->fabric,
            'color' => $status === 'trial' ? $validated['trial_color'] : $item->color,
            'lot_production' => $validated['lot_production'],
            'roll_no' => $validated['roll_no'] ?? null,
            'qty' => $validated['qty'],
        ];

        if ($status !== 'trial') {
            foreach ($trialFields as $field) {
                $data[$field] = null;
            }
        }

        return $data;
    }

    private function validatedFilters(Request $request): array
    {
        $startDate = $request->input('start_date');
        if ($startDate === null && is_string($request->input('start')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->input('start'))) {
            $startDate = $request->input('start');
        }
        $endDate = $request->input('end_date');
        if ($endDate === null && is_string($request->input('end')) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->input('end'))) {
            $endDate = $request->input('end');
        }
        $validated = Validator::make([
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => $request->input('status'),
        ], [
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'status' => ['nullable', Rule::in(['plan', 'common', 'trial'])],
        ])->validate();

        return array_filter([
            'start_date' => $validated['start_date'] ?? null,
            'end_date' => $validated['end_date'] ?? null,
            'status' => $validated['status'] ?? null,
        ], static fn (?string $value): bool => $value !== null);
    }

    private function labelData(FabricReceiving $receiving): array
    {
        $item = $receiving->itemMaster;
        $status = $receiving->fabric_status;
        $data = match ($status) {
            'plan' => [
                'title' => trim($receiving->item_id.' | '.($item?->customer ?? '')),
                'lines' => [
                    $this->formatFabricAndColor(
                        $item?->fabric ?? $receiving->fabric,
                        $item?->color ?? $receiving->color,
                    ),
                    trim(($item?->foam ?? '').' '.($item?->ft ?? '').'T '.($item?->scrim_code ?? '')),
                    'Lot No: '.$receiving->lot_production,
                    'Qty: '.$this->formatQuantity($receiving->qty).' mtr',
                ],
            ],
            'common' => [
                'title' => $this->formatFabricAndColor($receiving->fabric, $receiving->color),
                'lines' => [
                    'Lot No: '.$receiving->lot_production,
                    'Qty: '.$this->formatQuantity($receiving->qty).' mtr',
                ],
            ],
            'trial' => [
                'title' => 'TRIAL | '.$receiving->trial_customer,
                'lines' => [
                    $receiving->trial_model,
                    $this->formatFabricAndColor($receiving->trial_fabric_name, $receiving->trial_color),
                    trim($receiving->trial_foam_type.' '.$receiving->trial_ft.'T '.$receiving->trial_size_foam.' '.$receiving->trial_scrim),
                    'Lot No: '.$receiving->lot_production,
                    'Qty: '.$this->formatQuantity($receiving->qty).' mtr',
                ],
            ],
            default => throw new \LogicException('Unsupported Fabric Receiving status.'),
        };

        $payload = FabricReceivingQrPayload::build($receiving->toArray());

        return [
            'receiving_no' => $receiving->receiving_no,
            'title' => $data['title'],
            'title_font_size' => $this->fittingLabelFontSize($data['title'], 12, 27),
            'lines' => $data['lines'],
            'line_font_sizes' => array_map(
                fn (string $line): float => $this->fittingLabelFontSize($line, 9, 36),
                $data['lines'],
            ),
            'qr_payload' => $payload,
            'qr_code' => FabricReceivingQrCode::dataUri($payload),
        ];
    }

    private function findLabelBatch(string $receivingNo): FabricReceivingBatch
    {
        return FabricReceivingBatch::query()
            ->where('receiving_no', $receivingNo)
            ->whereHas('receivings')
            ->firstOrFail();
    }

    private function labelPreviewData(FabricReceiving $receiving): array
    {
        $item = $receiving->itemMaster;
        $status = $receiving->fabric_status;

        return [
            'type' => match ($status) {
                'plan' => 'Allocated',
                'trial' => 'Trial',
                default => 'Common',
            },
            'item_code' => match ($status) {
                'plan' => $receiving->item_id,
                'trial' => $receiving->trial_id ?: 'TRIAL',
                default => '-',
            },
            'fabric' => match ($status) {
                'plan' => $item?->fabric ?? $receiving->fabric,
                'trial' => $receiving->trial_fabric_name,
                default => $receiving->fabric,
            },
            'color' => match ($status) {
                'plan' => $item?->color ?? $receiving->color,
                'trial' => $receiving->trial_color,
                default => $receiving->color,
            },
            'lot_no' => $receiving->lot_production,
            'qty' => number_format((float) $receiving->qty, 2, '.', ''),
        ];
    }

    private function formatFabricAndColor(?string $fabric, ?string $color): string
    {
        $fabric = trim((string) $fabric);
        $color = trim((string) $color);
        $normalizedFabric = mb_strtolower($fabric);
        $normalizedColor = mb_strtolower($color);

        if ($color === '' || $normalizedFabric === $normalizedColor || str_ends_with($normalizedFabric, ' '.$normalizedColor)) {
            return $fabric;
        }

        return trim($fabric.' '.$color);
    }

    private function fittingLabelFontSize(string $text, float $baseFontSize, int $charactersPerLine): float
    {
        $estimatedLines = max(1, (int) ceil(mb_strlen($text) / $charactersPerLine));

        return max(5.5, round($baseFontSize * min(1, 2 / $estimatedLines), 1));
    }

    private function formatQuantity(string|int|float $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 2, '.', ''), '0'), '.');
    }

    private function sameQuantity(string|int|float $left, string|int|float $right): bool
    {
        return number_format((float) $left, 2, '.', '') === number_format((float) $right, 2, '.', '');
    }

    private function mapDataTableRow(FabricReceiving $receiving, bool $canEdit, bool $canDelete): array
    {
        $status = match ($receiving->fabric_status) {
            'plan' => '<span class="inline-flex rounded-full bg-blue-50 px-2.5 py-1 text-xs font-medium text-blue-700 dark:bg-blue-500/15 dark:text-blue-300">Allocated</span>',
            'trial' => '<span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-xs font-medium text-amber-700 dark:bg-amber-500/15 dark:text-amber-300">Trial</span>',
            default => '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:bg-gray-700 dark:text-gray-200">Common</span>',
        };
        $actions = '<button type="button" data-label-trigger data-label-url="'.e(route('fabric-receiving.label', $receiving->id)).'"'
            .' aria-label="Cetak label '.e($receiving->receiving_no).'" title="Cetak label"'
            .' class="mr-1 inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-brand-500 text-white transition hover:bg-brand-600">'
            .'<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" aria-hidden="true">'
            .'<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3z" stroke="currentColor" stroke-width="1.7" />'
            .'<path d="M5 5h3v3H5zM16 5h3v3h-3zM5 16h3v3H5zM14 14h3v3h-3zM19 14h2v2h-2zM14 19h2v2h-2zM18 18h3v3h-3z" fill="currentColor" />'
            .'</svg></button>';

        if ($canEdit) {
            $payload = json_encode(
                array_merge($receiving->toArray(), ['item_master' => $receiving->itemMaster?->toArray()]),
                JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP,
            );
            $actions .= '<button type="button" data-datatable-edit-event="open-update-fabric-receiving"'
                .' data-datatable-edit-payload="'.e($payload).'"'
                .' aria-label="Edit receiving '.e($receiving->receiving_no).'" title="Edit"'
                .' class="mr-1 inline-flex h-9 w-9 items-center justify-center rounded-lg bg-warning-500 text-white transition hover:bg-warning-600">'
                .'<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m14 5 5 5M4 20l4-.8L19 8a2.1 2.1 0 0 0-3-3L5 16l-1 4Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" /></svg>'
                .'</button>';
        }

        if ($canDelete) {
            $actions .= '<form action="'.e(route('fabric-receiving.destroy', $receiving->id)).'" method="POST" class="inline-block">'
                .'<input type="hidden" name="_token" value="'.e(csrf_token()).'">'
                .'<input type="hidden" name="_method" value="DELETE">'
                .'<button type="submit" aria-label="Hapus receiving '.e($receiving->receiving_no).'" title="Hapus"'
                .' class="inline-flex h-9 w-9 items-center justify-center rounded-lg bg-error-500 text-white transition hover:bg-error-600">'
                .'<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" /></svg>'
                .'</button></form>';
        }

        return [
            'number' => '',
            'receiving_no' => e($receiving->receiving_no),
            'received_at' => e($receiving->created_at->timezone('Asia/Jakarta')->format('d-m-Y H:i')),
            'fabric_status' => $status,
            'item' => e($receiving->fabric_status === 'plan' ? (string) $receiving->item_id : '-'),
            'fabric_code' => e($receiving->fabric_code ?? '-'),
            'fabric' => e($receiving->fabric ?? '-'),
            'color' => e($receiving->color ?? '-'),
            'lot_production' => e($receiving->lot_production ?? '-'),
            'roll_no' => e($receiving->roll_no ?? '-'),
            'qty' => e(rtrim(rtrim(number_format((float) $receiving->qty, 2, ',', '.'), '0'), ',')),
            'pic' => e($receiving->createdBy?->name ?? '-'),
            'actions' => $actions,
        ];
    }
}
