<?php

namespace App\Services;

use App\Models\ScrimReceiving;
use App\Models\ScrimReceivingBatch;
use App\Models\WarehouseScrim;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScrimReceivingService
{
    public function receive(
        array $data,
        ?int $userId,
        ?int $batchId = null,
        bool $completeBatch = true,
    ): ScrimReceiving
    {
        return DB::transaction(function () use ($data, $userId, $batchId, $completeBatch): ScrimReceiving {
            $batch = $batchId === null
                ? new ScrimReceivingBatch([
                    'receiving_no' => app(ReceivingNumberGenerator::class)->nextScrim(),
                    'user_id' => $userId,
                    'status' => $completeBatch
                        ? ScrimReceivingBatch::STATUS_COMPLETED
                        : ScrimReceivingBatch::STATUS_OPEN,
                    'completed_at' => $completeBatch ? now() : null,
                ])
                : ScrimReceivingBatch::query()
                    ->whereKey($batchId)
                    ->where('user_id', $userId)
                    ->where('status', ScrimReceivingBatch::STATUS_OPEN)
                    ->lockForUpdate()
                    ->first();

            if ($batch === null) {
                throw ValidationException::withMessages([
                    'continuing_batch_id' => 'Batch receiving sudah ditutup atau tidak valid. Buka formulir baru.',
                ]);
            }

            if (! $batch->exists) {
                $batch->save();
            }

            $receiving = ScrimReceiving::query()->create([
                'receiving_no' => $batch->receiving_no,
                'receiving_batch_id' => $batch->id,
                'scrim_code' => $data['scrim_code'],
                'scrim_type' => $data['scrim_type'],
                'scrim_width' => $data['scrim_width'],
                'lot_production' => $data['lot_production'],
                'roll_no' => $data['roll_no'] ?? null,
                'qty' => $data['qty'],
                'created_by' => $userId,
            ]);

            $roll = WarehouseScrim::query()->create([
                'scrim_receiving_id' => $receiving->id,
                'scrim_code' => $receiving->scrim_code,
                'scrim_type' => $receiving->scrim_type,
                'scrim_width' => $receiving->scrim_width,
                'lot_production' => $receiving->lot_production,
                'roll_no' => $receiving->roll_no,
                'qty' => $receiving->qty,
                'qty_remaining' => $receiving->qty,
                'location' => null,
                'received_at' => $receiving->created_at,
                'created_by' => $userId,
            ]);
            app(WarehouseScrimStockService::class)->recordInbound($roll, $userId);

            if ($batchId !== null && $completeBatch) {
                $batch->forceFill([
                    'status' => ScrimReceivingBatch::STATUS_COMPLETED,
                    'completed_at' => now(),
                ])->save();
            }

            return $receiving;
        });
    }

    public function activeBatch(?int $userId): ?ScrimReceivingBatch
    {
        return ScrimReceivingBatch::query()
            ->where('user_id', $userId)
            ->where('status', ScrimReceivingBatch::STATUS_OPEN)
            ->latest('id')
            ->first();
    }

    public function completeBatch(int $batchId, ?int $userId): void
    {
        DB::transaction(function () use ($batchId, $userId): void {
            $batch = ScrimReceivingBatch::query()
                ->whereKey($batchId)
                ->where('user_id', $userId)
                ->where('status', ScrimReceivingBatch::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if ($batch === null) {
                throw ValidationException::withMessages([
                    'batch_id' => 'Batch receiving sudah ditutup atau tidak valid.',
                ]);
            }

            $batch->forceFill([
                'status' => ScrimReceivingBatch::STATUS_COMPLETED,
                'completed_at' => now(),
            ])->save();
        });
    }
}
