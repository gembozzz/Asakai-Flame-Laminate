<?php

namespace App\Http\Controllers;

use App\Models\DefectType;
use App\Models\JoinWipEntry;
use App\Models\JoinWipEntryDefect;
use App\Models\SchJoinWip;
use App\Models\SchProdHeader;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipMovement;
use App\Services\SchJoinWipPresentationService;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Services\SchProdHistoryService;
use App\Services\WarehouseWipService;
use App\Support\ScheduleCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class JoinWipController extends Controller
{
    public function index(): View
    {
        return view('production.join-wip');
    }

    public function schedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
        ]);
        $code = mb_strtolower(trim($validated['schedule_code']));

        if (ScheduleCode::isProduction($code)) {
            return response()->json(['message' => 'Ini QR Schedule Produksi. Gunakan QR Join WIP.'], 422);
        }
        if (! ScheduleCode::isJoinWip($code)) {
            return response()->json(['message' => 'Kode QR harus berformat PJWS1/PJWS2 atau kode lama jwip-.'], 422);
        }

        $productionCode = mb_strtolower(ScheduleCode::toProduction($code));
        $header = SchProdHeader::query()->whereRaw('LOWER(TRIM(prod_id)) = ?', [$productionCode])->first();
        if (! $header) {
            return response()->json(['message' => 'Schedule Join WIP tidak ditemukan.'], 404);
        }

        $latestRevision = SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->where('shift', $header->shift)
            ->max('revisi');
        if ((int) $header->revisi < (int) $latestRevision) {
            return response()->json(['message' => 'Jadwal sudah direvisi, gunakan QR revisi terbaru'], 422);
        }

        return $this->scheduleResponse($header);
    }

    public function rolls(SchJoinWip $schJoinWip): JsonResponse
    {
        $this->assertCurrentScheduleRow($schJoinWip);
        $rolls = WarehouseWip::query()
            ->whereRaw('UPPER(TRIM(wip_code)) = ?', [mb_strtoupper(trim((string) $schJoinWip->wip_code))])
            ->where('status', WarehouseWip::STATUS_IN_STOCK)
            ->where('qty_remaining', '>', 0)
            ->orderBy('produced_at')
            ->orderBy('id')
            ->get();
        $service = app(WarehouseWipService::class);

        return response()->json([
            'rolls' => $rolls->map(fn (WarehouseWip $roll): array => [
                'id' => $roll->id,
                'label' => $service->labelRoll($roll),
                'qty_remaining' => (float) $roll->qty_remaining,
            ])->all(),
        ]);
    }

    public function storeEntry(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sch_join_wip_id' => ['required', 'integer', 'exists:sch_join_wips,id'],
            'actual_meter' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'warehouse_wip_id' => ['nullable', 'integer'],
            'lot_production' => ['nullable', 'string', 'max:255'],
            'auto_stock_confirmed' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = DB::transaction(function () use ($validated, $request): array {
            $scheduleRow = $this->lockCurrentScheduleRow((int) $validated['sch_join_wip_id']);
            if (trim((string) $scheduleRow->wip_code) === '') {
                throw ValidationException::withMessages([
                    'sch_join_wip_id' => 'WIP Code belum tersedia pada baris Schedule Join WIP.',
                ]);
            }
            $requested = (float) $validated['actual_meter'];
            $availableQuery = WarehouseWip::query()
                ->whereRaw('UPPER(TRIM(wip_code)) = ?', [mb_strtoupper(trim((string) $scheduleRow->wip_code))])
                ->where('status', WarehouseWip::STATUS_IN_STOCK)
                ->where('qty_remaining', '>', 0)
                ->when(isset($validated['warehouse_wip_id']), fn ($query) => $query->whereKey($validated['warehouse_wip_id']));
            $available = round((float) (clone $availableQuery)->sum('qty_remaining'), 2);
            $shortage = max(round($requested - $available, 2), 0);
            $allowAutoWarehouse = (bool) config('warehouse.allow_auto_warehouse_on_scan', true);

            if ($shortage > 0 && $allowAutoWarehouse) {
                if ($available > 0 && ! ($validated['auto_stock_confirmed'] ?? false)) {
                    return [
                        'confirmation_required' => 'auto_stock_adjustment',
                        'available_qty' => $available,
                        'requested_qty' => $requested,
                        'message' => 'Sisa stok '.self::formatMeter($available).' m, scan '
                            .self::formatMeter($requested).' m. Lanjutkan dan tambahkan selisih sebagai stok otomatis?',
                    ];
                }
                if (trim((string) ($validated['lot_production'] ?? '')) === '') {
                    throw ValidationException::withMessages([
                        'lot_production' => 'Lot WIP wajib diisi untuk membuat stok warehouse otomatis.',
                    ]);
                }
            }

            $entry = JoinWipEntry::query()->create([
                'sch_join_wip_id' => $scheduleRow->id,
                'product_uid' => $scheduleRow->product_uid,
                'product_snapshot' => $scheduleRow->productionRow
                    ? app(SchProdHistoryService::class)->snapshot($scheduleRow->productionRow)
                    : [],
                'wip_code' => trim((string) $scheduleRow->wip_code),
                'actual_meter' => $validated['actual_meter'],
                'good_meter' => $validated['actual_meter'],
                'stock_shortage' => 0,
                'note' => $validated['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            $automaticWarehouseCreated = false;
            $stockService = app(WarehouseWipService::class);
            $selectedRollId = isset($validated['warehouse_wip_id'])
                ? (int) $validated['warehouse_wip_id']
                : null;
            if ($shortage > 0 && $allowAutoWarehouse && $selectedRollId !== null) {
                $autoKey = hash('sha256', implode("\0", [
                    mb_strtoupper(trim((string) $scheduleRow->wip_code)),
                    mb_strtoupper(trim((string) $validated['lot_production'])),
                ]));
                $stock = ['movements' => collect(), 'shortage' => $shortage];
                if ($available > 0) {
                    $selectedConsumption = $stockService->consumeFifo(
                        $scheduleRow->wip_code,
                        $available,
                        $entry,
                        (int) $request->user()->id,
                        $selectedRollId,
                        'Pemakaian Join WIP '.$scheduleRow->wip_code,
                    );
                    $stock['movements'] = $selectedConsumption['movements'];
                    $stock['shortage'] = $selectedConsumption['shortage'];
                }
                $autoRoll = $stockService->createAutoScanRoll(
                    trim((string) $scheduleRow->wip_code),
                    trim((string) $validated['lot_production']),
                    (float) $stock['shortage'],
                    $autoKey,
                    $entry,
                    (int) $request->user()->id,
                );
                $autoShortage = max((float) $stock['shortage'] - (float) $autoRoll->qty_remaining, 0);
                if ($autoShortage > 0) {
                    $autoRoll = $stockService->addAutoScanQuantity(
                        $autoRoll,
                        $autoShortage,
                        $entry,
                        $autoKey,
                        (int) $request->user()->id,
                    );
                }
                $autoStock = $stockService->consumeFifo(
                    trim((string) $scheduleRow->wip_code),
                    (float) $stock['shortage'],
                    $entry,
                    (int) $request->user()->id,
                    (int) $autoRoll->getKey(),
                    'Pemakaian Join WIP '.$scheduleRow->wip_code.' · lot '.$validated['lot_production'],
                );
                $stock['movements'] = $stock['movements']->concat($autoStock['movements']);
                $stock['shortage'] = $autoStock['shortage'];
                $automaticWarehouseCreated = true;
            } else {
                $stock = $stockService->consumeFifo(
                    $scheduleRow->wip_code,
                    (float) $validated['actual_meter'],
                    $entry,
                    (int) $request->user()->id,
                    $selectedRollId,
                    'Pemakaian Join WIP '.$scheduleRow->wip_code,
                );
            }
            if ($stock['shortage'] > 0 && $allowAutoWarehouse) {
                $autoKey = hash('sha256', implode("\0", [
                    mb_strtoupper(trim((string) $scheduleRow->wip_code)),
                    mb_strtoupper(trim((string) $validated['lot_production'])),
                ]));
                $autoRoll = $stockService->createAutoScanRoll(
                    trim((string) $scheduleRow->wip_code),
                    trim((string) $validated['lot_production']),
                    (float) $stock['shortage'],
                    $autoKey,
                    $entry,
                    (int) $request->user()->id,
                );
                $autoShortage = max((float) $stock['shortage'] - (float) $autoRoll->qty_remaining, 0);
                if ($autoShortage > 0) {
                    $autoRoll = $stockService->addAutoScanQuantity(
                        $autoRoll,
                        $autoShortage,
                        $entry,
                        $autoKey,
                        (int) $request->user()->id,
                    );
                }
                $autoStock = $stockService->consumeFifo(
                    trim((string) $scheduleRow->wip_code),
                    (float) $stock['shortage'],
                    $entry,
                    (int) $request->user()->id,
                    (int) $autoRoll->getKey(),
                    'Pemakaian Join WIP '.$scheduleRow->wip_code.' · lot '.$validated['lot_production'],
                );
                $stock['movements'] = $stock['movements']->concat($autoStock['movements']);
                $stock['shortage'] = $autoStock['shortage'];
                $automaticWarehouseCreated = true;
            }
            if ($stock['shortage'] > 0 && config('warehouse.join_wip_require_stock', false)) {
                throw ValidationException::withMessages([
                    'actual_meter' => 'Stok WIP kurang '.self::formatMeter($stock['shortage']).' m.',
                ]);
            }

            $entry->forceFill(['stock_shortage' => $stock['shortage']])->save();
            $this->refreshScheduleActual($scheduleRow);

            return [
                'entry' => $entry,
                'shortage' => $stock['shortage'],
                'auto_created' => $automaticWarehouseCreated,
                'progress' => $this->progressForRow($scheduleRow),
                'available' => WarehouseWip::query()
                    ->whereRaw('UPPER(TRIM(wip_code)) = ?', [mb_strtoupper(trim((string) $scheduleRow->wip_code))])
                    ->where('status', WarehouseWip::STATUS_IN_STOCK)
                    ->where('qty_remaining', '>', 0)
                    ->sum('qty_remaining'),
            ];
        }, attempts: 3);

        if (isset($result['confirmation_required'])) {
            return response()->json($result);
        }

        $message = 'Actual pemakaian berhasil disimpan. Sisa stok WIP '
            .self::formatMeter((float) $result['available']).' m.';
        if ($result['auto_created']) {
            $message .= ' Lot '.trim((string) $request->input('lot_production'))
                .' belum ada di warehouse, dibuat otomatis (terpakai).';
        }
        if ($result['shortage'] > 0) {
            $message .= ' Stok kurang '.self::formatMeter((float) $result['shortage']).' m; selisih dicatat.';
        }

        return response()->json([
            'message' => $message,
            'entry_id' => $result['entry']->id,
            'stock_shortage' => (float) $result['shortage'],
            'progress' => $result['progress'],
        ], 201);
    }

    public function history(SchJoinWip $schJoinWip): JsonResponse
    {
        $this->assertCurrentScheduleRow($schJoinWip);
        $schJoinWip->loadMissing('productionRow');
        $entryQuery = JoinWipEntry::query();
        $entries = ($schJoinWip->product_uid
            ? $entryQuery->where('product_uid', $schJoinWip->product_uid)
            : $entryQuery->whereIn('sch_join_wip_id', collect([$schJoinWip->id])))
            ->with([
                'creator:id,name',
                'canceledBy:id,name',
                'defects.defectType',
            ])
            ->withSum('defects', 'meter')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        $movementRows = WarehouseWipMovement::query()
            ->with('warehouseWip:id,lot_production,roll_no,source,auto_ref')
            ->where('reference_type', (new JoinWipEntry)->getMorphClass())
            ->whereIn('reference_id', $entries->pluck('id'))
            ->where('type', WarehouseWipMovement::TYPE_OUT)
            ->orderBy('id')
            ->get()
            ->groupBy('reference_id');

        return response()->json([
            'entries' => $entries->values()->map(function (JoinWipEntry $entry, int $index) use ($movementRows): array {
                return [
                    'id' => $entry->id,
                    'number' => $index + 1,
                    'created_at' => $entry->created_at?->format('d/m/Y H:i'),
                    'product_snapshot' => [
                        'id_barang' => $entry->product_snapshot['id_barang'] ?? null,
                        'wip_code' => $entry->product_snapshot['wip_code'] ?? $entry->wip_code,
                        'fabric_code' => $entry->product_snapshot['fabric_code'] ?? null,
                        'foam_code' => $entry->product_snapshot['foam_code'] ?? null,
                    ],
                    'actual_meter' => (float) $entry->actual_meter,
                    'defect_meter' => (float) ($entry->defects_sum_meter ?? 0),
                    'good_meter' => (float) $entry->good_meter,
                    'note' => $entry->note,
                    'user' => $entry->creator?->name ?? '-',
                    'canceled_at' => $entry->canceled_at?->format('d/m/Y H:i'),
                    'canceled_by' => $entry->canceledBy?->name,
                    'rolls' => ($movementRows->get($entry->id) ?? collect())->map(fn (WarehouseWipMovement $movement): array => [
                        'label' => $movement->warehouseWip
                            ? $movement->warehouseWip->lot_production.' · Roll '.$movement->warehouseWip->roll_no
                            : 'Roll WIP #'.$movement->warehouse_wip_id,
                        'meter' => (float) $movement->qty,
                        'automatic' => $movement->warehouseWip?->source === WarehouseWip::SOURCE_AUTO_SCAN,
                        'auto_ref' => $movement->warehouseWip?->auto_ref,
                    ])->all(),
                    'defects' => $entry->defects->map(fn (JoinWipEntryDefect $defect): array => [
                        'name' => $defect->defectType
                            ? ucfirst($defect->defectType->name)
                            : (($defect->defect_name_other ?? 'Jenis tidak tersedia').($defect->needs_review ? ' (perlu ditinjau)' : '')),
                        'defect_type_id' => $defect->defect_type_id,
                        'defect_name_other' => $defect->defect_name_other,
                        'meter' => (float) $defect->meter,
                    ])->all(),
                ];
            })->all(),
        ]);
    }

    public function storeDefects(Request $request, JoinWipEntry $entry): JsonResponse
    {
        return $this->replaceDefects($request, $entry);
    }

    public function updateDefects(Request $request, JoinWipEntry $entry): JsonResponse
    {
        return $this->replaceDefects($request, $entry);
    }

    public function destroyEntry(Request $request, JoinWipEntry $entry): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $entry): array {
            $entrySnapshot = JoinWipEntry::query()
                ->with('scheduleRow.productionRow.header')
                ->findOrFail($entry->id);
            $sourceHeader = $entrySnapshot->scheduleRow?->productionRow?->header;
            if (! $sourceHeader) {
                throw ValidationException::withMessages(['entry' => 'Jadwal untuk pemakaian ini tidak ditemukan.']);
            }

            $latestHeader = SchProdHeader::query()
                ->whereDate('schedule_date', $sourceHeader->schedule_date->toDateString())
                ->where('shift', $sourceHeader->shift)
                ->orderByDesc('revisi')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();
            $lockedEntry = JoinWipEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if ($lockedEntry->isCanceled()) {
                throw ValidationException::withMessages(['entry' => 'Pemakaian ini sudah dibatalkan.']);
            }

            $productUid = $lockedEntry->product_uid
                ?: $entrySnapshot->scheduleRow?->product_uid
                ?: $entrySnapshot->scheduleRow?->productionRow?->product_uid;
            $scheduleRowQuery = SchJoinWip::query()
                ->whereHas('productionRow', function (Builder $query) use ($latestHeader, $productUid): void {
                    $query->where('schprod_id', $latestHeader->prod_id);
                    if ($productUid) {
                        $query->where('product_uid', $productUid);
                    }
                });
            $scheduleRow = $scheduleRowQuery->lockForUpdate()->first();
            if (! $scheduleRow && (int) $sourceHeader->getKey() === (int) $latestHeader->getKey()) {
                $scheduleRow = SchJoinWip::query()
                    ->lockForUpdate()
                    ->find($lockedEntry->sch_join_wip_id);
            }
            if (! $scheduleRow) {
                throw ValidationException::withMessages([
                    'entry' => 'Baris produk untuk actual ini tidak ditemukan pada revisi terbaru.',
                ]);
            }

            $this->assertCurrentScheduleRow($scheduleRow);
            if (
                (int) $lockedEntry->sch_join_wip_id !== (int) $scheduleRow->id
                || ($productUid && $lockedEntry->product_uid !== $productUid)
            ) {
                $lockedEntry->forceFill([
                    'sch_join_wip_id' => $scheduleRow->id,
                    'product_uid' => $productUid,
                ])->save();
            }
            app(WarehouseWipService::class)->reverseByReference($lockedEntry, (int) $request->user()->id);
            $lockedEntry->defects()->delete();
            $lockedEntry->forceFill([
                'good_meter' => $lockedEntry->actual_meter,
                'canceled_at' => now(),
                'canceled_by' => $request->user()->id,
            ])->save();
            $this->refreshScheduleActual($scheduleRow);

            return [
                'message' => 'Pemakaian dibatalkan dan stok WIP yang digunakan berhasil dikembalikan.',
                'progress' => $this->progressForRow($scheduleRow),
            ];
        }, attempts: 3);

        return response()->json($result);
    }

    private function replaceDefects(Request $request, JoinWipEntry $entry): JsonResponse
    {
        $validated = $request->validate([
            'defects' => ['nullable', 'array', 'max:30'],
            'defects.*.defect_type_id' => ['nullable', 'integer'],
            'defects.*.defect_name_other' => ['nullable', 'string', 'max:100'],
            'defects.*.meter' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
        ]);

        $result = DB::transaction(function () use ($request, $entry, $validated): array {
            $lockedEntry = JoinWipEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if ($lockedEntry->isCanceled()) {
                throw ValidationException::withMessages(['entry' => 'Defect tidak dapat diubah karena actual sudah dibatalkan.']);
            }

            $defects = array_values($validated['defects'] ?? []);
            $total = 0.0;
            foreach ($defects as $index => $defect) {
                $hasMasterType = ! empty($defect['defect_type_id']);
                $otherName = trim((string) ($defect['defect_name_other'] ?? ''));
                if ($hasMasterType === ($otherName !== '')) {
                    throw ValidationException::withMessages([
                        "defects.$index.defect_type_id" => 'Pilih satu jenis defect master atau isi nama defect lainnya.',
                    ]);
                }
                if ($hasMasterType && ! DefectType::query()->whereKey($defect['defect_type_id'])->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages([
                        "defects.$index.defect_type_id" => 'Jenis defect tidak aktif atau tidak ditemukan.',
                    ]);
                }
                $total += (float) $defect['meter'];
            }
            $total = round($total, 2);
            if ($total > (float) $lockedEntry->actual_meter) {
                throw ValidationException::withMessages([
                    'defects' => 'Total defect tidak boleh melebihi actual entry ('.self::formatMeter((float) $lockedEntry->actual_meter).' m).',
                ]);
            }

            $lockedEntry->defects()->delete();
            foreach ($defects as $defect) {
                $lockedEntry->defects()->create([
                    'defect_type_id' => $defect['defect_type_id'] ?? null,
                    'defect_name_other' => trim((string) ($defect['defect_name_other'] ?? '')) ?: null,
                    'needs_review' => empty($defect['defect_type_id']),
                    'meter' => $defect['meter'],
                ]);
            }
            $lockedEntry->forceFill([
                'good_meter' => round((float) $lockedEntry->actual_meter - $total, 2),
                'defects_updated_by' => $request->user()->id,
                'defects_updated_at' => now(),
            ])->save();
            $lockedEntry->loadMissing('scheduleRow');

            return [
                'defect_meter' => $total,
                'good_meter' => (float) $lockedEntry->good_meter,
                'progress' => $this->progressForRow($lockedEntry->scheduleRow),
                'warning' => (float) $lockedEntry->actual_meter > 0
                    && $total > ((float) $lockedEntry->actual_meter * 0.1),
            ];
        }, attempts: 3);

        return response()->json([
            'message' => 'Data defect berhasil disimpan.',
            ...$result,
        ]);
    }

    private function scheduleResponse(SchProdHeader $header): JsonResponse
    {
        $sourceRows = SchJoinWip::query()
            ->with('productionRow.header')
            ->whereHas('productionRow', fn (Builder $query) => $query->where('schprod_id', $header->prod_id))
            ->orderBy('no_urut')
            ->get();
        $rows = app(SchJoinWipPresentationService::class)->aggregate($sourceRows);
        $productUids = $sourceRows->pluck('product_uid')->filter()->unique()->values();
        $entriesQuery = JoinWipEntry::query();
        $entries = ($productUids->isNotEmpty()
            ? $entriesQuery->whereIn('product_uid', $productUids)
            : $entriesQuery->whereIn('sch_join_wip_id', $sourceRows->pluck('id')))
            ->whereNull('canceled_at')
            ->withSum('defects', 'meter')
            ->get()
            ->groupBy('product_uid');

        $rows->each(function (SchJoinWip $row) use ($entries): void {
            $uids = $row->getAttribute('presentation_product_uids') ?? [];
            $actual = collect($uids)->flatMap(fn ($uid) => $entries->get($uid, collect()))->sum('actual_meter');
            $row->setAttribute('actual_meter', round((float) $actual, 2));
        });
        $stock = app(SchJoinWipStockAvailabilityService::class)->calculate($rows);

        $items = $rows->values()->map(function (SchJoinWip $row) use ($stock, $entries): array {
            $sourceIds = $row->getAttribute('presentation_source_ids') ?? [$row->id];
            $sourceUids = $row->getAttribute('presentation_product_uids') ?? [];
            $relatedEntries = collect($sourceUids)->flatMap(fn ($uid) => $entries->get($uid, collect()));
            $actual = round((float) $relatedEntries->sum('actual_meter'), 2);
            $defect = round((float) $relatedEntries->sum(fn (JoinWipEntry $entry) => $entry->defects_sum_meter ?? 0), 2);
            $row->setAttribute('actual_meter', $actual);

            return [
                'id' => (int) $row->id,
                'schedule_row_ids' => array_map('intval', $sourceIds),
                'wip_code' => $row->wip_code,
                'foam_code' => $row->foam_code,
                'type_foam' => $row->type_foam,
                'width' => $row->width,
                'thickness' => $row->thickness,
                'scrim' => $row->scrim,
                'scrim_code' => $row->scrim_code,
                'scrim_width' => $row->scrim_width,
                'wip_ft' => $row->wip_ft,
                'roll' => (int) ($row->roll ?? 0),
                'meter' => (float) ($row->meter ?? 0),
                'actual_meter' => $actual,
                'defect_meter' => $defect,
                'good_meter' => round($actual - $defect, 2),
                'status' => $row->actualMeterDisplay(),
                'stock' => $stock[$row->id] ?? null,
                'source_count' => (int) $row->getAttribute('presentation_source_count'),
                'source_details' => $row->getAttribute('presentation_source_details'),
                'specification_conflict' => (bool) $row->getAttribute('presentation_specification_conflict'),
                'entry_row_id' => (int) $row->id,
            ];
        });

        return response()->json([
            'schedule' => [
                'code' => ScheduleCode::toJoinWip((string) $header->prod_id),
                'production_code' => $header->prod_id,
                'date' => $header->schedule_date->translatedFormat('l, d F Y'),
                'shift' => $header->shift,
                'revision' => (int) $header->revisi,
            ],
            'items' => $items,
            'defect_types' => DefectType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name'])
                ->map(fn (DefectType $type): array => ['id' => (int) $type->id, 'name' => ucfirst($type->name)])->all(),
            'permissions' => [
                'entry' => $this->userCan('join-wip.entry'),
                'defect' => $this->userCan('join-wip.defect'),
                'delete' => $this->userCan('join-wip.delete'),
            ],
            'summary' => [
                'target_meter' => round((float) $items->sum('meter'), 2),
                'actual_meter' => round((float) $items->sum('actual_meter'), 2),
                'defect_meter' => round((float) $items->sum('defect_meter'), 2),
                'good_meter' => round((float) $items->sum('good_meter'), 2),
            ],
        ]);
    }

    private function assertCurrentScheduleRow(SchJoinWip $row): void
    {
        $row->loadMissing('productionRow.header');
        $header = $row->productionRow?->header;
        if (! $header) {
            throw ValidationException::withMessages(['schedule' => 'Jadwal produksi untuk baris Join WIP tidak ditemukan.']);
        }

        $latestRevision = SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->where('shift', $header->shift)
            ->max('revisi');
        if ((int) $header->revisi < (int) $latestRevision) {
            throw ValidationException::withMessages([
                'schedule' => 'Jadwal sudah direvisi, gunakan QR revisi terbaru',
            ]);
        }
    }

    private function lockCurrentScheduleRow(int $scheduleRowId): SchJoinWip
    {
        $snapshot = SchJoinWip::query()
            ->with('productionRow.header')
            ->findOrFail($scheduleRowId);
        $header = $snapshot->productionRow?->header;
        if (! $header) {
            throw ValidationException::withMessages([
                'schedule' => 'Jadwal produksi untuk baris Join WIP tidak ditemukan.',
            ]);
        }
        SchProdHeader::query()->lockForUpdate()->findOrFail($header->getKey());

        $row = SchJoinWip::query()->lockForUpdate()->findOrFail($scheduleRowId);
        $this->assertCurrentScheduleRow($row);

        return $row;
    }

    private function refreshScheduleActual(SchJoinWip $row): void
    {
        $query = JoinWipEntry::query()
            ->where('sch_join_wip_id', $row->id)
            ->whereNull('canceled_at')
            ->sum('actual_meter');
        $actual = $row->product_uid
            ? JoinWipEntry::query()->where('product_uid', $row->product_uid)->whereNull('canceled_at')->sum('actual_meter')
            : $query;
        $row->forceFill(['actual_meter' => round((float) $actual, 2), 'actual_roll' => 0])->save();
    }

    /** @return array{actual_meter: float, defect_meter: float, good_meter: float, schedule_row_ids: array<int, int>} */
    private function progressForRow(SchJoinWip $row): array
    {
        $row->loadMissing('productionRow.header');
        $header = $row->productionRow?->header;
        $sourceRows = $header
            ? SchJoinWip::query()
                ->whereHas('productionRow', fn (Builder $query) => $query->where('schprod_id', $header->prod_id))
                ->orderBy('no_urut')
                ->get()
            : collect([$row]);
        $groups = app(SchJoinWipPresentationService::class)->aggregate($sourceRows);
        $group = $groups->first(function (SchJoinWip $candidate) use ($row): bool {
            $ids = $candidate->getAttribute('presentation_source_ids') ?? [$candidate->id];

            return in_array((int) $row->id, array_map('intval', $ids), true);
        }) ?? $row;
        $rowIds = array_map('intval', $group->getAttribute('presentation_source_ids') ?? [$row->id]);
        $productUids = $group->getAttribute('presentation_product_uids') ?? [];
        $entriesQuery = JoinWipEntry::query()->whereNull('canceled_at');
        $entries = $productUids
            ? $entriesQuery->whereIn('product_uid', $productUids)
            : $entriesQuery->whereIn('sch_join_wip_id', $rowIds);
        $entries = $entries->withSum('defects', 'meter')->get();
        $actual = round((float) $entries->sum('actual_meter'), 2);
        $defect = round((float) $entries->sum('defects_sum_meter'), 2);

        return [
            'actual_meter' => $actual,
            'defect_meter' => $defect,
            'good_meter' => round($actual - $defect, 2),
            'schedule_row_ids' => $rowIds,
        ];
    }

    private function userCan(string $permission): bool
    {
        return Gate::allows($permission);
    }

    private static function formatMeter(float $meter): string
    {
        return rtrim(rtrim(number_format($meter, 2, '.', ''), '0'), '.') ?: '0';
    }
}
