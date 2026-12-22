<?php

namespace App\Services;

use App\Models\ItemMaster;
use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\SchProdSlice;
use App\Support\JoinFabricConfirmationType;
use App\Support\JoinFabricScanType;
use App\Support\SchProdSliceType;
use App\Support\FabricReceivingQrCode;
use App\ValueObjects\JoinFabricCommonBarcode;
use App\ValueObjects\JoinFabricBarcode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Validation\ValidationException;

class JoinFabricScanService
{
    public function __construct(
        private readonly JoinFabricScheduleResolver $scheduleResolver,
        private readonly JoinFabricSlotBuilder $slotBuilder,
        private readonly WarehouseFabricStockService $stockService,
    ) {}

    /**
     * @return array{common_item_selection_required: true, lot_fabric: string, qty_fabric: float, items: array<int, array<string, mixed>>}
     */
    public function commonItemOptions(SchProdHeader $header, string $rawBarcode): array
    {
        $barcode = JoinFabricCommonBarcode::parse($rawBarcode);
        $lockedHeader = $this->scheduleResolver->assertLatestForUpdate($header);
        $products = $this->lockProducts($lockedHeader);
        $activeSlotNumbers = $this->activeSlotNumbers($products);
        $items = $products
            ->filter(fn (SchProd $product): bool => filled($product->id_barang))
            ->groupBy('id_barang')
            ->map(function (Collection $rows) use ($activeSlotNumbers): ?array {
                $itemId = (string) $rows->first()->id_barang;
                $matchingProducts = $this->findProductsByItem($rows, $itemId);
                $availableRolls = $matchingProducts->sum(
                    fn (SchProd $product): int => max(
                        (int) $product->roll - $activeSlotNumbers->get($this->productSlotKey($product), collect())->count(),
                        0,
                    ),
                );
                if ($availableRolls < 1) {
                    return null;
                }

                $product = $matchingProducts->first();

                return [
                    'id_barang' => $itemId,
                    'customer' => (string) ($product->customer ?? ''),
                    'model' => (string) ($product->model ?? ''),
                    'fabric_code' => (string) ($product->fabric_code ?? ''),
                    'fabric' => (string) ($product->fabric ?? ''),
                    'color' => (string) ($product->color ?? ''),
                    'available_rolls' => $availableRolls,
                ];
            })
            ->filter()
            ->sortBy(['customer', 'model', 'id_barang'])
            ->values()
            ->all();

        return [
            'common_item_selection_required' => true,
            'lot_fabric' => $barcode->lotFabric,
            'qty_fabric' => $barcode->quantity,
            'items' => $items,
        ];
    }

    /**
     * @return array{barcode: string, qr_code: string, title: string, lines: array<int, string>, item: array<string, mixed>}
     */
    public function previewCommonBarcode(SchProdHeader $header, string $rawBarcode, string $itemId): array
    {
        $options = $this->commonItemOptions($header, $rawBarcode);
        $item = collect($options['items'])->firstWhere('id_barang', $itemId);
        if ($item === null) {
            throw ValidationException::withMessages([
                'item_id' => 'Item tidak memiliki slot kosong pada schedule ini. Muat ulang schedule lalu pilih kembali.',
            ]);
        }

        $barcode = JoinFabricCommonBarcode::parse($rawBarcode);
        $completedBarcode = implode('|', [$itemId, $barcode->lotFabric, $barcode->formattedQuantity]);
        $title = trim($itemId.' | '.$item['customer']);
        $lines = [
            trim($item['fabric'].' '.$item['color']),
            'Lot No: '.$barcode->lotFabric,
            'Qty: '.$barcode->formattedQuantity.' mtr',
        ];

        return [
            'barcode' => $completedBarcode,
            'qr_code' => FabricReceivingQrCode::dataUri($completedBarcode),
            'title' => $title,
            'lines' => $lines,
            'item' => $item,
        ];
    }

