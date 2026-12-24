<?php

namespace Tests\Feature;

use App\Exports\FoamReceivingExport;
use App\Http\Controllers\FoamReceivingController;
use App\Models\FoamReceiving;
use App\Models\WarehouseFoam;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class FoamReceivingTest extends TestCase
{
    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('username')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
            $table->unique(['name', 'guard_name']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
            $table->primary(['permission_id', 'model_id', 'model_type']);
        });

        Schema::create('model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
            $table->index(['model_id', 'model_type']);
            $table->primary(['role_id', 'model_id', 'model_type']);
        });

        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('foam_code')->nullable();
            $table->string('foam')->nullable();
            $table->double('foam_width')->nullable();
        });
        Schema::create('foam_receiving_batches', function (Blueprint $table): void {
            $table->id();
            $table->string('receiving_no')->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('status')->default('open');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('foam_receiving', function (Blueprint $table): void {
            $table->id();
            $table->string('receiving_no')->nullable()->index();
            $table->unsignedBigInteger('receiving_batch_id')->nullable();
            $table->string('barcode_raw')->unique();
            $table->string('foam_code')->index();
            $table->string('lot_looper')->nullable();
            $table->string('type_foam')->nullable();
            $table->unsignedInteger('roll')->default(1);
            $table->decimal('qty_foam', 12, 3);
            $table->string('size_foam');
            $table->string('lot_foaming');
            $table->date('receiving_date')->index();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at');
            $table->timestamps();
        });
        Schema::create('foam_receiving_daily_counters', function (Blueprint $table): void {
            $table->date('receiving_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });

        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('foam_receiving_id')->unique();
            $table->string('foam_code');
            $table->string('lot_looper')->nullable();
            $table->string('lot_foaming');
            $table->string('type_foam')->nullable();
            $table->string('size_foam');
            $table->decimal('qty', 12, 3);
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->timestamp('issued_at')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_foam_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('warehouse_foam_id');
            $table->string('type', 20);
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_before', 10, 2);
            $table->decimal('qty_after', 10, 2);
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at');
        });

        $this->operator = User::query()->create([
            'name' => 'Operator Test',
            'username' => 'operator',
            'email' => 'operator@example.test',
            'password' => 'password',
        ]);
    }

    protected function tearDown(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('foam_receiving');
        Schema::dropIfExists('foam_receiving_batches');
        Schema::dropIfExists('foam_receiving_daily_counters');
        Schema::dropIfExists('warehouse_foam_movements');
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_scan_parses_barcode_matches_master_case_insensitively_and_keeps_lot_as_string(): void
    {
        DB::table('item_masters')->insert([
            [
                'id_barang' => 'A',
                'foam_code' => ' grulghgr24014503.1 ',
                'foam' => ' ',
            ],
            [
                'id_barang' => 'B',
                'foam_code' => 'GRULGHGR24014503.1',
                'foam' => 'GFGTK',
            ],
        ]);

        $response = app(FoamReceivingController::class)->scan($this->scanRequest(
            ' K|GR60923566|grulghgr24014503.1|240|GFGTK|240000X1450X3.1|240|0809261026 ',
        ));

        $this->assertSame(201, $response->getStatusCode());
        $this->assertSame('Foam receiving berhasil disimpan', $response->getData(true)['message']);
        $this->assertDatabaseHas('foam_receiving', [
            'receiving_no' => 'FO-'.now('Asia/Jakarta')->format('ymd').'001',
            'barcode_raw' => 'K|GR60923566|GRULGHGR24014503.1|240|GFGTK|240000X1450X3.1|240|0809261026',
            'foam_code' => 'GRULGHGR24014503.1',
            'lot_looper' => 'GR60923566',
            'type_foam' => 'GFGTK',
            'roll' => 1,
            'qty_foam' => 240,
            'size_foam' => '240000X1450X3.1',
            'lot_foaming' => '0809261026',
            'received_by' => $this->operator->id,
        ]);
        $this->assertDatabaseHas('warehouse_foams', [
            'foam_receiving_id' => FoamReceiving::query()->value('id'),
            'foam_code' => 'GRULGHGR24014503.1',
            'lot_looper' => 'GR60923566',
            'lot_foaming' => '0809261026',
            'qty' => 240,
            'qty_remaining' => 240,
            'status' => 'in_stock',
            'location' => null,
            'created_by' => $this->operator->id,
        ]);
        $this->assertDatabaseHas('warehouse_foam_movements', [
            'warehouse_foam_id' => 1,
            'type' => 'in',
            'qty' => 240,
            'qty_before' => 0,
            'qty_after' => 240,
            'user_id' => $this->operator->id,
        ]);
        $this->assertSame(
            now('Asia/Jakarta')->toDateString(),
            FoamReceiving::query()->firstOrFail()->receiving_date->toDateString(),
        );
        $this->assertSame(1, $response->getData(true)['item']['roll']);
        $this->assertSame(1, $response->getData(true)['group']['roll_total']);
        $this->assertSame('GR60923566', $response->getData(true)['item']['lot_looper']);
        $this->assertSame('0809261026', $response->getData(true)['item']['lot_foaming']);
        $receiving = FoamReceiving::query()->sole();
        $this->assertSame(
            $receiving->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            $response->getData(true)['item']['receiving_date_display'],
        );
        $this->assertSame(
            $receiving->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            (new FoamReceivingExport($receiving->receiving_date->toDateString()))->map($receiving)[2],
        );
    }

    public function test_scan_rejects_foam_codes_missing_from_item_master(): void
    {
        $response = app(FoamReceivingController::class)->scan($this->scanRequest(
            'K|GR60923566|UNKNOWN-FOAM|240|GFGTK|240000X1450X3.1|240|0809261026',
        ));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('Foam code tidak ditemukan di Item Master. Receiving dibatalkan.', $response->getData(true)['message']);
        $this->assertSame(0, FoamReceiving::query()->count());
    }

    public function test_scans_share_a_receiving_number_until_the_batch_is_completed(): void
    {
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-1',
            'foam_code' => 'GRULGHGR24014503.1',
            'foam' => 'GFGTK',
            'foam_width' => 1450,
        ]);
        $controller = app(FoamReceivingController::class);
        $first = $controller->scan($this->scanRequest(
            'K|GR60923567|GRULGHGR24014503.1|240|GFGTK|240000X1450X3.1|240|LOT0002',
        ));
        $batchId = $first->getData(true)['batch']['id'];
        $secondRequest = $this->scanRequest(
            'K|GR60923568|GRULGHGR24014503.1|240|GFGTK|240000X1450X3.1|240|LOT0003',
        );
        $secondRequest->merge(['batch_id' => $batchId]);
        $second = $controller->scan($secondRequest);

        $this->assertSame(201, $first->getStatusCode());
        $this->assertSame(201, $second->getStatusCode());
        $numbers = FoamReceiving::query()->orderBy('id')->pluck('receiving_no')->all();
        $prefix = 'FO-'.now('Asia/Jakarta')->format('ymd');
        $this->assertSame([$prefix.'001', $prefix.'001'], $numbers);

        $controller->completeBatch(
            tap(Request::create('/foam-receiving/batches/'.$batchId.'/complete', 'POST'), function (Request $request): void {
                $request->setUserResolver(fn (): User => $this->operator);
            }),
            $batchId,
        );
        $staleBatchRequest = $this->scanRequest(
            'K|GR60923569|GRULGHGR24014503.1|240|GFGTK|240000X1450X3.1|240|LOT0004',
        );
        $staleBatchRequest->merge(['batch_id' => $batchId]);
        try {
            $controller->scan($staleBatchRequest);
            $this->fail('A completed Foam batch must not accept more scans.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('batch_id', $exception->errors());
        }

        $third = $controller->scan($this->scanRequest(
            'K|GR60923570|GRULGHGR24014503.1|240|GFGTK|240000X1450X3.1|240|LOT0005',
        ));

        $this->assertSame(201, $third->getStatusCode());
        $this->assertSame($prefix.'002', FoamReceiving::query()->orderByDesc('id')->value('receiving_no'));
    }

    public function test_scan_rejects_type_quantity_and_dimensions_that_differ_from_item_master(): void
    {
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-1',
            'foam_code' => 'GRULGHGR24014503.1',
            'foam' => 'GFGTK',
            'foam_width' => 1450,
        ]);

        $controller = app(FoamReceivingController::class);
        $wrongType = $controller->scan($this->scanRequest(
            'K|GR60923566|GRULGHGR24014503.1|240|OTHER|240000X1450X3.1|240|0809261026',
        ));
        $wrongQuantity = $controller->scan($this->scanRequest(
            'K|GR60923566|GRULGHGR24014503.1|180|GFGTK|180000X1450X3.1|180|0809261027',
        ));
        $wrongWidth = $controller->scan($this->scanRequest(
            'K|GR60923566|GRULGHGR24014503.1|240|GFGTK|240000X1600X3.1|240|0809261028',
        ));
        $wrongThickness = $controller->scan($this->scanRequest(
            'K|GR60923566|GRULGHGR24014503.1|240|GFGTK|240000X1450X3.5|240|0809261029',
        ));

        $this->assertSame(422, $wrongType->getStatusCode());
        $this->assertSame(422, $wrongQuantity->getStatusCode());
        $this->assertSame(422, $wrongWidth->getStatusCode());
        $this->assertSame(422, $wrongThickness->getStatusCode());
        $this->assertSame(0, FoamReceiving::query()->count());
    }

    public function test_scan_rejects_invalid_segments_quantity_missing_fields_and_duplicates(): void
    {
        $controller = app(FoamReceivingController::class);
        $format = $controller->scan($this->scanRequest('wrong|barcode'));
        $emptyLooper = $controller->scan($this->scanRequest('K||FOAM|240|B|C|240|LOT'));
        $emptyFoam = $controller->scan($this->scanRequest('K|A||240|B|C|240|LOT'));
        $badQty = $controller->scan($this->scanRequest('K|A|FOAM|0|B|C|240|LOT'));
        $emptyLot = $controller->scan($this->scanRequest('K|A|FOAM|240|B|C|240|  '));
        DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-1',
            'foam_code' => 'GRULGHGR24014503.1',
            'foam' => 'GFGTK',
            'foam_width' => 1450,
        ]);
        $barcode = 'K|A|GRULGHGR24014503.1|240|GFGTK|240000X1450X3.1|240|LOT0001';
        $controller->scan($this->scanRequest($barcode));
        $duplicate = $controller->scan($this->scanRequest($barcode));

        $this->assertSame('Format barcode tidak valid. Barcode harus terdiri dari 8 segmen yang dipisahkan tanda "|".', $format->getData(true)['message']);
        $this->assertSame('Lot looper tidak valid', $emptyLooper->getData(true)['message']);
        $this->assertSame('Foam code tidak valid', $emptyFoam->getData(true)['message']);
        $this->assertSame('Qty foam tidak valid', $badQty->getData(true)['message']);
        $this->assertSame('Lot foaming tidak valid', $emptyLot->getData(true)['message']);
        $this->assertSame('Barcode ini sudah pernah di-receiving', $duplicate->getData(true)['message']);
        $this->assertSame(1, FoamReceiving::query()->count());
    }

    public function test_lot_column_migration_preserves_existing_values_and_rolls_back(): void
    {
        Schema::dropIfExists('warehouse_foams');
        Schema::drop('foam_receiving');
        Schema::create('foam_receiving', function (Blueprint $table): void {
            $table->id();
            $table->string('foam_code');
            $table->string('lot_production');
        });
        DB::table('foam_receiving')->insert([
            'foam_code' => 'FOAM-OLD',
            'lot_production' => '00001234',
        ]);

        $migration = require database_path('migrations/2026_10_19_000000_update_foam_receiving_lot_columns.php');
        $migration->up();
        $this->assertDatabaseHas('foam_receiving', [
            'foam_code' => 'FOAM-OLD',
            'lot_looper' => null,
            'lot_foaming' => '00001234',
        ]);
        $this->assertFalse(Schema::hasColumn('foam_receiving', 'lot_production'));

        $migration->down();
        $this->assertDatabaseHas('foam_receiving', [
            'foam_code' => 'FOAM-OLD',
            'lot_production' => '00001234',
        ]);
        $this->assertFalse(Schema::hasColumn('foam_receiving', 'lot_looper'));
        $this->assertFalse(Schema::hasColumn('foam_receiving', 'lot_foaming'));
    }

    public function test_warehouse_migration_backfills_existing_receivings_and_rolls_back_without_deleting_them(): void
    {
        Schema::dropIfExists('warehouse_foams');
        Schema::drop('foam_receiving');
        Schema::create('foam_receiving', function (Blueprint $table): void {
            $table->id();
            $table->string('foam_code');
            $table->string('lot_looper')->nullable();
            $table->string('lot_foaming');
            $table->string('type_foam')->nullable();
            $table->string('size_foam');
            $table->decimal('qty_foam', 12, 3);
            $table->timestamp('received_at');
            $table->unsignedBigInteger('received_by')->nullable();
        });
        DB::table('foam_receiving')->insert([
            'foam_code' => 'FOAM-OLD',
            'lot_looper' => 'LOOPER-OLD',
            'lot_foaming' => '00001234',
            'type_foam' => 'Type Foam',
            'size_foam' => 'SIZE',
            'qty_foam' => 10,
            'received_at' => now(),
            'received_by' => $this->operator->id,
        ]);

        $migration = require database_path('migrations/2026_10_19_090000_create_warehouse_foams_table.php');
        $migration->up();

        $this->assertDatabaseHas('foam_receiving', [
            'foam_code' => 'FOAM-OLD',
        ]);
        $this->assertDatabaseHas('warehouse_foams', [
            'foam_receiving_id' => 1,
            'lot_looper' => 'LOOPER-OLD',
            'lot_foaming' => '00001234',
            'qty' => 10,
            'status' => 'in_stock',
        ]);

        $migration->down();
        $this->assertSame(1, DB::table('foam_receiving')->count());
        $this->assertFalse(Schema::hasTable('warehouse_foams'));
    }

    public function test_remaining_stock_migration_backfills_stock_and_movement_history(): void
    {
        Schema::dropIfExists('warehouse_foam_movements');
        Schema::dropIfExists('warehouse_foams');
        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
            $table->decimal('qty', 12, 3);
            $table->string('status');
            $table->timestamp('received_at');
            $table->unsignedBigInteger('created_by')->nullable();
        });

        $receivedAt = now()->subDays(2)->startOfSecond();
        DB::table('warehouse_foams')->insert([
            [
                'id' => 1,
                'qty' => 10,
                'status' => 'in_stock',
                'received_at' => $receivedAt,
                'created_by' => $this->operator->id,
            ],
            [
                'id' => 2,
                'qty' => 12,
                'status' => 'issued',
                'received_at' => $receivedAt,
                'created_by' => $this->operator->id,
            ],
        ]);

        $migration = require database_path('migrations/2026_10_19_110000_add_remaining_stock_and_movements_to_warehouse_foams.php');
        $migration->up();

        $this->assertDatabaseHas('warehouse_foams', [
            'id' => 1,
            'qty_remaining' => 10,
            'status' => 'in_stock',
        ]);
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => 2,
            'qty_remaining' => 0,
            'status' => 'issued',
        ]);
        $this->assertDatabaseHas('warehouse_foam_movements', [
            'warehouse_foam_id' => 1,
            'type' => 'in',
            'qty' => 10,
            'qty_before' => 0,
            'qty_after' => 10,
            'created_at' => $receivedAt,
        ]);
        $this->assertDatabaseHas('warehouse_foam_movements', [
            'warehouse_foam_id' => 2,
            'type' => 'in',
            'qty' => 12,
            'created_at' => $receivedAt,
        ]);

        $migration->down();
        $this->assertSame(2, DB::table('warehouse_foams')->count());
        $this->assertFalse(Schema::hasColumn('warehouse_foams', 'qty_remaining'));
        $this->assertFalse(Schema::hasTable('warehouse_foam_movements'));
    }

    public function test_data_returns_seven_latest_date_groups_and_supports_date_filters(): void
    {
        $today = now('Asia/Jakarta')->startOfDay();
        for ($day = 0; $day < 8; $day++) {
            $date = $today->copy()->subDays($day);
            FoamReceiving::query()->create([
                'barcode_raw' => "BARCODE-{$day}",
                'foam_code' => "FOAM-{$day}",
                'lot_looper' => "LOOPER-{$day}",
                'type_foam' => 'Type Foam',
                'qty_foam' => 10 + $day,
                'size_foam' => '240000X1450X3.1',
                'lot_foaming' => "00000000{$day}",
                'receiving_date' => $date->toDateString(),
                'received_by' => $this->operator->id,
                'received_at' => now()->subDays($day),
            ]);
        }

        $controller = app(FoamReceivingController::class);
        $latest = $controller->data(Request::create('/foam-receiving/data', 'GET'));
        $this->assertCount(7, $latest->getData(true)['dates']);
        $this->assertTrue($latest->getData(true)['has_more']);
        $this->assertSame('LOOPER-0', $latest->getData(true)['dates'][0]['items'][0]['lot_looper']);
        $this->assertSame('000000000', $latest->getData(true)['dates'][0]['items'][0]['lot_foaming']);

        $filtered = $controller->data(Request::create('/foam-receiving/data', 'GET', [
            'start_date' => $today->toDateString(),
            'end_date' => $today->toDateString(),
        ]));
        $this->assertSame($today->toDateString(), $filtered->getData(true)['dates'][0]['date']);
        $this->assertSame(1, $filtered->getData(true)['dates'][0]['count']);
        $this->assertSame(1, $filtered->getData(true)['dates'][0]['roll_total']);

        $startOnly = $controller->data(Request::create('/foam-receiving/data', 'GET', [
            'start_date' => $today->toDateString(),
        ]));
        $endOnly = $controller->data(Request::create('/foam-receiving/data', 'GET', [
            'end_date' => $today->toDateString(),
        ]));
        $this->assertSame($today->toDateString(), $startOnly->getData(true)['dates'][0]['date']);
        $this->assertSame($today->toDateString(), $endOnly->getData(true)['dates'][0]['date']);
    }

    public function test_delete_removes_one_receiving_record(): void
    {
        $receiving = FoamReceiving::query()->create([
            'barcode_raw' => 'BARCODE-DELETE',
            'foam_code' => 'FOAM-DELETE',
            'type_foam' => null,
            'roll' => 1,
            'qty_foam' => 1,
            'size_foam' => 'SIZE',
            'lot_foaming' => '0001',
            'receiving_date' => now('Asia/Jakarta')->toDateString(),
            'received_by' => $this->operator->id,
            'received_at' => now(),
        ]);

        $response = app(FoamReceivingController::class)->destroy($receiving->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseMissing('foam_receiving', ['id' => $receiving->id]);
    }

    public function test_delete_removes_unused_in_stock_receiving_and_roll_but_preserves_issued_roll(): void
    {
        $inStockReceiving = $this->createReceiving('BARCODE-STOCK-DELETE');
        $inStockWarehouse = $this->createWarehouseFoam($inStockReceiving, 'in_stock');

        $response = app(FoamReceivingController::class)->destroy($inStockReceiving->id);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseMissing('warehouse_foams', ['id' => $inStockWarehouse->id]);
        $this->assertDatabaseMissing('foam_receiving', ['id' => $inStockReceiving->id]);

        $issuedReceiving = $this->createReceiving('BARCODE-ISSUED-DELETE');
        $issuedWarehouse = $this->createWarehouseFoam($issuedReceiving, 'issued');
        $blocked = app(FoamReceivingController::class)->destroy($issuedReceiving->id);

        $this->assertSame(422, $blocked->getStatusCode());
        $this->assertSame(
            'Data receiving tidak dapat dihapus karena histori pergerakan stok roll harus dipertahankan.',
            $blocked->getData(true)['message'],
        );
        $this->assertDatabaseHas('foam_receiving', ['id' => $issuedReceiving->id]);
        $this->assertDatabaseHas('warehouse_foams', ['id' => $issuedWarehouse->id]);
    }

    public function test_excel_export_keeps_lot_columns_as_text_in_the_correct_order(): void
    {
        $date = now('Asia/Jakarta')->toDateString();
        FoamReceiving::query()->create([
            'barcode_raw' => 'BARCODE-EXPORT',
            'foam_code' => 'FOAM-EXPORT',
            'lot_looper' => '00001234',
            'type_foam' => 'Type Foam',
            'roll' => 1,
            'qty_foam' => 1,
            'size_foam' => 'SIZE',
            'lot_foaming' => '0809261026',
            'receiving_date' => $date,
            'received_by' => $this->operator->id,
            'received_at' => now(),
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'foam-receiving-export-');
        $this->assertNotFalse($filePath);

        try {
            $contents = Excel::raw(new FoamReceivingExport($date), \Maatwebsite\Excel\Excel::XLSX);
            $this->assertNotFalse(file_put_contents($filePath, $contents));
            $sheet = IOFactory::load($filePath)->getActiveSheet();
            $this->assertSame('Lot Looper', $sheet->getCell('E1')->getValue());
            $this->assertSame('Lot Foaming', $sheet->getCell('J1')->getValue());
            $looperCell = $sheet->getCell('E2');
            $this->assertSame('00001234', $looperCell->getValue());
            $this->assertSame(DataType::TYPE_STRING, $looperCell->getDataType());
            $cell = $sheet->getCell('J2');
            $this->assertSame('0809261026', $cell->getValue());
            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        } finally {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }
    }

    public function test_excel_export_preview_returns_rows_for_the_selected_receiving_date(): void
    {
        $date = now('Asia/Jakarta')->toDateString();
        $this->createReceiving('BARCODE-PREVIEW');

        $response = app(FoamReceivingController::class)->export(
            Request::create("/foam-receiving/export/{$date}", 'GET', ['preview' => '1']),
            $date,
        );

        $preview = $response->getData(true);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $preview['total']);
        $this->assertSame('FOAM-TEST', $preview['rows'][0][3]);
        $this->assertSame('FOAMING-TEST', $preview['rows'][0][9]);
    }

    public function test_pdf_export_streams_inline_filtered_results_and_renders_empty_results(): void
    {
        $date = now('Asia/Jakarta')->toDateString();
        $otherDate = now('Asia/Jakarta')->subDay()->toDateString();
        $selected = $this->createReceiving('BARCODE-PDF-SELECTED');
        $selected->update(['receiving_date' => $date]);
        $other = $this->createReceiving('BARCODE-PDF-OTHER');
        $other->update(['receiving_date' => $otherDate]);
        $this->grantFoamReceivingViewPermission();

        $response = $this->actingAs($this->operator)
            ->get(parse_url(route('foam-receiving.pdf', $date), PHP_URL_PATH));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $emptyDate = now('Asia/Jakarta')->subDays(2)->toDateString();
        $this->actingAs($this->operator)
            ->get(parse_url(route('foam-receiving.pdf', $emptyDate), PHP_URL_PATH))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_pdf_export_rejects_data_over_the_configured_row_limit(): void
    {
        $date = now('Asia/Jakarta')->toDateString();
        foreach (['BARCODE-PDF-LIMIT-1', 'BARCODE-PDF-LIMIT-2'] as $barcode) {
            $receiving = $this->createReceiving($barcode);
            $receiving->update(['receiving_date' => $date]);
        }
        $this->grantFoamReceivingViewPermission();
        config(['pdf.max_rows' => 1]);

        $this->actingAs($this->operator)
            ->get(parse_url(route('foam-receiving.pdf', $date), PHP_URL_PATH))
            ->assertUnprocessable()
            ->assertSee('Data terlalu banyak untuk PDF, persempit filter tanggal');
    }

    public function test_pdf_export_requires_the_existing_view_permission(): void
    {
        $this->actingAs($this->operator)
            ->get(parse_url(route('foam-receiving.pdf', now('Asia/Jakarta')->toDateString()), PHP_URL_PATH))
            ->assertForbidden();
    }

    private function grantFoamReceivingViewPermission(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission = Permission::create([
            'name' => 'foam-receiving.view',
            'guard_name' => 'web',
        ]);
        $this->operator->givePermissionTo($permission);
    }

    private function scanRequest(string $barcode): Request
    {
        $request = Request::create('/foam-receiving/scan', 'POST', ['barcode' => $barcode]);
        $request->setUserResolver(fn (): User => $this->operator);

        return $request;
    }

    private function createReceiving(string $barcode): FoamReceiving
    {
        return FoamReceiving::query()->create([
            'barcode_raw' => $barcode,
            'foam_code' => 'FOAM-TEST',
            'lot_looper' => 'LOOPER-TEST',
            'type_foam' => 'Type Foam',
            'roll' => 1,
            'qty_foam' => 10,
            'size_foam' => 'SIZE',
            'lot_foaming' => 'FOAMING-TEST',
            'receiving_date' => now('Asia/Jakarta')->toDateString(),
            'received_by' => $this->operator->id,
            'received_at' => now(),
        ]);
    }

    private function createWarehouseFoam(FoamReceiving $receiving, string $status): WarehouseFoam
    {
        return WarehouseFoam::query()->create([
            'foam_receiving_id' => $receiving->id,
            'foam_code' => $receiving->foam_code,
            'lot_looper' => $receiving->lot_looper,
            'lot_foaming' => $receiving->lot_foaming,
            'type_foam' => $receiving->type_foam,
            'size_foam' => $receiving->size_foam,
            'qty' => $receiving->qty_foam,
            'qty_remaining' => $status === 'in_stock' ? $receiving->qty_foam : 0,
            'status' => $status,
            'received_at' => $receiving->received_at,
            'created_by' => $receiving->received_by,
        ]);
    }
}
