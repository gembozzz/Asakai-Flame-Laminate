<?php

namespace App\Http\Controllers;

use App\Exports\SchProdExport;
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
use App\Services\SchProdRevisionHistoryService;
use App\Services\SchProdScheduleService;
use App\Services\JoinFabricUrgentScheduleService;
use App\Services\ItemMasterColumnFilter;
use App\Support\PdfReport;
use App\Support\ScheduleQrCode;
use App\Support\SchProdSliceType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
                'can_permanently_delete',
                $header->archived_at !== null && $scheduleService->canPermanentlyDeleteSchedule($header),
            );
        });

        return view('sch-prod.index', compact('headers', 'filters', 'stockIndicators'));
    }

    public function create()
    {
        return view('sch-prod.form', [
            'initialItems' => [],
            'scheduleConfiguration' => config('sch_prod'),
            'isRevision' => false,
        ]);
    }

    public function store(SchProdScheduleRequest $request, SchProdScheduleService $service)
    {
        $header = $service->create($request->validated(), $request->user()?->id);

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

    public function edit(
        Request $request,
        SchJoinWipSyncService $joinWipSync,
        SchProdHistoryService $historyService,
    )
    {
        $row = SchProd::query()->with([
            'header.products' => fn ($query) => $query->with(['joinWip', 'segments', 'slices'])->orderBy('no_urut'),
        ])
            ->findOrFail($request->route('schProd'));
        $header = $row->header;
        $sourceProducts = $header->products
            ->groupBy(fn (SchProd $item): string => (string) ($item->product_uid ?: 'row-'.$item->getKey()));
        $initialItems = $sourceProducts->map(function ($rows) use ($joinWipSync, $historyService): array {
            /** @var SchProd $item */
            $item = $rows->first();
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
            'tricot' => $item->tricot,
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
        }

        return view('sch-prod.form', [
            'header' => $header,
            'rowId' => $row->id,
            'initialItems' => $initialItems,
            'scheduleConfiguration' => config('sch_prod'),
            'isRevision' => true,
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
            $existingUrgent = $uid ? $urgentMetadata->get($uid) : null;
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

    public function itemMaster(string $idBarang)
    {
        $item = ItemMaster::query()->findOrFail($idBarang);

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
            'tricot' => $item->backing,
            'wip_code' => $item->wip_code,
            'foam_code' => $item->foam_code,
            'foam_alt' => $item->foam_alt,
            'scrim_code' => $item->scrim_code,
            'qty_roll' => $item->qty_roll,
            'speed' => $item->speed,
        ]);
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
            $this->scheduleExportFilename($firstSchedule),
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
            $this->scheduleExportFilename($schedules->first()),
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
        $printFormatter = app(SchProdPrintFormatter::class);
        $schedules = $printFormatter->prepare($headers);
        $schedule = $schedules->first();
        if ($schedule !== null) {
            $schedule['rows'] = $schedules->flatMap(fn (array $entry) => $entry['rows'])->values();
            if ($schedules->count() > 1) {
                $schedule['date_label'] = 'HARI / TANGGAL : BEBERAPA JADWAL';
                $schedule['shift'] = 'SHIFT MULTI';
                $schedule['multi'] = true;
                $schedule['regular_meter'] = (float) $schedules->sum('regular_meter');
                $schedule['regular_roll'] = (int) $schedules->sum('regular_roll');
                $schedule['trial_meter'] = (float) $schedules->sum('trial_meter');
                $schedule['trial_roll'] = (int) $schedules->sum('trial_roll');
                $schedule['total_meter'] = (float) $schedules->sum('total_meter');
                $schedule['total_roll'] = (int) $schedules->sum('total_roll');
                $actualTotals = $schedules->pluck('total_actual_meter')
                    ->filter(fn ($value): bool => $value !== null);
                $schedule['total_actual_meter'] = $actualTotals->isEmpty()
                    ? null
                    : round((float) $actualTotals->sum(), 2);
                $schedule['total_actual'] = $printFormatter->formatActual($schedule['total_actual_meter']);
            }
        }

        return $pdf->stream('pdf.reports.sch-prod', [
            'schedule' => $schedule,
            'qrCode' => $headers->first()
                ? ScheduleQrCode::dataUri((string) $headers->first()->prod_id)
                : null,
            'schedulePrint' => true,
            'filters' => $request->only(['start_date', 'end_date', 'search']),
        ], 'Schedule Produksi', 'landscape', null, true);
    }

    public function exportSchedulePdf(string $prodId, PdfReport $pdf)
    {
        $header = SchProdHeader::query()
            ->with(['items' => fn ($query) => $query->with(['joinWip', 'segments', 'slices.segments'])->orderBy('start_time')->orderBy('no_urut')])
            ->where('prod_id', $prodId)
            ->firstOrFail();
        app(SchProdDisplayService::class)->prepare(collect([$header]));
        $schedule = app(SchProdPrintFormatter::class)->prepare(collect([$header]))->first();
        $pdf->assertRowCount($header->displayRows->count());

        return $pdf->stream('pdf.reports.sch-prod', [
            'schedule' => $schedule,
            'qrCode' => ScheduleQrCode::dataUri((string) $header->prod_id),
            'schedulePrint' => true,
        ], 'Schedule Produksi '.$header->prod_id, 'landscape', null, true);
    }

    private function scheduleExportFilename(?array $schedule): string
    {
        $header = $schedule['header'] ?? null;
        $date = $header?->schedule_date?->format('Ymd') ?? now()->format('Ymd');
        $shift = preg_replace('/[^A-Za-z0-9]/', '', preg_replace('/^\s*shift\s*/i', '', (string) ($header?->shift ?? '0'))) ?: '0';
        $revision = (int) ($header?->revisi ?? 0);

        return "SCHEDULE_PRODUCTION_{$date}_SHIFT{$shift}_REV{$revision}.xlsx";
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
                'revisi = (SELECT MAX(latest.revisi) FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift)'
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
                'revisi = (SELECT MAX(latest.revisi) FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift AND latest.archived_at IS '.($showArchived ? 'NOT ' : '').'NULL)'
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
