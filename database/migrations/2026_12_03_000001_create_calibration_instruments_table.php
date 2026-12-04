<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calibration_instruments', function (Blueprint $table): void {
            $table->id();
            $table->string('inst_no')->nullable()->index();
            $table->string('inst_no_new')->nullable()->index();
            $table->string('import_key')->nullable()->unique();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('capacity')->nullable();
            $table->string('department');
            $table->string('location');
            $table->string('calibration_type', 16)->index();
            $table->unsignedSmallInteger('interval_months')->nullable();
            $table->unsignedTinyInteger('first_plan_month')->nullable();
            $table->unsignedSmallInteger('plan_start_year')->nullable();
            $table->date('last_calibrated_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calibration_instruments');
    }
};
