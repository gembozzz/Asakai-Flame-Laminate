<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouse_finish_good_counters', function (Blueprint $table): void {
            $table->id();
            $table->date('production_date')->unique();
            $table->unsignedInteger('last_sequence')->default(0);
        });

        Schema::create('warehouse_finish_goods', function (Blueprint $table): void {
            $table->id();
            $table->string('fg_code', 20)->unique();
            $table->foreignId('join_fabric_id')->unique()->constrained('join_fabric_scans')->restrictOnDelete();
            $table->foreignId('sch_prod_id')->nullable()->constrained('sch_prods')->nullOnDelete();
            $table->string('prod_id', 100)->nullable();
            $table->string('no_id')->nullable();
            $table->string('no_setting')->nullable();
            $table->uuid('product_uid')->nullable()->index();
            $table->string('wip_code')->nullable();
            $table->string('customer')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('ft')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('size_foam')->nullable();
            $table->string('tricot')->nullable();
            $table->string('lot_fabric', 100);
            $table->string('lot_foaming')->nullable();
            $table->enum('source_type', ['regular', 'trial'])->default('regular');
            $table->date('production_date')->index();
            $table->string('shift', 50)->nullable();
            $table->foreignId('produced_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('qty_initial', 12, 2);
            $table->decimal('qty_remaining', 12, 2);
            $table->enum('quality_status', ['ok', 'hold', 'repair', 'ng'])->default('ok')->index();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('customer');
            $table->index('source_type');
        });

        Schema::create('finish_good_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('finish_good_id')->constrained('warehouse_finish_goods')->restrictOnDelete();
            $table->enum('type', ['receipt', 'shipment', 'adjustment', 'quality_change', 'void']);
            $table->decimal('qty', 12, 2);
            $table->decimal('qty_before', 12, 2);
            $table->decimal('qty_after', 12, 2);
            $table->string('reference_no')->nullable();
            $table->string('customer')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['finish_good_id', 'type', 'created_at'], 'finish_good_movements_history_index');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Finish Good movement history is immutable; this migration cannot be rolled back safely.');
    }
};
