<?php

namespace App\Services;

use App\Models\WarehouseFoam;
use App\Models\WarehouseFoamMovement;
use App\Models\JoinFoamScan;
use App\Models\JoinFoamTrialUsage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseFoamStockService
{
    public function correctQuantity(WarehouseFoam $foam, float $countedQuantity, string $reason, int $userId): WarehouseFoam
    {
        return DB::transaction(function () use ($foam, $countedQuantity, $reason, $userId): WarehouseFoam {
            $lockedFoam = WarehouseFoam::query()->lockForUpdate()->findOrFail($foam->getKey());
            $before = (float) $lockedFoam->qty_remaining;
            $after = round($countedQuantity, 2);
            $difference = round($after - $before, 2);
            if ($after < 0 || $after > (float) $lockedFoam->qty || $difference === 0.0) {
                throw ValidationException::withMessages([
                    'qty_counted' => $difference === 0.0
                        ? 'Jumlah fisik sama dengan saldo saat ini; tidak ada koreksi yang perlu dicatat.'
                        : 'Jumlah fisik harus berada di antara nol dan qty awal roll.',
                ]);
            }

            $lockedFoam->setRemainingQuantity($after);
            if ($after > 0) {
                $lockedFoam->issued_at = null;
                $lockedFoam->issued_by = null;
            }
            $lockedFoam->save();
            WarehouseFoamMovement::query()->create([
                'warehouse_foam_id' => $lockedFoam->getKey(),
                'type' => WarehouseFoamMovement::TYPE_ADJUSTMENT,
                'qty' => $difference,
                'qty_before' => $before,
                'qty_after' => $after,
                'note' => 'Koreksi stok warehouse: '.$reason,
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $lockedFoam;
        }, attempts: 3);
    }

    public function createAutoScanRoll(
        string $foamCode,
        string $lotLooper,
        string $lotFoaming,
        ?string $typeFoam,
        ?string $sizeFoam,
        float $quantity,
        string $autoKey,
        Model $reference,
        string $receivedAt,
        int $userId,
    ): WarehouseFoam {
        $quantity = $this->validatedQuantity($quantity);
        $now = now();
        $inserted = DB::table('warehouse_foams')->insertOrIgnore([
            'foam_receiving_id' => null,
            'foam_code' => $foamCode,
            'lot_looper' => $lotLooper,
            'lot_foaming' => $lotFoaming,
            'type_foam' => $typeFoam,
            'size_foam' => $sizeFoam,
            'qty' => $quantity,
            'qty_remaining' => $quantity,
            'location' => null,
            'status' => WarehouseFoam::STATUS_IN_STOCK,
            'received_at' => $receivedAt,
            'issued_at' => null,
            'issued_by' => null,
            'created_by' => $userId,
            'source' => WarehouseFoam::SOURCE_AUTO_SCAN,
            'auto_created_at' => $now,
            'auto_created_by' => $userId,
            'auto_ref' => $reference->getKey(),
            'auto_key' => $autoKey,
            'completed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $foam = WarehouseFoam::query()->where('auto_key', $autoKey)->lockForUpdate()->firstOrFail();

        if ($inserted > 0) {
            WarehouseFoamMovement::query()->create([
                'warehouse_foam_id' => $foam->getKey(),
                'type' => WarehouseFoamMovement::TYPE_IN,
                'qty' => $quantity,
                'qty_before' => 0,
                'qty_after' => $quantity,
                'reference_type' => $reference->getMorphClass(),
                'reference_id' => $reference->getKey(),
                'note' => 'Stok warehouse otomatis dari scan Join Foam.',
                'user_id' => $userId,
                'created_at' => $receivedAt,
            ]);
        }

        return $foam;
    }

    public function addAutoScanQuantity(
        WarehouseFoam $foam,
        float $quantity,
        Model $reference,
        string $autoKey,
        int $userId,
    ): WarehouseFoam {
        $quantity = $this->validatedQuantity($quantity);

        return DB::transaction(function () use ($foam, $quantity, $reference, $autoKey, $userId): WarehouseFoam {
            $lockedFoam = WarehouseFoam::query()->lockForUpdate()->findOrFail($foam->getKey());
            $before = (float) $lockedFoam->qty_remaining;
            $after = round($before + $quantity, 2);
            $lockedFoam->qty = round((float) $lockedFoam->qty + $quantity, 2);
            $lockedFoam->setRemainingQuantity($after);
            $lockedFoam->issued_at = null;
            $lockedFoam->issued_by = null;
            $lockedFoam->source = WarehouseFoam::SOURCE_AUTO_SCAN;
            $lockedFoam->auto_created_at ??= now();
            $lockedFoam->auto_created_by ??= $userId;
            $lockedFoam->auto_ref ??= $reference->getKey();
            $lockedFoam->auto_key = $autoKey;
            $lockedFoam->save();

            WarehouseFoamMovement::query()->create([
                'warehouse_foam_id' => $lockedFoam->getKey(),
                'type' => WarehouseFoamMovement::TYPE_ADJUSTMENT,
                'qty' => $quantity,
                'qty_before' => $before,
                'qty_after' => $after,
                'reference_type' => $reference->getMorphClass(),
                'reference_id' => $reference->getKey(),
                'note' => 'Penambahan stok otomatis dari scan Join Foam.',
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $lockedFoam;
        }, attempts: 3);
    }

    /**
     * @param array<int, string> $segments
     * @return Collection<int, WarehouseFoam>
     */
    public function matchingRollsForBarcode(string $barcode, array $segments, bool $lock = false): Collection
    {
        $exact = WarehouseFoam::query()
            ->whereHas('foamReceiving', fn ($query) => $query->where('barcode_raw', $barcode))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();

        if ($exact->isNotEmpty()) {
            return $exact;
        }

        return WarehouseFoam::query()
            ->whereRaw('UPPER(TRIM(foam_code)) = ?', [mb_strtoupper(trim($segments[2] ?? ''))])
            ->where('lot_looper', trim($segments[1] ?? ''))
            ->where('lot_foaming', trim($segments[7] ?? ''))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();
    }

    public function recordInbound(WarehouseFoam $foam, ?int $userId): WarehouseFoamMovement
    {
        return DB::transaction(function () use ($foam, $userId): WarehouseFoamMovement {
            $lockedFoam = WarehouseFoam::query()->lockForUpdate()->findOrFail($foam->id);
            $quantity = (float) $lockedFoam->qty_remaining;

            return WarehouseFoamMovement::query()->create([
                'warehouse_foam_id' => $lockedFoam->id,
                'type' => WarehouseFoamMovement::TYPE_IN,
                'qty' => $quantity,
                'qty_before' => 0,
                'qty_after' => $quantity,
                'note' => 'Penerimaan roll foam.',
                'user_id' => $userId,
                'created_at' => $lockedFoam->received_at,
            ]);
        });
    }

    public function consume(
        int $rollId,
        int|float|string $quantity,
        ?Model $reference = null,
        ?int $userId = null,
        ?string $note = null,
    ): WarehouseFoamMovement {
        $quantity = $this->validatedQuantity($quantity);

        return DB::transaction(function () use ($rollId, $quantity, $reference, $userId, $note): WarehouseFoamMovement {
            $foam = WarehouseFoam::query()->lockForUpdate()->findOrFail($rollId);
            $before = (float) $foam->qty_remaining;

            if ($before <= 0 || $quantity > $before) {
                throw ValidationException::withMessages([
                    'qty' => 'Qty pemakaian melebihi qty sisa roll foam.',
                ]);
            }

            $after = round($before - $quantity, 2);
            $foam->setRemainingQuantity($after);
            if ($after <= 0) {
                $foam->issued_at = now();
                $foam->issued_by = $userId;
            } else {
                $foam->issued_at = null;
                $foam->issued_by = null;
            }
            $foam->save();

            return WarehouseFoamMovement::query()->create([
                'warehouse_foam_id' => $foam->id,
                'type' => WarehouseFoamMovement::TYPE_OUT,
                'qty' => $quantity,
                'qty_before' => $before,
                'qty_after' => $after,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'note' => $note,
                'user_id' => $userId,
                'created_at' => now(),
            ]);
        });
    }

    public function reverse(int $movementId, ?int $userId = null): WarehouseFoamMovement
    {
        return DB::transaction(function () use ($movementId, $userId): WarehouseFoamMovement {
            $movement = WarehouseFoamMovement::query()->lockForUpdate()->findOrFail($movementId);
            if ($movement->type !== WarehouseFoamMovement::TYPE_OUT) {
                throw ValidationException::withMessages([
                    'movement' => 'Hanya movement keluar yang dapat dibatalkan.',
                ]);
            }

            $alreadyReversed = WarehouseFoamMovement::query()
                ->where('type', WarehouseFoamMovement::TYPE_REVERSE)
                ->where('reference_type', WarehouseFoamMovement::REFERENCE_MOVEMENT)
                ->where('reference_id', $movement->id)
                ->exists();
            if ($alreadyReversed) {
                throw ValidationException::withMessages([
                    'movement' => 'Movement ini sudah pernah dibatalkan.',
                ]);
            }

            $foam = WarehouseFoam::query()->lockForUpdate()->findOrFail($movement->warehouse_foam_id);
            $before = (float) $foam->qty_remaining;
            $quantity = (float) $movement->qty;
            $after = round($before + $quantity, 2);
            if ($after > (float) $foam->qty) {
                throw ValidationException::withMessages([
                    'movement' => 'Pembatalan melebihi qty awal roll foam.',
                ]);
            }

            $foam->setRemainingQuantity($after);
            $foam->issued_at = null;
            $foam->issued_by = null;
            $foam->save();

            return WarehouseFoamMovement::query()->create([
                'warehouse_foam_id' => $foam->id,
                'type' => WarehouseFoamMovement::TYPE_REVERSE,
                'qty' => $quantity,
                'qty_before' => $before,
                'qty_after' => $after,
                'reference_type' => WarehouseFoamMovement::REFERENCE_MOVEMENT,
                'reference_id' => $movement->id,
                'note' => "Pembatalan movement keluar #{$movement->id}.",
                'user_id' => $userId,
                'created_at' => now(),
            ]);
        });
    }

    public function cleanupCanceledScanStock(JoinFoamScan $scan, int $userId): bool
    {
        if ($scan->warehouse_foam_id === null) {
            return false;
        }

        return DB::transaction(function () use ($scan, $userId): bool {
            $foam = WarehouseFoam::query()
                ->lockForUpdate()
                ->find($scan->warehouse_foam_id);

            if ($foam === null) {
                return false;
            }

            $hasActiveUsage = JoinFoamScan::query()
                ->where('warehouse_foam_id', $foam->getKey())
                ->where('id', '!=', $scan->getKey())
                ->exists()
                || JoinFoamTrialUsage::query()
                    ->where('warehouse_foam_id', $foam->getKey())
                    ->exists();
            if ($hasActiveUsage) {
                return false;
            }

            $adjustments = WarehouseFoamMovement::query()
                ->where('warehouse_foam_id', $foam->getKey())
                ->where('type', WarehouseFoamMovement::TYPE_ADJUSTMENT)
                ->where('note', 'Penambahan stok otomatis dari scan Join Foam.')
                ->where('reference_type', $scan->getMorphClass())
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('warehouse_foam_movements as reversals')
                        ->where('reversals.reference_type', WarehouseFoamMovement::REFERENCE_MOVEMENT)
                        ->whereColumn('reversals.reference_id', 'warehouse_foam_movements.id')
                        ->where('reversals.type', WarehouseFoamMovement::TYPE_REVERSE);
                })
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $adjustmentTotal = (float) $adjustments->sum('qty');
            if ($adjustmentTotal > (float) $foam->qty_remaining) {
                return false;
            }

            foreach ($adjustments as $adjustment) {
                $before = (float) $foam->qty_remaining;
                $after = round($before - (float) $adjustment->qty, 2);
                $foam->qty = round((float) $foam->qty - (float) $adjustment->qty, 2);
                $foam->setRemainingQuantity($after);
                $foam->save();

                WarehouseFoamMovement::query()->create([
                    'warehouse_foam_id' => $foam->getKey(),
                    'type' => WarehouseFoamMovement::TYPE_REVERSE,
                    'qty' => $adjustment->qty,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reference_type' => WarehouseFoamMovement::REFERENCE_MOVEMENT,
                    'reference_id' => $adjustment->getKey(),
                    'note' => 'Pembatalan penambahan stok otomatis dari scan Join Foam.',
                    'user_id' => $userId,
                    'created_at' => now(),
                ]);
            }

            $autoAdjustmentReversed = $adjustments->isNotEmpty();
            $foam->refresh();
            $creationMovement = $this->autoCreationMovement($foam, $scan);
            if (! $this->canCancelAutoCreatedRoll($foam, $creationMovement)) {
                return $autoAdjustmentReversed;
            }

            $before = (float) $foam->qty_remaining;
            $quantity = (float) $foam->qty;
            $foam->qty = 0;
            $foam->setRemainingQuantity(0);
            $foam->save();

            WarehouseFoamMovement::query()->create([
                'warehouse_foam_id' => $foam->getKey(),
                'type' => WarehouseFoamMovement::TYPE_REVERSE,
                'qty' => $quantity,
                'qty_before' => $before,
                'qty_after' => 0,
                'reference_type' => WarehouseFoamMovement::REFERENCE_MOVEMENT,
                'reference_id' => $creationMovement->getKey(),
                'note' => 'Pembatalan stok warehouse otomatis dari scan Join Foam.',
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return true;
        }, attempts: 3);
    }

    private function autoCreationMovement(
        WarehouseFoam $foam,
        JoinFoamScan $scan,
    ): ?WarehouseFoamMovement {
        if ($foam->auto_ref === null) {
            return null;
        }

        return WarehouseFoamMovement::query()
            ->where('warehouse_foam_id', $foam->getKey())
            ->where('type', WarehouseFoamMovement::TYPE_IN)
            ->where('reference_type', $scan->getMorphClass())
            ->where('reference_id', $foam->auto_ref)
            ->where('note', 'Stok warehouse otomatis dari scan Join Foam.')
            ->first();
    }

    private function canCancelAutoCreatedRoll(
        WarehouseFoam $foam,
        ?WarehouseFoamMovement $creationMovement,
    ): bool {
        if (
            $foam->source !== WarehouseFoam::SOURCE_AUTO_SCAN
            || $foam->foam_receiving_id !== null
            || $creationMovement === null
            || abs((float) $foam->qty_remaining - (float) $foam->qty) > 0.000001
        ) {
            return false;
        }

        return ! WarehouseFoamMovement::query()
            ->where('warehouse_foam_id', $foam->getKey())
            ->where('type', WarehouseFoamMovement::TYPE_IN)
            ->where(function ($query) use ($foam, $creationMovement): void {
                $query->where('id', '!=', $creationMovement->getKey())
                    ->orWhereNull('reference_type')
                    ->orWhereNull('reference_id')
                    ->orWhere('reference_type', '!=', $creationMovement->reference_type)
                    ->orWhere('reference_id', '!=', $creationMovement->reference_id);
            })
            ->exists();
    }

    private function validatedQuantity(int|float|string $quantity): float
    {
        $quantity = (string) $quantity;
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $quantity) || (float) $quantity <= 0) {
            throw ValidationException::withMessages([
                'qty' => 'Qty harus berupa angka positif dengan maksimal 2 angka desimal.',
            ]);
        }

        return (float) number_format((float) $quantity, 2, '.', '');
    }
}
