<?php

namespace Tests\Feature;

use App\Exports\WarehouseFoamExport;
use App\Http\Controllers\WarehouseFoamController;
use App\Models\JoinFoamScan;
use App\Models\SchWipHeader;
use App\Models\User;
use App\Models\WarehouseFoam;
use App\Services\WarehouseFoamStockService;
use DateTimeInterface;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class WarehouseFoamTest extends TestCase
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

        Schema::create('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id')->primary();
            $table->date('schedule_date')->nullable();
            $table->string('shift')->nullable();
            $table->unsignedInteger('revisi')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->timestamps();
        });
        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wip_schedule_item_id');
            $table->string('barcode_raw');
            $table->string('foam_code_scan');
            $table->boolean('is_alt')->default(false);
            $table->decimal('aktual', 10, 3);
            $table->string('lot_produksi')->nullable();
            $table->unsignedBigInteger('scanned_by')->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();
        });
        Schema::create('join_foam_trial_usages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wip_schedule_item_id');
            $table->decimal('meter', 10, 2);
            $table->timestamps();
        });

        $this->operator = User::query()->create([
            'name' => 'Warehouse Operator',
            'username' => 'warehouse-operator',
            'email' => 'warehouse-operator@example.test',
            'password' => 'password',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_foam_movements');
        Schema::dropIfExists('join_foam_trial_usages');
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('sch_wip_headers');
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_data_filters_by_received_date_and_status_and_returns_stock_summaries(): void
    {
        $today = now();
        $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'FOAMING-A', 10, $today);
        $this->createFoam(2, 'in_stock', 'FOAM-B', 'LOOPER-B', 'FOAMING-B', 15, $today);
        $this->createFoam(3, 'issued', 'FOAM-C', 'LOOPER-C', 'FOAMING-C', 20, $today->copy()->subDay());

        $response = app(WarehouseFoamController::class)->data(Request::create('/warehouse-foam/data', 'GET', [
            'start_date' => $today->toDateString(),
            'end_date' => $today->toDateString(),
            'status' => 'in_stock',
        ]));
        $data = $response->getData(true);

        $this->assertCount(2, $data['items']);
        $this->assertContains('LOOPER-A', array_column($data['items'], 'lot_looper'));
        $this->assertContains('FOAMING-A', array_column($data['items'], 'lot_foaming'));
        $this->assertSame(2, $data['summary']['in_stock_rolls']);
        $this->assertEquals(25.0, $data['summary']['in_stock_qty']);
        $this->assertSame(1, $data['summary']['issued_rolls']);
    }

    public function test_query_string_foam_and_lot_filters_are_applied(): void
    {
        $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'LOT-A', 10, now());
        $this->createFoam(2, 'in_stock', 'FOAM-A', 'LOOPER-B', 'LOT-B', 15, now());

        $response = app(\App\Http\Controllers\WarehouseFoamController::class)->data(
            Request::create('/warehouse-foam/data', 'GET', [
                'foam_code' => 'FOAM-A',
                'lot_foaming' => 'LOT-B',
            ]),
        );

        $this->assertCount(1, $response->getData(true)['items']);
        $this->assertSame('LOT-B', $response->getData(true)['items'][0]['lot_foaming']);
    }

    public function test_width_foam_is_parsed_from_size_foam_and_invalid_sizes_use_dash(): void
    {
        $foam = new WarehouseFoam(['size_foam' => ' 120000 x 1700 X 6.1 ']);
        $this->assertSame('1700', $foam->width_foam);

        $foam->size_foam = '240000x1450x3.1';
        $this->assertSame('1450', $foam->width_foam);

        $foam->size_foam = '120000X1700';
        $this->assertSame('-', $foam->width_foam);

        $foam->size_foam = null;
        $this->assertSame('-', $foam->width_foam);

        $storedFoam = $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'LOT-A', 10, now());
        $data = app(WarehouseFoamController::class)
            ->data(Request::create('/warehouse-foam/data', 'GET'))
            ->getData(true);

        $this->assertSame('1450', $data['items'][0]['width_foam']);
        $this->assertSame('240000X1450X3.1', $storedFoam->size_foam);
    }

    public function test_location_can_be_updated_and_is_limited_to_fifty_characters(): void
    {
        $foam = $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'FOAMING-A', 10, now());
        $controller = app(WarehouseFoamController::class);

        $response = $controller->updateLocation($this->request(['location' => 'A-01-02']), $foam->id);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('warehouse_foams', ['id' => $foam->id, 'location' => 'A-01-02']);

        try {
            $controller->updateLocation($this->request(['location' => str_repeat('A', 51)]), $foam->id);
            $this->fail('Expected the location length validation to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('location', $exception->errors());
        }
    }

    public function test_issue_and_undo_issue_enforce_valid_status_transitions(): void
    {
        $foam = $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'FOAMING-A', 10, now());
        $controller = app(WarehouseFoamController::class);

        $issued = $controller->issue($this->request(), $foam->id);
        $this->assertSame(200, $issued->getStatusCode());
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $foam->id,
            'status' => 'issued',
            'qty_remaining' => 0,
            'issued_by' => $this->operator->id,
        ]);

        try {
            $controller->issue($this->request(), $foam->id);
            $this->fail('Expected issuing an already issued roll to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $returned = $controller->undoIssue($this->request(), $foam->id);
        $this->assertSame(200, $returned->getStatusCode());
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $foam->id,
            'status' => 'in_stock',
            'qty_remaining' => 10,
            'issued_at' => null,
            'issued_by' => null,
        ]);
        $this->assertDatabaseHas('warehouse_foam_movements', [
            'warehouse_foam_id' => $foam->id,
            'type' => 'out',
            'qty' => 10,
            'qty_before' => 10,
            'qty_after' => 0,
        ]);
        $this->assertDatabaseHas('warehouse_foam_movements', [
            'warehouse_foam_id' => $foam->id,
            'type' => 'reverse',
            'qty' => 10,
            'qty_before' => 0,
            'qty_after' => 10,
        ]);

        try {
            $controller->undoIssue($this->request(), $foam->id);
            $this->fail('Expected undoing a non-issued roll to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
    }

    public function test_partial_stock_is_reflected_in_the_total_and_row_data(): void
    {
        $foam = $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'FOAMING-A', 10, now());
        $foam->setRemainingQuantity(3.5);
        $foam->save();

        $data = app(WarehouseFoamController::class)
            ->data(Request::create('/warehouse-foam/data', 'GET'))
            ->getData(true);

        $this->assertEquals(3.5, $data['summary']['in_stock_qty']);
        $this->assertEquals(3.5, $data['items'][0]['qty_remaining']);
        $this->assertTrue($data['items'][0]['is_partial']);
    }

    public function test_stock_service_consumes_partial_qty_and_rejects_overconsumption(): void
    {
        $foam = $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'FOAMING-A', 10, now());
        $service = app(WarehouseFoamStockService::class);

        $movement = $service->consume($foam->id, 3.25, userId: $this->operator->id);

        $this->assertSame('out', $movement->type);
        $this->assertEquals(10, $movement->qty_before);
        $this->assertEquals(6.75, $movement->qty_after);
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $foam->id,
            'status' => 'in_stock',
            'qty_remaining' => 6.75,
        ]);

        try {
            $service->consume($foam->id, 6.76, userId: $this->operator->id);
            $this->fail('Expected consuming more than the remaining qty to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('qty', $exception->errors());
        }
    }

    public function test_stock_correction_records_the_physical_count_as_an_adjustment(): void
    {
        $foam = $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'FOAMING-A', 100, now());
        $foam->qty_remaining = 80;
        $foam->save();

        $corrected = app(WarehouseFoamStockService::class)->correctQuantity(
            $foam,
            75.5,
            'Hasil hitung fisik',
            $this->operator->id,
        );

        $this->assertSame(75.5, (float) $corrected->fresh()->qty_remaining);
        $this->assertDatabaseHas('warehouse_foam_movements', [
            'warehouse_foam_id' => $foam->id,
            'type' => 'adjustment',
            'qty' => -4.5,
            'qty_before' => 80,
            'qty_after' => 75.5,
            'note' => 'Koreksi stok warehouse: Hasil hitung fisik',
            'user_id' => $this->operator->id,
        ]);
    }

    public function test_stock_service_reverses_a_movement_only_once(): void
    {
        $foam = $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'FOAMING-A', 10, now());
        $service = app(WarehouseFoamStockService::class);
        $movement = $service->consume($foam->id, 4, userId: $this->operator->id);

        $reverse = $service->reverse($movement->id, $this->operator->id);

        $this->assertSame('reverse', $reverse->type);
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $foam->id,
            'status' => 'in_stock',
            'qty_remaining' => 10,
        ]);

        try {
            $service->reverse($movement->id, $this->operator->id);
            $this->fail('Expected reversing a movement twice to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('movement', $exception->errors());
        }

        try {
            $movement->update(['note' => 'edited']);
            $this->fail('Expected stock movements to be immutable.');
        } catch (\LogicException) {
        }

        try {
            $movement->delete();
            $this->fail('Expected stock movements to be immutable.');
        } catch (\LogicException) {
        }

        $this->assertDatabaseHas('warehouse_foam_movements', [
            'id' => $movement->id,
            'type' => 'out',
            'note' => null,
        ]);
    }

    public function test_movement_history_formats_join_foam_reference_and_hides_unknown_references(): void
    {
        $foam = $this->createFoam(1, 'in_stock', 'FOAM-A', 'LOOPER-A', 'FOAMING-A', 10, now());
        $header = SchWipHeader::query()->create(['schedule_date' => '2026-10-19']);
        $item = $header->items()->create(['wip_code' => 'WIP-TEST']);
        $scan = JoinFoamScan::query()->create([
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'K|LOOPER-A|FOAM-A|240|B|C|10|FOAMING-A',
            'foam_code_scan' => 'FOAM-A',
            'aktual' => 10,
            'scanned_by' => $this->operator->id,
            'scanned_at' => now(),
        ]);

        DB::table('warehouse_foam_movements')->insert([
            [
                'warehouse_foam_id' => $foam->id,
                'type' => 'out',
                'qty' => 2,
                'qty_before' => 10,
                'qty_after' => 8,
                'reference_type' => $scan->getMorphClass(),
                'reference_id' => $scan->id,
                'user_id' => $this->operator->id,
                'created_at' => now(),
            ],
            [
                'warehouse_foam_id' => $foam->id,
                'type' => 'adjustment',
                'qty' => 1,
                'qty_before' => 8,
                'qty_after' => 9,
                'reference_type' => null,
                'reference_id' => null,
                'user_id' => $this->operator->id,
                'created_at' => now()->subSecond(),
            ],
        ]);

        $response = app(WarehouseFoamController::class)->movements($foam->id);
        $movements = $response->getData(true)['movements'];

        $this->assertSame("Join Foam · {$header->wip_id} · WIP-TEST", $movements[0]['reference_label']);
        $this->assertSame('-', $movements[1]['reference_label']);
    }

    public function test_export_uses_table_column_order_and_preserves_lot_codes_as_text(): void
    {
        $this->createFoam(1, 'in_stock', 'FOAM-A', '00001234', '00005678', 10, now());
        $this->createFoam(2, 'issued', 'FOAM-B', 'LOOPER-B', 'FOAMING-B', 20, now());

        $filePath = tempnam(sys_get_temp_dir(), 'warehouse-foam-export-');
        $this->assertNotFalse($filePath);

        try {
            $contents = Excel::raw(
                new WarehouseFoamExport(['status' => 'in_stock']),
                \Maatwebsite\Excel\Excel::XLSX,
            );
            $this->assertNotFalse(file_put_contents($filePath, $contents));
            $sheet = IOFactory::load($filePath)->getActiveSheet();

            $this->assertSame('Foam Code', $sheet->getCell('B1')->getValue());
            $this->assertSame('Lot Looper', $sheet->getCell('C1')->getValue());
            $this->assertSame('Qty Sisa', $sheet->getCell('F1')->getValue());
            $this->assertSame('Width Foam', $sheet->getCell('H1')->getValue());
            $this->assertSame(1450, $sheet->getCell('H2')->getValue());
            $this->assertSame('Lot Foaming', $sheet->getCell('I1')->getValue());
            $this->assertSame('Lokasi', $sheet->getCell('J1')->getValue());
            $this->assertSame('Tanggal Masuk', $sheet->getCell('L1')->getValue());
            $this->assertSame('Aksi', $sheet->getCell('M1')->getValue());
            $this->assertSame('00001234', $sheet->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            $this->assertSame('00005678', $sheet->getCell('I2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('I2')->getDataType());
            $this->assertSame('N', $sheet->getHighestColumn());
            $this->assertSame('Sumber', $sheet->getCell('N1')->getValue());
            $this->assertSame(2, $sheet->getHighestRow());
        } finally {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }
    }

    public function test_pdf_export_streams_filtered_warehouse_rows_inline(): void
    {
        $this->withoutMiddleware();
        $date = now()->toDateString();
        $this->createFoam(1, 'in_stock', 'FOAM-PDF', 'LOOPER-1', 'LOT-1', 10, now());
        $this->createFoam(2, 'issued', 'FOAM-OTHER', 'LOOPER-2', 'LOT-2', 20, now()->subDay());

        $url = route('warehouse-foam.pdf', [
            'start_date' => $date,
            'end_date' => $date,
            'status' => 'in_stock',
        ]);
        $response = $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $url = route('warehouse-foam.pdf', ['foam_code' => 'NO-MATCH']);
        $this->get(parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    private function request(array $data = []): Request
    {
        $request = Request::create('/warehouse-foam/action', 'POST', $data);
        $request->setUserResolver(fn (): User => $this->operator);

        return $request;
    }

    private function createFoam(
        int $receivingId,
        string $status,
        string $foamCode,
        string $lotLooper,
        string $lotFoaming,
        float $qty,
        \DateTimeInterface $receivedAt,
    ): WarehouseFoam {
        return WarehouseFoam::query()->create([
            'foam_receiving_id' => $receivingId,
            'foam_code' => $foamCode,
            'lot_looper' => $lotLooper,
            'lot_foaming' => $lotFoaming,
            'type_foam' => 'Type Foam',
            'size_foam' => '240000X1450X3.1',
            'qty' => $qty,
            'qty_remaining' => $status === 'in_stock' ? $qty : 0,
            'status' => $status,
            'received_at' => $receivedAt,
            'created_by' => $this->operator->id,
        ]);
    }
}
