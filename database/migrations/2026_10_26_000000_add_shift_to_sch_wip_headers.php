<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->string('shift', 50)->nullable()->after('schedule_date');
        });

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->dropUnique('sch_wip_headers_schedule_date_unique');
            $table->unique(['schedule_date', 'shift'], 'sch_wip_headers_schedule_date_shift_unique');
        });
    }

    public function down(): void
    {
        $duplicateDates = DB::table('sch_wip_headers')
            ->select('schedule_date')
            ->groupBy('schedule_date')
            ->havingRaw('COUNT(*) > 1')
            ->exists();
        if ($duplicateDates) {
            throw new RuntimeException('Cannot remove Schedule WIP shift while multiple headers exist for a date.');
        }

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->dropUnique('sch_wip_headers_schedule_date_shift_unique');
            $table->unique('schedule_date', 'sch_wip_headers_schedule_date_unique');
            $table->dropColumn('shift');
        });
    }
};
