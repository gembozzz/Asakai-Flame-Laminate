<?php

namespace Database\Seeders;

use App\Models\FabricReceiving;
use App\Models\FoamReceiving;
use App\Models\ItemMaster;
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
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductionScheduleWarehouseDemoSeeder extends Seeder
{
    private const SCHEDULE_DATE = '2026-10-25';

    private const SCHEDULE_SHIFT = 'shift 1';

    private const QUANTITY_METERS = 2000;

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
            $this->seedFabric($header, $materials['fabric']);
            $this->seedFoam($header, $materials['foam']);
            $this->seedScrim($header, $materials['scrim']);
            $this->seedWip($header, $products);
        });

        $this->command?->info(sprintf(
            'Dummy warehouse dari %s Shift 1 berhasil dibuat: %d fabric, %d foam, %d scrim/tricot, %d WIP; masing-masing 2.000 m.',
            Carbon::parse(self::SCHEDULE_DATE)->format('d-m-Y'),
            $materials['fabric']->count(),
            $materials['foam']->count(),
            $materials['scrim']->count(),
            $this->uniqueWipProducts($products)->count(),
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

        foreach ($products as $product) {
            if (filled($product->fabric_code) && filled($product->fabric) && filled($product->color)) {
                $this->addUniqueMaterial($materials['fabric'], [
                    'code' => trim($product->fabric_code),
                    'fabric' => trim($product->fabric),
                    'color' => trim($product->color),
                ]);
            }

            if (filled($product->foam_code) && filled($product->foam) && filled($product->size_foam)) {
                $this->addUniqueMaterial($materials['foam'], [
                    'code' => trim($product->foam_code),
                    'type' => trim($product->foam),
                    'size' => trim($product->size_foam),
                ]);
            }

            if (filled($product->scrim_code) && filled($product->tricot)) {
                $item = $itemMasters->get($product->id_barang);
                $width = $item?->scrim_width;

                if (! is_numeric($width) || (float) $width <= 0) {
                    throw new RuntimeException(
                        "Item Master {$product->id_barang} belum memiliki lebar scrim yang valid.",
                    );
                }

                $this->addUniqueMaterial($materials['scrim'], [
                    'code' => trim($product->scrim_code),
                    'type' => trim($product->tricot),
                    'width' => (float) $width,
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

    private function addUniqueMaterial(Collection $items, array $material): void
    {
        $key = mb_strtolower(trim($material['code']));
        $identity = mb_strtolower(implode('|', array_map(
            fn (mixed $value): string => trim((string) $value),
            array_values($material),
        )));

        if (! $items->has($key)) {
            $material['_identity'] = $identity;
            $items->put($key, $material);
        }
    }

    private function seedFabric(SchProdHeader $header, Collection $materials): void
    {
        foreach ($materials as $material) {
            $rollNo = $this->rollNumber('FAB', $header, $material['_identity']);
            $lot = $this->lotNumber('FAB', $header, $material['_identity']);
            $receivedAt = $this->receivedAt($header);

            $receiving = FabricReceiving::query()->firstOrCreate(
                ['roll_no' => $rollNo],
                [
                    'fabric_code' => $material['code'],
                    'fabric' => $material['fabric'],
                    'color' => $material['color'],
                    'lot_production' => $lot,
                    'qty' => self::QUANTITY_METERS,
                    'created_at' => $receivedAt,
                    'updated_at' => $receivedAt,
                ],
            );

            $warehouse = WarehouseFabric::query()->firstOrCreate(
                ['fabric_receiving_id' => $receiving->getKey()],
                [
                    'fabric_code' => $receiving->fabric_code,
                    'fabric' => $receiving->fabric,
                    'color' => $receiving->color,
                    'lot_production' => $receiving->lot_production,
                    'roll_no' => $receiving->roll_no,
                    'qty' => self::QUANTITY_METERS,
                    'qty_remaining' => self::QUANTITY_METERS,
                    'location' => 'DEMO-FABRIC',
                    'received_at' => $receivedAt,
                ],
            );

            if ($warehouse->wasRecentlyCreated) {
                $this->recordFabricReceipt($warehouse);
            }
        }
    }

    private function seedFoam(SchProdHeader $header, Collection $materials): void
    {
        foreach ($materials as $material) {
            $rollNo = $this->rollNumber('FOAM', $header, $material['_identity']);
            $lot = $this->lotNumber('FOAM', $header, $material['_identity']);
            $receivedAt = $this->receivedAt($header);

            $receiving = FoamReceiving::query()->firstOrCreate(
                ['barcode_raw' => $this->foamBarcode($header, $material['_identity'])],
                [
                    'foam_code' => $material['code'],
                    'lot_looper' => $lot,
                    'type_foam' => $material['type'],
                    'roll' => 1,
                    'qty_foam' => self::QUANTITY_METERS,
                    'size_foam' => $material['size'],
                    'lot_foaming' => $lot,
                    'receiving_date' => $receivedAt->toDateString(),
                    'received_at' => $receivedAt,
                    'created_at' => $receivedAt,
                    'updated_at' => $receivedAt,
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
                    'qty' => self::QUANTITY_METERS,
                    'qty_remaining' => self::QUANTITY_METERS,
                    'location' => 'DEMO-FOAM',
                    'received_at' => $receivedAt,
                ],
            );

            if ($warehouse->wasRecentlyCreated) {
                $this->recordFoamReceipt($warehouse);
            }
        }
    }

    private function seedScrim(SchProdHeader $header, Collection $materials): void
    {
        foreach ($materials as $material) {
            $rollNo = $this->rollNumber('SCRIM', $header, $material['_identity']);
            $lot = $this->lotNumber('SCRIM', $header, $material['_identity']);
            $receivedAt = $this->receivedAt($header);

            $receiving = ScrimReceiving::query()->firstOrCreate(
                ['roll_no' => $rollNo],
                [
                    'scrim_code' => $material['code'],
                    'scrim_type' => $material['type'],
                    'scrim_width' => $material['width'],
                    'lot_production' => $lot,
                    'qty' => self::QUANTITY_METERS,
                    'created_at' => $receivedAt,
                    'updated_at' => $receivedAt,
                ],
            );

            $warehouse = WarehouseScrim::query()->firstOrCreate(
                ['scrim_receiving_id' => $receiving->getKey()],
                [
                    'scrim_code' => $receiving->scrim_code,
                    'scrim_type' => $receiving->scrim_type,
                    'scrim_width' => $receiving->scrim_width,
                    'lot_production' => $receiving->lot_production,
                    'roll_no' => $receiving->roll_no,
                    'qty' => self::QUANTITY_METERS,
                    'qty_remaining' => self::QUANTITY_METERS,
                    'location' => 'DEMO-SCRIM',
                    'received_at' => $receivedAt,
                ],
            );

            if ($warehouse->wasRecentlyCreated) {
                $this->recordScrimReceipt($warehouse);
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
            $scheduleItem = SchWip::query()->firstOrCreate(
                [
                    'schwip_id' => $warehouseHeader->getKey(),
                    'wip_code' => trim($product->wip_code),
                ],
                [
                    'wip_type' => SchWip::TYPE_REGULAR,
                    'no_setting' => $product->no_setting,
                    'roll' => 1,
                    'meter' => self::QUANTITY_METERS,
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
            $warehouse = WarehouseWip::query()->firstOrCreate(
                [
                    'sch_wip_id' => $scheduleItem->getKey(),
                    'roll_no' => 1,
                ],
                [
                    'wip_code' => $scheduleItem->wip_code,
                    'schwip_id' => $warehouseHeader->getKey(),
                    'wip_type' => $scheduleItem->wip_type,
                    'qty' => self::QUANTITY_METERS,
                    'qty_remaining' => self::QUANTITY_METERS,
                    'lot_production' => $this->lotNumber('WIP', $header, $key),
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
                'qty' => self::QUANTITY_METERS,
                'qty_before' => 0,
                'qty_after' => self::QUANTITY_METERS,
                'created_at' => $warehouse->received_at,
            ],
        );
    }

    private function recordFoamReceipt(WarehouseFoam $warehouse): void
    {
        WarehouseFoamMovement::query()->firstOrCreate(
            ['warehouse_foam_id' => $warehouse->getKey(), 'type' => 'in', 'note' => 'Penerimaan dummy dari schedule produksi.'],
            [
                'qty' => self::QUANTITY_METERS,
                'qty_before' => 0,
                'qty_after' => self::QUANTITY_METERS,
                'created_at' => $warehouse->received_at,
            ],
        );
    }

    private function recordScrimReceipt(WarehouseScrim $warehouse): void
    {
        WarehouseScrimMovement::query()->firstOrCreate(
            ['warehouse_scrim_id' => $warehouse->getKey(), 'type' => 'in', 'note' => 'Penerimaan dummy dari schedule produksi.'],
            [
                'qty' => self::QUANTITY_METERS,
                'qty_before' => 0,
                'qty_after' => self::QUANTITY_METERS,
                'created_at' => $warehouse->received_at,
            ],
        );
    }

    private function recordWipReceipt(WarehouseWip $warehouse): void
    {
        WarehouseWipMovement::query()->firstOrCreate(
            ['warehouse_wip_id' => $warehouse->getKey(), 'type' => 'in', 'note' => 'Produksi dummy dari schedule production.'],
            [
                'qty' => self::QUANTITY_METERS,
                'qty_before' => 0,
                'qty_after' => self::QUANTITY_METERS,
                'created_at' => $warehouse->produced_at,
            ],
        );
    }
}
