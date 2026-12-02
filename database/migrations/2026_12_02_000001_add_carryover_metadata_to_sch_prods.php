<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->string('carryover_source_prod_id', 100)->nullable();
            $table->uuid('carryover_source_product_uid')->nullable();
            $table->unsignedInteger('carryover_source_planned_roll')->nullable();
            $table->unsignedInteger('carryover_source_actual_roll')->nullable();
            $table->double('carryover_source_planned_meter')->nullable();
            $table->double('carryover_source_actual_meter')->nullable();
            $table->boolean('carryover_meter_estimated')->default(false);
            $table->unique(
                ['schprod_id', 'carryover_source_product_uid'],
                'sch_prods_carryover_source_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::table('sch_prods', function (Blueprint $table): void {
            $table->dropUnique('sch_prods_carryover_source_unique');
            $table->dropColumn([
                'carryover_source_prod_id',
                'carryover_source_product_uid',
                'carryover_source_planned_roll',
                'carryover_source_actual_roll',
                'carryover_source_planned_meter',
                'carryover_source_actual_meter',
                'carryover_meter_estimated',
            ]);
        });
    }
};
