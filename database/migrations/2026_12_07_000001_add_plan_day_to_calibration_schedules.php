<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calibration_instruments', function (Blueprint $table): void {
            $table->unsignedTinyInteger('plan_day')->default(25)->after('first_plan_month');
        });

        Schema::table('calibration_plans', function (Blueprint $table): void {
            $table->unsignedTinyInteger('plan_day')->default(25)->after('plan_month');
        });
    }

    public function down(): void
    {
        Schema::table('calibration_plans', function (Blueprint $table): void {
            $table->dropColumn('plan_day');
        });

        Schema::table('calibration_instruments', function (Blueprint $table): void {
            $table->dropColumn('plan_day');
        });
    }
};
