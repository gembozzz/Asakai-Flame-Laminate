<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calibration_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instrument_id')->constrained('calibration_instruments')->cascadeOnDelete();
            $table->unsignedSmallInteger('plan_year');
            $table->unsignedTinyInteger('plan_month');
            $table->timestamps();
            $table->unique(['instrument_id', 'plan_year', 'plan_month'], 'calibration_plan_unique');
            $table->index(['plan_year', 'plan_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calibration_plans');
    }
};
