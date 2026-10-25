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
            $table->unsignedInteger('roll_alt')->default(0)->after('roll');
            $table->string('qty_foam_alt', 255)->nullable()->after('foam_alt');
            $table->unsignedInteger('actual_roll_alt')->default(0)->after('actual_roll');
        });

        DB::table('sch_wips')->update([
            'actual_roll_alt' => DB::raw('(
                SELECT COUNT(*)
                FROM join_foam_scans
                WHERE join_foam_scans.wip_schedule_item_id = sch_wips.id
                    AND join_foam_scans.is_alt = 1
            )'),
        ]);
    }

    public function down(): void
    {
        Schema::table('sch_wips', function (Blueprint $table): void {
            $table->dropColumn(['roll_alt', 'qty_foam_alt', 'actual_roll_alt']);
        });
    }
};
