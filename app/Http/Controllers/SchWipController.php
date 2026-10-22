<?php

namespace App\Http\Controllers;

use App\Exports\SchWipExport;
use App\Http\Requests\SchWipScheduleStoreRequest;
use App\Http\Requests\SchWipScheduleUpdateRequest;
use App\Models\ItemMaster;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Services\SchWipStockAvailabilityService;
use App\Support\PdfReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        ]);

        $start = $request->input('start_date');
        $end = $request->input('end_date');

        $headers = SchWipHeader::query()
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

        return view('sch-wip.sch-wip', [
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
            'stockIndicators' => $stockIndicators,
            'summary' => [
                'Jumlah WIP' => $items->count(),
                'Total roll' => (float) $items->sum('roll'),
                'Total meter' => (float) $items->sum('meter'),
            ],
        ], 'Schedule WIP '.$header->wip_id);
    }

    public function destroySchedule(SchWipHeader $header)
    {
        DB::transaction(function () use ($header): void {
            $lockedHeader = SchWipHeader::query()->lockForUpdate()->findOrFail($header->wip_id);
            foreach ($lockedHeader->items()->lockForUpdate()->get() as $item) {
                $this->assertNoJoinActivity($item);
            }
            $lockedHeader->delete();
        });

        return redirect()->route('sch-wip.index')
            ->with('success', 'Jadwal WIP '.$header->wip_id.' berhasil dihapus.');
    }

    public function create()
    {
        return view('sch-wip.sch-wip-create', ['initialItems' => []]);
    }

    public function editSchedule(SchWipHeader $header)
    {
        $header->load(['items' => fn ($query) => $query->orderBy('id')]);

        $rowItems = $header->items->map(fn (SchWip $item): array => [
            'id' => $item->id,
            'wip_type' => $item->wip_type,
            'wip_code' => $item->wip_code,
            'foam_code' => $item->foam_code,
            'foam_alt' => $item->foam_alt,
            'type_foam' => $item->type_foam,
            'qty_foam' => $item->qty_foam,
            'width' => $item->width,
            'thickness' => $item->thickness,
            'scrim' => $item->scrim,
            'scrim_code' => $item->scrim_code,
            'scrim_width' => $item->scrim_width,
            'wip_ft' => $item->wip_ft,
            'roll' => $item->roll,
            'meter' => $item->meter,
            'actual' => $item->actual,
            'keterangan' => $item->keterangan,
            'has_scans' => $item->scans()->exists(),
            'has_trial_usages' => $item->trialUsages()->exists(),
        ])->all();

        return view('sch-wip.sch-wip-create', compact('header', 'rowItems'));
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
            'foam_code' => $itemMaster->foam_code,
            'foam_alt' => $itemMaster->foam_alt,
            'type_foam' => $itemMaster->foam,
            'qty_foam' => $foamDetails['qty_foam'],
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

    public function store(Request $request)
    {
        $items = $request->input('items', []);
        $validated = $request->validate(
            SchWipScheduleStoreRequest::rulesFor(is_array($items) ? $items : []),
            SchWipScheduleStoreRequest::messagesFor(is_array($items) ? $items : []),
        );
        $validated['items'] = array_values($validated['items']);
        $details = $this->attributesForScheduleItems($validated['items']);

        DB::transaction(function () use ($validated, $details): void {
            $header = SchWipHeader::firstOrCreate(['schedule_date' => $validated['schedule_date']]);

            foreach ($details as $detail) {
                $header->items()->create($detail);
            }
        });

        $header = SchWipHeader::query()
            ->whereDate('schedule_date', $validated['schedule_date'])
            ->firstOrFail();

        return $this->scheduleSaveResponse(
            $header,
            'sch-wip.create',
            'Jadwal WIP berhasil disimpan.',
        );
    }

    public function updateSchedule(Request $request, SchWipHeader $header)
    {
        $items = $request->input('items', []);
        $validated = $request->validate(
            SchWipScheduleUpdateRequest::rulesFor(is_array($items) ? $items : []),
            SchWipScheduleStoreRequest::messagesFor(is_array($items) ? $items : []),
        );
        $validated['items'] = array_values($validated['items']);

        $existingItems = $header->items()->get()->keyBy('id');
        $submittedIds = collect($validated['items'])
            ->pluck('id')
            ->filter()
            ->map(fn ($id): int => (int) $id);

        if ($submittedIds->diff($existingItems->keys())->isNotEmpty()) {
            throw ValidationException::withMessages([
                'items' => 'Baris WIP yang dipilih tidak termasuk dalam jadwal ini.',
            ]);
        }

        $attributes = $this->attributesForScheduleItems($validated['items']);
        $details = [];
        foreach ($validated['items'] as $index => $item) {
            $details[] = [
                'id' => isset($item['id']) ? (int) $item['id'] : null,
                'attributes' => $attributes[$index],
                'index' => $index,
            ];
        }

        DB::transaction(function () use ($validated, $header, $existingItems, $submittedIds, $details): void {
            $lockedItems = $header->items()->lockForUpdate()->get()->keyBy('id');
            foreach ($lockedItems as $existing) {
                if (! $submittedIds->contains((int) $existing->id)) {
                    $this->assertNoJoinActivity($existing);
                }
            }

            foreach ($details as $detail) {
                if ($detail['id'] === null) {
                    continue;
                }

                $existing = $lockedItems->get($detail['id']);
                if (! $existing) {
                    throw ValidationException::withMessages([
                        'items' => 'Baris WIP yang dipilih tidak termasuk dalam jadwal ini.',
                    ]);
                }
                if ($existing->schwip_id !== $header->wip_id) {
                    throw ValidationException::withMessages([
                        'items' => 'Baris WIP yang dipilih tidak termasuk dalam jadwal ini.',
                    ]);
                }

                $hasScans = $existing->scans()->exists();
                $hasTrialUsages = $existing->trialUsages()->exists();
                $hasActivity = $hasScans || $hasTrialUsages;
                if ($hasActivity && $existing->wip_type !== $detail['attributes']['wip_type']) {
                    throw ValidationException::withMessages([
                        "items.{$detail['index']}.wip_type" => 'Baris '.($detail['index'] + 1).': Tipe tidak dapat diubah karena baris ini sudah memiliki pemakaian Join Foam.',
                    ]);
                }
                if ($hasActivity
                    && $this->normalizedFoamCode($existing->foam_code) !== $this->normalizedFoamCode($detail['attributes']['foam_code'] ?? null)) {
                    throw ValidationException::withMessages([
                        "items.{$detail['index']}.foam_code" => 'Baris '.($detail['index'] + 1).': Foam Code tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                    ]);
                }
                if ($hasActivity
                    && $this->normalizedFoamCode($existing->foam_alt) !== $this->normalizedFoamCode($detail['attributes']['foam_alt'] ?? null)) {
                    throw ValidationException::withMessages([
                        "items.{$detail['index']}.foam_alt" => 'Baris '.($detail['index'] + 1).': Foam Alt tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                    ]);
                }
                if ($hasActivity
                    && (float) $existing->qty_foam !== (float) ($detail['attributes']['qty_foam'] ?? 0)) {
                    throw ValidationException::withMessages([
                        "items.{$detail['index']}.qty_foam" => 'Baris '.($detail['index'] + 1).': Qty Foam tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                    ]);
                }
                if ($hasActivity
                    && trim((string) $existing->scrim_code) !== trim((string) ($detail['attributes']['scrim_code'] ?? ''))) {
                    throw ValidationException::withMessages([
                        "items.{$detail['index']}.scrim_code" => 'Baris '.($detail['index'] + 1).': Scrim Code tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                    ]);
                }
            }

            $oldWipId = $header->wip_id;
            $newHeader = $header->schedule_date->toDateString() === $validated['schedule_date']
                ? $header
                : SchWipHeader::firstOrCreate(['schedule_date' => $validated['schedule_date']]);

            foreach ($details as $detail) {
                if ($detail['id'] !== null) {
                    $lockedItems->get($detail['id'])->update([
                        'schwip_id' => $newHeader->wip_id,
                        ...$detail['attributes'],
                    ]);

                    continue;
                }

                $newHeader->items()->create($detail['attributes']);
            }

            $header->items()
                ->whereIn('id', $existingItems->keys())
                ->whereNotIn('id', $submittedIds->all())
                ->delete();

            if ($oldWipId !== $newHeader->wip_id && ! $header->items()->exists()) {
                $header->delete();
            }
        });

        $destinationHeader = SchWipHeader::query()
            ->whereDate('schedule_date', $validated['schedule_date'])
            ->firstOrFail();

        return $this->scheduleSaveResponse(
            $destinationHeader,
            'sch-wip.index',
            'Jadwal WIP '.$destinationHeader->wip_id.' berhasil diperbarui.',
        );
    }

    public function edit(SchWip $schWip)
    {
        $schWip->load('header');

        return redirect()->route('sch-wip.schedule.edit', $schWip->header);
    }

    public function update(Request $request, SchWip $schWip)
    {
        $schWip->load('header');
        $type = $request->input('wip_type');
        $validated = $request->validate([
            'schedule_date' => ['required', 'date'],
            'wip_type' => ['required', 'in:REGULAR,TRIAL'],
            'wip_code' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'string'] : ['required', 'string'],
            'foam_code' => $type === SchWip::TYPE_TRIAL ? ['required', 'string', 'max:255'] : ['nullable', 'string'],
            'foam_alt' => ['nullable', 'string', 'max:255', 'different:foam_code'],
            'type_foam' => $type === SchWip::TYPE_TRIAL ? ['required', 'string', 'max:255'] : ['nullable', 'string'],
            'qty_foam' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'width' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'thickness' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'scrim' => ['nullable', 'string'],
            'scrim_code' => ['nullable', 'string', 'max:255'],
            'scrim_width' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'wip_ft' => $type === SchWip::TYPE_TRIAL ? ['nullable', 'numeric'] : ['nullable'],
            'roll' => ['nullable', 'integer', 'min:0'],
            'meter' => $type === SchWip::TYPE_TRIAL
                ? ['required', 'numeric', 'min:0.01']
                : ['nullable', 'numeric', 'min:0'],
            'actual' => ['nullable', 'numeric', 'min:0'],
            'keterangan' => ['nullable', 'string'],
        ], [
            'foam_code.required' => 'Foam Code wajib diisi untuk TRIAL.',
            'foam_alt.different' => 'Foam Alt tidak boleh sama dengan Foam Code.',
            'foam_alt.max' => 'Foam Alt maksimal 255 karakter.',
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
        DB::transaction(function () use ($validated, $schWip, $attributes): void {
            $lockedItem = SchWip::query()->lockForUpdate()->findOrFail($schWip->getKey());
            $hasScans = $lockedItem->scans()->exists();
            $hasTrialUsages = $lockedItem->trialUsages()->exists();
            $hasActivity = $hasScans || $hasTrialUsages;
            if ($hasActivity && $lockedItem->wip_type !== $attributes['wip_type']) {
                throw ValidationException::withMessages([
                    'wip_type' => 'Tipe tidak dapat diubah karena baris ini sudah memiliki pemakaian Join Foam.',
                ]);
            }
            if ($hasActivity
                && trim((string) $lockedItem->scrim_code) !== trim((string) ($attributes['scrim_code'] ?? ''))) {
                throw ValidationException::withMessages([
                    'scrim_code' => 'Scrim Code tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                ]);
            }
            if ($hasActivity
                && $this->normalizedFoamCode($lockedItem->foam_code) !== $this->normalizedFoamCode($attributes['foam_code'] ?? null)) {
                throw ValidationException::withMessages([
                    'foam_code' => 'Foam Code tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                ]);
            }
            if ($hasActivity
                && $this->normalizedFoamCode($lockedItem->foam_alt) !== $this->normalizedFoamCode($attributes['foam_alt'] ?? null)) {
                throw ValidationException::withMessages([
                    'foam_alt' => 'Foam Alt tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                ]);
            }
            if ($hasActivity
                && (float) $lockedItem->qty_foam !== (float) ($attributes['qty_foam'] ?? 0)) {
                throw ValidationException::withMessages([
                    'qty_foam' => 'Qty Foam tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                ]);
            }

            $oldHeader = $lockedItem->header;
            $newHeader = $oldHeader->schedule_date->toDateString() === $validated['schedule_date']
                ? $oldHeader
                : SchWipHeader::firstOrCreate(['schedule_date' => $validated['schedule_date']]);
            $lockedItem->update(['schwip_id' => $newHeader->wip_id, ...$attributes]);

            if ($oldHeader->wip_id !== $newHeader->wip_id && ! $oldHeader->items()->exists()) {
                $oldHeader->delete();
            }
        });

        $updatedHeader = $schWip->fresh()->header;

        return $this->scheduleSaveResponse(
            $updatedHeader,
            'sch-wip.index',
            'Jadwal WIP '.$updatedHeader->wip_id.' berhasil diperbarui.',
        );
    }

    public function destroy(SchWip $schWip)
    {
        DB::transaction(function () use ($schWip): void {
            $item = SchWip::query()->lockForUpdate()->findOrFail($schWip->getKey());
            $this->assertNoJoinActivity($item);
            $item->delete();

            if (! $item->header->items()->exists()) {
                $item->header->delete();
            }
        });

        return redirect()->route('sch-wip.index')
            ->with('success', 'WIP berhasil dihapus.');
    }

    private function assertNoJoinActivity(SchWip $item): void
    {
        if ($item->warehouseWips()->exists()) {
            throw ValidationException::withMessages([
                'schedule' => 'Hapus scan di Join Foam terlebih dahulu.',
            ]);
        }

        if ($item->scans()->exists() || $item->trialUsages()->exists()) {
            throw ValidationException::withMessages([
                'schedule' => 'Hapus scan atau input trial di Join Foam terlebih dahulu agar stok roll kembali.',
            ]);
        }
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

    private function plannedMeter(?string $qtyFoam, mixed $roll, mixed $meter): mixed
    {
        if ($qtyFoam !== null && is_numeric($qtyFoam) && is_numeric($roll)) {
            return (float) $qtyFoam * (int) $roll;
        }

        return $meter;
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
                'meter' => $this->plannedMeter($foamDetails['qty_foam'], $item['roll'] ?? null, $item['meter'] ?? null),
                'actual' => $item['actual'] ?? null,
                'keterangan' => $item['keterangan'] ?? null,
                'foam_code' => $itemMaster->foam_code,
                'foam_alt' => $this->nullableFoamAlt(
                    array_key_exists('foam_alt', $item) ? $item['foam_alt'] : $itemMaster->foam_alt,
                ),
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
            'type_foam' => trim($item['type_foam']),
            'qty_foam' => $item['qty_foam'] ?? null,
            'width' => $item['width'] ?? null,
            'thickness' => $item['thickness'] ?? null,
            'scrim' => $item['scrim'] ?? null,
            'scrim_code' => $item['scrim_code'] ?? null,
            'scrim_width' => $item['scrim_width'] ?? null,
            'wip_ft' => $item['wip_ft'] ?? null,
            'roll' => $item['roll'] ?? null,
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
