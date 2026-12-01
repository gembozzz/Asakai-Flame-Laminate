<?php

namespace App\Services;

use App\Models\JoinFoamScan;
use App\Models\JoinWipEntry;
use App\Models\SchWip;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipMovement;
use App\Models\WarehouseWipSource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use UnexpectedValueException;

class WarehouseWipService
{
    public function correctQuantity(WarehouseWip $wip, float $countedQuantity, string $reason, int $userId): WarehouseWip
    {
        return DB::transaction(function () use ($wip, $countedQuantity, $reason, $userId): WarehouseWip {
            $lockedWip = WarehouseWip::query()->lockForUpdate()->findOrFail($wip->getKey());
            if ($lockedWip->status === WarehouseWip::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'qty_counted' => 'Stok WIP yang dibatalkan tidak dapat dikoreksi.',
                ]);
            }

            $before = (float) $lockedWip->qty_remaining;
            $after = round($countedQuantity, 2);
            $difference = round($after - $before, 2);
            if ($after < 0 || $after > (float) $lockedWip->qty || $difference === 0.0) {
                throw ValidationException::withMessages([
                    'qty_counted' => $difference === 0.0
                        ? 'Jumlah fisik sama dengan saldo saat ini; tidak ada koreksi yang perlu dicatat.'
                        : 'Jumlah fisik harus berada di antara nol dan qty awal roll.',
                ]);
            }

            $lockedWip->setRemainingQuantity($after);
            $lockedWip->save();
            WarehouseWipMovement::query()->create([
                'warehouse_wip_id' => $lockedWip->getKey(),
                'type' => WarehouseWipMovement::TYPE_ADJUSTMENT,
                'qty' => $difference,
                'qty_before' => $before,
                'qty_after' => $after,
                'note' => 'Koreksi stok warehouse: '.$reason,
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $lockedWip;
        }, attempts: 3);
    }

