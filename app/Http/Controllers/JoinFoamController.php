<?php

namespace App\Http\Controllers;

use App\Models\ItemMaster;
use App\Models\JoinFoamScan;
use App\Models\JoinFoamTrialUsage;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Models\WarehouseFoam;
use App\Models\WarehouseScrim;
use App\Services\WarehouseFoamStockService;
use App\Services\WarehouseScrimStockService;
use App\Services\WarehouseWipService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class JoinFoamController extends Controller
{
    public function index(): View
    {
        return view('production.join-foam');
    }

    public function schedule(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
        ]);
        $scheduleCode = mb_strtolower(trim($validated['schedule_code']));
        if (str_starts_with($scheduleCode, 'jwip-')) {
            return response()->json(['message' => 'Ini QR Join WIP. Gunakan halaman Join WIP.'], 422);
        }

        $header = SchWipHeader::query()
            ->whereRaw('LOWER(TRIM(wip_id)) = ?', [$scheduleCode])
            ->whereNull('archived_at')
            ->with([
                'items.scans' => fn ($query) => $query->with('scrimMovements')->orderByDesc('scanned_at')->orderByDesc('id'),
                'items.trialUsages.user',
                'items.trialUsages.warehouseFoam',
            ])
            ->first();

        if (! $header) {
            return response()->json(['message' => 'Schedule WIP tidak ditemukan.'], 404);
        }

        return response()->json([
            'schedule' => [
                'wip_id' => $header->wip_id,
                'schedule_date' => $header->schedule_date?->format('Y-m-d'),
                'schedule_title' => $header->schedule_date?->translatedFormat('l, d F Y'),
            ],
            'items' => $header->items
                ->sortBy('id')
                ->values()
                ->map(fn (SchWip $item): array => $this->formatItem($item))
                ->all(),
            'summary' => $this->formatSummary($header->items),
        ]);
    }

    public function scan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
            'barcode' => ['required', 'string'],
        ]);
        $barcode = trim($validated['barcode']);
        $segments = explode('|', $barcode);

        if (count($segments) !== 8) {
            return response()->json(['message' => 'Format barcode tidak valid.'], 422);
        }
        if (trim($segments[1]) === '' || trim($segments[2]) === '' || trim($segments[7]) === '') {
            return response()->json(['message' => 'Lot Looper, Foam Code, dan Lot Foaming wajib tersedia pada barcode.'], 422);
        }

        $scheduleCode = mb_strtolower(trim($validated['schedule_code']));
        if (str_starts_with($scheduleCode, 'jwip-')) {
            return response()->json(['message' => 'Ini QR Join WIP. Gunakan halaman Join WIP.'], 422);
        }
        $header = SchWipHeader::query()
            ->whereRaw('LOWER(TRIM(wip_id)) = ?', [$scheduleCode])
            ->whereNull('archived_at')
            ->first();

        if (! $header) {
            return response()->json(['message' => 'Schedule WIP tidak ditemukan.'], 404);
        }

        try {
            $result = DB::transaction(function () use ($header, $barcode, $segments, $request): array {
                $item = null;
                $selectedFoamType = null;
                $matchingRegularFound = false;
                $matchingTrialFound = false;
                $fullRollType = null;
                $candidates = $header->items()->orderBy('id')->lockForUpdate()->get();

                foreach ($candidates as $candidate) {
                    $foamType = $this->matchesFoam($candidate, $segments[2]);
                    if ($foamType === null) {
                        continue;
                    }

                    if ($candidate->isTrial()) {
                        $matchingTrialFound = true;

                        continue;
                    }

                    $matchingRegularFound = true;
                    if (! is_numeric($candidate->roll) || (int) $candidate->roll <= 0) {
                        throw ValidationException::withMessages([
                            'barcode' => 'Target roll WIP belum diisi.',
                        ]);
                    }

                    $isAltScan = $foamType === 'alt';
                    $actualRoll = $candidate->scans()->count();
                    $actualRollAlt = $candidate->scans()->where('is_alt', true)->count();
                    $rollAlt = (int) ($candidate->roll_alt ?? 0);
                    $hasCapacity = $isAltScan
                        ? ($rollAlt > 0
                            ? $actualRollAlt < $rollAlt
                            : $actualRoll < (int) $candidate->roll)
                        : ($rollAlt > 0
                            ? $actualRoll - $actualRollAlt < (int) $candidate->roll - $rollAlt
                            : $actualRoll < (int) $candidate->roll);

                    if ($hasCapacity) {
                        $item = $candidate;
                        $selectedFoamType = $foamType;

                        break;
                    }

                    $fullRollType ??= $isAltScan ? 'alt' : 'utama';
                }

                if (! $matchingRegularFound && $matchingTrialFound) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Foam ini hanya ada di baris TRIAL. Isi pemakaian trial secara manual.',
                    ]);
                }
                if (! $matchingRegularFound) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Foam code barcode tidak ada di jadwal ini (utama atau alternatif).',
                    ]);
                }
                if (! $item) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Roll foam '.$fullRollType.' untuk WIP ini sudah terpenuhi.',
                    ]);
                }

                $stockService = app(WarehouseFoamStockService::class);
                $matchingRolls = $stockService->matchingRollsForBarcode($barcode, $segments, true);
                if ($matchingRolls->count() > 1) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Terdapat lebih dari satu roll Warehouse Foam yang cocok. Periksa data penerimaan.',
                    ]);
                }
                $roll = $matchingRolls->first();
                if (! $roll && config('warehouse.join_foam_require_receiving', true)) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Roll belum tercatat di Foam Receiving.',
                    ]);
                }
                if ($roll && ($roll->status !== WarehouseFoam::STATUS_IN_STOCK || (float) $roll->qty_remaining <= 0)) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Roll ini sudah habis dipakai.',
                    ]);
                }

                if ($roll) {
                    $actual = (float) $roll->qty_remaining;
                } else {
                    if (! is_numeric($segments[6]) || (float) $segments[6] <= 0) {
                        throw ValidationException::withMessages([
                            'barcode' => 'Nilai aktual barcode tidak valid untuk scan tanpa receiving.',
                        ]);
                    }
                    $actual = (float) $segments[6];
                }

                $scrimCode = trim((string) $item->scrim_code);
                $scrimStockService = app(WarehouseScrimStockService::class);
                if ($scrimCode !== '' && config('warehouse.join_foam_require_scrim_stock', false)) {
                    $availability = $scrimStockService->lockedAvailability($scrimCode, $actual);
                    if ($availability['shortage'] > 0) {
                        throw ValidationException::withMessages([
                            'scrim_code' => 'Stok scrim '.$scrimCode.' kurang '.$this->formatMeters($availability['shortage']).' m.',
                        ]);
                    }
                }

                $scan = $item->scans()->create([
                    'barcode_raw' => $barcode,
                    'foam_code_scan' => $segments[2],
                    'is_alt' => $selectedFoamType === 'alt',
                    'aktual' => $actual,
                    'lot_looper' => trim($segments[1]),
                    'lot_produksi' => trim($segments[7]),
                    'scanned_by' => $request->user()->getKey(),
                    'scanned_at' => now(),
                ]);

                if ($roll) {
                    $movement = $stockService->consume(
                        $roll->id,
                        $actual,
                        $scan,
                        $request->user()->getKey(),
                        'Pemakaian roll pada Join Foam.',
                    );
                    $scan->forceFill([
                        'warehouse_foam_id' => $roll->id,
                        'warehouse_foam_movement_id' => $movement->id,
                    ])->save();
                }

                $scrimResult = ['movements' => collect(), 'shortage' => 0.0];
                if ($scrimCode !== '') {
                    $scrimResult = $scrimStockService->consumeFifo(
                        $scrimCode,
                        $actual,
                        $scan,
                        $request->user()->getKey(),
                        note: 'Join Foam · '.$item->schwip_id.' · '.$scrimCode,
                    );
                    $scan->forceFill([
                        'scrim_code_used' => $scrimCode,
                        'scrim_shortage' => $scrimResult['shortage'],
                    ])->save();
                }

                $this->refreshTotals($item);
                $warehouseWipResult = $item->isTrial()
                    ? ['rolls' => collect(), 'pending_scans' => 0]
                    : app(WarehouseWipService::class)->onScanCreated(
                        $item,
                        $scan,
                        $request->user()->getKey(),
                    );
                $header->load([
                    'items.scans' => fn ($query) => $query->with(['scrimMovements', 'warehouseWip'])->orderByDesc('scanned_at')->orderByDesc('id'),
                    'items.trialUsages.user',
                    'items.trialUsages.warehouseFoam',
                ]);

                $actualRoll = $item->scans()->count();
                $actualRollAlt = $item->scans()->where('is_alt', true)->count();
                $rollTypeTarget = $scan->is_alt
                    ? ((int) $item->roll_alt > 0 ? (int) $item->roll_alt : (int) $item->roll)
                    : max((int) $item->roll - (int) $item->roll_alt, 0);
                $rollTypeActual = $scan->is_alt
                    ? $actualRollAlt
                    : max($actualRoll - $actualRollAlt, 0);
                $message = (string) $item->wip_code.' · roll '.($scan->is_alt ? 'alt ' : 'utama ')
                    .$rollTypeActual.'/'.$rollTypeTarget
                    .' · '.$this->formatMeters($actual).' m tercatat. Sisa roll: '
                    .$this->formatMeters($roll ? (float) $roll->qty_remaining - $actual : 0).' m.';
                if ($roll && $actual < (float) $item->qty_foam) {
                    $message .= ' Roll sisa '.$this->formatMeters($actual).' m lebih pendek dari Qty Foam '
                        .$this->formatMeters((float) $item->qty_foam).' m.';
                }
                if (! $roll) {
                    $message .= ' Peringatan: roll belum tercatat di Warehouse Foam; stok tidak berubah.';
                }
                if ($scrimCode === '') {
                    $message .= ' Scrim code belum diisi pada WIP ini, stok scrim tidak dikurangi.';
                } else {
                    $touchedRolls = $scrimResult['movements']->map(function ($movement): string {
                        $scrimRoll = $movement->warehouseScrim;
                        $rollName = trim((string) $scrimRoll?->roll_no) !== ''
                            ? (string) $scrimRoll->roll_no
                            : (string) ($scrimRoll?->lot_production ?? '-');
                        $suffix = (float) $movement->qty_after <= 0 ? ', habis' : '';

                        return '-'.$this->formatMeters((float) $movement->qty).' m (roll '.$rollName.$suffix.')';
                    })->implode(', ');
                    if ($touchedRolls !== '') {
                        $message .= ' Scrim '.$scrimCode.': '.$touchedRolls.'.';
                    } else {
                        $message .= ' Scrim '.$scrimCode.': tidak ada stok scrim yang dikurangi.';
                    }
                    if ($scrimResult['shortage'] > 0) {
                        $message .= ' Stok scrim '.$scrimCode.' kurang '.$this->formatMeters($scrimResult['shortage']).' m (tercatat).';
                    }
                }
                if (! $item->isTrial()) {
                    foreach ($warehouseWipResult['rolls'] as $warehouseWip) {
                        $message .= ' WIP '.(string) $item->wip_code.' roll '.$warehouseWip->roll_no
                            .' terbentuk: '.$this->formatMeters((float) $warehouseWip->qty).' m, lot '
                            .$warehouseWip->lot_production.'.';
                    }
                    if ($warehouseWipResult['rolls']->isEmpty()) {
                        $message .= ' Menunggu pasangan scan ('.$warehouseWipResult['pending_scans'].'/'
                            .(int) config('warehouse.join_foam_scans_per_wip_roll', 2).').';
                    }
                }

                return [
                    'message' => $message,
                    'item' => $this->loadAndFormatItem($item),
                    'summary' => $this->formatSummary($header->items),
                ];
            }, attempts: 3);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Roll atau movement tidak ditemukan; transaksi Join Foam dibatalkan.',
            ], 422);
        }

        return response()->json($result);
    }

    public function destroyScan(Request $request, JoinFoamScan $scan): JsonResponse
    {
        $itemId = $scan->wip_schedule_item_id;

        try {
            $item = DB::transaction(function () use ($request, $scan, $itemId): SchWip {
            $item = SchWip::query()->lockForUpdate()->findOrFail($itemId);
            $lockedScan = JoinFoamScan::query()->lockForUpdate()->findOrFail($scan->getKey());
            app(WarehouseWipService::class)->onScanDeleting(
                $lockedScan,
                $request->user()->getKey(),
            );
            app(WarehouseScrimStockService::class)->reverseByReference(
                $lockedScan,
                $request->user()->getKey(),
            );
            if ($lockedScan->warehouse_foam_movement_id) {
                app(WarehouseFoamStockService::class)->reverse(
                    $lockedScan->warehouse_foam_movement_id,
                    $request->user()->getKey(),
                );
                $lockedScan->forceFill([
                    'warehouse_foam_id' => null,
                    'warehouse_foam_movement_id' => null,
                ])->save();
            }
            $lockedScan->delete();

            $this->refreshTotals($item);

            return $item;
            }, attempts: 3);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Roll atau movement tidak ditemukan; penghapusan dibatalkan.',
            ], 422);
        }
        $header = $item->header()->with(['items.scans.scrimMovements', 'items.trialUsages.user', 'items.trialUsages.warehouseFoam'])->firstOrFail();

        return response()->json([
            'message' => 'Scan berhasil dihapus dan stok foam serta scrim dikembalikan.',
            'item' => $this->loadAndFormatItem($item),
            'summary' => $this->formatSummary($header->items),
        ]);
    }

    public function trialUsageRolls(int $id): JsonResponse
    {
        $item = SchWip::query()->findOrFail($id);
        if (! $item->isTrial()) {
            return response()->json(['message' => 'Input manual hanya tersedia untuk baris TRIAL.'], 422);
        }

        $foamCode = mb_strtoupper(trim($this->resolveFoamCode($item)));
        $rolls = WarehouseFoam::query()
            ->whereRaw('UPPER(TRIM(foam_code)) = ?', [$foamCode])
            ->where('status', WarehouseFoam::STATUS_IN_STOCK)
            ->where('qty_remaining', '>', 0)
            ->orderByRaw('CASE WHEN qty_remaining < qty THEN 0 ELSE 1 END')
            ->orderBy('received_at')
            ->orderBy('id')
            ->get(['id', 'lot_looper', 'qty_remaining', 'received_at'])
            ->map(fn (WarehouseFoam $roll): array => [
                'id' => $roll->id,
                'lot_looper' => $roll->lot_looper,
                'qty_remaining' => (float) $roll->qty_remaining,
                'received_at' => $roll->received_at?->timezone('Asia/Jakarta')->format('d/m/Y'),
            ])
            ->values();

        return response()->json(['rolls' => $rolls]);
    }

    public function trialUsageScrims(int $id): JsonResponse
    {
        $item = SchWip::query()->findOrFail($id);
        if (! $item->isTrial()) {
            return response()->json(['message' => 'Input manual hanya tersedia untuk baris TRIAL.'], 422);
        }
        $scrimCode = trim((string) $item->scrim_code);
        if ($scrimCode === '') {
            return response()->json(['rolls' => []]);
        }

        $rolls = WarehouseScrim::query()
            ->where('scrim_code', $scrimCode)
            ->where('status', WarehouseScrim::STATUS_IN_STOCK)
            ->where('qty_remaining', '>', 0)
            ->orderByRaw('CASE WHEN qty_remaining < qty THEN 0 ELSE 1 END')
            ->orderBy('received_at')
            ->orderBy('id')
            ->get(['id', 'lot_production', 'roll_no', 'qty_remaining', 'received_at'])
            ->map(fn (WarehouseScrim $roll): array => [
                'id' => $roll->id,
                'lot_production' => $roll->lot_production,
                'roll_no' => $roll->roll_no,
                'qty_remaining' => (float) $roll->qty_remaining,
                'received_at' => $roll->received_at?->timezone('Asia/Jakarta')->format('d/m/Y'),
            ])
            ->values();

        return response()->json(['rolls' => $rolls]);
    }

    public function trialUsageStore(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'meter' => ['required', 'numeric', 'min:0.01', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'warehouse_foam_id' => ['nullable', 'integer', 'min:1'],
            'warehouse_scrim_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'meter.required' => 'Meter terpakai wajib diisi.',
            'meter.numeric' => 'Meter terpakai harus berupa angka.',
            'meter.min' => 'Meter terpakai minimal 0,01 m.',
            'meter.regex' => 'Meter terpakai maksimal 2 angka desimal.',
        ]);

        try {
            $result = DB::transaction(function () use ($request, $id, $validated): array {
                $item = SchWip::query()->lockForUpdate()->findOrFail($id);
                if (! $item->isTrial()) {
                    throw ValidationException::withMessages([
                        'item' => 'Input manual hanya tersedia untuk baris TRIAL.',
                    ]);
                }

                $warehouseFoamId = $validated['warehouse_foam_id'] ?? null;
                $warehouseScrimId = $validated['warehouse_scrim_id'] ?? null;
                $foamRoll = null;
                if ($warehouseFoamId !== null) {
                    $foamRoll = WarehouseFoam::query()->lockForUpdate()->find($warehouseFoamId);
                    if (! $foamRoll) {
                        throw ValidationException::withMessages([
                            'warehouse_foam_id' => 'Roll Warehouse Foam tidak ditemukan.',
                        ]);
                    }

                    if (mb_strtoupper(trim($foamRoll->foam_code)) !== mb_strtoupper(trim($this->resolveFoamCode($item)))) {
                        throw ValidationException::withMessages([
                            'warehouse_foam_id' => 'Foam Code roll tidak sesuai dengan baris TRIAL.',
                        ]);
                    }
                    if ($foamRoll->status !== WarehouseFoam::STATUS_IN_STOCK || (float) $foamRoll->qty_remaining <= 0) {
                        throw ValidationException::withMessages([
                            'warehouse_foam_id' => 'Roll ini sudah habis dipakai.',
                        ]);
                    }
                    if ((float) $validated['meter'] > (float) $foamRoll->qty_remaining) {
                        throw ValidationException::withMessages([
                            'meter' => 'Meter terpakai melebihi qty sisa roll foam.',
                        ]);
                    }

                }

                $scrimCode = trim((string) $item->scrim_code);
                $scrimRoll = null;
                if ($warehouseScrimId !== null) {
                    if ($scrimCode === '') {
                        throw ValidationException::withMessages([
                            'warehouse_scrim_id' => 'Scrim Code belum diisi pada baris TRIAL ini.',
                        ]);
                    }
                    $scrimRoll = WarehouseScrim::query()->lockForUpdate()->find($warehouseScrimId);
                    if (! $scrimRoll) {
                        throw ValidationException::withMessages([
                            'warehouse_scrim_id' => 'Roll Warehouse Scrim tidak ditemukan.',
                        ]);
                    }
                    if ($scrimRoll->scrim_code !== $scrimCode) {
                        throw ValidationException::withMessages([
                            'warehouse_scrim_id' => 'Scrim Code roll tidak sesuai dengan baris TRIAL.',
                        ]);
                    }
                    if ($scrimRoll->status !== WarehouseScrim::STATUS_IN_STOCK || (float) $scrimRoll->qty_remaining <= 0) {
                        throw ValidationException::withMessages([
                            'warehouse_scrim_id' => 'Roll scrim ini sudah habis dipakai.',
                        ]);
                    }
                    if ((float) $validated['meter'] > (float) $scrimRoll->qty_remaining) {
                        throw ValidationException::withMessages([
                            'meter' => 'Meter terpakai melebihi qty sisa roll scrim.',
                        ]);
                    }
                }

                $usage = $item->trialUsages()->create([
                    'meter' => $validated['meter'],
                    'warehouse_foam_id' => $warehouseFoamId,
                    'user_id' => $request->user()->getKey(),
                ]);
                if ($foamRoll) {
                    $movement = app(WarehouseFoamStockService::class)->consume(
                        $foamRoll->id,
                        $validated['meter'],
                        $item,
                        $request->user()->getKey(),
                        'Pemakaian manual pada Join Foam TRIAL.',
                    );
                    $usage->forceFill(['warehouse_foam_movement_id' => $movement->id])->save();
                }
                $scrimMessage = '';
                if ($scrimRoll) {
                    $scrimResult = app(WarehouseScrimStockService::class)->consumeFifo(
                        $scrimCode,
                        (float) $validated['meter'],
                        $usage,
                        $request->user()->getKey(),
                        $scrimRoll->id,
                        'Trial · '.$item->schwip_id.' · '.$scrimCode,
                    );
                    $usage->forceFill([
                        'scrim_code_used' => $scrimCode,
                        'scrim_shortage' => $scrimResult['shortage'],
                    ])->save();
                    $scrimMessage = ' Scrim '.$scrimCode.': -'.$this->formatMeters((float) $validated['meter'])
                        .' m dari roll '.(trim((string) $scrimRoll->roll_no) !== '' ? $scrimRoll->roll_no : $scrimRoll->lot_production).'.';
                }
                $this->refreshTotals($item);
                $header = $item->header()->firstOrFail();
                $header->load([
                    'items.scans',
                    'items.trialUsages.user',
                    'items.trialUsages.warehouseFoam',
                    'items.trialUsages.scrimMovements',
                ]);

                return [
                    'message' => 'Pemakaian trial '.$this->formatMeters((float) $usage->meter).' m berhasil dicatat.'.$scrimMessage,
                    'item' => $this->loadAndFormatItem($item),
                    'summary' => $this->formatSummary($header->items),
                ];
            }, attempts: 3);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Baris WIP atau roll tidak ditemukan; transaksi input trial dibatalkan.',
            ], 422);
        }

        return response()->json($result);
    }

    public function trialUsageDestroy(Request $request, JoinFoamTrialUsage $usage): JsonResponse
    {
        try {
            $result = DB::transaction(function () use ($request, $usage): array {
                $item = SchWip::query()->lockForUpdate()->findOrFail($usage->wip_schedule_item_id);
                if (! $item->isTrial()) {
                    throw ValidationException::withMessages([
                        'item' => 'Input trial tidak lagi terhubung dengan baris TRIAL.',
                    ]);
                }
                $lockedUsage = JoinFoamTrialUsage::query()->lockForUpdate()->findOrFail($usage->getKey());

                app(WarehouseScrimStockService::class)->reverseByReference(
                    $lockedUsage,
                    $request->user()->getKey(),
                );
                if ($lockedUsage->warehouse_foam_movement_id) {
                    app(WarehouseFoamStockService::class)->reverse(
                        $lockedUsage->warehouse_foam_movement_id,
                        $request->user()->getKey(),
                    );
                    $lockedUsage->forceFill([
                        'warehouse_foam_id' => null,
                        'warehouse_foam_movement_id' => null,
                    ])->save();
                }

                $lockedUsage->delete();
                $this->refreshTotals($item);
                $header = $item->header()->firstOrFail();
                $header->load([
                    'items.scans',
                    'items.trialUsages.user',
                    'items.trialUsages.warehouseFoam',
                    'items.trialUsages.scrimMovements',
                ]);

                return [
                    'message' => 'Input trial dibatalkan dan stok foam serta scrim dikembalikan.',
                    'item' => $this->loadAndFormatItem($item),
                    'summary' => $this->formatSummary($header->items),
                ];
            }, attempts: 3);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Movement stok tidak ditemukan; pembatalan input trial dibatalkan.',
            ], 422);
        }

        return response()->json($result);
    }

    private function refreshTotals(SchWip $item): void
    {
        if ($item->isTrial()) {
            $item->forceFill([
                'actual_roll' => 0,
                'actual_roll_alt' => 0,
                'actual_meter' => $item->trialUsages()->sum('meter'),
            ])->save();

            return;
        }

        $item->forceFill([
            'actual_roll' => $item->scans()->count(),
            'actual_roll_alt' => $item->scans()->where('is_alt', true)->count(),
            'actual_meter' => $item->scans()->sum('aktual'),
        ])->save();
    }

    private function loadAndFormatItem(SchWip $item): array
    {
        $item->load([
            'header',
            'scans' => fn ($query) => $query->with(['scrimMovements', 'warehouseWip'])->orderByDesc('scanned_at')->orderByDesc('id'),
            'trialUsages' => fn ($query) => $query->with(['user:id,name', 'warehouseFoam:id,lot_looper', 'scrimMovements'])->orderByDesc('created_at')->orderByDesc('id'),
        ]);

        return $this->formatItem($item);
    }

    private function formatItem(SchWip $item): array
    {
        $foamCode = $this->resolveFoamCode($item);
        $foamAlt = trim((string) $item->foam_alt);

        $actualRoll = $item->isTrial() ? 0 : (int) $item->actual_roll;
        $targetRoll = is_numeric($item->roll) ? (int) $item->roll : 0;
        $actualMeter = $item->isTrial()
            ? (float) $item->trialUsages->sum(fn (JoinFoamTrialUsage $usage): float => (float) $usage->meter)
            : (float) $item->actual_meter;
        $targetMeter = (float) $item->meter;
        $status = $item->isTrial()
            ? ($targetMeter > 0 && $actualMeter >= $targetMeter
                ? 'Selesai'
                : ($actualMeter > 0 ? 'Berjalan' : 'Belum mulai'))
            : ($targetRoll > 0 && $actualRoll >= $targetRoll
                ? 'Selesai'
                : ($actualRoll > 0 ? 'Berjalan' : 'Belum mulai'));
        $warehouseWips = $item->warehouseWips()
            ->where('status', '!=', \App\Models\WarehouseWip::STATUS_CANCELLED);

        return [
            'id' => $item->getKey(),
            'wip_type' => $item->wip_type,
            'wip_code' => $item->wip_code,
            'foam_code' => $foamCode,
            'foam_alt' => $foamAlt,
            'type_foam' => $item->type_foam,
            'qty_foam' => $item->qty_foam,
            'qty_foam_alt' => $item->qty_foam_alt,
            'width' => $item->width,
            'thickness' => $item->thickness,
            'scrim' => $item->scrim,
            'scrim_code' => $item->scrim_code,
            'scrim_width' => $item->scrim_width,
            'ft' => $item->wip_ft,
            'target_roll' => $targetRoll,
            'roll_alt' => (int) ($item->roll_alt ?? 0),
            'target_meter' => $item->meter,
            'actual_roll' => $actualRoll,
            'actual_roll_alt' => $item->isTrial() ? 0 : (int) $item->actual_roll_alt,
            'roll_utama' => $item->isTrial() ? 0 : max($targetRoll - (int) ($item->roll_alt ?? 0), 0),
            'actual_roll_utama' => $item->isTrial() ? 0 : max($actualRoll - (int) $item->actual_roll_alt, 0),
            'actual_meter' => $actualMeter,
            'status' => $status,
            'keterangan' => $item->keterangan,
            'wip_rolls_formed' => (clone $warehouseWips)->count(),
            'wip_pending_scans' => $item->scans()->whereNull('warehouse_wip_id')->count(),
            'scans' => $item->scans->map(fn (JoinFoamScan $scan): array => [
                'id' => $scan->getKey(),
                'lot_looper' => $scan->lot_looper,
                'foam_code_scan' => $scan->foam_code_scan,
                'lot_produksi' => $scan->lot_produksi,
                'lot_foaming' => $scan->lot_produksi,
                'aktual' => $scan->aktual,
                'scrim_code_used' => $scan->scrim_code_used,
                'scrim_shortage' => (float) $scan->scrim_shortage,
                'scrim_movements' => $scan->scrimMovements->map(fn ($movement): array => [
                    'qty' => (float) $movement->qty,
                    'qty_after' => (float) $movement->qty_after,
                    'roll_no' => $movement->warehouseScrim?->roll_no,
                    'lot_production' => $movement->warehouseScrim?->lot_production,
                ])->values(),
                'is_alt' => (bool) $scan->is_alt,
                'scanned_at' => $scan->scanned_at?->format('H:i:s'),
                'warehouse_wip' => $scan->warehouseWip ? [
                    'roll_no' => $scan->warehouseWip->roll_no,
                    'lot_production' => $scan->warehouseWip->lot_production,
                ] : null,
            ])->values(),
            'trial_usages' => $item->trialUsages->map(fn (JoinFoamTrialUsage $usage): array => [
                'id' => $usage->getKey(),
                'meter' => (float) $usage->meter,
                'scrim_code_used' => $usage->scrim_code_used,
                'scrim_shortage' => (float) $usage->scrim_shortage,
                'lot_looper' => $usage->warehouseFoam?->lot_looper,
                'created_at' => $usage->created_at?->format('H:i:s'),
                'user' => $usage->user?->name ?? '-',
            ])->values(),
        ];
    }

    private function resolveFoamCode(SchWip $item): string
    {
        $foamCode = trim((string) $item->foam_code);

        if ($foamCode !== '') {
            return $foamCode;
        }

        if ($item->isTrial()) {
            return '';
        }

        $wipCode = mb_strtolower(trim((string) $item->wip_code));

        return trim((string) (ItemMaster::query()
            ->whereRaw('LOWER(TRIM(wip_code)) = ?', [$wipCode])
            ->orderByDesc('id_barang')
            ->value('foam_code') ?? ''));
    }

    private function matchesFoam(SchWip $item, string $foamCode): ?string
    {
        $barcodeFoamCode = mb_strtoupper(trim($foamCode));
        $foamCodeMain = mb_strtoupper(trim($this->resolveFoamCode($item)));
        $foamCodeAlt = mb_strtoupper(trim((string) $item->foam_alt));

        if ($barcodeFoamCode === '' || $barcodeFoamCode === $foamCodeMain) {
            return $barcodeFoamCode !== '' && $barcodeFoamCode === $foamCodeMain ? 'main' : null;
        }
        if ($foamCodeAlt !== '' && $foamCodeAlt !== $foamCodeMain && $barcodeFoamCode === $foamCodeAlt) {
            return 'alt';
        }

        return null;
    }

    private function formatSummary(iterable $items): array
    {
        $items = collect($items);
        $targetRollAlt = $items->sum(fn (SchWip $item): int => ! $item->isTrial() ? (int) ($item->roll_alt ?? 0) : 0);
        $actualRollAlt = $items->sum(fn (SchWip $item): int => ! $item->isTrial() ? (int) $item->actual_roll_alt : 0);

        return [
            'wip_count' => $items->count(),
            'wip_rolls' => \App\Models\WarehouseWip::query()
                ->whereIn('sch_wip_id', $items->pluck('id'))
                ->where('status', '!=', \App\Models\WarehouseWip::STATUS_CANCELLED)
                ->count(),
            'target_roll' => $items->sum(fn (SchWip $item): int => ! $item->isTrial() && is_numeric($item->roll) ? (int) $item->roll : 0),
            'actual_roll' => $items->sum(fn (SchWip $item): int => $item->isTrial() ? 0 : (int) $item->actual_roll),
            'target_roll_alt' => $targetRollAlt,
            'actual_roll_alt' => $actualRollAlt,
            'target_meter' => $items->sum(fn (SchWip $item): float => (float) $item->meter),
            'actual_meter' => $items->sum(fn (SchWip $item): float => $item->isTrial()
                ? (float) $item->trialUsages->sum(fn (JoinFoamTrialUsage $usage): float => (float) $usage->meter)
                : (float) $item->actual_meter),
        ];
    }

    private function formatMeters(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.') ?: '0';
    }
}
