<?php

namespace Tests\Feature;

use App\Exports\WarehouseFoamExport;
use App\Http\Controllers\WarehouseFoamController;
use App\Models\User;
use App\Models\WarehouseFoam;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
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
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->timestamp('issued_at')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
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
            'issued_by' => $this->operator->id,
        ]);

        try {
            $controller->issue($this->request(), $foam->id);
            $this->fail('Expected issuing an already issued roll to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $returned = $controller->undoIssue($foam->id);
        $this->assertSame(200, $returned->getStatusCode());
        $this->assertDatabaseHas('warehouse_foams', [
            'id' => $foam->id,
            'status' => 'in_stock',
            'issued_at' => null,
            'issued_by' => null,
        ]);

        try {
            $controller->undoIssue($foam->id);
            $this->fail('Expected undoing a non-issued roll to fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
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
            $this->assertSame('Lot Foaming', $sheet->getCell('G1')->getValue());
            $this->assertSame('Lokasi', $sheet->getCell('H1')->getValue());
            $this->assertSame('Tanggal Masuk', $sheet->getCell('J1')->getValue());
            $this->assertSame('Aksi', $sheet->getCell('K1')->getValue());
            $this->assertSame('00001234', $sheet->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
            $this->assertSame('00005678', $sheet->getCell('G2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('G2')->getDataType());
            $this->assertSame('K', $sheet->getHighestColumn());
            $this->assertSame(2, $sheet->getHighestRow());
        } finally {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }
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
            'status' => $status,
            'received_at' => $receivedAt,
            'created_by' => $this->operator->id,
        ]);
    }
}
