<?php

namespace App\Services;

use App\Models\FinishGoodMovement;
use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\WarehouseFinishGood;
use App\Support\JoinFabricScanType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinishGoodService
{
    public function receiveFromJoinFabric(JoinFabricScan $scan): ?WarehouseFinishGood
    {
        return DB::transaction(function () use ($scan): ?WarehouseFinishGood {
            $scan = JoinFabricScan::query()->lockForUpdate()->findOrFail($scan->getKey());
            if ($scan->remark === 'repair' || $scan->scan_type === JoinFabricScanType::REPAIR) {
                return null;
            }
            $existing = WarehouseFinishGood::withTrashed()
                ->where('join_fabric_id', $scan->getKey())
                ->first();

            if ($existing) {
                return $existing;
            }
            if ($scan->canceled_at !== null) {
                return null;
            }

            $scheduleProduct = $scan->scheduleProduct()->first();
            $sourceScan = $scan->repairSource()->first();
            $snapshot = $scan->product_snapshot
                ?? $sourceScan?->product_snapshot
                ?? [];
            $scheduleProduct ??= $sourceScan?->scheduleProduct()->first();
            $header = $scan->repairHeader()->first()
                ?? $scheduleProduct?->header()->first();
            if (! $header instanceof SchProdHeader) {
                throw ValidationException::withMessages([
                    'scan' => 'Finish Good tidak dibuat: header schedule sumber Join Fabric tidak ditemukan.',
                ]);
            }

            $productionDate = $header->schedule_date;
            $qty = round((float) $scan->qty_fabric, 2);
            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    'scan' => 'Finish Good tidak dibuat karena kuantitas Join Fabric harus lebih besar dari nol.',
                ]);
            }

            $sourceType = ($snapshot['production_type'] ?? $scheduleProduct?->production_type) === 'trial'
                ? 'trial'
                : 'regular';
            $sequence = $this->nextSequence($productionDate->toDateString());
            $finishGood = WarehouseFinishGood::query()->create([
                'fg_code' => sprintf('FG-%s-%04d', $productionDate->format('ymd'), $sequence),
                'join_fabric_id' => $scan->getKey(),
                'sch_prod_id' => $scan->sch_prod_id ?? $sourceScan?->sch_prod_id,
                'prod_id' => $header->prod_id,
                'no_id' => $scan->id_barang ?: ($snapshot['id_barang'] ?? $scheduleProduct?->id_barang),
                'no_setting' => $this->snapshotValue($snapshot, 'no_setting', $scheduleProduct),
                'product_uid' => $scan->product_uid,
                'wip_code' => $this->snapshotValue($snapshot, 'wip_code', $scheduleProduct),
                'customer' => $this->snapshotValue($snapshot, 'customer', $scheduleProduct),
                'fabric' => $this->snapshotValue($snapshot, 'fabric', $scheduleProduct),
                'color' => $this->snapshotValue($snapshot, 'color', $scheduleProduct),
                'ft' => $this->snapshotValue($snapshot, 'ft', $scheduleProduct),
                'foam_code' => $this->snapshotValue($snapshot, 'foam_code', $scheduleProduct),
                'size_foam' => $this->snapshotValue($snapshot, 'size_foam', $scheduleProduct),
                'tricot' => $this->snapshotValue($snapshot, 'tricot', $scheduleProduct),
                'lot_fabric' => $scan->lot_fabric,
                'lot_foaming' => null,
                'source_type' => $sourceType,
                'production_date' => $productionDate->toDateString(),
                'shift' => $header->shift,
                'produced_by' => $scan->user_id,
                'qty_initial' => $qty,
                'qty_remaining' => $qty,
                'quality_status' => $scan->scan_type === 'repair'
                    ? WarehouseFinishGood::QUALITY_REPAIR
                    : WarehouseFinishGood::QUALITY_OK,
            ]);

            $this->recordMovement(
                $finishGood,
                FinishGoodMovement::TYPE_RECEIPT,
                $qty,
                0,
                $qty,
                (int) $scan->user_id,
                'Penerimaan otomatis dari Join Fabric.',
            );

            return $finishGood;
        });
    }

    public function cancelFromJoinFabric(JoinFabricScan $scan, int $userId): void
    {
        $finishGood = WarehouseFinishGood::withTrashed()
            ->where('join_fabric_id', $scan->getKey())
            ->lockForUpdate()
            ->first();
        if (! $finishGood || $finishGood->trashed()) {
            return;
        }

        if ($finishGood->movements()
            ->whereNull('voided_at')
            ->whereNotIn('type', [
                FinishGoodMovement::TYPE_RECEIPT,
                FinishGoodMovement::TYPE_VOID,
                FinishGoodMovement::TYPE_RESTORATION,
            ])
            ->exists()) {
            throw ValidationException::withMessages([
                'scan' => "Join Fabric tidak dapat dibatalkan: {$finishGood->fg_code} memiliki movement stok yang tidak dapat dibatalkan.",
            ]);
        }

        $before = (float) $finishGood->qty_remaining;
        $finishGood->qty_remaining = 0;
        $finishGood->save();
        $this->recordMovement(
            $finishGood,
            FinishGoodMovement::TYPE_VOID,
            -$before,
            $before,
            0,
            $userId,
            'Void otomatis karena scan Join Fabric dibatalkan.',
        );
        $finishGood->delete();
    }

    public function changeQuality(
        WarehouseFinishGood $finishGood,
        string $quality,
        ?string $notes,
        int $userId,
    ): WarehouseFinishGood {
        return DB::transaction(function () use ($finishGood, $quality, $notes, $userId): WarehouseFinishGood {
            $finishGood = WarehouseFinishGood::query()->lockForUpdate()->findOrFail($finishGood->getKey());
            if (! in_array($quality, ['ok', 'hold', 'repair', 'ng'], true)) {
                throw ValidationException::withMessages(['quality_status' => 'Kualitas Finish Good tidak valid.']);
            }

            $previous = $finishGood->quality_status;
            $finishGood->quality_status = $quality;
            $finishGood->save();
            $description = "Kualitas {$previous} menjadi {$quality}.";
            if (filled($notes)) {
                $description .= ' '.$notes;
            }
            $qty = (float) $finishGood->qty_remaining;
            $this->recordMovement(
                $finishGood,
                FinishGoodMovement::TYPE_QUALITY_CHANGE,
                0,
                $qty,
                $qty,
                $userId,
                $description,
            );

            return $finishGood;
        });
    }

    /**
     * @param  array<int, array{finish_good_id: int, qty: float}>  $rolls
     * @return array{roll_count: int, total_qty: float}
     */
    public function ship(
        array $rolls,
        string $referenceNo,
        string $customer,
        string $shipmentDate,
        int $userId,
    ): array {
        if ($rolls === [] || count(array_unique(array_column($rolls, 'finish_good_id'))) !== count($rolls)) {
            throw ValidationException::withMessages([
                'rolls' => 'Daftar kirim harus berisi roll yang unik dan tidak boleh kosong.',
            ]);
        }

        return DB::transaction(function () use ($rolls, $referenceNo, $customer, $shipmentDate, $userId): array {
            $total = 0.0;
            foreach ($rolls as $item) {
                $finishGood = WarehouseFinishGood::query()
                    ->lockForUpdate()
                    ->findOrFail($item['finish_good_id']);
                $qty = round((float) $item['qty'], 2);
                $before = (float) $finishGood->qty_remaining;
                if ($finishGood->quality_status !== WarehouseFinishGood::QUALITY_OK) {
                    throw ValidationException::withMessages([
                        'rolls' => "{$finishGood->fg_code} tidak dapat dikirim karena kualitasnya ".strtoupper($finishGood->quality_status).'.',
                    ]);
                }
                if ($qty <= 0 || $qty > $before) {
                    throw ValidationException::withMessages([
                        'rolls' => "Qty kirim {$finishGood->fg_code} harus lebih dari nol dan tidak boleh melebihi sisa {$before} meter.",
                    ]);
                }

                $after = round($before - $qty, 2);
                $finishGood->qty_remaining = $after;
                $finishGood->save();
                $this->recordMovement(
                    $finishGood,
                    FinishGoodMovement::TYPE_SHIPMENT,
                    -$qty,
                    $before,
                    $after,
                    $userId,
                    "Pengiriman DO {$referenceNo}.",
                    $referenceNo,
                    $customer,
                    $shipmentDate.' '.now()->format('H:i:s'),
                );
                $total += $qty;
            }

            return ['roll_count' => count($rolls), 'total_qty' => round($total, 2)];
        });
    }

    public function correctQuantity(WarehouseFinishGood $finishGood, float $countedQuantity, string $reason, int $userId): WarehouseFinishGood
    {
        return DB::transaction(function () use ($finishGood, $countedQuantity, $reason, $userId): WarehouseFinishGood {
            $finishGood = WarehouseFinishGood::query()->lockForUpdate()->findOrFail($finishGood->getKey());
            $before = (float) $finishGood->qty_remaining;
            $after = round($countedQuantity, 2);
            $difference = round($after - $before, 2);
            if ($after < 0 || $after > (float) $finishGood->qty_initial || $difference === 0.0) {
                throw ValidationException::withMessages([
                    'qty_counted' => $difference === 0.0
                        ? 'Jumlah fisik sama dengan saldo saat ini; tidak ada koreksi yang perlu dicatat.'
                        : 'Jumlah fisik harus berada di antara nol dan qty awal Finish Good.',
                ]);
            }

            $finishGood->qty_remaining = $after;
            $finishGood->save();
            $this->recordMovement(
                $finishGood,
                FinishGoodMovement::TYPE_ADJUSTMENT,
                $difference,
                $before,
                $after,
                $userId,
                $reason,
            );

            return $finishGood;
        });
    }

    private function nextSequence(string $productionDate): int
    {
        DB::table('warehouse_finish_good_counters')->insertOrIgnore([
            'production_date' => $productionDate,
            'last_sequence' => 0,
        ]);
        $counter = DB::table('warehouse_finish_good_counters')
            ->where('production_date', $productionDate)
            ->lockForUpdate()
            ->first();
        $sequence = (int) $counter->last_sequence + 1;
        DB::table('warehouse_finish_good_counters')
            ->where('production_date', $productionDate)
            ->update(['last_sequence' => $sequence]);

        return $sequence;
    }

    private function snapshotValue(array $snapshot, string $key, ?SchProd $product): mixed
    {
        return array_key_exists($key, $snapshot)
            ? $snapshot[$key]
            : $product?->{$key};
    }

    private function recordMovement(
        WarehouseFinishGood $finishGood,
        string $type,
        float $qty,
        float $before,
        float $after,
        int $userId,
        string $notes,
        ?string $referenceNo = null,
        ?string $customer = null,
        ?string $createdAt = null,
    ): FinishGoodMovement {
        return FinishGoodMovement::query()->create([
            'finish_good_id' => $finishGood->getKey(),
            'type' => $type,
            'qty' => number_format($qty, 2, '.', ''),
            'qty_before' => number_format($before, 2, '.', ''),
            'qty_after' => number_format($after, 2, '.', ''),
            'reference_no' => $referenceNo,
            'customer' => $customer,
            'user_id' => $userId ?: null,
            'notes' => $notes,
            'created_at' => $createdAt ?? now(),
        ]);
    }
}
