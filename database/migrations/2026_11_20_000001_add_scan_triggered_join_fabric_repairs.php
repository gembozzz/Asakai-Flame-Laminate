<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_fabric_scans', function (Blueprint $table): void {
            $table->string('remark', 16)->nullable();
            $table->decimal('repair_qty', 12, 2)->nullable();
            $table->unsignedInteger('repair_seq')->nullable();
            $table->index(['id_barang', 'lot_fabric', 'qty_fabric'], 'join_fabric_label_lookup_index');
            $table->unique(['repair_of_scan_id', 'repair_seq'], 'join_fabric_repair_sequence_unique');
        });
        if (! Schema::hasColumn('join_fabric_scans', 'repair_note')) {
            Schema::table('join_fabric_scans', function (Blueprint $table): void {
                $table->text('repair_note')->nullable();
            });
        }
        if (! Schema::hasColumn('join_fabric_scans', 'deleted_at')) {
            Schema::table('join_fabric_scans', function (Blueprint $table): void {
                $table->timestamp('deleted_at')->nullable();
            });
        }

        Schema::table('finish_good_movements', function (Blueprint $table): void {
            $table->string('type', 32)->change();
            $table->foreignId('repair_scan_id')->nullable()->constrained('join_fabric_scans')->restrictOnDelete();
            $table->foreignId('repair_origin_fg_id')->nullable()->constrained('warehouse_finish_goods')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['repair_origin_fg_id', 'type', 'voided_at'], 'finish_good_repair_history_index');
        });
    }

    public function down(): void
    {
        if (DB::table('join_fabric_scans')->where('remark', 'repair')->exists()
            || DB::table('finish_good_movements')->where('type', 'repair')->exists()) {
            throw new RuntimeException('Scan repair telah tercatat; migration tidak dapat dibatalkan tanpa menghapus riwayat.');
        }

        Schema::table('finish_good_movements', function (Blueprint $table): void {
            $table->dropIndex('finish_good_repair_history_index');
            $table->dropForeign(['repair_scan_id']);
            $table->dropForeign(['repair_origin_fg_id']);
            $table->dropForeign(['voided_by']);
            $table->dropColumn(['repair_scan_id', 'repair_origin_fg_id', 'voided_at', 'voided_by']);
            $table->enum('type', ['receipt', 'shipment', 'adjustment', 'quality_change', 'void'])->change();
        });

        Schema::table('join_fabric_scans', function (Blueprint $table): void {
            $table->dropIndex('join_fabric_label_lookup_index');
            $table->dropUnique('join_fabric_repair_sequence_unique');
            $table->dropColumn(['remark', 'repair_qty', 'repair_seq']);
        });
    }
};
