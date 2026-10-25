<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FabricCodeMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('model')->nullable();
            $table->string('fabric')->nullable();
        });

        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('id_barang');
            $table->string('model')->nullable();
            $table->string('fabric')->nullable();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('sch_prods');
        Schema::dropIfExists('item_masters');

        parent::tearDown();
    }

    public function test_fabric_code_migration_and_delayed_backfill_work_on_sqlite(): void
    {
        $migration = require database_path(
            'migrations/2026_10_23_000000_add_fabric_code_to_item_masters_and_sch_prods.php'
        );
        $migration->up();

        $this->assertTrue(Schema::hasColumn('item_masters', 'fabric_code'));
        $this->assertTrue(Schema::hasColumn('sch_prods', 'fabric_code'));

        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-1',
            'fabric_code' => 'FABRIC-1',
        ]);
        DB::table('sch_prods')->insert([
            'id_barang' => 'ITEM-1',
            'fabric_code' => null,
        ]);

        $this->assertSame(0, Artisan::call('sch-prod:backfill-fabric-code'));
        $this->assertSame('FABRIC-1', DB::table('sch_prods')->value('fabric_code'));

        $migration->down();

        $this->assertFalse(Schema::hasColumn('item_masters', 'fabric_code'));
        $this->assertFalse(Schema::hasColumn('sch_prods', 'fabric_code'));
    }
}
