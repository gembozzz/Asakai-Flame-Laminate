<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('warehouse_wips', function (Blueprint $table): void {
            $table->dropForeign(['sch_wip_id']);
            $table->unsignedBigInteger('sch_wip_id')->nullable()->change();
            $table->foreign('sch_wip_id')->references('id')->on('sch_wips')->restrictOnDelete();
        });

        Schema::table('join_foam_scans', function (Blueprint $table): void {
            $table->dropForeign(['wip_schedule_item_id']);
            $table->unsignedBigInteger('wip_schedule_item_id')->nullable()->change();
            $table->foreign('wip_schedule_item_id')->references('id')->on('sch_wips')->restrictOnDelete();
            $table->string('schedule_id_snapshot')->nullable();
            $table->string('wip_code_snapshot')->nullable();
            $table->string('wip_type_snapshot')->nullable();
            $table->string('foam_code_snapshot')->nullable();
        });

        Schema::table('join_foam_trial_usages', function (Blueprint $table): void {
            $table->dropForeign(['wip_schedule_item_id']);
            $table->unsignedBigInteger('wip_schedule_item_id')->nullable()->change();
            $table->foreign('wip_schedule_item_id')->references('id')->on('sch_wips')->restrictOnDelete();
            $table->string('schedule_id_snapshot')->nullable();
            $table->string('wip_code_snapshot')->nullable();
            $table->string('wip_type_snapshot')->nullable();
            $table->string('foam_code_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        if (
            DB::table('warehouse_wips')->whereNull('sch_wip_id')->exists()
            || DB::table('join_foam_scans')->whereNull('wip_schedule_item_id')->exists()
            || DB::table('join_foam_trial_usages')->whereNull('wip_schedule_item_id')->exists()
        ) {
            throw new RuntimeException('Detached WIP history exists; this migration cannot be rolled back safely.');
        }

        Schema::table('join_foam_trial_usages', function (Blueprint $table): void {
            $table->dropForeign(['wip_schedule_item_id']);
            $table->dropColumn([
                'schedule_id_snapshot',
                'wip_code_snapshot',
                'wip_type_snapshot',
                'foam_code_snapshot',
            ]);
            $table->unsignedBigInteger('wip_schedule_item_id')->nullable(false)->change();
            $table->foreign('wip_schedule_item_id')->references('id')->on('sch_wips')->restrictOnDelete();
        });

        Schema::table('join_foam_scans', function (Blueprint $table): void {
            $table->dropForeign(['wip_schedule_item_id']);
            $table->dropColumn([
                'schedule_id_snapshot',
                'wip_code_snapshot',
                'wip_type_snapshot',
                'foam_code_snapshot',
            ]);
            $table->unsignedBigInteger('wip_schedule_item_id')->nullable(false)->change();
            $table->foreign('wip_schedule_item_id')->references('id')->on('sch_wips')->restrictOnDelete();
        });

        Schema::table('warehouse_wips', function (Blueprint $table): void {
            $table->dropForeign(['sch_wip_id']);
            $table->unsignedBigInteger('sch_wip_id')->nullable(false)->change();
            $table->foreign('sch_wip_id')->references('id')->on('sch_wips')->restrictOnDelete();
        });
    }
};
