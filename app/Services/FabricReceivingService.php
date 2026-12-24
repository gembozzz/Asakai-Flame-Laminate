<?php

namespace App\Services;

use App\Models\FabricReceiving;
use App\Models\FabricReceivingBatch;
use App\Models\WarehouseFabric;
use App\Support\FabricReceivingQrPayload;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FabricReceivingService
{
    public function receive(
        array $data,
        ?int $userId,
        string $receivingNo,
        ?int $continuingBatchId,
        bool $completeBatch,
    ): FabricReceiving {
        return DB::transaction(function () use (
            $data,
            $userId,
            $receivingNo,
            $continuingBatchId,
            $completeBatch,
        ): FabricReceiving {
            $batch = null;
            if ($continuingBatchId !== null) {
                $batch = FabricReceivingBatch::query()
                    ->whereKey($continuingBatchId)
                    ->where('receiving_no', $receivingNo)
                    ->where('status', FabricReceivingBatch::STATUS_OPEN)
                    ->whereHas('receivings')
                    ->lockForUpdate()
                    ->first();

                if ($batch === null) {
                    throw ValidationException::withMessages([
                        'continuing_batch_id' => 'Batch receiving sudah ditutup atau tidak valid. Buka formulir baru.',
                    ]);
                }
            } else {
                $receivingNo = app(FabricReceivingNumberGenerator::class)->next();
                $batch = FabricReceivingBatch::query()
                    ->where('receiving_no', $receivingNo)
                    ->lockForUpdate()
                    ->first();

                if ($batch !== null && $batch->receivings()->exists()) {
                    throw ValidationException::withMessages([
                        'receiving_no' => 'Nomor receiving sudah digunakan. Muat ulang formulir sebelum menyimpan.',
                    ]);
                }

                if ($batch === null) {
                    $batch = new FabricReceivingBatch(['receiving_no' => $receivingNo]);
                }
                $batch->forceFill([
                    'user_id' => $userId,
                    'reservation_token_hash' => null,
                    'status' => FabricReceivingBatch::STATUS_OPEN,
                    'completed_at' => null,
                ])->save();
            }

            $this->assertUniqueQrPayload($data);

            $receiving = FabricReceiving::query()->create([
                'receiving_no' => $batch->receiving_no,
                'receiving_batch_id' => $batch->id,
                'fabric_code' => $data['fabric_code'],
                'fabric' => $data['fabric'],
                'color' => $data['color'],
                'fabric_status' => $data['fabric_status'],
                'item_id' => $data['item_id'],
                'trial_id' => $data['trial_id'],
                'trial_customer' => $data['trial_customer'],
                'trial_model' => $data['trial_model'],
                'trial_fabric_name' => $data['trial_fabric_name'],
                'trial_color' => $data['trial_color'],
                'trial_foam_type' => $data['trial_foam_type'],
                'trial_ft' => $data['trial_ft'],
                'trial_size_foam' => $data['trial_size_foam'],
                'trial_scrim' => $data['trial_scrim'],
                'lot_production' => $data['lot_production'],
                'roll_no' => $data['roll_no'] ?? null,
                'qty' => $data['qty'],
                'created_by' => $userId,
            ]);

            $roll = WarehouseFabric::query()->create([
                'fabric_receiving_id' => $receiving->id,
                'fabric_code' => $receiving->fabric_code,
                'fabric' => $receiving->fabric,
                'color' => $receiving->color,
                'lot_production' => $receiving->lot_production,
                'roll_no' => $receiving->roll_no,
                'qty' => $receiving->qty,
                'qty_remaining' => $receiving->qty,
                'location' => null,
                'received_at' => $receiving->created_at,
                'created_by' => $userId,
            ]);
            app(WarehouseFabricStockService::class)->recordInbound($roll, $userId);

            if ($completeBatch) {
                $batch->forceFill([
                    'status' => FabricReceivingBatch::STATUS_COMPLETED,
                    'completed_at' => now(),
                ])->save();
            }

            return $receiving;
        });
    }

    public function assertUniqueQrPayload(array $data, ?int $exceptId = null): void
    {
        $payload = FabricReceivingQrPayload::build($data);
        $duplicates = FabricReceiving::withTrashed()
            ->where('lot_production', $data['lot_production'])
            ->where('qty', $data['qty'])
            ->when($exceptId !== null, fn ($query) => $query->whereKeyNot($exceptId))
            ->get();
        $duplicate = $duplicates->first(
            fn (FabricReceiving $receiving): bool => FabricReceivingQrPayload::build($receiving->toArray()) === $payload,
        );

        if ($duplicate !== null) {
            throw ValidationException::withMessages([
                'lot_production' => "Kombinasi sudah ada: {$duplicate->receiving_no}",
            ]);
        }
    }
}
