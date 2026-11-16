<?php

namespace Tests\Unit;

use App\Exports\SchJoinWipExport;
use App\Models\SchJoinWip;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Services\SchJoinWipPrintFormatter;
use App\Support\ScheduleCode;
use App\Support\ScheduleQrCode;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\RichText\Run;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class SchJoinWipPrintFormatterTest extends TestCase
{
    public function test_it_formats_indonesian_print_dates_and_normalizes_shift_labels(): void
    {
        $formatter = new SchJoinWipPrintFormatter;

        $this->assertSame([
            'weekday' => 'KAMIS',
            'date' => '15 OKTOBER 2026',
            'header' => 'HARI / TANGGAL : KAMIS / 15 OKTOBER 2026',
        ], $formatter->dateLabels('2026-10-15'));
        $this->assertSame([
            'weekday' => 'JUMAT',
            'date' => '13 NOVEMBER 2026',
            'header' => 'HARI / TANGGAL : JUMAT / 13 NOVEMBER 2026',
        ], $formatter->dateLabels('2026-11-13'));
        $this->assertSame('Shift 1', $formatter->normalizeShift('Shift Shift 1'));
    }

    public function test_it_parses_foam_codes_and_calculates_roll_meter_without_zero_division(): void
    {
        $formatter = new SchJoinWipPrintFormatter;

        $this->assertSame([
            'qty_foam' => 240.0,
            'width' => 1530.0,
            'thickness' => 2.6,
        ], $formatter->parseFoamCode('GRULQGR24015302.6'));
        $this->assertSame(['roll' => 4, 'meter' => 960], $formatter->rollMeter(810, 240));
        $this->assertSame(['roll' => 6, 'meter' => 1440], $formatter->rollMeter(1440, 240));
        $this->assertSame(['roll' => 2, 'meter' => 360], $formatter->rollMeter(280, 180));
        $this->assertSame(['roll' => null, 'meter' => null], $formatter->rollMeter(280, null));
        $this->assertSame(['roll' => null, 'meter' => null], $formatter->rollMeter(280, 0));
    }

    public function test_schedule_qty_foam_takes_precedence_and_missing_qty_is_reported(): void
    {
        $formatter = new SchJoinWipPrintFormatter;
        $wipScheduleRow = new SchWip([
            'wip_code' => 'LVA03',
            'qty_foam' => '180',
        ]);
        $wipScheduleRow->setRelation('header', new SchWipHeader([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift 1',
            'revisi' => 1,
        ]));

        $report = $formatter->prepare(
            collect([$this->rowForDate('2026-10-15')]),
            [],
            collect([$wipScheduleRow]),
        );
        $item = $report['groups'][0]['items'][0];
        $this->assertSame('180', $item['qty_foam']);
        $this->assertSame(5, $item['roll_wip']);
        $this->assertSame(900, $item['meter_wip']);

        $rowWithoutFoamCode = $this->rowForDate('2026-10-15');
        $rowWithoutFoamCode->setAttribute('foam_code', 'INVALID');
        $missingReport = $formatter->prepare(collect([$rowWithoutFoamCode]), [], collect());
        $missingItem = $missingReport['groups'][0]['items'][0];
        $this->assertSame('', $missingItem['qty_foam']);
        $this->assertNull($missingItem['roll_wip']);
        $this->assertNull($missingItem['meter_wip']);
        $this->assertSame('QTY FOAM tidak ditemukan', $missingItem['note']);
    }

    public function test_reference_schedule_formats_eight_rows_and_totals_to_36_rolls_and_7440_meters(): void
    {
        $formatter = new SchJoinWipPrintFormatter;
        $referenceRows = [
            ['GMS06', 'GRULGHGR24014503.1', 'ULGH-GR', 1450, 3.1, 'KSO', 1480, 2.0, 960],
            ['LVA02', 'GRULQGR24015302.6', 'ULQ-GR', 1530, 2.6, 'HT-75', 1650, 1.3, 1920],
            ['LVA03', 'GRULQGR24015302.8', 'ULQ-GR', 1530, 2.8, 'HT-75', 1650, 1.3, 960],
            ['LVA14', 'GRULQGR18015304.1', 'ULQ-GR', 1530, 4.1, 'HT-75', 1650, 3.0, 720],
            ['LVA17', 'GRULQGR18015304.5', 'ULQ-GR', 1530, 4.5, 'HT-75', 1650, 3.0, 720],
            ['LVA24', 'GRULQGR12015306.1', 'ULQ-GR', 1530, 6.1, 'HT-75', 1650, 5.0, 480],
            ['LWA09', 'GRULQGR18016203.4', 'ULQ-GR', 1620, 3.4, 'HT-75', 1900, 2.0, 720],
            ['LWB02', 'GRULQGR24016202.6', 'ULQ-GR', 1620, 2.6, 'HT-75', 1900, 1.3, 960],
        ];
        $rows = new Collection;

        foreach ($referenceRows as $index => [$wipCode, $foamCode, $type, $width, $thickness, $scrim, $scrimWidth, $ft, $meter]) {
            $row = new SchJoinWip([
                'tanggal' => '2026-10-15',
                'shift' => 'Shift 1',
                'no_urut' => $index + 1,
                'wip_code' => $wipCode,
                'foam_code' => $foamCode,
                'type_foam' => $type,
                'width' => (string) $width,
                'thickness' => (string) $thickness,
                'scrim' => $scrim,
                'scrim_width' => (string) $scrimWidth,
                'scrim_code' => 'SCRIM-'.$wipCode,
                'wip_ft' => (string) $ft,
                'meter' => $meter,
                'roll' => 1,
                'actual_meter' => 0,
                'actual_roll' => 0,
            ]);
            $row->setAttribute('presentation_source_details', [[
                'id_barang' => 'ID-'.$wipCode,
                'meter' => $meter,
                'roll' => 1,
            ]]);
            $row->setRelation('productionRow', (new SchProd)->setRelation('header', new SchProdHeader([
                'schedule_date' => '2026-10-15',
                'shift' => 'Shift 1',
                'revisi' => 4,
            ])));
            $rows->push($row);
        }

        $report = $formatter->prepare($rows, [], collect());
        $group = $report['groups'][0];

        $this->assertCount(1, $report['groups']);
        $this->assertCount(8, $group['items']);
        $this->assertSame(range(1, 8), array_column($group['items'], 'no'));
        $this->assertSame(36, $group['total_roll']);
        $this->assertSame(7440, $group['total_meter']);
        $this->assertSame('3,1', $group['items'][0]['thickness']);
        $this->assertSame('2,0', $group['items'][0]['wip_ft']);
        $this->assertSame('KAMIS', $group['weekday']);
        $this->assertSame('15 OKTOBER 2026', $group['date_label']);
        $this->assertSame('HARI / TANGGAL : KAMIS / 15 OKTOBER 2026', $group['date_header']);
        $this->assertSame('13-11 SHIFT 1', $formatter->prepare(
            collect([$this->rowForDate('2026-11-13')]),
            [],
            collect(),
        )['groups'][0]['sheet_title']);
    }

    public function test_each_schedule_group_gets_a_separate_excel_sheet(): void
    {
        $formatter = new SchJoinWipPrintFormatter;
        $firstRow = $this->rowForDate('2026-10-15');
        $secondRow = $this->rowForDate('2026-11-13');
        $secondRow->shift = 'Shift 2';
        $secondRow->productionRow->setRelation('header', new SchProdHeader([
            'schedule_date' => '2026-11-13',
            'shift' => 'Shift 2',
            'revisi' => 1,
        ]));

        $report = $formatter->prepare(collect([$firstRow, $secondRow]), [], collect());
        $workbook = (new SchJoinWipExport($report))->workbook();

        $this->assertSame(
            ['15-10 SHIFT 1', '13-11 SHIFT 2', 'DATA'],
            $workbook->getSheetNames(),
        );
        $this->assertSame([0, 1], $report['groups'][1]['revisions']);
        $this->assertSame(
            'HARI / TANGGAL : JUMAT / 13 NOVEMBER 2026',
            $workbook->getSheet(1)->getCell('A5')->getValue(),
        );
        $workbook->disconnectWorksheets();
    }

    public function test_excel_revision_header_and_totals_fit_inside_the_schedule_print_area(): void
    {
        $formatter = new SchJoinWipPrintFormatter;
        $report = $formatter->prepare(collect([$this->rowForDate('2026-11-13')]), [], collect());
        $report['groups'][0]['revision'] = 12;
        $report['groups'][0]['revisions'] = range(0, 12);
        $report['groups'][0]['display_revisions'] = range(0, 12);
        $report['groups'][0]['total_roll'] = 47;
        $report['groups'][0]['total_meter'] = 9300;

        $workbook = (new SchJoinWipExport($report))->workbook();
        $sheet = $workbook->getSheet(0);
        $revision = $sheet->getCell('L1')->getValue();

        $this->assertSame(['13-11 SHIFT 1', 'DATA'], $workbook->getSheetNames());
        $this->assertContains('L1:Q1', $sheet->getMergeCells());
        $this->assertContains('A1:D1', $sheet->getMergeCells());
        $this->assertContains('A2:D2', $sheet->getMergeCells());
        $this->assertContains('G3:M3', $sheet->getMergeCells());
        $this->assertContains('G4:M4', $sheet->getMergeCells());
        $this->assertContains('A5:F5', $sheet->getMergeCells());
        $this->assertSame('Q', $sheet->getHighestColumn());
        $this->assertSame('A1:Q18', $sheet->getPageSetup()->getPrintArea());
        $this->assertSame('SCHEDULE PRODUCTION', $sheet->getCell('G3')->getValue());
        $this->assertSame('HARI / TANGGAL : JUMAT / 13 NOVEMBER 2026', $sheet->getCell('A5')->getValue());
        $this->assertInstanceOf(RichText::class, $revision);
        $this->assertSame('REVISI  0 1 2 3 4 5 6 7 8 9 10 11 12', $revision->getPlainText());

        $activeRevision = array_values(array_filter(
            $revision->getRichTextElements(),
            fn ($element): bool => $element instanceof Run && $element->getText() === '12',
        ));
        $this->assertCount(1, $activeRevision);
        $this->assertTrue($activeRevision[0]->getFont()->getBold());
        $this->assertSame(Font::UNDERLINE_SINGLE, $activeRevision[0]->getFont()->getUnderline());
        $this->assertSame(7.0, $sheet->getColumnDimension('N')->getWidth());
        $this->assertSame(9.0, $sheet->getColumnDimension('O')->getWidth());
        $this->assertSame(18.33203125, $sheet->getColumnDimension('K')->getWidth());
        $this->assertSame(29.88671875, $sheet->getColumnDimension('Q')->getWidth());
        $this->assertSame(47, $sheet->getCell('N10')->getValue());
        $this->assertSame(9300, $sheet->getCell('O10')->getValue());
        $this->assertSame('0', $sheet->getStyle('O10')->getNumberFormat()->getFormatCode());
        $this->assertTrue($sheet->getStyle('O10')->getAlignment()->getShrinkToFit());
        $this->assertSame(8.0, $sheet->getStyle('A9')->getFont()->getSize());
        $this->assertTrue($sheet->getStyle('A9')->getFont()->getBold());
        $this->assertSame(8.0, $sheet->getStyle('A10')->getFont()->getSize());
        $this->assertSame(8.0, $sheet->getStyle('A7')->getFont()->getSize());
        $this->assertSame(17.55, $sheet->getRowDimension(9)->getRowHeight());
        $drawings = iterator_to_array($sheet->getDrawingCollection());
        $this->assertCount(2, $drawings);
        $signatureDrawing = collect($drawings)->first(
            fn (Drawing $drawing): bool => $drawing->getPath() === public_path('assets/sch-join-wip-signatures.png'),
        );
        $qrDrawing = collect($drawings)->first(
            fn (Drawing $drawing): bool => str_starts_with($drawing->getDescription(), 'QR code '),
        );
        $this->assertInstanceOf(Drawing::class, $signatureDrawing);
        $this->assertSame('L12', $signatureDrawing->getCoordinates());
        $this->assertSame(481, $signatureDrawing->getWidth());
        $this->assertSame(101, $signatureDrawing->getHeight());
        $this->assertInstanceOf(Drawing::class, $qrDrawing);
        $this->assertSame('Q2', $qrDrawing->getCoordinates());
        $this->assertSame(150, $qrDrawing->getOffsetX());
        $this->assertSame(64, $qrDrawing->getWidth());
        $this->assertSame('QR code jwip-test', $qrDrawing->getDescription());
        $this->assertSame(ScheduleQrCode::filePath('jwip-test'), $qrDrawing->getPath());

        $report['groups'][0]['qr_code'] = ScheduleQrCode::dataUri(ScheduleCode::toJoinWip('prod-test'));
        $revisionMarkup = view('pdf.reports.sch-join-wip', [
            'groups' => [$report['groups'][0]],
            'layout' => $report['layout'],
        ])->render();
        $this->assertStringContainsString('<span class="revision-active">12</span>', $revisionMarkup);
        $this->assertStringContainsString('class="qr-code" src="data:image/png;base64,', $revisionMarkup);
        $this->assertStringContainsString('<td class="title" colspan="17">SCHEDULE PRODUCTION</td>', $revisionMarkup);
        $this->assertStringContainsString('<td class="subtitle" colspan="17">WIP (FOAM TRICOT / PU FILM)</td>', $revisionMarkup);
        $this->assertSame(13, substr_count($revisionMarkup, '<span class='));
        $revisionText = html_entity_decode(strip_tags($revisionMarkup), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $revisionText = str_replace("\u{00A0}", ' ', $revisionText);
        $revisionText = trim((string) preg_replace('/\s+/', ' ', $revisionText));
        $this->assertStringContainsString('REVISI 0 1 2 3 4 5 6 7 8 9 10 11 12', $revisionText);
        $this->assertStringContainsString('border-radius: 50%;', file_get_contents(
            resource_path('views/pdf/reports/sch-join-wip.blade.php'),
        ));
        $this->assertStringContainsString('src="data:image/png;base64,', $revisionMarkup);
        $this->assertStringContainsString(
            'font-size: '.number_format(8 * $report['layout']['pdf_scale'], 5, '.', '').'pt;',
            $revisionMarkup,
        );

        $tempPath = tempnam(sys_get_temp_dir(), 'sch-join-wip-');
        try {
            (new Xlsx($workbook))->save($tempPath);
            $savedWorkbook = IOFactory::load($tempPath);
            $savedSheet = $savedWorkbook->getSheet(0);
            $savedRevision = $savedSheet->getCell('L1')->getValue();

            $this->assertSame('Q', $savedSheet->getHighestColumn());
            $this->assertInstanceOf(RichText::class, $savedRevision);
            $this->assertSame('REVISI  0 1 2 3 4 5 6 7 8 9 10 11 12', $savedRevision->getPlainText());
            $this->assertSame(9300, $savedSheet->getCell('O10')->getValue());
            $this->assertSame(9.0, $savedSheet->getColumnDimension('O')->getWidth());
            $savedDrawings = iterator_to_array($savedSheet->getDrawingCollection());
            $this->assertCount(2, $savedDrawings);
            $savedQrDrawing = collect($savedDrawings)->first(
                fn (Drawing $drawing): bool => str_starts_with($drawing->getDescription(), 'QR code '),
            );
            $this->assertInstanceOf(Drawing::class, $savedQrDrawing);
            $this->assertSame('Q2', $savedQrDrawing->getCoordinates());
            $this->assertSame(150, $savedQrDrawing->getOffsetX());
            $savedActiveRevision = array_values(array_filter(
                $savedRevision->getRichTextElements(),
                fn ($element): bool => $element instanceof Run && $element->getText() === '12',
            ));
            $this->assertCount(1, $savedActiveRevision);
            $this->assertTrue($savedActiveRevision[0]->getFont()->getBold());
            $this->assertSame(Font::UNDERLINE_SINGLE, $savedActiveRevision[0]->getFont()->getUnderline());

            $savedWorkbook->disconnectWorksheets();
        } finally {
            if (file_exists($tempPath)) {
                unlink($tempPath);
            }
        }

        $workbook->disconnectWorksheets();
    }

    public function test_revision_display_keeps_only_the_last_ten_after_twenty_revisions(): void
    {
        $row = $this->rowForDate('2026-11-13');
        $row->productionRow->header->setAttribute('revisi', 25);

        $report = (new SchJoinWipPrintFormatter)->prepare(collect([$row]), [], collect());

        $this->assertSame(range(0, 25), $report['groups'][0]['revisions']);
        $this->assertSame(
            array_merge(['...'], range(16, 25)),
            $report['groups'][0]['display_revisions'],
        );
    }

    private function rowForDate(string $date): SchJoinWip
    {
        $row = new SchJoinWip([
            'tanggal' => $date,
            'shift' => 'Shift 1',
            'no_urut' => 1,
            'wip_code' => 'LVA03',
            'foam_code' => 'GRULQGR24015302.6',
            'meter' => 810,
            'roll' => 1,
        ]);
        $row->setAttribute('presentation_source_details', [['meter' => 810, 'roll' => 1]]);
        $row->setRelation('productionRow', (new SchProd)->setRelation('header', new SchProdHeader([
            'prod_id' => 'prod-test',
            'schedule_date' => $date,
            'shift' => 'Shift 1',
            'revisi' => 0,
        ])));

        return $row;
    }
}
