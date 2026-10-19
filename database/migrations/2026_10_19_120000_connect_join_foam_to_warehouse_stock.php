<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_foam_scans', function (Blueprint $table): void {
            $table->dropUnique('join_foam_scans_barcode_raw_unique');
            $table->index('barcode_raw', 'join_foam_scans_barcode_raw_index');
            $table->dropForeign(['wip_schedule_item_id']);
            $table->foreign('wip_schedule_item_id')
                ->references('id')
                ->on('sch_wips')
                ->restrictOnDelete();
            $table->foreignId('warehouse_foam_id')
                ->nullable()
                ->constrained('warehouse_foams')
                ->restrictOnDelete();
            $table->foreignId('warehouse_foam_movement_id')
                ->nullable()
                ->constrained('warehouse_foam_movements')
                ->restrictOnDelete();
            $table->string('lot_looper')->nullable();
        });

        Schema::create('join_foam_trial_usages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wip_schedule_item_id')
                ->constrained('sch_wips')
                ->restrictOnDelete();
            $table->decimal('meter', 10, 2);
            $table->foreignId('warehouse_foam_id')
                ->nullable()
                ->constrained('warehouse_foams')
                ->restrictOnDelete();
            $table->foreignId('warehouse_foam_movement_id')
                ->nullable()
                ->constrained('warehouse_foam_movements')
                ->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('wip_schedule_item_id', 'join_foam_trial_usages_item_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('join_foam_trial_usages');

        Schema::table('join_foam_scans', function (Blueprint $table): void {
            $table->dropForeign(['warehouse_foam_id']);
            $table->dropForeign(['warehouse_foam_movement_id']);
            $table->dropForeign(['wip_schedule_item_id']);
            $table->dropIndex('join_foam_scans_barcode_raw_index');
            $table->dropColumn(['warehouse_foam_id', 'warehouse_foam_movement_id', 'lot_looper']);
            $table->unique('barcode_raw', 'join_foam_scans_barcode_raw_unique');
            $table->foreign('wip_schedule_item_id')
                ->references('id')
                ->on('sch_wips')
                ->cascadeOnDelete();
        });
    }
};
