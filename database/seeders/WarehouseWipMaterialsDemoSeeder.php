<?php

namespace Database\Seeders;

use App\Models\ItemMaster;
use App\Models\JoinFoamScan;
use App\Models\SchProdHeader;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Models\User;
use App\Models\WarehouseFoam;
use App\Models\WarehouseFoamMovement;
use App\Models\WarehouseScrim;
use App\Models\WarehouseScrimMovement;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipSource;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WarehouseWipMaterialsDemoSeeder extends Seeder
{
    private const SCHEDULE_DATE = '2026-10-25';

    private const WIP_CODE = 'GOB01';

    private const ROLL_NO = 1;

    private const METERS_PER_SCAN = 20;

    public function run(): void
    {
        $user = User::query()->orderBy('id')->first();

        if (! $user) {
            throw new RuntimeException('Data demo membutuhkan setidaknya satu user untuk scan Join Foam.');
        }

        $productionHeader = SchProdHeader::query()
            ->whereDate('schedule_date', self::SCHEDULE_DATE)
            ->whereRaw('LOWER(TRIM(shift)) = ?', ['shift 1'])
            ->orderByDesc('revisi')
            ->first();

        if (! $productionHeader) {
            throw new RuntimeException('Schedule Production 25 Oktober 2026 Shift 1 tidak ditemukan.');
        }

        $product = $productionHeader->products()
            ->where('wip_code', self::WIP_CODE)
            ->first();

        if (! $product) {
            throw new RuntimeException('Item GOB01 tidak ditemukan pada schedule yang dipilih.');
        }

        $itemMaster = ItemMaster::query()
            ->where('id_barang', $product->id_barang)
            ->first();

        if (! $itemMaster) {
            throw new RuntimeException("Item Master {$product->id_barang} tidak ditemukan.");
        }

        $this->assertMatchesItemMaster($product, $itemMaster);

        $warehouseHeader = SchWipHeader::query()
            ->whereDate('schedule_date', self::SCHEDULE_DATE)
            ->where('shift', 'WAREHOUSE DEMO')
            ->orderByDesc('revisi')
            ->first();

        if (! $warehouseHeader) {
            throw new RuntimeException('Schedule WIP DEMO untuk schedule terpilih tidak ditemukan.');
        }

        $item = SchWip::query()
            ->where('schwip_id', $warehouseHeader->getKey())
            ->where('wip_code', self::WIP_CODE)
            ->first();

        if (! $item) {
            throw new RuntimeException('Item WIP DEMO GOB01 tidak ditemukan.');
        }

        $wip = WarehouseWip::query()
            ->where('sch_wip_id', $item->getKey())
            ->where('roll_no', self::ROLL_NO)
            ->where('location', 'DEMO-WIP')
            ->first();

        if (! $wip || (float) $wip->qty < self::METERS_PER_SCAN * 2) {
            throw new RuntimeException('Roll DEMO GOB01 tidak tersedia atau panjangnya kurang dari 40 m.');
        }

        $foam = WarehouseFoam::query()
            ->where('foam_code', $itemMaster->foam_code)
            ->where('location', 'DEMO-FOAM')
            ->orderBy('id')
            ->first();

        $scrim = WarehouseScrim::query()
            ->where('scrim_code', $itemMaster->scrim_code)
            ->where('location', 'DEMO-SCRIM')
            ->orderBy('id')
            ->first();

        if (! $foam || ! $scrim) {
            throw new RuntimeException('Stok DEMO foam atau scrim sesuai Item Master belum tersedia.');
        }

        $this->assertStockMatchesItemMaster($foam, $scrim, $itemMaster);

        DB::transaction(function () use ($foam, $item, $itemMaster, $scrim, $user, $wip): void {
            $baseTime = Carbon::parse(self::SCHEDULE_DATE)->setTime(8, 0);

            foreach ([1, 2] as $sourceNumber) {
                $scannedAt = $baseTime->copy()->addMinutes(($sourceNumber - 1) * 5);
                $scan = JoinFoamScan::query()->firstOrCreate(
                    ['barcode_raw' => $this->barcode($sourceNumber)],
                    [
                        'wip_schedule_item_id' => $item->getKey(),
                        'barcode_raw' => $this->barcode($sourceNumber),
                        'warehouse_foam_id' => $foam->getKey(),
                        'warehouse_wip_id' => $wip->getKey(),
                        'foam_code_scan' => $itemMaster->foam_code,
                        'scrim_code_used' => $itemMaster->scrim_code,
                        'scrim_shortage' => 0,
                        'is_alt' => false,
                        'aktual' => self::METERS_PER_SCAN,
                        'lot_produksi' => $foam->lot_foaming,
                        'lot_looper' => $foam->lot_looper,
                        'scanned_by' => $user->getKey(),
                        'scanned_at' => $scannedAt,
                    ],
                );

                $this->recordFoamOut($foam, $scan, $scannedAt);
                $this->recordScrimOut($scrim, $scan, $scannedAt);

                $scan->update([
                    'warehouse_foam_id' => $foam->getKey(),
                    'warehouse_wip_id' => $wip->getKey(),
                ]);

                WarehouseWipSource::query()->firstOrCreate(
                    [
                        'warehouse_wip_id' => $wip->getKey(),
                        'join_foam_scan_id' => $scan->getKey(),
                    ],
                    ['join_foam_scan_id_snapshot' => $scan->getKey()],
                );
            }
        });

        $this->command?->info(sprintf(
            'Material DEMO untuk %s roll %d siap: 2 scan foam (40 m total) dan scrim %s (40 m total), spesifikasi mengikuti Item Master %s.',
            self::WIP_CODE,
            self::ROLL_NO,
            $itemMaster->scrim_code,
            $itemMaster->id_barang,
        ));
    }

    private function assertMatchesItemMaster(object $product, ItemMaster $itemMaster): void
    {
        $matches = [
            'foam_code' => [$product->foam_code, $itemMaster->foam_code],
            'scrim_code' => [$product->scrim_code, $itemMaster->scrim_code],
            'foam_type' => [$product->foam, $itemMaster->foam],
            'scrim_type' => [$product->tricot, $itemMaster->backing],
        ];

        foreach ($matches as $field => [$scheduleValue, $masterValue]) {
            if (mb_strtolower(trim((string) $scheduleValue)) !== mb_strtolower(trim((string) $masterValue))) {
                throw new RuntimeException("Spesifikasi {$field} schedule tidak cocok dengan Item Master.");
            }
        }

        if ((float) $itemMaster->scrim_width <= 0) {
            throw new RuntimeException('Item Master belum memiliki lebar scrim yang valid.');
        }
    }

    private function assertStockMatchesItemMaster(
        WarehouseFoam $foam,
        WarehouseScrim $scrim,
        ItemMaster $itemMaster,
    ): void {
        if (
            mb_strtolower(trim((string) $foam->type_foam)) !== mb_strtolower(trim((string) $itemMaster->foam))
            || (float) $foam->size_foam !== (float) $itemMaster->foam_width
        ) {
            throw new RuntimeException('Spesifikasi stok foam DEMO tidak cocok dengan Item Master.');
        }

        if (
            mb_strtolower(trim((string) $scrim->scrim_type)) !== mb_strtolower(trim((string) $itemMaster->backing))
            || (float) $scrim->scrim_width !== (float) $itemMaster->scrim_width
        ) {
            throw new RuntimeException('Spesifikasi stok scrim DEMO tidak cocok dengan Item Master.');
        }
    }

    private function barcode(int $sourceNumber): string
    {
        return sprintf('DEMO|SCHEDULE|%s|ROLL-%d|SOURCE-%d', self::WIP_CODE, self::ROLL_NO, $sourceNumber);
    }

    private function recordFoamOut(WarehouseFoam $foam, JoinFoamScan $scan, Carbon $scannedAt): void
    {
        $note = 'Data uji DEMO Item Master GOB01: pemakaian foam Join Foam.';
        $movement = WarehouseFoamMovement::query()->firstOrCreate(
            [
                'warehouse_foam_id' => $foam->getKey(),
                'type' => WarehouseFoamMovement::TYPE_OUT,
                'reference_type' => $scan->getMorphClass(),
                'reference_id' => $scan->getKey(),
                'note' => $note,
            ],
            [
                'qty' => self::METERS_PER_SCAN,
                'qty_before' => $foam->qty_remaining,
                'qty_after' => max(0, (float) $foam->qty_remaining - self::METERS_PER_SCAN),
                'created_at' => $scannedAt,
            ],
        );

        if ($movement->wasRecentlyCreated) {
            $foam->setRemainingQuantity($movement->qty_after);
            $foam->save();
        }

        $scan->update(['warehouse_foam_movement_id' => $movement->getKey()]);
    }

    private function recordScrimOut(WarehouseScrim $scrim, JoinFoamScan $scan, Carbon $scannedAt): void
    {
        $note = 'Data uji DEMO Item Master GOB01: pemakaian scrim Join Foam.';
        $movement = WarehouseScrimMovement::query()->firstOrCreate(
            [
                'warehouse_scrim_id' => $scrim->getKey(),
                'type' => WarehouseScrimMovement::TYPE_OUT,
                'reference_type' => $scan->getMorphClass(),
                'reference_id' => $scan->getKey(),
                'note' => $note,
            ],
            [
                'qty' => self::METERS_PER_SCAN,
                'qty_before' => $scrim->qty_remaining,
                'qty_after' => max(0, (float) $scrim->qty_remaining - self::METERS_PER_SCAN),
                'created_at' => $scannedAt,
            ],
        );

        if ($movement->wasRecentlyCreated) {
            $scrim->setRemainingQuantity($movement->qty_after);
            $scrim->save();
        }
    }
}
