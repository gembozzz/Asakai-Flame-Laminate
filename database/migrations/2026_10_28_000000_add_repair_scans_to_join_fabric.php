<?php

use App\Support\JoinFabricScanType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_fabric_scans', function (Blueprint $table): void {
            $table->string('scan_type', 16)->default(JoinFabricScanType::REGULAR);
            $table->foreignId('repair_of_scan_id')
                ->nullable()
                ->constrained('join_fabric_scans')
                ->restrictOnDelete();
            $table->foreignId('repair_header_id')
                ->nullable()
                ->constrained('sch_prod_headers')
                ->restrictOnDelete();
            $table->index(['id_barang', 'lot_fabric', 'qty_fabric', 'canceled_at'], 'join_fabric_duplicate_lookup_index');
        });

        Schema::table('join_fabric_scans', function (Blueprint $table): void {
            $table->foreignId('sch_prod_id')->nullable()->change();
        });

    }

    public function down(): void
    {
        if (DB::table('join_fabric_scans')->whereNull('sch_prod_id')->exists()) {
            throw new RuntimeException('Repair scans exist; migrate or remove them before rolling back this migration.');
        }

        Schema::table('join_fabric_scans', function (Blueprint $table): void {
            $table->dropForeign(['repair_of_scan_id']);
            $table->dropForeign(['repair_header_id']);
            $table->dropIndex('join_fabric_duplicate_lookup_index');
            $table->dropColumn(['scan_type', 'repair_of_scan_id', 'repair_header_id']);
            $table->foreignId('sch_prod_id')->nullable(false)->change();
        });
    }
};
