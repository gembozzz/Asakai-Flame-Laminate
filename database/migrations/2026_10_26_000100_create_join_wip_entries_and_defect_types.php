<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('defect_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('join_wip_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sch_join_wip_id')->constrained('sch_join_wips')->restrictOnDelete();
            $table->string('wip_code')->index();
            $table->decimal('actual_meter', 10, 2);
            $table->decimal('good_meter', 10, 2);
            $table->decimal('stock_shortage', 10, 2)->default(0);
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('defects_updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('defects_updated_at')->nullable();
            $table->timestamp('canceled_at')->nullable()->index();
            $table->foreignId('canceled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['sch_join_wip_id', 'canceled_at']);
        });

        Schema::create('join_wip_entry_defects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('join_wip_entry_id')->constrained('join_wip_entries')->cascadeOnDelete();
            $table->foreignId('defect_type_id')->nullable()->constrained('defect_types')->restrictOnDelete();
            $table->string('defect_name_other', 100)->nullable();
            $table->boolean('needs_review')->default(false);
            $table->decimal('meter', 10, 2);
            $table->timestamps();
            $table->index(['join_wip_entry_id', 'defect_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('join_wip_entry_defects');
        Schema::dropIfExists('join_wip_entries');
        Schema::dropIfExists('defect_types');
    }
};
