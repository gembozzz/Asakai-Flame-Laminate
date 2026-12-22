<?php

namespace App\Http\Controllers;

use App\Exports\SchProdExport;
use App\Exports\SchProdScheduleImportTemplateExport;
use App\Http\Requests\SchProdScheduleRequest;
use App\Models\ItemMaster;
use App\Models\SchJoinWip;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Services\SchJoinWipSyncService;
use App\Services\SchProdDisplayService;
use App\Services\SchProdPrintFormatter;
use App\Services\SchProdHistoryService;
use App\Services\ScheduleModeSettingService;
use App\Services\SchProdCarryoverService;
use App\Services\SchProdRevisionHistoryService;
use App\Services\SchProdScheduleService;
use App\Services\SchProdTimeCalculator;
use App\Services\JoinFabricUrgentScheduleService;
use App\Services\ItemMasterColumnFilter;
use App\Support\PdfReport;
use App\Support\ScheduleCode;
use App\Support\ScheduleQrCode;
use App\Support\SchProdSliceType;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Yajra\DataTables\Facades\DataTables;

class SchProdController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'search' => ['nullable', 'string', 'max:255'],
            'show_archived' => ['nullable', 'boolean'],
        ]);
        $filters = $request->only(['start_date', 'end_date', 'search', 'show_archived']);
        $showArchived = $request->boolean('show_archived');
        $headers = $this->scheduleListHeadersQuery($showArchived)
            ->with([
                'creator',
                'urgentLogs.user',
                'items' => fn ($query) => $query
                    ->with(['joinWip', 'segments', 'slices.segments', 'urgentCreator'])
                    ->orderBy('start_time')
                    ->orderBy('no_urut'),
            ])
            ->when($filters['start_date'] ?? null, fn ($query, $date) => $query->whereDate('schedule_date', '>=', $date))
            ->when($filters['end_date'] ?? null, fn ($query, $date) => $query->whereDate('schedule_date', '<=', $date))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('shift', 'like', '%'.$search.'%')
                    ->orWhere('prod_id', 'like', '%'.$search.'%')
                    ->orWhereHas('items', fn ($items) => $items
                        ->where('wip_code', 'like', '%'.$search.'%')
                        ->orWhere('foam_code', 'like', '%'.$search.'%')
                        ->orWhere('customer', 'like', '%'.$search.'%')
                        ->orWhere('model', 'like', '%'.$search.'%'));
            }))
            ->orderByDesc('schedule_date')
            ->orderBy('shift')
            ->paginate(10)
            ->withQueryString();

        $stockRows = SchJoinWip::query()
            ->whereIn('sch_prod_id', $this->latestProductionRowsQuery()->select('sch_prods.id'))
            ->get();
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($stockRows);
        app(SchProdDisplayService::class)->prepare($headers->getCollection());
        $revisionHistory = app(SchProdRevisionHistoryService::class);
        $scheduleService = app(SchProdScheduleService::class);
        $headers->getCollection()->each(function (SchProdHeader $header) use ($revisionHistory, $scheduleService): void {
            $header->setAttribute('revision_history', $revisionHistory->forHeader($header));
            $header->setAttribute(
                'pending_urgent_count',
                $header->items()->where('is_pending_urgent', true)->count(),
            );
            $header->setAttribute(
                'can_permanently_delete',
                $header->archived_at !== null && $scheduleService->canPermanentlyDeleteSchedule($header),
            );
            $header->setAttribute(
                'permanent_delete_block_reason',
                $header->archived_at !== null
                    ? $scheduleService->permanentDeleteBlockReason($header)
                    : null,
            );
        });

        return view('sch-prod.index', compact('headers', 'filters', 'stockIndicators'));
    }

    public function revisionSnapshot(string $prodId)
    {
        $header = SchProdHeader::query()
            ->where('prod_id', $prodId)
            ->firstOrFail();
        $rows = $this->revisionSnapshotRows($header);
        $previousHeader = SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim($header->shift))])
            ->where('id', '<', $header->getKey())
            ->orderByDesc('id')
            ->first();

        return response()->json([
            'schedule' => [
                'prod_id' => $header->prod_id,
                'revision' => (int) $header->revisi,
                'schedule_date' => $header->schedule_date->translatedFormat('d F Y'),
                'shift' => $header->shift,
                'created_at' => $header->created_at?->format('d/m/Y H:i'),
                'reason' => $header->revision_reason,
            ],
            'rows' => $rows,
            'changes' => $previousHeader
                ? $this->compareRevisionRows($this->revisionSnapshotRows($previousHeader), $rows)
                : null,
        ]);
    }

    private function revisionSnapshotRows(SchProdHeader $header): array
    {
        return $header->items()
            ->orderByRaw('CASE WHEN start_time IS NULL THEN 1 ELSE 0 END')
            ->orderBy('start_time')
            ->orderBy('no_urut')
            ->orderBy('continuation_index')
            ->get()
            ->map(fn (SchProd $item): array => [
                'row_type' => $item->row_type,
                'row_key' => $item->row_type === 'break'
                    ? 'break-'.substr((string) $item->start_time, 0, 5).'-'
                        .substr((string) $item->finish_time, 0, 5).'-'.$item->break_label
                    : ($item->product_uid ?: 'row-'.$item->getKey()).'-'.$item->continuation_index,
                'no_urut' => $item->no_urut,
                'start_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : null,
                'finish_time' => $item->finish_time ? substr((string) $item->finish_time, 0, 5) : null,
                'production_type' => $item->production_type ?: 'regular',
                'break_label' => $item->break_label,
                'id_barang' => $item->production_type === 'trial' ? 'TRIAL' : $item->id_barang,
                'no_setting' => $item->no_setting,
                'customer' => $item->customer,
                'model' => $item->model,
                'fabric_code' => $item->fabric_code,
                'fabric' => $item->fabric,
                'color' => $item->color,
                'ft' => $item->ft,
                'foam' => $item->foam,
                'size_foam' => $item->size_foam,
                'tricot' => $item->tricot,
                'wip_code' => $item->wip_code,
                'foam_code' => $item->foam_code,
                'foam_alt' => $item->foam_alt,
                'scrim_code' => $item->scrim_code,
                'qty_roll' => $item->qty_roll,
                'speed' => $item->speed,
                'meter' => $item->meter,
                'roll' => $item->roll,
                'actual_meter' => $item->actual_meter,
                'actual_roll' => $item->actual_roll,
                'preparation_menit' => (int) $item->preparation_menit,
                'duration_minutes' => $item->duration_minutes,
                'remark' => $item->remark,
            ])
            ->all();
    }

    private function compareRevisionRows(array $previousRows, array $currentRows): array
    {
        $previous = collect($previousRows)->keyBy('row_key');
        $current = collect($currentRows)->keyBy('row_key');
        $changes = [];

        foreach ($current as $key => $row) {
            $oldRow = $previous->get($key);
            if ($oldRow === null) {
                $changes[] = ['type' => 'added', 'row' => $row];
                continue;
            }

            $changedFields = [];
            foreach ([
                'start_time', 'finish_time', 'production_type', 'id_barang', 'no_setting',
                'customer', 'model', 'fabric_code', 'fabric', 'color', 'ft', 'foam', 'size_foam',
                'tricot', 'wip_code', 'foam_code', 'foam_alt', 'scrim_code',
                'qty_roll', 'speed', 'meter', 'roll', 'preparation_menit',
                'duration_minutes', 'remark',
            ] as $field) {
                if ((string) ($oldRow[$field] ?? '') !== (string) ($row[$field] ?? '')) {
                    $changedFields[] = [
                        'field' => $field,
                        'from' => $oldRow[$field] ?? null,
                        'to' => $row[$field] ?? null,
                    ];
                }
            }
            if ($changedFields !== []) {
                $changes[] = ['type' => 'updated', 'row' => $row, 'fields' => $changedFields];
            }
        }

        foreach ($previous as $key => $row) {
            if (! $current->has($key)) {
                $changes[] = ['type' => 'removed', 'row' => $row];
            }
        }

        return $changes;
    }

    public function create(
        SchProdPrintFormatter $printFormatter,
        ScheduleModeSettingService $scheduleModeSetting,
    )
    {
        $initialItems = old('items', []);
        if (is_array($initialItems) && $initialItems !== []) {
            $validItems = collect($initialItems)->filter(fn ($item): bool => is_array($item));
            $itemMasters = ItemMaster::query()
                ->whereIn('id_barang', $validItems->pluck('id_barang')->filter()->unique())
                ->get(['id_barang', 'foam_code', 'foam_width', 'backing', 'scrim_width', 'tricot_label'])
                ->keyBy(fn (ItemMaster $item): string => (string) $item->id_barang);
            $foamCodes = $validItems
                ->map(fn (array $item): ?string => ($item['foam_code'] ?? null) ?: $itemMasters
                    ->get((string) ($item['id_barang'] ?? ''))?->foam_code)
                ->filter()
                ->unique()
                ->values();
            $foamRolls = $printFormatter->latestWarehouseFoamRolls($foamCodes);

            foreach ($initialItems as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }
                if (($item['production_type'] ?? 'regular') === 'trial') {
                    $initialItems[$index]['size_foam_display'] = (string) ($item['size_foam'] ?? '');
                    $initialItems[$index]['tricot_display'] = $printFormatter->formatTricot(
                        null,
                        $item['tricot'] ?? null,
                        true,
                    );

                    continue;
                }

                $master = $itemMasters->get((string) ($item['id_barang'] ?? ''));
                $foamCode = ($item['foam_code'] ?? null) ?: $master?->foam_code;
                $warehouseSize = $foamCode ? $foamRolls->get($foamCode)?->size_foam : null;
                $sizeFoamDisplay = $printFormatter->sizeFoam(
                    $warehouseSize,
                    $foamCode,
                    $master?->foam_width ?? $item['size_foam'] ?? null,
                );
                $initialItems[$index]['size_foam_display'] = $sizeFoamDisplay !== ''
                    ? $sizeFoamDisplay
                    : (string) ($item['size_foam'] ?? '');
                $initialItems[$index]['tricot_display'] = $printFormatter->formatTricot(
                    $master,
                    $item['tricot'] ?? null,
                );
            }
        }

        $scheduleConfiguration = config('sch_prod');
        $scheduleConfiguration['mode'] = $scheduleModeSetting->getMode();

        return view('sch-prod.form', [
            'initialItems' => $initialItems,
            'scheduleConfiguration' => $scheduleConfiguration,
            'isRevision' => false,
        ]);
    }

    public function store(SchProdScheduleRequest $request, SchProdScheduleService $service)
    {
        $validated = $request->validated();
        $header = $service->create($validated, $request->user()?->id);
        return redirect()->route('sch-prod')->with('success', 'Schedule produksi '.$header->prod_id.' berhasil dibuat.');
    }

    public function stockImpactPreview(
        Request $request,
        SchJoinWipStockAvailabilityService $availabilityService,
    ) {
        $validated = $request->validate([
            'source_prod_id' => ['nullable', 'string', 'max:100'],
            'schedule_date' => ['nullable', 'date'],
            'shift' => ['nullable', 'string', 'max:100'],
            'previous_rows' => ['required', 'array'],
            'previous_rows.*.key' => ['required', 'string', 'max:100', 'distinct'],
            'previous_rows.*.product_uid' => ['nullable', 'uuid'],
            'previous_rows.*.production_type' => ['required', 'in:regular,trial'],
            'previous_rows.*.wip_code' => ['nullable', 'string', 'max:255'],
            'previous_rows.*.meter' => ['nullable', 'numeric', 'min:0'],
            'rows' => ['required', 'array'],
            'rows.*.key' => ['required', 'string', 'max:100', 'distinct'],
            'rows.*.product_uid' => ['nullable', 'uuid'],
            'rows.*.production_type' => ['required', 'in:regular,trial'],
            'rows.*.wip_code' => ['nullable', 'string', 'max:255'],
            'rows.*.meter' => ['nullable', 'numeric', 'min:0'],
        ]);
        if (collect($validated['previous_rows'])->pluck('key')->all() === collect($validated['rows'])->pluck('key')->all()) {
            return response()->json(['impacts' => []]);
        }

        if (filled($validated['source_prod_id'] ?? null)
            && $request->user()
            && ! $request->user()->can('sch-prod.edit')) {
            abort(403);
        }

        $sourceHeader = filled($validated['source_prod_id'] ?? null)
            ? $this->scheduleListHeadersQuery(false)->where('prod_id', $validated['source_prod_id'])->firstOrFail()
            : null;
        $scheduleDate = $sourceHeader?->schedule_date->toDateString() ?? ($validated['schedule_date'] ?? null);
        $shift = $sourceHeader?->shift ?? ($validated['shift'] ?? null);
        if (! $scheduleDate || ! $shift) {
            return response()->json(['impacts' => []]);
        }

        $otherRows = $sourceHeader
            ? SchJoinWip::query()
                ->whereIn('sch_prod_id', $this->latestProductionRowsQuery()
                    ->where('sch_prods.schprod_id', '!=', $sourceHeader->prod_id)
                    ->select('sch_prods.id'))
                ->get()
            : SchJoinWip::query()
                ->whereIn('sch_prod_id', $this->latestProductionRowsQuery()
                    ->whereNotIn('sch_prods.schprod_id', SchProdHeader::query()
                        ->whereDate('schedule_date', $scheduleDate)
                        ->where('shift', $shift)
                        ->select('prod_id'))
                    ->select('sch_prods.id'))
                ->get();
        $before = $this->makeStockPreviewRows($validated['previous_rows'], $scheduleDate, $shift, 'before');
        $after = $this->makeStockPreviewRows($validated['rows'], $scheduleDate, $shift, 'after');
        $beforeRows = $otherRows->map(fn (SchJoinWip $row): SchJoinWip => clone $row)->concat($before['rows']);
        $afterRows = $otherRows->map(fn (SchJoinWip $row): SchJoinWip => clone $row)->concat($after['rows']);
        $beforeIndicators = $availabilityService->calculate($beforeRows);
        $afterIndicators = $availabilityService->calculate($afterRows);
        $impacts = [];

        $beforeItems = collect($validated['previous_rows'])->keyBy('key');
        $afterItems = collect($validated['rows'])->keyBy('key');
        foreach ($afterItems as $key => $item) {
            $beforeRowId = $before['ids'][$key] ?? null;
            $afterRowId = $after['ids'][$key] ?? null;
            $beforeIndicator = $beforeRowId === null ? null : ($beforeIndicators[$beforeRowId] ?? null);
            $afterIndicator = $afterRowId === null ? null : ($afterIndicators[$afterRowId] ?? null);
            if (! isset($beforeItems[$key]) || ! $beforeIndicator || ! $afterIndicator
                || $beforeIndicator['state'] === $afterIndicator['state']
                    && $beforeIndicator['balance'] === $afterIndicator['balance']) {
                continue;
            }

            $impacts[] = [
                'row' => $beforeItems->keys()->search($key) + 1,
                'new_row' => $afterItems->keys()->search($key) + 1,
                'wip_code' => $item['wip_code'] ?: '-',
                'before' => $this->stockBalanceLabel($beforeIndicator),
                'after' => $this->stockBalanceLabel($afterIndicator),
            ];
        }

        return response()->json(['impacts' => $impacts]);
    }

    public function carryoverPreview(
        Request $request,
        SchProdCarryoverService $carryoverService,
        SchProdPrintFormatter $printFormatter,
    )
    {
        $validated = $request->validate([
            'source_prod_id' => ['required', 'string', 'max:100'],
        ]);
        if (! $request->user()?->can('sch-prod.edit')) {
            abort(403);
        }

        $destination = $this->scheduleListHeadersQuery(false)
            ->where('prod_id', $validated['source_prod_id'])
            ->firstOrFail();
        $preview = $carryoverService->preview($destination);
        $itemIds = collect($preview['items'])
            ->pluck('id_barang')
            ->filter()
            ->unique()
            ->values();
        $itemMasters = $itemIds->isEmpty()
            ? collect()
            : ItemMaster::query()
                ->whereIn('id_barang', $itemIds)
                ->get(['id_barang', 'foam_code', 'foam_width', 'backing', 'scrim_width', 'tricot_label'])
                ->keyBy(fn (ItemMaster $item): string => (string) $item->id_barang);
        $foamCodes = collect($preview['items'])
            ->map(fn (array $item): ?string => $item['foam_code'] ?: $itemMasters
                ->get((string) $item['id_barang'])?->foam_code)
            ->filter()
            ->unique()
            ->values();
        $foamRolls = $printFormatter->latestWarehouseFoamRolls($foamCodes);
        foreach ($preview['items'] as &$item) {
            $master = $itemMasters->get((string) $item['id_barang']);
            $foamCode = $item['foam_code'] ?: $master?->foam_code;
            $warehouseSize = $foamCode ? $foamRolls->get($foamCode)?->size_foam : null;
            $sizeFoamDisplay = $printFormatter->sizeFoam($warehouseSize, $foamCode, $master?->foam_width);
            $item['size_foam_display'] = $sizeFoamDisplay !== ''
                ? $sizeFoamDisplay
                : (string) ($item['size_foam'] ?? '');
            $item['tricot_display'] = $printFormatter->formatTricot(
                $master,
                $item['tricot'] ?? null,
                ($item['production_type'] ?? 'regular') === 'trial',
            );
        }
        unset($item);

        return response()->json($preview);
    }

    public function edit(
        Request $request,
        SchJoinWipSyncService $joinWipSync,
        SchProdHistoryService $historyService,
        SchProdTimeCalculator $timeCalculator,
        SchProdPrintFormatter $printFormatter,
    )
    {
        $row = SchProd::query()->with([
            'header.products' => fn ($query) => $query->with(['joinWip', 'segments', 'slices'])->orderBy('no_urut'),
        ])
            ->findOrFail($request->route('schProd'));
        $header = $row->header;
        $sourceProducts = $header->products
            ->groupBy(fn (SchProd $item): string => (string) ($item->product_uid ?: 'row-'.$item->getKey()));
        $itemIds = $sourceProducts
            ->flatMap(fn ($rows) => $rows->pluck('id_barang'))
            ->filter(fn ($id): bool => filled($id))
            ->unique()
            ->values();
        $itemMasters = $itemIds->isEmpty()
            ? collect()
            : ItemMaster::query()
                ->whereIn('id_barang', $itemIds)
                ->get(['id_barang', 'foam_code', 'foam_width', 'backing', 'scrim_width', 'tricot_label'])
                ->keyBy(fn (ItemMaster $item): string => (string) $item->id_barang);
        $foamCodes = $sourceProducts->map(function ($rows) use ($itemMasters): ?string {
            $item = $rows->first();

            return $item->foam_code ?: $itemMasters->get((string) $item->id_barang)?->foam_code;
        })->filter()->unique()->values();
        $foamRolls = $printFormatter->latestWarehouseFoamRolls($foamCodes);
        $initialItems = $sourceProducts->map(function ($rows) use (
            $joinWipSync,
            $historyService,
            $itemMasters,
            $foamRolls,
            $printFormatter,
        ): array {
            /** @var SchProd $item */
            $item = $rows->first();
            $master = $itemMasters->get((string) $item->id_barang);
            $foamCode = $item->foam_code ?: $master?->foam_code;
            $warehouseSize = $foamCode ? $foamRolls->get($foamCode)?->size_foam : null;
            $sizeFoamDisplay = $item->production_type === 'trial'
                ? (string) ($item->size_foam ?? '')
                : $printFormatter->sizeFoam($warehouseSize, $foamCode, $master?->foam_width);
            $tricotDisplay = $printFormatter->formatTricot(
                $master,
                $item->tricot,
                $item->production_type === 'trial',
            );
            $history = $historyService->summary($item);
            $urgentSlice = $rows->flatMap(fn (SchProd $product): \Illuminate\Support\Collection => $product->slices)
                ->first(fn ($slice): bool => $slice->slice_type === SchProdSliceType::URGENT);
            $preparationTotal = $rows->sum('preparation_menit');
            $processTotal = $item->duration_minutes !== null
                ? max(0, $item->duration_minutes - $preparationTotal)
                : $rows->flatMap(fn (SchProd $product): \Illuminate\Support\Collection => $product->segments)
                    ->sum('process_minutes');
            return [
            'production_type' => $item->production_type ?: 'regular',
            'id_barang' => $item->id_barang,
            'start_time' => $item->start_time ? substr((string) $item->start_time, 0, 5) : '',
            'finish_time' => $item->finish_time ? substr((string) $item->finish_time, 0, 5) : '',
            'no_setting' => $item->no_setting,
            'customer' => $item->customer,
            'model' => $item->model,
            'fabric_code' => $item->fabric_code,
            'fabric' => $item->fabric,
            'color' => $item->color,
            'ft' => $item->ft,
            'foam' => $item->foam,
            'size_foam' => $item->size_foam,
            'size_foam_display' => $sizeFoamDisplay !== '' ? $sizeFoamDisplay : (string) ($item->size_foam ?? ''),
            'tricot' => $item->tricot,
            'tricot_display' => $tricotDisplay,
            'wip_code' => $item->wip_code,
            'foam_code' => $item->foam_code,
            'foam_alt' => $item->foam_alt,
            'scrim_code' => $item->scrim_code,
            'qty_roll' => $item->qty_roll,
            'speed' => $item->speed,
            'preparation_menit' => $preparationTotal,
            'process_minutes' => $processTotal,
            'preparation_segments' => $rows
                ->flatMap(fn (SchProd $product): \Illuminate\Support\Collection => $product->segments)
                ->sortBy('seq')
                ->map(fn ($segment): int => (int) $segment->preparation_minutes)
                ->values()
                ->all(),
            'meter' => $rows->sum('meter'),
            'roll' => $rows->sum('roll'),
            'duration_minutes' => $item->duration_minutes,
            'total_meter' => $rows->sum('meter'),
            'total_roll' => $rows->sum('roll'),
            'product_group' => (string) $item->getKey(),
            'product_uid' => $item->product_uid,
            'source_product_uid' => $item->source_product_uid,
            'carryover_source_prod_id' => $item->carryover_source_prod_id,
            'carryover_source_product_uid' => $item->carryover_source_product_uid,
            'carryover_source_planned_roll' => $item->carryover_source_planned_roll,
            'carryover_source_actual_roll' => $item->carryover_source_actual_roll,
            'carryover_source_planned_meter' => $item->carryover_source_planned_meter,
            'carryover_source_actual_meter' => $item->carryover_source_actual_meter,
            'carryover_meter_estimated' => (bool) $item->carryover_meter_estimated,
            'remark' => $item->remark,
            'base_no_urut' => $rows->flatMap(fn (SchProd $product): \Illuminate\Support\Collection => $product->slices)
                ->first(fn ($slice): bool => $slice->slice_type === SchProdSliceType::REGULAR)
                ?->base_no_urut ?? $item->no_urut,
            'is_urgent' => (bool) $item->is_urgent,
            'urgent_note' => $item->urgent_note,
            'anchor_product_uid' => $urgentSlice?->anchor_product_uid,
            'anchor_slot_no' => $urgentSlice?->anchor_slot_no,
            'has_history' => $history['has_history'],
            'history_count' => $history['history_count'],
            'used_meter' => $history['used_meter'],
            'used_roll' => $history['used_roll'],
            'history_original_snapshot' => $historyService->snapshot($item),
            'wip_locked' => $item->joinWip ? $joinWipSync->hasActivity($item->joinWip) : false,
        ];
        })->map(function (array $item): array {
            if (array_sum($item['preparation_segments']) === 0 && $item['preparation_menit'] > 0) {
                $item['preparation_segments'] = [$item['preparation_menit']];
            }

            return $item;
        })->all();
        $initialItems = collect($initialItems)->flatMap(function (array $item) use ($sourceProducts, $timeCalculator): array {
            $sourceUid = (string) ($item['product_uid'] ?? '');
            $sourceRows = $sourceUid !== '' ? $sourceProducts->get($sourceUid) : null;
            $segments = $sourceRows
                ? $sourceRows->flatMap(fn (SchProd $row): \Illuminate\Support\Collection => $row->segments)
                    ->sortBy('seq')
                    ->values()
                : collect();
            if ($segments->count() <= 1 || ! $timeCalculator->hasPauseGapBetweenSegments($segments)) {
                return [$item];
            }

            $chunks = [];
            foreach ($timeCalculator->standaloneSegments($segments) as $index => $segment) {
                $chunk = $item;
                $chunk['start_time'] = substr((string) $segment['start_time'], 0, 5);
                $chunk['finish_time'] = substr((string) $segment['finish_time'], 0, 5);
                $chunk['meter'] = (float) $segment['meter'];
                $chunk['total_meter'] = (float) $segment['meter'];
                $chunk['roll'] = (int) $segment['roll'];
                $chunk['total_roll'] = (int) $segment['roll'];
                $chunk['process_minutes'] = (int) $segment['process_minutes'];
                $chunk['duration_minutes'] = (int) $segment['duration_minutes'];
                $chunk['preparation_menit'] = (int) $segment['preparation_minutes'];
                $chunk['preparation_segments'] = [(int) $segment['preparation_minutes']];
                $chunk['continuation_index'] = 0;
                $chunk['source_product_uid'] = $sourceUid ?: null;
                $chunk['product_uid'] = $index === 0
                    ? $sourceUid
                    : (string) Str::uuid();
                $chunk['product_group'] = $index === 0
                    ? $item['product_group']
                    : $item['product_group'].'-continuation-'.$index;
                if ($index > 0) {
                    foreach ([
                        'carryover_source_prod_id',
                        'carryover_source_product_uid',
                        'carryover_source_planned_roll',
                        'carryover_source_actual_roll',
                        'carryover_source_planned_meter',
                        'carryover_source_actual_meter',
                        'carryover_meter_estimated',
                    ] as $field) {
                        $chunk[$field] = null;
                    }
                }
                $chunks[] = $chunk;
            }

            return $chunks;
        })->values()->all();
        $previousInput = old('items');
        if (is_array($previousInput)) {
            foreach ($previousInput as $index => $values) {
                $source = $sourceProducts->get((string) ($values['product_uid'] ?? ''))?->first();
                if ($source) {
                    $history = $historyService->summary($source);
                    $previousInput[$index]['has_history'] = $history['has_history'];
                    $previousInput[$index]['history_count'] = $history['history_count'];
                    $previousInput[$index]['used_meter'] = $history['used_meter'];
                    $previousInput[$index]['used_roll'] = $history['used_roll'];
                    $previousInput[$index]['history_original_snapshot'] = $historyService->snapshot($source);
                } else {
                    $previousInput[$index]['has_history'] = false;
                    $previousInput[$index]['history_count'] = 0;
                    $previousInput[$index]['used_meter'] = 0;
                    $previousInput[$index]['used_roll'] = 0;
                }
            }
            $initialItems = array_values($previousInput);
            foreach ($initialItems as $index => $item) {
                if (($item['production_type'] ?? 'regular') === 'trial') {
                    $initialItems[$index]['size_foam_display'] = (string) ($item['size_foam'] ?? '');
                    $initialItems[$index]['tricot_display'] = $printFormatter->formatTricot(
                        null,
                        $item['tricot'] ?? null,
                        true,
                    );

                    continue;
                }

                $master = $itemMasters->get((string) ($item['id_barang'] ?? ''));
                $foamCode = $item['foam_code'] ?? $master?->foam_code;
                $warehouseSize = $foamCode ? $foamRolls->get($foamCode)?->size_foam : null;
                $sizeFoamDisplay = $printFormatter->sizeFoam(
                    $warehouseSize,
                    $foamCode,
                    $master?->foam_width ?? $item['size_foam'] ?? null,
                );
                $initialItems[$index]['size_foam_display'] = $sizeFoamDisplay !== ''
                    ? $sizeFoamDisplay
                    : (string) ($item['size_foam'] ?? '');
                $initialItems[$index]['tricot_display'] = $printFormatter->formatTricot(
                    $master,
                    $item['tricot'] ?? null,
                );
            }
        }

        return view('sch-prod.form', [
            'header' => $header,
            'rowId' => $row->id,
            'initialItems' => $initialItems,
            'scheduleConfiguration' => config('sch_prod'),
            'isRevision' => true,
            'pendingUrgentCount' => $header->items()->where('is_pending_urgent', true)->count(),
        ]);
    }

    public function update(
        SchProdScheduleRequest $request,
        SchProdScheduleService $service,
        JoinFabricUrgentScheduleService $urgentScheduleService,
    )
    {
        $row = SchProd::query()->with('header.products.slices')->findOrFail($request->route('schProd'));
        $validated = $request->validated();
        $urgentMetadata = $row->header->products
            ->where('is_urgent', true)
            ->mapWithKeys(function (SchProd $product): array {
                $slice = $product->slices->first(fn ($candidate): bool => $candidate->slice_type === SchProdSliceType::URGENT);

                return [$product->product_uid => [
                    'urgent_note' => $product->urgent_note,
                    'anchor_product_uid' => $slice?->anchor_product_uid,
                    'anchor_slot_no' => $slice?->anchor_slot_no ?? 0,
                ]];
            });
        foreach ($validated['items'] as &$item) {
            $uid = $item['product_uid'] ?? null;
            $sourceUid = $item['source_product_uid'] ?? null;
            $existingUrgent = ($uid ? $urgentMetadata->get($uid) : null)
                ?? ($sourceUid ? $urgentMetadata->get($sourceUid) : null);
            $item['is_urgent'] = $existingUrgent !== null;
            $item['urgent_note'] = $existingUrgent['urgent_note'] ?? null;
            if ($existingUrgent !== null && ! $request->user()->can('join-fabric.urgent')) {
                $item['anchor_product_uid'] = $existingUrgent['anchor_product_uid'];
                $item['anchor_slot_no'] = $existingUrgent['anchor_slot_no'];
            }
        }
        unset($item);
        $header = DB::transaction(function () use ($row, $service, $urgentScheduleService, $request, $validated): SchProdHeader {
            $revision = $service->revise(
                $row->header,
                $validated,
                $request->user()?->id,
                $request->user()->can('join-fabric.urgent'),
            );
            $urgentScheduleService->rebuildRevision(
                $row->header,
                $revision,
                (int) $request->user()?->getKey(),
            );
            return $revision;
        });

        return redirect()->route('sch-prod')->with('success', 'Revisi schedule '.$header->prod_id.' berhasil dibuat.');
    }

    public function destroy(Request $request, SchProdScheduleService $service)
    {
        $row = SchProd::query()->with('header')->findOrFail($request->route('schProd'));
        $service->deleteRow($row);
        return redirect()->route('sch-prod')->with('success', 'Baris schedule berhasil dihapus.');
    }

    public function archiveSchedule(Request $request, SchProdScheduleService $service)
    {
        $prodId = (string) $request->route('prodId');
        $service->archiveSchedule($prodId);
        return redirect()->route('sch-prod')
            ->with('success', 'Schedule '.$prodId.' berhasil diarsipkan. Riwayat dan data Join WIP serta Join Fabric tetap tersimpan.');
    }

    public function restoreSchedule(Request $request, SchProdScheduleService $service)
    {
        $prodId = (string) $request->route('prodId');
        if (! $service->restoreSchedule($prodId)) {
            return redirect()->route('sch-prod', ['show_archived' => 1])
                ->with('error', 'Sudah ada schedule aktif untuk tanggal dan shift ini.');
        }
        return redirect()->route('sch-prod')
            ->with('success', 'Schedule '.$prodId.' berhasil dipulihkan dari arsip.');
    }

    public function permanentlyDeleteSchedule(Request $request, SchProdScheduleService $service)
    {
        $prodId = (string) $request->route('prodId');
        $service->permanentlyDeleteSchedule($prodId);

        return redirect()->route('sch-prod', ['show_archived' => 1])
            ->with('success', 'Schedule '.$prodId.' dan seluruh revisinya berhasil dihapus permanen.');
    }



    public function itemMasterList(Request $request, ItemMasterColumnFilter $columnFilter)
    {
        $query = ItemMaster::query()->select([
            'id_barang',
            'customer',
            'model',
            'fabric_code',
            'fabric',
            'color',
            'wip_code',
        ]);
        $validated = $request->validate([
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
        ]);
        $columnFilter->applyFilters($query, $validated['filters'] ?? []);

        return DataTables::eloquent($query)
            ->orderColumn('id_barang', function ($query, string $order): void {
                $direction = strtolower($order) === 'desc' ? 'desc' : 'asc';
                $query->orderByRaw("LENGTH(id_barang) {$direction}")
                    ->orderBy('id_barang', $direction);
            })
            ->toJson();
    }

    public function itemMasterFilterOptions(Request $request, ItemMasterColumnFilter $columnFilter)
    {
        $validated = $request->validate([
            'column' => ['required', 'string', \Illuminate\Validation\Rule::in(ItemMasterColumnFilter::FILTERABLE_COLUMNS)],
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
            'option_search' => ['nullable', 'string', 'max:255'],
            'global_search' => ['nullable', 'string', 'max:255'],
        ]);
        $query = ItemMaster::query();
        $columnFilter->applyFilters($query, $validated['filters'] ?? [], $validated['column']);
        $columnFilter->applyGlobalSearch($query, $validated['global_search'] ?? '');

        return response()->json([
            'column' => $validated['column'],
            ...$columnFilter->options($query, $validated['column'], $validated['option_search'] ?? ''),
        ]);
    }

    public function itemMaster(string $idBarang, ?SchProdPrintFormatter $printFormatter = null)
    {
        $printFormatter ??= app(SchProdPrintFormatter::class);
        $item = ItemMaster::query()->findOrFail($idBarang);
        $foamRolls = $printFormatter->latestWarehouseFoamRolls(collect([$item->foam_code]));
        $warehouseSize = $item->foam_code
            ? $foamRolls->get($item->foam_code)?->size_foam
            : null;

        return response()->json([
            'id_barang' => $item->id_barang,
            'no_setting' => $item->id_setting,
            'customer' => $item->customer,
            'model' => $item->model,
            'fabric_code' => $item->fabric_code,
            'fabric' => $item->fabric,
            'color' => $item->color,
            'ft' => $item->ft,
            'foam' => $item->foam,
            'size_foam' => $item->foam_width,
            'size_foam_display' => $printFormatter->sizeFoam($warehouseSize, $item->foam_code, $item->foam_width),
            'tricot' => $item->backing,
            'tricot_display' => $printFormatter->formatTricot($item, $item->backing),
            'wip_code' => $item->wip_code,
            'foam_code' => $item->foam_code,
            'foam_alt' => $item->foam_alt,
            'scrim_code' => $item->scrim_code,
            'qty_roll' => $item->qty_roll,
            'speed' => $item->speed,
        ]);
    }

    public function downloadImportTemplate()
    {
        return (new SchProdScheduleImportTemplateExport)->download();
    }

    public function importSchedule(
        Request $request,
        SchProdHistoryService $historyService,
        SchProdPrintFormatter $printFormatter,
    )
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
            'schedule_date' => ['nullable', 'date_format:Y-m-d'],
            'schedule_mode' => ['nullable', 'string', 'in:one-shift,two-shift'],
            'shift' => ['nullable', 'string', 'in:Shift 1,Shift 2'],
            'source_prod_id' => ['nullable', 'string', 'max:100'],
        ]);
        $isOneShiftImport = ($validated['schedule_mode'] ?? null) === 'one-shift';

        $filePath = $validated['file']->getRealPath();
        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $workbook = $reader->load($filePath);
        } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception) {
            return response()->json([
                'message' => 'File Excel tidak dapat dibaca. Unduh template Schedule Produksi lalu coba kembali.',
            ], 422);
        }

        try {
            $sheet = null;
            $layout = null;
            foreach ($workbook->getWorksheetIterator() as $candidate) {
                $candidateLayout = $this->scheduleImportLayout($candidate);
                if ($candidateLayout !== null) {
                    $sheet = $candidate;
                    $layout = $candidateLayout;
                    break;
                }
            }

            if (! $sheet instanceof Worksheet || $layout === null) {
                return response()->json([
                    'message' => 'Format sheet SCHEDULE tidak sesuai dengan file Excel Schedule Produksi.',
                ], 422);
            }

            $lastRow = $sheet->getHighestDataRow();
            if ($lastRow > $layout['first_data_row'] + 499) {
                return response()->json([
                    'message' => 'Maksimal 500 baris schedule dapat diimpor sekaligus.',
                ], 422);
            }

            $normalizedRows = [];
            for ($rowNumber = $layout['first_data_row']; $rowNumber <= $lastRow; $rowNumber++) {
                if ($this->isScheduleTotalRow($sheet, $rowNumber, $layout['columns'])
                    || $this->isScheduleTotalLabelRow($sheet, $rowNumber, $layout['columns'])
                    || $this->isScheduleFooterRow($sheet, $rowNumber)
                    || $this->isScheduleFooterTotalRow($sheet, $rowNumber, $layout['columns'])) {
                    continue;
                }

                $normalizedRows[] = [
                    'row_number' => $rowNumber,
                    'data' => $this->scheduleImportRow($sheet, $rowNumber, $layout['columns']),
                ];
            }
        } finally {
            $workbook->disconnectWorksheets();
        }

        $errors = [];
        $itemIds = [];
        foreach ($normalizedRows as &$importRow) {
            $row = &$importRow['data'];
            $rowNumber = $importRow['row_number'];
            if (! $this->hasScheduleProductData($row)) {
                continue;
            }

            $isTrial = mb_strtoupper((string) $row['id_barang']) === 'TRIAL'
                || mb_strtoupper((string) $row['no_setting']) === 'TRIAL';
            $row['production_type'] = $isTrial ? 'trial' : 'regular';
            if ($isTrial && ! $row['id_barang']) {
                $row['id_barang'] = 'TRIAL';
            }
            $row['process_minutes'] = $isTrial
                ? $this->scheduleDuration($row['start_time'], $row['finish_time'])
                : $this->scheduleWorkDuration(
                    $row['start_time'],
                    $row['finish_time'],
                    $validated['schedule_date'] ?? null,
                );

            $validator = Validator::make($row, [
                'production_type' => ['required', 'in:regular,trial'],
                'id_barang' => ['nullable', 'string', 'max:255'],
                'start_time' => ['nullable', 'date_format:H:i'],
                'no_setting' => ['nullable', 'string', 'max:255'],
                'customer' => ['nullable', 'string', 'max:255'],
                'model' => ['nullable', 'string', 'max:255'],
                'fabric_code' => ['nullable', 'string', 'max:255'],
                'fabric' => ['nullable', 'string', 'max:255'],
                'color' => ['nullable', 'string', 'max:255'],
                'ft' => ['nullable', 'string', 'max:255'],
                'foam' => ['nullable', 'string', 'max:255'],
                'size_foam' => ['nullable', 'string', 'max:255'],
                'tricot' => ['nullable', 'string', 'max:255'],
                'wip_code' => ['nullable', 'string', 'max:255'],
                'foam_code' => ['nullable', 'string', 'max:255'],
                'foam_alt' => ['nullable', 'string', 'max:255'],
                'scrim_code' => ['nullable', 'string', 'max:255'],
                'qty_roll' => ['nullable', 'numeric', 'min:0'],
                'speed' => ['nullable', 'numeric', 'min:0'],
                'meter' => ['nullable', 'numeric', 'min:0'],
                'roll' => ['nullable', 'integer', 'min:0'],
                'preparation_menit' => ['nullable', 'integer', 'min:0'],
                'process_minutes' => ['nullable', 'integer', 'min:0'],
                'remark' => ['nullable', 'string', 'max:1000'],
            ]);

            if ($validator->fails()) {
                foreach ($validator->errors()->all() as $message) {
                    $errors[] = "Baris {$rowNumber}: {$message}";
                }

                continue;
            }

            if (! $row['id_barang']) {
                $errors[] = "Baris {$rowNumber}: No. ID wajib diisi untuk item regular atau TRIAL untuk item trial.";

                continue;
            }

            if ($row['production_type'] === 'trial' && ! $row['process_minutes']) {
                $errors[] = "Baris {$rowNumber}: waktu Start dan Finish diperlukan untuk menghitung durasi trial.";

                continue;
            }

            if ($row['production_type'] === 'regular') {
                $itemIds[] = $row['id_barang'];
            }
        }
        unset($importRow, $row);

        if ($errors !== []) {
            return response()->json([
                'message' => 'Periksa data pada file impor.',
                'errors' => $errors,
            ], 422);
        }

        $itemMasters = ItemMaster::query()
            ->whereIn('id_barang', array_unique($itemIds))
            ->get()
            ->keyBy('id_barang');
        $foamCodes = collect($normalizedRows)
            ->map(function (array $importRow) use ($itemMasters): ?string {
                $row = $importRow['data'];
                $itemMaster = $itemMasters->get($this->importText($row['id_barang']));

                return $row['foam_code'] ?: $itemMaster?->foam_code;
            })
            ->filter()
            ->unique()
            ->values();
        $foamRolls = $printFormatter->latestWarehouseFoamRolls($foamCodes);

        $items = [];
        foreach ($normalizedRows as $importRow) {
            $row = $importRow['data'];
            $rowNumber = $importRow['row_number'];
            if (! $this->hasScheduleProductData($row)) {
                continue;
            }

            $productionType = $row['production_type'];
            $itemMaster = $productionType === 'regular'
                ? $itemMasters->get($this->importText($row['id_barang']))
                : null;

            if ($productionType === 'regular' && ! $itemMaster) {
                $errors[] = "Baris {$rowNumber}: Item Master {$row['id_barang']} tidak ditemukan.";

                continue;
            }

            $defaults = $itemMaster ? [
                'id_barang' => $itemMaster->id_barang,
                'no_setting' => $itemMaster->id_setting,
                'customer' => $itemMaster->customer,
                'model' => $itemMaster->model,
                'fabric_code' => $itemMaster->fabric_code,
                'fabric' => $itemMaster->fabric,
                'color' => $itemMaster->color,
                'ft' => $itemMaster->ft,
                'foam' => $itemMaster->foam,
                'size_foam' => $itemMaster->foam_width,
                'tricot' => $itemMaster->backing,
                'wip_code' => $itemMaster->wip_code,
                'foam_code' => $itemMaster->foam_code,
                'foam_alt' => $itemMaster->foam_alt,
                'scrim_code' => $itemMaster->scrim_code,
                'qty_roll' => $itemMaster->qty_roll,
                'speed' => $itemMaster->speed,
            ] : [
                'id_barang' => 'TRIAL',
                'no_setting' => 'TRIAL',
            ];

            $item = [
                'production_type' => $productionType,
                'start_time' => $isOneShiftImport && $productionType === 'regular'
                    ? null
                    : $row['start_time'],
                'finish_time' => $isOneShiftImport && $productionType === 'regular'
                    ? null
                    : $row['finish_time'],
                'process_minutes' => $row['process_minutes'],
                'meter' => $row['meter'],
                'roll' => $row['roll'],
                'remark' => $row['remark'],
            ];

            foreach ([
                'id_barang', 'no_setting', 'customer', 'model', 'fabric_code', 'fabric', 'color',
                'ft', 'foam', 'size_foam', 'tricot', 'wip_code', 'foam_code', 'foam_alt',
                'scrim_code', 'qty_roll', 'speed',
            ] as $field) {
                $value = $row[$field];
                $item[$field] = $value === null || $value === ''
                    ? ($defaults[$field] ?? null)
                    : $value;
            }
            $meterMissing = ! is_numeric($item['meter'] ?? null) || (float) $item['meter'] <= 0;
            $roll = is_numeric($item['roll'] ?? null) ? (float) $item['roll'] : 0;
            $qtyPerRoll = is_numeric($item['qty_roll'] ?? null) ? (float) $item['qty_roll'] : 0;
            if ($meterMissing && $roll > 0 && $qtyPerRoll > 0) {
                $item['meter'] = (int) round($roll * $qtyPerRoll);
            }
            $foamCode = $item['foam_code'] ?: $itemMaster?->foam_code;
            $warehouseSize = $foamCode ? $foamRolls->get($foamCode)?->size_foam : null;
            $sizeFoamDisplay = $productionType === 'trial'
                ? (string) ($item['size_foam'] ?? '')
                : $printFormatter->sizeFoam($warehouseSize, $foamCode, $itemMaster?->foam_width);
            $item['size_foam_display'] = $sizeFoamDisplay !== ''
                ? $sizeFoamDisplay
                : (string) ($item['size_foam'] ?? '');
            $item['tricot_display'] = $printFormatter->formatTricot(
                $itemMaster,
                $item['tricot'] ?? null,
                $productionType === 'trial',
            );

            $item['preparation_menit'] = 0;
            if ($productionType === 'regular' && $row['process_minutes'] !== null) {
                $processDuration = $this->importProcessDuration($item, $row['process_minutes']);
                $item['process_minutes'] = $processDuration;
                $item['preparation_menit'] = max(0, $row['process_minutes'] - $processDuration);
            }

            $items[] = $item;
        }

        if ($errors !== []) {
            return response()->json([
                'message' => 'Periksa data pada file impor.',
                'errors' => $errors,
            ], 422);
        }

        if ($items === []) {
            return response()->json([
                'message' => 'Tidak ada baris schedule yang dapat diimpor.',
            ], 422);
        }

        if (filled($validated['source_prod_id'] ?? null)) {
            if (! $request->user()?->can('sch-prod.edit')) {
                abort(403);
            }

            $sourceHeader = SchProdHeader::query()
                ->where('prod_id', $validated['source_prod_id'])
                ->firstOrFail();
            $latestHeader = SchProdHeader::query()
                ->whereDate('schedule_date', $sourceHeader->schedule_date->toDateString())
                ->where('shift', $sourceHeader->shift)
                ->orderByDesc('id')
                ->firstOrFail();
            if ((int) $latestHeader->getKey() !== (int) $sourceHeader->getKey()) {
                return response()->json([
                    'message' => 'Jadwal sudah direvisi. Muat ulang halaman revisi sebelum mengimpor.',
                ], 409);
            }

            $sourceQueues = [];
            $sourceProducts = $sourceHeader->products()
                ->with('slices')
                ->orderBy('no_urut')
                ->get()
                ->unique(fn (SchProd $product): string => (string) $product->product_uid)
                ->filter(fn (SchProd $product): bool => filled($product->product_uid));
            foreach ($sourceProducts as $sourceProduct) {
                $key = $this->scheduleImportMatchKey(
                    $sourceProduct->production_type ?: 'regular',
                    $sourceProduct->id_barang,
                );
                $sourceQueues[$key][] = $sourceProduct;
            }

            foreach ($items as &$item) {
                $key = $this->scheduleImportMatchKey(
                    $item['production_type'] ?? 'regular',
                    $item['id_barang'] ?? null,
                );
                $sourceProduct = isset($sourceQueues[$key])
                    ? array_shift($sourceQueues[$key])
                    : null;
                if (! $sourceProduct) {
                    continue;
                }

                $history = $historyService->summary($sourceProduct);
                $urgentSlice = $sourceProduct->slices->first(
                    fn ($slice): bool => $slice->slice_type === SchProdSliceType::URGENT,
                );
                $item += [
                    'product_group' => (string) $sourceProduct->getKey(),
                    'product_uid' => $sourceProduct->product_uid,
                    'source_product_uid' => $sourceProduct->source_product_uid,
                    'carryover_source_prod_id' => $sourceProduct->carryover_source_prod_id,
                    'carryover_source_product_uid' => $sourceProduct->carryover_source_product_uid,
                    'carryover_source_planned_roll' => $sourceProduct->carryover_source_planned_roll,
                    'carryover_source_actual_roll' => $sourceProduct->carryover_source_actual_roll,
                    'carryover_source_planned_meter' => $sourceProduct->carryover_source_planned_meter,
                    'carryover_source_actual_meter' => $sourceProduct->carryover_source_actual_meter,
                    'carryover_meter_estimated' => (bool) $sourceProduct->carryover_meter_estimated,
                    'is_urgent' => (bool) $sourceProduct->is_urgent,
                    'urgent_note' => $sourceProduct->urgent_note,
                    'anchor_product_uid' => $urgentSlice?->anchor_product_uid,
                    'anchor_slot_no' => $urgentSlice?->anchor_slot_no,
                    'has_history' => $history['has_history'],
                    'history_count' => $history['history_count'],
                    'used_meter' => $history['used_meter'],
                    'used_roll' => $history['used_roll'],
                    'history_original_snapshot' => $historyService->snapshot($sourceProduct),
                    'base_no_urut' => $urgentSlice?->base_no_urut ?? $sourceProduct->no_urut,
                ];
            }
            unset($item);
        }

        return response()->json([
            'items' => $items,
            'count' => count($items),
        ]);
    }

    private function scheduleImportMatchKey(string $productionType, ?string $itemId): string
    {
        return $productionType.'|'.mb_strtoupper(trim((string) $itemId));
    }

    private function scheduleImportLayout(Worksheet $sheet): ?array
    {
        $layouts = [
            [
                'first_data_row' => 7,
                'headers' => [
                    'A5' => 'NO',
                    'B5' => 'PRODUCTION',
                    'D5' => 'NOID',
                    'E5' => 'NOSETTING',
                    'F5' => 'CUSTOMER',
                    'G5' => 'FABRIC',
                    'H5' => 'COLOR',
                    'I5' => 'FT',
                    'J5' => 'FOAM',
                    'K5' => 'SIZEFOAM',
                    'L5' => 'TRICOT',
                    'M5' => 'SCHEDULE',
                    'O5' => 'ACT',
                    'P5' => 'REMARK',
                    'B6' => 'START',
                    'C6' => 'FINISH',
                    'M6' => 'M',
                    'N6' => 'ROLL',
                ],
                'columns' => [
                    'id_barang' => 'D',
                    'no_setting' => 'E',
                    'customer' => 'F',
                    'fabric' => 'G',
                    'color' => 'H',
                    'ft' => 'I',
                    'foam' => 'J',
                    'size_foam' => 'K',
                    'tricot' => 'L',
                    'meter' => 'M',
                    'roll' => 'N',
                    'start_time' => 'B',
                    'finish_time' => 'C',
                    'speed' => null,
                    'remark' => 'P',
                ],
            ],
            [
                'first_data_row' => 9,
                'headers' => [
                    'B6' => 'NO',
                    'C6' => 'PRODUCTION',
                    'E6' => 'NOID',
                    'F6' => 'NOSETTING',
                    'G6' => 'CUSTOMER',
                    'H6' => 'FABRIC',
                    'I6' => 'COLOR',
                    'J6' => 'FT',
                    'K6' => 'FOAM',
                    'L6' => 'SIZEFOAM',
                    'M6' => 'TRICOT',
                    'N6' => 'SCHEDULE',
                    'P6' => 'SPEED',
                    'Q6' => 'TIMEMINUTE',
                    'V6' => 'REMARK',
                    'C7' => 'START',
                    'D7' => 'FINISH',
                    'N7' => 'M',
                    'O7' => 'ROLL',
                    'P7' => 'MTRMNT',
                    'Q7' => 'PROS',
                ],
                'columns' => [
                    'id_barang' => 'E',
                    'no_setting' => 'F',
                    'customer' => 'G',
                    'fabric' => 'H',
                    'color' => 'I',
                    'ft' => 'J',
                    'foam' => 'K',
                    'size_foam' => 'L',
                    'tricot' => 'M',
                    'meter' => 'N',
                    'roll' => 'O',
                    'start_time' => 'C',
                    'finish_time' => 'D',
                    'speed' => 'P',
                    'remark' => 'V',
                ],
            ],
        ];

        foreach ($layouts as $layout) {
            foreach ($layout['headers'] as $cell => $expected) {
                $actual = mb_strtoupper((string) $sheet->getCell($cell)->getValue());
                $actual = preg_replace('/[^A-Z0-9]/', '', $actual);
                if ($actual !== $expected) {
                    continue 2;
                }
            }

            return $layout;
        }

        return null;
    }

    private function scheduleImportRow(Worksheet $sheet, int $rowNumber, array $columns): array
    {
        $text = fn (string $field): ?string => $columns[$field] === null
            ? null
            : $this->importText($sheet->getCell($columns[$field].$rowNumber)->getFormattedValue());
        $number = fn (string $field): mixed => $columns[$field] === null
            ? null
            : $this->importNumeric($sheet->getCell($columns[$field].$rowNumber)->getFormattedValue());

        return [
            'id_barang' => $text('id_barang'),
            'no_setting' => $text('no_setting'),
            'customer' => $text('customer'),
            'model' => null,
            'fabric_code' => null,
            'fabric' => $text('fabric'),
            'color' => $text('color'),
            'ft' => $text('ft'),
            'foam' => $text('foam'),
            'size_foam' => $text('size_foam'),
            'tricot' => $text('tricot'),
            'meter' => $number('meter'),
            'roll' => $number('roll'),
            'start_time' => $this->normalizeImportTime(
                $sheet->getCell($columns['start_time'].$rowNumber)->getFormattedValue(),
            ),
            'finish_time' => $this->normalizeImportTime(
                $sheet->getCell($columns['finish_time'].$rowNumber)->getFormattedValue(),
            ),
            'preparation_menit' => null,
            'process_minutes' => null,
            'wip_code' => null,
            'foam_code' => null,
            'foam_alt' => null,
            'scrim_code' => null,
            'qty_roll' => null,
            'speed' => $number('speed'),
            'remark' => $text('remark'),
        ];
    }

    private function hasScheduleProductData(array $row): bool
    {
        foreach ([
            'id_barang', 'no_setting', 'customer', 'fabric', 'color', 'ft', 'foam',
            'size_foam', 'tricot', 'meter', 'roll',
        ] as $field) {
            if ($row[$field] !== null && $row[$field] !== '') {
                return true;
            }
        }

        return false;
    }

    private function isScheduleTotalRow(Worksheet $sheet, int $rowNumber, array $columns): bool
    {
        $nextMeterLabel = $this->scheduleImportLabel($sheet, $columns['meter'], $rowNumber + 1);
        $nextRollLabel = $this->scheduleImportLabel($sheet, $columns['roll'], $rowNumber + 1);
        if ($nextMeterLabel === 'METER' && $nextRollLabel === 'ROLL') {
            return true;
        }

        if ($nextRollLabel !== 'ROLL' || ! $this->isScheduleQuantityOnlyRow($sheet, $rowNumber, $columns)) {
            return false;
        }

        $meter = $this->importNumeric($sheet->getCell($columns['meter'].$rowNumber)->getFormattedValue());
        $roll = $this->importNumeric($sheet->getCell($columns['roll'].$rowNumber)->getFormattedValue());

        return is_numeric($meter) || is_numeric($roll);
    }

    private function isScheduleTotalLabelRow(Worksheet $sheet, int $rowNumber, array $columns): bool
    {
        $meterLabel = $this->scheduleImportLabel($sheet, $columns['meter'], $rowNumber);
        $rollLabel = $this->scheduleImportLabel($sheet, $columns['roll'], $rowNumber);

        return ($meterLabel === 'METER' && $rollLabel === 'ROLL')
            || ($rollLabel === 'ROLL' && $this->isScheduleQuantityOnlyRow($sheet, $rowNumber, $columns));
    }

    private function isScheduleQuantityOnlyRow(Worksheet $sheet, int $rowNumber, array $columns): bool
    {
        foreach ($columns as $field => $column) {
            if ($column === null || in_array($field, ['meter', 'roll'], true)) {
                continue;
            }

            if ($this->importText($sheet->getCell($column.$rowNumber)->getFormattedValue()) !== null) {
                return false;
            }
        }

        return true;
    }

    private function scheduleImportLabel(Worksheet $sheet, string $column, int $rowNumber): string
    {
        $value = mb_strtoupper(trim((string) $sheet->getCell($column.$rowNumber)->getFormattedValue()));

        return preg_replace('/[^A-Z0-9]/', '', $value) ?? '';
    }

    private function isScheduleFooterRow(Worksheet $sheet, int $rowNumber): bool
    {
        $signatureLabels = ['PRODUCTION', 'PPIC', 'APPROVED', 'CHECKED', 'PREPARED'];
        $foundLabels = [];

        foreach (range('A', 'V') as $column) {
            $label = $this->scheduleImportLabel($sheet, $column, $rowNumber);

            if (in_array($label, $signatureLabels, true)) {
                $foundLabels[$label] = true;
            }

            if (in_array($label, ['JOINWIP', 'JOINFABRIC'], true)) {
                return true;
            }
        }

        return count($foundLabels) >= 2;
    }

    private function isScheduleFooterTotalRow(Worksheet $sheet, int $rowNumber, array $columns): bool
    {
        if (! $this->isScheduleFooterRow($sheet, $rowNumber + 1)) {
            return false;
        }

        return $this->isScheduleQuantityOnlyRow($sheet, $rowNumber, $columns)
            && ($this->importText($sheet->getCell($columns['meter'].$rowNumber)->getFormattedValue()) !== null
                || $this->importText($sheet->getCell($columns['roll'].$rowNumber)->getFormattedValue()) !== null);
    }

    private function scheduleDuration(?string $startTime, ?string $finishTime): ?int
    {
        if (! $startTime || ! $finishTime) {
            return null;
        }

        [$startHour, $startMinute] = array_map('intval', explode(':', $startTime));
        [$finishHour, $finishMinute] = array_map('intval', explode(':', $finishTime));
        $duration = (($finishHour * 60 + $finishMinute) - ($startHour * 60 + $startMinute) + 1440) % 1440;

        return $duration > 0 ? $duration : null;
    }

    private function scheduleWorkDuration(?string $startTime, ?string $finishTime, ?string $scheduleDate): ?int
    {
        $duration = $this->scheduleDuration($startTime, $finishTime);
        if ($duration === null) {
            return null;
        }

        [$startHour, $startMinute] = array_map('intval', explode(':', $startTime));
        $start = $startHour * 60 + $startMinute;
        $finish = $start + $duration;
        $isFriday = $scheduleDate !== null && Carbon::parse($scheduleDate)->isFriday();
        $pauseIntervals = [];

        foreach (config('sch_prod.pauses', []) as $pause) {
            $fridayOverride = $pause['friday'] ?? [];
            unset($pause['friday']);
            if ($isFriday) {
                $pause = array_replace($pause, $fridayOverride);
            }

            [$pauseStartHour, $pauseStartMinute] = array_map('intval', explode(':', $pause['start']));
            [$pauseEndHour, $pauseEndMinute] = array_map('intval', explode(':', $pause['end']));
            $pauseStart = $pauseStartHour * 60 + $pauseStartMinute;
            $pauseEnd = $pauseEndHour * 60 + $pauseEndMinute;

            for ($dayOffset = 0; $dayOffset <= 1440; $dayOffset += 1440) {
                $overlapStart = max($start, $pauseStart + $dayOffset);
                $overlapEnd = min($finish, $pauseEnd + $dayOffset);
                if ($overlapEnd > $overlapStart) {
                    $pauseIntervals[] = [$overlapStart, $overlapEnd];
                }
            }
        }

        usort($pauseIntervals, static fn (array $left, array $right): int => $left[0] <=> $right[0]);
        $pausedMinutes = 0;
        $mergedStart = null;
        $mergedEnd = null;
        foreach ($pauseIntervals as [$pauseStart, $pauseEnd]) {
            if ($mergedEnd === null || $pauseStart > $mergedEnd) {
                if ($mergedStart !== null) {
                    $pausedMinutes += $mergedEnd - $mergedStart;
                }
                $mergedStart = $pauseStart;
                $mergedEnd = $pauseEnd;
            } else {
                $mergedEnd = max($mergedEnd, $pauseEnd);
            }
        }
        if ($mergedStart !== null) {
            $pausedMinutes += $mergedEnd - $mergedStart;
        }

        return max(0, $duration - $pausedMinutes);
    }

    private function importProcessDuration(array $item, int $templateWorkDuration): int
    {
        $isPositive = static fn ($value): bool => is_numeric($value) && (float) $value > 0;
        $requiresManualProcess = trim((string) ($item['no_setting'] ?? '')) === ''
            || ! $isPositive($item['qty_roll'] ?? null)
            || ! $isPositive($item['meter'] ?? null)
            || ! $isPositive($item['speed'] ?? null);

        if ($requiresManualProcess) {
            return $templateWorkDuration;
        }

        $meter = (int) round((float) $item['meter']);

        return (int) ceil(max(1, ($meter / (float) $item['speed']) - 1e-9));
    }

    private function importText(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function importNumeric(mixed $value): mixed
    {
        $value = $this->importText($value);
        if ($value === null || ! is_numeric($value)) {
            return $value;
        }

        $number = (float) $value;

        return floor($number) === $number ? (int) $number : $number;
    }

    private function normalizeImportTime(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value) && (float) $value >= 0 && (float) $value < 1) {
            return ExcelDate::excelToDateTimeObject((float) $value)->format('H:i');
        }

        $value = trim((string) $value);
        if (! preg_match('/^(\d{1,2}):([0-5]\d)(?::[0-5]\d)?$/', $value, $matches)
            || (int) $matches[1] > 23) {
            return $value;
        }

        return sprintf('%02d:%s', (int) $matches[1], $matches[2]);
    }

    public function export(Request $request)
    {
        $headers = $this->filteredHeadersQuery($request)
            ->with(['items' => fn ($query) => $query
                ->with(['joinWip', 'segments', 'slices.segments'])
                ->orderBy('start_time')
                ->orderBy('no_urut')])
            ->get();
        app(SchProdDisplayService::class)->prepare($headers);
        $schedules = app(SchProdPrintFormatter::class)->prepare($headers);
        $stockRows = SchJoinWip::query()
            ->whereIn('sch_prod_id', $this->latestProductionRowsQuery()->select('sch_prods.id'))
            ->get();
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($stockRows);
        $firstSchedule = $schedules->first();

        return (new SchProdExport($schedules, $stockIndicators))->download(
            $this->schedulePrintFilename($firstSchedule),
        );
    }

    public function exportSchedule(string $prodId)
    {
        $header = SchProdHeader::query()
            ->with(['items' => fn ($query) => $query->with(['joinWip', 'segments', 'slices.segments'])->orderBy('start_time')->orderBy('no_urut')])
            ->where('prod_id', $prodId)
            ->firstOrFail();
        app(SchProdDisplayService::class)->prepare(collect([$header]));
        $schedules = app(SchProdPrintFormatter::class)->prepare(collect([$header]));
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate(
            $this->currentScheduleJoinWips(),
        );

        return (new SchProdExport($schedules, $stockIndicators))->download(
            $this->schedulePrintFilename($schedules->first()),
        );
    }

    public function exportPdf(Request $request, PdfReport $pdf)
    {
        $headers = $this->filteredHeadersQuery($request)
            ->with(['items' => fn ($query) => $query
                ->with(['joinWip', 'segments', 'slices.segments'])
                ->orderBy('start_time')
                ->orderBy('no_urut')])
            ->orderBy('schedule_date')
            ->get();
        app(SchProdDisplayService::class)->prepare($headers);
        $items = $headers->flatMap(fn (SchProdHeader $header) => $header->displayRows);
        $pdf->assertRowCount($items->count());
        $schedules = app(SchProdPrintFormatter::class)->prepare($headers);

        return $pdf->stream('pdf.reports.sch-prod', [
            'schedule' => $schedules->first(),
            'schedules' => $schedules,
            'qrCodes' => $this->scheduleQrCodes($headers),
            'schedulePrint' => true,
            'filters' => $request->only(['start_date', 'end_date', 'search']),
        ], 'Schedule Produksi', 'landscape', $this->schedulePrintFilename($schedules->first(), 'pdf'), true);
    }

    public function exportSchedulePdf(string $prodId, PdfReport $pdf)
    {
        $header = SchProdHeader::query()
            ->with(['items' => fn ($query) => $query->with(['joinWip', 'segments', 'slices.segments'])->orderBy('start_time')->orderBy('no_urut')])
            ->where('prod_id', $prodId)
            ->firstOrFail();
        app(SchProdDisplayService::class)->prepare(collect([$header]));
        $schedules = app(SchProdPrintFormatter::class)->prepare(collect([$header]));
        $pdf->assertRowCount($header->displayRows->count());

        return $pdf->stream('pdf.reports.sch-prod', [
            'schedule' => $schedules->first(),
            'schedules' => $schedules,
            'qrCodes' => $this->scheduleQrCodes(collect([$header])),
            'schedulePrint' => true,
        ], 'Schedule Produksi '.$header->prod_id, 'landscape', $this->schedulePrintFilename($schedules->first(), 'pdf'), true);
    }

    public function schedulePrintFilename(?array $schedule, string $extension = 'xlsx'): string
    {
        $header = $schedule['header'] ?? null;
        $date = $header?->schedule_date?->format('Ymd') ?? now()->format('Ymd');
        $shift = preg_replace('/[^A-Za-z0-9]/', '', preg_replace('/^\s*shift\s*/i', '', (string) ($header?->shift ?? '0'))) ?: '0';
        $revision = (int) ($header?->revisi ?? 0);

        $extension = ltrim($extension, '.');

        return "SCHEDULE_PRODUCTION_{$date}_SHIFT{$shift}_REV{$revision}.{$extension}";
    }

    public function scheduleQrCodes(\Illuminate\Support\Collection $headers): array
    {
        return $headers->mapWithKeys(function (SchProdHeader $header): array {
            $productionCode = (string) $header->prod_id;

            return [
                $productionCode => [
                    'join_wip' => ScheduleCode::isProduction($productionCode)
                        ? ScheduleQrCode::dataUri(ScheduleCode::toJoinWip($productionCode))
                        : null,
                    'join_fabric' => ScheduleQrCode::dataUri($productionCode),
                ],
            ];
        })->all();
    }

    private function filteredHeadersQuery(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'search' => ['nullable', 'string', 'max:255'],
            'show_archived' => ['nullable', 'boolean'],
        ]);

        return $this->scheduleListHeadersQuery($request->boolean('show_archived'))
            ->when($request->input('start_date'), fn ($query, $date) => $query->whereDate('schedule_date', '>=', $date))
            ->when($request->input('end_date'), fn ($query, $date) => $query->whereDate('schedule_date', '<=', $date))
            ->when($request->input('search'), fn ($query, $search) => $query->where(function ($query) use ($search): void {
                $query->where('shift', 'like', '%'.$search.'%')
                    ->orWhere('prod_id', 'like', '%'.$search.'%')
                    ->orWhereHas('items', fn ($items) => $items
                        ->where('wip_code', 'like', '%'.$search.'%')
                        ->orWhere('foam_code', 'like', '%'.$search.'%')
                        ->orWhere('customer', 'like', '%'.$search.'%')
                        ->orWhere('model', 'like', '%'.$search.'%'));
            }));
    }

    private function latestHeadersQuery()
    {
        return SchProdHeader::query()
            ->whereRaw(
                'id = (SELECT latest.id FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift ORDER BY latest.id DESC LIMIT 1)'
            )
            ->whereHas('items');
    }

    private function scheduleListHeadersQuery(bool $showArchived)
    {
        return SchProdHeader::query()
            ->when(
                $showArchived,
                fn ($query) => $query->whereNotNull('archived_at'),
                fn ($query) => $query->whereNull('archived_at'),
            )
            ->whereRaw(
                'id = (SELECT latest.id FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift AND latest.archived_at IS '.($showArchived ? 'NOT ' : '').'NULL ORDER BY latest.id DESC LIMIT 1)'
            )
            ->whereHas('items');
    }

    private function latestProductionRowsQuery()
    {
        return SchProd::query()->products()->where('production_type', 'regular')
            ->whereIn('schprod_id', $this->latestHeadersQuery()->select('prod_id'));
    }

    private function currentScheduleJoinWips()
    {
        return SchJoinWip::query()
            ->whereIn('sch_prod_id', $this->latestProductionRowsQuery()->select('sch_prods.id'))
            ->get();
    }

    private function stockBalanceLabel(array $indicator): string
    {
        if ($indicator['state'] === 'complete') {
            return 'Selesai';
        }

        $balance = $indicator['balance'];
        if ($balance === null) {
            return '—';
        }

        return $balance < 0
            ? 'Kurang '.\App\Support\ScheduleNumberFormatter::format(abs($balance)).' m'
            : 'Cukup '.\App\Support\ScheduleNumberFormatter::format($balance).' m';
    }

    private function makeStockPreviewRows(array $items, string $scheduleDate, string $shift, string $idPrefix): array
    {
        $rows = collect();
        $ids = [];

        foreach ($items as $index => $item) {
            $wipCode = trim((string) ($item['wip_code'] ?? ''));
            $meter = (float) ($item['meter'] ?? 0);
            if ($item['production_type'] !== 'regular' || $wipCode === '' || $meter <= 0) {
                continue;
            }

            $id = -((($idPrefix === 'before' ? 1 : 2) * 1000000) + $index + 1);
            $row = new SchJoinWip;
            $row->setAttribute('id', $id);
            $row->setAttribute('product_uid', $item['product_uid'] ?? null);
            $row->setAttribute('tanggal', $scheduleDate);
            $row->setAttribute('shift', $shift);
            $row->setAttribute('no_urut', $index + 1);
            $row->setAttribute('wip_code', $wipCode);
            $row->setAttribute('meter', $meter);
            $row->setAttribute('actual_meter', 0);
            $rows->push($row);
            $ids[$item['key']] = $id;
        }

        return ['rows' => $rows, 'ids' => $ids];
    }
}
