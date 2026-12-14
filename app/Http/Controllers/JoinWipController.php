<?php

namespace App\Http\Controllers;

use App\Models\DefectType;
use App\Models\JoinWipEntry;
use App\Models\JoinWipEntryAudit;
use App\Models\JoinWipEntryDefect;
use App\Models\JoinWipEntryRoll;
use App\Models\SchJoinWip;
use App\Models\SchProdHeader;
use App\Models\SchWip;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipMovement;
use App\Services\SchJoinWipPresentationService;
use App\Services\SchJoinWipStockAvailabilityService;
use App\Services\JoinWipCandidateService;
use App\Services\SchProdHistoryService;
use App\Services\WarehouseWipService;
use App\Support\ScheduleCode;
use App\Http\Requests\UpdateJoinWipEntryRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Carbon;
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

        $latestHeader = SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->where('shift', $header->shift)
            ->orderByDesc('id')
            ->first();
        if (! $latestHeader) {
            return response()->json(['message' => 'Schedule Join WIP tidak ditemukan.'], 404);
        }

        $openedOlderRevision = (int) $header->getKey() !== (int) $latestHeader->getKey();

        return $this->scheduleResponse($latestHeader, $openedOlderRevision);
    }

    public function revision(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
        ]);
        $code = mb_strtolower(trim($validated['schedule_code']));
        if (! ScheduleCode::isJoinWip($code)) {
            return response()->json(['message' => 'Kode QR harus berformat PJWS1/PJWS2 atau kode lama jwip-.'], 422);
        }

        $productionCode = mb_strtolower(ScheduleCode::toProduction($code));
        $header = SchProdHeader::query()->whereRaw('LOWER(TRIM(prod_id)) = ?', [$productionCode])->first();
        if (! $header) {
            return response()->json(['message' => 'Schedule Join WIP tidak ditemukan.'], 404);
        }

        $latestHeader = SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->where('shift', $header->shift)
            ->orderByDesc('id')
            ->first();
        if (! $latestHeader) {
            return response()->json(['message' => 'Schedule Join WIP tidak ditemukan.'], 404);
        }

        return response()->json([
            'schedule' => [
                'code' => ScheduleCode::toJoinWip((string) $latestHeader->prod_id),
                'production_code' => $latestHeader->prod_id,
                'revision' => (int) $latestHeader->revisi,
            ],
        ]);
    }

    public function rolls(SchJoinWip $schJoinWip): JsonResponse
    {
        $this->assertCurrentScheduleRow($schJoinWip);
        $candidates = app(JoinWipCandidateService::class)->rolls($schJoinWip);

        return response()->json([
            'rolls' => $candidates->map(fn (array $roll): array => [
                'id' => $roll['id'],
                'wip_code' => $roll['wip_code'],
                'foam_code' => $roll['foam_code'],
                'lot_production' => $roll['lot_production'],
                'roll_no' => $roll['roll_no'],
                'label' => $roll['requires_auto_stock']
                    ? trim($roll['wip_code'].' · belum ada stok · stok otomatis masuk/keluar saat disimpan').' · '.$roll['reason_label']
                    : trim($roll['wip_code'].' · '.$roll['stock_roll_count'].' roll · sisa '.self::formatMeter($roll['qty_remaining']).' m')
                        .' · '.$roll['reason_label'],
                'qty_remaining' => (float) $roll['qty_remaining'],
                'stock_roll_count' => (int) $roll['stock_roll_count'],
                'stock_rolls' => $roll['stock_rolls'],
                'reason' => $roll['reason'],
                'reason_label' => $roll['reason'] === 'plan'
                    ? 'Plan'
                    : ($roll['reason'] === 'spesifikasi_sama' ? 'Spesifikasi sama' : 'Foam alt'),
                'requires_auto_stock' => $roll['requires_auto_stock'],
            ])->all(),
        ]);
    }

    public function storeEntry(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sch_join_wip_id' => ['required', 'integer', 'exists:sch_join_wips,id'],
            'wip_type' => ['nullable', 'in:plan,substitute'],
            'actual_meter' => ['nullable', 'integer', 'gte:0'],
            'warehouse_wip_id' => ['nullable', 'integer', 'exists:warehouse_wips,id'],
            'wip_actual_code' => ['nullable', 'string', 'max:255'],
            'lot_production' => ['nullable', 'string', 'max:255'],
            'auto_stock_confirmed' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:2000'],
            'rolls' => ['nullable', 'array', 'min:1', 'max:50'],
            'rolls.*.ok' => ['required_with:rolls', 'integer', 'gte:0'],
            'rolls.*.dofu' => ['nullable', 'integer', 'gte:0'],
            'rolls.*.defects' => ['nullable', 'array', 'max:30'],
            'rolls.*.defects.*.type' => ['nullable', 'string', 'max:100'],
            'rolls.*.defects.*.defect_type_id' => ['nullable', 'integer'],
            'rolls.*.defects.*.defect_name_other' => ['nullable', 'string', 'max:100'],
            'rolls.*.defects.*.meter' => ['required_with:rolls.*.defects', 'integer', 'gte:0'],
        ]);

        $result = DB::transaction(function () use ($validated, $request): array {
            $scheduleRow = $this->lockCurrentScheduleRow((int) $validated['sch_join_wip_id']);
            if (trim((string) $scheduleRow->wip_code) === '') {
                throw ValidationException::withMessages([
                    'sch_join_wip_id' => 'WIP Code belum tersedia pada baris Schedule Join WIP.',
                ]);
            }

            $newRollPayload = array_values($validated['rolls'] ?? []);
            $normalizedRolls = [];
            if ($newRollPayload !== []) {
                foreach ($newRollPayload as $index => $roll) {
                    $ok = (int) $roll['ok'];
                    $dofu = (int) ($roll['dofu'] ?? 0);
                    $ng = 0;
                    $normalizedDefects = [];
                    $defectNames = [];

                    foreach ($roll['defects'] ?? [] as $defectIndex => $defect) {
                        $meter = (int) ($defect['meter'] ?? 0);
                        if ($meter <= 0) {
                            continue;
                        }
                        $type = trim((string) ($defect['type'] ?? $defect['defect_name_other'] ?? ''));
                        $defectTypeId = isset($defect['defect_type_id'])
                            ? (int) $defect['defect_type_id']
                            : null;
                        if ($defectTypeId) {
                            $master = DefectType::query()->whereKey($defectTypeId)->where('is_active', true)->first();
                            if (! $master) {
                                throw ValidationException::withMessages([
                                    "rolls.$index.defects.$defectIndex" => 'Jenis defect tidak aktif atau tidak ditemukan.',
                                ]);
                            }
                            $type = $master->name;
                        }
                        $normalizedName = mb_strtolower(trim($type));
                        if ($normalizedName === '') {
                            throw ValidationException::withMessages([
                                "rolls.$index.defects.$defectIndex" => 'Nama jenis defect wajib diisi.',
                            ]);
                        }
                        if (in_array($normalizedName, $defectNames, true)) {
                            throw ValidationException::withMessages([
                                "rolls.$index.defects.$defectIndex" => 'Jenis defect tidak boleh duplikat dalam satu roll.',
                            ]);
                        }
                        $defectNames[] = $normalizedName;
                        $ng += $meter;
                        $normalizedDefects[] = [
                            'defect_type_id' => $defectTypeId,
                            'defect_name_other' => $defectTypeId ? null : $type,
                            'needs_review' => $defectTypeId ? false : true,
                            'meter' => $meter,
                        ];
                    }

                    if ($ok + $ng === 0) {
                        throw ValidationException::withMessages([
                            "rolls.$index" => 'Isi OK atau NG pada Roll '.($index + 1).'.',
                        ]);
                    }
                    $normalizedRolls[] = [
                        'ok' => $ok,
                        'ng' => $ng,
                        'dofu' => $dofu,
                        'defects' => $normalizedDefects,
                        'usage' => $ok + $ng + $dofu,
                    ];
                }
            } else {
                $legacyActual = (int) ($validated['actual_meter'] ?? 0);
                if ($legacyActual <= 0) {
                    throw ValidationException::withMessages([
                        'actual_meter' => 'Isi OK atau NG pada Roll 1.',
                    ]);
                }
                $normalizedRolls[] = [
                    'ok' => $legacyActual,
                    'ng' => 0,
                    'dofu' => 0,
                    'defects' => [],
                    'usage' => $legacyActual,
                ];
            }
            $requested = array_sum(array_column($normalizedRolls, 'usage'));
            $goodMeter = array_sum(array_column($normalizedRolls, 'ok'));
            $dofuMeter = array_sum(array_column($normalizedRolls, 'dofu'));

            $selectedRollId = isset($validated['warehouse_wip_id'])
                ? (int) $validated['warehouse_wip_id']
                : null;
            $selectedWipCode = trim((string) ($validated['wip_actual_code'] ?? ''));
            if ($selectedRollId === null && $selectedWipCode === '') {
                throw ValidationException::withMessages([
                    'wip_actual_code' => 'Pilih WIP aktual yang digunakan.',
                ]);
            }
            $selectedCandidate = app(JoinWipCandidateService::class)->resolveSelected(
                $scheduleRow,
                $selectedRollId,
                $selectedWipCode !== '' ? $selectedWipCode : null,
            );
            $usedWipCode = $selectedCandidate['wip_code'];
            $substituteReason = $selectedCandidate['reason'];
            $selectedWarehouseWipIds = $selectedCandidate['warehouse_wip_ids'];
            $availableQuery = WarehouseWip::query()
                ->whereRaw('UPPER(TRIM(wip_code)) = ?', [mb_strtoupper(trim($usedWipCode))])
                ->where('status', WarehouseWip::STATUS_IN_STOCK)
                ->where('qty_remaining', '>', 0)
                ->whereIn('id', $selectedWarehouseWipIds);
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
                'wip_code' => $usedWipCode,
                'substitute_reason' => $substituteReason,
                'actual_meter' => $requested,
                'good_meter' => $goodMeter,
                'dofu_meter' => $dofuMeter,
                'stock_shortage' => 0,
                'note' => $validated['note'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            foreach ($normalizedRolls as $rollIndex => $normalizedRoll) {
                $entryRoll = JoinWipEntryRoll::query()->create([
                    'join_wip_entry_id' => $entry->id,
                    'roll_no' => $rollIndex + 1,
                    'ok_meter' => $normalizedRoll['ok'],
                    'dofu_meter' => $normalizedRoll['dofu'],
                ]);
                foreach ($normalizedRoll['defects'] as $defect) {
                    $entry->defects()->create([
                        'entry_roll_id' => $entryRoll->id,
                        ...$defect,
                    ]);
                }
            }

            $automaticWarehouseCreated = false;
            $stockService = app(WarehouseWipService::class);
            $reasonLabel = app(JoinWipCandidateService::class)->reasonLabel($substituteReason);
            $usageNote = 'Pemakaian Join WIP '.$usedWipCode
                .($substituteReason !== JoinWipCandidateService::REASON_PLAN
                    ? ' · Pengganti · '.$reasonLabel
                    : '');
            if ($shortage > 0 && $allowAutoWarehouse) {
                $autoKey = hash('sha256', implode("\0", [
                    mb_strtoupper(trim($usedWipCode)),
                    mb_strtoupper(trim((string) $validated['lot_production'])),
                    (string) $entry->getKey(),
                ]));
                $stock = ['movements' => collect(), 'shortage' => $shortage];
                if ($available > 0) {
                    $selectedConsumption = $stockService->consumeFifo(
                        $usedWipCode,
                        $available,
                        $entry,
                        (int) $request->user()->id,
                        null,
                        $usageNote,
                        $selectedWarehouseWipIds,
                    );
                    $stock['movements'] = $selectedConsumption['movements'];
                }
                $autoRoll = $stockService->createAutoScanRoll(
                    trim($usedWipCode),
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
                    trim($usedWipCode),
                    (float) $stock['shortage'],
                    $entry,
                    (int) $request->user()->id,
                    (int) $autoRoll->getKey(),
                    $usageNote.' · lot '.$validated['lot_production'],
                );
                $stock['movements'] = $stock['movements']->concat($autoStock['movements']);
                $stock['shortage'] = $autoStock['shortage'];
                $automaticWarehouseCreated = true;
            } else {
                $stock = $stockService->consumeFifo(
                    $usedWipCode,
                    (float) $requested,
                    $entry,
                    (int) $request->user()->id,
                    null,
                    $usageNote,
                    $selectedWarehouseWipIds,
                );
            }
            if ($stock['shortage'] > 0 && $allowAutoWarehouse) {
                $autoKey = hash('sha256', implode("\0", [
                    mb_strtoupper(trim($usedWipCode)),
                    mb_strtoupper(trim((string) $validated['lot_production'])),
                    (string) $entry->getKey(),
                ]));
                $autoRoll = $stockService->createAutoScanRoll(
                    trim($usedWipCode),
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
                    trim($usedWipCode),
                    (float) $stock['shortage'],
                    $entry,
                    (int) $request->user()->id,
                    (int) $autoRoll->getKey(),
                    $usageNote.' · lot '.$validated['lot_production'],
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
                    ->whereRaw('UPPER(TRIM(wip_code)) = ?', [mb_strtoupper(trim($usedWipCode))])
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
                'rolls',
                'latestEditAudit.user:id,name',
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
            'entries' => $entries->values()->map(function (JoinWipEntry $entry, int $index) use ($movementRows, $schJoinWip): array {
                return [
                    'id' => $entry->id,
                    'number' => $index + 1,
                    'created_at' => $entry->created_at?->format('d/m/Y H:i'),
                    'updated_at' => $entry->updated_at?->format('Y-m-d H:i:s.u'),
                    'edited_at' => $entry->latestEditAudit?->created_at?->format('d/m/Y H:i'),
                    'edited_by' => $entry->latestEditAudit?->user?->name,
                    'product_snapshot' => [
                        'id_barang' => $entry->product_snapshot['id_barang'] ?? null,
                        'wip_code' => $entry->product_snapshot['wip_code'] ?? $entry->wip_code,
                        'fabric_code' => $entry->product_snapshot['fabric_code'] ?? null,
                        'foam_code' => $entry->product_snapshot['foam_code'] ?? null,
                    ],
                    'actual_meter' => (float) $entry->actual_meter,
                    'defect_meter' => (float) ($entry->defects_sum_meter ?? 0),
                    'good_meter' => (float) $entry->good_meter,
                    'dofu_meter' => (float) $entry->dofu_meter,
                    'note' => $entry->note,
                    'user' => $entry->creator?->name ?? '-',
                    'wip_code' => $entry->wip_code,
                    'plan_wip_code' => $schJoinWip->wip_code,
                    'substitute_reason' => $entry->substitute_reason,
                    'reason_label' => app(JoinWipCandidateService::class)->reasonLabel($entry->substitute_reason),
                    'is_substitute' => $entry->substitute_reason !== null
                        && mb_strtoupper(trim((string) $entry->wip_code))
                        !== mb_strtoupper(trim((string) $schJoinWip->wip_code)),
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
                    'entry_rolls' => $entry->rolls->map(fn (JoinWipEntryRoll $roll): array => [
                        'id' => (int) $roll->id,
                        'roll_no' => (int) $roll->roll_no,
                        'ok_meter' => (float) $roll->ok_meter,
                        'dofu_meter' => (float) $roll->dofu_meter,
                    ])->sortBy('roll_no')->values()->all(),
                    'defects' => $entry->defects->map(fn (JoinWipEntryDefect $defect): array => [
                        'entry_roll_id' => $defect->entry_roll_id ? (int) $defect->entry_roll_id : null,
                        'name' => $defect->defectType
                            ? ucfirst($defect->defectType->name)
                            : (($defect->defect_name_other ?? 'Jenis tidak tersedia').($defect->needs_review ? ' (perlu ditinjau)' : '')),
                        'defect_type_id' => $defect->defect_type_id,
                        'defect_name_other' => $defect->defect_name_other,
                        'meter' => (float) $defect->meter,
                    ])->all(),
                ];
            })->all(),
            'defect_types' => DefectType::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['id', 'name'])
                ->map(fn (DefectType $type): array => ['id' => (int) $type->id, 'name' => $type->name])
                ->all(),
        ]);
    }

    public function updateEntry(UpdateJoinWipEntryRequest $request, JoinWipEntry $entry): JsonResponse
    {
        $validated = $request->validated();
        $result = DB::transaction(function () use ($validated, $request, $entry): array {
            $lockedEntry = JoinWipEntry::query()->lockForUpdate()->findOrFail($entry->id);
            if ($lockedEntry->isCanceled()) {
                throw ValidationException::withMessages([
                    'entry' => 'Riwayat yang sudah dibatalkan tidak dapat diedit.',
                ]);
            }

            $existingAudit = JoinWipEntryAudit::query()
                ->where('request_id', $validated['request_id'])
                ->first();
            if ($existingAudit) {
                if ((int) $existingAudit->join_wip_entry_id !== (int) $lockedEntry->id) {
                    abort(409, 'ID permintaan ini sudah digunakan untuk riwayat lain.');
                }

                $currentRow = $this->currentScheduleRowForEntry($lockedEntry);

                return [
                    'message' => 'Perubahan sudah tersimpan.',
                    'entry_id' => (int) $lockedEntry->id,
                    'progress' => $this->progressForRow($currentRow),
                    'updated_at' => $lockedEntry->updated_at?->format('Y-m-d H:i:s.u'),
                    'duplicate' => true,
                ];
            }

            $expectedUpdatedAt = Carbon::parse($validated['updated_at']);
            if (! $lockedEntry->updated_at || ! $expectedUpdatedAt->equalTo($lockedEntry->updated_at)) {
                abort(409, 'Riwayat sudah berubah. Muat ulang data sebelum menyimpan edit.');
            }
            $scheduleRow = $this->currentScheduleRowForEntry($lockedEntry);
            $existingRolls = JoinWipEntryRoll::query()
                ->where('join_wip_entry_id', $lockedEntry->id)
                ->orderBy('roll_no')
                ->lockForUpdate()
                ->get();
            $rollPayloads = array_values($validated['rolls']);
            $existingRollIds = $existingRolls->modelKeys();
            $submittedRollIds = collect($rollPayloads)
                ->pluck('entry_roll_id')
                ->filter(fn ($id): bool => $id !== null)
                ->map(fn ($id): int => (int) $id);
            if (
                $submittedRollIds->count() !== $submittedRollIds->unique()->count()
                || ($existingRollIds !== [] && $submittedRollIds->sort()->values()->all() !== collect($existingRollIds)->sort()->values()->all())
                || ($existingRollIds === [] && (count($rollPayloads) !== 1 || $submittedRollIds->isNotEmpty()))
            ) {
                throw ValidationException::withMessages([
                    'rolls' => 'Daftar roll edit tidak sama dengan roll pada riwayat ini.',
                ]);
            }

            $normalizedRolls = [];
            $totalOk = 0;
            $totalDofu = 0;
            $totalNg = 0;
            foreach ($rollPayloads as $index => $rollPayload) {
                $rollId = isset($rollPayload['entry_roll_id']) ? (int) $rollPayload['entry_roll_id'] : null;
                if ($rollId !== null && ! $existingRolls->contains('id', $rollId)) {
                    throw ValidationException::withMessages([
                        "rolls.$index.entry_roll_id" => 'Roll tidak termasuk dalam riwayat ini.',
                    ]);
                }
                $defects = $this->normalizeEditedDefects(
                    $rollPayload['defects'] ?? [],
                    "rolls.$index.defects",
                    $lockedEntry,
                );
                $ok = (int) $rollPayload['ok'];
                $dofu = (int) $rollPayload['dofu'];
                $normalizedRolls[] = [
                    'entry_roll_id' => $rollId,
                    'ok' => $ok,
                    'dofu' => $dofu,
                    'defects' => $defects,
                ];
                $totalOk += $ok;
                $totalDofu += $dofu;
                $totalNg += (int) collect($defects)->sum('meter');
            }

            $unassignedDefects = $this->normalizeEditedDefects(
                $validated['unassigned_defects'] ?? [],
                'unassigned_defects',
                $lockedEntry,
            );
            $totalNg += (int) collect($unassignedDefects)->sum('meter');
            if ($totalOk + $totalNg <= 0) {
                throw ValidationException::withMessages([
                    'rolls' => 'Isi OK atau NG terlebih dahulu.',
                ]);
            }
            $newUsage = round($totalOk + $totalNg + $totalDofu, 2);

            $beforeValues = $this->joinWipEntryAuditValues($lockedEntry, $existingRolls);
            $stockService = app(WarehouseWipService::class);
            $activeConsumed = $stockService->activeConsumedByReference($lockedEntry);
            $oldUsage = (float) $lockedEntry->actual_meter;
            $usageDelta = round($newUsage - $oldUsage, 2);
            $autoWarehouseEnabled = (bool) config('warehouse.allow_auto_warehouse_on_scan', true);
            $consumedDelta = 0.0;

            if ($usageDelta > 0) {
                $available = round((float) WarehouseWip::query()
                    ->whereRaw('UPPER(TRIM(wip_code)) = ?', [mb_strtoupper(trim((string) $lockedEntry->wip_code))])
                    ->where('status', WarehouseWip::STATUS_IN_STOCK)
                    ->where('qty_remaining', '>', 0)
                    ->sum('qty_remaining'), 2);
                $stockShortage = max(round($usageDelta - $available, 2), 0);
                if ($stockShortage > 0 && $autoWarehouseEnabled && ! ($validated['auto_stock_confirmed'] ?? false)) {
                    return [
                        'confirmation_required' => 'auto_stock_adjustment',
                        'available_qty' => $available,
                        'requested_qty' => $usageDelta,
                        'auto_stock_lot' => $this->lotForEntryStock($lockedEntry),
                        'message' => 'Sisa stok '.self::formatMeter($available).' m, kenaikan pemakaian '
                            .self::formatMeter($usageDelta).' m. Lanjutkan dan tambahkan selisih sebagai stok otomatis?',
                    ];
                }

                $consumeFromWarehouse = min($usageDelta, $available);
                if ($consumeFromWarehouse > 0) {
                    $stockService->consumeFifo(
                        (string) $lockedEntry->wip_code,
                        $consumeFromWarehouse,
                        $lockedEntry,
                        (int) $request->user()->id,
                        null,
                        'Edit pemakaian Join WIP '.$lockedEntry->wip_code,
                    );
                    $consumedDelta += $consumeFromWarehouse;
                }

                if ($stockShortage > 0 && $autoWarehouseEnabled && ($validated['auto_stock_confirmed'] ?? false)) {
                    $lot = trim((string) ($validated['auto_stock_lot'] ?? ''));
                    if ($lot === '') {
                        $lot = $this->lotForEntryStock($lockedEntry) ?? '';
                    }
                    if ($lot === '') {
                        throw ValidationException::withMessages([
                            'auto_stock_lot' => 'Lot WIP wajib diisi untuk membuat stok otomatis saat edit.',
                        ]);
                    }
                    $autoKey = hash('sha256', implode("\0", [
                        mb_strtoupper(trim((string) $lockedEntry->wip_code)),
                        mb_strtoupper($lot),
                        (string) $lockedEntry->getKey(),
                        $validated['request_id'],
                    ]));
                    $autoRoll = $stockService->createAutoScanRoll(
                        (string) $lockedEntry->wip_code,
                        $lot,
                        $stockShortage,
                        $autoKey,
                        $lockedEntry,
                        (int) $request->user()->id,
                    );
                    $automaticConsumption = $stockService->consumeFifo(
                        (string) $lockedEntry->wip_code,
                        $stockShortage,
                        $lockedEntry,
                        (int) $request->user()->id,
                        (int) $autoRoll->getKey(),
                        'Edit pemakaian Join WIP '.$lockedEntry->wip_code.' · lot '.$lot,
                    );
                    $consumedDelta += round($stockShortage - (float) $automaticConsumption['shortage'], 2);
                }

                if ($stockShortage > 0 && ! $autoWarehouseEnabled && config('warehouse.join_wip_require_stock', false)) {
                    throw ValidationException::withMessages([
                        'entry' => 'Stok WIP kurang '.self::formatMeter($stockShortage).' m.',
                    ]);
                }
            } elseif ($usageDelta < 0) {
                $toReturn = max(round($activeConsumed - $newUsage, 2), 0);
                if ($toReturn > 0) {
                    $stockService->reverseQuantityByReference(
                        $lockedEntry,
                        $toReturn,
                        (int) $request->user()->id,
                        'Pengurangan pemakaian Join WIP melalui edit riwayat.',
                    );
                    $activeConsumed = max(round($activeConsumed - $toReturn, 2), 0);
                }
            }

            if ($usageDelta > 0) {
                $activeConsumed = round($activeConsumed + $consumedDelta, 2);
            }
            $stockShortage = max(round($newUsage - $activeConsumed, 2), 0);
            if ($stockShortage > 0 && config('warehouse.join_wip_require_stock', false)) {
                throw ValidationException::withMessages([
                    'entry' => 'Stok WIP kurang '.self::formatMeter($stockShortage).' m.',
                ]);
            }

            if ((int) $lockedEntry->sch_join_wip_id !== (int) $scheduleRow->id
                || $lockedEntry->product_uid !== $scheduleRow->product_uid) {
                $lockedEntry->sch_join_wip_id = $scheduleRow->id;
                $lockedEntry->product_uid = $scheduleRow->product_uid;
            }

            $rollIdsByIndex = [];
            foreach ($normalizedRolls as $index => $rollData) {
                $roll = $rollData['entry_roll_id'] !== null
                    ? $existingRolls->firstWhere('id', $rollData['entry_roll_id'])
                    : null;
                if (! $roll) {
                    $roll = new JoinWipEntryRoll([
                        'join_wip_entry_id' => $lockedEntry->id,
                        'roll_no' => ((int) $existingRolls->max('roll_no')) + 1,
                    ]);
                }
                $roll->forceFill([
                    'ok_meter' => $rollData['ok'],
                    'dofu_meter' => $rollData['dofu'],
                ])->save();
                $rollIdsByIndex[$index] = (int) $roll->getKey();
            }

            $lockedEntry->defects()->delete();
            foreach ($normalizedRolls as $index => $rollData) {
                foreach ($rollData['defects'] as $defect) {
                    $lockedEntry->defects()->create([
                        'entry_roll_id' => $rollIdsByIndex[$index],
                        ...$defect,
                    ]);
                }
            }
            foreach ($unassignedDefects as $defect) {
                $lockedEntry->defects()->create([
                    'entry_roll_id' => null,
                    ...$defect,
                ]);
            }

            $lockedEntry->forceFill([
                'actual_meter' => $newUsage,
                'good_meter' => $totalOk,
                'dofu_meter' => $totalDofu,
                'stock_shortage' => $stockShortage,
            ])->save();
            $lockedEntry->load(['rolls', 'defects']);
            $afterValues = $this->joinWipEntryAuditValues($lockedEntry, $lockedEntry->rolls);
            JoinWipEntryAudit::query()->create([
                'join_wip_entry_id' => $lockedEntry->id,
                'user_id' => $request->user()->id,
                'request_id' => $validated['request_id'],
                'old_values' => $beforeValues,
                'new_values' => $afterValues,
            ]);

            $this->refreshScheduleActual($scheduleRow);

            return [
                'message' => 'Perubahan riwayat berhasil disimpan.',
                'entry_id' => (int) $lockedEntry->id,
                'updated_at' => $lockedEntry->updated_at?->format('Y-m-d H:i:s.u'),
                'actual_meter' => (float) $lockedEntry->actual_meter,
                'good_meter' => (float) $lockedEntry->good_meter,
                'dofu_meter' => (float) $lockedEntry->dofu_meter,
                'defect_meter' => (float) $lockedEntry->defects()->sum('meter'),
                'stock_shortage' => (float) $lockedEntry->stock_shortage,
                'progress' => $this->progressForRow($scheduleRow),
            ];
        }, attempts: 3);

        return response()->json($result);
    }

    public function storeDefects(Request $request, JoinWipEntry $entry): JsonResponse
    {
        return $this->replaceDefects($request, $entry);
    }

    public function updateDefects(Request $request, JoinWipEntry $entry): JsonResponse
    {
        return $this->replaceDefects($request, $entry);
    }

    public function storeLateDefects(Request $request, JoinWipEntry $entry): JsonResponse
    {
        $validated = $request->validate([
            'rolls' => ['required', 'array', 'min:1', 'max:50'],
            'rolls.*.entry_roll_id' => ['required', 'integer'],
            'rolls.*.defects' => ['required', 'array', 'min:1', 'max:30'],
            'rolls.*.defects.*.defect_type_id' => ['nullable', 'integer'],
            'rolls.*.defects.*.defect_name_other' => ['nullable', 'string', 'max:100'],
            'rolls.*.defects.*.meter' => ['required', 'integer', 'gte:1'],
        ]);

        $payloadRolls = $request->input('rolls', []);
        $result = DB::transaction(function () use ($payloadRolls, $request, $entry): array {
            $lockedEntry = JoinWipEntry::query()->lockForUpdate()->findOrFail($entry->getKey());
            if ($lockedEntry->isCanceled()) {
                throw ValidationException::withMessages([
                    'rolls' => 'Defect susulan tidak dapat ditambahkan karena pemakaian sudah dibatalkan.',
                ]);
            }
            $newNg = 0;
            foreach ($payloadRolls as $rollIndex => $payload) {
                $roll = JoinWipEntryRoll::query()->lockForUpdate()
                    ->whereKey((int) $payload['entry_roll_id'])
                    ->where('join_wip_entry_id', $lockedEntry->id)
                    ->first();
                if (! $roll) {
                    throw ValidationException::withMessages([
                        "rolls.$rollIndex.entry_roll_id" => 'Roll yang dipilih tidak ditemukan.',
                    ]);
                }

                $rollNewNg = 0;
                $seen = [];
                foreach ($payload['defects'] as $defectIndex => $defect) {
                    $meter = (int) $defect['meter'];
                    $typeId = isset($defect['defect_type_id']) ? (int) $defect['defect_type_id'] : null;
                    $other = trim((string) ($defect['defect_name_other'] ?? ''));
                    $typeName = trim((string) ($defect['type'] ?? ''));
                    if ($typeId) {
                        $master = DefectType::query()->whereKey($typeId)->where('is_active', true)->first();
                        if (! $master) {
                            throw ValidationException::withMessages([
                                "rolls.$rollIndex.defects.$defectIndex" => 'Jenis defect tidak aktif atau tidak ditemukan.',
                            ]);
                        }
                        $name = mb_strtolower($master->name);
                    } elseif ($typeName !== '') {
                        $master = DefectType::query()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower($typeName)])
                            ->where('is_active', true)
                            ->first();
                        if (! $master) {
                            throw ValidationException::withMessages([
                                "rolls.$rollIndex.defects.$defectIndex" => 'Jenis defect tidak aktif atau tidak ditemukan.',
                            ]);
                        }
                        $typeId = (int) $master->id;
                        $name = mb_strtolower($master->name);
                    } else {
                        $name = mb_strtolower($other);
                        if ($name === '') {
                            throw ValidationException::withMessages([
                                "rolls.$rollIndex.defects.$defectIndex" => 'Nama jenis defect wajib diisi.',
                            ]);
                        }
                    }
                    if (in_array($name, $seen, true)) {
                        throw ValidationException::withMessages([
                            "rolls.$rollIndex.defects.$defectIndex" => 'Jenis defect tidak boleh duplikat dalam satu roll.',
                        ]);
                    }
                    $seen[] = $name;
                    $rollNewNg += $meter;
                }
                if ($rollNewNg > (float) $roll->ok_meter) {
                    throw ValidationException::withMessages([
                        "rolls.$rollIndex" => 'NG tambahan pada Roll '.$roll->roll_no.' melebihi OK yang tersisa.',
                    ]);
                }
                $newNg += $rollNewNg;

                foreach ($payload['defects'] as $defect) {
                    $meter = (int) $defect['meter'];
                    $typeId = isset($defect['defect_type_id']) ? (int) $defect['defect_type_id'] : null;
                    $other = trim((string) ($defect['defect_name_other'] ?? ''));
                    if (! $typeId && trim((string) ($defect['type'] ?? '')) !== '') {
                        $typeId = (int) DefectType::query()
                            ->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim((string) $defect['type']))])
                            ->where('is_active', true)
                            ->value('id');
                    }
                    $lockedEntry->defects()->create([
                        'entry_roll_id' => $roll->id,
                        'defect_type_id' => $typeId ?: null,
                        'defect_name_other' => $typeId ? null : $other,
                        'needs_review' => $typeId ? false : true,
                        'meter' => $meter,
                    ]);
                }
                $roll->forceFill([
                    'ok_meter' => round((float) $roll->ok_meter - $rollNewNg, 2),
                ])->save();
            }

            if ($newNg <= 0) {
                throw ValidationException::withMessages([
                    'rolls' => 'Belum ada defect susulan yang diisi.',
                ]);
            }

            $lockedEntry->forceFill([
                'good_meter' => round((float) $lockedEntry->good_meter - $newNg, 2),
                'defects_updated_by' => $request->user()->id,
                'defects_updated_at' => now(),
            ])->save();

            return [
                'defect_meter' => $newNg,
                'progress' => $this->progressForRow($lockedEntry->scheduleRow),
            ];
        }, attempts: 3);

        return response()->json([
            'message' => 'Defect susulan berhasil disimpan.',
            ...$result,
        ]);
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
            $autoStockCanceled = app(WarehouseWipService::class)->cleanupCanceledEntryStock(
                $lockedEntry,
                (int) $request->user()->id,
            );
            $this->refreshScheduleActual($scheduleRow);

            return [
                'message' => $autoStockCanceled
                    ? 'Pemakaian dibatalkan; stok WIP otomatis juga dibatalkan dan dikembalikan.'
                    : 'Pemakaian dibatalkan dan stok WIP yang digunakan berhasil dikembalikan.',
                'progress' => $this->progressForRow($scheduleRow),
            ];
        }, attempts: 3);

        return response()->json($result);
    }

    private function currentScheduleRowForEntry(JoinWipEntry $entry): SchJoinWip
    {
        $entrySnapshot = JoinWipEntry::query()
            ->with('scheduleRow.productionRow.header')
            ->findOrFail($entry->id);
        $sourceHeader = $entrySnapshot->scheduleRow?->productionRow?->header;
        if (! $sourceHeader) {
            throw ValidationException::withMessages([
                'entry' => 'Jadwal untuk riwayat ini tidak ditemukan.',
            ]);
        }

        $latestHeader = SchProdHeader::query()
            ->whereDate('schedule_date', $sourceHeader->schedule_date->toDateString())
            ->where('shift', $sourceHeader->shift)
            ->orderByDesc('id')
            ->lockForUpdate()
            ->firstOrFail();
        $productUid = $entry->product_uid
            ?: $entrySnapshot->scheduleRow?->product_uid
            ?: $entrySnapshot->scheduleRow?->productionRow?->product_uid;
        $scheduleRow = SchJoinWip::query()
            ->whereHas('productionRow', function (Builder $query) use ($latestHeader, $productUid): void {
                $query->where('schprod_id', $latestHeader->prod_id);
                if ($productUid) {
                    $query->where('product_uid', $productUid);
                }
            })
            ->lockForUpdate()
            ->first();

        if (! $scheduleRow && (int) $sourceHeader->getKey() === (int) $latestHeader->getKey()) {
            $scheduleRow = SchJoinWip::query()->lockForUpdate()->find($entry->sch_join_wip_id);
        }
        if (! $scheduleRow) {
            throw ValidationException::withMessages([
                'entry' => 'Baris produk untuk riwayat ini tidak ditemukan pada revisi terbaru.',
            ]);
        }
        $this->assertCurrentScheduleRow($scheduleRow);

        return $scheduleRow;
    }

    /**
     * @param  array<int, array{defect_type_id?: int|null, defect_name_other?: string|null, meter: int}>  $defects
     * @return array<int, array{defect_type_id: int|null, defect_name_other: string|null, needs_review: bool, meter: int}>
     */
    private function normalizeEditedDefects(array $defects, string $field, JoinWipEntry $entry): array
    {
        $normalized = [];
        $seen = [];
        foreach (array_values($defects) as $index => $defect) {
            $meter = (int) $defect['meter'];
            if ($meter === 0) {
                continue;
            }

            $typeId = isset($defect['defect_type_id']) ? (int) $defect['defect_type_id'] : null;
            $other = trim((string) ($defect['defect_name_other'] ?? ''));
            if (($typeId !== null) === ($other !== '')) {
                throw ValidationException::withMessages([
                    "$field.$index" => 'Pilih satu jenis defect master atau isi nama defect lainnya.',
                ]);
            }

            if ($typeId !== null) {
                $master = DefectType::query()->find($typeId);
                $wasUsed = JoinWipEntryDefect::query()
                    ->where('join_wip_entry_id', $entry->id)
                    ->where('defect_type_id', $typeId)
                    ->exists();
                if (! $master || (! $master->is_active && ! $wasUsed)) {
                    throw ValidationException::withMessages([
                        "$field.$index.defect_type_id" => 'Jenis defect tidak aktif atau tidak ditemukan.',
                    ]);
                }
                $duplicateKey = 'name:'.mb_strtolower($master->name);
            } else {
                $duplicateKey = 'name:'.mb_strtolower($other);
            }
            if (isset($seen[$duplicateKey])) {
                throw ValidationException::withMessages([
                    "$field.$index" => 'Jenis defect tidak boleh duplikat dalam satu roll.',
                ]);
            }
            $seen[$duplicateKey] = true;
            $normalized[] = [
                'defect_type_id' => $typeId,
                'defect_name_other' => $typeId === null ? $other : null,
                'needs_review' => $typeId === null,
                'meter' => $meter,
            ];
        }

        return $normalized;
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, JoinWipEntryRoll>  $rolls
     * @return array<string, mixed>
     */
    private function joinWipEntryAuditValues(JoinWipEntry $entry, $rolls): array
    {
        return [
            'actual_meter' => (float) $entry->actual_meter,
            'good_meter' => (float) $entry->good_meter,
            'dofu_meter' => (float) $entry->dofu_meter,
            'stock_shortage' => (float) $entry->stock_shortage,
            'rolls' => $rolls->sortBy('roll_no')->values()->map(fn (JoinWipEntryRoll $roll): array => [
                'id' => (int) $roll->id,
                'roll_no' => (int) $roll->roll_no,
                'ok_meter' => (float) $roll->ok_meter,
                'dofu_meter' => (float) $roll->dofu_meter,
            ])->all(),
            'defects' => $entry->defects()->orderBy('id')->get()->map(fn (JoinWipEntryDefect $defect): array => [
                'entry_roll_id' => $defect->entry_roll_id ? (int) $defect->entry_roll_id : null,
                'defect_type_id' => $defect->defect_type_id ? (int) $defect->defect_type_id : null,
                'defect_name_other' => $defect->defect_name_other,
                'needs_review' => (bool) $defect->needs_review,
                'meter' => (float) $defect->meter,
            ])->all(),
        ];
    }

    private function lotForEntryStock(JoinWipEntry $entry): ?string
    {
        $movement = WarehouseWipMovement::query()
            ->with('warehouseWip:id,lot_production')
            ->where('type', WarehouseWipMovement::TYPE_OUT)
            ->where('reference_type', $entry->getMorphClass())
            ->where('reference_id', $entry->getKey())
            ->orderBy('id')
            ->first();
        $lot = trim((string) ($movement?->warehouseWip?->lot_production ?? ''));

        return $lot !== '' ? $lot : null;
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

    private function scheduleResponse(SchProdHeader $header, bool $openedOlderRevision = false): JsonResponse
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
            ->with([
                'movements' => fn (HasMany $movements) => $movements
                    ->where('type', WarehouseWipMovement::TYPE_OUT)
                    ->with('warehouseWip.scheduleItem'),
            ])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->groupBy('product_uid');
        $actualWipCodes = $entries->flatten(1)
            ->pluck('wip_code')
            ->map(fn ($code): string => mb_strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values();
        $wipSpecificationsByCode = $actualWipCodes->isEmpty()
            ? collect()
            : SchWip::query()
                ->whereIn(DB::raw('UPPER(TRIM(wip_code))'), $actualWipCodes->all())
                ->orderByDesc('id')
                ->get([
                    'id',
                    'wip_code',
                    'foam_code',
                    'type_foam',
                    'width',
                    'thickness',
                    'scrim',
                    'scrim_code',
                    'scrim_width',
                    'wip_ft',
                ])
                ->unique(fn (SchWip $item): string => mb_strtoupper(trim((string) $item->wip_code)))
                ->keyBy(fn (SchWip $item): string => mb_strtoupper(trim((string) $item->wip_code)));

        $rows->each(function (SchJoinWip $row) use ($entries): void {
            $uids = $row->getAttribute('presentation_product_uids') ?? [];
            $actual = collect($uids)->flatMap(fn ($uid) => $entries->get($uid, collect()))->sum('actual_meter');
            $row->setAttribute('actual_meter', round((float) $actual, 2));
        });
        $stock = app(SchJoinWipStockAvailabilityService::class)->calculate($rows);

        $items = $rows->values()->map(function (SchJoinWip $row) use ($stock, $entries, $wipSpecificationsByCode): array {
            $sourceIds = $row->getAttribute('presentation_source_ids') ?? [$row->id];
            $sourceUids = $row->getAttribute('presentation_product_uids') ?? [];
            $relatedEntries = collect($sourceUids)->flatMap(fn ($uid) => $entries->get($uid, collect()));
            $actual = round((float) $relatedEntries->sum('actual_meter'), 2);
            $defect = round((float) $relatedEntries->sum(fn (JoinWipEntry $entry) => $entry->defects_sum_meter ?? 0), 2);
            $dofu = round((float) $relatedEntries->sum('dofu_meter'), 2);
            $good = round((float) $relatedEntries->sum('good_meter'), 2);
            $row->setAttribute('actual_meter', $actual);

            return [
                'id' => (int) $row->id,
                'schedule_row_ids' => array_map('intval', $sourceIds),
                'wip_code' => $row->wip_code,
                'wip_plan_code' => $row->wip_code,
                'wip_actual_codes' => $relatedEntries
                    ->pluck('wip_code')
                    ->filter()
                    ->map(fn ($code): string => trim((string) $code))
                    ->filter()
                    ->unique(fn (string $code): string => mb_strtoupper($code))
                    ->values()
                    ->all(),
                'actual_entries' => $relatedEntries
                    ->values()
                    ->map(fn (JoinWipEntry $entry): array => $this->actualEntryData(
                        $entry,
                        $row,
                        $wipSpecificationsByCode->get(mb_strtoupper(trim((string) $entry->wip_code))),
                    ))
                    ->all(),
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
                'dofu_meter' => $dofu,
                'good_meter' => $good,
                'status' => $row->actualMeterDisplay(),
                'stock' => $stock[$row->id] ?? null,
                'source_count' => (int) $row->getAttribute('presentation_source_count'),
                'source_details' => $row->getAttribute('presentation_source_details'),
                'specification_conflict' => (bool) $row->getAttribute('presentation_specification_conflict'),
                'entry_row_id' => (int) $row->id,
            ];
        });

        return response()->json([
            'message' => $openedOlderRevision
                ? 'QR jadwal lama dibuka ke revisi terbaru.'
                : 'Schedule Join WIP berhasil dimuat.',
            'opened_latest_revision' => $openedOlderRevision,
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
                'dofu_meter' => round((float) $items->sum('dofu_meter'), 2),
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

        $latestHeader = SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->where('shift', $header->shift)
            ->orderByDesc('id')
            ->first();
        if ((int) $header->getKey() !== (int) $latestHeader?->getKey()) {
            throw ValidationException::withMessages([
                'schedule_stale' => 'Jadwal berubah; revisi terbaru akan dimuat. Buka kembali baris yang sesuai sebelum melanjutkan.',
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
        $entries = $entries
            ->withSum('defects', 'meter')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
        $actual = round((float) $entries->sum('actual_meter'), 2);
        $defect = round((float) $entries->sum('defects_sum_meter'), 2);
        $dofu = round((float) $entries->sum('dofu_meter'), 2);
        $good = round((float) $entries->sum('good_meter'), 2);

        return [
            'actual_meter' => $actual,
            'defect_meter' => $defect,
            'dofu_meter' => $dofu,
            'good_meter' => $good,
            'schedule_row_ids' => $rowIds,
            'actual_entries' => $entries
                ->map(fn (JoinWipEntry $entry): array => $this->actualEntryData($entry, $group))
                ->all(),
        ];
    }

    private function actualEntryData(
        JoinWipEntry $entry,
        SchJoinWip $planRow,
        ?SchWip $fallbackSpecification = null,
    ): array
    {
        $actualSpecifications = $entry->relationLoaded('movements')
            ? $entry->movements
                ->map(fn (WarehouseWipMovement $movement) => $movement->warehouseWip?->scheduleItem)
                ->filter()
                ->unique('id')
                ->values()
            : collect();
        if ($actualSpecifications->isEmpty() && $fallbackSpecification) {
            $actualSpecifications = collect([$fallbackSpecification]);
        }

        return [
            'id' => (int) $entry->id,
            'wip_code' => trim((string) $entry->wip_code),
            'actual_specifications' => $actualSpecifications
                ->map(fn (SchWip $item): array => [
                    'foam_code' => $item->foam_code,
                    'type_foam' => $item->type_foam,
                    'width' => $item->width,
                    'thickness' => $item->thickness,
                    'scrim' => $item->scrim,
                    'scrim_code' => $item->scrim_code,
                    'scrim_width' => $item->scrim_width,
                    'wip_ft' => $item->wip_ft,
                ])
                ->all(),
            'actual_meter' => (float) $entry->actual_meter,
            'good_meter' => (float) $entry->good_meter,
            'defect_meter' => round((float) ($entry->defects_sum_meter ?? 0), 2),
            'dofu_meter' => (float) $entry->dofu_meter,
            'substitute_reason' => $entry->substitute_reason,
            'reason_label' => app(JoinWipCandidateService::class)->reasonLabel($entry->substitute_reason),
            'is_substitute' => $entry->substitute_reason !== null
                && mb_strtoupper(trim((string) $entry->wip_code))
                !== mb_strtoupper(trim((string) $planRow->wip_code)),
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
