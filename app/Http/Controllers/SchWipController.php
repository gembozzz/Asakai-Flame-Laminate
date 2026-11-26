<?php

namespace App\Http\Controllers;

use App\Exports\SchWipExport;
use App\Exports\SchWipScheduleImportTemplateExport;
use App\Imports\SchWipScheduleExcelImporter;
use App\Http\Requests\SchWipScheduleStoreRequest;
use App\Http\Requests\SchWipScheduleUpdateRequest;
use App\Models\ItemMaster;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Services\SchWipPrintFormatter;
use App\Services\SchWipScheduleService;
use App\Services\SchWipStockAvailabilityService;
use App\Support\PdfReport;
use App\Support\ScheduleQrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class SchWipController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'contains_trial' => ['nullable', 'boolean'],
            'show_archived' => ['nullable', 'boolean'],
        ]);

        $start = $request->input('start_date');
        $end = $request->input('end_date');
        $showArchived = $request->boolean('show_archived');

        $headers = SchWipHeader::query()
            ->when(
                $showArchived,
                fn ($query) => $query->whereNotNull('archived_at'),
                fn ($query) => $query->whereNull('archived_at'),
            )
            ->whereRaw(
                'revisi = (SELECT MAX(latest.revisi) FROM sch_wip_headers AS latest WHERE latest.schedule_date = sch_wip_headers.schedule_date AND COALESCE(latest.shift, \'\') = COALESCE(sch_wip_headers.shift, \'\') AND '.($showArchived ? 'latest.archived_at IS NOT NULL' : 'latest.archived_at IS NULL').')'
            )
            ->with(['items' => fn ($query) => $query->orderBy('id')])
            ->withCount('items')
            ->withCount(['items as trial_items_count' => fn ($query) => $query->where('wip_type', SchWip::TYPE_TRIAL)])
            ->withSum('items', 'roll')
            ->withSum('items', 'meter')
            ->when($start && $end, fn ($query) => $query
                ->whereDate('schedule_date', '>=', $start)
                ->whereDate('schedule_date', '<=', $end))
            ->when($start && ! $end, fn ($query) => $query->whereDate('schedule_date', $start))
            ->when(! $start && $end, fn ($query) => $query->whereDate('schedule_date', $end))
            ->when($request->boolean('contains_trial'), fn ($query) => $query->whereHas(
                'items',
                fn ($query) => $query->where('wip_type', SchWip::TYPE_TRIAL),
            ))
            ->orderByDesc('schedule_date')
            ->orderBy('shift')
            ->paginate(7)
            ->withQueryString();

        $stockAvailability = app(SchWipStockAvailabilityService::class)->calculate();
        $scheduleService = app(SchWipScheduleService::class);
        foreach ($headers as $header) {
            $header->setAttribute(
                'stock_shortage_count',
                count($stockAvailability['shortages_by_header'][$header->wip_id] ?? []),
            );
            $header->setAttribute(
                'scrim_stock_shortage_count',
                count($stockAvailability['scrim_shortages_by_header'][$header->wip_id] ?? []),
            );
            $header->setAttribute(
                'can_permanently_delete',
                $header->archived_at !== null && $scheduleService->canPermanentlyDeleteSchedule($header),
            );
        }

        return view('sch-wip.index', [
            'headers' => $headers,
            'stockIndicators' => $stockAvailability['by_item'],
        ]);
    }

    public function export(SchWipHeader $header)
    {
        $header->load(['items' => fn ($query) => $query->orderBy('id')]);
        $printData = app(SchWipPrintFormatter::class)->prepare($header, $header->items);

        return (new SchWipExport($printData))->download('schedule-wip-'.$header->wip_id.'.xlsx');
    }

    public function exportPdf(SchWipHeader $header, PdfReport $pdf): Response
    {
        $items = $header->items()
            ->orderBy('id')
            ->limit($pdf->rowLimit() + 1)
            ->get();
        $pdf->assertRowCount($items->count());
        $header->setRelation('items', $items);
        $printData = app(SchWipPrintFormatter::class)->prepare($header, $items);
        $printData['groups'][0]['qr_code'] = ScheduleQrCode::dataUri((string) $header->wip_id);

        return Pdf::loadView('pdf.reports.sch-wip', [
            'groups' => $printData['groups'],
            'layout' => $printData['layout'],
        ])->setPaper('a4', 'landscape')->stream('schedule-wip-'.$header->wip_id.'.pdf');
    }

    public function importSchedule(Request $request, SchWipScheduleExcelImporter $importer): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:10240'],
        ]);
        $result = $importer->import($validated['file']->getRealPath());
        $regularItems = collect($result['items'])
            ->filter(fn (array $item): bool => $item['wip_type'] === SchWip::TYPE_REGULAR);
        $itemMasters = ItemMaster::query()
            ->whereIn(
                DB::raw('LOWER(TRIM(wip_code))'),
                $regularItems
                    ->pluck('wip_code')
                    ->map(fn (string $code): string => mb_strtolower(trim($code)))
                    ->unique(),
            )
            ->orderByDesc('id_barang')
            ->get([
                'id_barang',
                'wip_code',
                'foam_code',
                'foam_alt',
                'foam',
                'backing',
                'scrim_code',
                'scrim_width',
                'ft',
            ])
            ->unique(fn (ItemMaster $itemMaster): string => mb_strtolower(trim((string) $itemMaster->wip_code)))
            ->keyBy(fn (ItemMaster $itemMaster): string => mb_strtolower(trim((string) $itemMaster->wip_code)));

        $errors = [];
        foreach ($result['items'] as &$item) {
            if ($item['wip_type'] !== SchWip::TYPE_REGULAR) {
                unset($item['_excel_row']);

                continue;
            }

            $itemMaster = $itemMasters->get(mb_strtolower(trim($item['wip_code'])));
            if (! $itemMaster) {
                $errors[] = 'Baris Excel '.$item['_excel_row'].": WIP Code {$item['wip_code']} tidak ditemukan di Data Item Master.";

                continue;
            }

            try {
                $foamDetails = $this->parseFoamCode($itemMaster->foam_code);
            } catch (ValidationException) {
                $errors[] = 'Baris Excel '.$item['_excel_row'].": Format Foam Code WIP {$item['wip_code']} pada Data Item Master tidak sesuai.";

                continue;
            }

            $item = [
                ...$item,
                'wip_code' => $itemMaster->wip_code,
                'foam_code' => $itemMaster->foam_code,
                'foam_alt' => $this->nullableFoamAlt($itemMaster->foam_alt),
                'qty_foam_alt' => null,
                'type_foam' => $itemMaster->foam,
                ...$foamDetails,
                'scrim' => $itemMaster->backing,
                'scrim_code' => $itemMaster->scrim_code,
                'scrim_width' => $itemMaster->scrim_width,
                'wip_ft' => $itemMaster->ft,
            ];
            unset($item['_excel_row']);
        }
        unset($item);

        if ($errors !== []) {
            return response()->json([
                'message' => 'Periksa WIP Code pada file impor.',
                'errors' => $errors,
            ], 422);
        }

        return response()->json($result);
    }

    public function archiveSchedule(SchWipHeader $header)
    {
        DB::transaction(function () use ($header): void {
            $lockedHeader = SchWipHeader::query()->lockForUpdate()->findOrFail($header->wip_id);
            SchWipHeader::query()
                ->whereDate('schedule_date', $lockedHeader->schedule_date->toDateString())
                ->where('shift', $lockedHeader->shift)
                ->whereNull('archived_at')
                ->lockForUpdate()
                ->update(['archived_at' => now()]);
        });

        return redirect()->route('sch-wip.index')
            ->with('success', 'Jadwal WIP '.$header->wip_id.' berhasil diarsipkan. Riwayat dan data Warehouse WIP tetap tersimpan.');
    }

    public function restoreSchedule(SchWipHeader $header)
    {
        $restored = DB::transaction(function () use ($header): bool {
            $lockedHeader = SchWipHeader::query()->lockForUpdate()->findOrFail($header->wip_id);
            $headers = SchWipHeader::query()
                ->whereDate('schedule_date', $lockedHeader->schedule_date->toDateString())
                ->where('shift', $lockedHeader->shift)
                ->lockForUpdate();

            if ((clone $headers)->whereNull('archived_at')->exists()) {
                return false;
            }

            (clone $headers)
                ->whereNotNull('archived_at')
                ->update(['archived_at' => null]);

            return true;
        });

        if (! $restored) {
            return redirect()->route('sch-wip.index')
                ->with('error', 'Sudah ada jadwal aktif untuk tanggal dan shift ini. Arsipkan jadwal aktif terlebih dahulu sebelum memulihkan arsip.');
        }

        return redirect()->route('sch-wip.index')
            ->with('success', 'Jadwal WIP '.$header->wip_id.' berhasil dipulihkan dari arsip.');
    }

    public function permanentlyDeleteSchedule(SchWipHeader $header, SchWipScheduleService $service)
    {
        $wipId = $header->wip_id;
        $service->permanentlyDeleteSchedule($wipId);

        return redirect()->route('sch-wip.index', ['show_archived' => 1])
            ->with('success', 'Jadwal WIP '.$wipId.' dan seluruh revisinya berhasil dihapus permanen.');
    }

    public function create()
    {
        return view('sch-wip.form', [
            'initialItems' => [],
            'activityById' => [],
        ]);
    }

    public function downloadImportTemplate()
    {
        return (new SchWipScheduleImportTemplateExport)->download();
    }

    public function editSchedule(SchWipHeader $header)
    {
        if ($header->archived_at !== null) {
            return redirect()->route('sch-wip.index')
                ->with('error', 'Jadwal yang diarsipkan harus dipulihkan sebelum dapat direvisi.');
        }

        $latestHeaderId = SchWipHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->when(
                $header->shift === null,
                fn ($query) => $query->whereNull('shift'),
                fn ($query) => $query->where('shift', $header->shift),
            )
            ->whereNull('archived_at')
            ->orderByDesc('revisi')
            ->value('wip_id');
        if ($latestHeaderId !== $header->wip_id) {
            return redirect()->route('sch-wip.index')
                ->with('error', 'Jadwal ini sudah memiliki revisi yang lebih baru. Halaman diperbarui agar Anda mengedit data terbaru.');
        }

        $header->load(['items' => fn ($query) => $query->orderBy('id')]);

        $rowItems = $header->items->map(function (SchWip $item): array {
            $hasScans = $item->scans()->exists();
            $hasTrialUsages = $item->trialUsages()->exists();

            return [
                'id' => $item->id,
                'wip_type' => $item->wip_type,
                'wip_code' => $item->wip_code,
                'foam_code' => $item->foam_code,
                'foam_alt' => $item->foam_alt,
                'qty_foam_alt' => $item->qty_foam_alt,
                'type_foam' => $item->type_foam,
                'qty_foam' => $item->qty_foam,
                'width' => $item->width,
                'thickness' => $item->thickness,
                'scrim' => $item->scrim,
                'scrim_code' => $item->scrim_code,
                'scrim_width' => $item->scrim_width,
                'wip_ft' => $item->wip_ft,
                'roll' => $item->roll,
                'roll_alt' => $item->roll_alt,
                'meter' => $item->meter,
                'actual' => $item->actual,
                'keterangan' => $item->keterangan,
                'has_scans' => $hasScans,
                'has_trial_usages' => $hasTrialUsages,
                'has_activity' => false,
            ];
        })->all();
        $hasScheduleActivity = false;
        $activityById = collect($rowItems)->mapWithKeys(fn (array $item): array => [
            $item['id'] => [
                'has_scans' => $item['has_scans'],
                'has_trial_usages' => $item['has_trial_usages'],
                'has_activity' => $item['has_activity'],
            ],
        ])->all();

        return view('sch-wip.form', compact(
            'header',
            'rowItems',
            'hasScheduleActivity',
            'activityById',
        ));
    }

    public function itemMaster(string $wipCode)
    {
        $itemMaster = ItemMaster::query()
            ->whereRaw('LOWER(TRIM(wip_code)) = ?', [mb_strtolower(trim($wipCode))])
            ->orderByDesc('id_barang')
            ->first();

        if (! $itemMaster) {
            return response()->json(['message' => 'WIP code tidak ditemukan'], 404);
        }

        try {
            $foamDetails = $this->parseFoamCode($itemMaster->foam_code);
        } catch (ValidationException) {
            return response()->json(['message' => 'Format kode foam pada Data Item Master tidak sesuai. Periksa kembali data master.'], 422);
        }

        return response()->json([
            'wip_code' => $itemMaster->wip_code,
            'fabric_code' => $itemMaster->fabric_code,
            'foam_code' => $itemMaster->foam_code,
            'foam_alt' => $itemMaster->foam_alt,
            'type_foam' => $itemMaster->foam,
            'qty_foam' => $foamDetails['qty_foam'],
            'qty_foam_alt' => null,
            'width' => $foamDetails['width'],
            'thickness' => $foamDetails['thickness'],
            'scrim' => $itemMaster->backing,
            'scrim_code' => $itemMaster->scrim_code,
            'scrim_width' => $itemMaster->scrim_width,
            'wip_ft' => $itemMaster->ft,
        ]);
    }

    public function wipList()
    {
        $latestItemMasterIds = ItemMaster::query()
            ->selectRaw('MAX(id_barang)')
            ->whereNotNull('wip_code')
            ->whereRaw("TRIM(wip_code) <> ''")
            ->groupByRaw('LOWER(TRIM(wip_code))');

        $items = ItemMaster::query()
            ->whereIn('id_barang', $latestItemMasterIds)
            ->orderBy('wip_code')
            ->get(['wip_code', 'foam_code', 'foam_alt', 'foam']);

        return response()->json($items);
    }

    public function scrimSearch(Request $request)
    {
        $query = $request->query('q', '');
        if (! is_string($query) || trim($query) === '') {
            return response()->json([]);
        }
        $pattern = '%'.mb_strtolower(trim($query)).'%';
        $itemMasterCodes = DB::table('item_masters')
            ->whereNotNull('scrim_code')
            ->whereRaw("TRIM(scrim_code) <> ''")
            ->whereRaw('LOWER(scrim_code) LIKE ?', [$pattern])
            ->distinct()
            ->orderBy('scrim_code')
            ->limit(20)
            ->pluck('scrim_code');
        $warehouseCodes = DB::table('warehouse_scrims')
            ->whereNotNull('scrim_code')
            ->whereRaw("TRIM(scrim_code) <> ''")
            ->whereRaw('LOWER(scrim_code) LIKE ?', [$pattern])
            ->distinct()
            ->orderBy('scrim_code')
            ->limit(20)
            ->pluck('scrim_code');

        return response()->json($itemMasterCodes->merge($warehouseCodes)->unique()->take(20)->values());
    }

    public function stockPreview(Request $request, SchWipStockAvailabilityService $availabilityService)
    {
        $validated = $request->validate([
            'schedule_date' => ['required', 'date'],
            'shift' => ['nullable', 'string', 'max:50'],
            'source_header' => ['nullable', 'string', 'exists:sch_wip_headers,wip_id'],
            'items' => ['required', 'array'],
            'items.*.row_key' => ['required', 'string', 'max:20'],
            'items.*.wip_type' => ['required', 'in:REGULAR,TRIAL'],
            'items.*.wip_code' => ['nullable', 'string', 'max:255'],
            'items.*.foam_code' => ['nullable', 'string', 'max:255'],
            'items.*.foam_alt' => ['nullable', 'string', 'max:255'],
            'items.*.qty_foam' => ['nullable', 'numeric'],
            'items.*.qty_foam_alt' => ['nullable', 'numeric'],
            'items.*.roll' => ['nullable', 'integer', 'min:0'],
            'items.*.roll_alt' => ['nullable', 'integer', 'min:0'],
            'items.*.meter' => ['required', 'numeric', 'min:0'],
            'items.*.scrim_code' => ['nullable', 'string', 'max:255'],
            'items.*.scrim_width' => ['nullable', 'numeric'],
        ]);

        $sourceHeader = isset($validated['source_header'])
            ? SchWipHeader::query()->findOrFail($validated['source_header'])
            : null;
        if ($sourceHeader) {
            $latestHeaderId = SchWipHeader::query()
                ->whereDate('schedule_date', $sourceHeader->schedule_date->toDateString())
                ->when(
                    $sourceHeader->shift === null,
                    fn ($query) => $query->whereNull('shift'),
                    fn ($query) => $query->where('shift', $sourceHeader->shift),
                )
                ->whereNull('archived_at')
                ->orderByDesc('revisi')
                ->value('wip_id');
            if ($sourceHeader->archived_at !== null || $latestHeaderId !== $sourceHeader->wip_id) {
                return response()->json([
                    'message' => 'Jadwal memiliki revisi lebih baru. Muat ulang form sebelum melihat preview stok.',
                ], 409);
            }
        }

        $previewRows = array_map(fn (array $item): array => [
            'row_key' => $item['row_key'],
            'wip_type' => $item['wip_type'],
            'wip_code' => $item['wip_code'] ?? null,
            'foam_code' => $item['foam_code'] ?? null,
            'foam_alt' => $item['foam_alt'] ?? null,
            'qty_foam' => $item['qty_foam'] ?? null,
            'qty_foam_alt' => $item['qty_foam_alt'] ?? null,
            'roll' => $item['roll'] ?? null,
            'roll_alt' => $item['roll_alt'] ?? 0,
            'meter' => $item['meter'],
            'scrim_code' => $item['scrim_code'] ?? null,
            'scrim_width' => $item['scrim_width'] ?? null,
        ], $validated['items']);
        $availability = $availabilityService->calculate(
            previewRows: $previewRows,
            previewDate: $sourceHeader?->schedule_date->toDateString() ?? $validated['schedule_date'],
            previewShift: $sourceHeader?->shift ?? ($validated['shift'] ?? null),
        );

        $rows = [];
        $foamShortageRows = 0;
        $scrimShortageRows = 0;
        $count = count($previewRows);
        foreach ($previewRows as $index => $item) {
            $itemId = PHP_INT_MAX - $count + $index;
            $indicator = $availability['by_item'][$itemId] ?? [];
            $scrimIndicator = $indicator['scrim_stock'] ?? [];
            $foamShortage = (float) ($indicator['shortage'] ?? 0);
            $scrimShortage = (float) ($scrimIndicator['shortage'] ?? 0);
            $foamShortageRows += $foamShortage > 0 ? 1 : 0;
            $scrimShortageRows += $scrimShortage > 0 ? 1 : 0;

            $rows[] = [
                'row_key' => $item['row_key'],
                'foam' => trim((string) ($item['foam_code'] ?? '')) !== ''
                    || trim((string) ($item['foam_alt'] ?? '')) !== ''
                    ? [
                        'total_available' => (float) ($indicator['total_available'] ?? 0),
                        'available_before_row' => (float) ($indicator['available'] ?? 0),
                        'required' => (float) ($indicator['required'] ?? 0),
                        'shortage' => $foamShortage,
                        'is_short' => (bool) ($indicator['is_short'] ?? false),
                    ]
                    : null,
                'scrim' => trim((string) ($item['scrim_code'] ?? '')) !== ''
                    ? [
                        'total_available' => (float) ($scrimIndicator['total_available'] ?? 0),
                        'available_before_row' => (float) ($scrimIndicator['available'] ?? 0),
                        'required' => (float) ($scrimIndicator['required'] ?? 0),
                        'shortage' => $scrimShortage,
                        'is_short' => $scrimShortage > 0,
                    ]
                    : null,
            ];
        }

        return response()->json([
            'rows' => $rows,
            'summary' => [
                'foam_shortage_rows' => $foamShortageRows,
                'scrim_shortage_rows' => $scrimShortageRows,
                'checked_rows' => count($rows),
            ],
        ]);
    }

    public function store(Request $request, ?SchWipScheduleService $service = null)
    {
        $service = $service ?? app(SchWipScheduleService::class);
        $items = $request->input('items', []);
        $validated = $request->validate(
            SchWipScheduleStoreRequest::rulesFor(is_array($items) ? $items : []),
            SchWipScheduleStoreRequest::messagesFor(is_array($items) ? $items : []),
        );
        $validated['items'] = array_values($validated['items']);
        $details = $this->attributesForScheduleItems($validated['items']);

        $header = $service->create($validated, array_map(
            fn (array $detail): array => ['id' => null, 'attributes' => $detail],
            $details,
        ));

        return $this->scheduleSaveResponse(
            $header,
            'sch-wip.index',
            'Jadwal WIP '.$header->wip_id.' berhasil dibuat.',
        );
    }

    public function updateSchedule(Request $request, SchWipHeader $header, ?SchWipScheduleService $service = null)
    {
        $service = $service ?? app(SchWipScheduleService::class);
        $items = $request->input('items', []);
        $validated = $request->validate(
            SchWipScheduleUpdateRequest::rulesFor(is_array($items) ? $items : []),
            SchWipScheduleStoreRequest::messagesFor(is_array($items) ? $items : []),
        );
        $validated['items'] = array_values($validated['items']);

        $attributes = $this->attributesForScheduleItems($validated['items']);
        $sourceItems = $header->items()->get()->keyBy('id');
        $details = [];
        foreach ($validated['items'] as $index => $item) {
            $itemId = isset($item['id']) && is_numeric($item['id']) && (int) $item['id'] > 0
                ? (int) $item['id']
                : null;
            $sourceItem = $itemId !== null ? $sourceItems->get($itemId) : null;
            if ($sourceItem
                && $sourceItem->wip_type === SchWip::TYPE_REGULAR
                && $item['wip_type'] === SchWip::TYPE_REGULAR
                && mb_strtoupper(trim((string) $sourceItem->wip_code))
                    === mb_strtoupper(trim((string) $item['wip_code']))
                && (int) $sourceItem->roll === (int) ($attributes[$index]['roll'] ?? 0)) {
                $attributes[$index]['meter'] = $sourceItem->meter;
            }

            $details[] = [
                'id' => $itemId,
                'attributes' => $attributes[$index],
            ];
        }

        $destinationHeader = $service->revise($header, $validated, $details);

        return $this->scheduleSaveResponse(
            $destinationHeader,
            'sch-wip.index',
            'Revisi jadwal WIP '.$destinationHeader->wip_id.' berhasil disimpan.',
            $header,
        );
    }

    public function edit(SchWip $schWip)
    {
        $schWip->load('header');

        return redirect()->route('sch-wip.schedule.edit', $schWip->header);
    }

    public function update(Request $request, SchWip $schWip, ?SchWipScheduleService $service = null)
    {
        $service = $service ?? app(SchWipScheduleService::class);
        $schWip->load('header');
        $type = $request->input('wip_type');
        $validated = $request->validate([
            'wip_type' => ['required', 'in:REGULAR,TRIAL'],
            'wip_code' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'string'] : ['required', 'string'],
            'foam_code' => $type === SchWip::TYPE_TRIAL ? ['required', 'string', 'max:255'] : ['nullable', 'string'],
            'foam_alt' => ['nullable', 'string', 'max:255', 'different:foam_code'],
            'type_foam' => $type === SchWip::TYPE_TRIAL ? ['required', 'string', 'max:255'] : ['nullable', 'string'],
            'qty_foam' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'qty_foam_alt' => ['nullable', 'numeric', 'min:0.01'],
            'width' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'thickness' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'scrim' => ['nullable', 'string'],
            'scrim_code' => ['nullable', 'string', 'max:255'],
            'scrim_width' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'wip_ft' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'roll' => ['nullable', 'integer', 'min:0'],
            'roll_alt' => ['nullable', 'integer', 'min:0'],
            'meter' => $type === SchWip::TYPE_TRIAL
                ? ['required', 'numeric', 'min:0.01']
                : ['nullable', 'numeric', 'min:0'],
            'actual' => ['nullable', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string'],
        ], [
            'foam_code.required' => 'Foam Code wajib diisi untuk TRIAL.',
            'foam_alt.different' => 'Foam Alt tidak boleh sama dengan Foam Code.',
            'foam_alt.max' => 'Foam Alt maksimal 255 karakter.',
            'qty_foam_alt.numeric' => 'Qty Foam Alt harus berupa angka.',
            'qty_foam_alt.min' => 'Qty Foam Alt minimal 0,01 m.',
            'roll_alt.integer' => 'Roll Alt harus berupa bilangan bulat.',
            'roll_alt.min' => 'Roll Alt minimal 0.',
            'type_foam.required' => 'Type Foam wajib diisi untuk TRIAL.',
            'meter.required' => 'Meter wajib diisi untuk TRIAL.',
            'meter.min' => 'Meter minimal 0,01 untuk TRIAL.',
            'qty_foam.numeric' => 'Qty Foam harus berupa angka.',
            'width.numeric' => 'Width harus berupa angka.',
            'thickness.numeric' => 'Thickness harus berupa angka.',
            'scrim_width.numeric' => 'Scrim Width harus berupa angka.',
            'wip_ft.numeric' => 'FT harus berupa angka.',
        ]);

        $attributes = $this->attributesForScheduleItems([$validated])[0];
        $header = $schWip->header()->with('items')->firstOrFail();
        $itemFields = array_flip((new SchWip)->getFillable());
        unset($itemFields['schwip_id']);
        $details = $header->items->map(fn (SchWip $item): array => [
            'id' => $item->id,
            'attributes' => array_intersect_key($item->getAttributes(), $itemFields),
        ])->all();

        foreach ($details as &$detail) {
            if ($detail['id'] === $schWip->id) {
                $detail['attributes'] = $attributes;
                break;
            }
        }
        unset($detail);

        $updatedHeader = $service->revise($header, $validated, $details);

        return $this->scheduleSaveResponse(
            $updatedHeader,
            'sch-wip.index',
            'Revisi jadwal WIP '.$updatedHeader->wip_id.' berhasil disimpan.',
            $header,
        );
    }

    public function destroy(SchWip $schWip, ?SchWipScheduleService $service = null)
    {
        $service = $service ?? app(SchWipScheduleService::class);
        $header = $schWip->header()->with('items')->firstOrFail();
        $itemFields = array_flip((new SchWip)->getFillable());
        unset($itemFields['schwip_id']);
        $details = $header->items
            ->reject(fn (SchWip $item): bool => $item->id === $schWip->id)
            ->map(fn (SchWip $item): array => [
                'id' => $item->id,
                'attributes' => array_intersect_key($item->getAttributes(), $itemFields),
            ])
            ->values()
            ->all();
        $newHeader = $service->revise($header, [
            'schedule_date' => $header->schedule_date->toDateString(),
            'shift' => $header->shift,
        ], $details);

        return $this->scheduleSaveResponse(
            $newHeader,
            'sch-wip.index',
            'Revisi jadwal WIP '.$newHeader->wip_id.' berhasil disimpan.',
            $header,
        );
    }

    private function scheduleSaveResponse(
        SchWipHeader $header,
        string $route,
        string $successMessage,
        ?SchWipHeader $previousHeader = null,
    ) {
        $availabilityService = app(SchWipStockAvailabilityService::class);
        $availability = $availabilityService->calculate($header);
        $previousAvailability = $previousHeader
            ? $availabilityService->calculate($previousHeader)
            : null;
        $currentItems = SchWip::query()
            ->whereIn('id', array_keys($availability['by_item']))
            ->get()
            ->keyBy('id');
        $previousItems = $previousAvailability
            ? SchWip::query()
                ->whereIn('id', array_keys($previousAvailability['by_item']))
                ->get()
                ->keyBy('id')
            : collect();
        $sourceItems = $previousHeader?->items()->get() ?? collect();
        $currentSourceItems = $currentItems
            ->filter(fn (SchWip $item): bool => $item->schwip_id === $header->wip_id)
            ->values();
        $sourceMatches = $this->matchRevisionItems($sourceItems, $currentSourceItems);
        $foamShortages = [];
        $scrimShortages = [];

        foreach ($availability['by_item'] as $itemId => $currentIndicator) {
            $item = $currentItems->get($itemId);
            if (! $item) {
                continue;
            }

            $previousItem = null;
            $itemChanged = false;
            if ($previousHeader && $item->schwip_id === $header->wip_id) {
                $match = $sourceMatches[$item->id] ?? null;
                $previousItem = $match['item'] ?? null;
                $itemChanged = ! $match || $match['changed'];
            } elseif ($previousAvailability && $previousItems->has($item->id)) {
                $previousItem = $previousItems->get($item->id);
            } elseif (! $previousHeader && $item->schwip_id !== $header->wip_id) {
                continue;
            }

            $previousIndicator = $previousItem
                ? ($previousAvailability['by_item'][$previousItem->id] ?? [])
                : [];
            $foamShortage = (float) ($currentIndicator['shortage'] ?? 0);
            $previousFoamShortage = (float) ($previousIndicator['shortage'] ?? 0);
            $foamShortageIncreased = $foamShortage > $previousFoamShortage;
            if ($foamShortage > 0 && ($previousHeader === null || $itemChanged || $foamShortageIncreased)) {
                $foamShortages[] = [
                    'foam_code' => trim((string) $item->foam_code) !== '' ? $item->foam_code : '-',
                    'wip_code' => trim((string) $item->wip_code) !== '' ? $item->wip_code : '-',
                    'label' => $currentIndicator['label'],
                    'shortage' => $foamShortage,
                ];
            }

            $scrimIndicator = $currentIndicator['scrim_stock'] ?? [];
            $previousScrimIndicator = $previousIndicator['scrim_stock'] ?? [];
            $scrimShortage = (float) ($scrimIndicator['shortage'] ?? 0);
            $previousScrimShortage = (float) ($previousScrimIndicator['shortage'] ?? 0);
            $scrimShortageIncreased = $scrimShortage > $previousScrimShortage;
            if ($scrimShortage > 0 && ($previousHeader === null || $itemChanged || $scrimShortageIncreased)) {
                $scrimShortages[] = [
                    'scrim_code' => trim((string) $item->scrim_code) !== '' ? $item->scrim_code : '-',
                    'wip_code' => trim((string) $item->wip_code) !== '' ? $item->wip_code : '-',
                    'label' => $scrimIndicator['label'] ?? '-',
                    'shortage' => $scrimShortage,
                ];
            }
        }

        $redirect = redirect()->route($route);

        if ($foamShortages !== [] || $scrimShortages !== []) {
            return $redirect->with('stockWarning', [
                'header' => $header->wip_id,
                'foam' => $foamShortages,
                'scrim' => $scrimShortages,
                'items' => [
                    ...array_map(fn (array $item): array => [...$item, 'type' => 'foam'], $foamShortages),
                    ...array_map(fn (array $item): array => [...$item, 'type' => 'scrim'], $scrimShortages),
                ],
            ]);
        }

        return $redirect->with('success', $successMessage);
    }

    /**
     * @return array<int, array{item: SchWip, changed: bool}>
     */
    private function matchRevisionItems($sourceItems, $currentItems): array
    {
        $sourceCounts = $sourceItems->countBy(fn (SchWip $item): string => $this->normalizeMatchValue($item->wip_code));
        $currentCounts = $currentItems->countBy(fn (SchWip $item): string => $this->normalizeMatchValue($item->wip_code));
        $sourceByIdentity = $sourceItems->groupBy(fn (SchWip $item): string => $this->revisionItemIdentity($item));
        $matches = [];

        foreach ($currentItems as $currentItem) {
            $wipCode = $this->normalizeMatchValue($currentItem->wip_code);
            $identity = $this->revisionItemIdentity($currentItem);
            $candidates = $sourceByIdentity->get($identity, collect());
            if ($wipCode === ''
                || $sourceCounts->get($wipCode, 0) !== 1
                || $currentCounts->get($wipCode, 0) !== 1
                || $candidates->count() !== 1) {
                $matches[$currentItem->id] = null;

                continue;
            }

            $sourceItem = $candidates->first();
            $comparedFields = [
                'wip_type', 'wip_code', 'foam_code', 'foam_alt', 'qty_foam', 'qty_foam_alt',
                'roll', 'roll_alt', 'meter', 'scrim_code', 'scrim_width',
            ];
            $changed = false;
            foreach ($comparedFields as $field) {
                if ($this->normalizeRevisionValue($field, $sourceItem->{$field})
                    !== $this->normalizeRevisionValue($field, $currentItem->{$field})) {
                    $changed = true;
                    break;
                }
            }

            $matches[$currentItem->id] = [
                'item' => $sourceItem,
                'changed' => $changed,
            ];
        }

        return $matches;
    }

    private function revisionItemIdentity(SchWip $item): string
    {
        return implode('|', [
            $this->normalizeMatchValue($item->wip_type),
            $this->normalizeMatchValue($item->wip_code),
            $this->normalizeMatchValue($item->foam_code),
        ]);
    }

    private function normalizeMatchValue(mixed $value): string
    {
        if ($value === null || trim((string) $value) === '') {
            return '';
        }

        return mb_strtoupper(trim((string) $value));
    }

    private function normalizeRevisionValue(string $field, mixed $value): string
    {
        if ($value === null || trim((string) $value) === '') {
            return '';
        }

        return in_array($field, [
            'qty_foam', 'qty_foam_alt', 'roll', 'roll_alt', 'meter', 'scrim_width',
        ], true) && is_numeric($value)
            ? (string) (float) $value
            : $this->normalizeMatchValue($value);
    }

    /**
     * Decode quantity, width, and thickness from the fixed Item Master foam-code segments.
     *
     * @return array{qty_foam: ?string, width: ?string, thickness: ?string}
     */
    private function parseFoamCode(?string $foamCode): array
    {
        if ($foamCode === null || trim($foamCode) === '') {
            return [
                'qty_foam' => null,
                'width' => null,
                'thickness' => null,
            ];
        }

        if (! preg_match('/^[A-Z0-9]+?(\d{3})(\d{4})(\d+(?:\.\d+)?)$/i', trim($foamCode), $matches)) {
            throw ValidationException::withMessages([
                'foam_code' => 'Format foam_code tidak valid.',
            ]);
        }

        $qtyFoam = (int) $matches[1];

        return [
            'qty_foam' => (string) $qtyFoam,
            'width' => $matches[2],
            'thickness' => $matches[3],
        ];
    }

    private function attributesForScheduleItems(array $items): array
    {
        $regularItems = [];
        foreach ($items as $index => $item) {
            if ($item['wip_type'] === SchWip::TYPE_REGULAR) {
                if (mb_strtoupper(trim((string) ($item['wip_code'] ?? ''))) === SchWip::TYPE_TRIAL) {
                    throw ValidationException::withMessages([
                        "items.$index.wip_code" => 'Baris '.($index + 1).': WIP Code TRIAL hanya dapat digunakan pada baris bertipe TRIAL.',
                    ]);
                }
                $regularItems[$index] = $item;
            }
        }

        $regularAttributes = $this->regularAttributes($regularItems);
        $details = [];
        foreach ($items as $index => $item) {
            $attributes = $item['wip_type'] === SchWip::TYPE_TRIAL
                ? $this->trialAttributes($item)
                : $regularAttributes[$index];
            if ($item['wip_type'] === SchWip::TYPE_REGULAR) {
                $quantity = $attributes['qty_foam'] ?? null;
                $rolls = $attributes['roll'] ?? null;
                $attributes['meter'] = is_numeric($quantity) && is_numeric($rolls)
                    ? (float) $quantity * (int) $rolls
                    : null;
            }
            $rollAlt = (int) ($attributes['roll_alt'] ?? 0);
            $roll = $attributes['roll'] ?? null;
            if ($item['wip_type'] === SchWip::TYPE_TRIAL && (int) ($item['roll_alt'] ?? 0) > 0) {
                throw ValidationException::withMessages([
                    "items.$index.roll_alt" => 'Baris '.($index + 1).': Roll Alt tidak berlaku untuk TRIAL.',
                ]);
            }
            if ($rollAlt > 0 && ($roll === null || $rollAlt > (int) $roll)) {
                throw ValidationException::withMessages([
                    "items.$index.roll_alt" => 'Baris '.($index + 1).': Roll Alt tidak boleh melebihi Roll total.',
                ]);
            }
            if ($rollAlt > 0 && $this->normalizedFoamCode($attributes['foam_alt'] ?? null) === '') {
                throw ValidationException::withMessages([
                    "items.$index.roll_alt" => 'Baris '.($index + 1).': Roll Alt harus 0 jika Foam Alt kosong.',
                ]);
            }
            if ($this->normalizedFoamCode($attributes['foam_alt'] ?? null) !== ''
                && $this->normalizedFoamCode($attributes['foam_alt'] ?? null) === $this->normalizedFoamCode($attributes['foam_code'] ?? null)) {
                throw ValidationException::withMessages([
                    "items.$index.foam_alt" => 'Baris '.($index + 1).': Foam Alt tidak boleh sama dengan Foam Code.',
                ]);
            }
            $attributes['wip_type'] = $item['wip_type'];
            $details[$index] = $attributes;
        }

        return $details;
    }

    private function regularAttributes(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $codes = collect($items)->pluck('wip_code');
        $itemMasters = ItemMaster::query()
            ->whereIn(
                DB::raw('LOWER(TRIM(wip_code))'),
                $codes->map(fn ($code) => mb_strtolower(trim($code)))->unique()
            )
            ->orderByDesc('id_barang')
            ->get(['id_barang', 'wip_code', 'foam_code', 'foam_alt', 'foam', 'backing', 'scrim_code', 'scrim_width', 'ft'])
            ->unique(fn (ItemMaster $itemMaster) => mb_strtolower(trim($itemMaster->wip_code)))
            ->keyBy(fn (ItemMaster $itemMaster) => mb_strtolower(trim($itemMaster->wip_code)));

        $details = [];
        foreach ($items as $index => $item) {
            $itemMaster = $itemMasters->get(mb_strtolower(trim($item['wip_code'])));
            if (! $itemMaster) {
                throw ValidationException::withMessages([
                    "items.$index.wip_code" => 'Baris '.($index + 1).': Kode WIP tidak ditemukan di Data Item Master.',
                ]);
            }

            try {
                $foamDetails = $this->parseFoamCode($itemMaster->foam_code);
            } catch (ValidationException) {
                throw ValidationException::withMessages([
                    "items.$index.wip_code" => 'Baris '.($index + 1).': Format kode foam pada Data Item Master tidak sesuai. Periksa kembali data master.',
                ]);
            }

            $details[$index] = [
                'wip_type' => SchWip::TYPE_REGULAR,
                'wip_code' => $itemMaster->wip_code,
                'roll' => $item['roll'] ?? null,
                'roll_alt' => $item['roll_alt'] ?? 0,
                'actual' => $item['actual'] ?? null,
                'keterangan' => $item['keterangan'] ?? null,
                'foam_code' => $itemMaster->foam_code,
                'foam_alt' => $this->nullableFoamAlt(
                    array_key_exists('foam_alt', $item) ? $item['foam_alt'] : $itemMaster->foam_alt,
                ),
                'qty_foam_alt' => $this->nullableFoamAlt($item['qty_foam_alt'] ?? null),
                ...$foamDetails,
                'type_foam' => $itemMaster->foam,
                'scrim' => $itemMaster->backing,
                'scrim_code' => array_key_exists('scrim_code', $item)
                    ? $item['scrim_code']
                    : $itemMaster->scrim_code,
                'scrim_width' => $itemMaster->scrim_width,
                'wip_ft' => $itemMaster->ft,
            ];
        }

        return $details;
    }

    private function trialAttributes(array $item): array
    {
        return [
            'wip_type' => SchWip::TYPE_TRIAL,
            'wip_code' => SchWip::TYPE_TRIAL,
            'foam_code' => mb_strtoupper(trim($item['foam_code'])),
            'foam_alt' => $this->nullableFoamAlt($item['foam_alt'] ?? null),
            'qty_foam_alt' => null,
            'type_foam' => trim($item['type_foam']),
            'qty_foam' => $item['qty_foam'] ?? null,
            'width' => $item['width'] ?? null,
            'thickness' => $item['thickness'] ?? null,
            'scrim' => $item['scrim'] ?? null,
            'scrim_code' => $item['scrim_code'] ?? null,
            'scrim_width' => $item['scrim_width'] ?? null,
            'wip_ft' => $item['wip_ft'] ?? null,
            'roll' => $item['roll'] ?? null,
            'roll_alt' => 0,
            'meter' => $item['meter'] ?? null,
            'actual' => $item['actual'] ?? null,
            'keterangan' => $item['keterangan'] ?? null,
        ];
    }

    private function normalizedFoamCode(?string $foamCode): string
    {
        return mb_strtoupper(trim((string) $foamCode));
    }

    private function nullableFoamAlt(mixed $foamAlt): ?string
    {
        $foamAlt = trim((string) ($foamAlt ?? ''));

        return $foamAlt === '' ? null : $foamAlt;
    }
}
