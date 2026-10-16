<?php

namespace Tests\Feature;

use App\Exports\SchWipExport;
use App\Http\Controllers\SchWipController;
use App\Models\ItemMaster;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->unsignedBigInteger('id_barang')->primary();
            $table->string('wip_code')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('foam')->nullable();
            $table->string('backing')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('ft')->nullable();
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
            $table->decimal('actual', 12, 3)->nullable();
            $table->text('keterangan')->nullable();
            $table->string('foam_code')->nullable();
            $table->string('type_foam')->nullable();
            $table->string('qty_foam')->nullable();
            $table->string('width')->nullable();
            $table->string('thickness')->nullable();
            $table->string('scrim')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('wip_ft')->nullable();
            $table->timestamps();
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
            'type_foam' => 'Master Foam Type',
            'qty_foam' => '240',
            'width' => '1450',
            'thickness' => '3.2',
            'scrim' => 'Scrim',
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
            'type_foam' => 'ULG1-GR',
            'qty_foam' => '240',
            'width' => '1450',
            'thickness' => '2.8',
            'scrim' => null,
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
        $this->assertSame(['wip_code', 'foam_code', 'foam'], array_keys($items[0]));
        $this->assertSame(' wip-001 ', $items[0]['wip_code']);
        $this->assertSame('LATEST-FOAM', $items[0]['foam_code']);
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
        $this->assertSame('Jadwal WIP berhasil disimpan.', session('success'));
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
                ['wip_type' => 'TRIAL', 'wip_code' => 'ignored', 'foam_code' => ' trial-a ', 'type_foam' => 'Trial', 'roll' => '2'],
                ['wip_type' => 'TRIAL', 'wip_code' => 'anything', 'foam_code' => 'TRIAL-B', 'type_foam' => 'Trial', 'roll' => '1'],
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
                    ]],
                ]),
                $header,
            );
            $this->fail('Changing foam code after a scan should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Baris 1: Foam Code tidak dapat diubah karena baris ini sudah memiliki scan Join Foam.',
                $exception->errors()['items.0.foam_code'][0],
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
        $this->assertSame('Jadwal WIP wip-261013 berhasil diperbarui.', session('success'));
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
                        'roll' => '3',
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
            'roll' => 3,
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
            'scrim_width' => '1500',
            'wip_ft' => 'FT-01',
            'roll' => 2,
            'meter' => 20.5,
            'actual' => 18,
            'keterangan' => 'Join kain',
        ]);

        $qrPath = storage_path('app/qr/'.$header->wip_id.'.png');
        $tempPath = tempnam(sys_get_temp_dir(), 'sch-wip-export-');

        try {
            $bytes = Excel::raw(
                new SchWipExport($header->load(['items' => fn ($query) => $query->orderBy('id')])),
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
            $this->assertSame('REGULAR', $sheet->getCell('B7')->getValue());
            $this->assertSame('WIP-EXPORT', $sheet->getCell('C7')->getValue());
            $this->assertNull($sheet->getCell('N7')->getValue());
            $this->assertSame(PageSetup::ORIENTATION_LANDSCAPE, $sheet->getPageSetup()->getOrientation());
            $this->assertTrue(file_exists($qrPath));
            $this->assertSame('image/png', mime_content_type($qrPath));
            $this->assertCount(1, $sheet->getDrawingCollection());
            $this->assertSame('O1', $sheet->getDrawingCollection()[0]->getCoordinates());
            $this->assertSame(110, $sheet->getDrawingCollection()[0]->getHeight());

            touch($qrPath, time() - 30);
            clearstatcache(true, $qrPath);
            $reusedTimestamp = filemtime($qrPath);
            Excel::raw(
                new SchWipExport($header->fresh()->load('items')),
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
        $this->assertSame('Jadwal WIP berhasil diperbarui.', session('success'));
        $this->assertSame(1, SchWipHeader::count());
        $this->assertSame('2026-10-13', $item->fresh()->header->schedule_date->toDateString());
        $this->assertSame('QRRFBL24014503.2', $item->fresh()->foam_code);
        $this->assertSame('28.500', $item->fresh()->actual);
        $this->assertSame('Aktual kurang karena material terlambat', $item->fresh()->keterangan);
        $this->assertSame('2026-10-12 08:00:00', $item->fresh()->start->toDateTimeString());
        $this->assertSame('SET-1', $item->fresh()->no_setting);
    }

    private function createItemMaster(): void
    {
        ItemMaster::create([
            'id_barang' => 12345,
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'foam' => 'Master Foam Type',
            'backing' => 'Scrim',
            'scrim_width' => '1500',
            'ft' => 'FT-01',
        ]);
    }
}