    public function createAutoScanRoll(
        string $wipCode,
        string $lot,
        float $quantity,
        string $autoKey,
        Model $reference,
        int $userId,
    ): WarehouseWip {
        $quantity = $this->validatedUsageQuantity($quantity);
        $now = now();
        $rollNo = (int) WarehouseWip::query()->where('wip_code', $wipCode)->max('roll_no') + 1;
        $inserted = DB::table('warehouse_wips')->insertOrIgnore([
            'wip_code' => $wipCode,
            'sch_wip_id' => null,
            'schwip_id' => null,
            'wip_type' => 'REGULAR',
            'roll_no' => $rollNo,
            'qty' => $quantity,
            'qty_remaining' => $quantity,
            'lot_production' => $lot,
            'location' => null,
            'status' => WarehouseWip::STATUS_IN_STOCK,
            'produced_at' => null,
            'created_by' => $userId,
            'source' => WarehouseWip::SOURCE_AUTO_SCAN,
            'auto_created_at' => $now,
            'auto_created_by' => $userId,
            'auto_ref' => $reference->getKey(),
            'auto_key' => $autoKey,
            'completed_at' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $wip = WarehouseWip::query()->where('auto_key', $autoKey)->lockForUpdate()->firstOrFail();

        if ($inserted > 0) {
            WarehouseWipMovement::query()->create([
                'warehouse_wip_id' => $wip->getKey(),
                'type' => WarehouseWipMovement::TYPE_IN,
                'qty' => $quantity,
                'qty_before' => 0,
                'qty_after' => $quantity,
                'reference_type' => $reference->getMorphClass(),
                'reference_id' => $reference->getKey(),
                'note' => 'Stok warehouse otomatis dari scan Join WIP.',
                'user_id' => $userId,
                'created_at' => $now,
            ]);
        }

        return $wip;
    }

    public function addAutoScanQuantity(
        WarehouseWip $wip,
        float $quantity,
        Model $reference,
        string $autoKey,
        int $userId,
    ): WarehouseWip {
        $quantity = $this->validatedUsageQuantity($quantity);

        return DB::transaction(function () use ($wip, $quantity, $reference, $autoKey, $userId): WarehouseWip {
            $lockedWip = WarehouseWip::query()->lockForUpdate()->findOrFail($wip->getKey());
            $before = (float) $lockedWip->qty_remaining;
            $after = round($before + $quantity, 2);
            $lockedWip->qty = round((float) $lockedWip->qty + $quantity, 2);
            $lockedWip->setRemainingQuantity($after);
            $lockedWip->source = WarehouseWip::SOURCE_AUTO_SCAN;
            $lockedWip->auto_created_at ??= now();
            $lockedWip->auto_created_by ??= $userId;
            $lockedWip->auto_ref ??= $reference->getKey();
            $lockedWip->auto_key = $autoKey;
            $lockedWip->save();

            WarehouseWipMovement::query()->create([
                'warehouse_wip_id' => $lockedWip->getKey(),
                'type' => WarehouseWipMovement::TYPE_ADJUSTMENT,
                'qty' => $quantity,
                'qty_before' => $before,
                'qty_after' => $after,
                'reference_type' => $reference->getMorphClass(),
                'reference_id' => $reference->getKey(),
                'note' => 'Penambahan stok otomatis dari scan Join WIP.',
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            return $lockedWip;
        }, attempts: 3);
    }

    /**
     * @param list<int>|null $onlyWipIds
     * @return array{movements: Collection<int, WarehouseWipMovement>, shortage: float}
     */
    public function consumeFifo(
        string $wipCode,
        float $quantity,
        Model $reference,
        int $userId,
        ?int $onlyWipId = null,
        ?string $note = null,
        ?array $onlyWipIds = null,
    ): array {
        return DB::transaction(function () use (
            $wipCode,
            $quantity,
            $reference,
            $userId,
            $onlyWipId,
            $note,
            $onlyWipIds,
        ): array {
            $requested = $this->validatedUsageQuantity($quantity);
            $rolls = WarehouseWip::query()
                ->whereRaw('UPPER(TRIM(wip_code)) = ?', [mb_strtoupper(trim($wipCode))])
                ->where('status', WarehouseWip::STATUS_IN_STOCK)
                ->where('qty_remaining', '>', 0)
                ->when($onlyWipId !== null, fn ($query) => $query->whereKey($onlyWipId))
                ->when($onlyWipIds !== null, fn ($query) => $query->whereIn('id', $onlyWipIds))
                ->orderBy('produced_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (($onlyWipId !== null || $onlyWipIds !== null) && $rolls->isEmpty()) {
                throw ValidationException::withMessages([
                    'warehouse_wip_id' => 'Roll yang dipilih bukan stok aktif untuk WIP Code ini.',
                ]);
            }

            $available = round((float) $rolls->sum('qty_remaining'), 2);
            if (($onlyWipId !== null || $onlyWipIds !== null) && $available < $requested) {
                throw ValidationException::withMessages([
                    'warehouse_wip_id' => 'Total sisa stok WIP yang dipilih tidak mencukupi pemakaian.',
                ]);
            }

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

                $movement = WarehouseWipMovement::query()->create([
                    'warehouse_wip_id' => $roll->getKey(),
                    'type' => WarehouseWipMovement::TYPE_OUT,
                    'qty' => $consumed,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reference_type' => $reference->getMorphClass(),
                    'reference_id' => $reference->getKey(),
                    'note' => $note,
                    'user_id' => $userId,
                    'created_at' => now(),
                ]);
                $movement->setRelation('warehouseWip', $roll);
                $movements->push($movement);
                $remaining = round($remaining - $consumed, 2);
            }

            return [
                'movements' => $movements,
                'shortage' => max($remaining, 0),
            ];
        }, attempts: 3);
    }

    public function reverseByReference(Model $reference, int $userId): Collection
    {
        return $this->reverseMovements($reference, null, $userId, 'Pembatalan pemakaian WIP.');
    }

    public function activeConsumedByReference(Model $reference): float
    {
        $movements = WarehouseWipMovement::query()
            ->where('type', WarehouseWipMovement::TYPE_OUT)
            ->where('reference_type', $reference->getMorphClass())
            ->where('reference_id', $reference->getKey())
            ->get(['id', 'qty']);
        if ($movements->isEmpty()) {
            return 0.0;
        }

        $reversed = WarehouseWipMovement::query()
            ->where('type', WarehouseWipMovement::TYPE_REVERSE)
            ->whereIn('reverses_movement_id', $movements->pluck('id'))
            ->sum('qty');

        return max(round((float) $movements->sum('qty') - (float) $reversed, 2), 0);
    }

    public function reverseQuantityByReference(
        Model $reference,
        float $quantity,
        int $userId,
        string $note = 'Pengurangan pemakaian Join WIP.',
    ): Collection {
        return $this->reverseMovements($reference, max(round($quantity, 2), 0), $userId, $note);
    }

    public function cleanupCanceledEntryStock(Model $reference, int $userId): bool
    {
        return DB::transaction(function () use ($reference, $userId): bool {
            $movementRollIds = WarehouseWipMovement::query()
                ->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey())
                ->whereIn('type', [
                    WarehouseWipMovement::TYPE_IN,
                    WarehouseWipMovement::TYPE_OUT,
                    WarehouseWipMovement::TYPE_ADJUSTMENT,
                ])
                ->pluck('warehouse_wip_id')
                ->merge(
                    WarehouseWip::query()
                        ->where('source', WarehouseWip::SOURCE_AUTO_SCAN)
                        ->where('auto_ref', $reference->getKey())
                        ->pluck('id'),
                )
                ->unique()
                ->values();

            $canceledRoll = false;
            foreach ($movementRollIds as $rollId) {
                $roll = WarehouseWip::query()->lockForUpdate()->find($rollId);
                if (
                    $roll === null
                    || $roll->source !== WarehouseWip::SOURCE_AUTO_SCAN
                    || (float) $roll->qty_remaining <= 0
                ) {
                    continue;
                }

                $activeEntryIds = JoinWipEntry::query()
                    ->whereNull('canceled_at')
                    ->pluck('id');
                $hasActiveUsage = WarehouseWipMovement::query()
                    ->where('warehouse_wip_id', $roll->getKey())
                    ->where('type', WarehouseWipMovement::TYPE_OUT)
                    ->where('reference_type', (new JoinWipEntry)->getMorphClass())
                    ->whereIn('reference_id', $activeEntryIds)
                    ->exists();
                if ($hasActiveUsage) {
                    continue;
                }

                $inMovements = WarehouseWipMovement::query()
                    ->where('warehouse_wip_id', $roll->getKey())
                    ->where('type', WarehouseWipMovement::TYPE_IN)
                    ->where('reference_type', $reference->getMorphClass())
                    ->where('reference_id', $reference->getKey())
                    ->whereNotExists(function ($query): void {
                        $query->selectRaw('1')
                            ->from('warehouse_wip_movements as reversals')
                            ->whereColumn('reversals.reverses_movement_id', 'warehouse_wip_movements.id')
                            ->where('reversals.type', WarehouseWipMovement::TYPE_REVERSE);
                    })
                    ->lockForUpdate()
                    ->get();

                foreach ($inMovements as $inMovement) {
                    $before = (float) $roll->qty_remaining;
                    $after = max(round($before - (float) $inMovement->qty, 2), 0);
                    $roll->setRemainingQuantity($after);
                    $roll->save();

                    WarehouseWipMovement::query()->create([
                        'warehouse_wip_id' => $roll->getKey(),
                        'type' => WarehouseWipMovement::TYPE_REVERSE,
                        'qty' => $inMovement->qty,
                        'qty_before' => $before,
                        'qty_after' => $after,
                        'reference_type' => $inMovement->reference_type,
                        'reference_id' => $inMovement->reference_id,
                        'reverses_movement_id' => $inMovement->getKey(),
                        'note' => 'Pembatalan stok otomatis dari scan Join WIP.',
                        'user_id' => $userId,
                        'created_at' => now(),
                    ]);
                }

                $roll->refresh();
                if ((float) $roll->qty_remaining === 0.0) {
                    $roll->cancel();
                    $roll->save();
                    $canceledRoll = true;
                }
            }

            return $canceledRoll;
        }, attempts: 3);
    }

    public function labelRoll(WarehouseWip $roll): string
    {
        return $roll->lot_production.' · Roll '.$roll->roll_no.' · sisa '
            .rtrim(rtrim(number_format((float) $roll->qty_remaining, 2, '.', ''), '0'), '.').' m';
    }

    /**
     * @return array{rolls: EloquentCollection<int, WarehouseWip>, pending_scans: int}
     */
    public function onScanCreated(SchWip $item, JoinFoamScan $scan, ?int $userId): array
    {
        return DB::transaction(function () use ($item, $scan, $userId): array {
            $lockedItem = SchWip::query()->lockForUpdate()->findOrFail($item->getKey());
            if ($lockedItem->isTrial()) {
                return ['rolls' => new EloquentCollection, 'pending_scans' => 0];
            }

            $lockedScan = JoinFoamScan::query()
                ->where('wip_schedule_item_id', $lockedItem->getKey())
                ->lockForUpdate()
                ->findOrFail($scan->getKey());
            if ($lockedScan->warehouse_wip_id !== null) {
                return ['rolls' => new EloquentCollection, 'pending_scans' => 0];
            }

            $pendingScans = $lockedItem->scans()
                ->whereNull('warehouse_wip_id')
                ->where(function ($query) use ($lockedScan): void {
                    $query->where('scanned_at', '<', $lockedScan->scanned_at)
                        ->orWhere(function ($query) use ($lockedScan): void {
                            $query->where('scanned_at', $lockedScan->scanned_at)
                                ->where('id', '<=', $lockedScan->getKey());
                        });
                })
                ->orderBy('scanned_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $processedQuery = $lockedItem->scans()
                ->where(function ($query) use ($lockedScan): void {
                    $query->where('scanned_at', '<', $lockedScan->scanned_at)
                        ->orWhere(function ($query) use ($lockedScan): void {
                            $query->where('scanned_at', $lockedScan->scanned_at)
                                ->where('id', '<=', $lockedScan->getKey());
                        });
                });
            $processedScans = (clone $processedQuery)->count();
            $processedMainScans = (clone $processedQuery)->where('is_alt', false)->count();
            $processedAltScans = (clone $processedQuery)->where('is_alt', true)->count();

            $plan = $this->planPendingRolls(
                $pendingScans,
                $processedScans,
                (int) $lockedItem->roll,
                $this->scansPerWipRoll(),
                $this->hasDifferentFoamQuantities($lockedItem),
                $processedMainScans,
                $processedAltScans,
                max((int) $lockedItem->roll - (int) ($lockedItem->roll_alt ?? 0), 0),
                (int) ($lockedItem->roll_alt ?? 0),
            );
            $createdRolls = new EloquentCollection;

            foreach ($plan['groups'] as $group) {
                $createdRolls->push($this->createRollFromScans($lockedItem, $group, $userId));
            }

            return [
                'rolls' => $createdRolls,
                'pending_scans' => $plan['waiting']->count(),
            ];
        }, attempts: 3);
    }

    public function onScanDeleting(JoinFoamScan $scan, int $userId): ?WarehouseWip
    {
        return DB::transaction(function () use ($scan, $userId): ?WarehouseWip {
            $item = SchWip::query()->lockForUpdate()->findOrFail($scan->wip_schedule_item_id);
            $lockedScan = JoinFoamScan::query()
                ->where('wip_schedule_item_id', $item->getKey())
                ->lockForUpdate()
                ->findOrFail($scan->getKey());
            if ($lockedScan->warehouse_wip_id === null) {
                return null;
            }

            $wip = WarehouseWip::query()->lockForUpdate()->findOrFail($lockedScan->warehouse_wip_id);
            $hasNonInboundMovement = $wip->movements()
                ->where('type', '!=', WarehouseWipMovement::TYPE_IN)
                ->exists();
            if ((float) $wip->qty_remaining < (float) $wip->qty || $hasNonInboundMovement) {
                throw ValidationException::withMessages([
                    'scan' => 'Roll WIP sudah terpakai, tidak bisa menghapus scan ini.',
                ]);
            }

            $inboundMovement = $wip->movements()
                ->where('type', WarehouseWipMovement::TYPE_IN)
                ->orderBy('id')
                ->first();
            if (! $inboundMovement) {
                throw new LogicException("Warehouse WIP {$wip->getKey()} tidak memiliki movement masuk.");
            }

            $sourceIds = $wip->sources()
                ->pluck('join_foam_scan_id')
                ->filter()
                ->all();
            if ($sourceIds !== []) {
                JoinFoamScan::query()
                    ->whereIn('id', $sourceIds)
                    ->update(['warehouse_wip_id' => null]);
            }

            $wip->sources()->update(['join_foam_scan_id' => null]);
            $lockedScan->forceFill(['warehouse_wip_id' => null])->save();

            WarehouseWipMovement::query()->create([
                'warehouse_wip_id' => $wip->getKey(),
                'type' => WarehouseWipMovement::TYPE_REVERSE,
                'qty' => $wip->qty,
                'qty_before' => $wip->qty_remaining,
                'qty_after' => 0,
                'reference_type' => $lockedScan->getMorphClass(),
                'reference_id' => $lockedScan->getKey(),
                'reverses_movement_id' => $inboundMovement->getKey(),
                'note' => 'Pembatalan roll WIP karena scan Join Foam dihapus.',
                'user_id' => $userId,
                'created_at' => now(),
            ]);

            $wip->cancel();
            $wip->save();

            return $wip;
        }, attempts: 3);
    }

    /**
     * @param Collection<int, JoinFoamScan> $pendingScans
     * @return array{groups: array<int, Collection<int, JoinFoamScan>>, waiting: Collection<int, JoinFoamScan>}
     */
    public function planPendingRolls(
        Collection $pendingScans,
        int $processedScans,
        int $targetRolls,
        int $scansPerRoll,
        bool $separateByAlt = false,
        ?int $processedMainScans = null,
        ?int $processedAltScans = null,
        ?int $targetMainRolls = null,
        ?int $targetAltRolls = null,
    ): array {
        if ($scansPerRoll < 1) {
            throw new UnexpectedValueException('WAREHOUSE_JOIN_FOAM_SCANS_PER_WIP_ROLL harus berupa integer minimal 1.');
        }

        $groups = [];
        if (! $separateByAlt) {
            $waiting = $pendingScans->values();
            while ($waiting->count() >= $scansPerRoll) {
                $groups[] = $waiting->splice(0, $scansPerRoll)->values();
            }

            if ($targetRolls > 0 && $processedScans >= $targetRolls && $waiting->isNotEmpty()) {
                $groups[] = $waiting->splice(0, $scansPerRoll)->values();
            }

            return ['groups' => $groups, 'waiting' => $waiting->values()];
        }

        $queues = ['main' => collect(), 'alt' => collect()];
        foreach ($pendingScans as $scan) {
            $key = $scan->is_alt ? 'alt' : 'main';
            $queues[$key]->push($scan);
            if ($queues[$key]->count() >= $scansPerRoll) {
                $groups[] = $queues[$key]->splice(0, $scansPerRoll)->values();
            }
        }

        $quotaReached = [
            'main' => $processedMainScans !== null && $targetMainRolls !== null
                ? $targetMainRolls > 0 && $processedMainScans >= $targetMainRolls
                : $targetRolls > 0 && $processedScans >= $targetRolls,
            'alt' => $processedAltScans !== null && $targetAltRolls !== null
                ? $targetAltRolls > 0 && $processedAltScans >= $targetAltRolls
                : $targetRolls > 0 && $processedScans >= $targetRolls,
        ];
        foreach (['main', 'alt'] as $key) {
            if ($quotaReached[$key] && $queues[$key]->isNotEmpty()) {
                $groups[] = $queues[$key]->values();
                $queues[$key] = collect();
            }
        }

        $waitingIds = collect($queues)->flatMap(fn (Collection $queue) => $queue->pluck('id'))->flip();
        $waiting = $pendingScans
            ->filter(fn (JoinFoamScan $scan): bool => $waitingIds->has($scan->getKey()))
            ->values();

        return ['groups' => $groups, 'waiting' => $waiting];
    }

    private function hasDifferentFoamQuantities(SchWip $item): bool
    {
        if ((int) $item->roll_alt <= 0 || trim((string) $item->foam_alt) === '') {
            return false;
        }

        $main = trim((string) $item->qty_foam);
        $alt = trim((string) $item->qty_foam_alt);
        if ($alt === '') {
            return false;
        }
        if (is_numeric($main) && is_numeric($alt)) {
            return (float) $main !== (float) $alt;
        }

        return mb_strtolower($main) !== mb_strtolower($alt);
    }

    private function createRollFromScans(SchWip $item, Collection $scans, ?int $userId): WarehouseWip
    {
        $wipCode = trim((string) $item->wip_code);
        if ($wipCode === '') {
            throw ValidationException::withMessages([
                'wip_code' => 'WIP Code wajib tersedia untuk membentuk stok Warehouse WIP.',
            ]);
        }

        /** @var JoinFoamScan $completionScan */
        $completionScan = $scans->last();
        $quantity = round((float) $scans->sum(fn (JoinFoamScan $scan): float => (float) $scan->aktual), 2);
        if ($quantity <= 0) {
            throw ValidationException::withMessages([
                'actual' => 'Total aktual scan harus lebih besar dari 0 m untuk membentuk roll WIP.',
            ]);
        }

        $timezone = (string) config('warehouse.lot_production_timezone', 'Asia/Jakarta');
        $dateFormat = (string) config('warehouse.lot_production_date_format', 'dmY');
        if ($dateFormat === '') {
            throw new UnexpectedValueException('WAREHOUSE_LOT_PRODUCTION_DATE_FORMAT tidak boleh kosong.');
        }

        $wip = WarehouseWip::query()->create([
            'wip_code' => $wipCode,
            'sch_wip_id' => $item->getKey(),
            'schwip_id' => $item->schwip_id,
            'wip_type' => SchWip::TYPE_REGULAR,
            'roll_no' => ((int) $item->warehouseWips()->max('roll_no')) + 1,
            'qty' => $quantity,
            'qty_remaining' => $quantity,
            'lot_production' => $completionScan->scanned_at->copy()->timezone($timezone)->format($dateFormat),
            'produced_at' => $completionScan->scanned_at,
            'created_by' => $userId,
        ]);

        foreach ($scans as $sourceScan) {
            WarehouseWipSource::query()->create([
                'warehouse_wip_id' => $wip->getKey(),
                'join_foam_scan_id' => $sourceScan->getKey(),
                'join_foam_scan_id_snapshot' => $sourceScan->getKey(),
            ]);
            $sourceScan->forceFill(['warehouse_wip_id' => $wip->getKey()])->save();
        }

        WarehouseWipMovement::query()->create([
            'warehouse_wip_id' => $wip->getKey(),
            'type' => WarehouseWipMovement::TYPE_IN,
            'qty' => $quantity,
            'qty_before' => 0,
            'qty_after' => $quantity,
            'reference_type' => $completionScan->getMorphClass(),
            'reference_id' => $completionScan->getKey(),
            'note' => 'Terbentuk dari '.$scans->count().' scan Join Foam.',
            'user_id' => $userId,
            'created_at' => $completionScan->scanned_at,
        ]);

        return $wip;
    }

    public function scansPerWipRoll(): int
    {
        $value = filter_var(config('warehouse.join_foam_scans_per_wip_roll'), FILTER_VALIDATE_INT);
        if ($value === false || $value < 1) {
            throw new UnexpectedValueException('WAREHOUSE_JOIN_FOAM_SCANS_PER_WIP_ROLL harus berupa integer minimal 1.');
        }

        return $value;
    }

    private function validatedUsageQuantity(float $quantity): float
    {
        if (! is_finite($quantity) || $quantity <= 0) {
            throw ValidationException::withMessages([
                'actual_meter' => 'Actual pemakaian harus lebih besar dari 0 m.',
            ]);
        }

        $rounded = round($quantity, 2);
        if (abs($quantity - $rounded) > 0.000001) {
            throw ValidationException::withMessages([
                'actual_meter' => 'Meter aktual maksimal 2 angka desimal.',
            ]);
        }

        return $rounded;
    }

    private function reverseMovements(
        Model $reference,
        ?float $quantity,
        int $userId,
        string $note,
    ): Collection {
        return DB::transaction(function () use ($reference, $quantity, $userId, $note): Collection {
            $movements = WarehouseWipMovement::query()
                ->where('type', WarehouseWipMovement::TYPE_OUT)
                ->where('reference_type', $reference->getMorphClass())
                ->where('reference_id', $reference->getKey())
                ->when($quantity !== null, fn ($query) => $query->orderByDesc('id'), fn ($query) => $query->orderBy('id'))
                ->lockForUpdate()
                ->get();
            if ($movements->isEmpty() || $quantity === 0.0) {
                return collect();
            }

            $reversalsByMovement = WarehouseWipMovement::query()
                ->where('type', WarehouseWipMovement::TYPE_REVERSE)
                ->whereIn('reverses_movement_id', $movements->pluck('id'))
                ->get(['reverses_movement_id', 'qty'])
                ->groupBy('reverses_movement_id');
            $remaining = $quantity;
            $reversals = collect();

            foreach ($movements as $movement) {
                if ($remaining !== null && $remaining <= 0) {
                    break;
                }

                $alreadyReversed = (float) ($reversalsByMovement->get($movement->getKey()) ?? collect())->sum('qty');
                $availableToReverse = max(round((float) $movement->qty - $alreadyReversed, 2), 0);
                $reversedQuantity = $remaining === null
                    ? $availableToReverse
                    : min($availableToReverse, $remaining);
                if ($reversedQuantity <= 0) {
                    continue;
                }

                $roll = WarehouseWip::query()->lockForUpdate()->findOrFail($movement->warehouse_wip_id);
                $before = (float) $roll->qty_remaining;
                $after = round($before + $reversedQuantity, 2);
                if ($after > (float) $roll->qty) {
                    throw ValidationException::withMessages([
                        'entry' => 'Stok WIP tidak dapat dikembalikan karena melebihi qty awal roll.',
                    ]);
                }

                $roll->setRemainingQuantity($after);
                $roll->save();
                $reversals->push(WarehouseWipMovement::query()->create([
                    'warehouse_wip_id' => $roll->getKey(),
                    'type' => WarehouseWipMovement::TYPE_REVERSE,
                    'qty' => $reversedQuantity,
                    'qty_before' => $before,
                    'qty_after' => $after,
                    'reference_type' => $movement->reference_type,
                    'reference_id' => $movement->reference_id,
                    'reverses_movement_id' => $movement->getKey(),
                    'note' => $note,
                    'user_id' => $userId,
                    'created_at' => now(),
                ]));

                if ($remaining !== null) {
                    $remaining = round($remaining - $reversedQuantity, 2);
                }
            }

            if ($remaining !== null && $remaining > 0) {
                throw ValidationException::withMessages([
                    'entry' => 'Jumlah stok yang akan dikembalikan melebihi pemakaian yang masih aktif.',
                ]);
            }

            return $reversals;
        }, attempts: 3);
    }
}
