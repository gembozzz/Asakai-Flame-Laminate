<?php

use App\Models\SchProd;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table((new SchProd)->getTable(), function (Blueprint $table): void {
            $table->unsignedInteger('fabric_actual_roll')->default(0);
            $table->decimal('fabric_actual_meter', 12, 2)->default(0);
        });

        Schema::create('join_fabric_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sch_prod_id')->constrained((new SchProd)->getTable())->restrictOnDelete();
            $table->unsignedSmallInteger('slot_no')->nullable();
            $table->string('id_barang', 50);
            $table->string('lot_fabric', 100);
            $table->decimal('qty_fabric', 10, 2);
            $table->timestamp('scanned_at');
            $table->string('barcode', 255);
            $table->foreignId('warehouse_fabric_id')->nullable()->constrained('warehouse_fabrics')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('canceled_at')->nullable();
            $table->foreignId('canceled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['sch_prod_id', 'slot_no']);
            $table->index('lot_fabric');
            $table->index('scanned_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('join_fabric_scans');

        Schema::table((new SchProd)->getTable(), function (Blueprint $table): void {
            $table->dropColumn(['fabric_actual_roll', 'fabric_actual_meter']);
        });
    }
};
