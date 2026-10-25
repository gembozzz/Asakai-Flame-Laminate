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
            $table->unsignedInteger('revisi')->default(0)->after('shift');
        });

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->dropUnique('sch_wip_headers_schedule_date_shift_unique');
            $table->unique(
                ['schedule_date', 'shift', 'revisi'],
                'sch_wip_headers_date_shift_revision_unique',
            );
        });
    }

    public function down(): void
    {
        $duplicateSchedules = DB::table('sch_wip_headers')
            ->select('schedule_date', 'shift')
            ->groupBy('schedule_date', 'shift')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($duplicateSchedules) {
            throw new RuntimeException('Cannot remove Schedule WIP revisions while multiple revisions exist.');
        }

        Schema::table('sch_wip_headers', function (Blueprint $table): void {
            $table->dropUnique('sch_wip_headers_date_shift_revision_unique');
            $table->unique(
                ['schedule_date', 'shift'],
                'sch_wip_headers_schedule_date_shift_unique',
            );
            $table->dropColumn('revisi');
        });
    }
};
