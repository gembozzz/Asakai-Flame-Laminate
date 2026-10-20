<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->string('foam_alt', 255)->nullable()->after('foam_code');
            $table->index('foam_alt');
        });

        DB::table('sch_wips')
            ->where('wip_type', 'REGULAR')
            ->whereNull('foam_alt')
            ->whereNotNull('wip_code')
            ->whereRaw("TRIM(wip_code) <> ''")
            ->whereExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('item_masters')
                    ->whereRaw('LOWER(TRIM(item_masters.wip_code)) = LOWER(TRIM(sch_wips.wip_code))');
            })
            ->update([
                'foam_alt' => DB::raw('(
                    SELECT item_masters.foam_alt
                    FROM item_masters
                    WHERE LOWER(TRIM(item_masters.wip_code)) = LOWER(TRIM(sch_wips.wip_code))
                    ORDER BY item_masters.id_barang DESC
                    LIMIT 1
                )'),
            ]);

        Schema::table('join_foam_scans', function (Blueprint $table): void {
            $table->boolean('is_alt')->default(false)->after('foam_code_scan');
        });

        DB::table('join_foam_scans')
            ->whereRaw('UPPER(TRIM(foam_code_scan)) = (
                SELECT UPPER(TRIM(foam_alt))
                FROM sch_wips
                WHERE sch_wips.id = join_foam_scans.wip_schedule_item_id
            )')
            ->whereRaw('(
                SELECT UPPER(TRIM(foam_alt)) <> UPPER(TRIM(foam_code))
                FROM sch_wips
                WHERE sch_wips.id = join_foam_scans.wip_schedule_item_id
            )')
            ->update(['is_alt' => true]);
    }

    public function down(): void
    {
        Schema::table('join_foam_scans', function (Blueprint $table): void {
            $table->dropColumn('is_alt');
        });

        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->dropIndex('sch_wips_foam_alt_index');
            $table->dropColumn('foam_alt');
        });
    }
};
