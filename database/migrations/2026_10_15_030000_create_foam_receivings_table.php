<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foam_receiving', function (Blueprint $table): void {
            $table->id();
            $table->string('barcode_raw')->unique();
            $table->string('foam_code')->index();
            $table->string('type_foam')->nullable();
            $table->decimal('qty_foam', 12, 3);
            $table->string('size_foam');
            $table->string('lot_production');
            $table->date('receiving_date')->index();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foam_receiving');
    }
};
