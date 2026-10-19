<?php

namespace App\Services;

use App\Models\WarehouseFoam;
use App\Models\WarehouseFoamMovement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WarehouseFoamStockService
{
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
