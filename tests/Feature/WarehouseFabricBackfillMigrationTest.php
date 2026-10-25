<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WarehouseFabricBackfillMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('fabric_receivings', function (Blueprint $table): void {
            $table->id();
            $table->string('fabric_code');
            $table->string('fabric');
            $table->string('color');
            $table->string('lot_production');
            $table->string('roll_no', 50)->nullable();
            $table->decimal('qty', 10, 2);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_fabric_movements');
        Schema::dropIfExists('warehouse_fabrics');
        Schema::dropIfExists('fabric_receivings');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_existing_receivings_are_backfilled_as_rolls_with_inbound_movements(): void
    {
        DB::table('fabric_receivings')->insert([
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
            'lot_production' => 'LOT-001',
            'roll_no' => 'R-01',
            'qty' => 80,
            'created_by' => null,
            'created_at' => '2026-01-01 08:00:00',
            'updated_at' => '2026-01-01 08:00:00',
        ]);

        $migration = require database_path(
            'migrations/2026_10_24_000001_create_warehouse_fabrics_tables.php'
        );
        $migration->up();

        $this->assertDatabaseHas('warehouse_fabrics', [
            'fabric_receiving_id' => 1,
            'fabric_code' => 'FABRIC-001',
            'color' => 'NAVY',
            'qty' => 80,
            'qty_remaining' => 80,
            'status' => 'in_stock',
        ]);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => 1,
            'type' => 'in',
            'qty' => 80,
            'qty_before' => 0,
            'qty_after' => 80,
        ]);
    }
}
