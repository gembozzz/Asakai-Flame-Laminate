<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wip_schedule_item_id')
                ->constrained('sch_wips')
                ->cascadeOnDelete();
            $table->string('barcode_raw')->unique();
            $table->string('foam_code_scan');
            $table->decimal('aktual', 12, 3);
            $table->string('lot_produksi');
            $table->foreignId('scanned_by')->constrained('users');
            $table->timestamp('scanned_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('join_foam_scans');
    }
};
