<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('join_fabric_scans', function (Blueprint $table): void {
            $table->index(
                ['id_barang', 'qty_fabric', 'deleted_at'],
                'join_fabric_item_qty_deleted_index',
            );
            $table->index(
                ['product_uid', 'scan_type', 'canceled_at', 'deleted_at', 'slot_no'],
                'join_fabric_product_active_slots_index',
            );
            $table->index(
                ['sch_prod_id', 'scan_type', 'canceled_at', 'deleted_at', 'slot_no'],
                'join_fabric_schedule_active_slots_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('join_fabric_scans', function (Blueprint $table): void {
            $table->dropIndex('join_fabric_item_qty_deleted_index');
            $table->dropIndex('join_fabric_product_active_slots_index');
            $table->dropIndex('join_fabric_schedule_active_slots_index');
        });
    }
};
