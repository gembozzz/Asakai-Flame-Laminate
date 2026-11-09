<?php

namespace Tests\Feature;

use App\Services\QualityProductionSpecification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QualityProductionTypeMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            foreach (QualityProductionSpecification::ITEM_FIELDS as $field) {
                $table->string($field)->nullable();
            }
        });

        foreach (['internal_rejects', 'outflow_defects'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table): void {
                $table->id();
                $table->string('id_barang');
                $table->foreign('id_barang')->references('id_barang')->on('item_masters')
                    ->cascadeOnUpdate()->restrictOnDelete();
            });
        }
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('outflow_defects');
        Schema::dropIfExists('internal_rejects');
        Schema::dropIfExists('item_masters');

        parent::tearDown();
    }

    public function test_it_defaults_legacy_rows_to_regular_and_backfills_snapshots_from_item_master(): void
    {
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-1',
            'customer' => 'Master Customer',
            'model' => 'Master Model',
            'fabric_code' => 'FC-1',
            'fabric' => 'Master Fabric',
            'color' => 'Blue',
        ]);
        DB::table('internal_rejects')->insert(['id' => 1, 'id_barang' => 'ITEM-1']);
        DB::table('outflow_defects')->insert(['id' => 1, 'id_barang' => 'ITEM-1']);

        $migration = require base_path(
            'database/migrations/2026_11_06_000000_add_production_type_and_item_snapshots_to_quality_defects.php',
        );
        $migration->up();

        foreach (['internal_rejects', 'outflow_defects'] as $tableName) {
            $this->assertDatabaseHas($tableName, [
                'id' => 1,
                'production_type' => 'regular',
                'item_customer' => 'Master Customer',
                'item_model' => 'Master Model',
                'item_fabric_code' => 'FC-1',
                'item_fabric' => 'Master Fabric',
                'item_color' => 'Blue',
            ]);
            $this->assertTrue(Schema::hasColumn($tableName, 'item_wip_code'));
            $itemColumn = collect(Schema::getColumns($tableName))->firstWhere('name', 'id_barang');
            $this->assertTrue($itemColumn['nullable']);
            $this->assertCount(1, Schema::getForeignKeys($tableName));
        }
    }
}
