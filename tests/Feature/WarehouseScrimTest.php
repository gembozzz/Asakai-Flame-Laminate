<?php

namespace Tests\Feature;

use App\Http\Controllers\WarehouseScrimController;
use App\Exports\WarehouseScrimExport;
use App\Models\JoinFoamScan;
use App\Models\SchWip;
use App\Models\User;
use App\Models\WarehouseScrim;
use App\Services\WarehouseScrimStockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class WarehouseScrimTest extends TestCase
{
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('warehouse_scrims', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('scrim_receiving_id')->unique();
            $table->string('scrim_code');
            $table->string('scrim_type');
            $table->decimal('scrim_width', 10, 2);
            $table->string('lot_production');
            $table->string('roll_no', 50)->nullable();
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('warehouse_scrim_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_scrim_id');
            $table->string('type', 20);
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
        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->string('wip_code')->nullable();
        });
        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wip_schedule_item_id');
            $table->string('scrim_code_used')->nullable();
        });

        $this->operator = User::query()->create([
            'name' => 'Warehouse Scrim Operator',
            'username' => 'warehouse-scrim-operator',
            'email' => 'warehouse-scrim-operator@example.test',
            'password' => 'password',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('warehouse_scrim_movements');
        Schema::dropIfExists('warehouse_scrims');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_data_filters_rows_and_reports_unfiltered_stock_totals(): void
    {
        $this->createScrim(1, 'SCRIM-A', 'KNIT', 'LOT-A', 100, 60, 'in_stock', now());
        $this->createScrim(2, 'SCRIM-A', 'KNIT', 'LOT-B', 50, 0, 'issued', now()->subDay());
        $this->createScrim(3, 'SCRIM-B', 'WOVEN', 'LOT-C', 20, 20, 'in_stock', now());

        $response = app(WarehouseScrimController::class)->data(Request::create('/warehouse-scrim/data', 'GET', [
            'status' => 'in_stock',
            'scrim_code' => 'SCRIM-A',
        ]));
        $data = $response->getData(true);

        $this->assertCount(1, $data['items']);
        $this->assertTrue($data['items'][0]['is_partial']);
        $this->assertSame(2, $data['summary']['available_count']);
        $this->assertEquals(80.0, $data['summary']['available_qty']);
        $this->assertSame(1, $data['summary']['exhausted_count']);
    }

    public function test_location_update_validates_and_saves_the_location(): void
    {
        $scrim = $this->createScrim(1, 'SCRIM-A', 'KNIT', 'LOT-A', 100, 100, 'in_stock', now());
        $request = Request::create('/warehouse-scrim/1/location', 'PUT', ['location' => 'A-01']);

        $response = app(WarehouseScrimController::class)->updateLocation($request, $scrim->id);

        $this->assertSame('A-01', $response->getData(true)['item']['location']);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $scrim->id, 'location' => 'A-01']);
    }

    public function test_stock_correction_records_the_difference_as_an_adjustment(): void
    {
        $scrim = $this->createScrim(1, 'SCRIM-A', 'KNIT', 'LOT-A', 100, 60, 'in_stock', now());

        $corrected = app(WarehouseScrimStockService::class)->correctQuantity(
            $scrim,
            55,
            'Hasil hitung fisik',
            $this->operator->id,
        );

        $this->assertSame(55.0, (float) $corrected->fresh()->qty_remaining);
        $this->assertDatabaseHas('warehouse_scrim_movements', [
            'warehouse_scrim_id' => $scrim->id,
            'type' => 'adjustment',
            'qty' => -5,
            'qty_before' => 60,
            'qty_after' => 55,
            'note' => 'Koreksi stok warehouse: Hasil hitung fisik',
            'user_id' => $this->operator->id,
        ]);
    }

    public function test_export_has_the_same_column_order_as_the_warehouse_table(): void
    {
        Excel::fake();
        $controller = app(WarehouseScrimController::class);
        $controller->export(Request::create('/warehouse-scrim/export', 'GET', [
            'status' => 'in_stock',
        ]));

        Excel::assertDownloaded('warehouse-scrim.xlsx', function (WarehouseScrimExport $export): bool {
            return $export->headings() === [
                'No.',
                'Scrim Code',
                'Scrim Type',
                'Scrim Width',
                'Roll Production',
                'No. Roll',
                'Qty',
                'Qty Sisa',
                'Lokasi',
                'Status',
                'Tanggal Masuk',
                'Sumber',
                'Aksi',
            ];
        });
    }

    public function test_movement_history_uses_a_readable_join_foam_reference(): void
    {
        $roll = $this->createScrim(1, 'SCRIM-A', 'KNIT', 'LOT-A', 100, 60, 'in_stock', now());
        $itemId = DB::table('sch_wips')->insertGetId([
            'schwip_id' => 'wip-261019',
            'wip_code' => 'GMA06',
        ]);
        $scanId = DB::table('join_foam_scans')->insertGetId([
            'wip_schedule_item_id' => $itemId,
            'scrim_code_used' => 'SCRIM-A',
        ]);
        DB::table('warehouse_scrim_movements')->insert([
            'warehouse_scrim_id' => $roll->id,
            'type' => 'out',
            'qty' => 40,
            'qty_before' => 100,
            'qty_after' => 60,
            'reference_type' => (new JoinFoamScan)->getMorphClass(),
            'reference_id' => $scanId,
            'note' => 'Join Foam · wip-261019 · SCRIM-A',
            'user_id' => $this->operator->id,
            'created_at' => now(),
        ]);

        $response = app(WarehouseScrimController::class)->movements($roll->id)->getData(true);

        $this->assertSame('Keluar', $response['movements'][0]['type']);
        $this->assertSame('Join Foam · wip-261019 · SCRIM-A', $response['movements'][0]['reference']);
        $this->assertEquals(100.0, $response['movements'][0]['qty_before']);
        $this->assertEquals(60.0, $response['movements'][0]['qty_after']);
        $this->assertSame('Warehouse Scrim Operator', $response['movements'][0]['user']);
    }

    private function createScrim(
        int $receivingId,
        string $code,
        string $type,
        string $lot,
        float $qty,
        float $remaining,
        string $status,
        \Illuminate\Support\Carbon $receivedAt,
    ): WarehouseScrim {
        return WarehouseScrim::query()->create([
            'scrim_receiving_id' => $receivingId,
            'scrim_code' => $code,
            'scrim_type' => $type,
            'scrim_width' => 120,
            'lot_production' => $lot,
            'qty' => $qty,
            'qty_remaining' => $remaining,
            'status' => $status,
            'received_at' => $receivedAt,
        ]);
    }
}
