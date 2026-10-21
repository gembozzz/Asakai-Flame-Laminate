<?php

namespace Tests\Feature;

use App\Http\Controllers\WarehouseScrimSummaryController;
use App\Models\User;
use App\Models\WarehouseScrim;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class WarehouseScrimSummaryTest extends TestCase
{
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
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_scrims');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_summary_groups_by_code_type_and_width_and_returns_detail_per_roll(): void
    {
        $this->createScrim(1, 'SCRIM-A', 'KNIT', 120, 'LOT-1', 80, 50, 'in_stock', now()->subDays(2));
        $this->createScrim(2, 'SCRIM-A', 'KNIT', 120, 'LOT-1', 40, 40, 'in_stock', now());
        $this->createScrim(3, 'SCRIM-A', 'KNIT', 120, 'LOT-2', 60, 0, 'issued', now()->subDay());
        $this->createScrim(4, 'SCRIM-A', 'WOVEN', 120, 'LOT-3', 30, 30, 'in_stock', now());

        $controller = app(WarehouseScrimSummaryController::class);
        $response = $controller->data(Request::create('/warehouse-scrim/summary/data', 'GET'));
        $data = $response->getData(true);

        $this->assertCount(2, $data['items']);
        $this->assertSame('KNIT', $data['items'][0]['scrim_type']);
        $this->assertSame(3, $data['items'][0]['roll_count']);
        $this->assertSame(2, $data['items'][0]['available_count']);
        $this->assertEquals(90.0, $data['items'][0]['available_qty']);
        $this->assertSame(1, $data['items'][0]['exhausted_count']);
        $this->assertSame(3, $data['summary']['available_count']);
        $this->assertEquals(120.0, $data['summary']['available_qty']);
        $this->assertSame(1, $data['summary']['exhausted_count']);

        $detail = $controller->detail(Request::create('/warehouse-scrim/summary/detail', 'GET', [
            'scrim_code' => 'SCRIM-A',
            'scrim_type' => 'KNIT',
            'scrim_width' => '120.00',
        ]))->getData(true);

        $this->assertCount(3, $detail['rolls']);
        $this->assertSame('LOT-1', $detail['rolls'][0]['lot_production']);
        $this->assertEquals(50.0, $detail['rolls'][0]['available_qty']);
        $this->assertSame(1, $detail['rolls'][2]['exhausted_count']);
    }

    public function test_summary_export_contains_both_summary_and_lot_sheets(): void
    {
        Excel::fake();
        $controller = app(WarehouseScrimSummaryController::class);
        $controller->export(Request::create('/warehouse-scrim/summary/export', 'GET'));

        Excel::assertDownloaded('warehouse-scrim-summary.xlsx', fn ($export): bool => count($export->sheets()) === 2);
    }

    private function createScrim(
        int $receivingId,
        string $code,
        string $type,
        float $width,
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
            'scrim_width' => $width,
            'lot_production' => $lot,
            'qty' => $qty,
            'qty_remaining' => $remaining,
            'status' => $status,
            'received_at' => $receivedAt,
        ]);
    }
}
