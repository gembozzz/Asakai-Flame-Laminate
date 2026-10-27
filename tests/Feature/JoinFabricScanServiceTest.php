<?php

namespace Tests\Feature;

use App\Models\JoinFabricScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\User;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Services\JoinFabricScanService;
use App\Services\JoinFabricScheduleResolver;
use App\Services\JoinFabricSlotBuilder;
use App\Services\SchJoinWipSyncService;
use App\Services\SchProdScheduleService;
use App\Services\SchProdTimeCalculator;
use App\Services\WarehouseFabricStockService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class JoinFabricScanServiceTest extends TestCase
{
    private User $operator;

    private JoinFabricScanService $scanService;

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

        Schema::create('sch_prod_headers', function (Blueprint $table): void {
            $table->id();
            $table->string('prod_id')->unique();
            $table->date('schedule_date');
            $table->string('shift');
            $table->unsignedInteger('revisi')->default(0);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_prods', function (Blueprint $table): void {
            $table->id();
            $table->string('schprod_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->unsignedInteger('no_urut')->nullable();
            $table->string('row_type')->nullable();
            $table->string('break_label')->nullable();
            $table->time('start_time')->nullable();
            $table->time('finish_time')->nullable();
            $table->string('time_status')->nullable();
            $table->string('id_barang')->nullable();
            $table->string('no_setting')->nullable();
            $table->string('customer')->nullable();
            $table->string('model')->nullable();
            $table->string('fabric_code')->nullable();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->string('ft')->nullable();
            $table->string('foam')->nullable();
            $table->string('size_foam')->nullable();
            $table->string('tricot')->nullable();
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('scrim_code')->nullable();
            $table->double('qty_roll')->nullable();
            $table->double('speed')->nullable();
            $table->unsignedInteger('preparation_menit')->default(0);
            $table->double('meter')->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->text('remark')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedInteger('fabric_actual_roll')->default(0);
            $table->decimal('fabric_actual_meter', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('sch_join_wips', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('warehouse_fabrics', function (Blueprint $table): void {
            $table->id();
            $table->string('fabric_code');
            $table->string('fabric');
            $table->string('color');
            $table->string('lot_production');
            $table->string('roll_no')->nullable();
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2);
            $table->string('location')->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('warehouse_fabric_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_fabric_id');
            $table->string('type');
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('reverses_movement_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('join_fabric_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_prod_id');
            $table->uuid('product_uid')->nullable()->index();
            $table->json('product_snapshot')->nullable();
            $table->unsignedSmallInteger('slot_no')->nullable();
            $table->string('id_barang', 50);
            $table->string('lot_fabric', 100);
            $table->decimal('qty_fabric', 10, 2);
            $table->timestamp('scanned_at');
            $table->string('barcode', 255);
            $table->unsignedBigInteger('warehouse_fabric_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedSmallInteger('canceled_slot_no')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->unsignedBigInteger('canceled_by')->nullable();
            $table->timestamps();
            $table->unique(['sch_prod_id', 'slot_no']);
            $table->index('lot_fabric');
            $table->index('scanned_at');
        });

        $this->operator = User::query()->create([
            'name' => 'Fabric Operator',
            'username' => 'fabric-operator',
            'email' => 'fabric-operator@example.test',
            'password' => 'password',
        ]);
        $this->scanService = new JoinFabricScanService(
            new JoinFabricScheduleResolver(),
            new JoinFabricSlotBuilder(),
            new WarehouseFabricStockService(),
        );
    }

    public function test_scan_consumes_the_exact_matching_lot_and_refreshes_product_totals(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 2);
        $olderRoll = $this->createWarehouseRoll(' LOT A ', 20, now()->subDays(2));
        $exactRoll = $this->createWarehouseRoll('lot a', 35, now());

        $result = $this->scanService->scan($header, 'AF-81|Lot A|35', $this->operator->id);
        $scan = JoinFabricScan::query()->findOrFail($result['item']['scan_id']);

        $this->assertSame(1, $result['item']['slot_no']);
        $this->assertSame($exactRoll->id, $result['item']['warehouse_fabric_id']);
        $this->assertSame(1, $product->fresh()->fabric_actual_roll);
        $this->assertSame(35.0, $product->fresh()->fabric_actual_meter);
        $this->assertSame('20.00', $olderRoll->fresh()->qty_remaining);
        $this->assertSame('0.00', $exactRoll->fresh()->qty_remaining);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $exactRoll->id,
            'type' => WarehouseFabricMovement::TYPE_OUT,
            'qty' => 35,
            'reference_type' => (new JoinFabricScan())->getMorphClass(),
            'reference_id' => $scan->id,
        ]);
    }

    public function test_scan_rejects_duplicate_barcode_and_quantity_above_matching_roll_balance(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 3);
        $roll = $this->createWarehouseRoll('LOT-A', 50, now());

        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'invalid-barcode', $this->operator->id),
            'Format barcode kain',
        );
        $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, ' AF-81 | LOT-A | 20,00 ', $this->operator->id),
            'sudah pernah discan',
        );
        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'AF-81|LOT-A|31', $this->operator->id),
            'melebihi sisa stok',
        );

        $this->assertSame('30.00', $roll->fresh()->qty_remaining);
        $this->assertDatabaseCount('warehouse_fabric_movements', 1);
        $this->assertSame(1, JoinFabricScan::query()->whereNull('canceled_at')->count());
    }

    public function test_scan_rejects_multiple_warehouse_rolls_that_can_supply_the_same_lot(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 30, now()->subDay());
        $this->createWarehouseRoll(' lot-a ', 40, now());

        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id),
            'lebih dari satu roll Warehouse Fabric',
        );
        $this->assertDatabaseCount('warehouse_fabric_movements', 0);
        $this->assertDatabaseCount('join_fabric_scans', 0);
    }

    public function test_slot_builder_creates_one_virtual_row_per_product_roll_and_ignores_break_rows(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 8);
        SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'no_urut' => 2,
            'row_type' => 'break',
            'roll' => 4,
        ]);

        $viewModel = (new JoinFabricSlotBuilder())->build($header);

        $this->assertCount(8, $viewModel['items']);
        $this->assertSame(range(1, 8), array_column($viewModel['items'], 'slot_no'));
        $this->assertArrayHasKey('scanned_at', $viewModel['items'][0]);
        $this->assertArrayHasKey('lot_fabric', $viewModel['items'][0]);
        $this->assertArrayHasKey('qty_fabric', $viewModel['items'][0]);
        $this->assertNull($viewModel['items'][0]['scanned_at']);
        $this->assertNull($viewModel['items'][0]['lot_fabric']);
        $this->assertNull($viewModel['items'][0]['qty_fabric']);
        $this->assertSame(8, $viewModel['summary']['target_roll']);
        $this->assertSame(1, $viewModel['summary']['product_count']);
    }

    public function test_scan_uses_the_next_product_row_for_duplicate_item_ids_and_rejects_unknown_items(): void
    {
        $header = $this->createSchedule();
        $firstProduct = $this->createProduct($header, 'AF-81', 1, 1);
        $secondProduct = $this->createProduct($header, 'AF-81', 1, 2);
        $this->createWarehouseRoll('LOT-A', 30, now());
        $this->createWarehouseRoll('LOT-B', 30, now());

        $first = $this->scanService->scan($header, 'AF-81|LOT-A|10', $this->operator->id);
        $second = $this->scanService->scan($header, 'AF-81|LOT-B|10', $this->operator->id);

        $this->assertSame($firstProduct->id, $first['item']['id']);
        $this->assertSame($secondProduct->id, $second['item']['id']);
        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'UNKNOWN|LOT-A|1', $this->operator->id),
            'tidak ditemukan pada jadwal',
        );
    }

    public function test_scan_is_rejected_when_all_slots_for_an_item_are_full(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 30, now());
        $this->createWarehouseRoll('LOT-B', 30, now());
        $this->scanService->scan($header, 'AF-81|LOT-A|10', $this->operator->id);

        $this->assertValidationFailure(
            fn () => $this->scanService->scan($header, 'AF-81|LOT-B|10', $this->operator->id),
            'Semua roll untuk ID AF-81',
        );
    }

    public function test_cancel_reverses_stock_and_is_idempotent(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $roll = $this->createWarehouseRoll('LOT-A', 50, now());
        $scanResult = $this->scanService->scan($header, 'AF-81|LOT-A|20,00', $this->operator->id);

        $scan = JoinFabricScan::query()->findOrFail($scanResult['item']['scan_id']);
        $firstCancel = $this->scanService->cancel($scan, $this->operator->id);
        $secondCancel = $this->scanService->cancel($scan, $this->operator->id);

        $this->assertSame('Scan kain berhasil dibatalkan.', $firstCancel['message']);
        $this->assertSame('Scan kain sebelumnya sudah dibatalkan.', $secondCancel['message']);
        $this->assertSame('50.00', $roll->fresh()->qty_remaining);
        $this->assertSame(0, $product->fresh()->fabric_actual_roll);
        $this->assertSame(0.0, $product->fresh()->fabric_actual_meter);
        $this->assertNull(JoinFabricScan::query()->findOrFail($scan->id)->slot_no);
        $this->assertSame(1, WarehouseFabricMovement::query()->where('type', WarehouseFabricMovement::TYPE_REVERSE)->count());
    }

    public function test_scan_can_be_recorded_without_a_warehouse_roll_when_configured(): void
    {
        config(['warehouse.join_fabric_require_receiving' => false]);
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);

        $result = $this->scanService->scan($header, 'AF-81|LOT-EXTERNAL|12,5', $this->operator->id);

        $this->assertNull($result['item']['warehouse_fabric_id']);
        $this->assertSame(1, $result['item']['product_actual_roll']);
        $this->assertSame(12.5, $result['item']['product_actual_meter']);
        $this->assertDatabaseCount('warehouse_fabric_movements', 0);
    }

    public function test_old_schedule_revision_is_rejected(): void
    {
        $oldHeader = $this->createSchedule('prod-old', 0);
        $this->createSchedule('prod-new', 1);

        $this->assertValidationFailure(
            fn () => (new JoinFabricScheduleResolver())->resolve($oldHeader->prod_id),
            'revisi yang lebih baru',
        );
    }

    public function test_schedule_row_with_active_fabric_scan_cannot_be_deleted(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );

        $this->assertValidationFailure(
            fn () => $scheduleService->deleteRow($product),
            'Item ID AF-81 sudah punya riwayat',
        );
        $this->assertDatabaseHas('sch_prods', ['id' => $product->id]);
    }

    public function test_schedule_row_with_canceled_fabric_scan_remains_protected_for_audit(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $scan = $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $this->scanService->cancel(
            JoinFabricScan::query()->findOrFail($scan['item']['scan_id']),
            $this->operator->id,
        );
        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );

        $this->assertValidationFailure(
            fn () => $scheduleService->deleteRow($product),
            'Item ID AF-81 sudah punya riwayat',
        );
        $this->assertSame(1, JoinFabricScan::query()->where('sch_prod_id', $product->id)->whereNotNull('canceled_at')->count());
    }

    public function test_schedule_revision_keeps_scan_history_attached_and_schedule_deletion_is_blocked(): void
    {
        $header = $this->createSchedule();
        $product = $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());
        $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $scheduleService = new SchProdScheduleService(
            app(SchJoinWipSyncService::class),
            app(SchProdTimeCalculator::class),
        );

        $revision = $scheduleService->revise($header, [
            'schedule_date' => $header->schedule_date->toDateString(),
            'shift' => $header->shift,
            'items' => [[
                'id_barang' => 'AF-81',
                'product_uid' => $product->product_uid,
                'meter' => 20,
                'total_meter' => 20,
                'roll' => 1,
                'total_roll' => 1,
                'fabric_code' => 'FAB-01',
                'fabric' => 'Fabric One',
                'color' => 'NAVY',
                'confirm_history_change' => true,
            ]],
        ], $this->operator->id);
        $this->assertSame($product->product_uid, $revision->products->firstOrFail()->product_uid);
        $this->assertDatabaseHas('join_fabric_scans', [
            'product_uid' => $product->product_uid,
            'id_barang' => 'AF-81',
        ]);
        $this->assertValidationFailure(
            fn () => $scheduleService->deleteSchedule($header->prod_id),
            '1 item memiliki riwayat',
        );
        $this->assertDatabaseHas('sch_prods', ['id' => $product->id]);
    }

    public function test_canceled_slot_can_be_reused(): void
    {
        $header = $this->createSchedule();
        $this->createProduct($header, 'AF-81', 1);
        $this->createWarehouseRoll('LOT-A', 50, now());

        $firstScan = $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);
        $this->scanService->cancel(
            JoinFabricScan::query()->findOrFail($firstScan['item']['scan_id']),
            $this->operator->id,
        );
        $replacement = $this->scanService->scan($header, 'AF-81|LOT-A|20', $this->operator->id);

        $this->assertNotSame($firstScan['item']['scan_id'], $replacement['item']['scan_id']);
        $this->assertSame(1, $replacement['item']['slot_no']);
        $this->assertDatabaseCount('warehouse_fabric_movements', 3);
    }

    private function createSchedule(string $prodId = 'prod-join-fabric-r0', int $revision = 0): SchProdHeader
    {
        return SchProdHeader::query()->create([
            'prod_id' => $prodId,
            'schedule_date' => '2026-10-27',
            'shift' => 'Shift 1',
            'revisi' => $revision,
        ]);
    }

    private function createProduct(
        SchProdHeader $header,
        string $itemId,
        int $rolls,
        int $sequence = 1,
    ): SchProd {
        return SchProd::query()->create([
            'schprod_id' => $header->prod_id,
            'product_uid' => (string) Str::uuid(),
            'no_urut' => $sequence,
            'row_type' => 'product',
            'id_barang' => $itemId,
            'customer' => 'Customer',
            'fabric_code' => 'FAB-01',
            'fabric' => 'Fabric One',
            'color' => 'NAVY',
            'roll' => $rolls,
        ]);
    }

    private function createWarehouseRoll(string $lot, float $qty, $receivedAt): WarehouseFabric
    {
        return WarehouseFabric::query()->create([
            'fabric_code' => 'FAB-01',
            'fabric' => 'Fabric One',
            'color' => 'NAVY',
            'lot_production' => $lot,
            'roll_no' => '01',
            'qty' => $qty,
            'qty_remaining' => $qty,
            'received_at' => $receivedAt,
        ]);
    }

    private function assertValidationFailure(callable $callback, string $expectedMessage): void
    {
        try {
            $callback();
            $this->fail("Expected validation message containing: {$expectedMessage}");
        } catch (ValidationException $exception) {
            $messages = collect($exception->errors())->flatten()->implode(' ');
            $this->assertStringContainsString($expectedMessage, $messages);
        }
    }
}
