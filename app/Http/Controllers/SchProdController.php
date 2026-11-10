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
use App\Services\SchProdHistoryService;
use App\Services\SchProdRevisionHistoryService;
use App\Services\SchProdScheduleService;
use App\Services\JoinFabricUrgentScheduleService;
use App\Support\PdfReport;
use App\Support\ScheduleQrCode;
use App\Support\SchProdSliceType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;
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

            return [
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
            'preparation_menit' => $rows->sum('preparation_menit'),
            'preparation_segments' => $rows
                ->flatMap(fn (SchProd $product): \Illuminate\Support\Collection => $product->segments)
                ->sortBy('seq')
                ->map(fn ($segment): int => (int) $segment->preparation_minutes)
                ->values()
                ->all(),
            'meter' => $rows->sum('meter'),
            'roll' => $rows->sum('roll'),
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

    public function itemMasterList()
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

        return DataTables::eloquent($query)
            ->orderColumn('id_barang', function ($query, string $order): void {
                $direction = strtolower($order) === 'desc' ? 'desc' : 'asc';
                $query->orderByRaw("LENGTH(id_barang) {$direction}")
                    ->orderBy('id_barang', $direction);
            })
            ->toJson();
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
        $stockRows = SchJoinWip::query()
            ->whereIn('sch_prod_id', $this->latestProductionRowsQuery()->select('sch_prods.id'))
            ->get();
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($stockRows);

        return Excel::download(
            new SchProdExport($headers, $stockIndicators),
            'schedule-produksi.xlsx',
        );
    }

    public function exportSchedule(string $prodId)
    {
        $header = SchProdHeader::query()
            ->with(['items' => fn ($query) => $query->with(['joinWip', 'segments', 'slices.segments'])->orderBy('start_time')->orderBy('no_urut')])
            ->where('prod_id', $prodId)
            ->firstOrFail();
        app(SchProdDisplayService::class)->prepare(collect([$header]));
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate(
            $this->currentScheduleJoinWips(),
        );

        return Excel::download(
            new SchProdExport(collect([$header]), $stockIndicators),
            'schedule-produksi-'.$header->prod_id.'.xlsx',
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
        $stockRows = SchJoinWip::query()
            ->whereIn('sch_prod_id', $this->latestProductionRowsQuery()->select('sch_prods.id'))
            ->get();
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate($stockRows);

        return $pdf->stream('pdf.reports.sch-prod', [
            'headers' => $headers,
            'items' => $items,
            'qrCodes' => $headers->mapWithKeys(fn (SchProdHeader $header) => [
                $header->prod_id => ScheduleQrCode::dataUri((string) $header->prod_id),
            ])->all(),
            'stockIndicators' => $stockIndicators,
            'filters' => $request->only(['start_date', 'end_date', 'search']),
            'summary' => [
                'Jumlah baris' => $items->where('row_type', 'product')->count(),
                'Total roll' => (int) $items->where('row_type', 'product')->sum('roll'),
                'Total meter' => (float) $items->where('row_type', 'product')->sum('meter'),
            ],
        ], 'Schedule Produksi');
    }

    public function exportSchedulePdf(string $prodId, PdfReport $pdf)
    {
        $header = SchProdHeader::query()
            ->with(['items' => fn ($query) => $query->with(['joinWip', 'segments', 'slices.segments'])->orderBy('start_time')->orderBy('no_urut')])
            ->where('prod_id', $prodId)
            ->firstOrFail();
        app(SchProdDisplayService::class)->prepare(collect([$header]));
        $products = $header->displayRows->where('row_type', 'product');
        $pdf->assertRowCount($header->displayRows->count());
        $stockIndicators = app(SchJoinWipStockAvailabilityService::class)->calculate(
            $this->currentScheduleJoinWips(),
        );

        return $pdf->stream('pdf.reports.sch-prod', [
            'headers' => collect([$header]),
            'items' => $header->displayRows,
            'qrCodes' => [$header->prod_id => ScheduleQrCode::dataUri((string) $header->prod_id)],
            'stockIndicators' => $stockIndicators,
            'filters' => ['date' => $header->schedule_date->toDateString()],
            'summary' => [
                'Jumlah baris' => $products->count(),
                'Total roll' => (int) $products->sum('roll'),
                'Total meter' => (float) $products->sum('meter'),
            ],
        ], 'Schedule Produksi '.$header->prod_id);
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
        return SchProd::query()->products()->whereIn('schprod_id', $this->latestHeadersQuery()->select('prod_id'));
    }

    private function currentScheduleJoinWips()
    {
        return SchJoinWip::query()
            ->whereIn('sch_prod_id', $this->latestProductionRowsQuery()->select('sch_prods.id'))
            ->get();
    }
}
