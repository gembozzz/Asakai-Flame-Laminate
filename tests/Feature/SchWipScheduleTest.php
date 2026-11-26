<?php

namespace Tests\Feature;

use App\Exports\SchWipExport;
use App\Http\Controllers\JoinFoamController;
use App\Http\Controllers\SchWipController;
use App\Models\ItemMaster;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Services\SchWipPrintFormatter;
use App\Services\SchWipScheduleService;
use App\Services\SchWipStockAvailabilityService;
use App\Support\ScheduleNumberFormatter;
use App\Support\ScheduleQrCode;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Tests\TestCase;

class SchWipScheduleTest extends TestCase
{
    public function test_schedule_number_formatter_handles_localized_signed_values_and_empty_values(): void
    {
        $this->assertSame('1.234,5', ScheduleNumberFormatter::format(1234.5));
        $this->assertSame('+1.234,5', ScheduleNumberFormatter::format(1234.5, true));
        $this->assertSame('-2,25', ScheduleNumberFormatter::format(-2.25, true));
        $this->assertSame('0', ScheduleNumberFormatter::format(0, true));
        $this->assertSame('-', ScheduleNumberFormatter::format(null));
    }

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_barang')->primary();
            $table->string('fabric_code')->nullable();
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('foam')->nullable();
            $table->string('backing')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('ft')->nullable();
            $table->timestamps();
        });

        Schema::create('join_foam_trial_usages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('wip_schedule_item_id')->nullable();
            $table->decimal('meter', 10, 2);
            $table->unsignedBigInteger('warehouse_foam_id')->nullable();
            $table->string('scrim_code_used')->nullable();
            $table->string('schedule_id_snapshot')->nullable();
            $table->string('wip_code_snapshot')->nullable();
            $table->string('wip_type_snapshot')->nullable();
            $table->string('foam_code_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id')->primary();
            $table->date('schedule_date');
            $table->string('shift', 50)->nullable();
            $table->unsignedInteger('revisi')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->unique(['schedule_date', 'shift', 'revisi']);
            $table->timestamps();
        });

        Schema::create('sch_wips', function (Blueprint $table): void {
            $table->id();
            $table->string('schwip_id');
            $table->foreign('schwip_id')->references('wip_id')->on('sch_wip_headers')->cascadeOnDelete();
            $table->dateTime('start')->nullable();
            $table->dateTime('finish')->nullable();
            $table->string('no_setting')->nullable();
            $table->string('wip_code')->nullable()->index();
            $table->string('wip_type')->default('REGULAR');
            $table->unsignedInteger('roll')->nullable();
            $table->unsignedInteger('roll_alt')->default(0);
            $table->decimal('meter', 12, 3)->nullable();
            $table->unsignedInteger('actual_roll')->default(0);
            $table->unsignedInteger('actual_roll_alt')->default(0);
            $table->decimal('actual_meter', 12, 3)->default(0);
            $table->decimal('actual', 12, 3)->nullable();
            $table->text('keterangan')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
            $table->string('qty_foam_alt')->nullable();
            $table->string('type_foam')->nullable();
            $table->string('qty_foam')->nullable();
            $table->string('width')->nullable();
            $table->string('thickness')->nullable();
            $table->string('scrim')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('wip_ft')->nullable();
            $table->timestamps();
        });

        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
            $table->string('foam_code');
            $table->decimal('qty', 12, 3);
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('status')->default('in_stock');
        });

        Schema::create('warehouse_scrims', function (Blueprint $table): void {
            $table->id();
            $table->string('scrim_code');
            $table->string('lot_production');
            $table->string('roll_no', 50)->nullable();
            $table->string('scrim_width')->nullable();
            $table->decimal('qty', 10, 2);
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('status')->default('in_stock');
            $table->timestamp('received_at');
        });

        Schema::create('warehouse_wips', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('sch_wip_id')->nullable();
            $table->string('status')->default('in_stock');
            $table->decimal('qty_remaining', 10, 2)->default(0);
            $table->string('schwip_id')->nullable();
        });

        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wip_schedule_item_id')->nullable()->constrained('sch_wips')->cascadeOnDelete();
            $table->string('barcode_raw')->unique();
            $table->boolean('is_alt')->default(false);
            $table->string('schedule_id_snapshot')->nullable();
            $table->string('wip_code_snapshot')->nullable();
            $table->string('wip_type_snapshot')->nullable();
            $table->string('foam_code_snapshot')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('join_foam_scans');
        Schema::dropIfExists('join_foam_trial_usages');
        Schema::dropIfExists('warehouse_wips');
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('warehouse_scrims');
        Schema::dropIfExists('sch_wips');
        Schema::dropIfExists('sch_wip_headers');
        Schema::dropIfExists('item_masters');

        parent::tearDown();
    }

    public function test_item_master_lookup_decodes_foam_code(): void
    {
        $this->createItemMaster();

        $response = app(SchWipController::class)->itemMaster('wip-001');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([
            'wip_code' => 'WIP-001',
            'fabric_code' => 'FABRIC-123',
            'foam_code' => 'QRRFBL24014503.2',
            'foam_alt' => null,
            'type_foam' => 'Master Foam Type',
            'qty_foam' => '240',
            'qty_foam_alt' => null,
            'width' => '1450',
            'thickness' => '3.2',
            'scrim' => 'Scrim',
            'scrim_code' => null,
            'scrim_width' => '1500',
            'wip_ft' => 'FT-01',
        ], $response->getData(true));

        $missing = app(SchWipController::class)->itemMaster('UNKNOWN');
        $this->assertSame(404, $missing->getStatusCode());
        $this->assertSame('WIP code tidak ditemukan', $missing->getData(true)['message']);
    }

    public function test_item_master_lookup_decodes_foam_codes_with_digits_inside_the_prefix(): void
    {
        ItemMaster::create([
            'id_barang' => 12346,
            'wip_code' => 'BBA03',
            'foam_code' => 'GRULG1GR24014502.8',
            'foam' => 'ULG1-GR',
            'scrim_width' => '1650',
        ]);

        $response = app(SchWipController::class)->itemMaster('bba03');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([
            'wip_code' => 'BBA03',
            'fabric_code' => null,
            'foam_code' => 'GRULG1GR24014502.8',
            'foam_alt' => null,
            'type_foam' => 'ULG1-GR',
            'qty_foam' => '240',
            'qty_foam_alt' => null,
            'width' => '1450',
            'thickness' => '2.8',
            'scrim' => null,
            'scrim_code' => null,
            'scrim_width' => '1650',
            'wip_ft' => null,
        ], $response->getData(true));
    }

    public function test_item_master_lookup_removes_leading_zero_from_quantity(): void
    {
        ItemMaster::create([
            'id_barang' => 12347,
            'wip_code' => 'MYR34',
            'foam_code' => 'GRULQXBC06016211.0',
            'foam' => 'ULQX-BC',
            'scrim_width' => '1600',
        ]);

        $response = app(SchWipController::class)->itemMaster('MYR34');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('60', $response->getData(true)['qty_foam']);
        $this->assertSame('1621', $response->getData(true)['width']);
        $this->assertSame('1.0', $response->getData(true)['thickness']);
    }

    public function test_wip_picker_returns_distinct_nonempty_codes_with_only_picker_columns(): void
    {
        $this->createItemMaster();
        ItemMaster::create([
            'id_barang' => 12346,
            'wip_code' => ' wip-001 ',
            'foam_code' => 'LATEST-FOAM',
            'foam_alt' => 'ALT-FOAM',
            'foam' => 'Latest Foam',
        ]);
        ItemMaster::create([
            'id_barang' => 12347,
            'wip_code' => '   ',
        ]);
        ItemMaster::create([
            'id_barang' => 12348,
            'wip_code' => null,
        ]);

        $response = app(SchWipController::class)->wipList();
        $items = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertCount(1, $items);
        $this->assertSame(['wip_code', 'foam_code', 'foam_alt', 'foam'], array_keys($items[0]));
        $this->assertSame(' wip-001 ', $items[0]['wip_code']);
        $this->assertSame('LATEST-FOAM', $items[0]['foam_code']);
        $this->assertSame('ALT-FOAM', $items[0]['foam_alt']);
        $this->assertSame('Latest Foam', $items[0]['foam']);
    }

    public function test_store_saves_multiple_rows_with_server_item_master_snapshots(): void
    {
        $this->createItemMaster();
        $request = Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
            'items' => [
                [
                    'wip_type' => 'REGULAR',
                    'wip_code' => ' wip-001 ',
                    'roll' => '2',
                    'meter' => '20.5',
                    'actual' => '18.25',
                    'keterangan' => 'Jadwal pertama',
                    'foam_code' => 'browser-value',
                    'type_foam' => 'browser-value',
                    'wip_ft' => 'FT-01',
                ],
                [
                    'wip_type' => 'REGULAR',
                    'wip_code' => 'wip-001',
                    'roll' => '1',
                    'meter' => '10',
                    'keterangan' => 'Jadwal kedua',
                ],
            ],
        ]);

        $response = app(SchWipController::class)->store($request);

        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertNull(session('success'));
        $this->assertCount(2, session('stockWarning.items'));
        $this->assertSame(1, SchWipHeader::count());
        $this->assertSame(2, SchWip::count());
        $this->assertSame('PWS1-261013-R0', SchWipHeader::first()->wip_id);
        $this->assertDatabaseHas('sch_wips', [
            'wip_code' => 'WIP-001',
            'meter' => '480.000',
            'actual' => '18.250',
            'foam_code' => 'QRRFBL24014503.2',
            'type_foam' => 'Master Foam Type',
            'qty_foam' => '240',
            'width' => '1450',
            'thickness' => '3.2',
            'scrim' => 'Scrim',
            'scrim_code' => null,
            'scrim_width' => '1500',
            'wip_ft' => 'FT-01',
        ]);
        $this->assertSame('PWS1-261013-R0', SchWip::first()->schwip_id);
        $this->assertSame(2, SchWipHeader::first()->items()->count());
        $this->assertDatabaseHas('sch_wips', [
            'wip_code' => 'WIP-001',
            'meter' => '240.000',
        ]);

        $joinFoamResponse = app(JoinFoamController::class)->schedule(Request::create(
            '/production/join-foam/schedule',
            'POST',
            ['schedule_code' => 'PWS1-261013-R0'],
        ));
        $this->assertSame(200, $joinFoamResponse->getStatusCode());
        $joinWipResponse = app(JoinFoamController::class)->schedule(Request::create(
            '/production/join-foam/schedule',
            'POST',
            ['schedule_code' => 'PJWS1-261013-R0'],
        ));
        $this->assertSame(422, $joinWipResponse->getStatusCode());
    }

    public function test_store_creates_a_new_revision_for_an_existing_date_and_shift(): void
    {
        $this->createItemMaster();
        $controller = app(SchWipController::class);

        foreach (['10', '20'] as $meter) {
            $controller->store(Request::create('/sch-wip', 'POST', [
                'schedule_date' => '2026-10-22',
                'shift' => 'Shift 1',
                'items' => [[
                    'wip_type' => 'REGULAR',
                    'wip_code' => 'WIP-001',
                    'roll' => '1',
                    'meter' => $meter,
                ]],
            ]));
        }

        $headers = SchWipHeader::query()->orderBy('revisi')->get();
        $this->assertSame([0, 1], $headers->pluck('revisi')->all());
        $this->assertSame([
            'PWS1-261022-R0',
            'PWS1-261022-R1',
        ], $headers->pluck('wip_id')->all());
        $this->assertSame(['240.000', '240.000'], SchWip::query()->orderBy('id')->pluck('meter')->all());

        $latestHeaders = $controller->index(Request::create('/sch-wip', 'GET'))->getData()['headers'];
        $this->assertCount(1, $latestHeaders);
        $this->assertSame(1, $latestHeaders->first()->revisi);
        $this->assertSame('240.000', $latestHeaders->first()->items->sole()->meter);
    }

    public function test_schedule_wip_uses_new_ids_and_preserves_legacy_ids(): void
    {
        $this->createItemMaster();
        foreach (['Shift 1', 'Shift 2'] as $shift) {
            app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
                'schedule_date' => '2026-10-20',
                'shift' => $shift,
                'items' => [[
                    'wip_type' => 'REGULAR',
                    'wip_code' => 'WIP-001',
                    'roll' => '1',
                ]],
            ]));
        }

        $this->assertSame(
            ['PWS1-261020-R0', 'PWS2-261020-R0'],
            SchWipHeader::query()->orderBy('shift')->pluck('wip_id')->all(),
        );
        $legacyHeader = SchWipHeader::create(['schedule_date' => '2026-10-21']);
        $this->assertNull($legacyHeader->shift);
        $this->assertSame('wip-261021', $legacyHeader->wip_id);

        $newExportRoute = app('router')->getRoutes()->match(
            Request::create('/sch-wip/PWS1-261020-R0/export', 'GET'),
        );
        $newPdfRoute = app('router')->getRoutes()->match(
            Request::create('/sch-wip/PWS1-261020-R0/pdf', 'GET'),
        );
        $this->assertSame('sch-wip.export', $newExportRoute->getName());
        $this->assertContains('permission:sch-wip.export', $newExportRoute->middleware());
        $this->assertContains('permission:sch-wip.export', $newPdfRoute->middleware());
    }

    public function test_schedule_wip_requires_a_supported_shift(): void
    {
        $this->createItemMaster();

        try {
            app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
                'schedule_date' => '2026-10-20',
                'shift' => 'Shift 3',
                'items' => [['wip_type' => 'REGULAR', 'wip_code' => 'WIP-001']],
            ]));
            $this->fail('Unsupported shifts must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame('Shift harus Shift 1 atau Shift 2.', $exception->errors()['shift'][0]);
        }
    }

    public function test_regular_wip_snapshots_scrim_code_from_item_master(): void
    {
        $this->createItemMaster('TRI20020');

        app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-18',
            'shift' => 'Shift 1',
            'items' => [[
                'wip_type' => 'REGULAR',
                'wip_code' => 'WIP-001',
                'roll' => '1',
                'meter' => '50',
            ]],
        ]));

        $item = SchWip::query()->sole();
        $this->assertSame('TRI20020', $item->scrim_code);

        DB::table('item_masters')->where('wip_code', 'WIP-001')->update(['scrim_code' => 'CHANGED']);
        $this->assertSame('TRI20020', $item->fresh()->scrim_code);
    }

    public function test_scrim_badges_allocate_stock_once_and_use_actual_regular_and_trial_consumption(): void
    {
        $firstHeader = SchWipHeader::create(['schedule_date' => '2026-10-10']);
        $first = $firstHeader->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-A',
            'scrim_code' => 'TRI20020',
            'meter' => 200,
            'actual_meter' => 150,
        ]);
        $secondHeader = SchWipHeader::create(['schedule_date' => '2026-10-11']);
        $second = $secondHeader->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-B',
            'scrim_code' => 'TRI20020',
            'meter' => 100,
        ]);
        $trialHeader = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $trial = $trialHeader->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'scrim_code' => 'TRI20020',
            'meter' => 50,
            'actual_meter' => 20,
        ]);
        DB::table('sch_wips')->where('id', $first->id)->update(['actual_meter' => 150]);
        DB::table('sch_wips')->where('id', $trial->id)->update(['actual_meter' => 20]);
        DB::table('join_foam_trial_usages')->insert([
            'wip_schedule_item_id' => $trial->id,
            'meter' => 20,
            'scrim_code_used' => 'TRI20020',
        ]);
        $noStock = $trialHeader->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-NO-STOCK',
            'scrim_code' => 'TRI-NOSTOCK',
            'meter' => 10,
        ]);
        $missing = $trialHeader->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-MISSING',
            'meter' => 10,
        ]);
        $finished = $trialHeader->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-FINISHED',
            'scrim_code' => 'TRI20020',
            'roll' => 1,
            'meter' => 10,
            'finish' => '2026-10-12 10:00:00',
        ]);
        $finished->forceFill(['actual_roll' => 1])->save();
        DB::table('warehouse_scrims')->insert([
            [
                'scrim_code' => 'TRI20020',
                'lot_production' => 'LOT-A',
                'roll_no' => 'A',
                'scrim_width' => '1450',
                'qty' => 507,
                'qty_remaining' => 27,
                'status' => 'in_stock',
                'received_at' => '2026-10-01 08:00:00',
            ],
            [
                'scrim_code' => 'TRI20020',
                'lot_production' => 'LOT-B',
                'roll_no' => 'B',
                'scrim_width' => '1450',
                'qty' => 53,
                'qty_remaining' => 53,
                'status' => 'in_stock',
                'received_at' => '2026-10-02 08:00:00',
            ],
        ]);

        $indicators = app(SchWipStockAvailabilityService::class)->calculate()['by_item'];

        $this->assertSame('Cukup', $indicators[$first->id]['scrim_stock']['label']);
        $this->assertSame(80.0, $indicators[$first->id]['scrim_stock']['total_available']);
        $this->assertSame('80', $indicators[$first->id]['scrim_stock']['display']);
        $this->assertSame(2, $indicators[$first->id]['scrim_stock']['roll_count']);
        $this->assertSame(50.0, $indicators[$first->id]['scrim_stock']['required']);
        $this->assertSame(30.0, $indicators[$first->id]['scrim_stock']['balance']);
        $this->assertSame('Kurang 70 m', $indicators[$second->id]['scrim_stock']['label']);
        $this->assertSame('Kurang 70 m', $indicators[$second->id]['scrim_stock']['display']);
        $this->assertSame(30.0, $indicators[$second->id]['scrim_stock']['available']);
        $this->assertSame(-70.0, $indicators[$second->id]['scrim_stock']['balance']);
        $this->assertSame('Kurang 30 m', $indicators[$trial->id]['scrim_stock']['label']);
        $this->assertSame('Kurang 30 m', $indicators[$trial->id]['scrim_stock']['display']);
        $this->assertSame(30.0, $indicators[$trial->id]['scrim_stock']['required']);
        $this->assertSame(-30.0, $indicators[$trial->id]['scrim_stock']['balance']);
        $this->assertSame('Belum ada stok', $indicators[$noStock->id]['scrim_stock']['label']);
        $this->assertSame('Kurang 10 m', $indicators[$noStock->id]['scrim_stock']['display']);
        $this->assertSame(-10.0, $indicators[$noStock->id]['scrim_stock']['balance']);
        $this->assertSame('Scrim belum diisi', $indicators[$missing->id]['scrim_stock']['label']);
        $this->assertNull($indicators[$missing->id]['scrim_stock']['display']);
        $this->assertNull($indicators[$missing->id]['scrim_stock']['balance']);
        $this->assertSame('-', $indicators[$finished->id]['scrim_stock']['label']);
        $this->assertNull($indicators[$finished->id]['scrim_stock']['display']);
        $this->assertNull($indicators[$finished->id]['scrim_stock']['balance']);
        $this->assertStringContainsString('Roll tersedia: 2 roll · 80 m', $indicators[$first->id]['scrim_stock']['title']);
        $this->assertStringContainsString('LOT-A · Roll A · sisa 27 m', $indicators[$first->id]['scrim_stock']['title']);
    }

    public function test_trial_store_uses_manual_row_data_and_forces_trial_wip_code(): void
    {
        $request = Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
            'items' => [
                [
                    'wip_type' => 'TRIAL',
                    'wip_code' => 'REQUEST-WIP',
                    'foam_code' => ' foam-trial-01 ',
                    'type_foam' => 'Manual Foam',
                    'qty_foam' => '20',
                    'width' => '1200',
                    'thickness' => '5.5',
                    'scrim' => 'Manual Scrim',
                    'scrim_width' => '1180',
                    'wip_ft' => '40',
                    'roll' => '2',
                    'meter' => '40',
                    'actual' => '3',
                    'keterangan' => 'Model baru',
                ],
            ],
        ]);

        app(SchWipController::class)->store($request);

        $header = SchWipHeader::firstOrFail();
        $item = $header->items()->firstOrFail();
        $this->assertTrue($item->isTrial());
        $this->assertSame('TRIAL', $item->wip_code);
        $this->assertSame('FOAM-TRIAL-01', $item->foam_code);
        $this->assertSame(0, $item->roll_alt);
        $this->assertNull($item->qty_foam_alt);
        $this->assertSame('Manual Foam', $item->type_foam);
        $this->assertSame('20', $item->qty_foam);
        $this->assertSame('1200', $item->width);
        $this->assertSame('40.000', $item->meter);
    }

    public function test_store_supports_mixed_regular_and_duplicate_trial_rows(): void
    {
        $this->createItemMaster();

        app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-16',
            'shift' => 'Shift 1',
            'items' => [
                ['wip_type' => 'REGULAR', 'wip_code' => 'WIP-001', 'roll' => '1'],
                ['wip_type' => 'TRIAL', 'wip_code' => 'ignored', 'foam_code' => ' trial-a ', 'type_foam' => 'Trial', 'roll' => '2', 'meter' => '20'],
                ['wip_type' => 'TRIAL', 'wip_code' => 'anything', 'foam_code' => 'TRIAL-B', 'type_foam' => 'Trial', 'roll' => '1', 'meter' => '10'],
            ],
        ]));

        $items = SchWipHeader::firstOrFail()->items()->orderBy('id')->get();
        $this->assertCount(3, $items);
        $this->assertSame(['REGULAR', 'TRIAL', 'TRIAL'], $items->pluck('wip_type')->all());
        $this->assertSame('WIP-001', $items[0]->wip_code);
        $this->assertSame(['TRIAL', 'TRIAL'], $items->slice(1)->pluck('wip_code')->all());
        $this->assertSame(['TRIAL-A', 'TRIAL-B'], $items->slice(1)->pluck('foam_code')->all());
    }

    public function test_regular_store_rejects_trial_as_a_wip_code(): void
    {
        $this->expectException(ValidationException::class);

        app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
            'items' => [['wip_type' => 'REGULAR', 'wip_code' => ' trial ']],
        ]));
    }

    public function test_trial_schedule_can_change_foam_code_after_a_scan_in_a_new_revision(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-OLD',
            'type_foam' => 'Manual Foam',
            'roll' => 1,
        ]);
        DB::table('join_foam_scans')->insert([
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'BARCODE-LOCKED',
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'TRIAL',
                    'foam_code' => 'FOAM-NEW',
                    'type_foam' => 'Manual Foam',
                    'roll' => '1',
                    'meter' => '10',
                ]],
            ]),
            $header,
        );

        $revision = SchWipHeader::query()->where('revisi', 1)->firstOrFail();
        $this->assertSame('FOAM-NEW', $revision->items()->sole()->foam_code);
        $this->assertSame('FOAM-OLD', $item->fresh()->foam_code);
        $this->assertDatabaseHas('join_foam_scans', ['wip_schedule_item_id' => $item->id]);
    }

    public function test_schedule_scrim_code_can_change_after_join_foam_activity_in_a_new_revision(): void
    {
        $this->createItemMaster();
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $item = $header->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'qty_foam' => '240',
            'scrim_code' => 'SCRIM-OLD',
            'roll' => 1,
            'meter' => 10,
        ]);
        DB::table('join_foam_scans')->insert([
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'BARCODE-SCRIM-LOCKED',
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'REGULAR',
                    'wip_code' => 'WIP-001',
                    'foam_code' => 'QRRFBL24014503.2',
                    'scrim_code' => 'SCRIM-NEW',
                    'roll' => '1',
                    'meter' => '10',
                ]],
            ]),
            $header,
        );

        $revision = SchWipHeader::query()
            ->whereDate('schedule_date', '2026-10-15')
            ->where('shift', 'Shift 1')
            ->where('revisi', 1)
            ->firstOrFail();
        $this->assertSame('SCRIM-NEW', $revision->items()->sole()->scrim_code);
        $this->assertSame('SCRIM-OLD', $item->fresh()->scrim_code);
        $this->assertDatabaseHas('join_foam_scans', ['wip_schedule_item_id' => $item->id]);
    }

    public function test_index_filters_and_summarizes_schedule_days(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
        ]);
        $header->items()->create([
            'wip_code' => 'wip-001',
            'wip_type' => 'REGULAR',
            'roll' => 2,
            'meter' => 20.5,
            'actual' => 19.5,
            'start' => '2026-10-13 08:00:00',
        ]);
        $header->items()->create([
            'wip_code' => 'WIP-002',
            'roll' => 1,
            'meter' => 10,
            'start' => '2026-10-13 09:00:00',
            'finish' => '2026-10-13 10:00:00',
        ]);
        SchWipHeader::create(['schedule_date' => '2026-10-12']);

        $view = app(SchWipController::class)->index(Request::create(
            '/sch-wip?start_date=2026-10-13&end_date=2026-10-13',
            'GET',
        ));
        $headers = $view->getData()['headers'];
        $day = $headers->first();

        $this->assertSame('sch-wip.index', $view->name());
        $this->assertCount(1, $headers);
        $this->assertSame(2, $day->items_count);
        $this->assertSame(3, $day->items_sum_roll);
        $this->assertEquals(30.5, (float) $day->items_sum_meter);
        $this->assertSame(['Sedang jalan', 'Sedang jalan'], $day->items->pluck('status')->all());
        $this->assertSame('Selasa, 13 Oktober 2026', $day->schedule_date->translatedFormat('l, d F Y'));
    }

    public function test_index_can_filter_schedules_containing_trial_rows(): void
    {
        $trialHeader = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $trialHeader->items()->create(['wip_code' => 'TRIAL', 'wip_type' => 'TRIAL']);
        $trialHeader->items()->create(['wip_code' => 'WIP-001', 'wip_type' => 'REGULAR']);
        $regularHeader = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $regularHeader->items()->create(['wip_code' => 'WIP-002']);

        $view = app(SchWipController::class)->index(Request::create('/sch-wip?contains_trial=1', 'GET'));
        $headers = $view->getData()['headers'];

        $this->assertCount(1, $headers);
        $this->assertSame($trialHeader->wip_id, $headers->first()->wip_id);
        $this->assertSame(2, $headers->first()->items_count);
        $this->assertSame(1, $headers->first()->trial_items_count);
    }

    public function test_index_separates_active_and_archived_schedule_headers(): void
    {
        $active = SchWipHeader::create(['schedule_date' => '2026-10-13', 'shift' => 'Shift 1']);
        $archived = SchWipHeader::create(['schedule_date' => '2026-10-12', 'shift' => 'Shift 1']);
        $archived->forceFill(['archived_at' => now()])->save();

        $activeView = app(SchWipController::class)->index(Request::create('/sch-wip', 'GET'));
        $archivedView = app(SchWipController::class)->index(Request::create('/sch-wip?show_archived=1', 'GET'));

        $this->assertSame([$active->wip_id], $activeView->getData()['headers']->pluck('wip_id')->all());
        $this->assertSame([$archived->wip_id], $archivedView->getData()['headers']->pluck('wip_id')->all());
        $this->assertTrue($archivedView->getData()['headers']->first()->can_permanently_delete);
    }

    public function test_regular_status_uses_actual_roll_and_displays_meter_without_trailing_zeroes(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $inProgress = $header->items()->create([
            'wip_code' => 'WIP-PROGRESS',
            'roll' => 2,
            'meter' => 60,
            'actual' => 30,
        ]);
        $inProgress->forceFill(['actual_roll' => 1])->save();
        $complete = $header->items()->create([
            'wip_code' => 'WIP-COMPLETE',
            'roll' => 2,
            'meter' => 60,
            'actual' => 60,
        ]);
        $complete->forceFill(['actual_roll' => 2])->save();

        $this->assertSame('Sedang jalan', $inProgress->status);
        $this->assertSame('Selesai', $complete->status);
        $this->assertSame('60', $complete->meter_display);
        $this->assertSame('60', $complete->actual_display);
    }

    public function test_trial_status_uses_manual_actual_meter_on_the_schedule(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $inProgress = $header->items()->create([
            'wip_type' => SchWip::TYPE_TRIAL,
            'wip_code' => SchWip::TYPE_TRIAL,
            'meter' => 30,
        ]);
        $inProgress->forceFill(['actual_meter' => 20])->save();
        $complete = $header->items()->create([
            'wip_type' => SchWip::TYPE_TRIAL,
            'wip_code' => SchWip::TYPE_TRIAL,
            'meter' => 30,
        ]);
        $complete->forceFill(['actual_meter' => 30])->save();

        $this->assertSame('Sedang jalan', $inProgress->status);
        $this->assertSame('Selesai', $complete->status);
    }

    public function test_index_calculates_stock_by_foam_code_and_schedule_order_without_counting_finished_rows(): void
    {
        DB::table('warehouse_foams')->insert([
            'foam_code' => ' foam-a ',
            'qty' => 100,
            'qty_remaining' => 100,
            'status' => 'in_stock',
        ]);

        $firstHeader = SchWipHeader::create(['schedule_date' => '2026-10-10']);
        $firstHeader->items()->create([
            'wip_code' => 'WIP-FIRST',
            'foam_code' => 'FOAM-A',
            'qty_foam' => '10',
            'roll' => 2,
            'meter' => 20,
        ]);
        $secondItem = $firstHeader->items()->create([
            'wip_code' => 'WIP-SECOND',
            'foam_code' => 'foam-a',
            'qty_foam' => '10',
            'roll' => 7,
            'meter' => 70,
        ]);
        $rollMissing = $firstHeader->items()->create([
            'wip_code' => 'WIP-ROLL-MISSING',
            'foam_code' => 'FOAM-A',
            'qty_foam' => '10',
        ]);
        $qtyMissing = $firstHeader->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-A',
            'roll' => 3,
        ]);
        $finished = $firstHeader->items()->create([
            'wip_code' => 'WIP-FINISHED',
            'foam_code' => 'FOAM-A',
            'qty_foam' => '10',
            'roll' => 9,
            'meter' => 90,
            'actual_roll' => 9,
            'actual_meter' => 90,
            'actual' => 90,
        ]);
        $finished->forceFill(['actual_roll' => 9])->save();

        $secondHeader = SchWipHeader::create(['schedule_date' => '2026-10-11']);
        $laterItem = $secondHeader->items()->create([
            'wip_code' => 'WIP-LATER',
            'foam_code' => 'FOAM-A',
            'qty_foam' => '10',
            'roll' => 2,
            'meter' => 20,
        ]);
        $noStockItem = $secondHeader->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-NONE',
            'qty_foam' => '4',
            'meter' => 4,
        ]);

        $view = app(SchWipController::class)->index(Request::create('/sch-wip', 'GET'));
        $indicators = $view->getData()['stockIndicators'];

        $this->assertSame('sufficient', $indicators[$secondItem->id]['state']);
        $this->assertEquals(20, $indicators[$secondItem->id]['previous_demand']);
        $this->assertEquals(80, $indicators[$secondItem->id]['available']);
        $this->assertSame('roll_missing', $indicators[$rollMissing->id]['state']);
        $this->assertSame('qty_missing', $indicators[$qtyMissing->id]['state']);
        $this->assertSame('finished', $indicators[$finished->id]['state']);
        $this->assertSame('shortage', $indicators[$laterItem->id]['state']);
        $this->assertEquals(10, $indicators[$laterItem->id]['shortage']);
        $this->assertSame('no_stock', $indicators[$noStockItem->id]['state']);
        $this->assertSame('Kurang 4 m', $indicators[$noStockItem->id]['display']);
        $this->assertSame(2, $view->getData()['headers']->firstWhere('wip_id', $secondHeader->wip_id)->stock_shortage_count);
    }

    public function test_stock_allocation_orders_same_date_by_shift_before_item_id(): void
    {
        DB::table('warehouse_foams')->insert([
            'foam_code' => 'FOAM-SHIFT',
            'qty' => 100,
            'qty_remaining' => 100,
            'status' => 'in_stock',
        ]);
        $shiftTwo = SchWipHeader::create([
            'schedule_date' => '2026-10-11',
            'shift' => 'Shift 2',
        ]);
        $shiftTwoItem = $shiftTwo->items()->create([
            'wip_code' => 'WIP-SHARED',
            'foam_code' => 'FOAM-SHIFT',
            'roll' => 1,
            'meter' => 80,
        ]);
        $shiftOne = SchWipHeader::create([
            'schedule_date' => '2026-10-11',
            'shift' => 'Shift 1',
        ]);
        $shiftOneItem = $shiftOne->items()->create([
            'wip_code' => 'WIP-SHARED',
            'foam_code' => 'FOAM-SHIFT',
            'roll' => 1,
            'meter' => 80,
        ]);

        $indicators = app(SchWipStockAvailabilityService::class)->calculate()['by_item'];

        $this->assertSame(0.0, $indicators[$shiftOneItem->id]['previous_demand']);
        $this->assertSame(80.0, $indicators[$shiftTwoItem->id]['previous_demand']);
    }

    public function test_stock_indicators_use_remaining_regular_and_trial_demand_without_requiring_trial_rolls(): void
    {
        DB::table('warehouse_foams')->insert([
            ['foam_code' => 'FOAM-SHARED', 'qty' => 240, 'qty_remaining' => 240, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-SHARED', 'qty' => 240, 'qty_remaining' => 240, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-SHARED', 'qty' => 240, 'qty_remaining' => 240, 'status' => 'in_stock'],
        ]);

        $header = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $regular = $header->items()->create([
            'wip_code' => 'GMA06',
            'foam_code' => 'FOAM-SHARED',
            'wip_type' => 'REGULAR',
            'roll' => 4,
            'meter' => 960,
            'actual_roll' => 1,
            'actual_meter' => 240,
        ]);
        DB::table('sch_wips')->where('id', $regular->id)->update([
            'actual_roll' => 1,
            'actual_meter' => 240,
        ]);
        $finished = $header->items()->create([
            'wip_code' => 'WIP-FINISHED',
            'foam_code' => 'FOAM-SHARED',
            'wip_type' => 'REGULAR',
            'roll' => 1,
            'meter' => 240,
            'actual_roll' => 1,
            'actual_meter' => 240,
        ]);
        $finished->forceFill(['actual_roll' => 1])->save();
        DB::table('sch_wips')->where('id', $finished->id)->update([
            'actual_roll' => 1,
            'actual_meter' => 240,
        ]);
        $trial = $header->items()->create([
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-SHARED',
            'wip_type' => 'TRIAL',
            'roll' => null,
            'meter' => 30,
        ]);
        DB::table('join_foam_trial_usages')->insert([
            'wip_schedule_item_id' => $trial->id,
            'meter' => 10,
            'warehouse_foam_id' => null,
        ]);

        $view = app(SchWipController::class)->index(Request::create('/sch-wip', 'GET'));
        $indicators = $view->getData()['stockIndicators'];

        $this->assertSame('sufficient', $indicators[$regular->id]['state']);
        $this->assertEquals(720, $indicators[$regular->id]['required']);
        $this->assertEquals(720, $indicators[$regular->id]['available']);
        $this->assertSame('finished', $indicators[$finished->id]['state']);
        $this->assertSame('shortage', $indicators[$trial->id]['state']);
        $this->assertSame('Kurang 30 m', $indicators[$trial->id]['label']);
        $this->assertEquals(30, $indicators[$trial->id]['required']);
        $this->assertEquals(720, $indicators[$trial->id]['previous_demand']);
        $this->assertStringContainsString('Sisa kebutuhan baris: 30 m', $indicators[$trial->id]['title']);
        $this->assertNotSame('roll_missing', $indicators[$trial->id]['state']);
        $this->assertSame(1, $view->getData()['headers']->firstWhere('wip_id', $header->wip_id)->stock_shortage_count);
    }

    public function test_stock_can_be_sufficient_using_alternate_foam_when_primary_stock_is_short(): void
    {
        ItemMaster::create([
            'id_barang' => 12346,
            'wip_code' => 'WIP-ALT',
            'foam_alt' => 'FOAM-ALT',
        ]);
        DB::table('warehouse_foams')->insert([
            ['foam_code' => 'FOAM-MAIN', 'qty' => 40, 'qty_remaining' => 40, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-ALT', 'qty' => 100, 'qty_remaining' => 100, 'status' => 'in_stock'],
        ]);
        $header = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $item = $header->items()->create([
            'wip_code' => 'WIP-ALT',
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'roll' => 1,
            'meter' => 100,
        ]);

        $indicators = app(SchWipController::class)
            ->index(Request::create('/sch-wip', 'GET'))
            ->getData()['stockIndicators'];

        $this->assertSame('sufficient_alt', $indicators[$item->id]['state']);
        $this->assertSame('Cukup (sebagian alt)', $indicators[$item->id]['label']);
        $this->assertSame('FOAM-ALT', $indicators[$item->id]['foam_alt']);
        $this->assertStringContainsString('Dari foam utama: 40 m', $indicators[$item->id]['title']);
        $this->assertStringContainsString('Dari foam alt FOAM-ALT: 60 m', $indicators[$item->id]['title']);
    }

    public function test_split_foam_stock_allocates_each_type_once_and_reports_kind_specific_shortage(): void
    {
        DB::table('warehouse_foams')->insert([
            ['foam_code' => 'FOAM-MAIN', 'qty' => 200, 'qty_remaining' => 200, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-ALT', 'qty' => 50, 'qty_remaining' => 50, 'status' => 'in_stock'],
        ]);

        $header = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $first = $header->items()->create([
            'wip_code' => 'WIP-SPLIT-1',
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'qty_foam' => '100',
            'qty_foam_alt' => '50',
            'roll' => 3,
            'roll_alt' => 1,
            'meter' => 350,
        ]);
        $second = $header->items()->create([
            'wip_code' => 'WIP-SPLIT-2',
            'foam_code' => 'FOAM-OTHER',
            'foam_alt' => 'FOAM-ALT',
            'qty_foam' => '100',
            'qty_foam_alt' => '50',
            'roll' => 1,
            'roll_alt' => 1,
            'meter' => 150,
        ]);
        $finished = $header->items()->create([
            'wip_code' => 'WIP-SPLIT-FINISHED',
            'foam_code' => 'FOAM-ALT',
            'qty_foam' => '50',
            'roll' => 1,
            'roll_alt' => 0,
            'meter' => 50,
        ]);
        $finished->forceFill(['actual_roll' => 1])->save();

        $indicators = app(SchWipController::class)
            ->index(Request::create('/sch-wip', 'GET'))
            ->getData()['stockIndicators'];

        $this->assertSame('sufficient_alt', $indicators[$first->id]['state']);
        $this->assertSame('Cukup (sebagian alt)', $indicators[$first->id]['label']);
        $this->assertEquals(250, $indicators[$first->id]['required']);
        $this->assertStringContainsString('Kebutuhan utama: 200 m', $indicators[$first->id]['title']);
        $this->assertStringContainsString('Kebutuhan alt: 50 m', $indicators[$first->id]['title']);
        $this->assertSame('shortage', $indicators[$second->id]['state']);
        $this->assertSame('Kurang 50 m (alt)', $indicators[$second->id]['label']);
        $this->assertSame('finished', $indicators[$finished->id]['state']);
    }

    public function test_split_foam_stock_falls_back_to_manual_meter_when_foam_quantities_are_not_numeric(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $item = $header->items()->create([
            'wip_code' => 'WIP-SPLIT-FALLBACK',
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT',
            'qty_foam' => 'unknown',
            'qty_foam_alt' => 'unknown',
            'roll' => 2,
            'roll_alt' => 1,
            'meter' => 75,
        ]);

        $indicator = app(SchWipController::class)
            ->index(Request::create('/sch-wip', 'GET'))
            ->getData()['stockIndicators'][$item->id];

        $this->assertEquals(75, $indicator['required']);
        $this->assertStringContainsString('Qty Foam atau Qty Foam Alt tidak numerik', $indicator['title']);
    }

    public function test_regular_schedule_snapshots_master_foam_alt_and_allows_manual_override(): void
    {
        $this->createItemMaster();
        ItemMaster::query()->where('id_barang', 12345)->update(['foam_alt' => 'FOAM-MASTER-ALT']);

        app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-14',
            'shift' => 'Shift 1',
            'items' => [
                ['wip_type' => 'REGULAR', 'wip_code' => 'WIP-001', 'roll' => '1'],
                ['wip_type' => 'REGULAR', 'wip_code' => 'WIP-001', 'foam_alt' => 'FOAM-OVERRIDE', 'roll' => '1'],
            ],
        ]));

        $this->assertSame(
            ['FOAM-MASTER-ALT', 'FOAM-OVERRIDE'],
            SchWip::query()->orderBy('id')->pluck('foam_alt')->all(),
        );
    }

    public function test_regular_schedule_rejects_foam_alt_equal_to_foam_code(): void
    {
        $this->createItemMaster();

        try {
            app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
                'schedule_date' => '2026-10-14',
                'shift' => 'Shift 1',
                'items' => [[
                    'wip_type' => 'REGULAR',
                    'wip_code' => 'WIP-001',
                    'foam_alt' => 'QRRFBL24014503.2',
                    'roll' => '1',
                ]],
            ]));
            $this->fail('Foam Alt must not equal Foam Code.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Baris 1: Foam Alt tidak boleh sama dengan Foam Code.',
                $exception->errors()['items.0.foam_alt'][0],
            );
        }
    }

    public function test_roll_alt_must_fit_total_roll_and_requires_an_alternate_foam_code(): void
    {
        $this->createItemMaster();

        foreach ([
            [
                'foam_alt' => 'FOAM-ALT',
                'roll' => '2',
                'roll_alt' => '3',
                'message' => 'Baris 1: Roll Alt tidak boleh melebihi Roll total.',
            ],
            [
                'roll' => '2',
                'roll_alt' => '1',
                'message' => 'Baris 1: Roll Alt harus 0 jika Foam Alt kosong.',
            ],
        ] as $invalidRow) {
            try {
                app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
                    'schedule_date' => '2026-10-14',
                    'shift' => 'Shift 1',
                    'items' => [[
                        'wip_type' => 'REGULAR',
                        'wip_code' => 'WIP-001',
                        'roll' => $invalidRow['roll'],
                        'roll_alt' => $invalidRow['roll_alt'],
                        'foam_alt' => $invalidRow['foam_alt'] ?? null,
                    ]],
                ]));
                $this->fail('Invalid Roll Alt values must be rejected.');
            } catch (ValidationException $exception) {
                $this->assertSame($invalidRow['message'], $exception->errors()['items.0.roll_alt'][0]);
            }
        }

        $this->assertSame(0, SchWip::query()->count());
    }

    public function test_regular_schedule_calculates_meter_from_foam_quantity_and_roll(): void
    {
        $this->createItemMaster();

        app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-14',
            'shift' => 'Shift 1',
            'items' => [[
                'wip_type' => 'REGULAR',
                'wip_code' => 'WIP-001',
                'foam_alt' => 'FOAM-ALT-SNAPSHOT',
                'qty_foam_alt' => '120',
                'roll' => '3',
                'roll_alt' => '1',
                'meter' => '777',
            ]],
        ]));

        $item = SchWip::query()->sole();
        $this->assertSame(3, $item->roll);
        $this->assertSame(1, $item->roll_alt);
        $this->assertSame('120', $item->qty_foam_alt);
        $this->assertSame('FOAM-ALT-SNAPSHOT', $item->foam_alt);
        $this->assertSame('720.000', $item->meter);
    }

    public function test_schedule_stock_uses_saved_foam_alt_after_item_master_changes(): void
    {
        ItemMaster::create([
            'id_barang' => 12346,
            'wip_code' => 'WIP-SNAPSHOT',
            'foam_alt' => 'FOAM-NEW-MASTER',
        ]);
        $header = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $item = $header->items()->create([
            'wip_code' => 'WIP-SNAPSHOT',
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-SAVED-SNAPSHOT',
            'roll' => 1,
            'meter' => 100,
        ]);
        ItemMaster::query()->where('id_barang', 12346)->update(['foam_alt' => 'FOAM-EDITED-MASTER']);

        $indicators = app(SchWipController::class)
            ->index(Request::create('/sch-wip', 'GET'))
            ->getData()['stockIndicators'];

        $this->assertSame('FOAM-SAVED-SNAPSHOT', $indicators[$item->id]['foam_alt']);
    }

    public function test_foam_stock_indicator_accumulates_all_in_stock_lots_for_the_same_foam_code(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-12',
            'shift' => 'Shift 1',
        ]);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-SHARED',
            'type_foam' => 'Trial Foam',
            'roll' => 1,
            'meter' => 500,
        ]);
        DB::table('warehouse_foams')->insert([
            ['foam_code' => 'FOAM-SHARED', 'qty' => 300, 'qty_remaining' => 300, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-SHARED', 'qty' => 220, 'qty_remaining' => 220, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-SHARED', 'qty' => 500, 'qty_remaining' => 500, 'status' => 'issued'],
        ]);

        $indicator = app(SchWipStockAvailabilityService::class)->calculate()['by_item'][$item->id];

        $this->assertSame(520.0, $indicator['total_available']);
        $this->assertSame('520', $indicator['display']);
        $this->assertSame(520.0, $indicator['available']);
        $this->assertSame(500.0, $indicator['required']);
        $this->assertSame(20.0, $indicator['balance']);
        $this->assertFalse($indicator['is_short']);
        $this->assertStringContainsString('Akumulasi stok untuk Foam Code FOAM-SHARED: 520 m', $indicator['title']);
        $this->assertStringContainsString('Saldo setelah baris: +20 m', $indicator['title']);
    }

    public function test_stock_preview_replaces_the_active_revision_and_simulates_all_draft_rows_without_mutating_stock(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-12',
            'shift' => 'Shift 1',
        ]);
        $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-SHARED',
            'type_foam' => 'Trial Foam',
            'roll' => 1,
            'meter' => 100,
        ]);
        DB::table('warehouse_foams')->insert([
            ['foam_code' => 'FOAM-SHARED', 'qty' => 300, 'qty_remaining' => 300, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-SHARED', 'qty' => 220, 'qty_remaining' => 220, 'status' => 'in_stock'],
        ]);

        $response = app(SchWipController::class)->stockPreview(
            Request::create('/sch-wip/stock-preview', 'POST', [
                'schedule_date' => '2026-10-12',
                'shift' => 'Shift 1',
                'source_header' => $header->wip_id,
                'items' => [[
                    'row_key' => '5',
                    'wip_type' => 'TRIAL',
                    'wip_code' => 'TRIAL',
                    'foam_code' => 'FOAM-SHARED',
                    'qty_foam' => '',
                    'qty_foam_alt' => '',
                    'roll' => 1,
                    'roll_alt' => 0,
                    'meter' => 500,
                    'scrim_code' => '',
                    'scrim_width' => '',
                ]],
            ]),
            app(SchWipStockAvailabilityService::class),
        );
        $preview = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('5', $preview['rows'][0]['row_key']);
        $this->assertEquals(520, $preview['rows'][0]['foam']['total_available']);
        $this->assertEquals(500, $preview['rows'][0]['foam']['required']);
        $this->assertEquals(0, $preview['rows'][0]['foam']['shortage']);
        $this->assertFalse($preview['rows'][0]['foam']['is_short']);
        $this->assertSame(0, $preview['summary']['foam_shortage_rows']);
        $this->assertSame(520.0, (float) DB::table('warehouse_foams')->sum('qty_remaining'));
        $this->assertSame(1, SchWip::query()->where('schwip_id', $header->wip_id)->count());
        $this->assertSame(100.0, (float) $header->items()->sole()->meter);
    }

    public function test_schedule_foam_alt_can_change_after_join_foam_activity_in_a_new_revision(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-MAIN',
            'foam_alt' => 'FOAM-ALT-OLD',
            'type_foam' => 'Manual Foam',
            'roll' => 1,
        ]);
        DB::table('join_foam_scans')->insert([
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'BARCODE-ALT-LOCKED',
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'TRIAL',
                    'foam_code' => 'FOAM-MAIN',
                    'foam_alt' => 'FOAM-ALT-NEW',
                    'type_foam' => 'Manual Foam',
                    'roll' => '1',
                    'meter' => '10',
                ]],
            ]),
            $header,
        );

        $revision = SchWipHeader::query()
            ->whereDate('schedule_date', '2026-10-15')
            ->where('shift', 'Shift 1')
            ->where('revisi', 1)
            ->firstOrFail();
        $this->assertSame('FOAM-ALT-NEW', $revision->items()->sole()->foam_alt);
        $this->assertSame('FOAM-ALT-OLD', $item->fresh()->foam_alt);
        $this->assertDatabaseHas('join_foam_scans', ['wip_schedule_item_id' => $item->id]);
    }

    public function test_qty_foam_alt_and_roll_alt_can_change_after_alt_scan_in_a_new_revision(): void
    {
        $this->createItemMaster();
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $item = $header->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'foam_alt' => 'FOAM-ALT',
            'qty_foam' => '240',
            'qty_foam_alt' => '120',
            'roll' => 3,
            'roll_alt' => 1,
            'meter' => 720,
        ]);
        $item->forceFill(['actual_roll' => 1, 'actual_roll_alt' => 1])->save();
        DB::table('join_foam_scans')->insert([
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'BARCODE-ALT-USED',
            'is_alt' => true,
        ]);

        $currentHeader = $header;
        $currentItem = $item;
        foreach ([
            [
                'roll_alt' => '0',
                'qty_foam_alt' => '120',
            ],
            [
                'roll_alt' => '1',
                'qty_foam_alt' => '200',
            ],
        ] as $index => $invalid) {
            app(SchWipController::class)->updateSchedule(
                Request::create('/sch-wip/schedule/'.$currentHeader->wip_id, 'PUT', [
                    'schedule_date' => '2026-10-15',
                    'shift' => 'Shift 1',
                    'items' => [[
                        'id' => $currentItem->id,
                        'wip_type' => 'REGULAR',
                        'wip_code' => 'WIP-001',
                        'foam_alt' => 'FOAM-ALT',
                        'qty_foam_alt' => $invalid['qty_foam_alt'],
                        'roll' => '3',
                        'roll_alt' => $invalid['roll_alt'],
                        'meter' => '720',
                    ]],
                ]),
                $currentHeader,
            );

            $revision = SchWipHeader::query()
                ->whereDate('schedule_date', '2026-10-15')
                ->where('shift', 'Shift 1')
                ->where('revisi', $index + 1)
                ->firstOrFail();
            $revisedItem = $revision->items()->sole();
            $this->assertSame((int) $invalid['roll_alt'], (int) $revisedItem->roll_alt);
            $this->assertSame($invalid['qty_foam_alt'], $revisedItem->qty_foam_alt);
            $this->assertSame(1, (int) $item->fresh()->roll_alt);
            $this->assertDatabaseHas('join_foam_scans', ['wip_schedule_item_id' => $item->id]);
            $currentHeader = $revision;
            $currentItem = $revisedItem;
        }
    }

    public function test_stock_alternate_pool_is_consumed_once_across_rows_and_trial_has_no_alternate(): void
    {
        ItemMaster::create([
            'id_barang' => 12346,
            'wip_code' => 'WIP-ALT-1',
            'foam_alt' => 'FOAM-SHARED-ALT',
        ]);
        ItemMaster::create([
            'id_barang' => 12347,
            'wip_code' => 'WIP-ALT-2',
            'foam_alt' => 'FOAM-SHARED-ALT',
        ]);
        ItemMaster::create([
            'id_barang' => 12348,
            'wip_code' => 'TRIAL',
            'foam_alt' => 'FOAM-SHARED-ALT',
        ]);
        DB::table('warehouse_foams')->insert([
            'foam_code' => 'FOAM-SHARED-ALT',
            'qty' => 100,
            'qty_remaining' => 100,
            'status' => 'in_stock',
        ]);
        $header = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $first = $header->items()->create([
            'wip_code' => 'WIP-ALT-1',
            'foam_code' => 'FOAM-MAIN-1',
            'foam_alt' => 'FOAM-SHARED-ALT',
            'roll' => 1,
            'meter' => 80,
        ]);
        $second = $header->items()->create([
            'wip_code' => 'WIP-ALT-2',
            'foam_code' => 'FOAM-MAIN-2',
            'foam_alt' => 'FOAM-SHARED-ALT',
            'roll' => 1,
            'meter' => 80,
        ]);
        $trial = $header->items()->create([
            'wip_type' => SchWip::TYPE_TRIAL,
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-TRIAL',
            'meter' => 10,
        ]);

        $indicators = app(SchWipController::class)
            ->index(Request::create('/sch-wip', 'GET'))
            ->getData()['stockIndicators'];

        $this->assertSame('sufficient_alt', $indicators[$first->id]['state']);
        $this->assertSame('shortage', $indicators[$second->id]['state']);
        $this->assertEquals(60, $indicators[$second->id]['shortage']);
        $this->assertSame('', $indicators[$trial->id]['foam_alt']);
    }

    public function test_store_saves_schedule_and_warns_when_foam_stock_is_insufficient(): void
    {
        $this->createItemMaster();
        DB::table('warehouse_foams')->insert([
            'foam_code' => 'QRRFBL24014503.2',
            'qty' => 100,
            'qty_remaining' => 100,
            'status' => 'in_stock',
        ]);

        $response = app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-14',
            'shift' => 'Shift 1',
            'items' => [[
                'wip_type' => 'REGULAR',
                'wip_code' => 'WIP-001',
                'roll' => '1',
                'meter' => '240',
            ]],
        ]));

        $warning = session('stockWarning');
        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertSame('QRRFBL24014503.2', $warning['items'][0]['foam_code']);
        $this->assertSame('Kurang 140 m', $warning['items'][0]['label']);
        $this->assertSame(1, SchWip::count());
        $this->assertEquals(100, DB::table('warehouse_foams')->value('qty_remaining'));
    }

    public function test_schedule_revision_recalculates_availability_and_warns_without_changing_stock(): void
    {
        $this->createItemMaster();
        DB::table('warehouse_foams')->insert([
            'foam_code' => 'QRRFBL24014503.2',
            'qty' => 300,
            'qty_remaining' => 300,
            'status' => 'in_stock',
        ]);
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $item = $header->items()->create([
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'qty_foam' => '240',
            'roll' => 1,
            'meter' => 240,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'REGULAR',
                    'wip_code' => 'WIP-001',
                    'roll' => '2',
                    'meter' => '480',
                ]],
            ]),
            $header,
        );

        $this->assertSame('Kurang 180 m', session('stockWarning.items.0.label'));
        $revisedHeader = SchWipHeader::query()
            ->whereDate('schedule_date', '2026-10-15')
            ->where('shift', 'Shift 1')
            ->where('revisi', 1)
            ->firstOrFail();
        $this->assertSame(1, $item->fresh()->roll);
        $this->assertSame(2, $revisedHeader->items()->sole()->roll);
        $this->assertEquals(300, DB::table('warehouse_foams')->value('qty_remaining'));
    }

    public function test_schedule_revision_does_not_repeat_an_unchanged_shortage_from_another_schedule(): void
    {
        DB::table('warehouse_foams')->insert([
            ['foam_code' => 'FOAM-OLD', 'qty' => 0, 'qty_remaining' => 0, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-NEW', 'qty' => 100, 'qty_remaining' => 100, 'status' => 'in_stock'],
        ]);
        $olderHeader = SchWipHeader::create(['schedule_date' => '2026-10-14', 'shift' => 'Shift 1']);
        $olderHeader->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-OLD',
            'meter' => 20,
        ]);
        $header = SchWipHeader::create(['schedule_date' => '2026-10-15', 'shift' => 'Shift 1']);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-NEW',
            'type_foam' => 'Trial',
            'roll' => 1,
            'meter' => 10,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'TRIAL',
                    'foam_code' => 'FOAM-NEW',
                    'type_foam' => 'Trial',
                    'roll' => '1',
                    'meter' => '20',
                ]],
            ]),
            $header,
        );

        $this->assertNull(session('stockWarning'));
        $this->assertSame(
            'Revisi jadwal WIP PWS1-261015-R1 berhasil disimpan.',
            session('success'),
        );
    }

    public function test_stale_wip_revision_cannot_create_a_new_revision_from_old_schedule_values(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-BASE',
            'type_foam' => 'Trial',
            'roll' => 1,
            'meter' => 10,
        ]);
        $service = app(SchWipScheduleService::class);
        $latest = $service->revise($header, [
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ], [[
            'id' => null,
            'attributes' => [
                'wip_type' => 'TRIAL',
                'wip_code' => 'TRIAL',
                'foam_code' => 'FOAM-LATEST',
                'type_foam' => 'Trial',
                'roll' => 1,
                'meter' => 20,
            ],
        ]]);

        try {
            $service->revise($header, [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
            ], [[
                'id' => null,
                'attributes' => [
                    'wip_type' => 'TRIAL',
                    'wip_code' => 'TRIAL',
                    'foam_code' => 'FOAM-STALE',
                    'type_foam' => 'Trial',
                    'roll' => 1,
                    'meter' => 30,
                ],
            ]]);
            $this->fail('A stale source revision must not create another revision.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Jadwal ini sudah memiliki revisi yang lebih baru. Muat ulang halaman sebelum membuat revisi.',
                $exception->errors()['schedule'][0],
            );
        }

        $this->assertSame(2, SchWipHeader::count());
        $this->assertSame('FOAM-LATEST', $latest->items()->sole()->foam_code);
    }

    public function test_revision_warning_separates_new_foam_and_scrim_shortages_with_correct_codes(): void
    {
        DB::table('warehouse_foams')->insert([
            'foam_code' => 'FOAM-A',
            'qty' => 20,
            'qty_remaining' => 20,
            'status' => 'in_stock',
        ]);
        DB::table('warehouse_scrims')->insert([
            'scrim_code' => 'SCRIM-A',
            'lot_production' => 'LOT-A',
            'scrim_width' => '1500',
            'qty' => 10,
            'qty_remaining' => 10,
            'status' => 'in_stock',
            'received_at' => '2026-10-01 08:00:00',
        ]);
        $header = SchWipHeader::create(['schedule_date' => '2026-10-15', 'shift' => 'Shift 1']);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-A',
            'type_foam' => 'Trial',
            'scrim_code' => 'SCRIM-A',
            'scrim_width' => '1500',
            'roll' => 1,
            'meter' => 30,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'TRIAL',
                    'foam_code' => 'FOAM-A',
                    'type_foam' => 'Trial',
                    'scrim_code' => 'SCRIM-A',
                    'scrim_width' => '1500',
                    'roll' => '1',
                    'meter' => '50',
                ]],
            ]),
            $header,
        );

        $warning = session('stockWarning');
        $this->assertCount(1, $warning['foam']);
        $this->assertSame('FOAM-A', $warning['foam'][0]['foam_code']);
        $this->assertSame('TRIAL', $warning['foam'][0]['wip_code']);
        $this->assertCount(1, $warning['scrim']);
        $this->assertSame('SCRIM-A', $warning['scrim'][0]['scrim_code']);
        $this->assertSame('TRIAL', $warning['scrim'][0]['wip_code']);
        $this->assertStringNotContainsString('undefined', json_encode($warning));
    }

    public function test_revision_warning_includes_a_later_schedule_shortage_caused_by_reallocation(): void
    {
        DB::table('warehouse_foams')->insert([
            'foam_code' => 'FOAM-A',
            'qty' => 100,
            'qty_remaining' => 100,
            'status' => 'in_stock',
        ]);
        $header = SchWipHeader::create(['schedule_date' => '2026-10-14', 'shift' => 'Shift 1']);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-A',
            'type_foam' => 'Trial',
            'roll' => 1,
            'meter' => 50,
        ]);
        $laterHeader = SchWipHeader::create(['schedule_date' => '2026-10-15', 'shift' => 'Shift 1']);
        $laterHeader->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-A',
            'type_foam' => 'Trial',
            'roll' => 1,
            'meter' => 40,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-14',
                'shift' => 'Shift 1',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'TRIAL',
                    'foam_code' => 'FOAM-A',
                    'type_foam' => 'Trial',
                    'roll' => '1',
                    'meter' => '80',
                ]],
            ]),
            $header,
        );

        $this->assertCount(1, session('stockWarning.foam'));
        $this->assertSame('Kurang 20 m', session('stockWarning.foam.0.label'));
    }

    public function test_duplicate_wip_codes_are_treated_as_ambiguous_when_comparing_revisions(): void
    {
        DB::table('warehouse_foams')->insert([
            ['foam_code' => 'FOAM-A', 'qty' => 0, 'qty_remaining' => 0, 'status' => 'in_stock'],
            ['foam_code' => 'FOAM-B', 'qty' => 100, 'qty_remaining' => 100, 'status' => 'in_stock'],
        ]);
        $header = SchWipHeader::create(['schedule_date' => '2026-10-15', 'shift' => 'Shift 1']);
        $firstItem = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-A',
            'type_foam' => 'Trial',
            'roll' => 1,
            'meter' => 20,
        ]);
        $secondItem = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-B',
            'type_foam' => 'Trial',
            'roll' => 1,
            'meter' => 20,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'items' => [
                    [
                        'id' => $firstItem->id,
                        'wip_type' => 'TRIAL',
                        'foam_code' => 'FOAM-A',
                        'type_foam' => 'Trial',
                        'roll' => '1',
                        'meter' => '20',
                    ],
                    [
                        'id' => $secondItem->id,
                        'wip_type' => 'TRIAL',
                        'foam_code' => 'FOAM-B',
                        'type_foam' => 'Trial',
                        'roll' => '1',
                        'meter' => '20',
                    ],
                ],
            ]),
            $header,
        );

        $this->assertCount(1, session('stockWarning.foam'));
        $this->assertSame('FOAM-A', session('stockWarning.foam.0.foam_code'));
    }

    public function test_revision_keeps_nonstandard_source_shift_and_schedule_identity(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'warehouse-demo',
        ]);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-SOURCE',
            'type_foam' => 'Trial Foam',
            'roll' => 1,
            'meter' => 10,
        ]);

        $view = app(SchWipController::class)->editSchedule($header);
        $this->assertSame('warehouse-demo', $view->getData()['header']->shift);
        $this->assertSame('2026-10-15', $view->getData()['header']->schedule_date->toDateString());

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-16',
                'shift' => 'Shift 1',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'TRIAL',
                    'wip_code' => 'TRIAL',
                    'foam_code' => 'FOAM-REVISED',
                    'type_foam' => 'Trial Foam',
                    'roll' => '2',
                    'meter' => '20',
                ]],
            ]),
            $header,
        );

        $this->assertSame(2, SchWipHeader::query()
            ->whereDate('schedule_date', '2026-10-15')
            ->where('shift', 'warehouse-demo')
            ->count());
        $revision = SchWipHeader::query()
            ->whereDate('schedule_date', '2026-10-15')
            ->where('shift', 'warehouse-demo')
            ->where('revisi', 1)
            ->firstOrFail();
        $this->assertSame('FOAM-REVISED', $revision->items()->sole()->foam_code);
        $this->assertSame('FOAM-SOURCE', $item->fresh()->foam_code);
        $this->assertDatabaseMissing('sch_wip_headers', [
            'schedule_date' => '2026-10-16',
            'shift' => 'Shift 1',
        ]);
        $this->assertDatabaseMissing('sch_wip_headers', [
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);

        $index = app(SchWipController::class)->index(Request::create('/sch-wip', 'GET'));
        $visibleHeaders = $index->getData()['headers']->getCollection();
        $this->assertCount(1, $visibleHeaders);
        $this->assertSame($revision->wip_id, $visibleHeaders->sole()->wip_id);
    }

    public function test_revision_can_replace_and_remove_rows_with_join_foam_history(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $replacedItem = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-OLD',
            'type_foam' => 'Trial Foam',
            'roll' => 1,
            'meter' => 10,
        ]);
        $removedItem = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-REMOVE',
            'type_foam' => 'Trial Foam',
            'roll' => 1,
            'meter' => 10,
        ]);
        DB::table('join_foam_scans')->insert([
            'wip_schedule_item_id' => $replacedItem->id,
            'barcode_raw' => 'SCAN-REPLACED',
        ]);
        DB::table('join_foam_trial_usages')->insert([
            'wip_schedule_item_id' => $removedItem->id,
            'meter' => 5,
        ]);

        $revision = app(SchWipScheduleService::class)->revise($header, [
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ], [[
            'id' => $replacedItem->id,
            'attributes' => [
                'wip_type' => 'TRIAL',
                'wip_code' => 'TRIAL',
                'foam_code' => 'FOAM-NEW',
                'type_foam' => 'Trial Foam',
                'roll' => 2,
                'meter' => 20,
            ],
        ]]);

        $this->assertSame(1, $revision->items()->count());
        $this->assertSame('FOAM-NEW', $revision->items()->sole()->foam_code);
        $this->assertDatabaseHas('sch_wips', ['id' => $replacedItem->id, 'foam_code' => 'FOAM-OLD']);
        $this->assertDatabaseHas('sch_wips', ['id' => $removedItem->id, 'foam_code' => 'FOAM-REMOVE']);
        $this->assertDatabaseHas('join_foam_scans', [
            'wip_schedule_item_id' => $replacedItem->id,
            'barcode_raw' => 'SCAN-REPLACED',
        ]);
        $this->assertDatabaseHas('join_foam_trial_usages', [
            'wip_schedule_item_id' => $removedItem->id,
            'meter' => 5,
        ]);
    }

    public function test_edit_form_does_not_lock_rows_with_history_or_active_stock(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $item = $header->items()->create(['wip_code' => 'WIP-HISTORY']);
        DB::table('join_foam_scans')->insert([
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'SCAN-HISTORY-ONLY',
        ]);
        DB::table('warehouse_wips')->insert([
            'sch_wip_id' => $item->id,
            'schwip_id' => $header->wip_id,
            'qty_remaining' => 5,
            'status' => 'in_stock',
        ]);

        $view = app(SchWipController::class)->editSchedule($header);
        $row = $view->getData()['rowItems'][0];

        $this->assertTrue($row['has_scans']);
        $this->assertFalse($row['has_activity']);
        $this->assertFalse($view->getData()['hasScheduleActivity']);
    }

    public function test_revision_can_remove_row_with_active_stock_while_preserving_source_history(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-OLD',
            'type_foam' => 'Trial Foam',
            'roll' => 1,
            'meter' => 10,
        ]);
        DB::table('warehouse_wips')->insert([
            'sch_wip_id' => $item->id,
            'schwip_id' => $header->wip_id,
            'qty_remaining' => 5,
            'status' => 'in_stock',
        ]);

        $revision = app(SchWipScheduleService::class)->revise($header, [
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ], [[
            'id' => null,
            'attributes' => [
                'wip_type' => 'TRIAL',
                'wip_code' => 'TRIAL',
                'foam_code' => 'FOAM-NEW',
                'type_foam' => 'Trial Foam',
                'roll' => 1,
                'meter' => 10,
            ],
        ]]);

        $this->assertSame('FOAM-NEW', $revision->items()->sole()->foam_code);
        $this->assertDatabaseHas('sch_wips', ['id' => $item->id, 'foam_code' => 'FOAM-OLD']);
        $this->assertDatabaseHas('warehouse_wips', [
            'sch_wip_id' => $item->id,
            'qty_remaining' => 5,
            'status' => 'in_stock',
        ]);
    }

    public function test_archive_schedule_preserves_header_items_and_warehouse_wip_history(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $item = $header->items()->create(['wip_code' => 'WIP-ARCHIVE']);
        DB::table('warehouse_wips')->insert([
            'sch_wip_id' => $item->id,
            'status' => 'cancelled',
        ]);

        $response = app(SchWipController::class)->archiveSchedule($header);

        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertStringContainsString('berhasil diarsipkan', session('success'));
        $this->assertDatabaseHas('sch_wip_headers', ['wip_id' => 'wip-261013']);
        $this->assertDatabaseHas('sch_wips', ['wip_code' => 'WIP-ARCHIVE']);
        $this->assertDatabaseHas('warehouse_wips', ['sch_wip_id' => $item->id, 'status' => 'cancelled']);
        $this->assertNotNull($header->fresh()->archived_at);
    }

    public function test_archive_schedule_preserves_join_foam_activity_and_can_be_restored(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $item = $header->items()->create([
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'FOAM-TRIAL',
            'meter' => 20,
        ]);
        DB::table('join_foam_trial_usages')->insert([
            'wip_schedule_item_id' => $item->id,
            'meter' => 5,
        ]);

        $response = app(SchWipController::class)->archiveSchedule($header);

        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertStringContainsString('berhasil diarsipkan', session('success'));
        $this->assertDatabaseHas('sch_wip_headers', ['wip_id' => $header->wip_id]);
        $this->assertDatabaseHas('join_foam_trial_usages', ['wip_schedule_item_id' => $item->id]);
        $this->assertNotNull($header->fresh()->archived_at);

        $response = app(SchWipController::class)->restoreSchedule($header->fresh());

        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertStringContainsString('berhasil dipulihkan', session('success'));
        $this->assertNull($header->fresh()->archived_at);
        $this->assertDatabaseHas('sch_wip_headers', ['wip_id' => $header->wip_id]);
        $this->assertDatabaseHas('join_foam_trial_usages', ['wip_schedule_item_id' => $item->id]);
    }

    public function test_archiving_a_schedule_archives_all_revisions_for_its_date_and_shift(): void
    {
        $firstRevision = SchWipHeader::create([
            'wip_id' => 'wip-261013-shift-1-r0',
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
            'revisi' => 0,
        ]);
        $latestRevision = new SchWipHeader;
        $latestRevision->forceFill([
            'wip_id' => 'wip-261013-shift-1-r1',
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
            'revisi' => 1,
        ])->save();

        app(SchWipController::class)->archiveSchedule($latestRevision);

        $this->assertNotNull($firstRevision->fresh()->archived_at);
        $this->assertNotNull($latestRevision->fresh()->archived_at);
    }

    public function test_permanently_deleting_archived_wip_schedule_removes_all_revisions(): void
    {
        $firstRevision = new SchWipHeader;
        $firstRevision->forceFill([
            'wip_id' => 'wip-261013-shift-1-r0',
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
            'revisi' => 0,
            'archived_at' => now(),
        ])->save();
        $latestRevision = new SchWipHeader;
        $latestRevision->forceFill([
            'wip_id' => 'wip-261013-shift-1-r1',
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
            'revisi' => 1,
            'archived_at' => now(),
        ])->save();
        $firstRevision->items()->create(['wip_code' => 'WIP-OLD']);
        $latestRevision->items()->create(['wip_code' => 'WIP-LATEST']);
        $service = app(SchWipScheduleService::class);

        $this->assertTrue($service->canPermanentlyDeleteSchedule($latestRevision));
        $service->permanentlyDeleteSchedule($latestRevision->wip_id);

        $this->assertSame(0, SchWipHeader::query()->count());
        $this->assertSame(0, SchWip::query()->count());
    }

    public function test_archived_wip_schedule_with_warehouse_history_cannot_be_permanently_deleted(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $item = $header->items()->create(['wip_code' => 'WIP-HISTORY']);
        DB::table('warehouse_wips')->insert([
            'sch_wip_id' => $item->id,
            'schwip_id' => $header->wip_id,
            'qty_remaining' => 0,
            'status' => 'cancelled',
        ]);
        app(SchWipController::class)->archiveSchedule($header);
        $service = app(SchWipScheduleService::class);

        $this->assertTrue($service->canPermanentlyDeleteSchedule($header));
        $service->permanentlyDeleteSchedule($header->wip_id);

        $this->assertDatabaseMissing('sch_wip_headers', ['wip_id' => $header->wip_id]);
        $this->assertDatabaseMissing('sch_wips', ['id' => $item->id]);
        $this->assertDatabaseHas('warehouse_wips', [
            'sch_wip_id' => null,
            'schwip_id' => $header->wip_id,
            'status' => 'cancelled',
        ]);
    }

    public function test_archived_wip_schedule_with_join_foam_history_can_be_deleted_without_deleting_history(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $item = $header->items()->create([
            'wip_code' => 'WIP-HISTORY',
            'wip_type' => 'TRIAL',
            'foam_code' => 'FOAM-HISTORY',
        ]);
        DB::table('join_foam_scans')->insert([
            'wip_schedule_item_id' => $item->id,
            'barcode_raw' => 'SCAN-HISTORY',
        ]);
        DB::table('join_foam_trial_usages')->insert([
            'wip_schedule_item_id' => $item->id,
            'meter' => 5,
        ]);
        app(SchWipController::class)->archiveSchedule($header);
        $service = app(SchWipScheduleService::class);

        $this->assertTrue($service->canPermanentlyDeleteSchedule($header));
        $service->permanentlyDeleteSchedule($header->wip_id);

        $this->assertDatabaseMissing('sch_wips', ['id' => $item->id]);
        $this->assertDatabaseHas('join_foam_scans', [
            'barcode_raw' => 'SCAN-HISTORY',
            'wip_schedule_item_id' => null,
            'schedule_id_snapshot' => $header->wip_id,
            'wip_code_snapshot' => 'WIP-HISTORY',
            'wip_type_snapshot' => 'TRIAL',
            'foam_code_snapshot' => 'FOAM-HISTORY',
        ]);
        $this->assertDatabaseHas('join_foam_trial_usages', [
            'wip_schedule_item_id' => null,
            'schedule_id_snapshot' => $header->wip_id,
            'wip_code_snapshot' => 'WIP-HISTORY',
            'wip_type_snapshot' => 'TRIAL',
            'foam_code_snapshot' => 'FOAM-HISTORY',
        ]);
    }

    public function test_archived_wip_schedule_with_current_warehouse_stock_cannot_be_permanently_deleted(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $item = $header->items()->create(['wip_code' => 'WIP-IN-STOCK']);
        DB::table('warehouse_wips')->insert([
            'sch_wip_id' => $item->id,
            'schwip_id' => $header->wip_id,
            'qty_remaining' => 12,
            'status' => 'in_stock',
        ]);
        app(SchWipController::class)->archiveSchedule($header);
        $service = app(SchWipScheduleService::class);

        $this->assertFalse($service->canPermanentlyDeleteSchedule($header));
        try {
            $service->permanentlyDeleteSchedule($header->wip_id);
            $this->fail('A schedule with current Warehouse WIP stock must not be permanently deleted.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('stok WIP aktif', $exception->errors()['schedule'][0]);
        }

        $this->assertDatabaseHas('sch_wip_headers', ['wip_id' => $header->wip_id]);
        $this->assertDatabaseHas('sch_wips', ['id' => $item->id]);
        $this->assertDatabaseHas('warehouse_wips', [
            'sch_wip_id' => $item->id,
            'qty_remaining' => 12,
            'status' => 'in_stock',
        ]);
    }

    public function test_permanent_delete_route_is_registered_for_archived_wip_schedule(): void
    {
        $route = Route::getRoutes()->match(Request::create(
            '/sch-wip/schedule/wip-test/permanent-delete',
            'DELETE',
        ));

        $this->assertSame('sch-wip.schedule.permanent-delete', $route->getName());
    }

    public function test_edit_schedule_uses_create_form_with_existing_rows(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $header->items()->create([
            'wip_code' => 'WIP-001',
            'roll' => 3,
            'meter' => 30.5,
            'actual' => 28,
            'keterangan' => 'Jadwal lama',
        ]);

        $view = app(SchWipController::class)->editSchedule($header);

        $this->assertSame('sch-wip.form', $view->name());
        $this->assertSame($header->wip_id, $view->getData()['header']->wip_id);
        $this->assertSame('REGULAR', $view->getData()['rowItems'][0]['wip_type']);
        $this->assertSame('WIP-001', $view->getData()['rowItems'][0]['wip_code']);
        $this->assertSame(3, $view->getData()['rowItems'][0]['roll']);
        $this->assertSame('30.500', $view->getData()['rowItems'][0]['meter']);
        $this->assertSame('Jadwal lama', $view->getData()['rowItems'][0]['keterangan']);
    }

    public function test_schedule_revision_preserves_meter_for_unchanged_regular_rows(): void
    {
        $this->createItemMaster();
        ItemMaster::create([
            'id_barang' => 12346,
            'wip_code' => 'WIP-002',
            'foam_code' => 'QRRFBL24014503.2',
        ]);
        ItemMaster::create([
            'id_barang' => 12347,
            'wip_code' => 'WIP-003',
            'foam_code' => 'GRULQGR06016211.1',
        ]);
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
        ]);
        $changedItem = $header->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'qty_foam' => '240',
            'roll' => 10,
            'meter' => 400,
        ]);
        $unchangedItem = $header->items()->create([
            'wip_type' => 'REGULAR',
            'wip_code' => 'WIP-002',
            'foam_code' => 'QRRFBL24014503.2',
            'qty_foam' => '240',
            'roll' => 13,
            'meter' => 500,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'items' => [
                    [
                        'id' => $changedItem->id,
                        'wip_type' => 'REGULAR',
                        'wip_code' => 'WIP-003',
                        'roll' => '10',
                        'meter' => '400',
                    ],
                    [
                        'id' => $unchangedItem->id,
                        'wip_type' => 'REGULAR',
                        'wip_code' => 'WIP-002',
                        'roll' => '13',
                        'meter' => '500',
                    ],
                ],
            ]),
            $header,
        );

        $revision = SchWipHeader::query()
            ->whereDate('schedule_date', '2026-10-15')
            ->where('shift', 'Shift 1')
            ->where('revisi', 1)
            ->firstOrFail();
        $revisedItems = $revision->items()->orderBy('id')->get();

        $this->assertSame('WIP-003', $revisedItems[0]->wip_code);
        $this->assertSame('600.000', $revisedItems[0]->meter);
        $this->assertSame('WIP-002', $revisedItems[1]->wip_code);
        $this->assertSame('500.000', $revisedItems[1]->meter);
        $this->assertSame(1100.0, (float) $revisedItems->sum('meter'));
        $this->assertSame('400.000', $changedItem->fresh()->meter);
        $this->assertSame('500.000', $unchangedItem->fresh()->meter);
    }

    public function test_update_schedule_updates_adds_and_removes_rows_in_one_request(): void
    {
        $this->createItemMaster();
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $updatedItem = $header->items()->create([
            'wip_code' => 'WIP-OLD',
            'roll' => 1,
            'meter' => 10,
            'actual' => 9,
            'keterangan' => 'Lama',
            'start' => '2026-10-13 08:00:00',
            'finish' => '2026-10-13 09:00:00',
            'no_setting' => 'SET-1',
        ]);
        $removedItem = $header->items()->create(['wip_code' => 'WIP-REMOVE']);

        $response = app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-14',
                'shift' => 'Shift 1',
                'items' => [
                    [
                        'id' => $updatedItem->id,
                        'wip_type' => 'REGULAR',
                        'wip_code' => 'WIP-001',
                        'roll' => '4',
                        'meter' => '40.5',
                        'actual' => '38',
                        'keterangan' => 'Diperbarui',
                    ],
                    [
                        'wip_type' => 'REGULAR',
                        'wip_code' => 'WIP-001',
                        'roll' => '2',
                        'meter' => '20',
                        'actual' => '19',
                        'keterangan' => 'Baris baru',
                    ],
                ],
            ]),
            $header,
        );

        $updatedItem->refresh();
        $newHeader = SchWipHeader::whereDate('schedule_date', '2026-10-13')
            ->whereNull('shift')
            ->where('revisi', 1)
            ->firstOrFail();

        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertNull(session('success'));
        $this->assertCount(2, session('stockWarning.items'));
        $this->assertSame($header->wip_id, $updatedItem->schwip_id);
        $this->assertSame('WIP-OLD', $updatedItem->wip_code);
        $this->assertSame('10.000', $updatedItem->meter);
        $this->assertDatabaseHas('sch_wips', [
            'schwip_id' => $newHeader->wip_id,
            'wip_code' => 'WIP-001',
            'meter' => '960.000',
            'actual' => '38.000',
            'keterangan' => 'Diperbarui',
        ]);
        $this->assertDatabaseHas('sch_wips', ['id' => $removedItem->id]);
        $this->assertSame(2, $newHeader->items()->count());
        $this->assertDatabaseHas('sch_wips', [
            'schwip_id' => $newHeader->wip_id,
            'wip_code' => 'WIP-001',
            'meter' => '480.000',
            'keterangan' => 'Baris baru',
        ]);
        $this->assertDatabaseHas('sch_wip_headers', ['wip_id' => 'wip-261013']);
    }

    public function test_edit_schedule_can_append_a_trial_row_without_an_existing_id(): void
    {
        $this->createItemMaster();
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
        ]);
        $regularItem = $header->items()->create([
            'wip_code' => 'WIP-001',
            'roll' => 2,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-13',
                'shift' => 'Shift 1',
                'items' => [
                    [
                        'id' => $regularItem->id,
                        'wip_type' => 'REGULAR',
                        'wip_code' => 'WIP-001',
                        'roll' => '2',
                    ],
                    [
                        'id' => '',
                        'wip_type' => 'TRIAL',
                        'wip_code' => 'ignored',
                        'foam_code' => ' trial-foam ',
                        'type_foam' => 'Manual Foam',
                        'meter' => '30',
                    ],
                ],
            ]),
            $header,
        );

        $shiftHeader = SchWipHeader::query()
            ->whereDate('schedule_date', '2026-10-13')
            ->where('shift', 'Shift 1')
            ->where('revisi', 1)
            ->firstOrFail();
        $this->assertSame(2, $shiftHeader->items()->count());
        $this->assertDatabaseHas('sch_wips', [
            'schwip_id' => $shiftHeader->wip_id,
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'TRIAL-FOAM',
            'roll' => null,
            'meter' => '30.000',
        ]);
    }

    public function test_export_contains_schedule_details_and_reuses_wip_id_qr(): void
    {
        $header = SchWipHeader::create([
            'schedule_date' => '2099-01-01',
            'shift' => 'Shift 1',
            'revisi' => 2,
        ]);
        $exportItem = $header->items()->create([
            'start' => '2099-01-01 08:15:00',
            'finish' => '2099-01-01 09:00:00',
            'no_setting' => 'SET-01',
            'wip_code' => 'WIP-EXPORT',
            'foam_code' => 'QRRFBL24014503.2',
            'type_foam' => 'RF-BL',
            'qty_foam' => '240',
            'width' => '1450',
            'thickness' => '3.2',
            'scrim' => 'Scrim',
            'scrim_code' => 'TRI20020',
            'scrim_width' => '1500',
            'wip_ft' => 'FT-01',
            'roll' => 2,
            'roll_alt' => 1,
            'foam_alt' => 'FOAM-ALT',
            'qty_foam_alt' => '120',
            'meter' => 20.5,
            'actual' => 18,
            'keterangan' => 'Join kain',
        ]);
        $exportItem->forceFill(['actual_meter' => 18])->save();

        $qrPath = ScheduleQrCode::filePath($header->wip_id);
        $tempPath = tempnam(sys_get_temp_dir(), 'sch-wip-export-');
        $header->load(['items' => fn ($query) => $query->orderBy('id')]);
        $report = app(SchWipPrintFormatter::class)->prepare($header, $header->items);
        $workbook = (new SchWipExport($report))->workbook();

        try {
            (new Xlsx($workbook))->save($tempPath);

            $spreadsheet = IOFactory::load($tempPath);
            $sheet = $spreadsheet->getActiveSheet();
            $this->assertSame('PT INOAC POLYTECHNO INDONESIA', $sheet->getCell('A1')->getValue());
            $this->assertSame('SCHEDULE PRODUCTION', $sheet->getCell('G3')->getValue());
            $this->assertSame('WIP (FOAM TRICOT / PU FILM)', $sheet->getCell('G4')->getValue());
            $this->assertSame('HARI / TANGGAL : KAMIS / 1 JANUARI 2099', $sheet->getCell('A5')->getValue());
            $this->assertSame('SHIFT 1', $sheet->getCell('G5')->getValue());
            $this->assertSame('NO. SETTING', $sheet->getCell('D7')->getValue());
            $this->assertSame('PART CODE', $sheet->getCell('F7')->getValue());
            $this->assertSame('SET-01', $sheet->getCell('D9')->getValue());
            $this->assertSame('WIP-EXPORT', $sheet->getCell('E9')->getValue());
            $this->assertSame(2, $sheet->getCell('N9')->getValue());
            $this->assertSame(480.0, $sheet->getCell('O9')->getValue());
            $this->assertNull($sheet->getCell('P9')->getValue());
            $this->assertSame('Join kain', $sheet->getCell('Q9')->getValue());
            $this->assertSame(2, $sheet->getCell('N10')->getValue());
            $this->assertSame(480.0, $sheet->getCell('O10')->getValue());
            $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
            $this->assertTrue(file_exists($qrPath));
            $this->assertSame('image/png', mime_content_type($qrPath));
            $drawings = iterator_to_array($sheet->getDrawingCollection());
            $this->assertCount(2, $drawings);
            $this->assertContains('Q2', array_map(fn ($drawing) => $drawing->getCoordinates(), $drawings));
            $this->assertContains('L12', array_map(fn ($drawing) => $drawing->getCoordinates(), $drawings));
            $this->assertNotNull($spreadsheet->getSheetByName('DATA'));
            $this->assertNull($spreadsheet->getSheetByName('Sheet1'));

            touch($qrPath, time() - 30);
            clearstatcache(true, $qrPath);
            $reusedTimestamp = filemtime($qrPath);
            $freshHeader = $header->fresh()->load('items');
            $reusedWorkbook = (new SchWipExport(
                app(SchWipPrintFormatter::class)->prepare($freshHeader, $freshHeader->items),
            ))->workbook();
            $reusedWorkbook->disconnectWorksheets();
            clearstatcache(true, $qrPath);
            $this->assertSame($reusedTimestamp, filemtime($qrPath));
        } finally {
            $workbook->disconnectWorksheets();
            if (file_exists($qrPath)) {
                unlink($qrPath);
            }
            if (file_exists($tempPath)) {
                unlink($tempPath);
            }
        }
    }

    public function test_schedule_wip_import_route_uses_the_preview_import_action(): void
    {
        $route = app('router')->getRoutes()->getByName('sch-wip.import');

        $this->assertNotNull($route);
        $this->assertContains('POST', $route->methods());
        $this->assertSame(SchWipController::class.'@importSchedule', $route->getActionName());
    }

    public function test_pdf_export_streams_the_selected_schedule_inline(): void
    {
        $this->withoutMiddleware([
            Authenticate::class,
            PermissionMiddleware::class,
        ]);
        $header = SchWipHeader::create([
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
        ]);
        $header->items()->create([
            'wip_code' => 'WIP-PDF',
            'foam_code' => 'GRULQGR24014503.2',
            'qty_foam' => 240,
            'roll' => 2,
            'meter' => 12.5,
            'keterangan' => 'Catatan dari jadwal',
        ]);
        $header->load('items');
        $printData = app(SchWipPrintFormatter::class)->prepare($header, $header->items);
        $printData['groups'][0]['qr_code'] = 'data:image/png;base64,';
        $reportHtml = view('pdf.reports.sch-wip', [
            'groups' => $printData['groups'],
            'layout' => $printData['layout'],
        ])->render();
        $this->assertStringContainsString('SCHEDULE PRODUCTION', $reportHtml);
        $this->assertStringContainsString('WIP (FOAM TRICOT / PU FILM)', $reportHtml);
        $this->assertStringContainsString('HARI / TANGGAL : SELASA / 13 OKTOBER 2026', $reportHtml);
        $this->assertStringContainsString('SHIFT 1', $reportHtml);
        $this->assertStringContainsString('QTY FOAM', $reportHtml);
        $this->assertStringContainsString('class="data-row"', $reportHtml);
        $this->assertStringContainsString('Catatan dari jadwal', $reportHtml);

        $response = $this->get(parse_url(route('sch-wip.pdf', $header), PHP_URL_PATH));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_store_rolls_back_all_rows_when_an_insert_fails(): void
    {
        $this->createItemMaster();
        DB::statement(
            "CREATE TRIGGER reject_schedule_row BEFORE INSERT ON sch_wips
            WHEN NEW.keterangan = 'force-failure'
            BEGIN SELECT RAISE(ABORT, 'forced insert failure'); END",
        );
        $request = Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-13',
            'shift' => 'Shift 1',
            'items' => [
                ['wip_type' => 'REGULAR', 'wip_code' => 'WIP-001', 'roll' => '2'],
                ['wip_type' => 'REGULAR', 'wip_code' => 'WIP-001', 'roll' => '1', 'keterangan' => 'force-failure'],
            ],
        ]);

        try {
            app(SchWipController::class)->store($request);
            $this->fail('The forced insert failure should be thrown.');
        } catch (QueryException) {
            $this->assertSame(0, SchWipHeader::count());
            $this->assertSame(0, SchWip::count());
        }
    }

    public function test_update_edits_wip_plan_keeps_source_schedule_and_refreshes_snapshot(): void
    {
        $this->createItemMaster();
        $oldHeader = SchWipHeader::create(['schedule_date' => '2026-10-12']);
        $item = $oldHeader->items()->create([
            'wip_code' => 'WIP-001',
            'roll' => 1,
            'meter' => 10,
            'keterangan' => 'Sebelumnya',
            'start' => '2026-10-12 08:00:00',
            'no_setting' => 'SET-1',
        ]);

        $editResponse = app(SchWipController::class)->edit($item);
        $this->assertSame(
            route('sch-wip.schedule.edit', $oldHeader),
            $editResponse->getTargetUrl(),
        );

        $response = app(SchWipController::class)->update(
            Request::create('/sch-wip/'.$item->id, 'PUT', [
                'schedule_date' => '2026-10-13',
                'shift' => 'Shift 1',
                'wip_type' => 'REGULAR',
                'wip_code' => 'WIP-001',
                'roll' => '3',
                'meter' => '30.5',
                'actual' => '28.5',
                'keterangan' => 'Aktual kurang karena material terlambat',
                'foam_code' => 'browser-value',
            ]),
            $item,
        );

        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertNull(session('success'));
        $this->assertCount(1, session('stockWarning.items'));
        $this->assertSame(2, SchWipHeader::count());
        $this->assertSame('2026-10-12', $item->fresh()->header->schedule_date->toDateString());
        $this->assertSame('WIP-001', $item->fresh()->wip_code);
        $revisedItem = SchWipHeader::query()
            ->whereDate('schedule_date', '2026-10-12')
            ->whereNull('shift')
            ->where('revisi', 1)
            ->firstOrFail()
            ->items()
            ->sole();
        $this->assertSame('QRRFBL24014503.2', $revisedItem->foam_code);
        $this->assertSame('28.500', $revisedItem->actual);
        $this->assertSame('Aktual kurang karena material terlambat', $revisedItem->keterangan);
        $this->assertSame('2026-10-12 08:00:00', $revisedItem->start->toDateTimeString());
        $this->assertSame('SET-1', $revisedItem->no_setting);
    }

    private function createItemMaster(?string $scrimCode = null): void
    {
        ItemMaster::create([
            'id_barang' => 12345,
            'fabric_code' => 'FABRIC-123',
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'scrim_code' => $scrimCode,
            'foam' => 'Master Foam Type',
            'backing' => 'Scrim',
            'scrim_width' => '1500',
            'ft' => 'FT-01',
        ]);
    }
}
