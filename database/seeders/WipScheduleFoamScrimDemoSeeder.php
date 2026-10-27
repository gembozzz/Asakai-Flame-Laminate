<?php

namespace Database\Seeders;

use App\Models\FoamReceiving;
use App\Models\ItemMaster;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Models\ScrimReceiving;
use App\Models\WarehouseFoam;
use App\Models\WarehouseFoamMovement;
use App\Models\WarehouseScrim;
use App\Models\WarehouseScrimMovement;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class WipScheduleFoamScrimDemoSeeder extends Seeder
{
    private const SCHEDULE_ID = 'wip-261025-warehouse-demo';

    private const QUANTITY_METERS = 2000;

    public function run(): void
    {
        $header = SchWipHeader::query()->find(self::SCHEDULE_ID);
        if (! $header) {
            throw new RuntimeException('Schedule WIP demo 25 Oktober 2026 tidak ditemukan.');
        }

        $items = $header->items()
            ->whereNotNull('wip_code')
            ->where('wip_code', '!=', '')
            ->orderBy('id')
            ->get();

        if ($items->isEmpty()) {
            throw new RuntimeException('Schedule WIP demo tidak memiliki item dengan WIP Code.');
        }

        $scrimCodes = $items->pluck('scrim_code')->filter()->unique()->values();
        $scrimSpecs = ItemMaster::query()
            ->whereIn('scrim_code', $scrimCodes)
            ->whereNotNull('scrim_width')
            ->orderByDesc('id_barang')
            ->get(['scrim_code', 'scrim_width', 'backing'])
            ->unique(fn (ItemMaster $item): string => mb_strtolower(trim((string) $item->scrim_code)))
            ->keyBy(fn (ItemMaster $item): string => mb_strtolower(trim((string) $item->scrim_code)));

        DB::transaction(function () use ($header, $items, $scrimSpecs): void {
            $foamCount = 0;
            $scrimCount = 0;

            foreach ($items as $item) {
                foreach ($this->foamCodes($item) as $foamCode) {
                    $this->seedFoam($header, $item, $foamCode);
                    $foamCount++;
                }

                if (! filled($item->scrim_code)) {
                    continue;
                }

                $scrimSpec = $scrimSpecs->get(mb_strtolower(trim($item->scrim_code)));
                if (! $scrimSpec || ! is_numeric($scrimSpec->scrim_width) || (float) $scrimSpec->scrim_width <= 0) {
                    throw new RuntimeException(
                        "Item Master tidak memiliki lebar scrim valid untuk kode {$item->scrim_code}.",
                    );
                }

                $this->seedScrim($header, $item, $scrimSpec);
                $scrimCount++;
            }

            $this->command?->info(sprintf(
                'Dummy warehouse dari WIP schedule %s berhasil dibuat: %d receiving foam dan %d receiving scrim; masing-masing 2.000 m.',
                $header->getKey(),
                $foamCount,
                $scrimCount,
            ));
        });
    }

    /**
     * @return Collection<int, string>
     */
    private function foamCodes(SchWip $item): Collection
    {
        return collect([$item->foam_code, $item->foam_alt])
            ->filter(fn (mixed $code): bool => is_string($code) && trim($code) !== '')
            ->map(fn (string $code): string => trim($code))
            ->unique(fn (string $code): string => mb_strtolower($code))
            ->values();
    }

    private function seedFoam(SchWipHeader $header, SchWip $item, string $foamCode): void
    {
        $key = $this->identity($header, $item, 'foam', $foamCode);
        $lot = 'DEMO-WIP-FOAM-'.substr($key, 0, 16);
        $receivedAt = $this->receivedAt($header);

        $receiving = FoamReceiving::query()->firstOrCreate(
            ['barcode_raw' => 'DEMO|WIP|FOAM|'.$key],
            [
                'foam_code' => $foamCode,
                'lot_looper' => $lot,
                'type_foam' => $item->type_foam,
                'roll' => 1,
                'qty_foam' => self::QUANTITY_METERS,
                'size_foam' => (string) $item->width,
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
                'location' => 'DEMO-WIP-FOAM',
                'received_at' => $receivedAt,
            ],
        );

        if ($warehouse->wasRecentlyCreated) {
            WarehouseFoamMovement::query()->firstOrCreate(
                [
                    'warehouse_foam_id' => $warehouse->getKey(),
                    'type' => 'in',
                    'note' => 'Penerimaan dummy dari schedule WIP.',
                ],
                [
                    'qty' => self::QUANTITY_METERS,
                    'qty_before' => 0,
                    'qty_after' => self::QUANTITY_METERS,
                    'created_at' => $receivedAt,
                ],
            );
        }
    }

    private function seedScrim(SchWipHeader $header, SchWip $item, ItemMaster $spec): void
    {
        $scrimCode = trim((string) $item->scrim_code);
        $key = $this->identity($header, $item, 'scrim', $scrimCode);
        $lot = 'DEMO-WIP-SCRIM-'.substr($key, 0, 16);
        $rollNo = 'DEMO-WS-'.substr($key, 0, 20);
        $receivedAt = $this->receivedAt($header);

        $receiving = ScrimReceiving::query()->firstOrCreate(
            ['roll_no' => $rollNo],
            [
                'scrim_code' => $scrimCode,
                'scrim_type' => filled($item->scrim) ? $item->scrim : $spec->backing,
                'scrim_width' => $spec->scrim_width,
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
                'location' => 'DEMO-WIP-SCRIM',
                'received_at' => $receivedAt,
            ],
        );

        if ($warehouse->wasRecentlyCreated) {
            WarehouseScrimMovement::query()->firstOrCreate(
                [
                    'warehouse_scrim_id' => $warehouse->getKey(),
                    'type' => 'in',
                    'note' => 'Penerimaan dummy dari schedule WIP.',
                ],
                [
                    'qty' => self::QUANTITY_METERS,
                    'qty_before' => 0,
                    'qty_after' => self::QUANTITY_METERS,
                    'created_at' => $receivedAt,
                ],
            );
        }
    }

    private function identity(SchWipHeader $header, SchWip $item, string $type, string $code): string
    {
        return substr(hash('sha256', implode('|', [
            $header->getKey(),
            $item->getKey(),
            $type,
            mb_strtolower(trim($code)),
        ])), 0, 32);
    }

    private function receivedAt(SchWipHeader $header): Carbon
    {
        return Carbon::parse($header->schedule_date)->setTime(7, 0);
    }
}
