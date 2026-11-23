<?php

namespace Tests\Feature;

use App\Models\ItemMaster;
use App\Models\SchProdHeader;
use App\Models\User;
use App\Services\SchProdTimeCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use PhpOffice\PhpSpreadsheet\IOFactory;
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

    private function scheduleUpload(array $cells): UploadedFile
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

    private function userWithSchedulePermission(): User
    {
        $user = User::factory()->create(['username' => 'schedule-import-user']);
        $user->givePermissionTo(Permission::findOrCreate('sch-prod.create', 'web'));

        return $user;
    }
}
