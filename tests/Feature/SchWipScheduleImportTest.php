<?php

namespace Tests\Feature;

use App\Models\ItemMaster;
use App\Models\SchWipHeader;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SchWipScheduleImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_form_provides_import_excel_control(): void
    {
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $this->get(route('sch-wip.create'))
            ->assertOk()
            ->assertSee('Import Excel')
            ->assertSee('Unduh Template')
            ->assertSee('schedule-import-file');
    }

    public function test_schedule_wip_import_template_downloads_the_print_layout(): void
    {
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->get(route('sch-wip.import-template'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition', 'attachment; filename=template-schedule-wip.xlsx');

        ob_start();
        $response->baseResponse->sendContent();
        $contents = ob_get_clean();
        $this->assertNotEmpty($contents);

        $temporaryPath = tempnam(sys_get_temp_dir(), 'schedule-wip-template-');
        $this->assertNotFalse($temporaryPath);
        try {
            file_put_contents($temporaryPath, $contents);
            $workbook = IOFactory::load($temporaryPath);
            $sheet = $workbook->getSheetByName('SCHEDULE WIP');
            $this->assertNotNull($sheet);
            $this->assertSame('WIP (FOAM TRICOT / PU FILM)', $sheet->getCell('G4')->getValue());
            $this->assertSame('WIP CODE', $sheet->getCell('E7')->getValue());
            $this->assertSame('ROLL', $sheet->getCell('N8')->getValue());
            $this->assertSame('TOTAL', $sheet->getCell('A49')->getValue());
            $this->assertEmpty($sheet->getCell('E9')->getValue());
            $workbook->disconnectWorksheets();
        } finally {
            unlink($temporaryPath);
        }
    }

    public function test_print_excel_layout_imports_regular_and_trial_rows_as_a_preview(): void
    {
        ItemMaster::query()->create([
            'id_barang' => '50001',
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'foam' => 'ULQ-GR',
            'backing' => 'HT-75',
            'scrim_code' => 'SCRIM-01',
            'scrim_width' => '1500',
            'ft' => '2.0',
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->postJson(route('sch-wip.import'), [
            'file' => $this->scheduleUpload(),
        ])->assertOk();
        $response
            ->assertJsonPath('count', 2)
            ->assertJsonPath('schedule_date', '2026-11-18')
            ->assertJsonPath('shift', 'Shift 2')
            ->assertJsonPath('items.0.wip_type', 'REGULAR')
            ->assertJsonPath('items.0.wip_code', 'WIP-001')
            ->assertJsonPath('items.0.roll', 2)
            ->assertJsonPath('items.0.meter', 480)
            ->assertJsonPath('items.0.qty_foam', '240')
            ->assertJsonPath('items.0.width', '1450')
            ->assertJsonPath('items.0.scrim_code', 'SCRIM-01')
            ->assertJsonPath('items.1.wip_type', 'TRIAL')
            ->assertJsonPath('items.1.foam_code', 'TRIAL-FOAM')
            ->assertJsonPath('items.1.qty_foam', 60)
            ->assertJsonPath('items.1.thickness', 3.1)
            ->assertJsonPath('items.1.roll', 1)
            ->assertJsonPath('items.1.meter', 60)
            ->assertJsonPath('items.1.keterangan', 'Trial import');

        $this->assertSame(0, SchWipHeader::query()->count());
    }

    public function test_production_schedule_layout_imports_the_schedule_sheet_and_ignores_wip_code_master(): void
    {
        ItemMaster::query()->create([
            'id_barang' => '50001',
            'wip_code' => 'WIP-001',
            'foam_code' => 'QRRFBL24014503.2',
            'foam' => 'ULQ-GR',
            'backing' => 'HT-75',
            'scrim_code' => 'SCRIM-01',
            'scrim_width' => '1500',
            'ft' => '2.0',
        ]);
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $response = $this->postJson(route('sch-wip.import'), [
            'file' => $this->productionScheduleUpload(),
        ])->assertOk();
        $response
            ->assertJsonPath('count', 3)
            ->assertJsonPath('schedule_date', '2026-11-24')
            ->assertJsonPath('shift', null)
            ->assertJsonPath('items.0.wip_type', 'REGULAR')
            ->assertJsonPath('items.0.wip_code', 'WIP-001')
            ->assertJsonPath('items.0.roll', 2)
            ->assertJsonPath('items.0.actual', 12.5)
            ->assertJsonPath('items.0.meter', 480)
            ->assertJsonPath('items.0.keterangan', 'Regular note')
            ->assertJsonPath('items.1.wip_type', 'TRIAL')
            ->assertJsonPath('items.1.foam_code', 'TRIAL-FOAM')
            ->assertJsonPath('items.1.qty_foam', 60)
            ->assertJsonPath('items.1.width', 1200)
            ->assertJsonPath('items.1.thickness', 3.1)
            ->assertJsonPath('items.1.scrim_width', 1400)
            ->assertJsonPath('items.1.wip_ft', 1.5)
            ->assertJsonPath('items.1.roll', 1)
            ->assertJsonPath('items.1.meter', 60)
            ->assertJsonPath('items.1.actual', 48)
            ->assertJsonPath('items.1.keterangan', 'Trial import')
            ->assertJsonPath('items.2.wip_type', 'TRIAL')
            ->assertJsonPath('items.2.wip_code', 'TRIAL')
            ->assertJsonPath('items.2.foam_code', 'TRIAL-FOAM')
            ->assertJsonPath('items.2.qty_foam', 180)
            ->assertJsonPath('items.2.roll', 1)
            ->assertJsonPath('items.2.meter', 180);

        $this->assertSame(0, SchWipHeader::query()->count());
    }

    public function test_import_rejects_files_without_the_print_wip_table_headers(): void
    {
        $this->actingAs($this->userWithSchedulePermission());
        URL::forceRootUrl('http://localhost');

        $this->postJson(route('sch-wip.import'), [
            'file' => $this->scheduleUpload(withHeaders: false),
        ])->assertUnprocessable()
            ->assertJsonPath(
                'errors.file.0',
                'Format Excel tidak sesuai. Gunakan Print Excel Schedule WIP (header baris 7–8) atau Schedule Production (header baris 9–10).',
            );
    }

    private function productionScheduleUpload(): UploadedFile
    {
        $workbook = new Spreadsheet;
        $masterSheet = $workbook->getActiveSheet();
        $masterSheet->setTitle('WIP CODE');
        $masterSheet->setCellValue('A1', 'WIP CODE');
        $masterSheet->setCellValue('A2', 'WIP-001');

        $sheet = $workbook->createSheet();
        $sheet->setTitle('24');
        $sheet->setCellValue('A3', 'SCHEDULE PRODUCTION');
        $sheet->setCellValue('A4', 'WIP (FOAM TRICOT / PU FILM)');
        $sheet->setCellValue('C6', 'Tuesday');
        $sheet->setCellValue('C7', 46350);
        $sheet->setCellValue('E9', 'WIP CODE');
        $sheet->setCellValue('P10', 'ROLL');
        $sheet->setCellValue('Q10', 'METER');

        foreach ([
            'E11' => 'WIP-001',
            'F11' => 'QRRFBL24014503.2',
            'G11' => 'ULQ-GR',
            'I11' => 240,
            'J11' => 1450,
            'K11' => '3,2',
            'M11' => 'HT-75',
            'N11' => 1650,
            'O11' => '2,0',
            'P11' => 2,
            'Q11' => 480,
            'R11' => 12.5,
            'S11' => 'Regular note',
            'E12' => 'TRIAL',
            'F12' => 'TRIAL-FOAM',
            'G12' => 'Trial Type',
            'I12' => 60,
            'J12' => 1200,
            'K12' => '3,1',
            'M12' => 'Trial Scrim',
            'N12' => 1400,
            'O12' => '1,5',
            'P12' => 1,
            'Q12' => 60,
            'R12' => 48,
            'S12' => 'Trial import',
            'E13' => '-',
            'F13' => 'TRIAL-FOAM',
            'G13' => 'Trial Type',
            'I13' => 180,
            'J13' => 1620,
            'K13' => '3,4',
            'M13' => 'HT-75',
            'N13' => 1650,
            'O13' => '2,0',
            'P13' => 1,
            'Q13' => 180,
        ] as $cell => $value) {
            $sheet->setCellValue($cell, $value);
        }
        $sheet->setCellValue('Q11', '=P11*I11');
        $sheet->getCell('Q11')->setCalculatedValue(480);

        return $this->xlsxUpload($workbook);
    }

    private function scheduleUpload(bool $withHeaders = true): UploadedFile
    {
        $workbook = new Spreadsheet;
        $sheet = $workbook->getActiveSheet();
        $sheet->setTitle('18-11 SHIFT 2');
        $sheet->setCellValue('G4', 'WIP (FOAM TRICOT / PU FILM)');
        $sheet->setCellValue('A5', 'HARI / TANGGAL : RABU / 18 NOVEMBER 2026');
        $sheet->setCellValue('G5', 'SHIFT 2');
        if ($withHeaders) {
            $sheet->setCellValue('E7', 'WIP CODE');
            $sheet->setCellValue('N8', 'ROLL');
        }
        $this->writeScheduleRow($sheet, 9, [
            null, null, null, null, 'WIP-001', 'OLD-FOAM', 'Old Type',
            240, 1450, '3,2', 'HT-75', '1650', '2,0', 2, 480, null, 'Imported note',
        ]);
        $this->writeScheduleRow($sheet, 10, [
            null, null, null, null, 'TRIAL', 'TRIAL-FOAM', 'Trial Type',
            60, 1200, '3,1', 'Trial Scrim', '1400', '1,5', 1, 60, null, 'Trial import',
        ]);
        $this->assertSame(2, $sheet->getCell('N9')->getValue());
        $this->assertSame(60, $sheet->getCell('H10')->getValue());
        $sheet->setCellValue('A11', 'TOTAL');

        return $this->xlsxUpload($workbook);
    }

    private function xlsxUpload(Spreadsheet $workbook): UploadedFile
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'sch-wip-import-');
        $this->assertNotFalse($temporaryPath);
        try {
            (new Xlsx($workbook))->save($temporaryPath);
            $contents = file_get_contents($temporaryPath);
            $this->assertIsString($contents);
        } finally {
            $workbook->disconnectWorksheets();
            unlink($temporaryPath);
        }

        return UploadedFile::fake()->createWithContent('schedule-wip.xlsx', $contents);
    }

    private function writeScheduleRow(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, int $row, array $values): void
    {
        foreach (range('A', 'Q') as $index => $column) {
            $sheet->setCellValue($column.$row, $values[$index] ?? null);
        }
    }

    private function userWithSchedulePermission(): User
    {
        $user = User::factory()->create(['username' => 'wip-import-test']);
        $user->givePermissionTo(Permission::findOrCreate('sch-wip.create', 'web'));

        return $user;
    }
}
