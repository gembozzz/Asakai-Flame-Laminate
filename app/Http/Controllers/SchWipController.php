<?php

namespace App\Http\Controllers;

use App\Exports\SchWipExport;
use App\Http\Requests\SchWipScheduleStoreRequest;
use App\Http\Requests\SchWipScheduleUpdateRequest;
use App\Models\ItemMaster;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Services\SchWipScheduleService;
use App\Services\SchWipStockAvailabilityService;
use App\Support\PdfReport;
use App\Support\ScheduleShift;
use App\Support\ScheduleQrCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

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
        foreach ($headers as $header) {
            $header->setAttribute(
                'stock_shortage_count',
                count($stockAvailability['shortages_by_header'][$header->wip_id] ?? []),
            );
            $header->setAttribute(
                'scrim_stock_shortage_count',
                count($stockAvailability['scrim_shortages_by_header'][$header->wip_id] ?? []),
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
        $stockIndicators = app(SchWipStockAvailabilityService::class)->calculate()['by_item'];

        return Excel::download(
            new SchWipExport($header, $stockIndicators),
            'schedule-wip-'.$header->wip_id.'.xlsx'
        );
    }

    public function exportPdf(SchWipHeader $header, PdfReport $pdf): \Symfony\Component\HttpFoundation\Response
    {
        $items = $header->items()
            ->orderBy('id')
            ->limit($pdf->rowLimit() + 1)
            ->get();
        $pdf->assertRowCount($items->count());
        $header->setRelation('items', $items);
        $stockIndicators = app(SchWipStockAvailabilityService::class)->calculate()['by_item'];

        return $pdf->stream('pdf.reports.sch-wip', [
            'filters' => ['date' => $header->schedule_date->format('Y-m-d')],
            'header' => $header,
            'qrCode' => ScheduleQrCode::dataUri((string) $header->wip_id),
            'stockIndicators' => $stockIndicators,
            'summary' => [
                'Jumlah WIP' => $items->count(),
                'Total roll' => (float) $items->sum('roll'),
                'Total meter' => (float) $items->sum('meter'),
            ],
        ], 'Schedule WIP '.$header->wip_id);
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

    public function create()
    {
        return view('sch-wip.form', [
            'initialItems' => [],
            'activityById' => [],
        ]);
    }

    public function editSchedule(SchWipHeader $header)
    {
        if ($header->archived_at !== null) {
            return redirect()->route('sch-wip.index')
                ->with('error', 'Jadwal yang diarsipkan harus dipulihkan sebelum dapat direvisi.');
        }

        $header->load(['items' => fn ($query) => $query->orderBy('id')]);

        $rowItems = $header->items->map(function (SchWip $item): array {
            $hasScans = $item->scans()->exists();
            $hasTrialUsages = $item->trialUsages()->exists();
            $hasActivity = $hasScans || $hasTrialUsages || $item->warehouseWips()->exists();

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
                'has_activity' => $hasActivity,
            ];
        })->all();
        $hasScheduleActivity = collect($rowItems)->contains('has_activity', true);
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
        $details = [];
        foreach ($validated['items'] as $index => $item) {
            $details[] = [
                'id' => isset($item['id']) && is_numeric($item['id']) && (int) $item['id'] > 0
                    ? (int) $item['id']
                    : null,
                'attributes' => $attributes[$index],
            ];
        }

        $destinationHeader = $service->revise($header, $validated, $details);

        return $this->scheduleSaveResponse(
            $destinationHeader,
            'sch-wip.index',
            'Revisi jadwal WIP '.$destinationHeader->wip_id.' berhasil dibuat.',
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
            'schedule_date' => ['required', 'date'],
            'shift' => ['required', 'string', Rule::in(ScheduleShift::OPTIONS)],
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
            'shift.required' => 'Shift wajib dipilih.',
            'shift.in' => 'Shift harus Shift 1 atau Shift 2.',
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
            'Revisi jadwal WIP '.$updatedHeader->wip_id.' berhasil dibuat.',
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

        return redirect()->route('sch-wip.index')
            ->with('success', 'Revisi jadwal WIP '.$newHeader->wip_id.' berhasil dibuat.');
    }

    private function scheduleSaveResponse(SchWipHeader $header, string $route, string $successMessage)
    {
        $availability = app(SchWipStockAvailabilityService::class)->calculate();
        $shortages = $availability['shortages_by_header'][$header->wip_id] ?? [];
        $scrimShortages = $availability['scrim_shortages_by_header'][$header->wip_id] ?? [];
        $redirect = redirect()->route($route);

        if ($shortages !== [] || $scrimShortages !== []) {
            return $redirect->with('stockWarning', [
                'header' => $header->wip_id,
                'items' => [
                    ...array_map(fn (array $item): array => [...$item, 'type' => 'foam'], $shortages),
                    ...array_map(fn (array $item): array => [...$item, 'type' => 'scrim'], $scrimShortages),
                ],
            ]);
        }

        return $redirect->with('success', $successMessage);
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
