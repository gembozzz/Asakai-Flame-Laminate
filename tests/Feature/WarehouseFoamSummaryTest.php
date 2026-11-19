<?php

namespace Tests\Feature;

use App\Exports\WarehouseFoamSummaryExport;
use App\Exports\WarehouseFoamSummaryLotsSheet;
use App\Exports\WarehouseFoamSummarySheet;
use App\Http\Controllers\WarehouseFoamSummaryController;
use App\Models\User;
use App\Models\WarehouseFoam;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class WarehouseFoamSummaryTest extends TestCase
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
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('location', 50)->nullable();
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
            $table->timestamp('issued_at')->nullable();
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->operator = User::query()->create([
            'name' => 'Summary Operator',
            'username' => 'summary-operator',
            'email' => 'summary-operator@example.test',
            'password' => 'password',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_summary_aggregates_stock_and_hides_zero_stock_groups_by_default(): void
    {
        $oldest = now()->subDays(4);
        $latest = now()->subDay();
        $this->createFoam(1, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-1', 'in_stock', 10, $oldest);
        $this->createFoam(2, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-1', 'in_stock', 12, $latest, 5);
        $this->createFoam(3, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-2', 'issued', 7, now()->subDays(2));
        $this->createFoam(4, 'FOAM-B', 'Type B', 'SIZE-B', 'LOT-3', 'issued', 15, now());

        $controller = app(WarehouseFoamSummaryController::class);
        $response = $controller->data(Request::create('/warehouse-foam/summary/data', 'GET'));
        $data = $response->getData(true);

        $this->assertCount(1, $data['items']);
        $this->assertSame('FOAM-A', $data['items'][0]['foam_code']);
        $this->assertSame(1, $data['items'][0]['lot_count']);
        $this->assertSame(2, $data['items'][0]['roll_in_stock']);
        $this->assertSame(1, $data['items'][0]['roll_partial']);
        $this->assertEquals(15.0, $data['items'][0]['qty_in_stock']);
        $this->assertSame(1, $data['items'][0]['roll_issued']);
        $this->assertSame(1, $data['summary']['foam_types']);
        $this->assertSame(2, $data['summary']['in_stock_rolls']);
        $this->assertEquals(15.0, $data['summary']['in_stock_qty']);
        $this->assertCount(2, $data['types']);

        $includingZero = $controller->data(Request::create('/warehouse-foam/summary/data', 'GET', [
            'show_zero' => '1',
        ]))->getData(true);
        $this->assertCount(2, $includingZero['items']);
        $this->assertSame(0, $includingZero['items'][1]['roll_in_stock']);
        $this->assertSame('', $includingZero['items'][1]['oldest_received_at']);
        $this->assertSame('', $includingZero['items'][1]['newest_received_at']);
        $this->assertSame(2, $includingZero['summary']['foam_types']);

        $empty = $controller->data(Request::create('/warehouse-foam/summary/data', 'GET', [
            'stock' => 'empty',
        ]))->getData(true);
        $this->assertCount(1, $empty['items']);
        $this->assertSame('FOAM-B', $empty['items'][0]['foam_code']);
        $this->assertSame(1, $empty['summary']['foam_types']);
        $this->assertSame(0, $empty['summary']['in_stock_rolls']);
        $this->assertEquals(0.0, $empty['summary']['in_stock_qty']);

        $legacyShowEmpty = $controller->data(Request::create('/warehouse-foam/summary/data', 'GET', [
            'show_empty' => '1',
        ]))->getData(true);
        $this->assertCount(2, $legacyShowEmpty['items']);
    }

    public function test_summary_filters_received_date_and_type_foam(): void
    {
        $today = now();
        $this->createFoam(1, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-A', 'in_stock', 10, $today);
        $this->createFoam(2, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-B', 'in_stock', 11, $today->copy()->subDay());
        $this->createFoam(3, 'FOAM-B', 'Type B', 'SIZE-B', 'LOT-C', 'in_stock', 12, $today);

        $response = app(WarehouseFoamSummaryController::class)->data(
            Request::create('/warehouse-foam/summary/data', 'GET', [
                'start_date' => $today->toDateString(),
                'end_date' => $today->toDateString(),
                'type_foam' => 'Type A',
            ]),
        );
        $data = $response->getData(true);

        $this->assertCount(1, $data['items']);
        $this->assertSame('FOAM-A', $data['items'][0]['foam_code']);
        $this->assertSame(1, $data['items'][0]['roll_in_stock']);
        $this->assertEquals(10.0, $data['summary']['in_stock_qty']);
    }

    public function test_stock_filter_segment_maps_legacy_checkbox_url_to_all(): void
    {
        $this->app->instance(
            'request',
            Request::create('/warehouse-foam/summary', 'GET', ['show_zero' => '1']),
        );
        $html = view('components.stock-filter-segment')->render();

        $this->assertStringContainsString('name="stock" value="all"', $html);
        $this->assertSame(3, substr_count($html, 'role="radio"'));
        $this->assertSame(1, substr_count($html, 'aria-checked="true"'));
        $this->assertStringNotContainsString('name="show_zero"', $html);
    }

    public function test_detail_returns_fifo_lots_with_conditional_roll_totals(): void
    {
        $this->createFoam(1, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-NEW', 'in_stock', 10, now()->subDay());
        $this->createFoam(2, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-OLD', 'in_stock', 8, now()->subDays(5));
        $this->createFoam(3, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-OLD', 'issued', 9, now()->subDays(4));
        $this->createFoam(4, 'FOAM-A', 'Type A', 'SIZE-A', 'LOT-ISSUED', 'issued', 6, now()->subDays(8));

        $response = app(WarehouseFoamSummaryController::class)->detail(
            Request::create('/warehouse-foam/summary/detail', 'GET', [
                'foam_code' => 'FOAM-A',
                'type_foam' => 'Type A',
                'size_foam' => 'SIZE-A',
            ]),
        );
        $lots = $response->getData(true)['lots'];

        $this->assertSame(['LOT-ISSUED', 'LOT-OLD', 'LOT-NEW'], array_column($lots, 'lot_foaming'));
        $this->assertSame(0, $lots[0]['roll_in_stock']);
        $this->assertSame(1, $lots[0]['roll_issued']);
        $this->assertEquals(0.0, $lots[0]['qty_in_stock']);
        $this->assertSame(1, $lots[1]['roll_in_stock']);
        $this->assertSame(1, $lots[1]['roll_issued']);
        $this->assertEquals(8.0, $lots[1]['qty_in_stock']);
    }

    public function test_export_contains_summary_and_fifo_lot_sheets_with_filters(): void
    {
        $this->createFoam(1, 'FOAM-A', 'Type A', 'SIZE-A', '00001234', 'in_stock', 10, now(), 5);
        $this->createFoam(3, 'FOAM-A', 'Type A', 'SIZE-A', '00005678', 'issued', 5, now()->subDays(2));
        $this->createFoam(2, 'FOAM-B', 'Type B', 'SIZE-B', 'LOT-B', 'in_stock', 20, now());
        $this->createFoam(4, 'FOAM-C', 'Type C', 'SIZE-C', 'LOT-C', 'issued', 15, now());

        $filePath = tempnam(sys_get_temp_dir(), 'warehouse-foam-summary-export-');
        $this->assertNotFalse($filePath);

        try {
            $contents = Excel::raw(
                new WarehouseFoamSummaryExport(['type_foam' => 'Type A']),
                \Maatwebsite\Excel\Excel::XLSX,
            );
            $this->assertNotFalse(file_put_contents($filePath, $contents));
            $spreadsheet = IOFactory::load($filePath);

            $this->assertSame(2, $spreadsheet->getSheetCount());
            $main = $spreadsheet->getSheet(0);
            $this->assertSame('Foam Code', $main->getCell('B1')->getValue());
            $this->assertSame('Roll In Stock', $main->getCell('F1')->getValue());
            $this->assertSame('Roll Sisa', $main->getCell('G1')->getValue());
            $this->assertSame('Aksi', $main->getCell('L1')->getValue());
            $this->assertSame('FOAM-A', $main->getCell('B2')->getValue());
            $this->assertSame(1, $main->getCell('G2')->getValue());
            $this->assertSame(2, $main->getHighestRow());

            $lots = $spreadsheet->getSheet(1);
            $this->assertSame('Lot Foaming', $lots->getCell('D1')->getValue());
            $this->assertContains('00001234', [
                $lots->getCell('D2')->getValue(),
                $lots->getCell('D3')->getValue(),
            ]);
            $this->assertSame(3, $lots->getHighestRow());
            $this->assertContains('00005678', [
                $lots->getCell('D2')->getValue(),
                $lots->getCell('D3')->getValue(),
            ]);
            $this->assertSame(
                DataType::TYPE_STRING,
                $lots->getCell('D2')->getDataType(),
            );
            $this->assertSame(
                DataType::TYPE_STRING,
                $lots->getCell('D3')->getDataType(),
            );

            $emptySheets = (new WarehouseFoamSummaryExport(['stock' => 'empty']))->sheets();
            /** @var array{WarehouseFoamSummarySheet, WarehouseFoamSummaryLotsSheet} $emptySheets */
            $this->assertSame(['FOAM-C'], $emptySheets[0]->collection()->pluck('foam_code')->all());
            $this->assertSame(['FOAM-C'], $emptySheets[1]->collection()->pluck('foam_code')->unique()->all());
        } finally {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }
    }

    private function createFoam(
        int $receivingId,
        string $foamCode,
        ?string $type,
        string $size,
        string $lot,
        string $status,
        float $qty,
        \DateTimeInterface $receivedAt,
        ?float $qtyRemaining = null,
    ): WarehouseFoam {
        return WarehouseFoam::query()->create([
            'foam_receiving_id' => $receivingId,
            'foam_code' => $foamCode,
            'lot_looper' => "LOOPER-{$receivingId}",
            'lot_foaming' => $lot,
            'type_foam' => $type,
            'size_foam' => $size,
            'qty' => $qty,
            'qty_remaining' => $qtyRemaining ?? ($status === 'in_stock' ? $qty : 0),
            'status' => $status,
            'received_at' => $receivedAt,
            'created_by' => $this->operator->id,
        ]);
    }
}
