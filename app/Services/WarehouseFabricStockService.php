<?php

namespace App\Services;

use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseFabricStockService
{
    public function findMatchingRoll(
        string $fabricCode,
        string $color,
        string $lot,
        float $qty,
        ?int $exceptRollId = null,
    ): ?WarehouseFabric {
        $requested = $this->validatedQuantity($qty);
        $candidateRolls = WarehouseFabric::query()
            ->whereRaw('UPPER(TRIM(fabric_code)) = ?', [mb_strtoupper(trim($fabricCode))])
            ->whereRaw('UPPER(TRIM(color)) = ?', [mb_strtoupper(trim($color))])
            ->when($exceptRollId, fn ($query) => $query->where('id', '!=', $exceptRollId))
            ->orderBy('id')
            ->get()
            ->filter(fn (WarehouseFabric $roll): bool => $this->normalizeLot((string) $roll->lot_production) === $this->normalizeLot($lot))
            ->modelKeys();

        if ($candidateRolls === []) {
            return null;
        }

        $matchingRolls = WarehouseFabric::query()
            ->whereIn('id', $candidateRolls)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn (WarehouseFabric $roll): bool => $this->normalizeLot((string) $roll->lot_production) === $this->normalizeLot($lot))
            ->values();

        if ($matchingRolls->isEmpty()) {
            return null;
        }

        $availableRolls = $matchingRolls
            ->filter(fn (WarehouseFabric $roll): bool => (
                $roll->status === WarehouseFabric::STATUS_IN_STOCK
                && (float) $roll->qty_remaining >= $requested
            ))
            ->values();

        if ($availableRolls->count() > 1) {
            throw ValidationException::withMessages([
                'barcode' => "Terdapat lebih dari satu roll Warehouse Fabric yang cocok untuk lot {$lot}. Periksa data penerimaan.",
            ]);
        }

        if ($availableRolls->isEmpty() && $matchingRolls->isNotEmpty()) {
            throw ValidationException::withMessages([
                'barcode' => "Qty {$requested} m melebihi sisa stok roll lot {$lot}.",
            ]);
        }

        return $availableRolls->first();
    }

    public function hasSingleAvailableMatchingRoll(
        string $fabricCode,
        string $color,
        string $lot,
        float $qty,
        ?int $exceptRollId = null,
    ): bool {
        $requested = $this->validatedQuantity($qty);
        $availableCount = WarehouseFabric::query()
            ->whereRaw('UPPER(TRIM(fabric_code)) = ?', [mb_strtoupper(trim($fabricCode))])
            ->whereRaw('UPPER(TRIM(color)) = ?', [mb_strtoupper(trim($color))])
            ->where('status', WarehouseFabric::STATUS_IN_STOCK)
            ->where('qty_remaining', '>=', $requested)
            ->when($exceptRollId, fn ($query) => $query->where('id', '!=', $exceptRollId))
            ->get()
            ->filter(fn (WarehouseFabric $roll): bool => $this->normalizeLot((string) $roll->lot_production) === $this->normalizeLot($lot))
            ->count();

        return $availableCount === 1;
    }

    public function consumeFromRoll(
        WarehouseFabric $roll,
        float $qty,
        Model $reference,
        int $userId,
    ): WarehouseFabricMovement {
        return DB::transaction(function () use ($roll, $qty, $reference, $userId): WarehouseFabricMovement {
            $requested = $this->validatedQuantity($qty);
            $lockedRoll = WarehouseFabric::query()->lockForUpdate()->findOrFail($roll->getKey());

            if (
                $lockedRoll->status !== WarehouseFabric::STATUS_IN_STOCK
                || (float) $lockedRoll->qty_remaining < $requested
            ) {
                throw ValidationException::withMessages([
                    'barcode' => "Qty {$requested} m melebihi sisa stok roll lot {$lockedRoll->lot_production}.",
                ]);
            }

            $before = (float) $lockedRoll->qty_remaining;
            $after = round($before - $requested, 2);
            $lockedRoll->setRemainingQuantity($after);
            $lockedRoll->save();

            $movement = WarehouseFabricMovement::query()->create([
                'warehouse_fabric_id' => $lockedRoll->getKey(),
                'type' => WarehouseFabricMovement::TYPE_OUT,
                'qty' => $requested,
                'qty_before' => $before,
                'qty_after' => $after,
                'reference_type' => $reference->getMorphClass(),
                'reference_id' => $reference->getKey(),
                'note' => 'Pemakaian fabric pada Join Fabric.',
                'user_id' => $userId,
                'created_at' => now(),
            ]);
            $movement->setRelation('warehouseFabric', $lockedRoll);

            return $movement;
        }, attempts: 3);
    }

    public function recordInbound(WarehouseFabric $roll, ?int $userId): WarehouseFabricMovement
    {
        return DB::transaction(function () use ($roll, $userId): WarehouseFabricMovement {
            $lockedRoll = WarehouseFabric::query()->lockForUpdate()->findOrFail($roll->getKey());

            return WarehouseFabricMovement::query()->create([
                'warehouse_fabric_id' => $lockedRoll->getKey(),
                'type' => WarehouseFabricMovement::TYPE_IN,
                'qty' => $lockedRoll->qty,
                'qty_before' => 0,
                'qty_after' => $lockedRoll->qty,
                'note' => 'Penerimaan fabric.',
                'user_id' => $userId,
                'created_at' => $lockedRoll->received_at,
            ]);
        });
    }

    /**
     * @return array{movements: Collection<int, WarehouseFabricMovement>, shortage: float}
     */
    public function consumeFifo(
        string $fabricCode,
        string $color,
        float $qty,
        Model $reference,
        int $userId,
        ?int $onlyRollId = null,
    ): array {
        return DB::transaction(function () use ($fabricCode, $color, $qty, $reference, $userId, $onlyRollId): array {
            $requested = $this->validatedQuantity($qty);
            $rolls = $this->lockedRolls($fabricCode, $color, $requested, $onlyRollId);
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

                $movement = WarehouseFabricMovement::query()->create([
                    'warehouse_fabric_id' => $roll->id,
                    'type' => WarehouseFabricMovement::TYPE_OUT,
                    'qty' => $consumed,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reference_type' => $reference->getMorphClass(),
                    'reference_id' => $reference->getKey(),
                    'note' => 'Pengeluaran fabric.',
                    'user_id' => $userId,
                    'created_at' => now(),
                ]);
                $movement->setRelation('warehouseFabric', $roll);
                $movements->push($movement);
                $remaining = round($remaining - $consumed, 2);
            }

            return [
                'movements' => $movements,
                'shortage' => max(round($remaining, 2), 0),
            ];
        }, attempts: 3);
    }

    public function reverseByReference(Model $reference, int $userId): Collection
    {
        return DB::transaction(function () use ($reference, $userId): Collection {
            $movements = WarehouseFabricMovement::query()
                ->where('type', WarehouseFabricMovement::TYPE_OUT)
                ->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey())
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('warehouse_fabric_movements as reversals')
                        ->whereColumn('reversals.reverses_movement_id', 'warehouse_fabric_movements.id')
                        ->where('reversals.type', WarehouseFabricMovement::TYPE_REVERSE);
                })
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $reversals = collect();
            foreach ($movements as $movement) {
                $roll = WarehouseFabric::query()
                    ->lockForUpdate()
                    ->findOrFail($movement->warehouse_fabric_id);
                $before = (float) $roll->qty_remaining;
                $after = round($before + (float) $movement->qty, 2);

                if ($after > (float) $roll->qty) {
                    throw ValidationException::withMessages([
                        'fabric' => 'Stok fabric tidak dapat dikembalikan karena melebihi qty awal roll.',
                    ]);
                }

                $roll->setRemainingQuantity($after);
                $roll->save();

                $reversals->push(WarehouseFabricMovement::query()->create([
                    'warehouse_fabric_id' => $roll->id,
                    'type' => WarehouseFabricMovement::TYPE_REVERSE,
                    'qty' => $movement->qty,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reference_type' => $movement->reference_type,
                    'reference_id' => $movement->reference_id,
                    'reverses_movement_id' => $movement->id,
                    'note' => 'Pembatalan pengeluaran fabric.',
                    'user_id' => $userId,
                    'created_at' => now(),
                ]));
            }

            return $reversals;
        }, attempts: 3);
    }

    private function lockedRolls(string $fabricCode, string $color, float $requested, ?int $onlyRollId): Collection
    {
        return WarehouseFabric::query()
            ->whereRaw('UPPER(TRIM(fabric_code)) = ?', [mb_strtoupper(trim($fabricCode))])
            ->whereRaw('UPPER(TRIM(color)) = ?', [mb_strtoupper(trim($color))])
            ->where('status', WarehouseFabric::STATUS_IN_STOCK)
            ->where('qty_remaining', '>', 0)
            ->when($onlyRollId !== null, fn ($query) => $query->whereKey($onlyRollId))
            ->orderByRaw('CASE WHEN qty_remaining < qty THEN 0 ELSE 1 END')
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function validatedQuantity(float $qty): float
    {
        if (! is_finite($qty) || $qty <= 0) {
            throw ValidationException::withMessages([
                'meter' => 'Qty fabric harus lebih besar dari 0 m.',
            ]);
        }

        $rounded = round($qty, 2);
        if (abs($qty - $rounded) > 0.000001) {
            throw ValidationException::withMessages([
                'meter' => 'Meter fabric maksimal 2 angka desimal.',
            ]);
        }

        return $rounded;
    }

    private function normalizeLot(string $lot): string
    {
        return preg_replace('/\s+/u', '', mb_strtoupper(trim($lot))) ?? '';
    }
}
