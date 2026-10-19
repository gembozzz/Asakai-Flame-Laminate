<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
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
        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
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
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('join_foam_trial_usages');
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('warehouse_foam_movements');
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('sch_wips');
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
}
