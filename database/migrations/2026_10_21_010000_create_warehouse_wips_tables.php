<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('wip_code')->index();
            $table->foreignId('sch_wip_id')->constrained('sch_wips')->restrictOnDelete();
            $table->string('schwip_id')->index();
            $table->string('wip_type')->default('REGULAR');
            $table->unsignedInteger('roll_no');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2);
            $table->string('lot_production')->index();
            $table->string('location', 50)->nullable();
            $table->string('status', 20)->default('in_stock')->index();
            $table->dateTime('produced_at')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['sch_wip_id', 'roll_no'], 'warehouse_wips_item_roll_index');
        });

        Schema::create('warehouse_wip_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_wip_id')->constrained('warehouse_wips')->restrictOnDelete();
            $table->foreignId('join_foam_scan_id')->nullable()->unique()
                ->constrained('join_foam_scans')->nullOnDelete();
            $table->unsignedBigInteger('join_foam_scan_id_snapshot')->index();
            $table->timestamps();
        });

        Schema::create('warehouse_wip_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('warehouse_wip_id')->constrained('warehouse_wips')->restrictOnDelete();
            $table->index('warehouse_wip_id');
            $table->string('type', 20);
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->foreignId('reverses_movement_id')->nullable()
                ->constrained('warehouse_wip_movements')->restrictOnDelete();
            $table->text('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['reference_type', 'reference_id'], 'warehouse_wip_movements_reference_index');
        });

        Schema::table('join_foam_scans', function (Blueprint $table): void {
            $table->foreignId('warehouse_wip_id')->nullable()
                ->constrained('warehouse_wips')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Warehouse WIP history is immutable; this migration cannot be rolled back safely.');
    }
};
