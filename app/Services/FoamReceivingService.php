<?php

namespace App\Services;

use App\Models\FoamReceiving;
use App\Models\FoamReceivingBatch;
use App\Models\ItemMaster;
use App\Models\WarehouseFoam;
use App\ValueObjects\FoamReceivingBarcode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FoamReceivingService
{
    public function receive(
        FoamReceivingBarcode $barcode,
        ItemMaster $itemMaster,
        ?int $userId,
        ?int $batchId = null,
    ): FoamReceiving {
        return DB::transaction(function () use ($barcode, $itemMaster, $userId, $batchId): FoamReceiving {
            $batch = $batchId === null
                ? new FoamReceivingBatch([
                    'receiving_no' => app(ReceivingNumberGenerator::class)->nextFoam(),
                    'user_id' => $userId,
                    'status' => FoamReceivingBatch::STATUS_OPEN,
                ])
                : FoamReceivingBatch::query()
                    ->whereKey($batchId)
                    ->where('user_id', $userId)
                    ->where('status', FoamReceivingBatch::STATUS_OPEN)
                    ->lockForUpdate()
                    ->first();

            if ($batch === null) {
                throw ValidationException::withMessages([
                    'batch_id' => 'Batch receiving sudah ditutup atau tidak valid. Muat ulang halaman.',
                ]);
            }

            if (! $batch->exists) {
                $batch->save();
            }

            $receivedAt = now();
            $receivingDate = $receivedAt->copy()->timezone('Asia/Jakarta')->toDateString();
            $receiving = FoamReceiving::query()->create([
                'receiving_no' => $batch->receiving_no,
                'receiving_batch_id' => $batch->id,
                'barcode_raw' => $barcode->raw,
                'foam_code' => $barcode->foamCode,
                'lot_looper' => $barcode->lotLooper,
                'type_foam' => trim((string) $itemMaster->foam),
                'roll' => 1,
                'qty_foam' => $barcode->quantity,
                'size_foam' => $barcode->sizeFoam,
                'lot_foaming' => $barcode->lotFoaming,
                'receiving_date' => $receivingDate,
                'received_by' => $userId,
                'received_at' => $receivedAt,
            ]);

            $warehouseFoam = new WarehouseFoam([
                'foam_receiving_id' => $receiving->id,
                'foam_code' => $receiving->foam_code,
                'lot_looper' => $receiving->lot_looper,
                'lot_foaming' => $receiving->lot_foaming,
                'type_foam' => $receiving->type_foam,
                'size_foam' => $receiving->size_foam,
                'qty' => $receiving->qty_foam,
                'received_at' => $receiving->received_at,
                'created_by' => $userId,
            ]);
            $warehouseFoam->setRemainingQuantity($receiving->qty_foam);
            $warehouseFoam->save();
            app(WarehouseFoamStockService::class)->recordInbound($warehouseFoam, $userId);

            return $receiving;
        });
    }

    public function activeBatch(?int $userId): ?FoamReceivingBatch
    {
        return FoamReceivingBatch::query()
            ->where('user_id', $userId)
            ->where('status', FoamReceivingBatch::STATUS_OPEN)
            ->latest('id')
            ->first();
    }

    public function completeBatch(int $batchId, ?int $userId): void
    {
        DB::transaction(function () use ($batchId, $userId): void {
            $batch = FoamReceivingBatch::query()
                ->whereKey($batchId)
                ->where('user_id', $userId)
                ->where('status', FoamReceivingBatch::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if ($batch === null) {
                throw ValidationException::withMessages([
                    'batch_id' => 'Batch receiving sudah ditutup atau tidak valid.',
                ]);
            }

            $batch->forceFill([
                'status' => FoamReceivingBatch::STATUS_COMPLETED,
                'completed_at' => now(),
            ])->save();
        });
    }
}
