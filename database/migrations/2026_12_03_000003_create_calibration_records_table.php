<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calibration_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instrument_id')->constrained('calibration_instruments')->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->unique()->constrained('calibration_plans')->nullOnDelete();
            $table->date('calibrated_at');
            $table->string('result', 8)->default('pass');
            $table->string('performed_by')->nullable();
            $table->string('vendor')->nullable();
            $table->string('certificate_no')->nullable();
            $table->string('certificate_path')->nullable();
            $table->string('certificate_name')->nullable();
            $table->boolean('certificate_legacy')->default(false);
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['instrument_id', 'calibrated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calibration_records');
    }
};
