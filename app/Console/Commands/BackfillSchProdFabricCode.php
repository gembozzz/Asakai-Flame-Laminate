<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillSchProdFabricCode extends Command
{
    protected $signature = 'sch-prod:backfill-fabric-code';

    protected $description = 'Salin Fabric Code Item Master ke snapshot Schedule Produksi lama yang masih kosong.';

    public function handle(): int
    {
        $updated = DB::table('sch_prods')
            ->whereNull('fabric_code')
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('item_masters')
                    ->whereColumn('item_masters.id_barang', 'sch_prods.id_barang')
                    ->whereNotNull('item_masters.fabric_code');
            })
            ->update([
                'fabric_code' => DB::raw(
                    '(SELECT item_masters.fabric_code FROM item_masters WHERE item_masters.id_barang = sch_prods.id_barang)'
                ),
            ]);

        $this->info("{$updated} baris Schedule Produksi diperbarui.");

        return self::SUCCESS;
    }
}
