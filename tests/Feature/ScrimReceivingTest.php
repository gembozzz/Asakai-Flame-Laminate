<?php

namespace Tests\Feature;

use App\Http\Controllers\ScrimReceivingController;
use App\Exports\ScrimReceivingExport;
use App\Models\ScrimReceiving;
use App\Models\User;
use App\Models\WarehouseScrim;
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
        Schema::create('scrim_receiving_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('receiving_no')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status')->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('scrim_receivings', function (Blueprint $table): void {
            $table->id();
            $table->string('receiving_no')->nullable()->index();
            $table->unsignedBigInteger('receiving_batch_id')->nullable();
            $table->string('scrim_code');
            $table->string('scrim_type');
            $table->double('scrim_width');
            $table->string('lot_production');
            $table->string('roll_no', 50)->nullable();
            $table->double('qty', 10, 2);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
        Schema::create('scrim_receiving_daily_counters', function (Blueprint $table): void {
            $table->date('receiving_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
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
        Schema::dropIfExists('scrim_receiving_batches');
        Schema::dropIfExists('scrim_receiving_daily_counters');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_store_creates_receiving_and_available_warehouse_record_in_one_flow(): void
    {
        $this->storeReceiving();

        $this->assertDatabaseCount('scrim_receivings', 1);
        $this->assertDatabaseHas('scrim_receivings', [
            'receiving_no' => 'SC-'.now('Asia/Jakarta')->format('ymd').'001',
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
        $this->assertSame(
            $receiving->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            (new ScrimReceivingExport([]))->map($receiving)[2],
        );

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

    public function test_each_scrim_receiving_gets_a_fresh_server_number(): void
    {
        $this->storeReceiving();
        $this->storeReceiving(['lot_production' => '00012346']);

        $prefix = 'SC-'.now('Asia/Jakarta')->format('ymd');
        $this->assertSame(
            [$prefix.'001', $prefix.'002'],
            ScrimReceiving::query()->orderBy('id')->pluck('receiving_no')->all(),
        );
    }

    public function test_scrim_entries_can_share_a_receiving_number_until_the_batch_is_finished(): void
    {
        $this->createItemMaster('SCRIM-001');
        $this->createItemMaster('SCRIM-002');

        app(ScrimReceivingController::class)->store($this->request([
            'scrim_code' => 'SCRIM-001',
            'scrim_type' => 'KNIT',
            'scrim_width' => '120.50',
            'lot_production' => '00012345',
            'qty' => '80.00',
            'submit_action' => 'add_another',
        ]));

        $first = ScrimReceiving::query()->sole();
        $batch = $first->receivingBatch;
        $this->assertSame('open', $batch->status);

        app(ScrimReceivingController::class)->store($this->request([
            'scrim_code' => 'SCRIM-002',
            'scrim_type' => 'KNIT',
            'scrim_width' => '120.50',
            'lot_production' => '00012346',
            'qty' => '90.00',
            'continuing_batch_id' => $batch->id,
            'submit_action' => 'save',
        ]));

        $receivings = ScrimReceiving::query()->orderBy('id')->get();
        $this->assertCount(2, $receivings);
        $this->assertSame($receivings[0]->receiving_no, $receivings[1]->receiving_no);
        $this->assertSame($receivings[0]->receiving_batch_id, $receivings[1]->receiving_batch_id);
        $this->assertSame('completed', $batch->fresh()->status);
    }

    public function test_scrim_batch_can_be_completed_without_adding_another_entry(): void
    {
        $this->createItemMaster('SCRIM-001');
        app(ScrimReceivingController::class)->store($this->request([
            'scrim_code' => 'SCRIM-001',
            'scrim_type' => 'KNIT',
            'scrim_width' => '120.50',
            'lot_production' => '00012345',
            'qty' => '80.00',
            'submit_action' => 'add_another',
        ]));

        $receiving = ScrimReceiving::query()->sole();
        $response = app(ScrimReceivingController::class)->completeBatch(
            $this->request([]),
            $receiving->receiving_batch_id,
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('completed', $receiving->receivingBatch->fresh()->status);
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

    public function test_destroy_removes_unused_receiving_and_inbound_movement(): void
    {
        $this->storeReceiving();
        $receiving = ScrimReceiving::query()->sole();
        $controller = app(ScrimReceivingController::class);

        $response = $controller->destroy($receiving->id);

        $this->assertSame(route('scrim-receiving.index'), $response->getTargetUrl());
        $this->assertDatabaseMissing('scrim_receivings', ['id' => $receiving->id]);
        $this->assertDatabaseCount('warehouse_scrims', 0);
        $this->assertDatabaseCount('warehouse_scrim_movements', 0);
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
                'Receiving No',
                'Tanggal Receiving',
                'Scrim Code',
                'Scrim Type',
                'Scrim Width',
                'Roll Production',
                'Qty',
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
        $this->assertSame('SCRIM-001', $response->getData(true)['rows'][0][3]);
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
