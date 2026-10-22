<?php

namespace Tests\Feature;

use App\Http\Controllers\WarehouseWipController;
use App\Http\Controllers\WarehouseWipSummaryController;
use App\Models\JoinFoamScan;
use App\Models\SchWip;
use App\Models\WarehouseWip;
use App\Models\WarehouseWipMovement;
use App\Exports\WarehouseWipExport;
use App\Exports\WarehouseWipSummarySheet;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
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
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_wip_movements');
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
        $this->assertCount(2, $default->getData(true)['items']);
        $this->assertSame(1, $default->getData(true)['summary']['available_rolls']);
        $this->assertEquals(120, $default->getData(true)['summary']['available_qty']);

        $filtered = $controller->data(Request::create('/warehouse-wip/data', 'GET', [
            'start_date' => '2026-10-21',
            'status' => 'in_stock',
            'wip_code' => 'LWE24',
        ]));
        $this->assertCount(1, $filtered->getData(true)['items']);
        $this->assertSame($available->getKey(), $filtered->getData(true)['items'][0]['id']);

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

        $controller = app(WarehouseWipSummaryController::class);
        $data = $controller->data(Request::create('/warehouse-wip/summary/data'))->getData(true);
        $this->assertCount(1, $data['items']);
        $this->assertSame(2, $data['items'][0]['lot_count']);
        $this->assertSame(2, $data['items'][0]['available_rolls']);
        $this->assertEquals(420, $data['items'][0]['available_qty']);
        $this->assertSame(1, $data['items'][0]['exhausted_rolls']);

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

    /**
     * @param array<string, mixed> $attributes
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
}
