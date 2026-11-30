<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('warehouse_scrims as stock')
            ->leftJoin('join_foam_scans as scans', 'scans.id', '=', 'stock.auto_ref')
            ->leftJoin('sch_wips as wip', 'wip.id', '=', 'scans.wip_schedule_item_id')
            ->where('stock.source', 'auto_scan')
            ->where(function ($query): void {
                $query->whereNull('stock.scrim_type')
                    ->orWhereNull('stock.scrim_width');
            })
            ->orderBy('stock.id')
            ->select([
                'stock.id',
                'stock.scrim_code',
                'stock.scrim_type',
                'stock.scrim_width',
                'wip.wip_code',
            ])
            ->chunk(200, function ($stocks): void {
                foreach ($stocks as $stock) {
                    $scrimCode = mb_strtolower(trim((string) $stock->scrim_code));
                    $specifications = DB::table('item_masters')
                        ->when(
                            filled($stock->wip_code),
                            fn ($query) => $query->whereRaw(
                                'LOWER(TRIM(wip_code)) = ?',
                                [mb_strtolower(trim($stock->wip_code))],
                            ),
                        )
                        ->whereRaw('LOWER(TRIM(scrim_code)) = ?', [$scrimCode])
                        ->select('backing', 'scrim_width')
                        ->distinct()
                        ->get();

                    if ($specifications->count() !== 1) {
                        $specifications = DB::table('item_masters')
                            ->whereRaw('LOWER(TRIM(scrim_code)) = ?', [$scrimCode])
                            ->select('backing', 'scrim_width')
                            ->distinct()
                            ->get();
                    }

                    if ($specifications->count() !== 1) {
                        continue;
                    }

                    $specification = $specifications->first();
                    $updates = [];
                    $scrimType = trim((string) $specification->backing);

                    if (blank($stock->scrim_type) && $scrimType !== '') {
                        $updates['scrim_type'] = $scrimType;
                    }
                    if ($stock->scrim_width === null && is_numeric($specification->scrim_width)) {
                        $updates['scrim_width'] = (float) $specification->scrim_width;
                    }
                    if ($updates !== []) {
                        DB::table('warehouse_scrims')->where('id', $stock->id)->update($updates);
                    }
                }
            });
    }

    public function down(): void
    {
        // Backfilled values are retained because later edits may have replaced them.
    }
};
