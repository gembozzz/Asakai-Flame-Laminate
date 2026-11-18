<?php

namespace Tests\Unit;

use App\Exports\SchWipExport;
use App\Models\SchWip;
use App\Models\SchWipHeader;
use App\Services\SchWipPrintFormatter;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\RichText\Run;
use PhpOffice\PhpSpreadsheet\Style\Font;
use Tests\TestCase;

class SchWipPrintFormatterTest extends TestCase
{
    public function test_schedule_rows_use_stored_roll_and_saved_schedule_specification(): void
    {
        $header = $this->header();
        $first = new SchWip([
            'start' => '2026-10-15 08:15:00',
            'finish' => '2026-10-15 09:00:00',
            'no_setting' => 'SET-01',
            'wip_code' => 'WIP-01',
            'foam_code' => 'GRULQGR24015302.6',
            'type_foam' => 'ULQ-GR',
            'qty_foam' => 240,
            'width' => 1530,
            'thickness' => 2.6,
            'scrim' => 'HT-75',
            'scrim_width' => 1650,
            'wip_ft' => 1.3,
            'roll' => 2,
            'meter' => 810,
            'actual' => 500,
            'keterangan' => 'Catatan WIP',
        ]);
        $first->id = 10;

        $second = new SchWip([
            'wip_code' => 'WIP-02',
            'foam_code' => 'GRULQGR18015304.1',
            'type_foam' => 'ULQ-GR',
            'roll' => 3,
            'meter' => 280,
        ]);
        $second->id = 11;

        $report = (new SchWipPrintFormatter)->prepare($header, collect([$first, $second]));
        $group = $report['groups'][0];

        $this->assertSame([1, 2], array_column($group['items'], 'no'));
        $this->assertSame(2, $group['items'][0]['roll_wip']);
        $this->assertSame(480.0, $group['items'][0]['meter_wip']);
        $this->assertSame('180', $group['items'][1]['qty_foam']);
        $this->assertSame(3, $group['items'][1]['roll_wip']);
        $this->assertSame(540.0, $group['items'][1]['meter_wip']);
        $this->assertSame(5, $group['total_roll']);
        $this->assertSame(1020.0, $group['total_meter']);
        $this->assertSame('08:15', $group['items'][0]['start']);
        $this->assertSame('09:00', $group['items'][0]['finish']);
        $this->assertSame('2,6', $group['items'][0]['thickness']);
        $this->assertSame('1,3', $group['items'][0]['wip_ft']);
        $this->assertSame('', $group['items'][0]['actual']);
        $this->assertSame('Catatan WIP', $group['items'][0]['keterangan']);
        $this->assertSame('HARI / TANGGAL : KAMIS / 15 OKTOBER 2026', $group['date_header']);
    }

    public function test_schedule_workbook_has_revision_total_and_data_sheet(): void
    {
        $row = new SchWip([
            'start' => '2026-10-15 08:15:00',
            'finish' => '2026-10-15 09:00:00',
            'no_setting' => 'SET-01',
            'wip_code' => 'WIP-01',
            'foam_code' => 'GRULQGR24015302.6',
            'roll' => 2,
            'meter' => 810,
            'keterangan' => 'Catatan',
        ]);
        $row->id = 1;
        $report = (new SchWipPrintFormatter)->prepare($this->header(), collect([$row]));

        $workbook = (new SchWipExport($report))->workbook();
        $sheet = $workbook->getActiveSheet();
        $revision = $sheet->getCell('L1')->getValue();

        $this->assertSame(['15-10 SHIFT 1', 'DATA'], $workbook->getSheetNames());
        $this->assertNull($workbook->getSheetByName('Sheet1'));
        $this->assertSame('SCHEDULE PRODUCTION', $sheet->getCell('G3')->getValue());
        $this->assertSame('HARI / TANGGAL : KAMIS / 15 OKTOBER 2026', $sheet->getCell('A5')->getValue());
        $this->assertSame('SHIFT 1', $sheet->getCell('G5')->getValue());
        $this->assertSame('08:15', $sheet->getCell('B9')->getValue());
        $this->assertSame(2, $sheet->getCell('N9')->getValue());
        $this->assertSame(480.0, $sheet->getCell('O9')->getValue());
        $this->assertSame('Catatan', $sheet->getCell('Q9')->getValue());
        $this->assertSame(2, $sheet->getCell('N10')->getValue());
        $this->assertSame(480.0, $sheet->getCell('O10')->getValue());
        $this->assertInstanceOf(RichText::class, $revision);
        $this->assertSame('REVISI  0 1 2 3', $revision->getPlainText());
        $activeRevision = array_values(array_filter(
            $revision->getRichTextElements(),
            fn ($element): bool => $element instanceof Run && $element->getText() === '3',
        ));
        $this->assertCount(1, $activeRevision);
        $this->assertTrue($activeRevision[0]->getFont()->getBold());
        $this->assertSame(Font::UNDERLINE_SINGLE, $activeRevision[0]->getFont()->getUnderline());
        $this->assertSame('Meter (Roll x Qty Foam)', $workbook->getSheetByName('DATA')->getCell('O1')->getValue());

        $workbook->disconnectWorksheets();
    }

    public function test_eight_schedule_rows_keep_the_expected_stored_roll_and_meter_totals(): void
    {
        $referenceRows = [
            ['WIP-01', 'GRULGHGR24014503.1', 4],
            ['WIP-02', 'GRULQGR24015302.6', 8],
            ['WIP-03', 'GRULQGR24015302.8', 4],
            ['WIP-04', 'GRULQGR18015304.1', 4],
            ['WIP-05', 'GRULQGR18015304.5', 4],
            ['WIP-06', 'GRULQGR12015306.1', 4],
            ['WIP-07', 'GRULQGR18016203.4', 4],
            ['WIP-08', 'GRULQGR24016202.6', 4],
        ];
        $rows = collect($referenceRows)->map(function (array $values, int $index): SchWip {
            [$wipCode, $foamCode, $roll] = $values;
            $row = new SchWip([
                'wip_code' => $wipCode,
                'foam_code' => $foamCode,
                'roll' => $roll,
                'meter' => 999,
            ]);
            $row->id = $index + 1;

            return $row;
        });

        $group = (new SchWipPrintFormatter)->prepare($this->header(), $rows)['groups'][0];

        $this->assertCount(8, $group['items']);
        $this->assertSame(range(1, 8), array_column($group['items'], 'no'));
        $this->assertSame(36, $group['total_roll']);
        $this->assertSame(7440.0, $group['total_meter']);
    }

    private function header(): SchWipHeader
    {
        $header = new SchWipHeader([
            'schedule_date' => '2026-10-15',
            'shift' => 'Shift Shift 1',
            'revisi' => 3,
        ]);
        $header->forceFill(['wip_id' => 'wip-261015-shift-1-r3']);

        return $header;
    }
}
