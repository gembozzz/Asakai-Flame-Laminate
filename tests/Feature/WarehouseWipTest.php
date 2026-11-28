<?php

namespace Tests\Feature;

use App\Exports\WarehouseWipExport;
use App\Exports\WarehouseWipSummaryLotsSheet;
use App\Exports\WarehouseWipSummarySheet;
use App\Http\Controllers\WarehouseWipController;
use App\Http\Controllers\WarehouseWipSummaryController;
use App\Models\JoinFoamScan;
use App\Models\SchWip;
use App\Models\User;
use App\Models\WarehouseScrimMovement;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipMovement;
use App\Services\WarehouseWipService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WarehouseWipTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->string('wip_code')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('wip_code')->index();
            $table->unsignedBigInteger('sch_wip_id');
            $table->string('schwip_id');
            $table->string('wip_type')->default('REGULAR');
            $table->unsignedInteger('roll_no');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2);
            $table->string('lot_production');
            $table->string('location', 50)->nullable();
            $table->string('status', 20)->default('in_stock');
            $table->dateTime('produced_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_wip_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_wip_id');
            $table->string('type');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('reverses_movement_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wip_schedule_item_id');
            $table->string('foam_code_scan');
            $table->boolean('is_alt')->default(false);
            $table->double('aktual');
            $table->string('lot_produksi')->nullable();
            $table->unsignedBigInteger('warehouse_foam_id')->nullable();
            $table->unsignedBigInteger('warehouse_foam_movement_id')->nullable();
            $table->unsignedBigInteger('warehouse_wip_id')->nullable();
            $table->string('lot_looper')->nullable();
            $table->string('scrim_code_used')->nullable();
            $table->decimal('scrim_shortage', 10, 2)->default(0);
            $table->unsignedBigInteger('scanned_by')->nullable();
            $table->timestamp('scanned_at');
            $table->timestamps();
        });

        Schema::create('warehouse_wip_sources', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_wip_id');
            $table->unsignedBigInteger('join_foam_scan_id')->nullable();
            $table->unsignedBigInteger('join_foam_scan_id_snapshot');
            $table->timestamps();
        });

        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
            $table->string('lot_looper')->nullable();
            $table->string('lot_foaming')->nullable();
        });

        Schema::create('warehouse_scrims', function (Blueprint $table): void {
            $table->id();
            $table->string('scrim_code');
            $table->string('lot_production');
            $table->string('roll_no')->nullable();
        });

        Schema::create('warehouse_scrim_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_scrim_id');
            $table->string('type');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('reverses_movement_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });

        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });

        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_wip_movements');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('warehouse_scrim_movements');
        Schema::dropIfExists('warehouse_scrims');
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('warehouse_wip_sources');
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('warehouse_wips');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_warehouse_wip_data_filters_status_date_and_cancelled_rows(): void
    {
        $available = $this->createWip([
            'wip_code' => 'LWE24',
            'qty' => 240,
            'qty_remaining' => 120,
            'produced_at' => '2026-10-21 08:00:00',
        ]);
        $this->createWip([
            'wip_code' => 'LWE24',
            'qty' => 240,
            'qty_remaining' => 0,
            'produced_at' => '2026-10-20 08:00:00',
        ]);
        $cancelled = $this->createWip([
            'wip_code' => 'LWE24',
            'qty' => 240,
            'qty_remaining' => 240,
            'produced_at' => '2026-10-22 08:00:00',
        ]);
        $cancelled->cancel();
        $cancelled->save();

        $controller = app(WarehouseWipController::class);
        $default = $controller->data(Request::create('/warehouse-wip/data'));
        $this->assertCount(1, $default->getData(true)['items']);
        $this->assertSame(1, $default->getData(true)['summary']['available_rolls']);
        $this->assertEquals(120, $default->getData(true)['summary']['available_qty']);

        $filtered = $controller->data(Request::create('/warehouse-wip/data', 'GET', [
            'start_date' => '2026-10-21',
            'status' => 'in_stock',
            'wip_code' => 'LWE24',
        ]));
        $this->assertCount(1, $filtered->getData(true)['items']);
        $this->assertSame($available->getKey(), $filtered->getData(true)['items'][0]['id']);

        $empty = $controller->data(Request::create('/warehouse-wip/data', 'GET', [
            'stock' => 'empty',
        ]))->getData(true);
        $this->assertCount(1, $empty['items']);
        $this->assertSame('issued', $empty['items'][0]['status']);
        $this->assertCount(2, $controller->data(Request::create('/warehouse-wip/data', 'GET', [
            'stock' => 'all',
        ]))->getData(true)['items']);
        $this->assertCount(1, $controller->data(Request::create('/warehouse-wip/data', 'GET', [
            'status' => 'issued',
        ]))->getData(true)['items']);

        $includingCancelled = $controller->data(Request::create('/warehouse-wip/data', 'GET', [
            'show_cancelled' => '1',
        ]));
        $this->assertCount(3, $includingCancelled->getData(true)['items']);
        $this->assertSame('cancelled', $includingCancelled->getData(true)['items'][0]['status']);
    }

    public function test_warehouse_wip_summary_groups_codes_and_returns_lot_details(): void
    {
        $this->createWip([
            'wip_code' => 'LWE24',
            'lot_production' => '21102026',
            'qty' => 240,
            'qty_remaining' => 240,
            'produced_at' => '2026-10-21 08:00:00',
        ]);
        $this->createWip([
            'wip_code' => 'LWE24',
            'lot_production' => '21102026',
            'qty' => 240,
            'qty_remaining' => 0,
            'produced_at' => '2026-10-21 09:00:00',
        ]);
        $this->createWip([
            'wip_code' => 'LWE24',
            'lot_production' => '22102026',
            'qty' => 180,
            'qty_remaining' => 180,
            'produced_at' => '2026-10-22 08:00:00',
        ]);
        $this->createWip([
            'wip_code' => 'LWE25',
            'lot_production' => 'EMPTY-LOT',
            'qty' => 180,
            'qty_remaining' => 0,
            'status' => WarehouseWip::STATUS_ISSUED,
            'produced_at' => '2026-10-22 09:00:00',
        ]);

        $controller = app(WarehouseWipSummaryController::class);
        $data = $controller->data(Request::create('/warehouse-wip/summary/data'))->getData(true);
        $this->assertCount(1, $data['items']);
        $this->assertSame(2, $data['items'][0]['lot_count']);
        $this->assertSame(2, $data['items'][0]['available_rolls']);
        $this->assertEquals(420, $data['items'][0]['available_qty']);
        $this->assertSame(1, $data['items'][0]['exhausted_rolls']);
        $this->assertSame(1, $data['summary']['wip_codes']);

        $empty = $controller->data(Request::create('/warehouse-wip/summary/data', 'GET', [
            'stock' => 'empty',
        ]))->getData(true);
        $this->assertCount(1, $empty['items']);
        $this->assertSame('LWE25', $empty['items'][0]['wip_code']);
        $this->assertSame(0, $empty['summary']['available_rolls']);
        $this->assertSame(1, $empty['summary']['exhausted_rolls']);

        $all = $controller->data(Request::create('/warehouse-wip/summary/data', 'GET', [
            'stock' => 'all',
        ]))->getData(true);
        $this->assertCount(2, $all['items']);

        $this->assertSame(['LWE25'], (new WarehouseWipSummarySheet(['stock' => 'empty']))
            ->query()
            ->pluck('wip_code')
            ->all());
        $this->assertSame(['LWE25'], (new WarehouseWipSummaryLotsSheet(['stock' => 'empty']))
            ->query()
            ->pluck('wip_code')
            ->unique()
            ->all());

        $detail = $controller->detail(Request::create('/warehouse-wip/summary/detail', 'GET', [
            'wip_code' => 'LWE24',
            'start_date' => '2026-10-22',
        ]))->getData(true);
        $this->assertCount(1, $detail['lots']);
        $this->assertSame('22102026', $detail['lots'][0]['lot_production']);
        $this->assertEquals(180, $detail['lots'][0]['available_qty']);
    }

    public function test_warehouse_wip_movement_reference_is_human_readable_and_exports_keep_expected_columns(): void
    {
        $schedule = SchWip::query()->create(['schwip_id' => 'wip-261019', 'wip_code' => 'LWE24']);
        $wip = $this->createWip([
            'wip_code' => 'LWE24',
            'sch_wip_id' => $schedule->getKey(),
            'schwip_id' => 'wip-261019',
            'roll_no' => 1,
            'qty' => 240,
            'qty_remaining' => 240,
        ]);
        WarehouseWipMovement::query()->create([
            'warehouse_wip_id' => $wip->getKey(),
            'type' => WarehouseWipMovement::TYPE_IN,
            'qty' => 240,
            'qty_before' => 0,
            'qty_after' => 240,
            'reference_type' => (new JoinFoamScan)->getMorphClass(),
            'reference_id' => 12,
            'note' => 'Terbentuk dari 2 scan Join Foam.',
            'created_at' => now(),
        ]);

        $history = app(WarehouseWipController::class)->movements($wip->getKey())->getData(true);
        $this->assertSame('Join Foam · wip-261019 · LWE24', $history['movements'][0]['reference']);
        $this->assertSame('Masuk', $history['movements'][0]['type']);

        $export = new WarehouseWipExport([]);
        $this->assertSame('WIP Code', $export->headings()[1]);
        $this->assertSame('Tersedia', $export->map($wip)[8]);
        $this->assertSame('WIP Code', (new WarehouseWipSummarySheet([]))->headings()[1]);
    }

    public function test_warehouse_wip_materials_shows_foam_and_net_scrim_by_source_roll(): void
    {
        $schedule = SchWip::query()->create(['schwip_id' => 'wip-261019', 'wip_code' => 'LWE24']);
        $wip = $this->createWip([
            'sch_wip_id' => $schedule->getKey(),
            'schwip_id' => 'wip-261019',
            'qty' => 30,
        ]);
        DB::table('warehouse_foams')->insert([
            ['id' => 1, 'lot_looper' => 'LOOP-1', 'lot_foaming' => 'FOAM-LOT-1'],
            ['id' => 2, 'lot_looper' => 'LOOP-2', 'lot_foaming' => 'FOAM-LOT-2'],
        ]);
        DB::table('warehouse_scrims')->insert([
            ['id' => 1, 'scrim_code' => 'SCR-1', 'lot_production' => 'SCR-LOT-1', 'roll_no' => '01'],
            ['id' => 2, 'scrim_code' => 'SCR-1', 'lot_production' => 'SCR-LOT-2', 'roll_no' => '02'],
        ]);
        $scanIds = $this->insertSourceScans($wip, [
            ['foam_code_scan' => 'FOAM-A', 'aktual' => 12.5, 'warehouse_foam_id' => 1, 'scanned_at' => '2026-10-21 08:00:00'],
            ['foam_code_scan' => 'FOAM-B', 'aktual' => 17.5, 'warehouse_foam_id' => 2, 'is_alt' => true, 'scanned_at' => '2026-10-21 08:05:00'],
        ]);
        $outOne = $this->insertScrimMovement(1, WarehouseScrimMovement::TYPE_OUT, 5, $scanIds[0]);
        $this->insertScrimMovement(2, WarehouseScrimMovement::TYPE_OUT, 7, $scanIds[0]);
        $this->insertScrimMovement(1, WarehouseScrimMovement::TYPE_OUT, 8, $scanIds[1]);
        $this->insertScrimMovement(1, WarehouseScrimMovement::TYPE_REVERSE, 2, $scanIds[0], $outOne);

        $data = app(WarehouseWipController::class)->materials($wip->getKey())->getData(true);

        $this->assertCount(2, $data['foam']);
        $this->assertSame('FOAM-A', $data['foam'][0]['foam_code_scan']);
        $this->assertSame('LOOP-1', $data['foam'][0]['lot_looper']);
        $this->assertSame('FOAM-LOT-1', $data['foam'][0]['lot_foaming']);
        $this->assertTrue($data['foam'][1]['is_alt']);
        $this->assertCount(2, $data['scrim']);
        $this->assertEquals(11, $data['scrim'][0]['meters_used']);
        $this->assertEquals(7, $data['scrim'][1]['meters_used']);
        $this->assertEquals(30, $data['totals']['foam_meters']);
        $this->assertEquals(18, $data['totals']['scrim_meters']);
        $this->assertEquals(12, $data['totals']['difference']);
        $this->assertSame('wip-261019', $data['wip']['schedule']);
        $this->assertSame([], $data['warnings']);
    }

    public function test_warehouse_wip_materials_warns_for_old_scans_and_handles_roll_without_sources(): void
    {
        $wip = $this->createWip([]);
        $scanId = $this->insertSourceScans($wip, [[
            'foam_code_scan' => 'OLD-FOAM',
            'aktual' => 10,
            'scrim_shortage' => 2.5,
            'scanned_at' => '2026-10-21 08:00:00',
        ]])[0];

        $data = app(WarehouseWipController::class)->materials($wip->getKey())->getData(true);
        $this->assertSame(2, count($data['warnings']));
        $this->assertSame(['shortage', 'missing_movement'], array_column($data['warnings'], 'type'));
        $this->assertSame($scanId, $data['foam'][0]['id']);
        $this->assertSame([], $data['scrim']);

        $emptyWip = $this->createWip(['roll_no' => 2]);
        $emptyWip->cancel();
        $emptyWip->save();
        $empty = app(WarehouseWipController::class)->materials($emptyWip->getKey())->getData(true);
        $this->assertSame([], $empty['foam']);
        $this->assertSame([], $empty['scrim']);
        $this->assertSame('Data sumber scan tidak tersedia untuk roll WIP ini.', $empty['message']);
    }

    public function test_warehouse_wip_materials_uses_fixed_number_of_queries_for_many_sources(): void
    {
        $wip = $this->createWip([]);
        DB::table('warehouse_foams')->insert([
            'id' => 1,
            'lot_looper' => 'LOOP-1',
            'lot_foaming' => 'FOAM-LOT-1',
        ]);
        DB::table('warehouse_scrims')->insert([
            'id' => 1,
            'scrim_code' => 'SCR-1',
            'lot_production' => 'SCR-LOT-1',
            'roll_no' => '01',
        ]);
        $scanIds = $this->insertSourceScans($wip, [
            ['foam_code_scan' => 'FOAM-A', 'aktual' => 1, 'warehouse_foam_id' => 1, 'scanned_at' => '2026-10-21 08:00:00'],
            ['foam_code_scan' => 'FOAM-B', 'aktual' => 1, 'warehouse_foam_id' => 1, 'scanned_at' => '2026-10-21 08:01:00'],
            ['foam_code_scan' => 'FOAM-C', 'aktual' => 1, 'warehouse_foam_id' => 1, 'scanned_at' => '2026-10-21 08:02:00'],
        ]);
        foreach ($scanIds as $scanId) {
            $this->insertScrimMovement(1, WarehouseScrimMovement::TYPE_OUT, 1, $scanId);
        }
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        app(WarehouseWipController::class)->materials($wip->getKey());

        $this->assertSame(7, $queries);
    }

    public function test_warehouse_wip_materials_returns_forbidden_without_view_permission(): void
    {
        DB::table('permissions')->insert([
            'name' => 'warehouse-wip.view',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = new User;
        $user->setAttribute('id', 99);
        $user->exists = true;

        $this->actingAs($user)
            ->getJson(route('warehouse-wip.materials', ['id' => 1]))
            ->assertForbidden();
    }

    public function test_stock_correction_records_adjustment_and_rejects_cancelled_wip(): void
    {
        $wip = $this->createWip(['qty' => 240, 'qty_remaining' => 200]);
        $corrected = app(WarehouseWipService::class)->correctQuantity(
            $wip,
            195,
            'Hasil hitung fisik',
            1,
        );

        $this->assertSame(195.0, (float) $corrected->fresh()->qty_remaining);
        $this->assertDatabaseHas('warehouse_wip_movements', [
            'warehouse_wip_id' => $wip->id,
            'type' => 'adjustment',
            'qty' => -5,
            'qty_before' => 200,
            'qty_after' => 195,
            'note' => 'Koreksi stok warehouse: Hasil hitung fisik',
            'user_id' => 1,
        ]);

        $cancelled = $this->createWip(['qty_remaining' => 0, 'sch_wip_id' => 50]);
        $cancelled->cancel();
        $cancelled->save();
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(WarehouseWipService::class)->correctQuantity($cancelled, 100, 'Hasil hitung', 1);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createWip(array $attributes): WarehouseWip
    {
        static $scheduleId = 1;
        $defaults = [
            'wip_code' => 'LWE24',
            'sch_wip_id' => $scheduleId++,
            'schwip_id' => 'wip-261019',
            'wip_type' => 'REGULAR',
            'roll_no' => 1,
            'qty' => 240,
            'qty_remaining' => 240,
            'lot_production' => '21102026',
            'location' => null,
            'produced_at' => '2026-10-21 08:00:00',
        ];
        $wip = WarehouseWip::query()->create(array_merge($defaults, $attributes));

        if ((float) $wip->qty_remaining <= 0) {
            $wip->save();
        }

        return $wip;
    }

    /**
     * @param  array<int, array<string, mixed>>  $scans
     * @return array<int, int>
     */
    private function insertSourceScans(WarehouseWip $wip, array $scans): array
    {
        $ids = [];
        foreach ($scans as $scan) {
            $id = DB::table('join_foam_scans')->insertGetId(array_merge([
                'wip_schedule_item_id' => $wip->sch_wip_id,
                'foam_code_scan' => 'FOAM',
                'is_alt' => false,
                'aktual' => 1,
                'lot_produksi' => 'FOAM-LOT',
                'warehouse_foam_id' => null,
                'warehouse_foam_movement_id' => null,
                'warehouse_wip_id' => $wip->getKey(),
                'lot_looper' => null,
                'scrim_code_used' => 'SCR-1',
                'scrim_shortage' => 0,
                'scanned_by' => null,
                'scanned_at' => '2026-10-21 08:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ], $scan));
            DB::table('warehouse_wip_sources')->insert([
                'warehouse_wip_id' => $wip->getKey(),
                'join_foam_scan_id' => $id,
                'join_foam_scan_id_snapshot' => $id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $ids[] = $id;
        }

        return $ids;
    }

    private function insertScrimMovement(
        int $scrimId,
        string $type,
        float $quantity,
        int $scanId,
        ?int $reversesMovementId = null,
    ): int {
        return DB::table('warehouse_scrim_movements')->insertGetId([
            'warehouse_scrim_id' => $scrimId,
            'type' => $type,
            'qty' => $quantity,
            'qty_before' => 100,
            'qty_after' => 100 - $quantity,
            'reference_type' => (new JoinFoamScan)->getMorphClass(),
            'reference_id' => $scanId,
            'reverses_movement_id' => $reversesMovementId,
            'note' => null,
            'user_id' => null,
            'created_at' => now(),
        ]);
    }
}
