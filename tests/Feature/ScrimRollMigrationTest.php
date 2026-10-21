<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ScrimRollMigrationTest extends TestCase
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
            $table->string('scrim_code')->nullable();
        });
        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('wip_type')->default('REGULAR');
            $table->string('wip_code')->nullable();
            $table->string('scrim')->nullable();
        });
        Schema::create('warehouse_scrims', function (Blueprint $table): void {
            $table->id();
            $table->string('lot_production');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2);
            $table->timestamp('received_at');
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::create('scrim_receivings', function (Blueprint $table): void {
            $table->id();
            $table->string('lot_production');
        });
        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wip_schedule_item_id');
            $table->string('foam_code_scan');
        });
        Schema::create('join_foam_trial_usages', function (Blueprint $table): void {
            $table->id();
            $table->decimal('meter', 10, 2);
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_scrim_movements');
        Schema::dropIfExists('join_foam_trial_usages');
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('scrim_receivings');
        Schema::dropIfExists('warehouse_scrims');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_scrim_migration_backfills_regular_snapshots_and_one_in_movement_per_existing_roll(): void
    {
        DB::table('item_masters')->insert([
            ['id_barang' => 10, 'wip_code' => ' WIP-01 ', 'scrim_code' => 'OLD-CODE'],
            ['id_barang' => 20, 'wip_code' => 'wip-01', 'scrim_code' => 'NEW-CODE'],
        ]);
        DB::table('sch_wips')->insert([
            ['id' => 1, 'wip_type' => 'REGULAR', 'wip_code' => 'WIP-01'],
            ['id' => 2, 'wip_type' => 'TRIAL', 'wip_code' => 'TRIAL'],
            ['id' => 3, 'wip_type' => 'REGULAR', 'wip_code' => 'NO-MASTER'],
        ]);
        DB::table('warehouse_scrims')->insert([
            [
                'id' => 1,
                'lot_production' => 'LOT-A',
                'qty' => 507,
                'qty_remaining' => 27,
                'received_at' => '2026-10-01 08:00:00',
                'created_by' => null,
            ],
            [
                'id' => 2,
                'lot_production' => 'LOT-B',
                'qty' => 498,
                'qty_remaining' => 498,
                'received_at' => '2026-10-02 08:00:00',
                'created_by' => null,
            ],
        ]);

        $migration = require database_path('migrations/2026_10_21_000000_add_scrim_roll_tracking.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('sch_wips', 'scrim_code'));
        $this->assertTrue(Schema::hasColumn('warehouse_scrims', 'roll_no'));
        $this->assertTrue(Schema::hasColumn('scrim_receivings', 'roll_no'));
        $this->assertTrue(Schema::hasColumn('join_foam_scans', 'scrim_code_used'));
        $this->assertTrue(Schema::hasColumn('join_foam_trial_usages', 'scrim_shortage'));
        $this->assertSame('NEW-CODE', DB::table('sch_wips')->where('id', 1)->value('scrim_code'));
        $this->assertNull(DB::table('sch_wips')->where('id', 2)->value('scrim_code'));
        $this->assertNull(DB::table('sch_wips')->where('id', 3)->value('scrim_code'));
        $this->assertDatabaseCount('warehouse_scrim_movements', 2);
        $this->assertDatabaseHas('warehouse_scrim_movements', [
            'warehouse_scrim_id' => 1,
            'type' => 'in',
            'qty' => 507,
            'qty_before' => 0,
            'qty_after' => 507,
            'note' => 'Penerimaan awal (backfill).',
            'created_at' => '2026-10-01 08:00:00',
        ]);
    }
}
