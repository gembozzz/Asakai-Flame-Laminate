<?php

namespace Tests\Feature;

use App\Exports\SchProdExport;
use App\Http\Controllers\SchProdController;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Services\SchProdPrintFormatter;
use App\Support\PdfReport;
use App\Support\ScheduleCode;
use App\Support\ScheduleQrCode;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SchProdPrintExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('item_masters', function (Blueprint $table): void {
            $table->string('id_barang')->primary();
            $table->string('foam')->nullable();
            $table->string('foam_code')->nullable();
            $table->double('foam_width')->nullable();
            $table->string('backing')->nullable();
            $table->string('scrim_code')->nullable();
            $table->string('scrim_width')->nullable();
            $table->string('tricot_label')->nullable();
            $table->timestamps();
        });
        Schema::create('warehouse_foams', function (Blueprint $table): void {
            $table->id();
            $table->string('foam_code');
            $table->string('size_foam')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('warehouse_foams');
        Schema::dropIfExists('item_masters');

        parent::tearDown();
    }

    public function test_size_foam_uses_warehouse_code_and_item_master_fallbacks(): void
    {
        $formatter = new SchProdPrintFormatter;

        DB::table('warehouse_foams')->insert([
            [
                'foam_code' => 'FROM-WAREHOUSE',
                'size_foam' => '240X1450X3.1',
                'received_at' => '2026-11-12 08:00:00',
                'created_at' => '2026-11-12 08:00:00',
                'updated_at' => '2026-11-12 08:00:00',
            ],
            [
                'foam_code' => 'FROM-WAREHOUSE',
                'size_foam' => '250X1500X4.1',
                'received_at' => '2026-11-13 08:00:00',
                'created_at' => '2026-11-13 08:00:00',
                'updated_at' => '2026-11-13 08:00:00',
            ],
        ]);

        $this->assertSame(
            '250000X1500X04.1 MM',
            $formatter->sizeFoam('250X1500X4.1', null, null),
        );
        $this->assertSame(
            '180000X1530X04.1 MM',
            $formatter->sizeFoam('180X1530X4.1', null, null),
        );
        $this->assertSame(
            '180000X1530X04.1 MM',
            $formatter->sizeFoam('180000X1530X4.1 MM', null, null),
        );
        $this->assertSame(
            '120000X1620X06.0 MM',
            $formatter->sizeFoam('120000X1620X6.0 MM', null, null),
        );
        $this->assertSame('120000X1620X06.0 MM', $formatter->sizeFoam('120X1620X6.0', null, null));
        $this->assertSame('240000X1450X03.1 MM', $formatter->sizeFoam(null, 'GRULGHGR24014503.1', null));
        $this->assertSame('120000X1620X06.0 MM', $formatter->sizeFoam(null, 'GRULGHGR120162006.0', null));
        $this->assertSame('240000X1450X02.8 MM', $formatter->sizeFoam(null, 'GRULGHGR24014502.8', null));
        $this->assertSame('240000X1450X04.1 MM', $formatter->sizeFoam(null, 'GRULGHGR24014504.1', null));
        $this->assertSame('240000X1450X06.1 MM', $formatter->sizeFoam(null, 'GRULGHGR24014506.1', null));
        $this->assertSame('240000X1450X03.6 MM', $formatter->sizeFoam(null, 'GRULGHGR24014503.6', null));
        $this->assertSame('1450 MM', $formatter->sizeFoam(null, 'UNPARSEABLE', 1450));
        $this->assertSame('', $formatter->sizeFoam(null, 'UNPARSEABLE', null));
    }

    public function test_item_master_material_displays_match_schedule_format_without_changing_saved_values(): void
    {
        DB::table('item_masters')->insert([
            'id_barang' => 'FORMATTED-ITEM',
            'foam_code' => 'GRULGHGR24014503.1',
            'foam_width' => 1450,
            'backing' => 'HT-75',
            'scrim_width' => '1750',
            'tricot_label' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('warehouse_foams')->insert([
            'foam_code' => 'GRULGHGR24014503.1',
            'size_foam' => '180X1620X3.4',
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $item = app(SchProdController::class)->itemMaster('FORMATTED-ITEM')->getData(true);

        $this->assertEquals(1450, $item['size_foam']);
        $this->assertSame('180000X1620X03.4 MM', $item['size_foam_display']);
        $this->assertSame('HT-75', $item['tricot']);
        $this->assertSame('TRICOT HT-75 60" WIDTH 175', $item['tricot_display']);
    }

    public function test_schedule_formatter_removes_trailing_empty_rows(): void
    {
        $product = $this->product(['id_barang' => 'LAST-ITEM']);
        $header = $this->header([$product], [
            $product,
            $this->breakRow(' ', ' ', ' '),
        ]);

        $schedule = app(SchProdPrintFormatter::class)->prepare(collect([$header]))->first();

        $this->assertCount(1, $schedule['rows']);
        $this->assertSame(1, $schedule['rows'][0]['no']);
    }

    public function test_missing_setting_number_is_blank_in_schedule_print(): void
    {
        $withoutSetting = $this->product([
            'id_barang' => 'NO-SETTING',
            'no_setting' => null,
        ]);
        $blankSetting = $this->product([
            'id_barang' => 'BLANK-SETTING',
            'no_setting' => ' ',
        ]);
        $trial = $this->product([
            'id_barang' => 'TRIAL-SETTING',
            'production_type' => 'trial',
            'no_setting' => null,
        ]);
        $schedule = app(SchProdPrintFormatter::class)->prepare(collect([
            $this->header(
                [$withoutSetting, $blankSetting, $trial],
                [$withoutSetting, $blankSetting, $trial],
            ),
        ]))->first();

        $this->assertSame('', $schedule['rows'][0]['setting']);
        $this->assertSame('', $schedule['rows'][1]['setting']);
        $this->assertSame('TRIAL', $schedule['rows'][2]['setting']);

        $html = view('pdf.reports.sch-prod', [
            'schedule' => $schedule,
            'qrCode' => null,
            'schedulePrint' => true,
            'title' => 'Schedule Production',
        ])->render();

        $this->assertSame(0, substr_count($html, '>-</td>'));
    }

    public function test_schedule_pdf_renders_two_scan_qrs_and_separate_pages_per_schedule(): void
    {
        $product = $this->product(['id_barang' => 'QR-TEST']);
        $firstHeader = $this->header([$product], [$product]);
        $firstHeader->setAttribute('prod_id', 'prod-261113-shift-1-bd0f53-r2');
        $secondHeader = $this->header([$product], [$product]);
        $secondHeader->setAttribute('prod_id', 'prod-261114-shift-2-bd0f53-r1');
        $headers = collect([$firstHeader, $secondHeader]);
        $schedules = app(SchProdPrintFormatter::class)->prepare($headers);
        $qrCodes = $headers->mapWithKeys(fn (SchProdHeader $header): array => [
            $header->prod_id => [
                'join_wip' => ScheduleQrCode::dataUri(
                    ScheduleCode::toJoinWip($header->prod_id),
                ),
                'join_fabric' => ScheduleQrCode::dataUri($header->prod_id),
            ],
        ])->all();

        $viewData = [
            'schedule' => $schedules->first(),
            'schedules' => $schedules,
            'qrCodes' => $qrCodes,
            'schedulePrint' => true,
            'title' => 'Schedule Production',
        ];
        $html = view('pdf.reports.sch-prod', $viewData)->render();

        $this->assertSame(4, substr_count($html, '<img src="data:image/png;base64,'));
        $this->assertSame(2, substr_count($html, '>JOIN WIP</span>'));
        $this->assertSame(2, substr_count($html, '>JOIN FABRIC</span>'));
        $this->assertSame(1, substr_count($html, 'class="schedule-print-page schedule-print-page-next"'));
        $this->assertSame(2, substr_count($html, 'class="schedule-print-footer"'));
        $this->assertSame(2, substr_count($html, 'class="schedule-meta-shift"'));
        $this->assertSame(0, substr_count(
            substr($html, 0, (int) strpos($html, 'class="schedule-print-title"')),
            '<img src="data:image/png;base64,',
        ));
        $pdfBytes = Pdf::loadView('pdf.reports.sch-prod', $viewData)
            ->setPaper('a4', 'landscape')
            ->output();
        preg_match_all('~/Type\s*/Page\b~', $pdfBytes, $pdfPages);
        $this->assertCount(2, $pdfPages[0]);
        $this->assertSame(
            ScheduleQrCode::dataUri('jwip-261113-shift-1-bd0f53-r2'),
            $qrCodes['prod-261113-shift-1-bd0f53-r2']['join_wip'],
        );
    }

    public function test_schedule_pdf_omits_trailing_blank_row_and_keeps_meter_roll_h_labels(): void
    {
        $product = $this->product(['id_barang' => 'LAST-ITEM']);
        $schedule = app(SchProdPrintFormatter::class)->prepare(collect([
            $this->header([$product], [$product]),
        ]))->first();
        $schedule['rows']->push([
            'no' => '',
            'start' => ' ',
            'finish' => ' ',
            'id' => ' ',
            'setting' => ' ',
            'customer' => ' ',
            'fabric' => ' ',
            'color' => ' ',
            'ft' => ' ',
            'foam' => ' ',
            'size_foam' => ' ',
            'tricot' => ' ',
            'meter' => ' ',
            'roll' => ' ',
            'act' => ' ',
            'remark' => ' ',
            'is_break' => true,
            'is_trial' => false,
        ]);

        $html = view('pdf.reports.sch-prod', [
            'schedule' => $schedule,
            'qrCode' => null,
            'schedulePrint' => true,
            'title' => 'Schedule Production',
        ])->render();

        $this->assertStringNotContainsString('schedule-break', $html);
        $this->assertStringContainsString('Meter', $html);
        $this->assertStringContainsString('Roll', $html);
        $this->assertMatchesRegularExpression('/<td class="act-column"[^>]*>H<\/td>/', $html);
        $this->assertSame(3, substr_count($html, 'class="schedule-total-empty"'));
    }

    public function test_actual_meter_and_integer_ft_are_written_to_schedule_pdf_and_excel(): void
    {
        $regular = $this->product([
            'id_barang' => 'REG-ACT',
            'production_type' => 'regular',
            'ft' => '13',
            'actual_meter' => 11,
        ]);
        $trial = $this->product([
            'id_barang' => 'TRIAL-ACT',
            'production_type' => 'trial',
            'ft' => '10',
            'actual_meter' => 12.5,
        ]);
        $header = $this->header([$regular, $trial], [$regular, $trial]);
        $schedule = app(SchProdPrintFormatter::class)->prepare(collect([$header]))->first();

        $this->assertSame('11', $schedule['rows'][0]['act']);
        $this->assertSame('12.5', $schedule['rows'][1]['act']);
        $this->assertSame(23.5, $schedule['total_actual_meter']);
        $this->assertSame('23.5', $schedule['total_actual']);
        $this->assertSame('13', $schedule['rows'][0]['ft']);

        $workbook = (new SchProdExport(collect([$schedule]), []))->workbook();
        $scheduleSheet = $workbook->getSheetByName('SCHEDULE');
        $dataSheet = $workbook->getSheetByName('DATA');
        $this->assertSame('11', $scheduleSheet->getCell('O7')->getValue());
        $this->assertSame('12.5', $scheduleSheet->getCell('O8')->getValue());
        $this->assertSame(23.5, $scheduleSheet->getCell('O9')->getValue());
        $this->assertSame('13', $scheduleSheet->getCell('I7')->getValue());
        $this->assertSame('s', $scheduleSheet->getCell('I7')->getDataType());
        $this->assertSame(11.0, $dataSheet->getCell('S2')->getValue());
        $this->assertSame(12.5, $dataSheet->getCell('S3')->getValue());

        $html = view('pdf.reports.sch-prod', [
            'schedule' => $schedule,
            'qrCode' => null,
            'schedulePrint' => true,
            'title' => 'Schedule Production',
        ])->render();
        $this->assertStringContainsString('>11</td>', $html);
        $this->assertStringContainsString('>12.5</td>', $html);
        $this->assertStringContainsString('>13</td>', $html);
        $this->assertMatchesRegularExpression(
            '/<tr class="schedule-total-values">.*?<td class="act-column"[^>]*>23.5<\/td>/s',
            $html,
        );

        $workbook->disconnectWorksheets();
    }

    public function test_formatter_numbers_every_display_row_formats_materials_and_totals_only_parents(): void
    {
        DB::table('item_masters')->insert([
            [
                'id_barang' => 'REG-1',
                'foam' => 'ULQ-GR',
                'foam_code' => 'GRULGHGR24014503.1',
                'foam_width' => 1450,
                'backing' => 'HT-75',
                'scrim_code' => 'DEFAULT',
                'scrim_width' => '1650',
                'tricot_label' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_barang' => 'REG-2',
                'foam' => 'ULQ_GR',
                'foam_code' => 'OTHER',
                'foam_width' => null,
                'backing' => 'B-1',
                'scrim_code' => 'NH-15D',
                'scrim_width' => '1500',
                'tricot_label' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_barang' => 'REG-3',
                'foam' => 'FOAM',
                'foam_code' => 'OTHER-2',
                'foam_width' => null,
                'backing' => 'PU FILM',
                'scrim_code' => 'OTHER-2',
                'scrim_width' => '1650',
                'tricot_label' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_barang' => 'REG-4',
                'foam' => 'FOAM',
                'foam_code' => 'OTHER-3',
                'foam_width' => 1400,
                'backing' => 'PET',
                'scrim_code' => 'PET75',
                'scrim_width' => '1650',
                'tricot_label' => 'Custom tricot',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_barang' => 'REG-5',
                'foam' => 'FOAM',
                'foam_code' => 'OTHER-4',
                'foam_width' => null,
                'backing' => 'NT',
                'scrim_code' => 'NT',
                'scrim_width' => null,
                'tricot_label' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        DB::table('warehouse_foams')->insert([
            [
                'foam_code' => 'GRULGHGR24014503.1',
                'size_foam' => '220X1400X2.8',
                'received_at' => '2026-11-12 08:00:00',
                'created_at' => '2026-11-12 08:00:00',
                'updated_at' => '2026-11-12 08:00:00',
            ],
            [
                'foam_code' => 'GRULGHGR24014503.1',
                'size_foam' => '240X1450X3.1',
                'received_at' => '2026-11-13 08:00:00',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
        $parent = $this->product([
            'id_barang' => 'REG-1',
            'foam_code' => 'GRULGHGR24014503.1',
            'production_type' => 'regular',
            'meter' => 100,
            'roll' => 10,
            'ft' => 13,
        ]);
        $trial = $this->product([
            'id_barang' => 'TRIAL-1',
            'production_type' => 'trial',
            'meter' => 20,
            'roll' => 2,
            'no_setting' => 'MANUAL',
            'foam' => 'trial-foam',
            'size_foam' => 'MANUAL-SIZE',
            'tricot' => 'manual-tricot',
            'ft' => '13',
        ]);
        $header = $this->header([$parent, $trial], [
            $this->breakRow('07:00:00', '07:15:00', 'Asakai'),
            $this->breakRow('07:15:00', '07:30:00', 'JSU'),
            $this->product([
                'id_barang' => 'REG-1',
                'foam_code' => 'GRULGHGR24014503.1',
                'production_type' => 'regular',
                'start_time' => '07:30:00',
                'finish_time' => '09:00:00',
                'meter' => 60,
                'roll' => 6,
                'ft' => 13,
                'foam' => 'SNAPSHOT',
            ]),
            $this->breakRow('10:00:00', '10:15:00', 'Asakai'),
            $this->product([
                'id_barang' => 'REG-1',
                'foam_code' => 'GRULGHGR24014503.1',
                'production_type' => 'regular',
                'start_time' => '10:15:00',
                'finish_time' => '11:00:00',
                'meter' => 40,
                'roll' => 4,
            ]),
            $trial,
        ], 10);

        $schedule = app(SchProdPrintFormatter::class)->prepare(collect([$header]))->first();

        $this->assertSame(['', '', 1, 2, 3, 4], $schedule['rows']->pluck('no')->all());
        $this->assertSame('ASAKAI', $schedule['rows'][0]['remark']);
        $this->assertSame('ULQ GR', $schedule['rows'][2]['foam']);
        $this->assertSame('240000X1450X03.1 MM', $schedule['rows'][2]['size_foam']);
        $this->assertSame('TRICOT HT-75 60" WIDTH 165', $schedule['rows'][2]['tricot']);
        $this->assertSame('TRICOT B-1 60" WIDTH 150', $this->formatSingleRow('REG-2', $header));
        $this->assertSame('TRICOT PU FILM 60" WIDTH 165', $this->formatSingleRow('REG-3', $header));
        $this->assertSame('CUSTOM TRICOT', $this->formatSingleRow('REG-4', $header));
        $this->assertSame('TRICOT NT 60" WIDTH ', $this->formatSingleRow('REG-5', $header));
        $this->assertSame('ULQ GR', $this->formatSingleRow('REG-2', $header, 'foam'));
        $this->assertSame('TRIAL', $schedule['rows'][5]['id']);
        $this->assertSame('TRIAL', $schedule['rows'][5]['setting']);
        $this->assertSame('TRIAL FOAM', $schedule['rows'][5]['foam']);
        $this->assertSame('13', $schedule['rows'][2]['ft']);
        $this->assertSame('13', $schedule['rows'][5]['ft']);
        $this->assertSame('MANUAL-SIZE', $schedule['rows'][5]['size_foam']);
        $this->assertSame('manual-tricot', $schedule['rows'][5]['tricot']);
        $this->assertSame(100.0, $schedule['regular_meter']);
        $this->assertSame(10, $schedule['regular_roll']);
        $this->assertSame(20.0, $schedule['trial_meter']);
        $this->assertSame(2, $schedule['trial_roll']);
        $this->assertSame(120.0, $schedule['total_meter']);
        $this->assertSame(12, $schedule['total_roll']);
        $this->assertSame(
            'REVISI 0 1 2 3 4 5 6 7 8 9 <span class="revision-active">10</span>',
            $schedule['revision_html'],
        );
        $this->assertSame('SHIFT 1', $schedule['shift']);
        $this->assertSame('JUMAT', $schedule['weekday']);
    }

    public function test_excel_workbook_has_print_sheet_first_and_complete_data_sheet_second(): void
    {
        DB::table('item_masters')->insert([
            'id_barang' => 'REG-1',
            'foam' => 'ULQ-GR',
            'foam_code' => 'GRULGHGR24014503.1',
            'foam_width' => 1450,
            'backing' => 'HT-75',
            'scrim_width' => '1650',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $product = $this->product([
            'id_barang' => 'REG-1',
            'foam_code' => 'GRULGHGR24014503.1',
            'production_type' => 'regular',
            'meter' => 7572,
            'roll' => 228,
            'start_time' => '07:30:00',
            'finish_time' => '08:30:00',
        ]);
        $trial = $this->product([
            'id_barang' => 'TRIAL-1',
            'production_type' => 'trial',
            'meter' => 5,
            'roll' => 1,
        ]);
        $header = $this->header([$product, $trial], [$product, $trial], 1);
        $schedules = app(SchProdPrintFormatter::class)->prepare(collect([$header]));
        $workbook = (new SchProdExport($schedules, []))->workbook();
        $scheduleSheet = $workbook->getSheet(0);
        $dataSheet = $workbook->getSheet(1);

        $this->assertSame(['SCHEDULE', 'DATA'], [
            $scheduleSheet->getTitle(),
            $dataSheet->getTitle(),
        ]);
        $this->assertSame('PT. INOAC POLYTECHNO INDONESIA', $scheduleSheet->getCell('A1')->getValue());
        $this->assertSame('SCHEDULE PRODUCTION', $scheduleSheet->getCell('A3')->getValue());
        $this->assertSame('SHIFT 1', $scheduleSheet->getCell('I1')->getValue());
        $this->assertStringContainsString('JUMAT / 13 NOVEMBER 2026', $scheduleSheet->getCell('A4')->getValue());
        $this->assertSame('NO.ID', $scheduleSheet->getCell('D5')->getValue());
        $this->assertSame(1, $scheduleSheet->getCell('A7')->getValue());
        $this->assertSame('TRICOT HT-75 60" WIDTH 165', $scheduleSheet->getCell('L7')->getValue());
        $this->assertSame('TRIAL', $scheduleSheet->getCell('D8')->getValue());
        $this->assertSame('TRIAL', $scheduleSheet->getCell('E8')->getValue());
        $this->assertSame('FFFFF2CC', $scheduleSheet->getStyle('D8')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FFFFF2CC', $scheduleSheet->getStyle('E8')->getFill()->getStartColor()->getARGB());
        $this->assertSame('none', $scheduleSheet->getStyle('D7')->getFill()->getFillType());
        $this->assertSame('none', $scheduleSheet->getStyle('E7')->getFill()->getFillType());
        foreach (['M7', 'N7', 'M8', 'N8', 'O7', 'O8'] as $cell) {
            $this->assertSame('solid', $scheduleSheet->getStyle($cell)->getFill()->getFillType(), $cell);
        }
        $this->assertSame('FFF2DBDB', $scheduleSheet->getStyle('M7')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FF00B050', $scheduleSheet->getStyle('O7')->getFill()->getStartColor()->getARGB());
        $this->assertSame('solid', $scheduleSheet->getStyle('M9')->getFill()->getFillType());
        $this->assertSame('solid', $scheduleSheet->getStyle('O9')->getFill()->getFillType());
        $this->assertSame(7577.0, $scheduleSheet->getCell('M9')->getValue());
        $this->assertSame(229, $scheduleSheet->getCell('N9')->getValue());
        $this->assertSame('Meter', $scheduleSheet->getCell('M10')->getValue());
        $this->assertSame('Roll', $scheduleSheet->getCell('N10')->getValue());
        $this->assertSame('H', $scheduleSheet->getCell('O10')->getValue());
        $this->assertSame('REVISI 0 1', $scheduleSheet->getCell('I2')->getValue());
        $this->assertSame('07:30', $scheduleSheet->getCell('B7')->getValue());
        $this->assertSame('s', $scheduleSheet->getCell('B7')->getDataType());
        $this->assertSame('A1:P15', $scheduleSheet->getPageSetup()->getPrintArea());
        $this->assertContains('I1:P1', $scheduleSheet->getMergeCells());
        $this->assertContains('I2:P2', $scheduleSheet->getMergeCells());
        $this->assertNotContains('M1:N2', $scheduleSheet->getMergeCells());
        $this->assertNotContains('O1:P2', $scheduleSheet->getMergeCells());
        $this->assertSame(15.0, $scheduleSheet->getRowDimension(1)->getRowHeight());
        $this->assertSame(12.6, $scheduleSheet->getRowDimension(2)->getRowHeight());
        $this->assertSame('JOIN WIP', $scheduleSheet->getCell('N15')->getValue());
        $this->assertSame('JOIN FABRIC', $scheduleSheet->getCell('P15')->getValue());
        $this->assertContains('N15:O15', $scheduleSheet->getMergeCells());
        $this->assertSame(23.77734375, $scheduleSheet->getColumnDimension('F')->getWidth());
        $this->assertSame('A12', collect($scheduleSheet->getDrawingCollection())
            ->first(fn ($drawing): bool => $drawing instanceof Drawing
                && str_ends_with($drawing->getPath(), '.emf'))
            ->getCoordinates());
        $this->assertSame(5.0, $scheduleSheet->getRowDimension(11)->getRowHeight());
        $spacerBorders = $scheduleSheet->getStyle('A11')->getBorders();
        foreach (['getLeft', 'getRight', 'getTop', 'getBottom'] as $side) {
            $this->assertSame('none', $spacerBorders->{$side}()->getBorderStyle());
        }
        $qrDrawings = collect($scheduleSheet->getDrawingCollection())
            ->filter(fn ($drawing): bool => str_contains($drawing->getDescription(), 'QR'));
        $this->assertSame('O12', $qrDrawings->first(
            fn ($drawing): bool => str_contains($drawing->getDescription(), 'Join WIP'),
        )->getCoordinates());
        $this->assertSame('O12', $qrDrawings->first(
            fn ($drawing): bool => str_contains($drawing->getDescription(), 'Join Fabric'),
        )->getCoordinates());
        $this->assertSame(64, $qrDrawings->first(
            fn ($drawing): bool => str_contains($drawing->getDescription(), 'Join WIP'),
        )->getWidth());
        $this->assertSame(0, $qrDrawings->first(
            fn ($drawing): bool => str_contains($drawing->getDescription(), 'Join WIP'),
        )->getOffsetX());
        $this->assertSame(76, $qrDrawings->first(
            fn ($drawing): bool => str_contains($drawing->getDescription(), 'Join Fabric'),
        )->getOffsetX());
        $this->assertSame('Jadwal waktu', $dataSheet->getCell('B1')->getValue());
        $this->assertSame('Fabric Code', $dataSheet->getCell('H1')->getValue());
        $this->assertSame('Foam Code', $dataSheet->getCell('V1')->getValue());
        $this->assertSame('product_uid', $dataSheet->getCell('AB1')->getValue());
        $this->assertSame('Potongan', $dataSheet->getCell('AC1')->getValue());
        $this->assertSame('DATA', $dataSheet->getTitle());
        $this->assertSame('landscape', $scheduleSheet->getPageSetup()->getOrientation());
        $this->assertSame(1, $scheduleSheet->getPageSetup()->getFitToWidth());
        $this->assertSame(0, $scheduleSheet->getPageSetup()->getFitToHeight());
        $path = tempnam(sys_get_temp_dir(), 'sch-prod-print-');
        rename($path, $path .= '.xlsx');
        try {
            (new Xlsx($workbook))->save($path);
            $savedWorkbook = IOFactory::load($path);
            $this->assertSame(['SCHEDULE', 'DATA'], array_map(
                static fn ($sheet): string => $sheet->getTitle(),
                $savedWorkbook->getAllSheets(),
            ));
            $savedSchedule = $savedWorkbook->getSheet(0);
            $this->assertSame('TRIAL', $savedSchedule->getCell('D8')->getValue());
            $this->assertSame('FFFFF2CC', $savedSchedule->getStyle('D8')->getFill()->getStartColor()->getARGB());
            $this->assertSame('FFF2DBDB', $savedSchedule->getStyle('M7')->getFill()->getStartColor()->getARGB());
            $this->assertSame('FF00B050', $savedSchedule->getStyle('O7')->getFill()->getStartColor()->getARGB());
            $this->assertCount(3, $savedSchedule->getDrawingCollection());
            $this->assertCount(2, collect($savedSchedule->getDrawingCollection())
                ->filter(fn ($drawing): bool => str_contains($drawing->getDescription(), 'QR')));
            $this->assertSame('N15:O15', $savedSchedule->getMergeCells()['N15:O15'] ?? null);
            $this->assertSame('JOIN FABRIC', $savedSchedule->getCell('P15')->getValue());
            $savedWorkbook->disconnectWorksheets();
        } finally {
            @unlink($path);
        }

        $workbook->disconnectWorksheets();
    }

    public function test_excel_schedule_fills_schedule_act_break_and_trial_rows(): void
    {
        $regular = $this->product([
            'id_barang' => 'REG-1',
            'production_type' => 'regular',
            'meter' => 10,
            'roll' => 1,
        ]);
        $trial = $this->product([
            'id_barang' => 'TRIAL-1',
            'production_type' => 'trial',
            'meter' => 5,
            'roll' => 1,
        ]);
        $header = $this->header([$regular, $trial], [
            $regular,
            $this->breakRow('08:00:00', '08:15:00', 'Break'),
            $trial,
        ]);
        $schedules = app(SchProdPrintFormatter::class)->prepare(collect([$header]));
        $workbook = (new SchProdExport($schedules, []))->workbook();
        $sheet = $workbook->getSheetByName('SCHEDULE');

        foreach (['M5', 'N5', 'M6', 'N6', 'M7', 'N7', 'M8', 'N8', 'M9', 'N9', 'M10', 'N10'] as $cell) {
            $fill = $sheet->getStyle($cell)->getFill();
            $this->assertSame('solid', $fill->getFillType(), $cell);
            $this->assertSame('FFF2DBDB', $fill->getStartColor()->getARGB(), $cell);
        }
        foreach (['O5', 'O7', 'O8', 'O9', 'O10', 'O11'] as $cell) {
            $fill = $sheet->getStyle($cell)->getFill();
            $this->assertSame('solid', $fill->getFillType(), $cell);
            $this->assertSame('FF00B050', $fill->getStartColor()->getARGB(), $cell);
        }
        foreach (['D7', 'E7', 'D8', 'E8'] as $cell) {
            $this->assertSame('none', $sheet->getStyle($cell)->getFill()->getFillType(), $cell);
        }
        foreach (['D9', 'E9'] as $cell) {
            $fill = $sheet->getStyle($cell)->getFill();
            $this->assertSame('solid', $fill->getFillType(), $cell);
            $this->assertSame('FFFFF2CC', $fill->getStartColor()->getARGB(), $cell);
        }
        $this->assertSame('BREAK', $sheet->getCell('P8')->getValue());
        $this->assertSame('H', $sheet->getCell('O11')->getValue());

        $workbook->disconnectWorksheets();
    }

    public function test_schedule_pdf_uses_the_schedule_print_layout(): void
    {
        $product = $this->product([
            'id_barang' => 'REG-1',
            'production_type' => 'regular',
            'start_time' => '07:30:00',
            'finish_time' => '08:30:00',
            'meter' => 7577,
            'roll' => 229,
            'ft' => 13,
        ]);
        $header = $this->header([$product], [$product], 1);
        $schedule = app(SchProdPrintFormatter::class)->prepare(collect([$header]))->first();

        $html = view('pdf.reports.sch-prod', [
            'schedule' => $schedule,
            'qrCode' => null,
            'schedulePrint' => true,
            'title' => 'Schedule Production',
        ])->render();
        $response = app(PdfReport::class)->stream(
            'pdf.reports.sch-prod',
            ['schedule' => $schedule, 'qrCode' => null, 'schedulePrint' => true],
            'Schedule Production',
            'landscape',
            'schedule-test.pdf',
            true,
        );

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString(
            'Notes : jwip-261113-shift-1-test-r1, prod-261113-shift-1-test-r1',
            $html,
        );
        $scheduleTableStart = strpos($html, '<table class="schedule-print-table">');
        $notesPosition = strpos($html, 'Notes :');
        $scheduleTableEnd = strpos($html, '</table>', $scheduleTableStart);
        $this->assertGreaterThan($scheduleTableStart, $notesPosition);
        $this->assertLessThan($scheduleTableEnd, $notesPosition);
        $this->assertLessThan(
            strpos($html, 'class="schedule-print-footer"'),
            $notesPosition,
        );
        $this->assertStringContainsString('>7577</td>', $html);
        $this->assertStringNotContainsString('7.577', $html);
        $this->assertStringContainsString('>13</td>', $html);
        $this->assertStringContainsString('width: 2.4378352%', $html);
        $this->assertStringContainsString('background: #F2DBDB', $html);
        $this->assertMatchesRegularExpression('/<td class="act-column"[^>]*>H<\/td>/', $html);
        $this->assertStringContainsString('padding: 0 1px', $html);
        $this->assertSame(13, substr_count($html, '<tr'));
    }

    public function test_schedule_template_expands_for_rows_and_does_not_number_leading_breaks(): void
    {
        $products = [];
        $displayRows = [
            $this->breakRow('07:00:00', '07:15:00', 'Asakai'),
            $this->breakRow('07:15:00', '07:30:00', 'JSU'),
        ];
        for ($index = 1; $index <= 43; $index++) {
            $product = $this->product([
                'id_barang' => 'PRODUCT-'.$index,
                'meter' => 1,
                'roll' => 1,
                'start_time' => '07:30:00',
                'finish_time' => '07:31:00',
            ]);
            $products[] = $product;
            $displayRows[] = $product;
        }
        $header = $this->header($products, $displayRows, 10);
        $schedule = app(SchProdPrintFormatter::class)->prepare(collect([$header]));
        $workbook = (new SchProdExport($schedule, []))->workbook();
        $sheet = $workbook->getSheetByName('SCHEDULE');

        $this->assertSame('', $sheet->getCell('A7')->getValue());
        $this->assertSame('07:00', $sheet->getCell('B7')->getValue());
        $this->assertSame('ASAKAI', $sheet->getCell('P7')->getValue());
        $this->assertSame('', $sheet->getCell('M7')->getValue());
        $this->assertSame('FFF2DBDB', $sheet->getStyle('M7')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FF00B050', $sheet->getStyle('O7')->getFill()->getStartColor()->getARGB());
        $this->assertSame(1, $sheet->getCell('A9')->getValue());
        $this->assertSame(43, $sheet->getCell('A51')->getValue());
        $this->assertSame('FFF2DBDB', $sheet->getStyle('M51')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FF00B050', $sheet->getStyle('O51')->getFill()->getStartColor()->getARGB());
        $this->assertSame(43.0, $sheet->getCell('M52')->getValue());
        $this->assertSame(43, $sheet->getCell('N52')->getValue());
        $this->assertSame('FFF2DBDB', $sheet->getStyle('M52')->getFill()->getStartColor()->getARGB());
        $this->assertSame('FF00B050', $sheet->getStyle('O52')->getFill()->getStartColor()->getARGB());
        $this->assertSame('H', $sheet->getCell('O53')->getValue());
        $this->assertSame('A1:P58', $sheet->getPageSetup()->getPrintArea());
        $this->assertSame('A55', collect($sheet->getDrawingCollection())
            ->first(fn ($drawing): bool => $drawing instanceof Drawing
                && str_ends_with($drawing->getPath(), '.emf'))
            ->getCoordinates());
        $this->assertSame(5.0, $sheet->getRowDimension(54)->getRowHeight());
        $this->assertSame('REVISI 0 1 2 3 4 5 6 7 8 9 10', $sheet->getCell('I2')->getValue());

        $workbook->disconnectWorksheets();
    }

    public function test_data_remains_second_sheet_when_export_contains_multiple_schedules(): void
    {
        $product = $this->product([
            'id_barang' => 'MULTI-1',
            'meter' => 5,
            'roll' => 1,
        ]);
        $first = $this->header([$product], [$product], 1);
        $second = $this->header([$product], [$product], 2);
        $second->setAttribute('prod_id', 'schedule-second');
        $second->setAttribute('shift', 'Shift 2');
        $schedules = app(SchProdPrintFormatter::class)->prepare(collect([$first, $second]));
        $workbook = (new SchProdExport($schedules, []))->workbook();

        $this->assertSame(['SCHEDULE', 'DATA', 'SCHEDULE 2'], array_map(
            static fn ($sheet): string => $sheet->getTitle(),
            $workbook->getAllSheets(),
        ));
        $this->assertSame('SHIFT 2', $workbook->getSheetByName('SCHEDULE 2')->getCell('I1')->getValue());
        $this->assertSame('MULTI-1', $workbook->getSheetByName('DATA')->getCell('D2')->getValue());
        $this->assertSame(3, $workbook->getSheetByName('DATA')->getHighestRow());

        $workbook->disconnectWorksheets();
    }

    private function formatSingleRow(string $id, SchProdHeader $header, string $field = 'tricot'): string
    {
        $parent = $this->product([
            'id_barang' => $id,
            'production_type' => 'regular',
            'meter' => 1,
            'roll' => 1,
        ]);
        $single = $this->header([$parent], [$parent]);

        return app(SchProdPrintFormatter::class)->prepare(collect([$single]))->first()['rows'][0][$field];
    }

    private function header(array $items, array $displayRows, int $revision = 0): SchProdHeader
    {
        $header = new SchProdHeader;
        $header->setAttribute('prod_id', 'prod-261113-shift-1-test-r'.$revision);
        $header->setAttribute('schedule_date', '2026-11-13');
        $header->setAttribute('shift', 'Shift 1');
        $header->setAttribute('revisi', $revision);
        $header->setRelation('items', new EloquentCollection($items));
        $header->setRelation('displayRows', collect($displayRows));

        return $header;
    }

    private function product(array $attributes): SchProd
    {
        $product = new SchProd($attributes + [
            'row_type' => 'product',
            'no_setting' => 'SETTING-1',
            'customer' => 'Customer',
            'fabric' => 'Fabric',
            'color' => 'Blue',
            'foam' => 'Foam',
            'foam_code' => 'FOAM',
            'meter' => 1,
            'roll' => 1,
        ]);
        $product->setRelation('joinWip', null);

        return $product;
    }

    private function breakRow(string $start, string $finish, string $label): SchProd
    {
        return new SchProd([
            'row_type' => 'break',
            'start_time' => $start,
            'finish_time' => $finish,
            'break_label' => $label,
        ]);
    }
}
