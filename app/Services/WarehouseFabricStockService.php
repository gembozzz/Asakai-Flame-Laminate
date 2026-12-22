<?php

namespace App\Services;

use App\Models\JoinFabricScan;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseFabricStockService
{
    public function correctQuantity(WarehouseFabric $roll, float $countedQuantity, string $reason, int $userId): WarehouseFabric
    {
        return DB::transaction(function () use ($roll, $countedQuantity, $reason, $userId): WarehouseFabric {
            $lockedRoll = WarehouseFabric::query()->lockForUpdate()->findOrFail($roll->getKey());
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
            WarehouseFabricMovement::query()->create([
                'warehouse_fabric_id' => $lockedRoll->getKey(),
                'type' => WarehouseFabricMovement::TYPE_ADJUSTMENT,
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

    /**
     * @return EloquentCollection<int, WarehouseFabric>
     */
    public function matchingRollsForScan(
        string $fabricCode,
        string $color,
        string $lot,
        ?array $exceptRollIds = null,
    ): EloquentCollection {
        return WarehouseFabric::query()
            ->whereRaw('UPPER(TRIM(fabric_code)) = ?', [mb_strtoupper(trim($fabricCode))])
            ->whereRaw('UPPER(TRIM(color)) = ?', [mb_strtoupper(trim($color))])
            ->when($exceptRollIds, fn ($query) => $query->whereNotIn('id', $exceptRollIds))
            ->orderBy('received_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn (WarehouseFabric $roll): bool => (
                $this->normalizeLot((string) $roll->lot_production) === $this->normalizeLot($lot)
            ))
            ->values();
    }

    public function createAutoScanRoll(
        string $fabricCode,
        string $fabric,
        string $color,
        string $lot,
        float $quantity,
        string $autoKey,
        Model $reference,
        int $userId,
    ): WarehouseFabric {
        $quantity = $this->validatedQuantity($quantity);
        $now = now();
        return DB::transaction(function () use (
            $fabricCode,
            $fabric,
            $color,
            $lot,
            $quantity,
            $autoKey,
            $reference,
            $userId,
            $now,
        ): WarehouseFabric {
            $existing = WarehouseFabric::withTrashed()
                ->where('auto_key', $autoKey)
                ->lockForUpdate()
                ->first();
            $inserted = false;

            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }
                $existing->forceFill([
                    'fabric_receiving_id' => null,
                    'fabric_code' => $fabricCode,
                    'fabric' => $fabric,
                    'color' => $color,
                    'lot_production' => $lot,
                    'roll_no' => null,
                    'qty' => $quantity,
                    'qty_remaining' => $quantity,
                    'location' => null,
                    'status' => WarehouseFabric::STATUS_IN_STOCK,
                    'received_at' => null,
                    'created_by' => $userId,
                    'source' => WarehouseFabric::SOURCE_AUTO_SCAN,
                    'auto_created_at' => $now,
                    'auto_created_by' => $userId,
                    'auto_ref' => $reference->getKey(),
                    'auto_key' => $autoKey,
                    'completed_at' => null,
                ])->save();
                $roll = $existing;
            } else {
                $roll = WarehouseFabric::query()->create([
                    'fabric_receiving_id' => null,
                    'fabric_code' => $fabricCode,
                    'fabric' => $fabric,
                    'color' => $color,
                    'lot_production' => $lot,
                    'roll_no' => null,
                    'qty' => $quantity,
                    'qty_remaining' => $quantity,
                    'location' => null,
                    'status' => WarehouseFabric::STATUS_IN_STOCK,
                    'received_at' => null,
                    'created_by' => $userId,
                    'source' => WarehouseFabric::SOURCE_AUTO_SCAN,
                    'auto_created_at' => $now,
                    'auto_created_by' => $userId,
                    'auto_ref' => $reference->getKey(),
                    'auto_key' => $autoKey,
                    'completed_at' => null,
                ]);
                $inserted = true;
            }

            if ($inserted) {
                WarehouseFabricMovement::query()->create([
                    'warehouse_fabric_id' => $roll->getKey(),
                    'type' => WarehouseFabricMovement::TYPE_IN,
                    'qty' => $quantity,
                    'qty_before' => 0,
                    'qty_after' => $quantity,
                    'reference_type' => $reference->getMorphClass(),
                    'reference_id' => $reference->getKey(),
                    'note' => 'Stok warehouse otomatis dari scan Join Fabric.',
                    'user_id' => $userId,
                    'created_at' => $now,
                ]);
            }

            return $roll;
        }, attempts: 3);
    }

    public function addAutoScanQuantity(
        WarehouseFabric $roll,
        float $quantity,
        Model $reference,
        string $autoKey,
        int $userId,
    ): WarehouseFabric {
        $quantity = $this->validatedQuantity($quantity);

        return DB::transaction(function () use ($roll, $quantity, $reference, $autoKey, $userId): WarehouseFabric {
            $lockedRoll = WarehouseFabric::query()->lockForUpdate()->findOrFail($roll->getKey());
            $before = (float) $lockedRoll->qty_remaining;
            $after = round($before + $quantity, 2);
            $lockedRoll->qty = round((float) $lockedRoll->qty + $quantity, 2);
            $lockedRoll->setRemainingQuantity($after);
            $lockedRoll->source = WarehouseFabric::SOURCE_AUTO_SCAN;
            $lockedRoll->auto_created_at ??= now();
            $lockedRoll->auto_created_by ??= $userId;
            $lockedRoll->auto_ref ??= $reference->getKey();
            $lockedRoll->auto_key = $autoKey;
            $lockedRoll->save();

            WarehouseFabricMovement::query()->create([
                'warehouse_fabric_id' => $lockedRoll->getKey(),
                'type' => WarehouseFabricMovement::TYPE_ADJUSTMENT,
                'qty' => $quantity,
                'qty_before' => $before,
                'qty_after' => $after,
                'reference_type' => $reference->getMorphClass(),
                'reference_id' => $reference->getKey(),
                'note' => 'Penambahan stok otomatis dari scan Join Fabric.',
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $lockedRoll;
        }, attempts: 3);
    }

    public function findMatchingRoll(
        string $fabricCode,
        string $color,
        string $lot,
        float $qty,
        ?array $exceptRollIds = null,
    ): ?WarehouseFabric {
        $requested = $this->validatedQuantity($qty);
        $candidateRolls = WarehouseFabric::query()
            ->whereRaw('UPPER(TRIM(fabric_code)) = ?', [mb_strtoupper(trim($fabricCode))])
            ->whereRaw('UPPER(TRIM(color)) = ?', [mb_strtoupper(trim($color))])
            ->when($exceptRollIds, fn ($query) => $query->whereNotIn('id', $exceptRollIds))
            ->orderBy('id')
            ->get()
            ->filter(fn (WarehouseFabric $roll): bool => $this->normalizeLot((string) $roll->lot_production) === $this->normalizeLot($lot))
            ->modelKeys();

        if ($candidateRolls === []) {
            return null;
        }

        $matchingRolls = WarehouseFabric::query()
            ->whereIn('id', $candidateRolls)
            ->orderBy('received_at')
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

        if ($availableRolls->isEmpty() && $matchingRolls->isNotEmpty()) {
            throw ValidationException::withMessages([
                'barcode' => "Qty {$requested} m melebihi sisa stok roll lot {$lot}.",
            ]);
        }

        return $availableRolls->first();
    }

    public function hasAvailableMatchingRoll(
        string $fabricCode,
        string $color,
        string $lot,
        float $qty,
        ?array $exceptRollIds = null,
    ): bool {
        $requested = $this->validatedQuantity($qty);
        $availableCount = WarehouseFabric::query()
            ->whereRaw('UPPER(TRIM(fabric_code)) = ?', [mb_strtoupper(trim($fabricCode))])
            ->whereRaw('UPPER(TRIM(color)) = ?', [mb_strtoupper(trim($color))])
            ->where('status', WarehouseFabric::STATUS_IN_STOCK)
            ->where('qty_remaining', '>=', $requested)
            ->when($exceptRollIds, fn ($query) => $query->whereNotIn('id', $exceptRollIds))
            ->get()
            ->filter(fn (WarehouseFabric $roll): bool => $this->normalizeLot((string) $roll->lot_production) === $this->normalizeLot($lot))
            ->count();

        return $availableCount > 0;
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

    public function cleanupCanceledScanStock(JoinFabricScan $scan, int $userId): bool
    {
        if ($scan->warehouse_fabric_id === null) {
            return false;
        }

        return DB::transaction(function () use ($scan, $userId): bool {
            $roll = WarehouseFabric::query()
                ->lockForUpdate()
                ->find($scan->warehouse_fabric_id);

            if ($roll === null) {
                return false;
            }

            $hasActiveScans = JoinFabricScan::query()
                ->where('warehouse_fabric_id', $roll->getKey())
                ->whereNull('canceled_at')
                ->exists();
            if ($hasActiveScans) {
                return false;
            }

            $adjustments = WarehouseFabricMovement::query()
                ->where('warehouse_fabric_id', $roll->getKey())
                ->where('type', WarehouseFabricMovement::TYPE_ADJUSTMENT)
                ->where('note', 'Penambahan stok otomatis dari scan Join Fabric.')
                ->where('reference_type', $scan->getMorphClass())
                ->whereIn('reference_id', JoinFabricScan::query()->whereNotNull('canceled_at')->select('id'))
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('warehouse_fabric_movements as reversals')
                        ->whereColumn('reversals.reverses_movement_id', 'warehouse_fabric_movements.id')
                        ->where('reversals.type', WarehouseFabricMovement::TYPE_REVERSE);
                })
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $adjustmentTotal = (float) $adjustments->sum('qty');
            if ($adjustmentTotal > (float) $roll->qty_remaining) {
                return false;
            }

            foreach ($adjustments as $adjustment) {
                $before = (float) $roll->qty_remaining;
                $after = round($before - (float) $adjustment->qty, 2);
                $roll->qty = round((float) $roll->qty - (float) $adjustment->qty, 2);
                $roll->setRemainingQuantity($after);
                $roll->save();

                WarehouseFabricMovement::query()->create([
                    'warehouse_fabric_id' => $roll->getKey(),
                    'type' => WarehouseFabricMovement::TYPE_REVERSE,
                    'qty' => $adjustment->qty,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reference_type' => $adjustment->reference_type,
                    'reference_id' => $adjustment->reference_id,
                    'reverses_movement_id' => $adjustment->getKey(),
                    'note' => 'Pembatalan penambahan stok otomatis dari scan Join Fabric.',
                    'user_id' => $userId,
                    'created_at' => now(),
                ]);
            }

            $autoAdjustmentReversed = $adjustments->isNotEmpty();
            $roll->refresh();
            if (! $this->canDeleteAutoCreatedRoll($roll, $scan)) {
                return $autoAdjustmentReversed;
            }

            $roll->delete();

            return true;
        }, attempts: 3);
    }

    private function canDeleteAutoCreatedRoll(WarehouseFabric $roll, JoinFabricScan $scan): bool
    {
        if (
            $roll->source !== WarehouseFabric::SOURCE_AUTO_SCAN
            || $roll->fabric_receiving_id !== null
            || $roll->auto_ref === null
            || abs((float) $roll->qty_remaining - (float) $roll->qty) > 0.000001
        ) {
            return false;
        }

        $originWasCanceled = (int) $roll->auto_ref === (int) $scan->getKey()
            || JoinFabricScan::withTrashed()
                ->whereKey($roll->auto_ref)
                ->whereNotNull('canceled_at')
                ->exists();
        if (! $originWasCanceled) {
            return false;
        }

        $hasAutoCreationMovement = WarehouseFabricMovement::query()
            ->where('warehouse_fabric_id', $roll->getKey())
            ->where('type', WarehouseFabricMovement::TYPE_IN)
            ->where('reference_type', $scan->getMorphClass())
            ->where('reference_id', $roll->auto_ref)
            ->where('note', 'Stok warehouse otomatis dari scan Join Fabric.')
            ->exists();
        if (! $hasAutoCreationMovement) {
            return false;
        }

        return ! WarehouseFabricMovement::query()
            ->where('warehouse_fabric_id', $roll->getKey())
            ->where('type', WarehouseFabricMovement::TYPE_IN)
            ->where(function ($query) use ($roll, $scan): void {
                $query->where(function ($query) use ($roll): void {
                    $query->whereNull('reference_id')
                        ->orWhere('reference_id', '!=', $roll->auto_ref);
                })->orWhere(function ($query) use ($scan): void {
                    $query->whereNull('reference_type')
                        ->orWhere('reference_type', '!=', $scan->getMorphClass());
                });
            })
            ->exists();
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
