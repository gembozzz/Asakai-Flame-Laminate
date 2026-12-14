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
use App\Services\SchWipPrintFormatter;
use App\Services\SchWipScheduleResolver;
use App\Support\ScheduleCode;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB as Database;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class JoinFoamController extends Controller
{
    public function index(): View
    {
        return view('production.join-foam');
    }

    public function schedule(Request $request): JsonResponse
    {
        $scheduleResolver = app(SchWipScheduleResolver::class);
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
        ]);
        $scheduleCode = mb_strtolower(trim($validated['schedule_code']));
        if (ScheduleCode::isJoinWip($scheduleCode)) {
            return response()->json(['message' => 'Ini QR Join WIP. Gunakan halaman Join WIP.'], 422);
        }

        try {
            $requestedHeader = $scheduleResolver->find($scheduleCode);
            $header = $scheduleResolver->latestFor($requestedHeader)->load([
                'items.scans' => fn ($query) => $query->with([
                    'scrimMovements.warehouseScrim',
                    'warehouseWip',
                ])->orderByDesc('scanned_at')->orderByDesc('id'),
                'items.trialUsages.user',
                'items.trialUsages.warehouseFoam',
                'items.warehouseWips',
            ]);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 404);
        }

        $this->prepareItemsForDisplay($header->items);
        $openedLatestRevision = $requestedHeader->isNot($header);

        return response()->json([
            'message' => $openedLatestRevision
                ? 'QR jadwal lama dibuka ke revisi terbaru.'
                : 'Schedule WIP berhasil dimuat.',
            'opened_latest_revision' => $openedLatestRevision,
            'schedule' => [
                'wip_id' => $header->wip_id,
                'schedule_date' => $header->schedule_date?->format('Y-m-d'),
                'schedule_title' => $header->schedule_date?->translatedFormat('l, d F Y'),
                'shift' => $header->shift,
                'revisi' => (int) $header->revisi,
            ],
            'items' => $header->items
                ->sortBy('id')
                ->values()
                ->map(fn (SchWip $item): array => $this->formatItem($item))
                ->all(),
            'summary' => $this->formatSummary($header->items),
        ]);
    }

    public function trackingSchedules(): JsonResponse
    {
        $query = SchWipHeader::query()
            ->whereNull('archived_at')
            ->whereRaw(
                "revisi = (SELECT MAX(latest.revisi) FROM sch_wip_headers AS latest WHERE latest.schedule_date = sch_wip_headers.schedule_date AND COALESCE(latest.shift, '') = COALESCE(sch_wip_headers.shift, '') AND latest.archived_at IS NULL)"
            )
            ->orderByDesc('schedule_date')
            ->orderBy('shift')
            ->orderByDesc('wip_id')
            ->limit(100);
        $headers = $query->get(['wip_id', 'schedule_date', 'shift', 'revisi']);
        $scheduleIds = $headers->pluck('wip_id');
        if ($scheduleIds->isEmpty()) {
            return response()->json(['schedules' => []]);
        }

        $itemTotals = Database::table('sch_wips')
            ->whereIn('schwip_id', $scheduleIds)
            ->select('schwip_id')
            ->selectRaw('COUNT(*) AS wip_count')
            ->selectRaw("SUM(CASE WHEN wip_type = 'TRIAL' THEN 0 ELSE COALESCE(roll, 0) END) AS target_roll")
            ->selectRaw('SUM(COALESCE(actual_roll, 0)) AS actual_roll')
            ->selectRaw('SUM(COALESCE(meter, 0)) AS target_meter')
            ->groupBy('schwip_id')
            ->get()
            ->keyBy('schwip_id');
        $scanTotals = Database::table('join_foam_scans')
            ->join('sch_wips', 'sch_wips.id', '=', 'join_foam_scans.wip_schedule_item_id')
            ->whereIn('sch_wips.schwip_id', $scheduleIds)
            ->select('sch_wips.schwip_id')
            ->selectRaw('SUM(COALESCE(join_foam_scans.aktual, 0)) AS actual_meter')
            ->selectRaw('SUM(CASE WHEN join_foam_scans.is_alt = 1 THEN 1 ELSE 0 END) AS actual_roll_alt')
            ->groupBy('sch_wips.schwip_id')
            ->get()
            ->keyBy('schwip_id');
        $trialTotals = Database::table('join_foam_trial_usages')
            ->join('sch_wips', 'sch_wips.id', '=', 'join_foam_trial_usages.wip_schedule_item_id')
            ->whereIn('sch_wips.schwip_id', $scheduleIds)
            ->select('sch_wips.schwip_id')
            ->selectRaw('SUM(COALESCE(join_foam_trial_usages.meter, 0)) AS actual_meter')
            ->groupBy('schwip_id')
            ->get()
            ->keyBy('schwip_id');
        $warehouseTotals = Database::table('warehouse_wips')
            ->whereIn('schwip_id', $scheduleIds)
            ->where('status', '!=', \App\Models\WarehouseWip::STATUS_CANCELLED)
            ->select('schwip_id')
            ->selectRaw('COUNT(*) AS wip_rolls')
            ->groupBy('schwip_id')
            ->get()
            ->keyBy('schwip_id');

        return response()->json([
            'schedules' => $headers->map(function (SchWipHeader $header) use ($itemTotals, $scanTotals, $trialTotals, $warehouseTotals): array {
                $totals = $itemTotals->get($header->wip_id);
                $scans = $scanTotals->get($header->wip_id);
                $trials = $trialTotals->get($header->wip_id);
                $targetRoll = (int) ($totals->target_roll ?? 0);
                $actualRoll = (int) ($totals->actual_roll ?? 0);
                $actualMeter = (float) ($scans->actual_meter ?? 0) + (float) ($trials->actual_meter ?? 0);

                return [
                    'wip_id' => $header->wip_id,
                    'schedule_date' => $header->schedule_date?->format('Y-m-d'),
                    'schedule_title' => $header->schedule_date?->translatedFormat('l, d M Y'),
                    'shift' => $header->shift,
                    'revisi' => (int) $header->revisi,
                    'wip_count' => (int) ($totals->wip_count ?? 0),
                    'target_roll' => $targetRoll,
                    'actual_roll' => $actualRoll,
                    'progress_percent' => $targetRoll > 0 ? min(100, round($actualRoll / $targetRoll * 100, 1)) : 0,
                    'actual_meter' => round($actualMeter, 3),
                    'target_meter' => (float) ($totals->target_meter ?? 0),
                    'wip_rolls' => (int) ($warehouseTotals->get($header->wip_id)->wip_rolls ?? 0),
                    'status' => $targetRoll > 0 && $actualRoll >= $targetRoll
                        ? 'Selesai'
                        : ($actualRoll > 0 || $actualMeter > 0 ? 'Berjalan' : 'Belum mulai'),
                ];
            })->values(),
        ]);
    }

    public function trackingShow(string $schedule): JsonResponse
    {
        $header = $this->trackingHeader($schedule);
        $items = $header->items->sortBy('id')->values();
        $this->prepareItemsForDisplay($items);
        $formattedItems = $items->map(fn (SchWip $item): array => $this->formatItem($item))->all();
        $summary = $this->formatSummary($items);
        $reporting = $this->trackingReporting($items, $formattedItems);

        return response()->json([
            'schedule' => [
                'wip_id' => $header->wip_id,
                'schedule_date' => $header->schedule_date?->format('Y-m-d'),
                'schedule_title' => $header->schedule_date?->translatedFormat('l, d F Y'),
                'shift' => $header->shift,
            ],
            'items' => $formattedItems,
            'summary' => [
                ...$summary,
                'progress_percent' => $summary['target_roll'] > 0
                    ? min(100, round($summary['actual_roll'] / $summary['target_roll'] * 100, 1))
                    : 0,
                'completed_count' => $reporting['completed_count'],
                'running_count' => $reporting['running_count'],
                'not_started_count' => $reporting['not_started_count'],
            ],
            'reporting' => $reporting,
        ]);
    }

    public function trackingExport(string $schedule): BinaryFileResponse
    {
        $data = $this->trackingData($schedule);

        return Excel::download(
            new \App\Exports\JoinFoamTrackingExport($this->trackingExportRows($data['items'])),
            'tracking-join-foam-'.$data['schedule']['wip_id'].'.xlsx',
        );
    }

    public function trackingPdf(string $schedule, \App\Support\PdfReport $pdf): Response
    {
        $data = $this->trackingData($schedule);
        $rows = $this->trackingExportRows($data['items']);
        $pdf->assertRowCount(count($rows));

        return $pdf->stream('pdf.reports.join-foam-tracking', [
            'filters' => ['date' => $data['schedule']['schedule_date']],
            'schedule' => $data['schedule'],
            'rows' => $rows,
            'summary' => [
                'Target roll' => $data['summary']['target_roll'],
                'Roll terscan' => $data['summary']['actual_roll'],
                'Target meter' => $data['summary']['target_meter'],
                'Aktual meter' => $data['summary']['actual_meter'],
                'Roll WIP terbentuk' => $data['summary']['wip_rolls'],
            ],
        ], 'Tracking Join Foam '.$data['schedule']['wip_id'], 'landscape');
    }

    public function scan(Request $request): JsonResponse
    {
        $scheduleResolver = app(SchWipScheduleResolver::class);
        $validated = $request->validate([
            'schedule_code' => ['required', 'string', 'max:255'],
            'barcode' => ['required', 'string'],
            'auto_stock_confirmed' => ['nullable', 'boolean'],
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
        if (ScheduleCode::isJoinWip($scheduleCode)) {
            return response()->json(['message' => 'Ini QR Join WIP. Gunakan halaman Join WIP.'], 422);
        }
        try {
            $header = $scheduleResolver->find($scheduleCode);
        } catch (ValidationException $exception) {
            return response()->json([
                'message' => collect($exception->errors())->flatten()->first(),
                'errors' => $exception->errors(),
            ], 404);
        }

        try {
            $result = Database::transaction(function () use (
                $header,
                $barcode,
                $segments,
                $request,
                $scheduleResolver,
            ): array {
                $header = $scheduleResolver->assertLatestForUpdate($header);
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
                $allowAutoWarehouse = (bool) config('warehouse.allow_auto_warehouse_on_scan', true);
                $barcodeQuantity = $segments[6] ?? null;
                if (! is_numeric($barcodeQuantity) || (float) $barcodeQuantity <= 0) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Nilai aktual barcode tidak valid.',
                    ]);
                }

                if (! $roll && ! $allowAutoWarehouse && config('warehouse.join_foam_require_receiving', true)) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Roll belum tercatat di Foam Receiving.',
                    ]);
                }
                if (
                    $roll
                    && ($roll->status !== WarehouseFoam::STATUS_IN_STOCK || (float) $roll->qty_remaining <= 0)
                    && ! $allowAutoWarehouse
                ) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Roll ini sudah habis dipakai.',
                    ]);
                }

                if ($allowAutoWarehouse) {
                    $actual = (float) $barcodeQuantity;
                    $available = $roll && $roll->status === WarehouseFoam::STATUS_IN_STOCK
                        ? (float) $roll->qty_remaining
                        : 0.0;
                    if ($roll && $available < $actual && ! $request->boolean('auto_stock_confirmed')) {
                        return [
                            'confirmation_required' => 'auto_stock_adjustment',
                            'available_qty' => $available,
                            'requested_qty' => $actual,
                            'message' => 'Sisa stok '.self::formatMeters($available).' m, scan '
                                .self::formatMeters($actual).' m. Lanjutkan dan tambahkan selisih sebagai stok otomatis?',
                        ];
                    }
                } elseif ($roll) {
                    $actual = (float) $roll->qty_remaining;
                } else {
                    $actual = (float) $barcodeQuantity;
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

                $autoWarehouseCreated = false;
                if ($roll) {
                    if ($allowAutoWarehouse && (float) $roll->qty_remaining < $actual) {
                        $autoKey = hash('sha256', implode("\0", [
                            mb_strtoupper(trim((string) $segments[2])),
                            mb_strtoupper(trim((string) $segments[1])),
                            mb_strtoupper(trim((string) $segments[7])),
                        ]));
                        $roll = $stockService->addAutoScanQuantity(
                            $roll,
                            $actual - (float) $roll->qty_remaining,
                            $scan,
                            $autoKey,
                            (int) $request->user()->getKey(),
                        );
                    }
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
                } elseif ($allowAutoWarehouse) {
                    $autoFoamMetadata = $this->autoFoamMetadata($item, $segments[2], $segments);
                    $autoKey = hash('sha256', implode("\0", [
                        mb_strtoupper(trim((string) $segments[2])),
                        mb_strtoupper(trim((string) $segments[1])),
                        mb_strtoupper(trim((string) $segments[7])),
                    ]));
                    $roll = $stockService->createAutoScanRoll(
                        trim((string) $segments[2]),
                        trim((string) $segments[1]),
                        trim((string) $segments[7]),
                        $autoFoamMetadata['type_foam'],
                        $autoFoamMetadata['size_foam'],
                        $actual,
                        $autoKey,
                        $scan,
                        $scan->scanned_at->toDateTimeString(),
                        (int) $request->user()->getKey(),
                    );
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
                    $autoWarehouseCreated = true;
                }

                $scrimResult = ['movements' => collect(), 'shortage' => 0.0];
                $autoScrimQuantity = 0.0;
                if ($scrimCode !== '') {
                    $availability = $scrimStockService->lockedAvailability($scrimCode, $actual);
                    if ($availability['shortage'] > 0) {
                        $autoScrimQuantity = $availability['shortage'];
                        $autoScrimMetadata = $this->autoScrimMetadata($item);
                        $scrimStockService->createAutoScanRoll(
                            $scrimCode,
                            $autoScrimQuantity,
                            $scan,
                            (int) $request->user()->getKey(),
                            $autoScrimMetadata['scrim_type'],
                            $autoScrimMetadata['scrim_width'],
                        );
                    }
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
                } elseif ($autoWarehouseCreated) {
                    $message .= ' Lot '.$scan->lot_produksi.' belum ada di warehouse, dibuat otomatis (terpakai).';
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
                    if ($autoScrimQuantity > 0) {
                        $message .= ' Stok scrim otomatis ditambahkan '.$this->formatMeters($autoScrimQuantity)
                            .' m; lengkapi detailnya di Warehouse Scrim.';
                    }
                }
                if (! $item->isTrial()) {
                    foreach ($warehouseWipResult['rolls'] as $warehouseWip) {
                        $message .= ' WIP '.(string) $item->wip_code.' roll '.$warehouseWip->roll_no
                            .' terbentuk: '.$this->formatMeters((float) $warehouseWip->qty).' m.';
                    }
                    if ($warehouseWipResult['rolls']->isEmpty()) {
                        $message .= ' Menunggu pasangan scan ('.$warehouseWipResult['pending_scans'].'/'
                            .(int) config('warehouse.join_foam_scans_per_wip_roll', 1).').';
                    }
                }

                return [
                    'message' => $message,
                    'item' => $this->loadAndFormatItem($item),
                    'summary' => $this->formatSummary($header->items),
                ];
            }, attempts: 3);
        } catch (ValidationException $exception) {
            return $this->validationErrorResponse($exception);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Roll atau movement tidak ditemukan; transaksi Join Foam dibatalkan.',
            ], 422);
        }

        return response()->json($result);
    }

    public function destroyScan(Request $request, JoinFoamScan $scan): JsonResponse
    {
        $scheduleResolver = app(SchWipScheduleResolver::class);
        $itemId = $scan->wip_schedule_item_id;
        $autoStockCanceled = false;

        try {
            $item = Database::transaction(function () use (
                $request,
                $scan,
                $itemId,
                &$autoStockCanceled,
                $scheduleResolver,
            ): SchWip {
                $item = $this->lockCurrentItem($itemId, $scheduleResolver);
                $lockedScan = JoinFoamScan::query()
                    ->where('wip_schedule_item_id', $item->getKey())
                    ->lockForUpdate()
                    ->findOrFail($scan->getKey());
                app(WarehouseWipService::class)->onScanDeleting(
                    $lockedScan,
                    $request->user()->getKey(),
                );
                app(WarehouseScrimStockService::class)->reverseByReference(
                    $lockedScan,
                    $request->user()->getKey(),
                );
                if ($lockedScan->warehouse_foam_movement_id) {
                    $stockService = app(WarehouseFoamStockService::class);
                    $stockService->reverse(
                        $lockedScan->warehouse_foam_movement_id,
                        $request->user()->getKey(),
                    );
                    $autoStockCanceled = $stockService->cleanupCanceledScanStock(
                        $lockedScan,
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
            return $this->validationErrorResponse($exception);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Roll atau movement tidak ditemukan; penghapusan dibatalkan.',
            ], 422);
        }
        $header = $item->header()->with(['items.scans.scrimMovements', 'items.trialUsages.user', 'items.trialUsages.warehouseFoam'])->firstOrFail();

        return response()->json([
            'message' => $autoStockCanceled
                ? 'Scan berhasil dihapus, stok foam otomatis yang terkait dibatalkan, dan stok scrim dikembalikan.'
                : 'Scan berhasil dihapus dan stok foam serta scrim dikembalikan.',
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
        $scheduleResolver = app(SchWipScheduleResolver::class);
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
            $result = Database::transaction(function () use ($request, $id, $validated, $scheduleResolver): array {
                $item = $this->lockCurrentItem($id, $scheduleResolver);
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
            return $this->validationErrorResponse($exception);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Baris WIP atau roll tidak ditemukan; transaksi input trial dibatalkan.',
            ], 422);
        }

        return response()->json($result);
    }

    public function trialUsageDestroy(Request $request, JoinFoamTrialUsage $usage): JsonResponse
    {
        $scheduleResolver = app(SchWipScheduleResolver::class);
        try {
            $result = Database::transaction(function () use ($request, $usage, $scheduleResolver): array {
                $item = $this->lockCurrentItem((int) $usage->wip_schedule_item_id, $scheduleResolver);
                if (! $item->isTrial()) {
                    throw ValidationException::withMessages([
                        'item' => 'Input trial tidak lagi terhubung dengan baris TRIAL.',
                    ]);
                }
                $lockedUsage = JoinFoamTrialUsage::query()
                    ->where('wip_schedule_item_id', $item->getKey())
                    ->lockForUpdate()
                    ->findOrFail($usage->getKey());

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
            return $this->validationErrorResponse($exception);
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

    private function lockCurrentItem(int $itemId, SchWipScheduleResolver $scheduleResolver): SchWip
    {
        $sourceItem = SchWip::query()->findOrFail($itemId);
        $header = SchWipHeader::query()
            ->whereKey($sourceItem->schwip_id)
            ->lockForUpdate()
            ->firstOrFail();
        $header = $scheduleResolver->assertLatestForUpdate($header);

        return SchWip::query()
            ->where('schwip_id', $header->wip_id)
            ->lockForUpdate()
            ->findOrFail($itemId);
    }

    private function validationErrorResponse(ValidationException $exception): JsonResponse
    {
        $errors = $exception->errors();
        $response = [
            'message' => collect($errors)->flatten()->first(),
            'errors' => $errors,
        ];

        if (array_key_exists('schedule_stale', $errors)) {
            $response['code'] = 'schedule_stale';
        }

        return response()->json($response, 422);
    }

    private function loadAndFormatItem(SchWip $item): array
    {
        $item->load([
            'header',
            'scans' => fn ($query) => $query->with(['scrimMovements', 'warehouseWip', 'warehouseFoam'])->orderByDesc('scanned_at')->orderByDesc('id'),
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
        $warehouseWips = $item->relationLoaded('warehouseWips')
            ? $item->warehouseWips->where('status', '!=', \App\Models\WarehouseWip::STATUS_CANCELLED)->count()
            : $item->warehouseWips()
                ->where('status', '!=', \App\Models\WarehouseWip::STATUS_CANCELLED)
                ->count();
        $scans = $item->relationLoaded('scans') ? $item->scans : collect();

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
            'wip_rolls_formed' => $warehouseWips,
            'wip_pending_scans' => $item->relationLoaded('scans')
                ? $scans->whereNull('warehouse_wip_id')->count()
                : $item->scans()->whereNull('warehouse_wip_id')->count(),
            'scans' => $item->scans->map(fn (JoinFoamScan $scan): array => [
                'id' => $scan->getKey(),
                'lot_looper' => $scan->lot_looper,
                'foam_code_scan' => $scan->foam_code_scan,
                'lot_produksi' => $scan->lot_produksi,
                'lot_foaming' => $scan->lot_produksi,
                'aktual' => $scan->aktual,
                'warehouse_auto_stock' => $scan->warehouseFoam?->source === WarehouseFoam::SOURCE_AUTO_SCAN,
                'warehouse_auto_ref' => $scan->warehouseFoam?->auto_ref,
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
        if (array_key_exists('resolved_foam_code', $item->getAttributes())) {
            return (string) $item->getAttribute('resolved_foam_code');
        }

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

    /**
     * @param array<int, string> $segments
     * @return array{type_foam: ?string, size_foam: ?string}
     */
    private function autoFoamMetadata(SchWip $item, string $foamCode, array $segments): array
    {
        $wipCode = mb_strtolower(trim((string) $item->wip_code));
        $itemMaster = ItemMaster::query()
            ->whereRaw('LOWER(TRIM(wip_code)) = ?', [$wipCode])
            ->orderByDesc('id_barang')
            ->first(['id_barang', 'foam', 'foam_code', 'foam_width']);
        $masterFoamCode = trim((string) $itemMaster?->foam_code);
        $foamDetails = app(SchWipPrintFormatter::class)->parseFoamCode($foamCode);
        $qtyFoam = $foamDetails['qty_foam'] ?? (is_numeric($item->qty_foam) ? (float) $item->qty_foam : null);
        $width = strcasecmp($masterFoamCode, trim($foamCode)) === 0 && is_numeric($itemMaster?->foam_width)
            ? (float) $itemMaster->foam_width
            : ($foamDetails['width'] ?? (is_numeric($itemMaster?->foam_width) ? (float) $itemMaster->foam_width : null));
        $thickness = $foamDetails['thickness'] ?? (is_numeric($item->thickness) ? (float) $item->thickness : null);
        $sizeFoam = null;

        if ($qtyFoam !== null && $width !== null && $thickness !== null) {
            $sizeFoam = $this->formatFoamSizeNumber($qtyFoam * 1000)
                .'X'.$this->formatFoamSizeNumber($width)
                .'X'.$this->formatFoamSizeNumber($thickness);
        } elseif (trim((string) ($segments[5] ?? '')) !== '') {
            $sizeFoam = trim($segments[5]);
        }

        $typeFoam = trim((string) $itemMaster?->foam);
        if ($typeFoam === '') {
            $typeFoam = trim((string) $item->type_foam);
        }

        return [
            'type_foam' => $typeFoam !== '' ? $typeFoam : null,
            'size_foam' => $sizeFoam,
        ];
    }

    /**
     * @return array{scrim_type: ?string, scrim_width: ?float}
     */
    private function autoScrimMetadata(SchWip $item): array
    {
        $wipCode = mb_strtolower(trim((string) $item->wip_code));
        $scrimCode = mb_strtolower(trim((string) $item->scrim_code));
        $itemMaster = ItemMaster::query()
            ->whereRaw('LOWER(TRIM(wip_code)) = ?', [$wipCode])
            ->whereRaw('LOWER(TRIM(scrim_code)) = ?', [$scrimCode])
            ->orderByDesc('id_barang')
            ->first(['backing', 'scrim_width']);

        $scrimType = trim((string) ($itemMaster?->backing ?? ''));
        if ($scrimType === '') {
            $scrimType = trim((string) $item->scrim);
        }

        $scrimWidth = is_numeric($itemMaster?->scrim_width)
            ? (float) $itemMaster->scrim_width
            : (is_numeric($item->scrim_width) ? (float) $item->scrim_width : null);

        return [
            'scrim_type' => $scrimType !== '' ? $scrimType : null,
            'scrim_width' => $scrimWidth,
        ];
    }

    private function formatFoamSizeNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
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

    private function trackingHeader(string $schedule): SchWipHeader
    {
        return SchWipHeader::query()
            ->whereRaw('LOWER(TRIM(wip_id)) = ?', [mb_strtolower(trim($schedule))])
            ->with([
                'items.scans' => fn ($query) => $query->with([
                    'scrimMovements.warehouseScrim',
                    'warehouseWip',
                ])->orderByDesc('scanned_at')->orderByDesc('id'),
                'items.trialUsages' => fn ($query) => $query->with([
                    'user:id,name',
                    'warehouseFoam:id,lot_looper',
                    'scrimMovements.warehouseScrim',
                ])->orderByDesc('created_at')->orderByDesc('id'),
                'items.warehouseWips',
            ])
            ->firstOrFail();
    }

    private function trackingData(string $schedule): array
    {
        $header = $this->trackingHeader($schedule);
        $items = $header->items->sortBy('id')->values();
        $this->prepareItemsForDisplay($items);
        $formattedItems = $items->map(fn (SchWip $item): array => $this->formatItem($item))->all();
        $summary = $this->formatSummary($items);

        return [
            'schedule' => [
                'wip_id' => $header->wip_id,
                'schedule_date' => $header->schedule_date?->format('Y-m-d'),
                'schedule_title' => $header->schedule_date?->translatedFormat('l, d F Y'),
                'shift' => $header->shift,
            ],
            'items' => $formattedItems,
            'summary' => [
                ...$summary,
                'progress_percent' => $summary['target_roll'] > 0
                    ? min(100, round($summary['actual_roll'] / $summary['target_roll'] * 100, 1))
                    : 0,
            ],
            'reporting' => $this->trackingReporting($items, $formattedItems),
        ];
    }

    private function prepareItemsForDisplay(Collection $items): void
    {
        $fallbackCodes = $items
            ->filter(fn (SchWip $item): bool => trim((string) $item->foam_code) === '')
            ->map(fn (SchWip $item): string => mb_strtolower(trim((string) $item->wip_code)))
            ->filter()
            ->unique()
            ->values();
        $foamCodes = $fallbackCodes->isEmpty()
            ? collect()
            : ItemMaster::query()
                ->whereIn(Database::raw('LOWER(TRIM(wip_code))'), $fallbackCodes)
                ->orderByDesc('id_barang')
                ->get(['wip_code', 'foam_code'])
                ->groupBy(fn (ItemMaster $master): string => mb_strtolower(trim((string) $master->wip_code)))
                ->map(fn (Collection $masters): string => trim((string) $masters->first()?->foam_code));

        $items->each(function (SchWip $item) use ($foamCodes): void {
            $item->setAttribute(
                'resolved_foam_code',
                trim((string) $item->foam_code) !== ''
                    ? trim((string) $item->foam_code)
                    : (string) $foamCodes->get(mb_strtolower(trim((string) $item->wip_code)), ''),
            );
        });
    }

    private function trackingReporting(Collection $items, ?array $formattedItems = null): array
    {
        $scans = $items->flatMap(fn (SchWip $item) => $item->scans);
        $trialUsages = $items->flatMap(fn (SchWip $item) => $item->trialUsages);
        $timestamps = $scans->pluck('scanned_at')
            ->merge($trialUsages->pluck('created_at'))
            ->filter()
            ->sort();
        $formattedItems ??= $items->map(fn (SchWip $item): array => $this->formatItem($item))->all();
        $itemById = collect($formattedItems)->keyBy('id');
        $shortageItems = $items->filter(function (SchWip $item) use ($itemById): bool {
            return $item->scans->contains(fn (JoinFoamScan $scan): bool => (float) $scan->scrim_shortage > 0)
                || $item->trialUsages->contains(fn (JoinFoamTrialUsage $usage): bool => (float) $usage->scrim_shortage > 0);
        })->map(fn (SchWip $item): string => (string) ($itemById->get($item->getKey())['wip_code'] ?? '-'))
            ->values();
        $statuses = collect($formattedItems)->pluck('status');
        $firstActivity = $timestamps->first();
        $lastActivity = $timestamps->last();

        return [
            'scrim_shortage_count' => $shortageItems->count(),
            'scrim_shortage_items' => $shortageItems->all(),
            'alt_scan_count' => $scans->where('is_alt', true)->count(),
            'not_started_count' => $statuses->filter(fn (string $status): bool => $status === 'Belum mulai')->count(),
            'completed_count' => $statuses->filter(fn (string $status): bool => $status === 'Selesai')->count(),
            'running_count' => $statuses->filter(fn (string $status): bool => $status === 'Berjalan')->count(),
            'first_activity_at' => $firstActivity ? $firstActivity->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : null,
            'last_activity_at' => $lastActivity ? $lastActivity->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : null,
        ];
    }

    private function trackingExportRows(array $items): array
    {
        return collect($items)->values()->map(fn (array $item, int $index): array => [
            $index + 1,
            $item['wip_type'],
            $item['wip_code'],
            $item['foam_code'],
            $item['foam_alt'],
            $item['type_foam'],
            $item['qty_foam'],
            $item['qty_foam_alt'],
            $item['width'],
            $item['thickness'],
            $item['scrim'],
            $item['scrim_width'],
            $item['ft'],
            $item['actual_roll'].' / '.$item['target_roll'],
            $item['actual_roll_alt'].' / '.$item['roll_alt'],
            $item['actual_meter'].' / '.$item['target_meter'],
            $item['status'],
            $item['wip_rolls_formed'],
        ])->all();
    }

    private function formatMeters(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.') ?: '0';
    }
}
