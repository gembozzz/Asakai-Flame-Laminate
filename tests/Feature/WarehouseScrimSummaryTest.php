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
            $table->unsignedBigInteger('scrim_receiving_id')->nullable()->unique();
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
            $table->string('source', 20)->default('manual');
            $table->timestamp('auto_created_at')->nullable();
            $table->unsignedBigInteger('auto_created_by')->nullable();
            $table->unsignedBigInteger('auto_ref')->nullable();
            $table->string('auto_key', 64)->nullable()->unique();
            $table->timestamp('completed_at')->nullable();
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
        Schema::create('app_settings', function (Blueprint $table): void {
            $table->string('key', 100)->primary();
            $table->text('value');
            $table->timestamps();
        });

        $this->operator = User::query()->create([
            'name' => 'Scrim Summary Operator',
            'username' => 'scrim-summary-operator',
            'email' => 'scrim-summary-operator@example.test',
            'password' => 'password',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('warehouse_scrim_movements');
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

    public function test_summary_stock_correction_adds_and_removes_rolls_and_persists_thresholds(): void
    {
        $existing = $this->createScrim(1, 'SCRIM-A', 'KNIT', 120, 'LOT-1', 80, 60, 'in_stock', now());
        $controller = app(WarehouseScrimSummaryController::class);
        $payload = [
            'scrim_code' => 'SCRIM-A',
            'scrim_type' => 'KNIT',
            'scrim_width' => '120.00',
            'action' => 'add',
            'quantity' => '25.50',
            'lot_production' => 'LOT-MANUAL',
            'roll_no' => 'R-9',
            'reason' => 'Hasil stock taking',
        ];
        $request = Request::create('/warehouse-scrim/summary/correct', 'POST', $payload);
        $request->setUserResolver(fn () => $this->operator);
        $controller->correct($request);

        $added = WarehouseScrim::query()->where('lot_production', 'LOT-MANUAL')->sole();
        $this->assertSame('25.50', $added->qty_remaining);
        $this->assertDatabaseHas('warehouse_scrim_movements', [
            'warehouse_scrim_id' => $added->id,
            'type' => 'in',
            'qty' => 25.5,
            'qty_before' => 0,
            'qty_after' => 25.5,
        ]);

        $removeRequest = Request::create('/warehouse-scrim/summary/correct', 'POST', [
            'scrim_code' => 'SCRIM-A',
            'scrim_type' => 'KNIT',
            'scrim_width' => '120.00',
            'action' => 'remove',
            'quantity' => '12.25',
            'roll_id' => $existing->id,
            'reason' => 'Hasil stock taking',
        ]);
        $removeRequest->setUserResolver(fn () => $this->operator);
        $controller->correct($removeRequest);
        $this->assertSame('47.75', $existing->fresh()->qty_remaining);

        $controller->updateThreshold(Request::create('/warehouse-scrim/summary/threshold', 'POST', [
            'scrim_code' => 'SCRIM-A',
            'scrim_type' => 'KNIT',
            'scrim_width' => '120.00',
            'minimum' => '100',
            'maximum' => '200',
        ]));
        $data = $controller->data(Request::create('/warehouse-scrim/summary/data', 'GET'))->getData(true);
        $summary = collect($data['items'])->firstWhere('scrim_type', 'KNIT');
        $this->assertEquals(['minimum' => 100, 'maximum' => 200], $summary['threshold']);
    }

    public function test_stock_correction_is_not_available_from_the_warehouse_endpoint(): void
    {
        $roll = $this->createScrim(1, 'SCRIM-A', 'KNIT', 120, 'LOT-1', 80, 60, 'in_stock', now());

        $this->actingAs($this->operator)
            ->postJson("/warehouse-scrim/{$roll->id}/adjust", [
                'qty_counted' => 55,
                'reason' => 'Hasil hitung fisik',
            ])
            ->assertNotFound();

        $this->assertSame('60.00', $roll->fresh()->qty_remaining);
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
