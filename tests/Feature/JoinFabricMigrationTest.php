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
        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id')->unique();
            $table->date('schedule_date')->nullable();
            $table->string('shift')->nullable();
        });
        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id')->nullable();
            $table->uuid('product_uid')->nullable();
            $table->unsignedInteger('no_urut')->nullable();
            $table->string('row_type')->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->decimal('meter', 12, 2)->nullable();
            $table->unsignedInteger('preparation_menit')->default(0);
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('time_status')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
        });
        Schema::create('sch_prod_segments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
            $table->unsignedInteger('seq');
            $table->string('segment_type')->nullable();
            $table->time('start_time');
            $table->time('finish_time');
            $table->decimal('meter', 10, 2)->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->unsignedInteger('preparation_minutes')->default(0);
            $table->unsignedInteger('process_minutes')->default(0);
            $table->unsignedInteger('duration_minutes')->default(0);
            $table->timestamps();
        });
        Schema::create('warehouse_fabrics', function (Blueprint $table): void {
            $table->id();
        });

        $migration = require database_path('migrations/2026_10_27_000002_create_join_fabric_scans_table.php');
        $migration->up();
        $auditMigration = require database_path('migrations/2026_10_27_000003_add_canceled_slot_no_to_join_fabric_scans_table.php');
        $auditMigration->up();
        $repairMigration = require database_path('migrations/2026_10_28_000000_add_repair_scans_to_join_fabric.php');
        $repairMigration->up();
        $manualUsageMigration = require database_path('migrations/2026_11_14_000001_add_manual_usage_notes_to_join_fabric_scans.php');
        $manualUsageMigration->up();
        Schema::create('warehouse_finish_goods', function (Blueprint $table): void {
            $table->id();
        });
        Schema::create('finish_good_movements', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 16);
        });
        $scanTriggeredRepairMigration = require database_path('migrations/2026_11_20_000001_add_scan_triggered_join_fabric_repairs.php');
        $scanTriggeredRepairMigration->up();
        $headerId = \Illuminate\Support\Facades\DB::table('sch_prod_headers')->insertGetId([
            'prod_id' => 'prod-migration-r0',
            'schedule_date' => '2026-10-28',
            'shift' => 'Shift 1',
        ]);
        $productId = \Illuminate\Support\Facades\DB::table('sch_prods')->insertGetId([
            'schprod_id' => 'prod-migration-r0',
            'product_uid' => (string) \Illuminate\Support\Str::uuid(),
            'no_urut' => 1,
            'row_type' => 'product',
            'roll' => 3,
            'meter' => 60,
            'preparation_menit' => 5,
            'created_by' => null,
        ]);
        $segmentId = \Illuminate\Support\Facades\DB::table('sch_prod_segments')->insertGetId([
            'sch_prod_id' => $productId,
            'seq' => 1,
            'segment_type' => 'process',
            'start_time' => '07:30:00',
            'finish_time' => '08:30:00',
            'meter' => 60,
            'roll' => 3,
            'preparation_minutes' => 5,
            'process_minutes' => 55,
            'duration_minutes' => 60,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sliceMigration = require database_path('migrations/2026_10_29_000000_create_sch_prod_slices_and_urgent_logs.php');
        $sliceMigration->up();
        $versionMigration = require database_path('migrations/2026_10_29_000001_add_schedule_version_to_sch_prod_headers.php');
        $versionMigration->up();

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
            'scan_type',
            'repair_of_scan_id',
            'repair_header_id',
            'notes',
        ]));
        $this->assertContains(Schema::getColumnType('join_fabric_scans', 'qty_fabric'), ['decimal', 'numeric']);
        $this->assertTrue(Schema::hasColumns('join_fabric_scans', [
            'remark',
            'repair_qty',
            'repair_note',
            'repair_seq',
            'repair_of_scan_id',
            'deleted_at',
        ]));
        $this->assertTrue(Schema::hasColumns('finish_good_movements', [
            'repair_scan_id',
            'repair_origin_fg_id',
            'voided_at',
            'voided_by',
        ]));
        $slice = \Illuminate\Support\Facades\DB::table('sch_prod_slices')->first();
        $this->assertSame($headerId, (int) $slice->sch_prod_header_id);
        $this->assertSame($productId, (int) $slice->sch_prod_id);
        $this->assertSame(3, (int) $slice->slot_end);
        $this->assertSame($slice->id, \Illuminate\Support\Facades\DB::table('sch_prod_segments')
            ->where('id', $segmentId)
            ->value('sch_prod_slice_id'));

        $versionMigration->down();
        $sliceMigration->down();
        $this->assertFalse(Schema::hasTable('sch_prod_slices'));
        $scanTriggeredRepairMigration->down();
        $this->assertFalse(Schema::hasColumn('join_fabric_scans', 'remark'));
        $manualUsageMigration->down();
        $this->assertFalse(Schema::hasColumn('join_fabric_scans', 'notes'));
        $repairMigration->down();
        $this->assertFalse(Schema::hasColumn('join_fabric_scans', 'repair_header_id'));
    }
}
