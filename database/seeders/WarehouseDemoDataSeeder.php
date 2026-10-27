<?php

namespace Database\Seeders;

use App\Models\FabricReceiving;
use App\Models\FoamReceiving;
use App\Models\ItemMaster;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Models\ScrimReceiving;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Models\WarehouseFoam;
use App\Models\WarehouseFoamMovement;
use App\Models\WarehouseScrim;
use App\Models\WarehouseScrimMovement;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipMovement;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WarehouseDemoDataSeeder extends Seeder
{
    private const RECORDS_PER_TYPE = 20;

    private const EXHAUSTED_RECORDS = 4;

    public function run(): void
    {
        $itemMasters = ItemMaster::query()->orderBy('id_barang')->get();
        $foamItems = $this->itemMastersFor(
            $itemMasters,
            fn (ItemMaster $item): bool => filled($item->foam_code)
                && filled($item->foam)
                && is_numeric($item->foam_width)
                && (float) $item->foam_width > 0,
            'foam (foam_code, foam, dan foam_width)',
        );
        $scrimItems = $this->itemMastersFor(
            $itemMasters,
            fn (ItemMaster $item): bool => filled($item->scrim_code)
                && filled($item->backing)
                && is_numeric($item->scrim_width)
                && (float) $item->scrim_width > 0,
            'scrim (scrim_code, backing, dan scrim_width)',
        );
        $fabricItems = $this->itemMastersFor(
            $itemMasters,
            fn (ItemMaster $item): bool => filled($item->fabric_code)
                && filled($item->fabric)
                && filled($item->color),
            'fabric (fabric_code, fabric, dan color)',
        );
        $wipItems = $this->itemMastersFor(
            $itemMasters,
            fn (ItemMaster $item): bool => filled($item->wip_code),
            'WIP (wip_code)',
        )->unique(fn (ItemMaster $item): string => mb_strtolower(trim($item->wip_code)))->values();

        DB::transaction(function () use ($foamItems, $scrimItems, $fabricItems, $wipItems): void {
            $this->seedFoam($foamItems);
            $this->seedScrim($scrimItems);
            $this->seedFabric($fabricItems);
            $this->seedWip($wipItems);
        });

        $this->command?->info(
            'Data dummy warehouse berhasil dibuat: 20 receiving foam, 20 receiving scrim, '
            .'20 receiving fabric, dan 20 stok WIP.',
        );
    }

    private function itemMastersFor(Collection $items, callable $filter, string $description): Collection
    {
        $matches = $items->filter($filter)->values();

        if ($matches->isEmpty()) {
            throw new RuntimeException(
                "Tidak ada Item Master dengan data {$description}. Lengkapi Item Master sebelum menjalankan seeder.",
            );
        }

        return $matches;
    }

    private function seedFoam(Collection $items): void
    {
        for ($number = 1; $number <= self::RECORDS_PER_TYPE; $number++) {
            $receivedAt = now()->subDays(self::RECORDS_PER_TYPE - $number);
            /** @var ItemMaster $item */
            $item = $items->get(($number - 1) % $items->count());
            $quantity = 20 + ($number % 8);
            $rollNumber = sprintf('DEMO-FOAM-%03d', $number);
            $lotLooper = sprintf('DEMO-LOOPER-%03d', $number);
            $lotFoaming = sprintf('DEMO-FOAM-LOT-%03d', $number);
            $size = (string) $item->foam_width;
            $barcode = implode('|', [
                'DEMO',
                $lotLooper,
                trim($item->foam_code),
                (string) $quantity,
                $rollNumber,
                $size,
                'DEMO',
                $lotFoaming,
            ]);

            $receiving = FoamReceiving::query()->firstOrCreate(
                ['barcode_raw' => $barcode],
                [
                    'foam_code' => trim($item->foam_code),
                    'lot_looper' => $lotLooper,
                    'type_foam' => $item->foam,
                    'roll' => 1,
                    'qty_foam' => $quantity,
                    'size_foam' => $size,
                    'lot_foaming' => $lotFoaming,
                    'receiving_date' => $receivedAt->toDateString(),
                    'received_at' => $receivedAt,
                    'created_at' => $receivedAt,
                    'updated_at' => $receivedAt,
                ],
            );

            $remaining = $this->remainingQuantity($number, $quantity);
            $warehouseFoam = WarehouseFoam::query()->firstOrCreate(
                ['foam_receiving_id' => $receiving->getKey()],
                [
                    'foam_code' => $receiving->foam_code,
                    'lot_looper' => $receiving->lot_looper,
                    'lot_foaming' => $receiving->lot_foaming,
                    'type_foam' => $receiving->type_foam,
                    'size_foam' => $receiving->size_foam,
                    'qty' => $receiving->qty_foam,
                    'qty_remaining' => $remaining,
                    'location' => sprintf('FOAM-%02d', 1 + intdiv($number - 1, 5)),
                    'received_at' => $receiving->received_at,
                    'created_by' => $receiving->received_by,
                ],
            );

            if ($warehouseFoam->wasRecentlyCreated) {
                $this->recordFoamMovement($warehouseFoam, 'in', $quantity, 0, $quantity, 'Penerimaan data dummy.');
                $this->recordFoamMovement(
                    $warehouseFoam,
                    'out',
                    $quantity - $remaining,
                    $quantity,
                    $remaining,
                    'Pemakaian contoh untuk data dummy.',
                );
            }
        }
    }

    private function seedScrim(Collection $items): void
    {
        for ($number = 1; $number <= self::RECORDS_PER_TYPE; $number++) {
            $receivedAt = now()->subDays(self::RECORDS_PER_TYPE - $number);
            $rollNumber = sprintf('DEMO-ROLL-%03d', $number);
            $quantity = 100 + ($number * 5);
            /** @var ItemMaster $item */
            $item = $items->get(($number - 1) % $items->count());

            $receiving = ScrimReceiving::query()->firstOrCreate(
                ['roll_no' => $rollNumber],
                [
                    'scrim_code' => trim($item->scrim_code),
                    'scrim_type' => trim($item->backing),
                    'scrim_width' => $item->scrim_width,
                    'lot_production' => sprintf('DEMO-LOT-%03d', $number),
                    'qty' => $quantity,
                    'created_at' => $receivedAt,
                    'updated_at' => $receivedAt,
                ],
            );

            $remaining = $this->remainingQuantity($number, $quantity);
            $warehouseScrim = WarehouseScrim::query()->firstOrCreate(
                ['scrim_receiving_id' => $receiving->getKey()],
                [
                    'scrim_code' => $receiving->scrim_code,
                    'scrim_type' => $receiving->scrim_type,
                    'scrim_width' => $receiving->scrim_width,
                    'lot_production' => $receiving->lot_production,
                    'roll_no' => $receiving->roll_no,
                    'qty' => $receiving->qty,
                    'qty_remaining' => $remaining,
                    'location' => sprintf('SCRIM-%02d', 1 + intdiv($number - 1, 5)),
                    'received_at' => $receiving->created_at,
                    'created_by' => $receiving->created_by,
                ],
            );

            if ($warehouseScrim->wasRecentlyCreated) {
                $this->recordScrimMovement($warehouseScrim, 'in', $quantity, 0, $quantity, 'Penerimaan data dummy.');
                $this->recordScrimMovement(
                    $warehouseScrim,
                    'out',
                    $quantity - $remaining,
                    $quantity,
                    $remaining,
                    'Pemakaian contoh untuk data dummy.',
                );
            }
        }
    }

    private function seedFabric(Collection $items): void
    {
        for ($number = 1; $number <= self::RECORDS_PER_TYPE; $number++) {
            $receivedAt = now()->subDays(self::RECORDS_PER_TYPE - $number);
            $rollNumber = sprintf('DEMO-ROLL-%03d', $number);
            $quantity = 80 + ($number * 3);
            /** @var ItemMaster $item */
            $item = $items->get(($number - 1) % $items->count());

            $receiving = FabricReceiving::query()->firstOrCreate(
                ['roll_no' => $rollNumber],
                [
                    'fabric_code' => trim($item->fabric_code),
                    'fabric' => $item->fabric,
                    'color' => $item->color,
                    'lot_production' => sprintf('DEMO-LOT-%03d', $number),
                    'qty' => $quantity,
                    'created_at' => $receivedAt,
                    'updated_at' => $receivedAt,
                ],
            );

            $remaining = $this->remainingQuantity($number, $quantity);
            $warehouseFabric = WarehouseFabric::query()->firstOrCreate(
                ['fabric_receiving_id' => $receiving->getKey()],
                [
                    'fabric_code' => $receiving->fabric_code,
                    'fabric' => $receiving->fabric,
                    'color' => $receiving->color,
                    'lot_production' => $receiving->lot_production,
                    'roll_no' => $receiving->roll_no,
                    'qty' => $receiving->qty,
                    'qty_remaining' => $remaining,
                    'location' => sprintf('FABRIC-%02d', 1 + intdiv($number - 1, 5)),
                    'received_at' => $receiving->created_at,
                    'created_by' => $receiving->created_by,
                ],
            );

            if ($warehouseFabric->wasRecentlyCreated) {
                $this->recordFabricMovement($warehouseFabric, 'in', $quantity, 0, $quantity, 'Penerimaan data dummy.');
                $this->recordFabricMovement(
                    $warehouseFabric,
                    'out',
                    $quantity - $remaining,
                    $quantity,
                    $remaining,
                    'Pemakaian contoh untuk data dummy.',
                );
            }
        }
    }

    private function seedWip(Collection $items): void
    {
        $header = SchWipHeader::query()
            ->where('shift', 'DATA DUMMY')
            ->orderBy('schedule_date')
            ->first();

        if (! $header) {
            $header = SchWipHeader::query()->create([
                'schedule_date' => now()->toDateString(),
                'shift' => 'DATA DUMMY',
                'revisi' => 0,
            ]);
        }

        if ($header->archived_at === null) {
            $header->forceFill(['archived_at' => now()])->save();
        }

        for ($number = 1; $number <= self::RECORDS_PER_TYPE; $number++) {
            /** @var ItemMaster $item */
            $item = $items->get(($number - 1) % $items->count());
            $wipCode = trim($item->wip_code);
            $quantity = 60 + ($number * 4);
            $producedAt = Carbon::parse($header->schedule_date)->addHours(7 + ($number % 8));

            $scheduleItem = SchWip::query()->firstOrCreate(
                [
                    'schwip_id' => $header->getKey(),
                    'wip_code' => $wipCode,
                ],
                [
                    'wip_type' => SchWip::TYPE_REGULAR,
                    'no_setting' => $item->id_setting,
                    'roll' => 20,
                    'meter' => $quantity,
                    'foam_code' => $item->foam_code,
                    'foam_alt' => $item->foam_alt,
                    'type_foam' => $item->foam,
                    'width' => $item->foam_width,
                    'scrim' => $item->backing,
                    'scrim_code' => $item->scrim_code,
                    'scrim_width' => $item->scrim_width,
                    'wip_ft' => $item->ft,
                ],
            );

            $remaining = $this->remainingQuantity($number, $quantity);
            $warehouseWip = WarehouseWip::query()->firstOrCreate(
                [
                    'sch_wip_id' => $scheduleItem->getKey(),
                    'roll_no' => 1 + intdiv($number - 1, $items->count()),
                ],
                [
                    'wip_code' => $scheduleItem->wip_code,
                    'schwip_id' => $header->getKey(),
                    'wip_type' => $scheduleItem->wip_type,
                    'qty' => $quantity,
                    'qty_remaining' => $remaining,
                    'lot_production' => sprintf('DEMO-LOT-%03d', $number),
                    'location' => sprintf('WIP-%02d', 1 + intdiv($number - 1, 5)),
                    'produced_at' => $producedAt,
                    'created_at' => $producedAt,
                    'updated_at' => $producedAt,
                ],
            );

            if ($warehouseWip->wasRecentlyCreated) {
                $this->recordWipMovement($warehouseWip, 'in', $quantity, 0, $quantity, 'Produksi contoh data dummy.');
                $this->recordWipMovement(
                    $warehouseWip,
                    'out',
                    $quantity - $remaining,
                    $quantity,
                    $remaining,
                    'Pemakaian contoh untuk data dummy.',
                );
            }
        }
    }

    private function remainingQuantity(int $number, int $quantity): int
    {
        return $number > self::RECORDS_PER_TYPE - self::EXHAUSTED_RECORDS
            ? 0
            : $quantity - (5 + ($number % 10));
    }

    private function recordFoamMovement(
        WarehouseFoam $foam,
        string $type,
        int $quantity,
        int $before,
        int $after,
        string $note,
    ): void {
        if ($quantity === 0) {
            return;
        }

        WarehouseFoamMovement::query()->create([
            'warehouse_foam_id' => $foam->getKey(),
            'type' => $type,
            'qty' => $quantity,
            'qty_before' => $before,
            'qty_after' => $after,
            'note' => $note,
            'created_at' => $type === 'in' ? $foam->received_at : now(),
        ]);
    }

    private function recordScrimMovement(
        WarehouseScrim $scrim,
        string $type,
        int $quantity,
        int $before,
        int $after,
        string $note,
    ): void {
        if ($quantity === 0) {
            return;
        }

        WarehouseScrimMovement::query()->create([
            'warehouse_scrim_id' => $scrim->getKey(),
            'type' => $type,
            'qty' => $quantity,
            'qty_before' => $before,
            'qty_after' => $after,
            'note' => $note,
            'created_at' => $type === 'in' ? $scrim->received_at : now(),
        ]);
    }

    private function recordFabricMovement(
        WarehouseFabric $fabric,
        string $type,
        int $quantity,
        int $before,
        int $after,
        string $note,
    ): void {
        if ($quantity === 0) {
            return;
        }

        WarehouseFabricMovement::query()->create([
            'warehouse_fabric_id' => $fabric->getKey(),
            'type' => $type,
            'qty' => $quantity,
            'qty_before' => $before,
            'qty_after' => $after,
            'note' => $note,
            'created_at' => $type === 'in' ? $fabric->received_at : now(),
        ]);
    }

    private function recordWipMovement(
        WarehouseWip $wip,
        string $type,
        int $quantity,
        int $before,
        int $after,
        string $note,
    ): void {
        if ($quantity === 0) {
            return;
        }

        WarehouseWipMovement::query()->create([
            'warehouse_wip_id' => $wip->getKey(),
            'type' => $type,
            'qty' => $quantity,
            'qty_before' => $before,
            'qty_after' => $after,
            'note' => $note,
            'created_at' => $type === 'in' ? $wip->produced_at : now(),
        ]);
    }
}
