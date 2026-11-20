<?php

namespace Tests\Feature;

use App\Exports\FabricReceivingExport;
use App\Exports\WarehouseFabricExport;
use App\Exports\WarehouseFabricSummaryExport;
use App\Http\Controllers\WarehouseFabricSummaryController;
use App\Models\FabricReceiving;
use App\Models\User;
use App\Models\WarehouseFabric;
use App\Models\WarehouseFabricMovement;
use App\Services\WarehouseFabricStockService;
use Database\Seeders\FabricReceivingTestDataSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use LogicException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FabricWarehouseTest extends TestCase
{
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });
        Schema::create('item_masters', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_barang')->primary();
            $table->string('fabric_code')->nullable()->index();
            $table->string('fabric')->nullable();
            $table->string('color')->nullable();
            $table->decimal('qty_roll', 10, 2)->nullable();
        });
        Schema::create('fabric_receivings', function (Blueprint $table): void {
            $table->id();
            $table->string('fabric_code')->index();
            $table->string('fabric');
            $table->string('color')->index();
            $table->string('lot_production')->index();
            $table->string('roll_no', 50)->nullable();
            $table->decimal('qty', 10, 2);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('warehouse_fabrics', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('fabric_receiving_id')->unique();
            $table->string('fabric_code');
            $table->string('fabric');
            $table->string('color');
            $table->string('lot_production');
            $table->string('roll_no', 50)->nullable();
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('warehouse_fabric_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_fabric_id');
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
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->unique(['name', 'guard_name']);
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->unique(['name', 'guard_name']);
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });
        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ([
            'fabric-receiving.view',
            'fabric-receiving.create',
            'fabric-receiving.edit',
            'fabric-receiving.delete',
            'fabric-receiving.export',
            'warehouse-fabric.view',
            'warehouse-fabric.update',
            'warehouse-fabric.export',
            'warehouse-fabric-summary.view',
            'warehouse-fabric-summary.export',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        URL::forceRootUrl('http://localhost');
        $this->operator = User::query()->create([
            'name' => 'Fabric Operator',
            'username' => 'fabric-operator',
            'email' => 'fabric-operator@example.test',
            'password' => 'password',
        ]);
        $this->actingAs($this->operator);
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('warehouse_fabric_movements');
        Schema::dropIfExists('warehouse_fabrics');
        Schema::dropIfExists('fabric_receivings');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_receiving_create_and_update_sync_to_warehouse_and_append_immutable_movements(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.edit');

        $this->post(route('fabric-receiving.store'), $this->receivingPayload())
            ->assertRedirect(route('fabric-receiving.index'));

        $receiving = FabricReceiving::query()->sole();
        $warehouse = WarehouseFabric::query()->sole();
        $this->assertSame('FABRIC-001', $receiving->fabric_code);
        $this->assertSame('FABRIC-001', $warehouse->fabric_code);
        $this->assertSame('NAVY', $warehouse->color);
        $this->assertSame('80.00', $warehouse->qty_remaining);
        $this->assertSame(WarehouseFabric::STATUS_IN_STOCK, $warehouse->status);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'in',
            'qty' => 80,
            'qty_before' => 0,
            'qty_after' => 80,
        ]);

        $this->put(route('fabric-receiving.update', $receiving->id), [
            ...$this->receivingPayload(),
            'fabric' => 'Updated Fabric',
            'qty' => '95.25',
        ])->assertRedirect(route('fabric-receiving.index'));

        $warehouse->refresh();
        $this->assertSame('Updated Fabric', $warehouse->fabric);
        $this->assertSame('95.25', $warehouse->qty_remaining);
        $this->assertDatabaseCount('warehouse_fabric_movements', 2);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'adjustment',
            'qty_before' => 80,
            'qty_after' => 95.25,
        ]);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'in',
            'qty' => 80,
        ]);
    }

    public function test_fabric_test_data_seeder_creates_eight_rolls_per_spec_and_is_idempotent(): void
    {
        $this->createItemMaster(1, 'FC-TEST', 'Fabric A', 'NAVY', '80.00');
        $this->createItemMaster(2, 'FC-TEST', 'Fabric A', 'NAVY', '120.00');
        $this->createItemMaster(3, 'FC-TEST', 'Fabric A', 'RED', '60.00');
        $this->createItemMaster(4, 'FC-INCOMPLETE', 'Fabric B', ' ', '90.00');

        $seeder = new FabricReceivingTestDataSeeder;
        $seeder->run();
        $seeder->run();

        $this->assertDatabaseCount('fabric_receivings', 16);
        $this->assertDatabaseCount('warehouse_fabrics', 16);
        $this->assertDatabaseCount('warehouse_fabric_movements', 16);

        $receivings = FabricReceiving::query()->get();
        $navyRolls = $receivings->where('color', 'NAVY');
        $redRolls = $receivings->where('color', 'RED');
        $this->assertCount(8, $navyRolls);
        $this->assertCount(8, $redRolls);
        $this->assertSame(4, $navyRolls->where('qty', '80.00')->count());
        $this->assertSame(4, $navyRolls->where('qty', '120.00')->count());
        $this->assertSame(8, $redRolls->where('qty', '60.00')->count());
        $this->assertSame(16, $receivings->whereNull('created_by')->count());

        foreach ($receivings as $receiving) {
            $this->assertNotEmpty($receiving->lot_production);
            $this->assertNotEmpty($receiving->roll_no);
            $this->assertDatabaseHas('warehouse_fabrics', [
                'fabric_receiving_id' => $receiving->id,
                'fabric_code' => $receiving->fabric_code,
                'fabric' => $receiving->fabric,
                'color' => $receiving->color,
                'qty' => $receiving->qty,
                'qty_remaining' => $receiving->qty,
                'created_by' => null,
            ]);
        }

        $generatedIdentifiers = $receivings
            ->map(fn (FabricReceiving $receiving): string => $receiving->fabric_code.' '.$receiving->fabric.' '.$receiving->color.' '.$receiving->lot_production.' '.$receiving->roll_no)
            ->implode(' ');
        $this->assertStringNotContainsString('DEMO', strtoupper($generatedIdentifiers));
        $this->assertStringNotContainsString('DUMMY', strtoupper($generatedIdentifiers));
    }

    public function test_receiving_requires_a_fabric_code_from_item_master_and_allows_optional_roll_number(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create');

        $this->post(route('fabric-receiving.store'), [
            ...$this->receivingPayload(),
            'fabric_code' => 'NOT-IN-MASTER',
        ])->assertSessionHasErrors([
            'fabric_code' => 'Fabric code tidak ditemukan di Item Master.',
        ]);

        $this->post(route('fabric-receiving.store'), [
            ...$this->receivingPayload(),
            'roll_no' => '',
        ])->assertRedirect(route('fabric-receiving.index'));

        $this->assertNull(FabricReceiving::query()->sole()->roll_no);
    }

    public function test_receiving_archive_preserves_inbound_movement_and_records_adjustment(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.delete');
        $this->post(route('fabric-receiving.store'), $this->receivingPayload());

        $receiving = FabricReceiving::query()->sole();
        $warehouse = WarehouseFabric::query()->sole();
        $this->delete(route('fabric-receiving.destroy', $receiving->id))
            ->assertRedirect(route('fabric-receiving.index'));

        $this->assertNotNull(FabricReceiving::withTrashed()->findOrFail($receiving->id)->deleted_at);
        $archivedRoll = WarehouseFabric::withTrashed()->findOrFail($warehouse->id);
        $this->assertNotNull($archivedRoll->deleted_at);
        $this->assertSame('0.00', $archivedRoll->qty_remaining);
        $this->assertSame(WarehouseFabric::STATUS_ISSUED, $archivedRoll->status);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'in',
            'qty' => 80,
        ]);
        $this->assertDatabaseHas('warehouse_fabric_movements', [
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'adjustment',
            'qty_before' => 80,
            'qty_after' => 0,
            'note' => 'Receiving diarsipkan; stok roll ditutup.',
        ]);
    }

    public function test_receiving_qty_update_and_archive_are_rejected_after_outbound_movement(): void
    {
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.edit', 'fabric-receiving.delete');
        $this->post(route('fabric-receiving.store'), $this->receivingPayload());

        $receiving = FabricReceiving::query()->sole();
        $warehouse = WarehouseFabric::query()->sole();
        DB::table('warehouse_fabric_movements')->insert([
            'warehouse_fabric_id' => $warehouse->id,
            'type' => 'out',
            'qty' => 10,
            'qty_before' => 80,
            'qty_after' => 70,
            'note' => 'Test consumption',
            'created_at' => now(),
        ]);

        $this->put(route('fabric-receiving.update', $receiving->id), [
            ...$this->receivingPayload(),
            'qty' => '90',
        ])->assertSessionHasErrors('qty');

        $this->delete(route('fabric-receiving.destroy', $receiving->id))
            ->assertSessionHasErrors('receiving');

        $this->assertNull(FabricReceiving::query()->findOrFail($receiving->id)->deleted_at);
    }

    public function test_item_master_search_groups_matching_code_fabric_color_and_ignores_blank_codes(): void
    {
        $this->createItemMaster(1, 'FABRIC-001', 'Fabric A', 'NAVY');
        $this->createItemMaster(2, 'FABRIC-001', 'Fabric A', 'NAVY');
        $this->createItemMaster(3, 'FABRIC-001', 'Fabric A', 'RED');
        $this->createItemMaster(4, '   ', 'Fabric blank', 'BLACK');
        $this->grant('fabric-receiving.create');

        $response = $this->getJson(route('fabric-receiving.item-master-search', ['q' => 'FABRIC']));

        $response->assertOk()->assertJsonCount(2)->assertJsonFragment([
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
            'label' => 'FABRIC-001 · Fabric A · NAVY',
        ]);

        $fabricNameResults = $this->getJson(route('fabric-receiving.item-master-search', ['q' => 'fabric a']));
        $fabricNameResults->assertOk()->assertJsonCount(2);

        $colorResults = $this->getJson(route('fabric-receiving.item-master-search', ['q' => 'red']));
        $colorResults->assertOk()->assertJsonCount(1)->assertJsonFragment([
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'RED',
        ]);
    }

    public function test_fifo_consumption_crosses_rolls_without_mixing_color_and_can_be_reversed(): void
    {
        $partialRoll = $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-OLD', 80, 20, now()->subDays(2));
        $fullRoll = $this->createRoll(2, 'FABRIC-001', 'NAVY', 'LOT-NEW', 40, 40, now()->subDay());
        $otherColor = $this->createRoll(3, 'FABRIC-001', 'RED', 'LOT-RED', 90, 90, now());

        $result = app(WarehouseFabricStockService::class)->consumeFifo(
            'FABRIC-001',
            'NAVY',
            35,
            $this->operator,
            $this->operator->id,
        );

        $this->assertSame(2, $result['movements']->count());
        $this->assertSame(0.0, $result['shortage']);
        $this->assertSame(0.0, (float) $partialRoll->fresh()->qty_remaining);
        $this->assertSame(25.0, (float) $fullRoll->fresh()->qty_remaining);
        $this->assertSame(90.0, (float) $otherColor->fresh()->qty_remaining);
        $this->assertSame($partialRoll->id, $result['movements'][0]->warehouse_fabric_id);
        $this->assertSame($fullRoll->id, $result['movements'][1]->warehouse_fabric_id);

        $reversals = app(WarehouseFabricStockService::class)->reverseByReference($this->operator, $this->operator->id);

        $this->assertCount(2, $reversals);
        $this->assertSame(20.0, (float) $partialRoll->fresh()->qty_remaining);
        $this->assertSame(40.0, (float) $fullRoll->fresh()->qty_remaining);
        $this->assertSame(90.0, (float) $otherColor->fresh()->qty_remaining);
    }

    public function test_fifo_prefers_a_partially_used_roll_even_when_its_remaining_qty_exceeds_the_request(): void
    {
        $fullRoll = $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-OLD', 80, 80, now()->subDays(3));
        $partialRoll = $this->createRoll(2, 'FABRIC-001', 'NAVY', 'LOT-NEW', 80, 60, now()->subDays(2));

        $result = app(WarehouseFabricStockService::class)->consumeFifo(
            'FABRIC-001',
            'NAVY',
            10,
            $this->operator,
            $this->operator->id,
        );

        $this->assertCount(1, $result['movements']);
        $this->assertSame($partialRoll->id, $result['movements'][0]->warehouse_fabric_id);
        $this->assertSame(80.0, (float) $fullRoll->fresh()->qty_remaining);
        $this->assertSame(50.0, (float) $partialRoll->fresh()->qty_remaining);
    }

    public function test_summary_groups_by_code_fabric_and_color_and_can_include_zero_stock(): void
    {
        $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-A', 20, 20, now()->subDays(2), 'Fabric A');
        $this->createRoll(2, 'FABRIC-001', 'NAVY', 'LOT-B', 30, 0, now()->subDay(), 'Fabric A');
        $this->createRoll(3, 'FABRIC-001', 'RED', 'LOT-C', 50, 50, now(), 'Fabric A');
        $this->createRoll(4, 'FABRIC-001', 'NAVY', 'LOT-D', 70, 70, now(), 'Fabric B');
        $this->createRoll(5, 'FABRIC-EMPTY', 'BLACK', 'LOT-E', 10, 0, now(), 'Fabric Empty');

        $controller = app(WarehouseFabricSummaryController::class);
        $data = $controller->data(Request::create('/warehouse-fabric/summary/data', 'GET'))->getData(true);

        $this->assertCount(3, $data['items']);
        $this->assertSame(3, $data['summary']['fabric_types']);
        $navyA = collect($data['items'])->firstWhere('fabric', 'Fabric A');
        $this->assertSame(2, $navyA['lot_count']);
        $this->assertSame(1, $navyA['available_count']);
        $this->assertEquals(20.0, $navyA['available_qty']);

        $withZero = $controller->data(Request::create('/warehouse-fabric/summary/data', 'GET', ['show_zero' => '1']))->getData(true);
        $this->assertCount(4, $withZero['items']);
        $this->assertSame(4, $withZero['summary']['fabric_types']);

        $empty = $controller->data(Request::create('/warehouse-fabric/summary/data', 'GET', [
            'stock' => 'empty',
        ]))->getData(true);
        $this->assertCount(1, $empty['items']);
        $this->assertSame('FABRIC-EMPTY', $empty['items'][0]['fabric_code']);
        $this->assertSame(0, $empty['summary']['available_count']);
        $this->assertEquals(0.0, $empty['summary']['available_qty']);

        $detail = $controller->detail(Request::create('/warehouse-fabric/summary/detail', 'GET', [
            'fabric_code' => 'FABRIC-001',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
        ]))->getData(true);
        $this->assertCount(2, $detail['lots']);

        $emptySheets = (new WarehouseFabricSummaryExport(['stock' => 'empty']))->sheets();
        $this->assertSame(['FABRIC-EMPTY'], $emptySheets[0]->collection()->pluck('fabric_code')->all());
        $this->assertSame(
            ['FABRIC-EMPTY'],
            $emptySheets[1]->collection()->pluck('fabric_code')->unique()->all(),
        );
    }

    public function test_exports_use_the_same_column_order_as_receiving_and_warehouse_tables(): void
    {
        Excel::fake();
        $this->createItemMaster();
        $this->grant('fabric-receiving.create', 'fabric-receiving.export', 'warehouse-fabric.export');
        $this->post(route('fabric-receiving.store'), $this->receivingPayload());

        $this->get(route('fabric-receiving.export'))->assertOk();
        Excel::assertDownloaded('fabric-receiving.xlsx', function (FabricReceivingExport $export): bool {
            return $export->headings() === [
                'No.', 'Fabric Code', 'Fabric', 'Color', 'Lot Production', 'No. Roll', 'Qty',
                'Tanggal Input', 'Operator', 'Aksi',
            ];
        });

        $this->get(route('warehouse-fabric.export'))->assertOk();
        Excel::assertDownloaded('warehouse-fabric.xlsx', function (WarehouseFabricExport $export): bool {
            return $export->headings() === [
                'No.', 'Fabric Code', 'Fabric', 'Color', 'Lot Production', 'No. Roll', 'Qty', 'Qty Sisa',
                'Lokasi', 'Status', 'Tanggal Masuk', 'Aksi', 'Sumber',
            ];
        });

        $this->grant('warehouse-fabric-summary.export');
        $this->get(route('warehouse-fabric.summary.export'))->assertOk();
        Excel::assertDownloaded('warehouse-fabric-summary.xlsx', function (WarehouseFabricSummaryExport $export): bool {
            return $export->sheets()[0]->headings() === [
                'No.', 'Fabric Code', 'Fabric', 'Color', 'Jumlah Lot', 'Roll Tersedia',
                'Meter Tersedia', 'Roll Habis', 'Masuk Terlama', 'Masuk Terbaru', 'Aksi',
            ] && $export->sheets()[1]->headings() === [
                'Fabric Code', 'Fabric', 'Color', 'Lot Production', 'No. Roll', 'Jumlah Roll',
                'Roll Tersedia', 'Roll Habis', 'Meter Tersedia', 'Tanggal Masuk',
            ];
        });

        $this->get(route('fabric-receiving.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('warehouse-fabric.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('warehouse-fabric.summary.pdf'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_fabric_receiving_routes_require_permissions(): void
    {
        $this->actingAs($this->operator)
            ->get(route('fabric-receiving.index'))
            ->assertForbidden();

        $this->grant('fabric-receiving.view');
        $this->get(route('fabric-receiving.index'))->assertOk();

        $this->grant('warehouse-fabric.view', 'warehouse-fabric-summary.view');
        $this->get(route('warehouse-fabric.index'))->assertOk();
        $this->get(route('warehouse-fabric.summary.index'))->assertOk();
    }

    public function test_fabric_movements_cannot_be_updated_or_deleted(): void
    {
        $roll = $this->createRoll(1, 'FABRIC-001', 'NAVY', 'LOT-A', 10, 10, now());
        $movement = WarehouseFabricMovement::query()->create([
            'warehouse_fabric_id' => $roll->id,
            'type' => 'in',
            'qty' => 10,
            'qty_before' => 0,
            'qty_after' => 10,
            'created_at' => now(),
        ]);

        try {
            $movement->update(['note' => 'changed']);
            $this->fail('Expected a movement update to be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Warehouse fabric movements are immutable.', $exception->getMessage());
        }

        try {
            $movement->delete();
            $this->fail('Expected a movement delete to be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Warehouse fabric movements are immutable.', $exception->getMessage());
        }
    }

    private function createItemMaster(
        int $id = 1,
        string $code = 'FABRIC-001',
        string $fabric = 'Fabric A',
        string $color = 'NAVY',
        ?string $qtyRoll = null,
    ): void {
        DB::table('item_masters')->insert([
            'id_barang' => $id,
            'fabric_code' => $code,
            'fabric' => $fabric,
            'color' => $color,
            'qty_roll' => $qtyRoll,
        ]);
    }

    private function grant(string ...$permissions): void
    {
        foreach ($permissions as $permission) {
            $permissionModel = Permission::findOrCreate($permission, 'web');
            $this->operator->givePermissionTo($permissionModel);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function receivingPayload(): array
    {
        return [
            'fabric_code' => ' FABRIC-001 ',
            'fabric' => 'Fabric A',
            'color' => 'NAVY',
            'lot_production' => 'LOT-001',
            'roll_no' => 'R-01',
            'qty' => '80.00',
        ];
    }

    private function createRoll(
        int $receivingId,
        string $code,
        string $color,
        string $lot,
        float $qty,
        float $remaining,
        Carbon $receivedAt,
        string $fabric = 'Fabric A',
    ): WarehouseFabric {
        return WarehouseFabric::query()->create([
            'fabric_receiving_id' => $receivingId,
            'fabric_code' => $code,
            'fabric' => $fabric,
            'color' => $color,
            'lot_production' => $lot,
            'qty' => $qty,
            'qty_remaining' => $remaining,
            'received_at' => $receivedAt,
        ]);
    }
}
