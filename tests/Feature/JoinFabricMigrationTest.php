<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JoinFabricMigrationTest extends TestCase
{
    public function test_join_fabric_migration_adds_actual_totals_and_scan_columns(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('warehouse_fabrics', function (Blueprint $table): void {
            $table->id();
        });

        $migration = require database_path('migrations/2026_10_27_000002_create_join_fabric_scans_table.php');
        $migration->up();
        $auditMigration = require database_path('migrations/2026_10_27_000003_add_canceled_slot_no_to_join_fabric_scans_table.php');
        $auditMigration->up();

        $this->assertTrue(Schema::hasColumns('sch_prods', [
            'fabric_actual_roll',
            'fabric_actual_meter',
        ]));
        $this->assertTrue(Schema::hasColumns('join_fabric_scans', [
            'sch_prod_id',
            'slot_no',
            'id_barang',
            'lot_fabric',
            'qty_fabric',
            'scanned_at',
            'barcode',
            'warehouse_fabric_id',
            'user_id',
            'canceled_slot_no',
            'canceled_at',
            'canceled_by',
        ]));
        $this->assertContains(Schema::getColumnType('join_fabric_scans', 'qty_fabric'), ['decimal', 'numeric']);
    }
}
