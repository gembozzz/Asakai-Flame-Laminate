<?php

namespace Tests\Feature;

use App\Exports\SchWipExport;
use App\Http\Controllers\SchWipController;
use App\Models\ItemMaster;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Services\SchWipStockAvailabilityService;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SchWipScheduleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        URL::forceRootUrl('http://localhost');

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_barang')->primary();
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
            $table->unsignedBigInteger('wip_schedule_item_id');
            $table->decimal('meter', 10, 2);
            $table->unsignedBigInteger('warehouse_foam_id')->nullable();
            $table->string('scrim_code_used')->nullable();
            $table->timestamps();
        });

        Schema::create('sch_wip_headers', function (Blueprint $table): void {
            $table->string('wip_id')->primary();
            $table->date('schedule_date')->unique();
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
            $table->decimal('meter', 12, 3)->nullable();
            $table->unsignedInteger('actual_roll')->default(0);
            $table->decimal('actual_meter', 12, 3)->default(0);
            $table->decimal('actual', 12, 3)->nullable();
            $table->text('keterangan')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam_alt')->nullable();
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
            $table->unsignedBigInteger('sch_wip_id');
            $table->string('status')->default('in_stock');
        });

        Schema::create('join_foam_scans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('wip_schedule_item_id')->constrained('sch_wips')->cascadeOnDelete();
            $table->string('barcode_raw')->unique();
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
            'foam_code' => 'QRRFBL24014503.2',
            'foam_alt' => null,
            'type_foam' => 'Master Foam Type',
            'qty_foam' => '240',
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
            'foam_code' => 'GRULG1GR24014502.8',
            'foam_alt' => null,
            'type_foam' => 'ULG1-GR',
            'qty_foam' => '240',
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

        $this->assertSame(route('sch-wip.create'), $response->getTargetUrl());
        $this->assertNull(session('success'));
        $this->assertCount(2, session('stockWarning.items'));
        $this->assertSame(1, SchWipHeader::count());
        $this->assertSame(2, SchWip::count());
        $this->assertSame('wip-261013', SchWipHeader::first()->wip_id);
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
        $this->assertSame('wip-261013', SchWip::first()->schwip_id);
        $this->assertSame(2, SchWipHeader::first()->items()->count());
        $this->assertDatabaseHas('sch_wips', [
            'wip_code' => 'WIP-001',
            'meter' => '240.000',
        ]);
    }

    public function test_regular_wip_snapshots_scrim_code_from_item_master(): void
    {
        $this->createItemMaster('TRI20020');

        app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-18',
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
            'meter' => 10,
            'finish' => '2026-10-12 10:00:00',
        ]);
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
        $this->assertSame(2, $indicators[$first->id]['scrim_stock']['roll_count']);
        $this->assertSame(50.0, $indicators[$first->id]['scrim_stock']['required']);
        $this->assertSame('Kurang 70 m', $indicators[$second->id]['scrim_stock']['label']);
        $this->assertSame(30.0, $indicators[$second->id]['scrim_stock']['available']);
        $this->assertSame('Kurang 30 m', $indicators[$trial->id]['scrim_stock']['label']);
        $this->assertSame(30.0, $indicators[$trial->id]['scrim_stock']['required']);
        $this->assertSame('Belum ada stok', $indicators[$noStock->id]['scrim_stock']['label']);
        $this->assertSame('Scrim belum diisi', $indicators[$missing->id]['scrim_stock']['label']);
        $this->assertSame('-', $indicators[$finished->id]['scrim_stock']['label']);
        $this->assertStringContainsString('Roll tersedia: 2 roll · 80 m', $indicators[$first->id]['scrim_stock']['title']);
        $this->assertStringContainsString('LOT-A · Roll A · sisa 27 m', $indicators[$first->id]['scrim_stock']['title']);
    }

    public function test_trial_store_uses_manual_row_data_and_forces_trial_wip_code(): void
    {
        $request = Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-15',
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
            'items' => [['wip_type' => 'REGULAR', 'wip_code' => ' trial ']],
        ]));
    }

    public function test_trial_schedule_cannot_change_foam_code_after_a_scan(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-15']);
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

        try {
            app(SchWipController::class)->updateSchedule(
                Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                    'schedule_date' => '2026-10-15',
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
            $this->fail('Changing foam code after a scan should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Baris 1: Foam Code tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                $exception->errors()['items.0.foam_code'][0],
            );
        }
    }

    public function test_schedule_scrim_code_cannot_change_after_join_foam_activity(): void
    {
        $this->createItemMaster();
        $header = SchWipHeader::create(['schedule_date' => '2026-10-15']);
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

        try {
            app(SchWipController::class)->updateSchedule(
                Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                    'schedule_date' => '2026-10-15',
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
            $this->fail('Changing scrim code after Join Foam activity should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Baris 1: Scrim Code tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                $exception->errors()['items.0.scrim_code'][0],
            );
        }
    }

    public function test_index_filters_and_summarizes_schedule_days(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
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

        $this->assertSame('sch-wip.sch-wip', $view->name());
        $this->assertCount(1, $headers);
        $this->assertSame(2, $day->items_count);
        $this->assertSame(3, $day->items_sum_roll);
        $this->assertEquals(30.5, (float) $day->items_sum_meter);
        $this->assertSame(['Sedang jalan', 'Selesai'], $day->items->pluck('status')->all());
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

    public function test_status_uses_actual_meter_against_target_and_displays_without_trailing_zeroes(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $inProgress = $header->items()->create([
            'wip_code' => 'WIP-PROGRESS',
            'meter' => 60,
            'actual' => 30,
        ]);
        $complete = $header->items()->create([
            'wip_code' => 'WIP-COMPLETE',
            'meter' => 60,
            'actual' => 60,
        ]);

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
            'actual_roll' => 1,
            'actual_meter' => 90,
            'actual' => 90,
        ]);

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
        $this->assertSame(2, $view->getData()['headers']->firstWhere('wip_id', $secondHeader->wip_id)->stock_shortage_count);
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
        $this->assertSame('Cukup (pakai Alt)', $indicators[$item->id]['label']);
        $this->assertSame('FOAM-ALT', $indicators[$item->id]['foam_alt']);
        $this->assertStringContainsString('Dari foam utama: 40 m', $indicators[$item->id]['title']);
        $this->assertStringContainsString('Dari foam alt FOAM-ALT: 60 m', $indicators[$item->id]['title']);
    }

    public function test_regular_schedule_snapshots_master_foam_alt_and_allows_manual_override(): void
    {
        $this->createItemMaster();
        ItemMaster::query()->where('id_barang', 12345)->update(['foam_alt' => 'FOAM-MASTER-ALT']);

        app(SchWipController::class)->store(Request::create('/sch-wip', 'POST', [
            'schedule_date' => '2026-10-14',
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

    public function test_schedule_foam_alt_cannot_change_after_join_foam_activity(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-15']);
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

        try {
            app(SchWipController::class)->updateSchedule(
                Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                    'schedule_date' => '2026-10-15',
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
            $this->fail('Changing foam alt after a scan should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Baris 1: Foam Alt tidak dapat diubah karena baris ini sudah memiliki scan atau input trial Join Foam.',
                $exception->errors()['items.0.foam_alt'][0],
            );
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
            'items' => [[
                'wip_type' => 'REGULAR',
                'wip_code' => 'WIP-001',
                'roll' => '1',
            ]],
        ]));

        $warning = session('stockWarning');
        $this->assertSame(route('sch-wip.create'), $response->getTargetUrl());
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
        $header = SchWipHeader::create(['schedule_date' => '2026-10-15']);
        $item = $header->items()->create([
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'qty_foam' => '240',
            'roll' => 1,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-15',
                'items' => [[
                    'id' => $item->id,
                    'wip_type' => 'REGULAR',
                    'wip_code' => 'WIP-001',
                    'roll' => '2',
                ]],
            ]),
            $header,
        );

        $this->assertSame('Kurang 180 m', session('stockWarning.items.0.label'));
        $this->assertSame(2, $item->fresh()->roll);
        $this->assertEquals(300, DB::table('warehouse_foams')->value('qty_remaining'));
    }

    public function test_destroy_schedule_deletes_header_and_cascades_to_its_items(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $header->items()->create(['wip_code' => 'WIP-DELETE']);

        $response = app(SchWipController::class)->destroySchedule($header);

        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertSame('Jadwal WIP wip-261013 berhasil dihapus.', session('success'));
        $this->assertDatabaseMissing('sch_wip_headers', ['wip_id' => 'wip-261013']);
        $this->assertDatabaseMissing('sch_wips', ['wip_code' => 'WIP-DELETE']);
    }

    public function test_destroy_schedule_is_rejected_when_a_trial_usage_exists(): void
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

        try {
            app(SchWipController::class)->destroySchedule($header);
            $this->fail('A schedule with a trial usage must not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Hapus scan atau input trial di Join Foam terlebih dahulu agar stok roll kembali.',
                $exception->errors()['schedule'][0],
            );
        }

        $this->assertDatabaseHas('sch_wip_headers', ['wip_id' => $header->wip_id]);
        $this->assertDatabaseHas('join_foam_trial_usages', ['wip_schedule_item_id' => $item->id]);
    }

    public function test_schedule_with_a_warehouse_wip_roll_cannot_be_deleted(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $item = $header->items()->create(['wip_code' => 'WIP-ROLL']);
        DB::table('warehouse_wips')->insert([
            'sch_wip_id' => $item->id,
            'status' => 'in_stock',
        ]);

        try {
            app(SchWipController::class)->destroySchedule($header);
            $this->fail('A schedule with Warehouse WIP stock must not be deleted.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Hapus scan di Join Foam terlebih dahulu.',
                $exception->errors()['schedule'][0],
            );
        }

        $this->assertDatabaseHas('sch_wip_headers', ['wip_id' => $header->wip_id]);
        $this->assertDatabaseHas('warehouse_wips', ['sch_wip_id' => $item->id]);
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

        $this->assertSame('sch-wip.sch-wip-create', $view->name());
        $this->assertSame($header->wip_id, $view->getData()['header']->wip_id);
        $this->assertSame('REGULAR', $view->getData()['rowItems'][0]['wip_type']);
        $this->assertSame('WIP-001', $view->getData()['rowItems'][0]['wip_code']);
        $this->assertSame(3, $view->getData()['rowItems'][0]['roll']);
        $this->assertSame('30.500', $view->getData()['rowItems'][0]['meter']);
        $this->assertSame('Jadwal lama', $view->getData()['rowItems'][0]['keterangan']);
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
        $newHeader = SchWipHeader::whereDate('schedule_date', '2026-10-14')->firstOrFail();

        $this->assertSame(route('sch-wip.index'), $response->getTargetUrl());
        $this->assertNull(session('success'));
        $this->assertCount(2, session('stockWarning.items'));
        $this->assertSame('wip-261014', $updatedItem->schwip_id);
        $this->assertSame('WIP-001', $updatedItem->wip_code);
        $this->assertSame('QRRFBL24014503.2', $updatedItem->foam_code);
        $this->assertSame('38.000', $updatedItem->actual);
        $this->assertSame('960.000', $updatedItem->meter);
        $this->assertSame('2026-10-13 08:00:00', $updatedItem->start->toDateTimeString());
        $this->assertSame('2026-10-13 09:00:00', $updatedItem->finish->toDateTimeString());
        $this->assertSame('SET-1', $updatedItem->no_setting);
        $this->assertDatabaseMissing('sch_wips', ['id' => $removedItem->id]);
        $this->assertSame(2, $newHeader->items()->count());
        $this->assertDatabaseHas('sch_wips', [
            'schwip_id' => 'wip-261014',
            'wip_code' => 'WIP-001',
            'meter' => '480.000',
            'keterangan' => 'Baris baru',
        ]);
        $this->assertDatabaseMissing('sch_wip_headers', ['wip_id' => 'wip-261013']);
    }

    public function test_edit_schedule_can_append_a_trial_row_without_an_existing_id(): void
    {
        $this->createItemMaster();
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $regularItem = $header->items()->create([
            'wip_code' => 'WIP-001',
            'roll' => 2,
        ]);

        app(SchWipController::class)->updateSchedule(
            Request::create('/sch-wip/schedule/'.$header->wip_id, 'PUT', [
                'schedule_date' => '2026-10-13',
                'items' => [
                    [
                        'id' => $regularItem->id,
                        'wip_type' => 'REGULAR',
                        'wip_code' => 'WIP-001',
                        'roll' => '2',
                    ],
                    [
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

        $this->assertSame(2, $header->items()->count());
        $this->assertDatabaseHas('sch_wips', [
            'schwip_id' => $header->wip_id,
            'wip_type' => 'TRIAL',
            'wip_code' => 'TRIAL',
            'foam_code' => 'TRIAL-FOAM',
            'roll' => null,
            'meter' => '30.000',
        ]);
    }

    public function test_export_contains_schedule_details_and_reuses_wip_id_qr(): void
    {
        $header = SchWipHeader::create(['schedule_date' => '2099-01-01']);
        $header->items()->create([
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
            'meter' => 20.5,
            'actual' => 18,
            'keterangan' => 'Join kain',
        ]);

        $qrPath = storage_path('app/qr/'.$header->wip_id.'.png');
        $tempPath = tempnam(sys_get_temp_dir(), 'sch-wip-export-');
        $stockIndicators = app(SchWipStockAvailabilityService::class)->calculate()['by_item'];

        try {
            $bytes = Excel::raw(
                new SchWipExport(
                    $header->load(['items' => fn ($query) => $query->orderBy('id')]),
                    $stockIndicators,
                ),
                \Maatwebsite\Excel\Excel::XLSX,
            );
            file_put_contents($tempPath, $bytes);

            $spreadsheet = IOFactory::load($tempPath);
            $sheet = $spreadsheet->getActiveSheet();
            $this->assertSame('PT Inoac Polytechno Indonesia', $sheet->getCell('A1')->getValue());
            $this->assertSame('ID Jadwal: wip-990101 | Tipe WIP ditentukan per baris', $sheet->getCell('A2')->getValue());
            $this->assertSame('Tanggal: Kamis, 01 Januari 2099', $sheet->getCell('A3')->getValue());
            $this->assertSame('Tipe', $sheet->getCell('B6')->getValue());
            $this->assertSame('WIP Code', $sheet->getCell('C6')->getValue());
            $this->assertSame('Foam Alt', $sheet->getCell('E6')->getValue());
            $this->assertSame('Status', $sheet->getCell('R6')->getValue());
            $this->assertSame('Stok', $sheet->getCell('S6')->getValue());
            $this->assertSame('Stok Scrim', $sheet->getCell('T6')->getValue());
            $this->assertSame('REGULAR', $sheet->getCell('B7')->getValue());
            $this->assertSame('WIP-EXPORT', $sheet->getCell('C7')->getValue());
            $this->assertSame('Sedang jalan', $sheet->getCell('R7')->getValue());
            $this->assertSame('Belum ada stok', $sheet->getCell('S7')->getValue());
            $this->assertSame('Belum ada stok', $sheet->getCell('T7')->getValue());
            $this->assertSame(20.5, $sheet->getCell('O7')->getValue());
            $this->assertNull($sheet->getCell('P7')->getValue());
            $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
            $this->assertTrue(file_exists($qrPath));
            $this->assertSame('image/png', mime_content_type($qrPath));
            $this->assertCount(1, $sheet->getDrawingCollection());
            $this->assertSame('U1', $sheet->getDrawingCollection()[0]->getCoordinates());
            $this->assertSame(110, $sheet->getDrawingCollection()[0]->getHeight());

            touch($qrPath, time() - 30);
            clearstatcache(true, $qrPath);
            $reusedTimestamp = filemtime($qrPath);
            Excel::raw(
                new SchWipExport($header->fresh()->load('items'), $stockIndicators),
                \Maatwebsite\Excel\Excel::XLSX,
            );
            clearstatcache(true, $qrPath);
            $this->assertSame($reusedTimestamp, filemtime($qrPath));
        } finally {
            if (file_exists($qrPath)) {
                unlink($qrPath);
            }
            if (file_exists($tempPath)) {
                unlink($tempPath);
            }
        }
    }

    public function test_pdf_export_streams_the_selected_schedule_inline(): void
    {
        $this->withoutMiddleware([
            \Illuminate\Auth\Middleware\Authenticate::class,
            \Spatie\Permission\Middleware\PermissionMiddleware::class,
        ]);
        $header = SchWipHeader::create(['schedule_date' => '2026-10-13']);
        $header->items()->create([
            'wip_code' => 'WIP-PDF',
            'foam_code' => 'FOAM-PDF',
            'roll' => 2,
            'meter' => 12.5,
        ]);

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

    public function test_update_edits_wip_plan_moves_schedule_date_and_refreshes_snapshot(): void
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
        $this->assertSame(1, SchWipHeader::count());
        $this->assertSame('2026-10-13', $item->fresh()->header->schedule_date->toDateString());
        $this->assertSame('QRRFBL24014503.2', $item->fresh()->foam_code);
        $this->assertSame('28.500', $item->fresh()->actual);
        $this->assertSame('Aktual kurang karena material terlambat', $item->fresh()->keterangan);
        $this->assertSame('2026-10-12 08:00:00', $item->fresh()->start->toDateTimeString());
        $this->assertSame('SET-1', $item->fresh()->no_setting);
    }

    private function createItemMaster(?string $scrimCode = null): void
    {
        ItemMaster::create([
            'id_barang' => 12345,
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