    /**
     * @return array{message: string, item: array<string, mixed>, items: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function scan(
        SchProdHeader $header,
        string $rawBarcode,
        int $userId,
        ?string $confirmationType = null,
        bool $canUrgent = false,
        ?array $urgentParameters = null,
        ?int $confirmationRevision = null,
        ?int $confirmationScheduleVersion = null,
        bool $autoStockConfirmed = false,
    ): array {
        return DB::transaction(function () use (
            $header,
            $rawBarcode,
            $userId,
            $confirmationType,
            $canUrgent,
            $urgentParameters,
            $confirmationRevision,
            $confirmationScheduleVersion,
            $autoStockConfirmed,
        ): array {
            $lockedHeader = $this->scheduleResolver->assertLatestForUpdate($header);
            $barcode = JoinFabricBarcode::parse($rawBarcode);
            $this->rejectTrialBarcode($lockedHeader, $barcode->idBarang);
            $itemMaster = ItemMaster::query()->find($barcode->idBarang);
            if ($itemMaster === null) {
                throw ValidationException::withMessages([
                    'barcode' => 'ID tidak ditemukan di Item Master.',
                ]);
            }

            $products = $this->lockProducts($lockedHeader);
            $matchingProducts = $this->findProductsByItem($products, $barcode->idBarang);
            $duplicateScans = $this->findDuplicateRegularScans($barcode);
            if ($duplicateScans->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'barcode' => 'Label sudah discan.',
                ]);
            }
            $activeSlotNumbers = $this->activeSlotNumbers($matchingProducts);

            if ($confirmationType === JoinFabricConfirmationType::URGENT) {
                if (! $canUrgent) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Hubungi supervisor untuk mencatat barang urgent.',
                    ]);
                }
                if (
                    $confirmationRevision !== (int) $lockedHeader->revisi
                    || $confirmationScheduleVersion !== (int) $lockedHeader->schedule_version
                ) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Jadwal berubah sejak konfirmasi dibuka. Muat ulang jadwal lalu scan kembali.',
                    ]);
                }
                $lockedHeader = app(JoinFabricUrgentScheduleService::class)->insert(
                    $lockedHeader,
                    $itemMaster,
                    $urgentParameters ?? [],
                    $userId,
                );
                $lockedHeader = $this->scheduleResolver->assertLatestForUpdate($lockedHeader);
                $products = $this->lockProducts($lockedHeader);
                $matchingProducts = $this->findProductsByItem($products, $barcode->idBarang);
            } elseif ($confirmationType !== null) {
                throw ValidationException::withMessages([
                    'barcode' => 'Konfirmasi barcode sudah tidak berlaku. Silakan scan ulang.',
                ]);
            }

            $hasUrgentProduct = $matchingProducts->contains(
                fn (SchProd $candidate): bool => (bool) $candidate->is_urgent,
            );
            $requiresUrgentConfirmation = $matchingProducts->isEmpty()
                || (
                    $hasUrgentProduct
                    && $this->allProductsForItemAreFull($matchingProducts, $activeSlotNumbers)
                );
            if ($confirmationType === null && $requiresUrgentConfirmation) {
                if (! $canUrgent) {
                    throw ValidationException::withMessages([
                        'barcode' => $matchingProducts->isEmpty()
                            ? 'Hubungi supervisor untuk mencatat barang di luar jadwal.'
                            : 'Hubungi supervisor untuk menambah slot produk urgent.',
                    ]);
                }
                if ((float) $itemMaster->qty_roll <= 0 || (float) $itemMaster->speed <= 0) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Item Master harus memiliki Qty/Roll dan Speed positif untuk dijadwalkan sebagai urgent.',
                    ]);
                }
                $products->loadMissing('slices');

                return [
                    'confirmation_required' => JoinFabricConfirmationType::URGENT,
                    'barcode' => $barcode->raw,
                    'message' => $matchingProducts->isEmpty()
                        ? "ID {$barcode->idBarang} tidak ada di jadwal. Apakah ini barang urgent?"
                        : "Slot urgent untuk ID {$barcode->idBarang} sudah penuh. Tambahkan item urgent baru?",
                    'item_master' => [
                        'id_barang' => $itemMaster->id_barang,
                        'customer' => $itemMaster->customer,
                        'model' => $itemMaster->model,
                        'fabric_code' => $itemMaster->fabric_code,
                        'fabric' => $itemMaster->fabric,
                        'color' => $itemMaster->color,
                        'ft' => $itemMaster->ft,
                        'foam' => $itemMaster->foam,
                        'wip_code' => $itemMaster->wip_code,
                        'qty_roll' => (float) $itemMaster->qty_roll,
                        'speed' => (float) $itemMaster->speed,
                        'qty_per_roll' => (float) $itemMaster->qty_roll,
                    ],
                    'anchors' => $this->urgentAnchors($products),
                    'urgent' => $this->defaultUrgentParameters($products),
                    'schedule' => $this->schedulePayload($lockedHeader),
                ];
            }

            if ($confirmationType === JoinFabricConfirmationType::URGENT) {
                $urgentProduct = $this->findProductsByItem($products, $barcode->idBarang)
                    ->first(fn (SchProd $candidate): bool => (bool) $candidate->is_urgent);
                if ($urgentProduct === null) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Produk urgent tidak ditemukan setelah revisi.',
                    ]);
                }
            }

            $product = $this->findProductWithOpenSlot($products, $barcode->idBarang, $activeSlotNumbers);
            if ($product === null) {
                throw ValidationException::withMessages([
                    'barcode' => 'Baris schedule tidak ditemukan. Muat ulang schedule.',
                ]);
            }
            $slotNo = $this->findNextSlot($product, $activeSlotNumbers);
            $allowAutoWarehouse = (bool) config('warehouse.allow_auto_warehouse_on_scan', true);
            $warehouseRoll = null;
            $adjustmentRoll = null;
            $matchingRolls = $this->stockService->matchingRollsForScan(
                (string) $itemMaster->fabric_code,
                (string) $itemMaster->color,
                $barcode->lotFabric,
                null,
            );
            $warehouseRoll = $matchingRolls->first(fn ($roll): bool => (
                $roll->status === \App\Models\WarehouseFabric::STATUS_IN_STOCK
                && (float) $roll->qty_remaining >= $barcode->quantity
            ));
            if ($warehouseRoll === null && $matchingRolls->isNotEmpty()) {
                $adjustmentRoll = $matchingRolls->first(fn ($roll): bool => (
                    $roll->status === \App\Models\WarehouseFabric::STATUS_IN_STOCK
                )) ?? $matchingRolls->first();
                if (! $allowAutoWarehouse) {
                    $this->stockService->findMatchingRoll(
                        (string) $itemMaster->fabric_code,
                        (string) $itemMaster->color,
                        $barcode->lotFabric,
                        $barcode->quantity,
                        null,
                    );
                }
                $available = $adjustmentRoll->status === \App\Models\WarehouseFabric::STATUS_IN_STOCK
                    ? (float) $adjustmentRoll->qty_remaining
                    : 0.0;
                if (! $autoStockConfirmed) {
                    return [
                        'confirmation_required' => 'auto_stock_adjustment',
                        'available_qty' => $available,
                        'requested_qty' => $barcode->quantity,
                        'message' => 'Sisa stok '.self::formatMeters($available).' m, scan '
                            .self::formatMeters($barcode->quantity).' m. Lanjutkan dan tambahkan selisih sebagai stok otomatis?',
                    ];
                }
                $warehouseRoll = $adjustmentRoll;
            }

            if (
                $warehouseRoll === null
                && ! $allowAutoWarehouse
                && config('warehouse.join_fabric_require_receiving', true)
            ) {
                throw ValidationException::withMessages([
                    'barcode' => "Fabric ID {$barcode->idBarang} lot {$barcode->lotFabric} tidak ditemukan.",
                ]);
            }

            $scan = JoinFabricScan::query()->create([
                'sch_prod_id' => $product->getKey(),
                'scan_type' => JoinFabricScanType::REGULAR,
                'product_uid' => $product->product_uid,
                'product_snapshot' => app(SchProdHistoryService::class)->snapshot($product),
                'slot_no' => $slotNo,
                'id_barang' => $barcode->idBarang,
                'lot_fabric' => $barcode->lotFabric,
                'qty_fabric' => $barcode->quantity,
                'scanned_at' => now(),
                'barcode' => $barcode->raw,
                'warehouse_fabric_id' => $warehouseRoll?->getKey(),
                'user_id' => $userId,
            ]);
            $finishGood = app(FinishGoodService::class)->receiveFromJoinFabric($scan);

            $autoWarehouseCreated = false;
            if ($adjustmentRoll !== null && $autoStockConfirmed) {
                $autoKey = hash('sha256', implode("\0", [
                    mb_strtoupper(trim((string) $itemMaster->fabric_code)),
                    mb_strtoupper(trim((string) $itemMaster->color)),
                    $this->normalizeLot($barcode->lotFabric),
                    self::formatMeters($barcode->quantity),
                ]));
                $warehouseRoll = $this->stockService->addAutoScanQuantity(
                    $adjustmentRoll,
                    max(
                        $barcode->quantity
                            - ($adjustmentRoll->status === \App\Models\WarehouseFabric::STATUS_IN_STOCK
                                ? (float) $adjustmentRoll->qty_remaining
                                : 0.0),
                        0.0,
                    ),
                    $scan,
                    $autoKey,
                    $userId,
                );
            } elseif ($warehouseRoll === null && $allowAutoWarehouse) {
                $autoKey = hash('sha256', implode("\0", [
                    mb_strtoupper(trim((string) $itemMaster->fabric_code)),
                    mb_strtoupper(trim((string) $itemMaster->color)),
                    $this->normalizeLot($barcode->lotFabric),
                    self::formatMeters($barcode->quantity),
                ]));
                $warehouseRoll = $this->stockService->createAutoScanRoll(
                    (string) $itemMaster->fabric_code,
                    (string) $itemMaster->fabric,
                    (string) $itemMaster->color,
                    $barcode->lotFabric,
                    $barcode->quantity,
                    $autoKey,
                    $scan,
                    $userId,
                );
                $autoWarehouseCreated = true;
            }

            if ($warehouseRoll !== null) {
                $scan->forceFill(['warehouse_fabric_id' => $warehouseRoll->getKey()])->save();
                $this->stockService->consumeFromRoll(
                    roll: $warehouseRoll,
                    qty: $barcode->quantity,
                    reference: $scan,
                    userId: $userId,
                );
            }

            $this->refreshTotals($product);
            $viewModel = $this->slotBuilder->build($lockedHeader);
            $updatedItems = $this->itemsForProduct($viewModel, $product);

            $result = [
                'message' => $autoWarehouseCreated
                    ? "Lot {$barcode->lotFabric} belum ada di warehouse, dibuat otomatis (terpakai). Scan kain berhasil dicatat."
                    : 'Scan kain berhasil dicatat.',
                'item' => collect($updatedItems)->first(
                    fn (array $item): bool => (int) $item['slot_no'] === $slotNo,
                ),
                'summary' => $viewModel['summary'],
                'schedule' => $this->schedulePayload(
                    $lockedHeader,
                    $confirmationType === JoinFabricConfirmationType::URGENT,
                ),
            ];
            if ($confirmationType === JoinFabricConfirmationType::URGENT) {
                $result = [
                    ...$result,
                    ...$this->revisionItemUpdates($viewModel, $product),
                ];
            } else {
                $result['updated_items'] = $updatedItems;
            }

            return $result;
        });
    }

    /**
     * @return array{message: string, item: array<string, mixed>|null, items: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function cancel(JoinFabricScan $scan, int $userId): array
    {
        return DB::transaction(function () use ($scan, $userId): array {
            $scanSnapshot = JoinFabricScan::query()->findOrFail($scan->getKey());
            if ($scanSnapshot->scan_type === JoinFabricScanType::MANUAL) {
                throw ValidationException::withMessages([
                    'scan' => 'Input manual Trial hanya dapat dihapus melalui aksi Input Manual.',
                ]);
            }
            $isLegacyRepair = $scanSnapshot->scan_type === JoinFabricScanType::REPAIR;
            $isRepair = $isLegacyRepair || $scanSnapshot->remark === 'repair';
            $slotNo = (int) ($scanSnapshot->slot_no ?? $scanSnapshot->canceled_slot_no);
            $productSnapshot = $isLegacyRepair ? null : SchProd::query()->findOrFail($scanSnapshot->sch_prod_id);
            $sourceHeader = $isLegacyRepair
                ? SchProdHeader::query()->findOrFail($scanSnapshot->repair_header_id)
                : SchProdHeader::query()->where('prod_id', $productSnapshot->schprod_id)->firstOrFail();
            $header = SchProdHeader::query()
                ->whereDate('schedule_date', $sourceHeader->schedule_date->toDateString())
                ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim($sourceHeader->shift))])
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();
            $this->scheduleResolver->assertLatestForUpdate($header);

            if (! $isRepair && $productSnapshot->is_urgent && filled($productSnapshot->product_uid)) {
                $activeScans = JoinFabricScan::query()
                    ->where('product_uid', $productSnapshot->product_uid)
                    ->where('scan_type', JoinFabricScanType::REGULAR)
                    ->whereNull('canceled_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();
                $autoStockCanceled = false;
                foreach ($activeScans as $activeScan) {
                    $autoStockCanceled = $this->cancelScanRecord($activeScan, $userId) || $autoStockCanceled;
                }

                $header = app(JoinFabricUrgentScheduleService::class)->removeUrgent(
                    $header,
                    $productSnapshot->product_uid,
                    $userId,
                );
                $viewModel = $this->slotBuilder->build($header);

                return [
                    'message' => $autoStockCanceled
                        ? 'Produk urgent dibatalkan, scan terkait dibatalkan, dan stok warehouse otomatis juga dibatalkan.'
                        : 'Produk urgent dibatalkan, scan terkait dibatalkan, dan stok dikembalikan.',
                    'item' => null,
                    'summary' => $viewModel['summary'],
                        ...$this->revisionItemUpdates($viewModel),
                    'schedule' => $this->schedulePayload($header, true),
                ];
            }

            $lockedScan = JoinFabricScan::query()
                ->whereKey($scanSnapshot->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $autoStockCanceled = $this->cancelScanRecord($lockedScan, $userId);

            $product = null;
            if ($isLegacyRepair) {
                $product = SchProd::query()
                    ->where('schprod_id', $header->prod_id)
                    ->where('id_barang', $scanSnapshot->id_barang)
                    ->where('row_type', 'product')
                    ->where('production_type', 'regular')
                    ->when(
                        filled($scanSnapshot->product_uid),
                        fn ($query) => $query->where('product_uid', $scanSnapshot->product_uid),
                    )
                    ->orderBy('no_urut')
                    ->lockForUpdate()
                    ->first();
            } elseif ($productSnapshot !== null) {
                $product = SchProd::query()
                    ->where('schprod_id', $header->prod_id)
                    ->where('row_type', 'product')
                    ->when(
                        filled($scanSnapshot->product_uid),
                        fn ($query) => $query->where('product_uid', $scanSnapshot->product_uid),
                        fn ($query) => $query->where('id_barang', $scanSnapshot->id_barang),
                    )
                    ->orderBy('no_urut')
                    ->lockForUpdate()
                    ->first();
            }
            if ($product !== null) {
                $this->refreshTotals($product);
            }
            $viewModel = $this->slotBuilder->build($header);
            if ($product !== null && ! $isLegacyRepair) {
                $updatedItems = $this->itemsForProduct($viewModel, $product);

                return [
                    'message' => $lockedScan->wasChanged('canceled_at')
                        ? ($autoStockCanceled
                            ? 'Scan kain berhasil dibatalkan dan stok warehouse otomatis juga dibatalkan.'
                            : 'Scan kain berhasil dibatalkan.')
                        : 'Scan kain sebelumnya sudah dibatalkan.',
                    'item' => collect($updatedItems)->first(
                        fn (array $item): bool => (int) $item['slot_no'] === $slotNo,
                    ),
                    'updated_items' => $updatedItems,
                    'summary' => $viewModel['summary'],
                    'schedule' => $this->schedulePayload($header),
                ];
            }

            return [
                'message' => $lockedScan->wasChanged('canceled_at')
                    ? ($autoStockCanceled
                        ? 'Scan kain berhasil dibatalkan dan stok warehouse otomatis juga dibatalkan.'
                        : 'Scan kain berhasil dibatalkan.')
                    : 'Scan kain sebelumnya sudah dibatalkan.',
                'item' => collect($viewModel['items'])->first(
                    fn (array $item): bool => (int) ($item['scan_id'] ?? 0) === (int) $lockedScan->getKey(),
                ),
                'items' => $viewModel['items'],
                'summary' => $viewModel['summary'],
                'manual_history' => $viewModel['manual_history'],
                'schedule' => $this->schedulePayload($header),
            ];
        });
    }

    private function cancelScanRecord(JoinFabricScan $scan, int $userId): bool
    {
        if ($scan->canceled_at !== null) {
            return false;
        }

        $isRepair = $scan->scan_type === JoinFabricScanType::REPAIR || $scan->remark === 'repair';
        $slotNo = (int) ($scan->slot_no ?? $scan->canceled_slot_no);
        if (! $isRepair && $scan->repairs()->whereNull('canceled_at')->exists()) {
            throw ValidationException::withMessages([
                'scan' => 'Scan asal tidak dapat dibatalkan karena masih memiliki scan repair aktif.',
            ]);
        }
        if ($scan->remark === 'repair') {
            DB::table('finish_good_movements')
                ->where('repair_scan_id', $scan->getKey())
                ->whereNull('voided_at')
                ->update([
                    'voided_at' => now(),
                    'voided_by' => $userId,
                ]);
        }

        if (! $isRepair) {
            app(FinishGoodService::class)->cancelFromJoinFabric($scan, $userId);
        }

        if (! $isRepair && $scan->warehouse_fabric_id !== null) {
            $reversals = $this->stockService->reverseByReference($scan, $userId);
            $reversal = $reversals->first();
            if (
                $reversal === null
                || $reversals->count() !== 1
                || (int) $reversal->warehouse_fabric_id !== (int) $scan->warehouse_fabric_id
                || abs((float) $reversal->qty - (float) $scan->qty_fabric) > 0.000001
            ) {
                throw ValidationException::withMessages([
                    'scan' => 'Pembatalan dihentikan karena movement stok untuk scan ini tidak ditemukan atau tidak konsisten.',
                ]);
            }
        }

        $scan->forceFill([
            'canceled_slot_no' => $slotNo,
            'slot_no' => null,
            'canceled_at' => now(),
            'canceled_by' => $userId,
        ])->save();

        return ! $isRepair && $scan->warehouse_fabric_id !== null
            ? $this->stockService->cleanupCanceledScanStock($scan, $userId)
            : false;
    }

    public function refreshTotals(SchProd $product): void
    {
        $query = JoinFabricScan::query()
            ->whereNull('canceled_at')
            ->where('scan_type', JoinFabricScanType::REGULAR)
            ->where(function (Builder $query): void {
                $query->whereNull('remark')
                    ->orWhere('remark', '!=', 'repair');
            })
            ->selectRaw(
                'COUNT(*) as fabric_actual_roll, COALESCE(SUM(qty_fabric), 0) as fabric_actual_meter',
            );
        $totals = $product->product_uid
            ? $query->where('product_uid', $product->product_uid)->first()
            : $query->where('sch_prod_id', $product->getKey())->first();

        $product->forceFill([
            'fabric_actual_roll' => (int) $totals->fabric_actual_roll,
            'fabric_actual_meter' => (float) $totals->fabric_actual_meter,
        ])->save();
    }

    /**
     * @return Collection<int, SchProd>
     */
    private function lockProducts(SchProdHeader $header): Collection
    {
        return SchProd::query()
            ->where('schprod_id', $header->prod_id)
            ->where('row_type', 'product')
            ->where('production_type', 'regular')
            ->orderBy('no_urut')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function rejectTrialBarcode(SchProdHeader $header, string $itemId): void
    {
        $scheduleProductsQuery = SchProd::query()
            ->where('schprod_id', $header->prod_id)
            ->where('row_type', 'product');
        if (mb_strtoupper(trim($itemId)) === 'TRIAL') {
            $scheduleProductsQuery->where(function (Builder $query) use ($itemId): void {
                $query->where('id_barang', $itemId)
                    ->orWhere('production_type', 'trial');
            });
        } else {
            $scheduleProductsQuery->where('id_barang', $itemId);
        }
        $scheduleProducts = $scheduleProductsQuery->get(['id_barang', 'production_type']);
        $productionTypes = $scheduleProducts
            ->where('id_barang', $itemId)
            ->map(fn (SchProd $product): string => $product->production_type ?: 'regular');
        $isTrialMarker = mb_strtoupper(trim($itemId)) === 'TRIAL'
            && $scheduleProducts->contains('production_type', 'trial');

        if (
            $isTrialMarker
            || ($productionTypes->contains('trial') && ! $productionTypes->contains('regular'))
        ) {
            throw ValidationException::withMessages([
                'barcode' => 'Baris Trial tidak menerima scan barcode. Gunakan Input Manual untuk mencatat pemakaian kain.',
            ]);
        }
    }

    /**
     * @return Collection<int, JoinFabricScan>
     */
    private function findDuplicateRegularScans(JoinFabricBarcode $barcode): Collection
    {
        return JoinFabricScan::query()
            ->where('scan_type', '!=', JoinFabricScanType::MANUAL)
            ->where('id_barang', $barcode->idBarang)
            ->where('qty_fabric', $barcode->quantity)
            ->whereNull('canceled_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id', 'lot_fabric'])
            ->filter(fn (JoinFabricScan $scan): bool => $this->normalizeLot($scan->lot_fabric) === $this->normalizeLot($barcode->lotFabric))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $viewModel
     * @return array<string, mixed>
     */
    private function findScanItem(array $viewModel, int $scanId): array
    {
        foreach ($viewModel['items'] as $item) {
            if ((int) ($item['scan_id'] ?? 0) === $scanId) {
                return $item;
            }
        }

        throw ValidationException::withMessages([
            'barcode' => 'Baris scan repair tidak ditemukan setelah pembaruan.',
        ]);
    }

    /**
     * @return array{prod_id: string, schedule_date: string, shift: string, revisi: int}
     */
    private function schedulePayload(SchProdHeader $header, bool $includeRevisionHistory = false): array
    {
        $payload = [
            'prod_id' => $header->prod_id,
            'schedule_date' => $header->schedule_date->format('Y-m-d'),
            'shift' => $header->shift,
            'revisi' => (int) $header->revisi,
            'schedule_version' => (int) $header->schedule_version,
        ];
        if ($includeRevisionHistory) {
            $payload['revision_history'] = app(SchProdRevisionHistoryService::class)->forHeader($header);
        }

        return $payload;
    }

    private static function formatMeters(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.') ?: '0';
    }

    private function normalizeLot(string $lot): string
    {
        return preg_replace('/\s+/u', '', mb_strtoupper(trim($lot))) ?? '';
    }

    /**
     * @param  Collection<int, SchProd>  $products
     */
    private function activeSlotNumbers(Collection $products): SupportCollection
    {
        $productUids = $products->pluck('product_uid')->filter()->unique()->values();
        $productIds = $products->filter(fn (SchProd $product): bool => blank($product->product_uid))
            ->modelKeys();
        if ($productUids->isEmpty() && $productIds === []) {
            return collect();
        }

        $scans = JoinFabricScan::query()
            ->whereNull('canceled_at')
            ->where('scan_type', JoinFabricScanType::REGULAR)
            ->where(function (Builder $query) use ($productUids, $productIds): void {
                if ($productUids->isNotEmpty()) {
                    $query->whereIn('product_uid', $productUids);
                }
                if ($productIds !== []) {
                    if ($productUids->isEmpty()) {
                        $query->whereIn('sch_prod_id', $productIds);
                    } else {
                        $query->orWhereIn('sch_prod_id', $productIds);
                    }
                }
            })
            ->get(['product_uid', 'sch_prod_id', 'slot_no']);

        return $scans
            ->groupBy(fn (JoinFabricScan $scan): string => filled($scan->product_uid)
                ? 'uid:'.$scan->product_uid
                : 'row:'.$scan->sch_prod_id)
            ->map(fn (SupportCollection $rows): SupportCollection => $rows
                ->pluck('slot_no')
                ->map(static fn (int|string|null $slot): int => (int) $slot)
                ->filter(static fn (int $slot): bool => $slot > 0)
                ->flip());
    }

    /**
     * @param  Collection<int, SchProd>  $products
     */
    private function findProductWithOpenSlot(
        Collection $products,
        string $itemId,
        SupportCollection $activeSlotNumbers,
    ): SchProd
    {
        $matchingProducts = $this->findProductsByItem($products, $itemId);

        if ($matchingProducts->isEmpty()) {
            throw ValidationException::withMessages([
                'barcode' => "ID barang {$itemId} tidak ditemukan pada jadwal ini.",
            ]);
        }

        foreach ($matchingProducts as $product) {
            if ($activeSlotNumbers->get($this->productSlotKey($product), collect())->count() < (int) $product->roll) {
                return $product;
            }
        }

        throw ValidationException::withMessages([
            'barcode' => "Semua roll untuk ID {$itemId} pada jadwal ini sudah terisi.",
        ]);
    }

    /**
     * @param  Collection<int, SchProd>  $products
     * @return Collection<int, SchProd>
     */
    private function findProductsByItem(Collection $products, string $itemId): Collection
    {
        return $products->where('id_barang', $itemId)
            ->groupBy(fn (SchProd $product): string => (string) ($product->product_uid ?: 'row-'.$product->getKey()))
            ->map(function (Collection $rows): SchProd {
                $product = clone $rows->first();
                $product->setAttribute('roll', $rows->sum('roll'));

                return $product;
            })
            ->values();
    }

    /**
     * @param  Collection<int, SchProd>  $products
     */
    private function allProductsForItemAreFull(
        Collection $products,
        SupportCollection $activeSlotNumbers,
    ): bool
    {
        foreach ($products as $product) {
            if ($activeSlotNumbers->get($this->productSlotKey($product), collect())->count() < (int) $product->roll) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  Collection<int, SchProd>  $products
     * @return array<int, array{product_uid: string|null, slot_no: int, number: int, label: string}>
     */
    private function urgentAnchors(Collection $products): array
    {
        $anchors = [['product_uid' => null, 'slot_no' => 0, 'number' => 0, 'label' => '0 (di awal)']];
        $regularNumber = 0;
        foreach ($products->where('is_urgent', false) as $product) {
            if ($product->production_type === 'trial') {
                continue;
            }
            for ($slot = 1; $slot <= (int) $product->roll; $slot++) {
                $regularNumber++;
                $slice = $this->anchorSlice($product, $slot);
                $anchors[] = [
                    'product_uid' => $product->product_uid,
                    'slot_no' => $slot,
                    'number' => $regularNumber,
                    'label' => "setelah No. {$regularNumber}",
                    'id_barang' => $product->id_barang,
                    'customer' => $product->customer,
                    'slice_start_time' => $slice?->start_time ? substr((string) $slice->start_time, 0, 5) : null,
                    'slice_finish_time' => $slice?->finish_time ? substr((string) $slice->finish_time, 0, 5) : null,
                    'slice_slot_start' => $slice?->slot_start,
                    'slice_slot_end' => $slice?->slot_end,
                ];
            }

        }

        return $anchors;
    }

    private function anchorSlice(SchProd $product, int $slotNo): ?SchProdSlice
    {
        return $product->slices?->first(fn ($slice): bool => (
            $slice->slice_type === SchProdSliceType::REGULAR
            && (int) $slice->slot_start <= $slotNo
            && (int) $slice->slot_end >= $slotNo
        ));
    }

    /**
     * @param  Collection<int, SchProd>  $products
     * @return array{anchor_product_uid: string|null, anchor_slot_no: int}
     */
    private function defaultUrgentParameters(Collection $products): array
    {
        $uids = $products->where('is_urgent', false)->pluck('product_uid')->filter()->unique()->values();
        $lastScan = $uids->isEmpty()
            ? null
            : JoinFabricScan::query()
                ->whereIn('product_uid', $uids)
                ->where('scan_type', JoinFabricScanType::REGULAR)
                ->whereNull('canceled_at')
                ->orderByDesc('scanned_at')
                ->orderByDesc('id')
                ->first();

        return [
            'anchor_product_uid' => $lastScan?->product_uid,
            'anchor_slot_no' => (int) ($lastScan?->slot_no ?? 0),
        ];
    }

    private function findNextSlot(SchProd $product, SupportCollection $activeSlotNumbers): int
    {
        $usedSlots = $activeSlotNumbers->get($this->productSlotKey($product), collect());

        for ($slotNo = 1; $slotNo <= (int) $product->roll; $slotNo++) {
            if (! $usedSlots->has($slotNo)) {
                return $slotNo;
            }
        }

        throw ValidationException::withMessages([
            'barcode' => "Semua roll untuk ID {$product->id_barang} pada jadwal ini sudah terisi.",
        ]);
    }

    private function productSlotKey(SchProd $product): string
    {
        return filled($product->product_uid)
            ? 'uid:'.$product->product_uid
            : 'row:'.$product->getKey();
    }

    /**
     * @param  array<string, mixed>  $viewModel
     * @return array<int, array<string, mixed>>
     */
    private function itemsForProduct(array $viewModel, SchProd $product): array
    {
        return array_values(array_filter(
            $viewModel['items'],
            fn (array $item): bool => filled($product->product_uid)
                ? ($item['product_uid'] ?? null) === $product->product_uid
                : (int) ($item['id'] ?? 0) === (int) $product->getKey(),
        ));
    }

    /**
     * @param  array{items: array<int, array<string, mixed>>}  $viewModel
     * @return array{updated_items: array<int, array<string, mixed>>, ordered_row_keys: array<int, string>}
     */
    private function revisionItemUpdates(array $viewModel, ?SchProd $product = null): array
    {
        $updatedItems = array_values(array_filter(
            $viewModel['items'],
            fn (array $item): bool => (bool) ($item['is_urgent'] ?? false)
                || ($product !== null && (
                    filled($product->product_uid)
                        ? ($item['product_uid'] ?? null) === $product->product_uid
                        : (int) ($item['id'] ?? 0) === (int) $product->getKey()
                )),
        ));

        return [
            'updated_items' => $updatedItems,
            'ordered_row_keys' => array_column($viewModel['items'], 'row_key'),
        ];
    }
}
