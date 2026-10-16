<?php

namespace Tests\Feature;

use App\Http\Controllers\JoinFoamController;
use App\Models\JoinFoamScan;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class JoinFoamTest extends TestCase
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
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
        });

        Schema::create('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id')->primary();
            $table->date('schedule_date')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->string('wip_type')->default('REGULAR');
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('type_foam')->nullable();
            $table->unsignedInteger('roll')->nullable();
            $table->decimal('meter', 12, 3)->nullable();
            $table->unsignedInteger('actual_roll')->default(0);
            $table->decimal('actual_meter', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wip_schedule_item_id')->constrained('sch_wips')->cascadeOnDelete();
            $table->string('barcode_raw')->unique();
            $table->string('foam_code_scan');
            $table->decimal('aktual', 12, 3);
            $table->string('lot_produksi');
            $table->foreignId('scanned_by')->constrained('users');
            $table->timestamp('scanned_at');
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
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('sch_wip_headers');
        Schema::dropIfExists('item_masters');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_schedule_lookup_trims_and_matches_schedule_code_case_insensitively(): void
    {
        $header = SchWipHeader::query()->create([
            'wip_id' => 'WIP-261014',
            'schedule_date' => '2026-10-14',
        ]);
        $header->items()->create([
            'wip_code' => 'WIP-01',
            'foam_code' => 'FOAM-01',
            'type_foam' => 'Foam Type',
            'roll' => 2,
            'meter' => 480,
        ]);
        $request = Request::create('/production/join-foam/schedule', 'POST', [
            'schedule_code' => '  wip-261014 ',
        ]);

        $response = app(JoinFoamController::class)->schedule($request);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('wip-261014', $response->getData(true)['schedule']['wip_id']);
        $this->assertSame('REGULAR', $response->getData(true)['items'][0]['wip_type']);
        $this->assertSame('Belum mulai', $response->getData(true)['items'][0]['status']);
    }

    public function test_scan_saves_barcode_actual_lot_and_summary_using_master_foam_fallback(): void
    {
        $item = $this->createWipItem(['foam_code' => null, 'roll' => 2]);
        \DB::table('item_masters')->insert([
            'id_barang' => 'ITEM-1',
            'wip_code' => ' wip-01 ',
            'foam_code' => 'GRULGHGR24014503.1',
        ]);

        $response = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|GR60923566|grulghgr24014503.1|240|GFGTK|240000X1450X3.1|240|0809261026'),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('Scan berhasil disimpan.', $response->getData(true)['message']);
        $this->assertDatabaseHas('join_foam_scans', [
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'K|GR60923566|grulghgr24014503.1|240|GFGTK|240000X1450X3.1|240|0809261026',
            'lot_produksi' => '0809261026',
            'aktual' => 240,
            'scanned_by' => $this->operator->id,
        ]);
        $this->assertDatabaseHas('sch_wips', [
            'id' => $item->id,
            'actual_roll' => 1,
            'actual_meter' => 240,
        ]);
        $this->assertSame('Berjalan', $response->getData(true)['item']['status']);
    }

    public function test_scan_validates_barcode_format_and_actual_before_foam_matching(): void
    {
        $item = $this->createWipItem(['foam_code' => null]);

        $formatResponse = app(JoinFoamController::class)->scan($this->scanRequest($item, 'wrong'));
        $actualResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM|240|B|C|zero|LOT'),
        );
        $foamResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM|240|B|C|1|LOT'),
        );

        $this->assertSame('Format barcode tidak valid.', $formatResponse->getData(true)['message']);
        $this->assertSame('Nilai aktual tidak valid.', $actualResponse->getData(true)['message']);
        $this->assertSame('Foam code barcode tidak ada di jadwal ini.', $foamResponse->getData(true)['message']);
        $this->assertSame(0, JoinFoamScan::query()->count());
    }

    public function test_duplicate_barcode_is_rejected_and_roll_target_is_enforced(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1]);
        $barcode = 'K|A|FOAM-01|240|B|C|240|LOT0001';
        $firstResponse = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
        $duplicateResponse = app(JoinFoamController::class)->scan($this->scanRequest($item, $barcode));
        $extraResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-01|240|B|C|240|LOT0002'),
        );

        $this->assertSame(200, $firstResponse->getStatusCode());
        $this->assertSame('Barcode ini sudah pernah di-scan.', $duplicateResponse->getData(true)['message']);
        $this->assertSame('Semua WIP dengan foam ini sudah terpenuhi.', $extraResponse->getData(true)['message']);
        $this->assertSame('Selesai', $firstResponse->getData(true)['item']['status']);
        $this->assertSame(1, JoinFoamScan::query()->count());
    }

    public function test_foam_mismatch_and_empty_roll_target_return_specific_messages(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01']);
        $mismatchResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|OTHER-FOAM|240|B|C|10|LOT0001'),
        );
        $item->update(['roll' => 0]);
        $targetResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($item, 'K|A|FOAM-01|240|B|C|10|LOT0002'),
        );

        $this->assertSame('Foam code barcode tidak ada di jadwal ini.', $mismatchResponse->getData(true)['message']);
        $this->assertSame('Target roll WIP belum diisi.', $targetResponse->getData(true)['message']);
        $this->assertSame(0, JoinFoamScan::query()->count());
    }

    public function test_deleting_scan_recalculates_roll_and_meter_totals(): void
    {
        $item = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 3]);
        $this->actingAs($this->operator);
        app(JoinFoamController::class)->scan($this->scanRequest($item, 'K|A|FOAM-01|240|B|C|100|LOT0001'));
        app(JoinFoamController::class)->scan($this->scanRequest($item, 'K|A|FOAM-01|240|B|C|120|LOT0002'));
        $scan = JoinFoamScan::query()->firstOrFail();

        $response = app(JoinFoamController::class)->destroyScan($scan);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(1, $response->getData(true)['item']['actual_roll']);
        $this->assertSame('120.000', $response->getData(true)['item']['actual_meter']);
        $this->assertDatabaseHas('sch_wips', [
            'id' => $item->id,
            'actual_roll' => 1,
            'actual_meter' => 120,
        ]);
        $this->assertSame(1, $response->getData(true)['summary']['actual_roll']);
        $this->assertEquals(120, $response->getData(true)['summary']['actual_meter']);
    }

    public function test_scan_automatically_assigns_first_matching_wip_with_capacity(): void
    {
        $first = $this->createWipItem(['foam_code' => 'FOAM-01', 'roll' => 1]);
        $second = $first->header->items()->create([
            'wip_code' => 'WIP-02',
            'foam_code' => ' foam-01 ',
            'type_foam' => 'Foam Type',
            'roll' => 2,
            'meter' => 480,
        ]);
        $barcodeOne = 'K|A|FOAM-01|240|B|C|100|LOT0001';
        $barcodeTwo = 'K|A|foam-01|240|B|C|120|LOT0002';

        $firstResponse = app(JoinFoamController::class)->scan($this->scanRequest($first, $barcodeOne));
        $secondResponse = app(JoinFoamController::class)->scan($this->scanRequest($first, $barcodeTwo));

        $this->assertSame($first->id, $firstResponse->getData(true)['item']['id']);
        $this->assertSame($second->id, $secondResponse->getData(true)['item']['id']);
        $this->assertSame(2, $secondResponse->getData(true)['summary']['wip_count']);
        $this->assertSame(2, $secondResponse->getData(true)['summary']['actual_roll']);
        $this->assertEquals(220, $secondResponse->getData(true)['summary']['actual_meter']);
    }

    public function test_trial_schedule_matches_duplicate_foam_codes_in_row_order_without_master_fallback(): void
    {
        $first = $this->createWipItem([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-TRIAL',
            'roll' => 1,
        ]);
        $second = $first->header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => ' foam-trial ',
            'type_foam' => 'Manual Foam Type',
            'roll' => 1,
            'meter' => 240,
        ]);

        $firstScan = app(JoinFoamController::class)->scan(
            $this->scanRequest($first, 'K|A|FOAM-TRIAL|240|B|C|100|LOT0001'),
        );
        $secondScan = app(JoinFoamController::class)->scan(
            $this->scanRequest($first, 'K|A|foam-trial|240|B|C|120|LOT0002'),
        );

        $this->assertSame($first->id, $firstScan->getData(true)['item']['id']);
        $this->assertSame($second->id, $secondScan->getData(true)['item']['id']);

        $missing = $first->header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => null,
            'roll' => 1,
        ]);
        \DB::table('item_masters')->insert([
            'id_barang' => 'TRIAL-MASTER',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-TRIAL',
        ]);
        $missingResponse = app(JoinFoamController::class)->scan(
            $this->scanRequest($missing, 'K|A|OTHER-FOAM|240|B|C|100|LOT0003'),
        );

        $this->assertSame('Foam code barcode tidak ada di jadwal ini.', $missingResponse->getData(true)['message']);
    }

    private function createWipItem(array $attributes = []): SchWip
    {
        $header = SchWipHeader::query()->create([
            'wip_id' => 'WIP-261014',
            'schedule_date' => '2026-10-14',
        ]);

        return $header->items()->create(array_merge([
            'wip_code' => 'WIP-01',
            'foam_code' => 'FOAM-01',
            'type_foam' => 'Foam Type',
            'roll' => 2,
            'meter' => 480,
        ], $attributes));
    }

    private function scanRequest(SchWip $item, string $barcode): Request
    {
        $request = Request::create('/production/join-foam/scan', 'POST', [
            'schedule_code' => $item->schwip_id,
            'barcode' => $barcode,
        ]);
        $request->setUserResolver(fn (): User => $this->operator);

        return $request;
    }
}
