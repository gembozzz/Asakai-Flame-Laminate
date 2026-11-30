<?php

namespace App\Services;

use App\Models\JoinFoamScan;
use App\Models\WarehouseScrim;
use App\Models\WarehouseScrimMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseScrimStockService
{
    public function correctQuantity(WarehouseScrim $roll, float $countedQuantity, string $reason, int $userId): WarehouseScrim
    {
        return DB::transaction(function () use ($roll, $countedQuantity, $reason, $userId): WarehouseScrim {
            $lockedRoll = WarehouseScrim::query()->lockForUpdate()->findOrFail($roll->getKey());
            $before = (float) $lockedRoll->qty_remaining;
            $after = round($countedQuantity, 2);
            $difference = round($after - $before, 2);
            if ($after < 0 || $after > (float) $lockedRoll->qty || $difference === 0.0) {
                throw ValidationException::withMessages([
                    'qty_counted' => $difference === 0.0
                        ? 'Jumlah fisik sama dengan saldo saat ini; tidak ada koreksi yang perlu dicatat.'
                        : 'Jumlah fisik harus berada di antara nol dan qty awal roll.',
                ]);
            }

            $lockedRoll->setRemainingQuantity($after);
            $lockedRoll->save();
            WarehouseScrimMovement::query()->create([
                'warehouse_scrim_id' => $lockedRoll->getKey(),
                'type' => WarehouseScrimMovement::TYPE_ADJUSTMENT,
                'qty' => $difference,
                'qty_before' => $before,
                'qty_after' => $after,
                'note' => 'Koreksi stok warehouse: '.$reason,
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $lockedRoll;
        }, attempts: 3);
    }

    public function recordInbound(WarehouseScrim $roll, ?int $userId): WarehouseScrimMovement
    {
        return DB::transaction(function () use ($roll, $userId): WarehouseScrimMovement {
            $lockedRoll = WarehouseScrim::query()->lockForUpdate()->findOrFail($roll->getKey());

            return WarehouseScrimMovement::query()->create([
                'warehouse_scrim_id' => $lockedRoll->getKey(),
                'type' => WarehouseScrimMovement::TYPE_IN,
                'qty' => $lockedRoll->qty,
                'qty_before' => 0,
                'qty_after' => $lockedRoll->qty,
                'note' => 'Penerimaan scrim.',
                'user_id' => $userId,
                'created_at' => $lockedRoll->received_at,
            ]);
        });
    }

    public function createAutoScanRoll(
        string $scrimCode,
        float $quantity,
        JoinFoamScan $scan,
        int $userId,
        ?string $scrimType = null,
        ?float $scrimWidth = null,
    ): WarehouseScrim {
        $quantity = $this->validatedQuantity($quantity);
        $receivedAt = $scan->scanned_at ?? now();
        $autoKey = hash('sha256', mb_strtoupper(trim($scrimCode))."\0".$scan->getKey());

        return DB::transaction(function () use ($scrimCode, $quantity, $scan, $userId, $scrimType, $scrimWidth, $receivedAt, $autoKey): WarehouseScrim {
            $inserted = DB::table('warehouse_scrims')->insertOrIgnore([
                'scrim_receiving_id' => null,
                'scrim_code' => trim($scrimCode),
                'scrim_type' => $scrimType,
                'scrim_width' => $scrimWidth,
                'lot_production' => null,
                'roll_no' => null,
                'qty' => $quantity,
                'qty_remaining' => $quantity,
                'location' => null,
                'status' => WarehouseScrim::STATUS_IN_STOCK,
                'received_at' => $receivedAt,
                'created_by' => $userId,
                'source' => WarehouseScrim::SOURCE_AUTO_SCAN,
                'auto_created_at' => $receivedAt,
                'auto_created_by' => $userId,
                'auto_ref' => $scan->getKey(),
                'auto_key' => $autoKey,
                'completed_at' => null,
                'created_at' => $receivedAt,
                'updated_at' => $receivedAt,
            ]);
            $roll = WarehouseScrim::query()->where('auto_key', $autoKey)->lockForUpdate()->firstOrFail();

            if ($inserted > 0) {
                WarehouseScrimMovement::query()->create([
                    'warehouse_scrim_id' => $roll->getKey(),
                    'type' => WarehouseScrimMovement::TYPE_IN,
                    'qty' => $quantity,
                    'qty_before' => 0,
                    'qty_after' => $quantity,
                    'reference_type' => $scan->getMorphClass(),
                    'reference_id' => $scan->getKey(),
                    'note' => 'Stok scrim otomatis dari scan Join Foam.',
                    'user_id' => $userId,
                    'created_at' => $receivedAt,
                ]);
            }

            return $roll;
        }, attempts: 3);
    }

    /**
     * @return array{movements: Collection<int, WarehouseScrimMovement>, shortage: float}
     */
    public function consumeFifo(
        string $scrimCode,
        float $qty,
        Model $reference,
        int $userId,
        ?int $onlyLotId = null,
        ?string $note = null,
    ): array {
        return DB::transaction(function () use ($scrimCode, $qty, $reference, $userId, $onlyLotId, $note): array {
            $requested = $this->validatedQuantity($qty);
            $rolls = $this->lockedRolls($scrimCode, $requested, $onlyLotId);
            $remaining = $requested;
            $movements = collect();

            foreach ($rolls as $roll) {
                if ($remaining <= 0) {
                    break;
                }

                $before = (float) $roll->qty_remaining;
                $consumed = min($before, $remaining);
                $after = round($before - $consumed, 2);
                $roll->setRemainingQuantity($after);
                $roll->save();

                $movement = WarehouseScrimMovement::query()->create([
                    'warehouse_scrim_id' => $roll->id,
                    'type' => WarehouseScrimMovement::TYPE_OUT,
                    'qty' => $consumed,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reference_type' => $reference->getMorphClass(),
                    'reference_id' => $reference->getKey(),
                    'note' => $note,
                    'user_id' => $userId,
                    'created_at' => now(),
                ]);
                $movement->setRelation('warehouseScrim', $roll);
                $movements->push($movement);
                $remaining = round($remaining - $consumed, 2);
            }

            return [
                'movements' => $movements,
                'shortage' => max(round($remaining, 2), 0),
            ];
        }, attempts: 3);
    }

    public function lockedAvailability(string $scrimCode, float $qty, ?int $onlyLotId = null): array
    {
        $requested = $this->validatedQuantity($qty);
        $rolls = $this->lockedRolls($scrimCode, $requested, $onlyLotId);
        $available = round((float) $rolls->sum('qty_remaining'), 2);

        return [
            'available' => $available,
            'shortage' => max(round($requested - $available, 2), 0),
            'rolls' => $rolls,
        ];
    }

    public function reverseByReference(Model $reference, int $userId): Collection
    {
        return DB::transaction(function () use ($reference, $userId): Collection {
            $movements = WarehouseScrimMovement::query()
                ->where('type', WarehouseScrimMovement::TYPE_OUT)
                ->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey())
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('warehouse_scrim_movements as reversals')
                        ->whereColumn('reversals.reverses_movement_id', 'warehouse_scrim_movements.id')
                        ->where('reversals.type', WarehouseScrimMovement::TYPE_REVERSE);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $reversals = collect();
            foreach ($movements as $movement) {
                $roll = WarehouseScrim::query()
                    ->lockForUpdate()
                    ->findOrFail($movement->warehouse_scrim_id);
                $before = (float) $roll->qty_remaining;
                $after = round($before + (float) $movement->qty, 2);

                if ($after > (float) $roll->qty) {
                    throw ValidationException::withMessages([
                        'scrim' => 'Stok scrim tidak dapat dikembalikan karena melebihi qty awal roll.',
                    ]);
                }

                $roll->setRemainingQuantity($after);
                $roll->save();

                $reverse = WarehouseScrimMovement::query()->create([
                    'warehouse_scrim_id' => $roll->id,
                    'type' => WarehouseScrimMovement::TYPE_REVERSE,
                    'qty' => $movement->qty,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reference_type' => $movement->reference_type,
                    'reference_id' => $movement->reference_id,
                    'reverses_movement_id' => $movement->id,
                    'note' => $movement->note ?: 'Pembatalan pengurangan stok scrim.',
                    'user_id' => $userId,
                    'created_at' => now(),
                ]);
                $reversals->push($reverse);
            }

            return $reversals;
        }, attempts: 3);
    }

    public function labelRoll(WarehouseScrim $roll, bool $includeRemaining = true): string
    {
        $parts = [$roll->lot_production];
        if (trim((string) $roll->roll_no) !== '') {
            $parts[] = 'Roll '.$roll->roll_no;
        }
        if ($includeRemaining) {
            $parts[] = 'sisa '.rtrim(rtrim(number_format((float) $roll->qty_remaining, 2, '.', ''), '0'), '.').' m';
        }

        return implode(' · ', $parts);
    }

    private function lockedRolls(string $scrimCode, float $requested, ?int $onlyLotId): Collection
    {
        return WarehouseScrim::query()
            ->where('scrim_code', trim($scrimCode))
            ->where('status', WarehouseScrim::STATUS_IN_STOCK)
            ->where('qty_remaining', '>', 0)
            ->when($onlyLotId !== null, fn ($query) => $query->whereKey($onlyLotId))
            ->orderByRaw('CASE WHEN qty_remaining < ? THEN 0 ELSE 1 END', [$requested])
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function validatedQuantity(float $qty): float
    {
        if (! is_finite($qty) || $qty <= 0) {
            throw ValidationException::withMessages([
                'meter' => 'Qty scrim harus lebih besar dari 0 m.',
            ]);
        }

        $rounded = round($qty, 2);
        if (abs($qty - $rounded) > 0.000001) {
            throw ValidationException::withMessages([
                'meter' => 'Meter scrim maksimal 2 angka desimal.',
            ]);
        }

        return $rounded;
    }
}
