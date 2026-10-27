<?php

namespace App\Services;

use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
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
    public function scan(SchProdHeader $header, string $rawBarcode, int $userId): array
    {
        return DB::transaction(function () use ($header, $rawBarcode, $userId): array {
            $lockedHeader = $this->scheduleResolver->assertLatestForUpdate($header);
            $barcode = JoinFabricBarcode::parse($rawBarcode);
            $products = $this->lockProducts($lockedHeader);

            $this->assertNotDuplicate($products, $barcode);
            $product = $this->findProductWithOpenSlot($products, $barcode->idBarang);
            $slotNo = $this->findNextSlot($product);
            $warehouseRoll = $this->stockService->findMatchingRoll(
                fabricCode: (string) $product->fabric_code,
                color: (string) $product->color,
                lot: $barcode->lotFabric,
                qty: $barcode->quantity,
            );

            if ($warehouseRoll === null && config('warehouse.join_fabric_require_receiving', true)) {
                throw ValidationException::withMessages([
                    'barcode' => "Roll Warehouse Fabric untuk ID {$barcode->idBarang} dan lot {$barcode->lotFabric} tidak ditemukan.",
                ]);
            }

            $scan = JoinFabricScan::query()->create([
                'sch_prod_id' => $product->getKey(),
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

            if ($warehouseRoll !== null) {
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
                'message' => 'Scan kain berhasil dicatat.',
                'item' => $this->findSlotItem($viewModel, (int) $product->getKey(), $slotNo),
                'items' => $viewModel['items'],
                'summary' => $viewModel['summary'],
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
            $productSnapshot = SchProd::query()->findOrFail($scanSnapshot->sch_prod_id);
            $sourceHeader = SchProdHeader::query()->where('prod_id', $productSnapshot->schprod_id)->firstOrFail();
            $header = SchProdHeader::query()
                ->whereDate('schedule_date', $sourceHeader->schedule_date->toDateString())
                ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim($sourceHeader->shift))])
                ->orderByDesc('revisi')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->firstOrFail();
            $this->scheduleResolver->assertLatestForUpdate($header);

            $product = SchProd::query()
                ->where('schprod_id', $header->prod_id)
                ->where('product_uid', $scanSnapshot->product_uid)
                ->where('row_type', 'product')
                ->orderBy('no_urut')
                ->lockForUpdate()
                ->firstOrFail();
            $lockedScan = JoinFabricScan::query()
                ->whereKey($scanSnapshot->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $slotNo = (int) ($lockedScan->slot_no ?? $lockedScan->canceled_slot_no);

            if ($lockedScan->canceled_at === null) {
                if ($lockedScan->warehouse_fabric_id !== null) {
                    $reversals = $this->stockService->reverseByReference($lockedScan, $userId);
                    $reversal = $reversals->first();
                    if (
                        $reversal === null
                        || $reversals->count() !== 1
                        || (int) $reversal->warehouse_fabric_id !== (int) $lockedScan->warehouse_fabric_id
                        || abs((float) $reversal->qty - (float) $lockedScan->qty_fabric) > 0.000001
                    ) {
                        throw ValidationException::withMessages([
                            'scan' => 'Pembatalan dihentikan karena movement stok untuk scan ini tidak ditemukan atau tidak konsisten.',
                        ]);
                    }
                }

                $lockedScan->forceFill([
                    'canceled_slot_no' => $slotNo,
                    'slot_no' => null,
                    'canceled_at' => now(),
                    'canceled_by' => $userId,
                ])->save();
            }

            $this->refreshTotals($product);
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
            ];
        });
    }

    public function refreshTotals(SchProd $product): void
    {
        $query = JoinFabricScan::query()
            ->whereNull('canceled_at')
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
            ->orderBy('no_urut')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param Collection<int, SchProd> $products
     */
    private function assertNotDuplicate(Collection $products, JoinFabricBarcode $barcode): void
    {
        $uids = $products->pluck('product_uid')->filter()->unique()->values();
        $query = JoinFabricScan::query()
            ->whereNull('canceled_at')
            ->where('id_barang', $barcode->idBarang)
            ->where('qty_fabric', $barcode->quantity);
        $duplicate = ($uids->isNotEmpty()
            ? $query->whereIn('product_uid', $uids)
            : $query->whereIn('sch_prod_id', $products->modelKeys()))
            ->get(['lot_fabric'])
            ->contains(fn (JoinFabricScan $scan): bool => $this->normalizeLot($scan->lot_fabric) === $this->normalizeLot($barcode->lotFabric));

        if ($duplicate) {
            throw ValidationException::withMessages([
                'barcode' => 'Barcode kain ini sudah pernah discan pada jadwal tersebut.',
            ]);
        }
    }

    private function normalizeLot(string $lot): string
    {
        return preg_replace('/\s+/u', '', mb_strtoupper(trim($lot))) ?? '';
    }

    /**
     * @param Collection<int, SchProd> $products
     */
    private function findProductWithOpenSlot(Collection $products, string $itemId): SchProd
    {
        $matchingProducts = $products->where('id_barang', $itemId)
            ->groupBy(fn (SchProd $product): string => (string) ($product->product_uid ?: 'row-'.$product->getKey()))
            ->map(function (Collection $rows): SchProd {
                $product = clone $rows->first();
                $product->setAttribute('roll', $rows->sum('roll'));

                return $product;
            })
            ->values();

        if ($matchingProducts->isEmpty()) {
            throw ValidationException::withMessages([
                'barcode' => "ID barang {$itemId} tidak ditemukan pada jadwal ini.",
            ]);
        }

        foreach ($matchingProducts as $product) {
            $usedSlots = $product->product_uid
                ? JoinFabricScan::query()->where('product_uid', $product->product_uid)->whereNull('canceled_at')->count()
                : JoinFabricScan::query()->where('sch_prod_id', $product->getKey())->whereNull('canceled_at')->count();

            if ($usedSlots < (int) $product->roll) {
                return $product;
            }
        }

        throw ValidationException::withMessages([
            'barcode' => "Semua roll untuk ID {$itemId} pada jadwal ini sudah terisi.",
        ]);
    }

    private function findNextSlot(SchProd $product): int
    {
        $usedSlots = ($product->product_uid
            ? JoinFabricScan::query()->where('product_uid', $product->product_uid)
            : JoinFabricScan::query()->where('sch_prod_id', $product->getKey()))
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
     * @param array<string, mixed> $viewModel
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
