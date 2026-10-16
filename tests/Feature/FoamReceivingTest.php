<?php

namespace Tests\Feature;

use App\Exports\FoamReceivingExport;
use App\Http\Controllers\FoamReceivingController;
use App\Models\FoamReceiving;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class FoamReceivingTest extends TestCase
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
            $table->string('id_barang')->primary();
            $table->string('foam_code')->nullable();
            $table->string('foam')->nullable();
        });

        Schema::create('foam_receiving', function (Blueprint $table): void {
            $table->id();
            $table->string('barcode_raw')->unique();
            $table->string('foam_code')->index();
            $table->string('type_foam')->nullable();
            $table->unsignedInteger('roll')->default(1);
            $table->decimal('qty_foam', 12, 3);
            $table->string('size_foam');
            $table->string('lot_production');
            $table->date('receiving_date')->index();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at');
            $table->timestamps();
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
        Schema::dropIfExists('foam_receiving');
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
            'barcode_raw' => 'K|GR60923566|grulghgr24014503.1|240|GFGTK|240000X1450X3.1|240|0809261026',
            'foam_code' => 'GRULGHGR24014503.1',
            'type_foam' => 'GFGTK',
            'roll' => 1,
            'qty_foam' => 240,
            'size_foam' => '240000X1450X3.1',
            'lot_production' => '0809261026',
            'received_by' => $this->operator->id,
        ]);
        $this->assertSame(
            now('Asia/Jakarta')->toDateString(),
            FoamReceiving::query()->firstOrFail()->receiving_date->toDateString(),
        );
        $this->assertSame(1, $response->getData(true)['item']['roll']);
        $this->assertSame(1, $response->getData(true)['group']['roll_total']);
    }

    public function test_scan_saves_without_master_type_and_returns_warning(): void
    {
        $response = app(FoamReceivingController::class)->scan($this->scanRequest(
            'K|GR60923566|UNKNOWN-FOAM|240|GFGTK|240000X1450X3.1|240|0809261026',
        ));

        $this->assertSame(201, $response->getStatusCode());
        $this->assertTrue($response->getData(true)['warning']);
        $this->assertSame('Foam code tidak ditemukan di master, type foam kosong', $response->getData(true)['message']);
        $this->assertDatabaseHas('foam_receiving', [
            'foam_code' => 'UNKNOWN-FOAM',
            'type_foam' => null,
        ]);
    }

    public function test_scan_rejects_invalid_segments_quantity_missing_fields_and_duplicates(): void
    {
        $controller = app(FoamReceivingController::class);
        $format = $controller->scan($this->scanRequest('wrong|barcode'));
        $emptyFoam = $controller->scan($this->scanRequest('K|A||240|B|C|240|LOT'));
        $badQty = $controller->scan($this->scanRequest('K|A|FOAM|0|B|C|240|LOT'));
        $emptyLot = $controller->scan($this->scanRequest('K|A|FOAM|240|B|C|240|  '));
        $barcode = 'K|A|FOAM|240|B|C|240|LOT0001';
        $controller->scan($this->scanRequest($barcode));
        $duplicate = $controller->scan($this->scanRequest($barcode));

        $this->assertSame('Format barcode tidak valid', $format->getData(true)['message']);
        $this->assertSame('Foam code tidak valid', $emptyFoam->getData(true)['message']);
        $this->assertSame('Qty foam tidak valid', $badQty->getData(true)['message']);
        $this->assertSame('Lot production tidak valid', $emptyLot->getData(true)['message']);
        $this->assertSame('Barcode ini sudah pernah di-receiving', $duplicate->getData(true)['message']);
        $this->assertSame(1, FoamReceiving::query()->count());
    }

    public function test_data_returns_seven_latest_date_groups_and_supports_date_filters(): void
    {
        $today = now('Asia/Jakarta')->startOfDay();
        for ($day = 0; $day < 8; $day++) {
            $date = $today->copy()->subDays($day);
            FoamReceiving::query()->create([
                'barcode_raw' => "BARCODE-{$day}",
                'foam_code' => "FOAM-{$day}",
                'type_foam' => 'Type Foam',
                'qty_foam' => 10 + $day,
                'size_foam' => '240000X1450X3.1',
                'lot_production' => "00000000{$day}",
                'receiving_date' => $date->toDateString(),
                'received_by' => $this->operator->id,
                'received_at' => now()->subDays($day),
            ]);
        }

        $controller = app(FoamReceivingController::class);
        $latest = $controller->data(Request::create('/foam-receiving/data', 'GET'));
        $this->assertCount(7, $latest->getData(true)['dates']);
        $this->assertTrue($latest->getData(true)['has_more']);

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
            'lot_production' => '0001',
            'receiving_date' => now('Asia/Jakarta')->toDateString(),
            'received_by' => $this->operator->id,
            'received_at' => now(),
        ]);

        $response = app(FoamReceivingController::class)->destroy($receiving->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseMissing('foam_receiving', ['id' => $receiving->id]);
    }

    public function test_excel_export_keeps_leading_zeroes_in_lot_production(): void
    {
        $date = now('Asia/Jakarta')->toDateString();
        FoamReceiving::query()->create([
            'barcode_raw' => 'BARCODE-EXPORT',
            'foam_code' => 'FOAM-EXPORT',
            'type_foam' => 'Type Foam',
            'roll' => 1,
            'qty_foam' => 1,
            'size_foam' => 'SIZE',
            'lot_production' => '0809261026',
            'receiving_date' => $date,
            'received_by' => $this->operator->id,
            'received_at' => now(),
        ]);

        $filePath = tempnam(sys_get_temp_dir(), 'foam-receiving-export-');
        $this->assertNotFalse($filePath);

        try {
            $contents = Excel::raw(new FoamReceivingExport($date), \Maatwebsite\Excel\Excel::XLSX);
            $this->assertNotFalse(file_put_contents($filePath, $contents));
            $cell = IOFactory::load($filePath)->getActiveSheet()->getCell('G2');
            $this->assertSame('0809261026', $cell->getValue());
            $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
        } finally {
            if (is_file($filePath)) {
                unlink($filePath);
            }
        }
    }

    private function scanRequest(string $barcode): Request
    {
        $request = Request::create('/foam-receiving/scan', 'POST', ['barcode' => $barcode]);
        $request->setUserResolver(fn (): User => $this->operator);

        return $request;
    }
}
