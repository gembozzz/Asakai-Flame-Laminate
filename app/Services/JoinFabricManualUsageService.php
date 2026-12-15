<?php

namespace App\Services;

use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Support\JoinFabricScanType;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JoinFabricManualUsageService
{
    public function __construct(
        private readonly JoinFabricScheduleResolver $scheduleResolver,
        private readonly JoinFabricSlotBuilder $slotBuilder,
        private readonly SchProdHistoryService $historyService,
    ) {}

    public function create(
        SchProdHeader $header,
        string $productUid,
        string $lotFabric,
        float $qtyFabric,
        ?string $notes,
        int $userId,
    ): array {
        return DB::transaction(function () use ($header, $productUid, $lotFabric, $qtyFabric, $notes, $userId): array {
            $lockedHeader = $this->scheduleResolver->assertLatestForUpdate($header);
            $product = $this->lockTrialProduct($lockedHeader, $productUid);
            $this->assertNoActiveEntry($productUid);
            $this->newEntry($product, $lotFabric, $qtyFabric, $notes, $userId);
            $viewModel = $this->slotBuilder->build($lockedHeader);

            return $this->response($viewModel, $productUid, 'Input manual Trial berhasil disimpan.');
        });
    }

    public function update(
        SchProdHeader $header,
        JoinFabricScan $scan,
        string $productUid,
        string $lotFabric,
        float $qtyFabric,
        ?string $notes,
        int $userId,
    ): array {
        return DB::transaction(function () use ($header, $scan, $productUid, $lotFabric, $qtyFabric, $notes, $userId): array {
            $lockedHeader = $this->scheduleResolver->assertLatestForUpdate($header);
            $product = $this->lockTrialProduct($lockedHeader, $productUid);
            $lockedScan = JoinFabricScan::query()->lockForUpdate()->findOrFail($scan->getKey());
            $this->assertManualEntry($lockedScan, $productUid);
            $activeEntries = $this->activeEntriesForUpdate($productUid);
            $this->cancelEntries($activeEntries, $userId);
            $this->newEntry($product, $lotFabric, $qtyFabric, $notes, $userId);
            $viewModel = $this->slotBuilder->build($lockedHeader);

            return $this->response($viewModel, $productUid, 'Input manual Trial berhasil diperbarui.');
        });
    }

    public function cancel(JoinFabricScan $scan, int $userId): array
    {
        return DB::transaction(function () use ($scan, $userId): array {
            $source = JoinFabricScan::query()->findOrFail($scan->getKey());
            $sourceProduct = SchProd::query()->findOrFail($source->sch_prod_id);
            $header = $this->scheduleResolver->resolve($sourceProduct->schprod_id);
            $lockedHeader = $this->scheduleResolver->assertLatestForUpdate($header);
            $productUid = (string) $source->product_uid;
            $lockedHeader->products()
                ->where('row_type', 'product')
                ->where('product_uid', $productUid)
                ->orderBy('no_urut')
                ->lockForUpdate()
                ->firstOrFail();
            $lockedScan = JoinFabricScan::query()->lockForUpdate()->findOrFail($source->getKey());
            $this->assertManualEntry($lockedScan, $productUid);
            $this->cancelEntries($this->activeEntriesForUpdate($productUid), $userId);
            $viewModel = $this->slotBuilder->build($lockedHeader);

            return $this->response(
                $viewModel,
                $productUid,
                'Input manual Trial berhasil dihapus.',
                true,
            );
        });
    }

    private function lockTrialProduct(SchProdHeader $header, string $productUid): SchProd
    {
        $product = $header->products()
            ->where('row_type', 'product')
            ->where('production_type', 'trial')
            ->where('product_uid', $productUid)
            ->orderBy('no_urut')
            ->lockForUpdate()
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages([
                'product_uid' => 'Baris Trial tidak ditemukan pada revisi schedule terbaru.',
            ]);
        }

        return $product;
    }

    private function assertNoActiveEntry(string $productUid): void
    {
        $hasActiveEntry = JoinFabricScan::query()
            ->where('product_uid', $productUid)
            ->where('scan_type', JoinFabricScanType::MANUAL)
            ->whereNull('canceled_at');

        if ($hasActiveEntry->exists()) {
            throw ValidationException::withMessages([
                'lot_fabric' => 'Slot Trial sudah memiliki input aktif. Gunakan edit untuk mengubah lot atau qty.',
            ]);
        }
    }

    private function activeEntriesForUpdate(string $productUid): Collection
    {
        return JoinFabricScan::query()
            ->where('product_uid', $productUid)
            ->where('scan_type', JoinFabricScanType::MANUAL)
            ->whereNull('canceled_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function cancelEntries(Collection $entries, int $userId): void
    {
        foreach ($entries as $entry) {
            app(FinishGoodService::class)->cancelFromJoinFabric($entry, $userId);
            $entry->forceFill([
                'canceled_at' => now(),
                'canceled_by' => $userId,
            ])->save();
        }
    }

    private function newEntry(
        SchProd $product,
        string $lotFabric,
        float $qtyFabric,
        ?string $notes,
        int $userId,
    ): JoinFabricScan {
        $scan = JoinFabricScan::query()->create([
            'sch_prod_id' => $product->getKey(),
            'scan_type' => JoinFabricScanType::MANUAL,
            'product_uid' => $product->product_uid,
            'product_snapshot' => $this->historyService->snapshot($product),
            'slot_no' => null,
            'id_barang' => $product->id_barang ?: '',
            'lot_fabric' => $lotFabric,
            'qty_fabric' => $qtyFabric,
            'notes' => $notes,
            'scanned_at' => now(),
            'barcode' => '',
            'warehouse_fabric_id' => null,
            'user_id' => $userId,
        ]);
        app(FinishGoodService::class)->receiveFromJoinFabric($scan);

        return $scan;
    }

    private function assertManualEntry(JoinFabricScan $scan, string $productUid): void
    {
        if (
            $scan->scan_type !== JoinFabricScanType::MANUAL
            || $scan->product_uid !== $productUid
            || $scan->canceled_at !== null
        ) {
            throw ValidationException::withMessages([
                'scan' => 'Input manual tidak ditemukan atau sudah tidak aktif.',
            ]);
        }
    }

    private function response(array $viewModel, string $productUid, string $message, bool $canceled = false): array
    {
        $item = collect($viewModel['items'])->first(
            fn (array $candidate): bool => $candidate['product_uid'] === $productUid && ($candidate['is_trial'] ?? false),
        );

        return [
            'message' => $message,
            'item' => $item,
            'items' => $viewModel['items'],
            'summary' => $viewModel['summary'],
            'manual_history' => $viewModel['manual_history'],
            'canceled' => $canceled,
        ];
    }
}
