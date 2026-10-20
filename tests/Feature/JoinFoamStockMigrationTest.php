<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JoinFoamStockMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('item_masters', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_barang')->primary();
            $table->string('wip_code')->nullable();
            $table->string('foam_alt')->nullable();
        });
        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('wip_type')->default('REGULAR');
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
        });
        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('warehouse_foam_movements', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wip_schedule_item_id')->constrained('sch_wips')->cascadeOnDelete();
            $table->string('barcode_raw')->unique();
            $table->string('foam_code_scan')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('join_foam_trial_usages');
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('warehouse_foam_movements');
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_join_foam_stock_migration_runs_and_rolls_back_on_sqlite(): void
    {
        $migration = require database_path('migrations/2026_10_19_120000_connect_join_foam_to_warehouse_stock.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('join_foam_scans', 'warehouse_foam_id'));
        $this->assertTrue(Schema::hasColumn('join_foam_scans', 'warehouse_foam_movement_id'));
        $this->assertTrue(Schema::hasColumn('join_foam_scans', 'lot_looper'));
        $this->assertTrue(Schema::hasTable('join_foam_trial_usages'));

        $migration->down();

        $this->assertFalse(Schema::hasColumn('join_foam_scans', 'warehouse_foam_id'));
        $this->assertFalse(Schema::hasColumn('join_foam_scans', 'warehouse_foam_movement_id'));
        $this->assertFalse(Schema::hasColumn('join_foam_scans', 'lot_looper'));
        $this->assertFalse(Schema::hasTable('join_foam_trial_usages'));
    }

    public function test_foam_alt_snapshot_migration_backfills_latest_regular_master_and_marks_old_alt_scans(): void
    {
        DB::table('item_masters')->insert([
            ['id_barang' => 10, 'wip_code' => 'WIP-01', 'foam_alt' => 'OLD-ALT'],
            ['id_barang' => 20, 'wip_code' => 'wip-01', 'foam_alt' => 'NEW-ALT'],
        ]);
        DB::table('sch_wips')->insert([
            ['id' => 1, 'wip_type' => 'REGULAR', 'wip_code' => ' WIP-01 ', 'foam_code' => 'MAIN'],
            ['id' => 2, 'wip_type' => 'TRIAL', 'wip_code' => 'TRIAL', 'foam_code' => 'TRIAL-MAIN'],
            ['id' => 3, 'wip_type' => 'REGULAR', 'wip_code' => 'NO-MASTER', 'foam_code' => 'NO-MASTER'],
        ]);
        DB::table('join_foam_scans')->insert([
            ['wip_schedule_item_id' => 1, 'barcode_raw' => 'ALT-SCAN', 'foam_code_scan' => ' new-alt '],
            ['wip_schedule_item_id' => 1, 'barcode_raw' => 'MAIN-SCAN', 'foam_code_scan' => 'MAIN'],
        ]);

        $migration = require database_path('migrations/2026_10_20_020000_add_foam_alt_to_sch_wips_and_join_foam_scan_flag.php');
        $migration->up();

        $this->assertSame('NEW-ALT', DB::table('sch_wips')->where('id', 1)->value('foam_alt'));
        $this->assertNull(DB::table('sch_wips')->where('id', 2)->value('foam_alt'));
        $this->assertNull(DB::table('sch_wips')->where('id', 3)->value('foam_alt'));
        $this->assertTrue((bool) DB::table('join_foam_scans')->where('barcode_raw', 'ALT-SCAN')->value('is_alt'));
        $this->assertFalse((bool) DB::table('join_foam_scans')->where('barcode_raw', 'MAIN-SCAN')->value('is_alt'));

        $migration->down();

        $this->assertFalse(Schema::hasColumn('sch_wips', 'foam_alt'));
        $this->assertFalse(Schema::hasColumn('join_foam_scans', 'is_alt'));
    }
}
