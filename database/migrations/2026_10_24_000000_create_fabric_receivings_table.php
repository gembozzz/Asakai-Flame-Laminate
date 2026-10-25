<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fabric_receivings', function (Blueprint $table): void {
            $table->id();
            $table->string('fabric_code')->index();
            $table->string('fabric');
            $table->string('color')->index();
            $table->string('lot_production')->index();
            $table->string('roll_no', 50)->nullable();
            $table->decimal('qty', 10, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fabric_receivings');
    }
};
