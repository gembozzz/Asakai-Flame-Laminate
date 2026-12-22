<?php

namespace Tests\Feature;

use App\Models\ItemMaster;
use App\Models\SchProdHeader;
use App\Models\User;
use App\Services\SchProdScheduleService;
use App\Services\SchProdTimeCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SchProdScheduleImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_form_displays_template_download_and_import_controls(): void
    {
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $this->get(route('sch-prod.create'))
            ->assertOk()
            ->assertSee('Import Excel')
            ->assertSee('Unduh Template')
            ->assertSee('data-import-url=');

        $form = file_get_contents(resource_path('views/sch-prod/form.blade.php'));
        $this->assertIsString($form);
        $this->assertStringContainsString("payload.append('source_prod_id', form.dataset.sourceProdId);", $form);
        $this->assertStringContainsString('reanchorUrgentPositionToRowOrder(row)', $form);

        $layout = file_get_contents(resource_path('views/layouts/app.blade.php'));
        $this->assertIsString($layout);
        $this->assertStringContainsString('Mode 1 Shift Aktif', $layout);
        $this->assertStringContainsString('Mode 2 Shift Aktif', $layout);
    }

    public function test_schedule_import_template_downloads_an_excel_file(): void
    {
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->get(route('sch-prod.import-template'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition', 'attachment; filename=template-schedule-produksi.xlsx');

        ob_start();
        $response->baseResponse->sendContent();
        $contents = ob_get_clean();
        $this->assertNotEmpty($contents);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'schedule-template-');
        $this->assertNotFalse($temporaryPath);
        try {
            file_put_contents($temporaryPath, $contents);
            $workbook = IOFactory::load($temporaryPath);
            $sheet = $workbook->getSheetByName('SCHEDULE');
            $this->assertNotNull($sheet);
            $this->assertSame('NO', $sheet->getCell('A5')->getValue());
            $this->assertNull($sheet->getCell('D7')->getValue());
            $this->assertSame('HARI / TANGGAL :', $sheet->getCell('A4')->getValue());
            $dataSheet = $workbook->getSheetByName('DATA');
            $this->assertNotNull($dataSheet);
            $this->assertSame('No.', $dataSheet->getCell('A1')->getValue());
            $this->assertSame('Schedule Date', $dataSheet->getCell('AD1')->getValue());
            $workbook->disconnectWorksheets();
        } finally {
            unlink($temporaryPath);
        }
    }

    public function test_schedule_file_import_returns_preview_rows_without_saving_a_schedule(): void
    {
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-001',
            'customer' => 'Sample Customer',
            'model' => 'Sample Model',
            'fabric' => 'Sample Fabric',
            'id_setting' => 'SET-01',
            'qty_roll' => 80,
            'speed' => 10,
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->postJson(route('sch-prod.import'), [
            'file' => $this->scheduleUpload([
                'D' => 'ITEM-001',
                'E' => 'SET-01',
                'F' => 'Sample Customer',
                'G' => 'Sample Fabric',
                'M' => 120,
                'N' => 2,
            ]),
        ]);
        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.id_barang', 'ITEM-001')
            ->assertJsonPath('items.0.customer', 'Sample Customer')
            ->assertJsonPath('items.0.no_setting', 'SET-01')
            ->assertJsonPath('items.0.meter', 120)
            ->assertJsonPath('items.0.roll', 2)
            ->assertJsonPath('items.0.process_minutes', 12)
            ->assertJsonPath('items.0.preparation_menit', 3);

        $schedule = app(SchProdTimeCalculator::class)->calculate($response->json('items'), '2026-11-23');
        $this->assertSame('07:30', $schedule['products'][0]['start_time']);
        $this->assertSame('07:45', $schedule['products'][0]['finish_time']);

        $this->assertSame(0, SchProdHeader::query()->count());
    }

    public function test_schedule_import_calculates_meter_from_roll_and_qty_per_roll(): void
    {
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-ROLL-METER',
            'id_setting' => 'SET-ROLL-METER',
            'qty_roll' => 30,
            'speed' => 10,
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->postJson(route('sch-prod.import'), [
            'schedule_mode' => 'one-shift',
            'shift' => 'Shift 1',
            'file' => $this->scheduleUpload([
                'B' => '07:30',
                'C' => '07:42',
                'D' => 'ITEM-ROLL-METER',
                'E' => 'SET-ROLL-METER',
                'M' => null,
                'N' => 4,
            ]),
        ]);

        $response->assertOk()
            ->assertJsonPath('items.0.roll', 4)
            ->assertJsonPath('items.0.qty_roll', 30)
            ->assertJsonPath('items.0.meter', 120);

        $schedule = app(SchProdTimeCalculator::class)->calculate(
            $response->json('items'),
            '2026-11-23',
            'Shift 1',
            '16:00',
            '24:00',
            'one-shift',
        );
        $this->assertSame('07:30', $schedule['products'][0]['start_time']);
        $this->assertSame('07:42', $schedule['products'][0]['finish_time']);
    }

    public function test_schedule_import_reads_preparation_from_excel_start_and_finish(): void
    {
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-PREP',
            'id_setting' => 'SET-PREP',
            'qty_roll' => 80,
            'speed' => 30,
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->postJson(route('sch-prod.import'), [
            'schedule_mode' => 'one-shift',
            'shift' => 'Shift 1',
            'schedule_date' => '2026-11-23',
            'file' => $this->scheduleUpload([
                'B' => '07:30',
                'C' => '07:51',
                'D' => 'ITEM-PREP',
                'E' => 'SET-PREP',
                'M' => 330,
                'N' => 11,
            ]),
        ]);

        $response->assertOk()
            ->assertJsonPath('items.0.start_time', null)
            ->assertJsonPath('items.0.finish_time', null)
            ->assertJsonPath('items.0.process_minutes', 11)
            ->assertJsonPath('items.0.preparation_menit', 10);
    }

    public function test_one_shift_import_discards_saved_regular_start_finish_and_duration(): void
    {
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-ONE-SHIFT',
            'id_setting' => 'SET-ONE',
            'qty_roll' => 80,
            'speed' => 10,
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->postJson(route('sch-prod.import'), [
            'schedule_date' => '2026-11-23',
            'schedule_mode' => 'one-shift',
            'shift' => 'Shift 1',
            'file' => $this->scheduleUpload([
                'B' => '16:25',
                'C' => '16:46',
                'D' => 'ITEM-ONE-SHIFT',
                'E' => 'SET-ONE',
                'M' => 120,
                'N' => 2,
            ]),
        ]);

        $response->assertOk()
            ->assertJsonPath('items.0.start_time', null)
            ->assertJsonPath('items.0.finish_time', null)
            ->assertJsonPath('items.0.process_minutes', 12)
            ->assertJsonPath('items.0.preparation_menit', 9);

        $schedule = app(SchProdTimeCalculator::class)->calculate(
            $response->json('items'),
            '2026-11-23',
            'Shift 1',
            '16:00',
            '24:00',
            'one-shift',
        );
        $this->assertSame('07:30', $schedule['products'][0]['start_time']);
    }

    public function test_revision_import_preserves_product_identity_and_allows_roll_reduction_to_scanned_count(): void
    {
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-REV',
            'id_setting' => 'SET-REV',
            'customer' => 'Sample Customer',
            'qty_roll' => 80,
            'speed' => 10,
        ]);
        $user = $this->userWithSchedulePermission();
        $user->givePermissionTo(Permission::findOrCreate('sch-prod.edit', 'web'));
        $this->actingAs($user);
        URL::forceRootUrl('http://localhost');

        $header = app(SchProdScheduleService::class)->create([
            'schedule_date' => '2026-11-24',
            'shift' => 'Shift 1',
            'items' => [[
                'production_type' => 'regular',
                'id_barang' => 'ITEM-REV',
                'no_setting' => 'SET-REV',
                'customer' => 'Sample Customer',
                'meter' => 120,
                'roll' => 3,
                'qty_roll' => 80,
                'speed' => 10,
                'preparation_menit' => 0,
                'process_minutes' => 12,
            ]],
        ], $user->id);
        $product = $header->products->firstOrFail();

        DB::table('join_fabric_scans')->insert([
            [
                'sch_prod_id' => $product->id,
                'product_uid' => $product->product_uid,
                'id_barang' => $product->id_barang,
                'lot_fabric' => 'LOT-1',
                'qty_fabric' => 40,
                'barcode' => 'BARCODE-1',
                'slot_no' => 1,
                'scanned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'sch_prod_id' => $product->id,
                'product_uid' => $product->product_uid,
                'id_barang' => $product->id_barang,
                'lot_fabric' => 'LOT-2',
                'qty_fabric' => 40,
                'barcode' => 'BARCODE-2',
                'slot_no' => 2,
                'scanned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $response = $this->postJson(route('sch-prod.import'), [
            'schedule_date' => '2026-11-24',
            'source_prod_id' => $header->prod_id,
            'file' => $this->scheduleUpload([
                'D' => 'ITEM-REV',
                'E' => 'SET-REV',
                'F' => 'Sample Customer',
                'M' => 120,
                'N' => 2,
            ]),
        ])->assertOk()
            ->assertJsonPath('items.0.product_uid', $product->product_uid)
            ->assertJsonPath('items.0.has_history', true)
            ->assertJsonPath('items.0.used_roll', 2);

        $importedItem = $response->json('items.0');
        $importedItem['total_meter'] = $importedItem['meter'];
        $importedItem['total_roll'] = $importedItem['roll'];
        $importedItem['preparation_segments'] = [$importedItem['preparation_menit']];

        $revision = app(SchProdScheduleService::class)->revise($header, [
            'schedule_date' => '2026-11-24',
            'shift' => 'Shift 1',
            'base_revision' => $header->revisi,
            'base_schedule_version' => $header->schedule_version,
            'items' => [$importedItem],
        ], $user->id, allowUrgent: true);

        $revisedProduct = $revision->products->firstOrFail();
        $this->assertSame($product->product_uid, $revisedProduct->product_uid);
        $this->assertSame(2, (int) $revisedProduct->roll);
        $this->assertSame(2, DB::table('join_fabric_scans')->where('product_uid', $product->product_uid)->count());
    }

    public function test_carryover_preview_uses_remaining_production_and_saves_source_link(): void
    {
        foreach ([
            ['ITEM-YESTERDAY', 'SET-Y', 30],
            ['ITEM-TODAY', 'SET-T', 20],
        ] as [$id, $setting, $qtyRoll]) {
            ItemMaster::query()->create([
                'id_barang' => $id,
                'id_setting' => $setting,
                'customer' => 'Carryover Customer',
                'qty_roll' => $qtyRoll,
                'speed' => 10,
            ]);
        }
        $user = $this->userWithSchedulePermission();
        $user->givePermissionTo(Permission::findOrCreate('sch-prod.edit', 'web'));
        $this->actingAs($user);
        URL::forceRootUrl('http://localhost');

        $service = app(SchProdScheduleService::class);
        $yesterday = $service->create([
            'schedule_date' => '2026-11-23',
            'shift' => 'Shift 1',
            'items' => [[
                'production_type' => 'regular',
                'id_barang' => 'ITEM-YESTERDAY',
                'no_setting' => 'SET-Y',
                'customer' => 'Carryover Customer',
                'meter' => 120,
                'roll' => 4,
                'qty_roll' => 30,
                'speed' => 10,
                'preparation_menit' => 0,
            ]],
        ], $user->id);
        $sourceProduct = $yesterday->products->firstOrFail();
        $today = $service->create([
            'schedule_date' => '2026-11-24',
            'shift' => 'Shift 1',
            'items' => [[
                'production_type' => 'regular',
                'id_barang' => 'ITEM-TODAY',
                'no_setting' => 'SET-T',
                'customer' => 'Carryover Customer',
                'meter' => 40,
                'roll' => 2,
                'qty_roll' => 20,
                'speed' => 10,
                'preparation_menit' => 0,
            ]],
        ], $user->id);
        $todayProduct = $today->products->firstOrFail();
        $this->get(route('sch-prod.edit', $todayProduct->id))
            ->assertOk()
            ->assertSee('Ambil Sisa Kemarin')
            ->assertSee(route('sch-prod.carryover-preview'));

        DB::table('join_fabric_scans')->insert([
            [
                'sch_prod_id' => $sourceProduct->id,
                'product_uid' => $sourceProduct->product_uid,
                'id_barang' => $sourceProduct->id_barang,
                'lot_fabric' => 'Y-LOT-1',
                'qty_fabric' => 30,
                'barcode' => 'Y-BARCODE-1',
                'slot_no' => 1,
                'scanned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'sch_prod_id' => $sourceProduct->id,
                'product_uid' => $sourceProduct->product_uid,
                'id_barang' => $sourceProduct->id_barang,
                'lot_fabric' => 'Y-LOT-2',
                'qty_fabric' => 30,
                'barcode' => 'Y-BARCODE-2',
                'slot_no' => 2,
                'scanned_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $previewResponse = $this->postJson(route('sch-prod.carryover-preview'), [
            'source_prod_id' => $today->prod_id,
        ])->assertOk()
            ->assertJsonPath('source_schedule.prod_id', $yesterday->prod_id)
            ->assertJsonPath('items.0.id_barang', 'ITEM-YESTERDAY')
            ->assertJsonPath('items.0.roll', 2)
            ->assertJsonPath('items.0.meter', 60)
            ->assertJsonPath('items.0.carryover_source_product_uid', $sourceProduct->product_uid);

        $carryoverItem = $previewResponse->json('items.0');
        $carryoverItem['total_meter'] = $carryoverItem['meter'];
        $carryoverItem['total_roll'] = $carryoverItem['roll'];
        $carryoverItem['preparation_segments'] = [0];
        $todayItem = [
            'production_type' => 'regular',
            'product_uid' => $todayProduct->product_uid,
            'source_product_uid' => $todayProduct->source_product_uid,
            'product_group' => (string) $todayProduct->id,
            'id_barang' => $todayProduct->id_barang,
            'no_setting' => $todayProduct->no_setting,
            'customer' => $todayProduct->customer,
            'qty_roll' => $todayProduct->qty_roll,
            'speed' => $todayProduct->speed,
            'meter' => $todayProduct->meter,
            'total_meter' => $todayProduct->meter,
            'roll' => $todayProduct->roll,
            'total_roll' => $todayProduct->roll,
            'preparation_menit' => 0,
            'preparation_segments' => [0],
        ];

        DB::table('join_fabric_scans')->insert([
            'sch_prod_id' => $sourceProduct->id,
            'product_uid' => $sourceProduct->product_uid,
            'id_barang' => $sourceProduct->id_barang,
            'lot_fabric' => 'Y-LOT-3',
            'qty_fabric' => 30,
            'barcode' => 'Y-BARCODE-3',
            'slot_no' => 3,
            'scanned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        try {
            $service->revise($today, [
                'schedule_date' => '2026-11-24',
                'shift' => 'Shift 1',
                'base_revision' => $today->revisi,
                'base_schedule_version' => $today->schedule_version,
                'items' => [$carryoverItem, $todayItem],
            ], $user->id, allowUrgent: true);
            $this->fail('A carryover preview with newer production scans must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items.0.carryover_source_product_uid', $exception->errors());
        }

        $refreshedPreview = $this->postJson(route('sch-prod.carryover-preview'), [
            'source_prod_id' => $today->prod_id,
        ])->assertOk()
            ->assertJsonPath('items.0.roll', 1)
            ->assertJsonPath('items.0.meter', 30);
        $carryoverItem = $refreshedPreview->json('items.0');
        $carryoverItem['total_meter'] = $carryoverItem['meter'];
        $carryoverItem['total_roll'] = $carryoverItem['roll'];
        $carryoverItem['preparation_segments'] = [0];

        $revision = $service->revise($today, [
            'schedule_date' => '2026-11-24',
            'shift' => 'Shift 1',
            'base_revision' => $today->revisi,
            'base_schedule_version' => $today->schedule_version,
            'items' => [$carryoverItem, $todayItem],
        ], $user->id, allowUrgent: true);

        $savedCarryover = $revision->products()
            ->where('carryover_source_product_uid', $sourceProduct->product_uid)
            ->firstOrFail();
        $this->postJson(route('sch-prod.carryover-preview'), [
            'source_prod_id' => $revision->prod_id,
        ])->assertOk()->assertJsonCount(0, 'items');
        $this->assertSame(1, (int) $savedCarryover->roll);
        $this->assertLessThan(
            (int) $revision->products()->where('product_uid', $todayProduct->product_uid)->value('no_urut'),
            (int) $savedCarryover->no_urut,
        );
        $this->assertNotSame($sourceProduct->product_uid, $savedCarryover->product_uid);
        $this->assertSame(
            3,
            DB::table('join_fabric_scans')->where('product_uid', $sourceProduct->product_uid)->count(),
        );
        $this->assertSame(
            0,
            DB::table('join_fabric_scans')->where('product_uid', $savedCarryover->product_uid)->count(),
        );
    }

    public function test_production_schedule_layout_can_be_imported_from_a_date_named_sheet(): void
    {
        ItemMaster::query()->create([
            'id_barang' => '674',
            'id_setting' => '135',
            'customer' => 'Sample Customer',
            'qty_roll' => 80,
            'speed' => 35,
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->postJson(route('sch-prod.import'), [
            'schedule_date' => '2026-11-24',
            'file' => $this->productionScheduleUpload([
                74 => ['O' => 219, 'R' => 368.5, 'S' => 575, 'T' => 2.48333333333333],
                75 => ['O' => 'Roll', 'R' => 'M', 'S' => 'M', 'T' => 'M', 'U' => 'H'],
            ]),
        ]);

        $response->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.id_barang', '674')
            ->assertJsonPath('items.0.no_setting', '135')
            ->assertJsonPath('items.0.customer', 'LINE TO LINE')
            ->assertJsonPath('items.0.fabric', 'TIARA IP86')
            ->assertJsonPath('items.0.start_time', '07:30')
            ->assertJsonPath('items.0.speed', 35)
            ->assertJsonPath('items.0.meter', 330)
            ->assertJsonPath('items.0.roll', 11)
            ->assertJsonPath('items.0.remark', 'SAMPLE REMARK')
            ->assertJsonPath('items.0.process_minutes', 10)
            ->assertJsonPath('items.0.preparation_menit', 11);

        $this->assertSame(0, SchProdHeader::query()->count());
    }

    public function test_schedule_import_excludes_break_time_when_calculating_preparation(): void
    {
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-002',
            'id_setting' => 'SET-02',
            'qty_roll' => 80,
            'speed' => 10,
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->postJson(route('sch-prod.import'), [
            'schedule_date' => '2026-11-23',
            'file' => $this->scheduleUpload([
                'B' => '10:20',
                'C' => '10:50',
                'D' => 'ITEM-002',
                'M' => 120,
                'N' => 2,
            ]),
        ]);
        $response->assertOk()
            ->assertJsonPath('items.0.process_minutes', 12)
            ->assertJsonPath('items.0.preparation_menit', 3);
    }

    public function test_schedule_file_import_reports_unknown_item_master_with_row_number(): void
    {
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $this->postJson(route('sch-prod.import'), [
            'file' => $this->scheduleUpload([
                'D' => 'NOT-FOUND',
                'M' => 120,
                'N' => 2,
            ]),
        ])->assertUnprocessable()
            ->assertJsonPath('errors.0', 'Baris 7: Item Master NOT-FOUND tidak ditemukan.');

        $this->assertSame(0, SchProdHeader::query()->count());
    }

    public function test_schedule_import_skips_totals_signatures_and_qr_footer_rows(): void
    {
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-FOOTER',
            'id_setting' => 'SET-FOOTER',
            'customer' => 'Footer Test Customer',
            'qty_roll' => 80,
            'speed' => 10,
        ]);
        ItemMaster::query()->create([
            'id_barang' => 'ITEM-LAST-ROW',
            'id_setting' => 'SET-LAST',
            'customer' => 'Last Schedule Row',
            'qty_roll' => 80,
            'speed' => 10,
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $this->postJson(route('sch-prod.import'), [
            'file' => $this->scheduleUpload([
                'D' => 'ITEM-FOOTER',
                'E' => 'SET-FOOTER',
                'F' => 'Footer Test Customer',
                'M' => 120,
                'N' => 2,
            ], [
                74 => ['A' => 'PRODUCTION', 'B' => 'PPIC', 'M' => 219, 'N' => 13],
                75 => ['A' => 'APPROVED', 'B' => 'CHECKED', 'C' => 'PREPARED', 'M' => 'Roll', 'N' => 'H'],
                76 => ['M' => 'JOIN WIP', 'N' => 'JOIN FABRIC'],
                77 => ['M' => 219, 'N' => 13],
                78 => ['A' => 'APPROVED', 'B' => 'CHECKED'],
                73 => [
                    'B' => '15:00',
                    'C' => '15:15',
                    'D' => 'ITEM-LAST-ROW',
                    'E' => 'SET-LAST',
                    'F' => 'Last Schedule Row',
                    'M' => 30,
                    'N' => 1,
                ],
            ]),
        ])->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('items.0.id_barang', 'ITEM-FOOTER')
            ->assertJsonPath('items.1.id_barang', 'ITEM-LAST-ROW');
    }

    public function test_trial_rows_can_be_imported_without_an_item_master_id(): void
    {
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $this->postJson(route('sch-prod.import'), [
            'file' => $this->scheduleUpload([
                'D' => 'TRIAL',
                'E' => 'TRIAL',
                'F' => 'Trial Customer',
                'M' => 25,
                'N' => 1,
            ]),
        ])->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.production_type', 'trial')
            ->assertJsonPath('items.0.id_barang', 'TRIAL')
            ->assertJsonPath('items.0.customer', 'Trial Customer');
    }

    private function scheduleUpload(array $cells, array $additionalRows = []): UploadedFile
    {
        $workbook = IOFactory::load(storage_path('app/templates/schedule-production.xlsx'));
        $sheet = $workbook->getSheetByName('SCHEDULE');

        foreach (range(7, 48) as $rowNumber) {
            foreach (range('A', 'P') as $column) {
                $sheet->setCellValue($column.$rowNumber, null);
            }
        }

        $sheet->setCellValue('A7', 1);
        $sheet->setCellValue('B7', '07:30');
        $sheet->setCellValue('C7', '07:45');
        foreach ($cells as $column => $value) {
            $sheet->setCellValue($column.'7', $value);
        }
        foreach ($additionalRows as $rowNumber => $rowCells) {
            foreach ($rowCells as $column => $value) {
                $sheet->setCellValue($column.$rowNumber, $value);
            }
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'schedule-import-');
        $this->assertNotFalse($temporaryPath);

        try {
            (new Xlsx($workbook))->save($temporaryPath);
            $contents = file_get_contents($temporaryPath);
            $this->assertIsString($contents);
        } finally {
            $workbook->disconnectWorksheets();
            unlink($temporaryPath);
        }

        return UploadedFile::fake()->createWithContent('schedule.xlsx', $contents);
    }

    private function productionScheduleUpload(array $additionalRows = []): UploadedFile
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('24');
        foreach ([
            'B6' => 'NO',
            'C6' => 'PRODUCTION',
            'E6' => 'NO.ID',
            'F6' => 'NO. SETTING',
            'G6' => 'CUSTOMER',
            'H6' => 'FABRIC',
            'I6' => 'COLOR',
            'J6' => 'FT',
            'K6' => 'FOAM',
            'L6' => 'SIZE FOAM',
            'M6' => 'TRICOT',
            'N6' => 'SCHEDULE',
            'P6' => 'SPEED',
            'Q6' => 'TIME (MINUTE)',
            'V6' => 'REMARK',
            'C7' => 'START',
            'D7' => 'FINISH',
            'N7' => 'M',
            'O7' => 'ROLL',
            'P7' => '(MTR/MNT)',
            'Q7' => 'PROS.',
            'C9' => '07:00',
            'D9' => '07:15',
            'O9' => '=IFERROR(1/0," ")',
            'P9' => '=IFERROR(1/0," ")',
            'B11' => 1,
            'C11' => '07:30',
            'D11' => '07:51',
            'E11' => 674,
            'F11' => 135,
            'G11' => 'LINE TO LINE',
            'H11' => 'TIARA IP86',
            'I11' => 'BLUE BLACK',
            'J11' => 2,
            'K11' => 'ULQ GR',
            'L11' => '180000X1530X03.4 MM',
            'N11' => '=300+30',
            'O11' => '=ROUNDUP(N11/30,0)',
            'P11' => '=35',
            'Q11' => 10,
            'V11' => 'SAMPLE REMARK',
            'N20' => 8443,
            'O20' => 251,
            'N21' => 'Meter',
            'O21' => 'Roll',
        ] as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }
        foreach ($additionalRows as $rowNumber => $rowCells) {
            foreach ($rowCells as $column => $value) {
                $sheet->setCellValue($column.$rowNumber, $value);
            }
        }
        $sheet->mergeCells('N6:O6');

        $temporaryPath = tempnam(sys_get_temp_dir(), 'production-schedule-import-');
        $this->assertNotFalse($temporaryPath);

        try {
            (new Xlsx($workbook))->save($temporaryPath);
            $contents = file_get_contents($temporaryPath);
            $this->assertIsString($contents);
        } finally {
            $workbook->disconnectWorksheets();
            unlink($temporaryPath);
        }

        return UploadedFile::fake()->createWithContent('production-schedule.xlsx', $contents);
    }

    private function userWithSchedulePermission(): User
    {
        $user = User::factory()->create(['username' => 'schedule-import-user']);
        $user->givePermissionTo(Permission::findOrCreate('sch-prod.create', 'web'));

        return $user;
    }
}
