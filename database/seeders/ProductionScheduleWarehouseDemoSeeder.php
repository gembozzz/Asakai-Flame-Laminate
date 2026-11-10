<?php

namespace Database\Seeders;

use App\Models\FabricReceiving;
use App\Models\FoamReceiving;
use App\Models\ItemMaster;
use App\Models\JoinFoamScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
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
use App\Models\WarehouseWipSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductionScheduleWarehouseDemoSeeder extends Seeder
{
    private const SCHEDULE_DATE = '2026-10-25';

    private const SCHEDULE_SHIFT = 'shift 1';

    public function run(): void
    {
        $header = $this->scheduleHeader();
        $products = $header->products()->get();

        if ($products->isEmpty()) {
            throw new RuntimeException('Schedule Production 25 Oktober 2026 Shift 1 tidak memiliki item produk.');
        }

        $itemMasters = ItemMaster::query()
            ->whereIn('id_barang', $products->pluck('id_barang')->filter()->unique())
            ->get()
            ->keyBy('id_barang');

        $materials = $this->materialsFrom($products, $itemMasters);

        DB::transaction(function () use ($header, $products, $materials): void {
            $this->clearDemoMaterialData();
            $this->seedFabric($header, $materials['fabric']);
            $this->seedFoam($header, $materials['foam']);
            $this->seedScrim($header, $materials['scrim']);
            $this->seedWip($header, $products);
        });

        app(WarehouseWipMaterialsDemoSeeder::class)->run();

        $wipProducts = $this->uniqueWipProducts($products);
        $receivingRolls = $materials['fabric']->sum('roll_count')
            + $materials['foam']->sum('roll_count')
            + $materials['scrim']->sum('roll_count');
        $receivingMeters = $materials['fabric']->sum(fn (array $material): float => $material['qty_per_roll'] * $material['roll_count'])
            + $materials['foam']->sum(fn (array $material): float => $material['qty_per_roll'] * $material['roll_count'])
            + $materials['scrim']->sum(fn (array $material): float => $material['qty_per_roll'] * $material['roll_count']);

        $this->command?->info(sprintf(
            'Dummy receiving schedule %s Shift 1 dibuat: %d material roll, %.2f m total berdasarkan qty_roll Item Master; %d WIP roll, %.2f m schedule.',
            Carbon::parse(self::SCHEDULE_DATE)->format('d-m-Y'),
            $receivingRolls,
            $receivingMeters,
            $wipProducts->sum(fn (SchProd $product): int => (int) $product->roll),
            $wipProducts->sum(fn (SchProd $product): float => (float) $product->meter),
        ));
    }

    private function scheduleHeader(): SchProdHeader
    {
        $header = SchProdHeader::query()
            ->whereDate('schedule_date', self::SCHEDULE_DATE)
            ->whereRaw('LOWER(TRIM(shift)) = ?', [self::SCHEDULE_SHIFT])
            ->orderByDesc('revisi')
            ->first();

        if (! $header) {
            throw new RuntimeException('Schedule Production 25 Oktober 2026 Shift 1 tidak ditemukan.');
        }

        return $header;
    }

    /**
     * @return array{fabric: Collection, foam: Collection, scrim: Collection}
     */
    private function materialsFrom(Collection $products, Collection $itemMasters): array
    {
        $materials = [
            'fabric' => collect(),
            'foam' => collect(),
            'scrim' => collect(),
        ];

        foreach ($this->uniqueWipProducts($products) as $product) {
            $itemMaster = $itemMasters->get($product->id_barang);

            if (! $itemMaster) {
                throw new RuntimeException("Item Master {$product->id_barang} tidak ditemukan.");
            }

            $this->assertMatchesItemMaster($product, $itemMaster);
            $rollCount = (int) $product->roll;
            $qtyPerRoll = (float) $itemMaster->qty_roll;

            if ($rollCount < 1 || $qtyPerRoll <= 0) {
                throw new RuntimeException(
                    "Item {$product->wip_code} harus memiliki jumlah roll dan qty_roll Item Master lebih dari nol.",
                );
            }

            $identity = trim((string) $product->id_barang).'|'.trim((string) $product->wip_code);

            if (filled($itemMaster->fabric_code) && filled($itemMaster->fabric) && filled($itemMaster->color)) {
                $materials['fabric']->push([
                    'code' => trim($itemMaster->fabric_code),
                    'fabric' => trim($itemMaster->fabric),
                    'color' => trim($itemMaster->color),
                    'qty_per_roll' => $qtyPerRoll,
                    'roll_count' => $rollCount,
                    'identity' => $identity,
                ]);
            }

            if (filled($itemMaster->foam_code) && filled($itemMaster->foam) && (float) $itemMaster->foam_width > 0) {
                $materials['foam']->push([
                    'code' => trim($itemMaster->foam_code),
                    'type' => trim($itemMaster->foam),
                    'size' => (string) $itemMaster->foam_width,
                    'qty_per_roll' => $qtyPerRoll,
                    'roll_count' => $rollCount,
                    'identity' => $identity,
                ]);
            }

            if (filled($itemMaster->scrim_code) && filled($itemMaster->backing)) {
                if (! is_numeric($itemMaster->scrim_width) || (float) $itemMaster->scrim_width <= 0) {
                    throw new RuntimeException(
                        "Item Master {$product->id_barang} belum memiliki lebar scrim yang valid.",
                    );
                }

                $materials['scrim']->push([
                    'code' => trim($itemMaster->scrim_code),
                    'type' => trim($itemMaster->backing),
                    'width' => (float) $itemMaster->scrim_width,
                    'qty_per_roll' => $qtyPerRoll,
                    'roll_count' => $rollCount,
                    'identity' => $identity,
                ]);
            }
        }

        foreach ($materials as $type => $items) {
            if ($items->isEmpty()) {
                throw new RuntimeException("Schedule Production tidak memiliki material {$type} yang lengkap.");
            }
        }

        return $materials;
    }

    private function assertMatchesItemMaster(SchProd $product, ItemMaster $itemMaster): void
    {
        $fields = [
            'fabric_code' => [$product->fabric_code, $itemMaster->fabric_code],
            'fabric' => [$product->fabric, $itemMaster->fabric],
            'color' => [$product->color, $itemMaster->color],
            'foam_code' => [$product->foam_code, $itemMaster->foam_code],
            'foam_type' => [$product->foam, $itemMaster->foam],
            'scrim_code' => [$product->scrim_code, $itemMaster->scrim_code],
            'scrim_type' => [$product->tricot, $itemMaster->backing],
        ];

        foreach ($fields as $field => [$scheduleValue, $masterValue]) {
            if (mb_strtolower(trim((string) $scheduleValue)) !== mb_strtolower(trim((string) $masterValue))) {
                throw new RuntimeException(
                    "Spesifikasi {$field} untuk {$product->wip_code} tidak cocok dengan Item Master.",
                );
            }
        }

        if (
            filled($product->size_foam)
            && (float) $product->size_foam !== (float) $itemMaster->foam_width
        ) {
            throw new RuntimeException("Lebar foam {$product->wip_code} tidak cocok dengan Item Master.");
        }
    }

    private function clearDemoMaterialData(): void
    {
        $demoScans = JoinFoamScan::query()
            ->where(function ($query): void {
                $query->where('barcode_raw', 'like', 'DEMO|WIP|MATERIAL|SCAN|%')
                    ->orWhere('barcode_raw', 'like', 'DEMO|SCHEDULE|GOB01|ROLL-1|SOURCE-%');
            })
            ->get();
        $demoScanIds = $demoScans->modelKeys();

        if ($demoScanIds !== []) {
            WarehouseWipSource::query()
                ->whereIn('join_foam_scan_id', $demoScanIds)
                ->delete();

            JoinFoamScan::query()
                ->whereKey($demoScanIds)
                ->update([
                    'warehouse_foam_id' => null,
                    'warehouse_foam_movement_id' => null,
                    'warehouse_wip_id' => null,
                ]);
        }

        DB::table('warehouse_wip_movements')
            ->where('note', 'Demo material: terbentuk dari dua scan Join Foam.')
            ->delete();

        $foamIds = DB::table('warehouse_foams')->where('location', 'like', 'DEMO-%')->pluck('id');
        $scrimIds = DB::table('warehouse_scrims')->where('location', 'like', 'DEMO-%')->pluck('id');
        $fabricIds = DB::table('warehouse_fabrics')->where('location', 'like', 'DEMO-%')->pluck('id');

        $this->deleteDemoMovements('warehouse_foam_movements', 'warehouse_foam_id', $foamIds);
        $this->deleteDemoMovements('warehouse_scrim_movements', 'warehouse_scrim_id', $scrimIds);
        $this->deleteDemoMovements('warehouse_fabric_movements', 'warehouse_fabric_id', $fabricIds);

        if ($demoScanIds !== []) {
            DB::table('join_foam_scans')->whereIn('id', $demoScanIds)->delete();
        }

        DB::table('warehouse_foams')->whereIn('id', $foamIds)->delete();
        DB::table('warehouse_scrims')->whereIn('id', $scrimIds)->delete();
        DB::table('warehouse_fabrics')->whereIn('id', $fabricIds)->delete();

        FoamReceiving::query()
            ->where('barcode_raw', 'like', 'DEMO|%')
            ->delete();
        ScrimReceiving::query()
            ->where('roll_no', 'like', 'DEMO-%')
            ->delete();
        FabricReceiving::withTrashed()
            ->where('roll_no', 'like', 'DEMO-%')
            ->forceDelete();
    }

    private function deleteDemoMovements(string $table, string $warehouseColumn, Collection $warehouseIds): void
    {
        if ($warehouseIds->isEmpty()) {
            return;
        }

        DB::table($table)
            ->whereIn($warehouseColumn, $warehouseIds)
            ->where('type', 'reverse')
            ->delete();
        DB::table($table)->whereIn($warehouseColumn, $warehouseIds)->delete();
    }

    private function seedFabric(SchProdHeader $header, Collection $materials): void
    {
        foreach ($materials as $material) {
            $receivedAt = $this->receivedAt($header);

            for ($rollNo = 1; $rollNo <= $material['roll_count']; $rollNo++) {
                $identity = $material['identity'].'|'.$rollNo;
                $receivingRollNo = $this->rollNumber('FAB', $header, $identity);
                $lot = $this->lotNumber('FAB', $header, $identity);
                $receiving = FabricReceiving::query()->updateOrCreate(
                    ['roll_no' => $receivingRollNo],
                    [
                        'fabric_code' => $material['code'],
                        'fabric' => $material['fabric'],
                        'color' => $material['color'],
                        'lot_production' => $lot,
                        'qty' => $material['qty_per_roll'],
                    ],
                );
                DB::table('fabric_receivings')
                    ->where('id', $receiving->getKey())
                    ->update(['created_at' => $receivedAt, 'updated_at' => $receivedAt]);

                $warehouse = WarehouseFabric::query()->firstOrCreate(
                    ['fabric_receiving_id' => $receiving->getKey()],
                    [
                        'fabric_code' => $receiving->fabric_code,
                        'fabric' => $receiving->fabric,
                        'color' => $receiving->color,
                        'lot_production' => $receiving->lot_production,
                        'roll_no' => $receiving->roll_no,
                        'qty' => $material['qty_per_roll'],
                        'qty_remaining' => $material['qty_per_roll'],
                        'location' => 'DEMO-FABRIC',
                        'received_at' => $receivedAt,
                    ],
                );

                if ($warehouse->wasRecentlyCreated) {
                    $this->recordFabricReceipt($warehouse);
                }
            }
        }
    }

    private function seedFoam(SchProdHeader $header, Collection $materials): void
    {
        foreach ($materials as $material) {
            $receivedAt = $this->receivedAt($header);

            for ($rollNo = 1; $rollNo <= $material['roll_count']; $rollNo++) {
                $identity = $material['identity'].'|'.$rollNo;
                $lot = $this->lotNumber('FOAM', $header, $identity);
                $receiving = FoamReceiving::query()->updateOrCreate(
                    ['barcode_raw' => $this->foamBarcode($header, $identity)],
                    [
                        'foam_code' => $material['code'],
                        'lot_looper' => $lot,
                        'type_foam' => $material['type'],
                        'roll' => 1,
                        'qty_foam' => $material['qty_per_roll'],
                        'size_foam' => $material['size'],
                        'lot_foaming' => $lot,
                        'receiving_date' => $receivedAt->toDateString(),
                        'received_at' => $receivedAt,
                    ],
                );

                $warehouse = WarehouseFoam::query()->firstOrCreate(
                    ['foam_receiving_id' => $receiving->getKey()],
                    [
                        'foam_code' => $receiving->foam_code,
                        'lot_looper' => $receiving->lot_looper,
                        'lot_foaming' => $receiving->lot_foaming,
                        'type_foam' => $receiving->type_foam,
                        'size_foam' => $receiving->size_foam,
                        'qty' => $material['qty_per_roll'],
                        'qty_remaining' => $material['qty_per_roll'],
                        'location' => 'DEMO-FOAM',
                        'received_at' => $receivedAt,
                    ],
                );

                if ($warehouse->wasRecentlyCreated) {
                    $this->recordFoamReceipt($warehouse);
                }
            }
        }
    }

    private function seedScrim(SchProdHeader $header, Collection $materials): void
    {
        foreach ($materials as $material) {
            $receivedAt = $this->receivedAt($header);

            for ($rollNo = 1; $rollNo <= $material['roll_count']; $rollNo++) {
                $identity = $material['identity'].'|'.$rollNo;
                $receivingRollNo = $this->rollNumber('SCRIM', $header, $identity);
                $lot = $this->lotNumber('SCRIM', $header, $identity);
                $receiving = ScrimReceiving::query()->updateOrCreate(
                    ['roll_no' => $receivingRollNo],
                    [
                        'scrim_code' => $material['code'],
                        'scrim_type' => $material['type'],
                        'scrim_width' => $material['width'],
                        'lot_production' => $lot,
                        'qty' => $material['qty_per_roll'],
                    ],
                );
                DB::table('scrim_receivings')
                    ->where('id', $receiving->getKey())
                    ->update(['created_at' => $receivedAt, 'updated_at' => $receivedAt]);

                $warehouse = WarehouseScrim::query()->firstOrCreate(
                    ['scrim_receiving_id' => $receiving->getKey()],
                    [
                        'scrim_code' => $receiving->scrim_code,
                        'scrim_type' => $receiving->scrim_type,
                        'scrim_width' => $receiving->scrim_width,
                        'lot_production' => $receiving->lot_production,
                        'roll_no' => $receiving->roll_no,
                        'qty' => $material['qty_per_roll'],
                        'qty_remaining' => $material['qty_per_roll'],
                        'location' => 'DEMO-SCRIM',
                        'received_at' => $receivedAt,
                    ],
                );

                if ($warehouse->wasRecentlyCreated) {
                    $this->recordScrimReceipt($warehouse);
                }
            }
        }
    }

    private function seedWip(SchProdHeader $header, Collection $products): void
    {
        $warehouseHeader = SchWipHeader::query()->firstOrCreate(
            [
                'schedule_date' => $header->schedule_date,
                'shift' => 'WAREHOUSE DEMO',
                'revisi' => 0,
            ],
        );

        foreach ($this->uniqueWipProducts($products) as $key => $product) {
            $rollCount = (int) $product->roll;
            $totalMeters = round((float) $product->meter, 2);

            if ($rollCount < 1 || $totalMeters <= 0) {
                throw new RuntimeException("Schedule item {$product->wip_code} harus memiliki roll dan meter lebih dari nol.");
            }

            $scheduleItem = SchWip::query()->updateOrCreate(
                [
                    'schwip_id' => $warehouseHeader->getKey(),
                    'wip_code' => trim($product->wip_code),
                ],
                [
                    'wip_type' => SchWip::TYPE_REGULAR,
                    'no_setting' => $product->no_setting,
                    'roll' => $rollCount,
                    'meter' => $totalMeters,
                    'foam_code' => $product->foam_code,
                    'foam_alt' => $product->foam_alt,
                    'type_foam' => $product->foam,
                    'width' => $product->size_foam,
                    'scrim' => $product->tricot,
                    'scrim_code' => $product->scrim_code,
                    'wip_ft' => $product->ft,
                ],
            );

            $producedAt = $this->receivedAt($header);
            for ($rollNo = 1; $rollNo <= $rollCount; $rollNo++) {
                $qty = $this->wipRollQuantity($totalMeters, $rollCount, $rollNo);
                $warehouse = WarehouseWip::query()->firstOrCreate(
                    [
                        'sch_wip_id' => $scheduleItem->getKey(),
                        'roll_no' => $rollNo,
                    ],
                    [
                        'wip_code' => $scheduleItem->wip_code,
                        'schwip_id' => $warehouseHeader->getKey(),
                        'wip_type' => $scheduleItem->wip_type,
                        'qty' => $qty,
                        'qty_remaining' => $qty,
                        'lot_production' => $this->lotNumber('WIP', $header, $key.'|'.$rollNo),
                        'location' => 'DEMO-WIP',
                        'produced_at' => $producedAt,
                        'created_at' => $producedAt,
                        'updated_at' => $producedAt,
                    ],
                );

                if ($warehouse->wasRecentlyCreated) {
                    $this->recordWipReceipt($warehouse);
                }
            }
        }
    }

    private function wipRollQuantity(float $totalMeters, int $rollCount, int $rollNo): float
    {
        $standardQty = round($totalMeters / $rollCount, 2);

        if ($rollNo === $rollCount) {
            return round($totalMeters - ($standardQty * ($rollCount - 1)), 2);
        }

        return $standardQty;
    }

    private function uniqueWipProducts(Collection $products): Collection
    {
        return $products
            ->filter(fn (SchProd $product): bool => filled($product->wip_code))
            ->keyBy(fn (SchProd $product): string => mb_strtolower(trim($product->wip_code)));
    }

    private function rollNumber(string $type, SchProdHeader $header, string $key): string
    {
        return sprintf('DEMO-%s-%s', $type, substr(hash('sha256', $header->prod_id.'|'.$key), 0, 20));
    }

    private function lotNumber(string $type, SchProdHeader $header, string $key): string
    {
        return sprintf('DEMO-%s-%s', $type, substr(hash('sha256', $header->prod_id.'|'.$key), 0, 20));
    }

    private function foamBarcode(SchProdHeader $header, string $key): string
    {
        return sprintf('DEMO|FOAM|%s', substr(hash('sha256', $header->prod_id.'|'.$key), 0, 32));
    }

    private function receivedAt(SchProdHeader $header): Carbon
    {
        return Carbon::parse($header->schedule_date)->setTime(7, 0);
    }

    private function recordFabricReceipt(WarehouseFabric $warehouse): void
    {
        WarehouseFabricMovement::query()->firstOrCreate(
            ['warehouse_fabric_id' => $warehouse->getKey(), 'type' => 'in', 'note' => 'Penerimaan dummy dari schedule produksi.'],
            [
                'qty' => $warehouse->qty,
                'qty_before' => 0,
                'qty_after' => $warehouse->qty,
                'created_at' => $warehouse->received_at,
            ],
        );
    }

    private function recordFoamReceipt(WarehouseFoam $warehouse): void
    {
        WarehouseFoamMovement::query()->firstOrCreate(
            ['warehouse_foam_id' => $warehouse->getKey(), 'type' => 'in', 'note' => 'Penerimaan dummy dari schedule produksi.'],
            [
                'qty' => $warehouse->qty,
                'qty_before' => 0,
                'qty_after' => $warehouse->qty,
                'created_at' => $warehouse->received_at,
            ],
        );
    }

    private function recordScrimReceipt(WarehouseScrim $warehouse): void
    {
        WarehouseScrimMovement::query()->firstOrCreate(
            ['warehouse_scrim_id' => $warehouse->getKey(), 'type' => 'in', 'note' => 'Penerimaan dummy dari schedule produksi.'],
            [
                'qty' => $warehouse->qty,
                'qty_before' => 0,
                'qty_after' => $warehouse->qty,
                'created_at' => $warehouse->received_at,
            ],
        );
    }

    private function recordWipReceipt(WarehouseWip $warehouse): void
    {
        WarehouseWipMovement::query()->firstOrCreate(
            ['warehouse_wip_id' => $warehouse->getKey(), 'type' => 'in', 'note' => 'Produksi dummy dari schedule production.'],
            [
                'qty' => $warehouse->qty,
                'qty_before' => 0,
                'qty_after' => $warehouse->qty,
                'created_at' => $warehouse->produced_at,
            ],
        );
    }
}
