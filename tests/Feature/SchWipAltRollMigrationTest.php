<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchWipAltRollMigrationTest extends TestCase
{
    public function test_migration_adds_alt_roll_fields_and_backfills_alt_scan_counts(): void
    {
        $originalConnection = DB::getDefaultConnection();
        config()->set('database.connections.sch_wip_alt_migration_test', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        DB::purge('sch_wip_alt_migration_test');
        DB::setDefaultConnection('sch_wip_alt_migration_test');

        try {
            Schema::create('sch_wips', function (Blueprint $table): void {
                $table->id();
                $table->unsignedInteger('roll')->nullable();
                $table->unsignedInteger('actual_roll')->default(0);
                $table->string('foam_alt')->nullable();
                $table->decimal('meter', 12, 3)->nullable();
            });
            Schema::create('join_foam_scans', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('wip_schedule_item_id');
                $table->boolean('is_alt')->default(false);
            });

            DB::table('sch_wips')->insert([
                ['id' => 1, 'roll' => 4, 'actual_roll' => 2, 'foam_alt' => 'ALT-A', 'meter' => 900],
                ['id' => 2, 'roll' => 2, 'actual_roll' => 1, 'foam_alt' => 'ALT-B', 'meter' => 300],
            ]);
            DB::table('join_foam_scans')->insert([
                ['wip_schedule_item_id' => 1, 'is_alt' => true],
                ['wip_schedule_item_id' => 1, 'is_alt' => false],
                ['wip_schedule_item_id' => 1, 'is_alt' => true],
                ['wip_schedule_item_id' => 2, 'is_alt' => false],
            ]);

            $migration = require database_path('migrations/2026_10_25_000000_add_alt_roll_tracking_to_sch_wips.php');
            $migration->up();

            $first = DB::table('sch_wips')->where('id', 1)->first();
            $second = DB::table('sch_wips')->where('id', 2)->first();
            $this->assertSame(0, (int) $first->roll_alt);
            $this->assertNull($first->qty_foam_alt);
            $this->assertSame(2, (int) $first->actual_roll_alt);
            $this->assertSame(0, (int) $second->actual_roll_alt);
            $this->assertSame(4, (int) $first->roll);
            $this->assertSame('900', (string) $first->meter);

            $migration->down();
            $this->assertFalse(Schema::hasColumn('sch_wips', 'roll_alt'));
            $this->assertFalse(Schema::hasColumn('sch_wips', 'qty_foam_alt'));
            $this->assertFalse(Schema::hasColumn('sch_wips', 'actual_roll_alt'));
        } finally {
            DB::setDefaultConnection($originalConnection);
            DB::purge('sch_wip_alt_migration_test');
        }
    }
}
