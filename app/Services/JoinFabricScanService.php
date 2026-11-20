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
use App\ValueObjects\JoinFabricBarcode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JoinFabricScanService
{
    public function __construct(
        private readonly JoinFabricScheduleResolver $scheduleResolver,
        private readonly JoinFabricSlotBuilder $slotBuilder,
        private readonly WarehouseFabricStockService $stockService,
    ) {}

    /**
     * @return array{message: string, item: array<string, mixed>, items: array<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function scan(
        SchProdHeader $header,
        string $rawBarcode,
        int $userId,
        ?string $confirmationType = null,
        bool $canRepair = false,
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
            $canRepair,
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
            $duplicateScans = $this->findDuplicateRegularScans($barcode);

            $duplicate = $duplicateScans->first();
            $duplicateRollIds = $duplicateScans
                ->pluck('warehouse_fabric_id')
                ->filter()
                ->map(static fn (mixed $id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($duplicate !== null) {
                if (! $canRepair) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Hubungi supervisor untuk mengonfirmasi barcode yang pernah discan.',
                    ]);
                }

                if ($confirmationType === null) {
                    $sourceProduct = $duplicate->scheduleProduct()->first();
                    $sourceHeader = $sourceProduct === null
                        ? null
                        : SchProdHeader::query()->where('prod_id', $sourceProduct->schprod_id)->first();
                    $mayUseNewRoll = $this->stockService->hasAvailableMatchingRoll(
                        (string) $itemMaster->fabric_code,
                        (string) $itemMaster->color,
                        $barcode->lotFabric,
                        $barcode->quantity,
                        $duplicateRollIds,
                    );

                    return [
                        'confirmation_required' => JoinFabricConfirmationType::REPAIR,
                        'barcode' => $barcode->raw,
                        'message' => 'Barcode ini sudah pernah discan. Tentukan apakah scan ini repair atau roll baru.',
                        'duplicate' => [
                            'schedule_date' => $sourceHeader?->schedule_date?->format('d/m/Y'),
                            'shift' => $sourceHeader?->shift,
                            'schedule' => $sourceHeader?->prod_id,
                            'slot_no' => $duplicate->slot_no,
                        ],
                        'allow_new_roll' => $mayUseNewRoll,
                    ];
                }

                if ($confirmationType === JoinFabricConfirmationType::REPAIR) {
                    $repair = $this->createRepairScan($lockedHeader, $duplicate, $barcode, $itemMaster, $userId);
                    app(FinishGoodService::class)->receiveFromJoinFabric($repair);
                    $viewModel = $this->slotBuilder->build($lockedHeader);

                    return [
                        'message' => 'Scan repair berhasil dicatat tanpa mengurangi stok Warehouse Fabric.',
                        'item' => $this->findScanItem($viewModel, (int) $repair->getKey()),
                        'items' => $viewModel['items'],
                        'summary' => $viewModel['summary'],
                        'manual_history' => $viewModel['manual_history'],
                        'schedule' => $this->schedulePayload($lockedHeader),
                    ];
                }

                if ($confirmationType !== JoinFabricConfirmationType::NEW_ROLL) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Konfirmasi barcode sudah tidak berlaku. Silakan scan ulang.',
                    ]);
                }
            } elseif ($confirmationType === JoinFabricConfirmationType::URGENT) {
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
            } elseif ($confirmationType !== null) {
                throw ValidationException::withMessages([
                    'barcode' => 'Konfirmasi barcode sudah tidak berlaku. Silakan scan ulang.',
                ]);
            }

            $matchingProducts = $this->findProductsByItem($products, $barcode->idBarang);
            if ($matchingProducts->isEmpty()) {
                if (! $canUrgent) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Hubungi supervisor untuk mencatat barang di luar jadwal.',
                    ]);
                }
                if ($confirmationType !== null) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Item Master urgent sudah masuk jadwal atau jadwal telah berubah. Scan ulang.',
                    ]);
                }
                if ((float) $itemMaster->qty_roll <= 0 || (float) $itemMaster->speed <= 0) {
                    throw ValidationException::withMessages([
                        'barcode' => 'Item Master harus memiliki Qty/Roll dan Speed positif untuk dijadwalkan sebagai urgent.',
                    ]);
                }
                return [
                    'confirmation_required' => JoinFabricConfirmationType::URGENT,
                    'barcode' => $barcode->raw,
                    'message' => "ID {$barcode->idBarang} tidak ada di jadwal. Apakah ini barang urgent?",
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

            if ($confirmationType === null && $this->allProductsForItemAreFull($matchingProducts)) {
                $urgentProduct = $matchingProducts->first(fn (SchProd $candidate): bool => (bool) $candidate->is_urgent);
                if ($urgentProduct !== null) {
                    if (! $canUrgent) {
                        throw ValidationException::withMessages([
                            'barcode' => 'Hubungi supervisor untuk menambah slot produk urgent.',
                        ]);
                    }
                    app(JoinFabricUrgentScheduleService::class)->addRoll($lockedHeader, $urgentProduct, $userId);
                    $lockedHeader = $lockedHeader->fresh();
                    $products = $this->lockProducts($lockedHeader);
                    $matchingProducts = $this->findProductsByItem($products, $barcode->idBarang);
                }
            }

            $product = $this->findProductWithOpenSlot($products, $barcode->idBarang);
            $slotNo = $this->findNextSlot($product);
            $allowAutoWarehouse = (bool) config('warehouse.allow_auto_warehouse_on_scan', true);
            $matchingRolls = $this->stockService->matchingRollsForScan(
                (string) $itemMaster->fabric_code,
                (string) $itemMaster->color,
                $barcode->lotFabric,
                $confirmationType === JoinFabricConfirmationType::NEW_ROLL ? $duplicateRollIds : null,
            );
            $warehouseRoll = $matchingRolls->first(fn ($roll): bool => (
                $roll->status === \App\Models\WarehouseFabric::STATUS_IN_STOCK
                && (float) $roll->qty_remaining >= $barcode->quantity
            ));
            $adjustmentRoll = null;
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
                        $confirmationType === JoinFabricConfirmationType::NEW_ROLL ? $duplicateRollIds : null,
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
            app(FinishGoodService::class)->receiveFromJoinFabric($scan);

            $autoWarehouseCreated = false;
            if ($adjustmentRoll !== null && $autoStockConfirmed) {
                $autoKey = hash('sha256', implode("\0", [
                    mb_strtoupper(trim((string) $itemMaster->fabric_code)),
                    mb_strtoupper(trim((string) $itemMaster->color)),
                    $this->normalizeLot($barcode->lotFabric),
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

            return [
                'message' => $autoWarehouseCreated
                    ? "Lot {$barcode->lotFabric} belum ada di warehouse, dibuat otomatis (terpakai). Scan kain berhasil dicatat."
                    : 'Scan kain berhasil dicatat.',
                'item' => $this->findSlotItem($viewModel, (int) $product->getKey(), $slotNo),
                'items' => $viewModel['items'],
                'summary' => $viewModel['summary'],
                'manual_history' => $viewModel['manual_history'],
                'schedule' => $this->schedulePayload($lockedHeader),
            ];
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
            $isRepair = $scanSnapshot->scan_type === JoinFabricScanType::REPAIR;
            $productSnapshot = $isRepair ? null : SchProd::query()->findOrFail($scanSnapshot->sch_prod_id);
            $sourceHeader = $isRepair
                ? SchProdHeader::query()->findOrFail($scanSnapshot->repair_header_id)
                : SchProdHeader::query()->where('prod_id', $productSnapshot->schprod_id)->firstOrFail();
            $header = SchProdHeader::query()
                ->whereDate('schedule_date', $sourceHeader->schedule_date->toDateString())
                ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim($sourceHeader->shift))])
                ->orderByDesc('revisi')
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
                foreach ($activeScans as $activeScan) {
                    $this->cancelScanRecord($activeScan, $userId);
                }

                $header = app(JoinFabricUrgentScheduleService::class)->removeUrgent(
                    $header,
                    $productSnapshot->product_uid,
                    $userId,
                );
                $viewModel = $this->slotBuilder->build($header);

                return [
                    'message' => 'Produk urgent dibatalkan, scan terkait dibatalkan, dan stok dikembalikan.',
                    'item' => null,
                    'items' => $viewModel['items'],
                    'summary' => $viewModel['summary'],
                    'manual_history' => $viewModel['manual_history'],
                    'schedule' => $this->schedulePayload($header),
                ];
            }

            $lockedScan = JoinFabricScan::query()
                ->whereKey($scanSnapshot->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $slotNo = (int) ($lockedScan->slot_no ?? $lockedScan->canceled_slot_no);

            $this->cancelScanRecord($lockedScan, $userId);

            if (! $isRepair) {
                $product = SchProd::query()
                    ->where('schprod_id', $header->prod_id)
                    ->where('product_uid', $scanSnapshot->product_uid)
                    ->where('row_type', 'product')
                    ->orderBy('no_urut')
                    ->lockForUpdate()
                    ->firstOrFail();
                $this->refreshTotals($product);
            }
            $viewModel = $this->slotBuilder->build($header);

            return [
                'message' => $lockedScan->wasChanged('canceled_at')
                    ? 'Scan kain berhasil dibatalkan.'
                    : 'Scan kain sebelumnya sudah dibatalkan.',
                'item' => $slotNo > 0
                    ? $this->findSlotItem($viewModel, (int) $product->getKey(), $slotNo)
                    : null,
                'items' => $viewModel['items'],
                'summary' => $viewModel['summary'],
                'manual_history' => $viewModel['manual_history'],
                'schedule' => $this->schedulePayload($header),
            ];
        });
    }

    private function cancelScanRecord(JoinFabricScan $scan, int $userId): void
    {
        if ($scan->canceled_at !== null) {
            return;
        }

        $isRepair = $scan->scan_type === JoinFabricScanType::REPAIR;
        $slotNo = (int) ($scan->slot_no ?? $scan->canceled_slot_no);
        if (! $isRepair && $scan->repairs()->whereNull('canceled_at')->exists()) {
            throw ValidationException::withMessages([
                'scan' => 'Scan asal tidak dapat dibatalkan karena masih memiliki scan repair aktif.',
            ]);
        }

        app(FinishGoodService::class)->cancelFromJoinFabric($scan, $userId);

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
    }

    public function refreshTotals(SchProd $product): void
    {
        $query = JoinFabricScan::query()
            ->whereNull('canceled_at')
            ->where('scan_type', JoinFabricScanType::REGULAR)
            ->selectRaw('COUNT(*) as fabric_actual_roll, COALESCE(SUM(qty_fabric), 0) as fabric_actual_meter');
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
            ->with('slices')
            ->orderBy('no_urut')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function rejectTrialBarcode(SchProdHeader $header, string $itemId): void
    {
        $scheduleProducts = SchProd::query()
            ->where('schprod_id', $header->prod_id)
            ->where('row_type', 'product')
            ->get(['id_barang', 'production_type']);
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
            ->whereNull('canceled_at')
            ->where('scan_type', JoinFabricScanType::REGULAR)
            ->where('id_barang', $barcode->idBarang)
            ->where('qty_fabric', $barcode->quantity)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn (JoinFabricScan $scan): bool => $this->normalizeLot($scan->lot_fabric) === $this->normalizeLot($barcode->lotFabric))
            ->values();
    }

    private function createRepairScan(
        SchProdHeader $header,
        JoinFabricScan $source,
        JoinFabricBarcode $barcode,
        ItemMaster $itemMaster,
        int $userId,
    ): JoinFabricScan {
        return JoinFabricScan::query()->create([
            'sch_prod_id' => null,
            'scan_type' => JoinFabricScanType::REPAIR,
            'repair_of_scan_id' => $source->getKey(),
            'repair_header_id' => $header->getKey(),
            'product_uid' => $source->product_uid,
            'product_snapshot' => $source->product_snapshot ?? [
                'id_barang' => $itemMaster->id_barang,
                'customer' => $itemMaster->customer,
                'fabric_code' => $itemMaster->fabric_code,
                'fabric' => $itemMaster->fabric,
                'color' => $itemMaster->color,
                'ft' => $itemMaster->ft,
                'foam' => $itemMaster->foam,
                'size_foam' => null,
                'scrim_code' => $itemMaster->scrim_code,
                'tricot' => null,
            ],
            'slot_no' => null,
            'id_barang' => $barcode->idBarang,
            'lot_fabric' => $barcode->lotFabric,
            'qty_fabric' => $barcode->quantity,
            'scanned_at' => now(),
            'barcode' => $barcode->raw,
            'warehouse_fabric_id' => null,
            'user_id' => $userId,
        ]);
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
    private function schedulePayload(SchProdHeader $header): array
    {
        return [
            'prod_id' => $header->prod_id,
            'schedule_date' => $header->schedule_date->format('Y-m-d'),
            'shift' => $header->shift,
            'revisi' => (int) $header->revisi,
            'schedule_version' => (int) $header->schedule_version,
            'created_by' => $header->creator?->name,
            'created_at' => $header->created_at?->format('d/m/Y H:i'),
            'revision_reason' => $header->revision_reason,
            'revision_history' => app(SchProdRevisionHistoryService::class)->forHeader($header),
        ];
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
    private function findProductWithOpenSlot(Collection $products, string $itemId): SchProd
    {
        $matchingProducts = $this->findProductsByItem($products, $itemId);

        if ($matchingProducts->isEmpty()) {
            throw ValidationException::withMessages([
                'barcode' => "ID barang {$itemId} tidak ditemukan pada jadwal ini.",
            ]);
        }

        foreach ($matchingProducts as $product) {
            $usedSlots = $product->product_uid
                ? JoinFabricScan::query()->where('product_uid', $product->product_uid)->where('scan_type', JoinFabricScanType::REGULAR)->whereNull('canceled_at')->count()
                : JoinFabricScan::query()->where('sch_prod_id', $product->getKey())->where('scan_type', JoinFabricScanType::REGULAR)->whereNull('canceled_at')->count();

            if ($usedSlots < (int) $product->roll) {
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
    private function allProductsForItemAreFull(Collection $products): bool
    {
        foreach ($products as $product) {
            $usedSlots = $product->product_uid
                ? JoinFabricScan::query()->where('product_uid', $product->product_uid)->where('scan_type', JoinFabricScanType::REGULAR)->whereNull('canceled_at')->count()
                : JoinFabricScan::query()->where('sch_prod_id', $product->getKey())->where('scan_type', JoinFabricScanType::REGULAR)->whereNull('canceled_at')->count();

            if ($usedSlots < (int) $product->roll) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  Collection<int, SchProd>  $products
     * @return array<int, array{product_uid: string|null, slot_no: int, label: string}>
     */
    private function urgentAnchors(Collection $products): array
    {
        $anchors = [['product_uid' => null, 'slot_no' => 0, 'label' => '0 (di awal)']];
        $regularNumber = 0;
        foreach ($products->where('is_urgent', false) as $product) {
            for ($slot = 1; $slot <= (int) $product->roll; $slot++) {
                $regularNumber++;
                $slice = $this->anchorSlice($product, $slot);
                $anchors[] = [
                    'product_uid' => $product->product_uid,
                    'slot_no' => $slot,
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

    private function findNextSlot(SchProd $product): int
    {
        $usedSlots = ($product->product_uid
            ? JoinFabricScan::query()->where('product_uid', $product->product_uid)
            : JoinFabricScan::query()->where('sch_prod_id', $product->getKey()))
            ->where('scan_type', JoinFabricScanType::REGULAR)
            ->whereNull('canceled_at')
            ->pluck('slot_no')
            ->map(static fn (int|string $slot): int => (int) $slot)
            ->all();

        for ($slotNo = 1; $slotNo <= (int) $product->roll; $slotNo++) {
            if (! in_array($slotNo, $usedSlots, true)) {
                return $slotNo;
            }
        }

        throw ValidationException::withMessages([
            'barcode' => "Semua roll untuk ID {$product->id_barang} pada jadwal ini sudah terisi.",
        ]);
    }

    /**
     * @param  array<string, mixed>  $viewModel
     * @return array<string, mixed>
     */
    private function findSlotItem(array $viewModel, int $productId, int $slotNo): array
    {
        foreach ($viewModel['items'] as $item) {
            if ((int) $item['id'] === $productId && (int) $item['slot_no'] === $slotNo) {
                return $item;
            }
        }

        throw ValidationException::withMessages([
            'barcode' => 'Baris slot kain tidak ditemukan setelah pembaruan.',
        ]);
    }
}
