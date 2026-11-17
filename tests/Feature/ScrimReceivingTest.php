<?php

namespace Tests\Feature;

use App\Http\Controllers\ScrimReceivingController;
use App\Exports\ScrimReceivingExport;
use App\Models\ScrimReceiving;
use App\Models\User;
use App\Models\WarehouseScrim;
use Database\Seeders\ScrimReceivingTestDataSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ScrimReceivingTest extends TestCase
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

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_barang')->primary();
            $table->string('scrim_code')->nullable()->index();
            $table->string('scrim_width')->nullable();
            $table->string('backing')->nullable();
        });

        Schema::create('scrim_receivings', function (Blueprint $table): void {
            $table->id();
            $table->string('scrim_code');
            $table->string('scrim_type');
            $table->double('scrim_width');
            $table->string('lot_production');
            $table->string('roll_no', 50)->nullable();
            $table->double('qty', 10, 2);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_scrims', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('scrim_receiving_id')->unique();
            $table->string('scrim_code');
            $table->string('scrim_type');
            $table->double('scrim_width');
            $table->string('lot_production');
            $table->string('roll_no', 50)->nullable();
            $table->double('qty');
            $table->double('qty_remaining')->default(0);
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
            $table->double('qty');
            $table->double('qty_before');
            $table->double('qty_after');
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
        Permission::findOrCreate('scrim-receiving.create', 'web');
        Permission::findOrCreate('scrim-receiving.edit', 'web');
        URL::forceRootUrl('http://localhost');

        $this->operator = User::query()->create([
            'name' => 'Scrim Operator',
            'username' => 'scrim-operator',
            'email' => 'scrim-operator@example.test',
            'password' => 'password',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('warehouse_scrim_movements');
        Schema::dropIfExists('warehouse_scrims');
        Schema::dropIfExists('scrim_receivings');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_store_creates_receiving_and_available_warehouse_record_in_one_flow(): void
    {
        $this->storeReceiving();

        $this->assertDatabaseCount('scrim_receivings', 1);
        $this->assertDatabaseHas('scrim_receivings', [
            'scrim_code' => 'SCRIM-001',
            'scrim_type' => 'KNIT',
            'scrim_width' => 120.5,
            'lot_production' => '00012345',
            'roll_no' => 'R-01',
            'qty' => 80,
            'created_by' => $this->operator->id,
        ]);
        $receiving = ScrimReceiving::query()->sole();
        $this->assertSame(120.5, $receiving->scrim_width);
        $this->assertSame(80.0, $receiving->qty);

        $warehouse = WarehouseScrim::query()->sole();
        $this->assertSame('80.00', $warehouse->qty_remaining);
        $this->assertSame(WarehouseScrim::STATUS_IN_STOCK, $warehouse->status);
        $this->assertSame('00012345', $warehouse->lot_production);
        $this->assertSame('R-01', $warehouse->roll_no);
        $this->assertDatabaseHas('warehouse_scrim_movements', [
            'warehouse_scrim_id' => $warehouse->id,
            'type' => 'in',
            'qty' => 80,
        ]);
    }

    public function test_test_data_seeder_creates_eight_rolls_for_each_specification_and_is_idempotent(): void
    {
        $this->createItemMaster('SCRIM-001', '120.50', 'KNIT');
        $this->createItemMaster('SCRIM-001', '1600.00', 'FILM');

        $seeder = new ScrimReceivingTestDataSeeder;
        $seeder->run();
        $seeder->run();

        $this->assertDatabaseCount('scrim_receivings', 16);
        $this->assertDatabaseCount('warehouse_scrims', 16);
        $this->assertDatabaseCount('warehouse_scrim_movements', 16);

        $receivings = ScrimReceiving::query()->get();
        $this->assertCount(8, $receivings->where('scrim_type', 'KNIT'));
        $this->assertCount(8, $receivings->where('scrim_type', 'FILM'));
        $this->assertSame(
            16,
            $receivings->filter(fn (ScrimReceiving $receiving): bool => (float) $receiving->scrim_width > 0
                && (float) $receiving->qty === 100.0
                && $receiving->created_by === null)->count(),
        );

        foreach ($receivings as $receiving) {
            $this->assertNotEmpty($receiving->lot_production);
            $this->assertNotEmpty($receiving->roll_no);
            $this->assertDatabaseHas('warehouse_scrims', [
                'scrim_receiving_id' => $receiving->id,
                'scrim_code' => $receiving->scrim_code,
                'scrim_type' => $receiving->scrim_type,
                'scrim_width' => $receiving->scrim_width,
                'qty_remaining' => 100,
                'created_by' => null,
            ]);
        }

        $generatedIdentifiers = $receivings
            ->map(fn (ScrimReceiving $receiving): string => $receiving->scrim_code.' '.$receiving->scrim_type.' '.$receiving->lot_production.' '.$receiving->roll_no)
            ->implode(' ');
        $this->assertStringNotContainsString('DEMO', strtoupper($generatedIdentifiers));
        $this->assertStringNotContainsString('DUMMY', strtoupper($generatedIdentifiers));
    }

    public function test_store_rejects_scrim_code_that_is_not_in_item_master(): void
    {
        try {
            app(ScrimReceivingController::class)->store($this->request([
                'scrim_code' => 'NOT-IN-MASTER',
                'scrim_type' => 'KNIT',
                'scrim_width' => '120.50',
                'lot_production' => '00012345',
                'qty' => '80.00',
            ]));
            $this->fail('Expected validation to reject a missing Item Master scrim code.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Scrim code tidak ditemukan di Item Master.',
                $exception->errors()['scrim_code'][0],
            );
        }

        $this->assertDatabaseCount('scrim_receivings', 0);
    }

    public function test_search_returns_distinct_combinations_up_to_twenty_and_ignores_blank_codes(): void
    {
        $this->grantSearchPermission();

        for ($number = 1; $number <= 25; $number++) {
            $code = sprintf('SCRIM-%03d', $number);
            $this->createItemMaster($code, '1650', 'HT-75');
        }
        $this->createItemMaster('SCRIM-001', '1650', 'HT-75');
        $this->createItemMaster('SCRIM-001', '1700', 'HT-90');
        $this->createItemMaster('', '1650', 'HT-75');

        $response = $this->actingAs($this->operator)
            ->getJson('/scrim-receiving/item-master-search?q=%20%20scrim%20%20');

        $response->assertOk();
        $results = $response->json();
        $this->assertCount(20, $results);
        $resultCodes = array_column($results, 'scrim_code');
        $sortedCodes = $resultCodes;
        sort($sortedCodes, SORT_STRING);
        $this->assertSame($sortedCodes, $resultCodes);

        $firstCodeResults = array_values(array_filter(
            $results,
            static fn (array $item): bool => $item['scrim_code'] === 'SCRIM-001',
        ));
        $this->assertCount(2, $firstCodeResults);
        $firstCodeLabels = array_column($firstCodeResults, 'label');
        $this->assertContains('SCRIM-001 · 1650 · HT-75', $firstCodeLabels);
        $this->assertContains('SCRIM-001 · 1700 · HT-90', $firstCodeLabels);
        $this->assertCount(count($results), array_unique(array_column($results, 'label')));
    }

    public function test_item_master_search_requires_scrim_receiving_permission(): void
    {
        $this->actingAs($this->operator)
            ->getJson('/scrim-receiving/item-master-search?q=SCRIM')
            ->assertForbidden();
    }

    public function test_update_synchronizes_unused_stock_and_rejects_changing_used_quantity(): void
    {
        $this->storeReceiving();
        $this->createItemMaster('SCRIM-002', '1400', 'WOVEN');
        $this->createItemMaster('SCRIM-UPDATED', '1400', 'WOVEN');
        $receiving = ScrimReceiving::query()->sole();
        $controller = app(ScrimReceivingController::class);

        $controller->update($this->request([
            'scrim_code' => 'SCRIM-002',
            'scrim_type' => 'WOVEN',
            'scrim_width' => '140.25',
            'lot_production' => 'LOT-NEW',
            'qty' => '90.00',
        ]), $receiving->id);

        $warehouse = WarehouseScrim::query()->sole();
        $this->assertSame('90.00', $warehouse->qty);
        $this->assertSame('90.00', $warehouse->qty_remaining);
        $this->assertSame('SCRIM-002', $warehouse->scrim_code);

        $warehouse->setRemainingQuantity(40);
        $warehouse->save();

        try {
            $controller->update($this->request([
                'scrim_code' => 'SCRIM-002',
                'scrim_type' => 'WOVEN',
                'scrim_width' => '140.25',
                'lot_production' => 'LOT-NEW',
                'qty' => '91.00',
            ]), $receiving->id);
            $this->fail('Expected validation to reject changing qty after stock use.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('movement selain penerimaan awal', $exception->errors()['qty'][0]);
        }

        $controller->update($this->request([
            'scrim_code' => 'SCRIM-UPDATED',
            'scrim_type' => 'WOVEN',
            'scrim_width' => '140.25',
            'lot_production' => 'LOT-UPDATED',
            'qty' => '90.00',
        ]), $receiving->id);

        $warehouse->refresh();
        $this->assertSame('90.00', $warehouse->qty);
        $this->assertSame('40.00', $warehouse->qty_remaining);
        $this->assertSame('SCRIM-UPDATED', $warehouse->scrim_code);
        $this->assertSame('LOT-UPDATED', $warehouse->lot_production);
    }

    public function test_legacy_scrim_code_can_be_updated_without_changing_the_code(): void
    {
        $this->storeReceiving();
        DB::table('item_masters')->where('scrim_code', 'SCRIM-001')->delete();

        $receiving = ScrimReceiving::query()->sole();
        app(ScrimReceivingController::class)->update($this->request([
            'scrim_code' => 'SCRIM-001',
            'scrim_type' => 'MANUAL TYPE',
            'scrim_width' => '125.00',
            'lot_production' => 'LEGACY-LOT',
            'qty' => '80.00',
        ]), $receiving->id);

        $this->assertDatabaseHas('scrim_receivings', [
            'id' => $receiving->id,
            'scrim_code' => 'SCRIM-001',
            'scrim_type' => 'MANUAL TYPE',
            'scrim_width' => 125,
            'lot_production' => 'LEGACY-LOT',
        ]);
    }

    public function test_edit_rejects_a_changed_scrim_code_that_is_not_in_item_master(): void
    {
        $this->storeReceiving();
        $receiving = ScrimReceiving::query()->sole();

        try {
            app(ScrimReceivingController::class)->update($this->request([
                'scrim_code' => 'NOT-IN-MASTER',
                'scrim_type' => 'KNIT',
                'scrim_width' => '120.50',
                'lot_production' => '00012345',
                'qty' => '80.00',
            ]), $receiving->id);
            $this->fail('Expected validation to reject a changed scrim code missing from Item Master.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Scrim code tidak ditemukan di Item Master.',
                $exception->errors()['scrim_code'][0],
            );
        }
    }

    public function test_destroy_preserves_receiving_with_immutable_inbound_history(): void
    {
        $this->storeReceiving();
        $receiving = ScrimReceiving::query()->sole();
        $warehouse = WarehouseScrim::query()->sole();
        $controller = app(ScrimReceivingController::class);

        try {
            $controller->destroy($receiving->id);
            $this->fail('Expected validation to preserve the inbound movement history.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('riwayat movement', $exception->errors()['receiving'][0]);
        }

        $this->assertDatabaseCount('scrim_receivings', 1);
        $this->assertDatabaseCount('warehouse_scrims', 1);
        $this->assertDatabaseCount('warehouse_scrim_movements', 1);
        $this->assertDatabaseHas('warehouse_scrims', ['id' => $warehouse->id, 'qty_remaining' => 80]);
    }

    public function test_receiving_date_filter_summarizes_only_the_filtered_rows(): void
    {
        $this->storeReceiving();
        $first = ScrimReceiving::query()->sole();
        $first->created_at = now()->subDay();
        $first->save();
        $this->storeReceiving([
            'scrim_code' => 'SCRIM-NEW',
            'lot_production' => 'LOT-TODAY',
            'qty' => '20.00',
        ]);

        $today = now()->toDateString();
        $view = app(ScrimReceivingController::class)->index(Request::create('/scrim-receiving', 'GET', [
            'start_date' => $today,
            'end_date' => $today,
        ]));

        $this->assertCount(1, $view->getData()['receivings']);
        $this->assertSame(20.0, $view->getData()['totalQty']);
    }

    public function test_receiving_excel_export_uses_the_expected_columns_and_date_filter(): void
    {
        Excel::fake();
        $controller = app(ScrimReceivingController::class);
        $controller->export(Request::create('/scrim-receiving/export', 'GET', [
            'start_date' => now()->toDateString(),
            'end_date' => now()->toDateString(),
        ]));

        Excel::assertDownloaded('scrim-receiving.xlsx', function (ScrimReceivingExport $export): bool {
            return $export->headings() === [
                'No.',
                'Scrim Code',
                'Scrim Type',
                'Scrim Width',
                'Roll Production',
                'No. Roll',
                'Qty',
                'Tanggal Input',
                'Operator',
                'Aksi',
            ];
        });
    }

    public function test_receiving_excel_export_preview_returns_filtered_rows(): void
    {
        $this->storeReceiving();
        $this->storeReceiving([
            'scrim_code' => 'SCRIM-OLD',
            'lot_production' => 'LOT-OLD',
        ]);
        $oldReceiving = ScrimReceiving::query()->where('scrim_code', 'SCRIM-OLD')->sole();
        $oldReceiving->created_at = now()->subDay();
        $oldReceiving->save();

        $response = app(ScrimReceivingController::class)->export(Request::create(
            '/scrim-receiving/export',
            'GET',
            [
                'start' => now()->toDateString(),
                'end' => now()->toDateString(),
                'preview' => '1',
            ],
        ));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $response->getData(true)['total']);
        $this->assertSame('SCRIM-001', $response->getData(true)['rows'][0][1]);
    }

    private function storeReceiving(array $overrides = []): void
    {
        $data = array_merge([
            'scrim_code' => 'SCRIM-001',
            'scrim_type' => 'KNIT',
            'scrim_width' => '120.50',
            'lot_production' => '00012345',
            'roll_no' => 'R-01',
            'qty' => '80.00',
        ], $overrides);

        $this->createItemMaster($data['scrim_code']);
        app(ScrimReceivingController::class)->store($this->request($data));
    }

    private function createItemMaster(string $scrimCode, string $width = '120.50', string $backing = 'KNIT'): void
    {
        DB::table('item_masters')->insert([
            'id_barang' => (int) DB::table('item_masters')->max('id_barang') + 1,
            'scrim_code' => $scrimCode,
            'scrim_width' => $width,
            'backing' => $backing,
        ]);
    }

    private function grantSearchPermission(): void
    {
        $permission = Permission::findOrCreate('scrim-receiving.create', 'web');
        $this->operator->givePermissionTo($permission);
    }

    private function request(array $data): Request
    {
        $request = Request::create('/scrim-receiving', 'POST', $data);
        $request->setUserResolver(fn (): User => $this->operator);

        return $request;
    }
}
