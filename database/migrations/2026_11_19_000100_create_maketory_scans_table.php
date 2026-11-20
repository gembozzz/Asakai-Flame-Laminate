<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maketory_scans', function (Blueprint $table): void {
            $table->id();
            $table->date('scan_date');
            $table->string('fabric_id', 50);
            $table->string('lot', 100);
            $table->decimal('qty', 12, 2);
            $table->string('unit', 10)->nullable();
            $table->text('raw_code');
            $table->foreignId('scanned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scanned_at');
            $table->timestamps();
            $table->unique(['fabric_id', 'lot', 'qty', 'scan_date']);
            $table->index('scan_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maketory_scans');
    }
};
