<?php

namespace App\Exports;

use App\Services\SchWipPrintFormatter;
use App\Support\ScheduleQrCode;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SchWipExport
{
    public function __construct(private readonly array $report) {}

    public function download(string $filename): StreamedResponse
    {
        $workbook = $this->workbook();

        return response()->streamDownload(function () use ($workbook): void {
            try {
                (new Xlsx($workbook))->save('php://output');
            } finally {
                $workbook->disconnectWorksheets();
            }
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function workbook(): Spreadsheet
    {
        $groups = $this->report['groups'] ?? [];
        $workbook = new Spreadsheet;
        $firstSheet = $workbook->getActiveSheet();
        $firstGroup = $groups[0] ?? null;
        $firstSheet->setTitle($this->uniqueSheetTitle((string) ($firstGroup['sheet_title'] ?? 'SCHEDULE WIP'), []));
        $this->writeScheduleSheet($firstSheet, $firstGroup);

        $usedTitles = [$firstSheet->getTitle()];
        foreach (array_slice($groups, 1) as $group) {
            $sheet = $workbook->createSheet();
            $title = $this->uniqueSheetTitle((string) $group['sheet_title'], $usedTitles);
            $sheet->setTitle($title);
            $usedTitles[] = $title;
            $this->writeScheduleSheet($sheet, $group);
        }

        $dataSheet = $workbook->createSheet();
        $dataSheet->setTitle('DATA');
        $this->writeDataSheet($dataSheet, $this->report['data_rows'] ?? []);
        $dataSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
        $workbook->setActiveSheetIndex(0);

        return $workbook;
    }

    private function writeScheduleSheet(Worksheet $sheet, ?array $group): void
    {
        foreach (SchWipPrintFormatter::EXCEL_COLUMN_WIDTHS as $index => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index + 1))->setWidth($width);
        }

        $sheet->mergeCells('A1:D1');
        $sheet->mergeCells('A2:D2');
        $sheet->mergeCells('G3:M3');
        $sheet->mergeCells('G4:M4');
        $sheet->mergeCells('L1:Q1');
        $sheet->setCellValue('A1', 'PT INOAC POLYTECHNO INDONESIA');
        $sheet->setCellValue('A2', 'FLAME LAMINATE');
        $sheet->setCellValue('G3', 'SCHEDULE PRODUCTION');
        $sheet->setCellValue('G4', 'WIP (FOAM TRICOT / PU FILM)');

        $companyStyle = [
            'font' => ['name' => 'Arial', 'size' => 8, 'bold' => false],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ];
        $sheet->getStyle('A1:D2')->applyFromArray($companyStyle);
        $sheet->getStyle('G3:M3')->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 18, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('G4:M4')->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 12, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('L1:Q1')->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 10, 'bold' => false],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_RIGHT,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => false,
                'shrinkToFit' => true,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(18);
        $sheet->getRowDimension(2)->setRowHeight(13.95);
        $sheet->getRowDimension(3)->setRowHeight(22.8);
        $sheet->getRowDimension(4)->setRowHeight(13.95);

        if ($group) {
            $sheet->mergeCells('A5:F5');
            $sheet->mergeCells('G5:Q5');
            $sheet->setCellValue('A5', $group['date_header']);
            $sheet->setCellValue('G5', mb_strtoupper($group['shift']));
            $sheet->getStyle('A5:F5')->applyFromArray([
                'font' => ['name' => 'Arial', 'size' => 10, 'bold' => false],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $sheet->getStyle('G5:Q5')->applyFromArray([
                'font' => ['name' => 'Arial', 'size' => 10, 'bold' => false],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_RIGHT,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
            ]);

            $revisionText = new RichText;
            $revisionText->createText('REVISI  ');
            $displayRevisions = $group['display_revisions'] ?? $group['revisions'];
            foreach ($displayRevisions as $index => $revision) {
                if ($index > 0) {
                    $revisionText->createText(' ');
                }

                if ($revision === '...') {
                    $revisionText->createText('...');

                    continue;
                }

                $revisionRun = $revisionText->createTextRun((string) $revision);
                if ((int) $revision === (int) $group['revision']) {
                    $revisionRun->getFont()->setBold(true);
                    $revisionRun->getFont()->setUnderline(Font::UNDERLINE_SINGLE);
                }
            }
            $sheet->setCellValue('L1', $revisionText);
        }

        $this->writeTableHeader($sheet);
        $items = $group['items'] ?? [];

        foreach ($items as $offset => $item) {
            $row = 9 + $offset;
            $values = [
                $item['no'],
                $item['start'],
                $item['finish'],
                $item['no_setting'],
                $item['wip_code'],
                $item['foam_code'],
                $item['type_foam'],
                $item['qty_foam'],
                $item['width'],
                $item['thickness'],
                $item['scrim'],
                $item['scrim_width'],
                $item['wip_ft'],
                $item['roll_wip'],
                $item['meter_wip'],
                $item['actual'],
                $item['keterangan'],
            ];

            foreach ($values as $index => $value) {
                $cell = Coordinate::stringFromColumnIndex($index + 1).$row;
                if (in_array($index, [1, 2, 3, 4, 5, 6, 9, 10, 11, 12, 16], true)) {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $value);
                }
            }

            $sheet->getRowDimension($row)->setRowHeight(17.55);
        }

        $totalRow = 9 + count($items);
        $sheet->mergeCells("A{$totalRow}:M{$totalRow}");
        $sheet->setCellValue("A{$totalRow}", 'TOTAL');
        $sheet->setCellValue("N{$totalRow}", $group['total_roll'] ?? 0);
        $sheet->setCellValue("O{$totalRow}", $group['total_meter'] ?? 0);
        $sheet->getStyle("A{$totalRow}:Q{$totalRow}")->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 8, 'bold' => true],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("H9:I{$totalRow}")->getNumberFormat()->setFormatCode('0');
        $sheet->getStyle("N9:O{$totalRow}")->getNumberFormat()->setFormatCode('0');
        $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle("N{$totalRow}:O{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("N{$totalRow}:O{$totalRow}")->getAlignment()->setShrinkToFit(true);
        $sheet->getRowDimension($totalRow)->setRowHeight(13.95);

        $signatureStart = $totalRow + 2;
        $signatureEnd = $signatureStart + 6;
        $signatureDrawing = new Drawing;
        $signatureDrawing->setName('PRODUCTION / PPIC');
        $signatureDrawing->setDescription('Signature approval table');
        $signatureDrawing->setPath(public_path('assets/sch-join-wip-signatures.png'));
        $signatureDrawing->setCoordinates('L'.$signatureStart);
        $signatureDrawing->setResizeProportional(false);
        $signatureDrawing->setWidth(481);
        $signatureDrawing->setHeight(101);
        $signatureDrawing->setWorksheet($sheet);
        $sheet->getRowDimension($signatureStart)->setRowHeight(10.95);
        $sheet->getRowDimension($signatureStart + 1)->setRowHeight(10.05);
        foreach (range($signatureStart + 2, $signatureStart + 5) as $row) {
            $sheet->getRowDimension($row)->setRowHeight(13.95);
        }
        $sheet->getRowDimension($signatureEnd)->setRowHeight(1.05);

        $this->stylePrintTable($sheet, $totalRow);
        if ($group && $group['wip_id'] !== '') {
            $qrDrawing = new Drawing;
            $qrDrawing->setName('QR '.$group['wip_id']);
            $qrDrawing->setDescription('QR code '.$group['wip_id']);
            $qrDrawing->setPath(ScheduleQrCode::filePath($group['wip_id']));
            $qrDrawing->setCoordinates('Q2');
            $qrDrawing->setOffsetX(150);
            $qrDrawing->setWidth(64);
            $qrDrawing->setHeight(64);
            $qrDrawing->setWorksheet($sheet);
        }

        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setFitToPage(true)
            ->setRowsToRepeatAtTopByStartAndEnd(7, 8)
            ->setPrintArea('A1:Q'.$signatureEnd);
        $sheet->getPageMargins()
            ->setTop(0.25)
            ->setRight(0.25)
            ->setBottom(0.25)
            ->setLeft(0.25);
        $sheet->getPageSetup()->setHorizontalCentered(true);
    }

    private function writeTableHeader(Worksheet $sheet): void
    {
        foreach ([
            'A7:A8' => 'NO',
            'D7:D8' => 'NO. SETTING',
            'E7:E8' => 'WIP CODE',
            'F7:F8' => 'PART CODE',
            'G7:G8' => 'TYPE FOAM',
            'H7:H8' => "QTY FOAM\n(ROLL)",
            'P7:P8' => 'ACTUAL',
            'Q7:Q8' => 'KETERANGAN',
        ] as $range => $value) {
            $sheet->mergeCells($range);
            $sheet->setCellValue(explode(':', $range)[0], $value);
        }
        $sheet->setCellValue('I7', 'WIDTH');
        $sheet->setCellValue('I8', '(MM)');
        $sheet->setCellValue('J7', 'THICKNESS');
        $sheet->setCellValue('J8', '(MM)');
        $sheet->setCellValue('M7', 'WIP');
        $sheet->setCellValue('M8', 'FT');
        $sheet->mergeCells('B7:C7');
        $sheet->setCellValue('B7', 'PRODUCTION');
        $sheet->setCellValue('B8', 'START');
        $sheet->setCellValue('C8', 'FINISH');
        $sheet->mergeCells('K7:L7');
        $sheet->setCellValue('K7', 'BACKING');
        $sheet->setCellValue('K8', 'SCRIM');
        $sheet->setCellValue('L8', 'WIDTH');
        $sheet->mergeCells('N7:O7');
        $sheet->setCellValue('N7', 'QTY');
        $sheet->setCellValue('N8', 'ROLL');
        $sheet->setCellValue('O8', 'METER');

        $sheet->getStyle('A7:Q8')->applyFromArray([
            'font' => ['name' => 'Arial', 'size' => 8, 'bold' => true],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FFFFFF'],
            ],
        ]);
        $sheet->getStyle('H7:H8')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('808080');
        $sheet->getStyle('N7:O8')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('808080');
        $sheet->getStyle('P7:P8')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('808080');
        $sheet->getRowDimension(7)->setRowHeight(19.95);
        $sheet->getRowDimension(8)->setRowHeight(19.95);
    }

    private function stylePrintTable(Worksheet $sheet, int $totalRow): void
    {
        $sheet->getStyle("A7:Q{$totalRow}")->applyFromArray([
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
            ],
        ]);
        if ($totalRow > 9) {
            $sheet->getStyle('A9:Q'.($totalRow - 1))->applyFromArray([
                'font' => ['name' => 'Arial', 'size' => 8, 'bold' => true],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => false,
                ],
            ]);
        }
    }

    private function writeDataSheet(Worksheet $sheet, array $rows): void
    {
        $headings = [
            'No.',
            'Start',
            'Finish',
            'No. Setting',
            'WIP Code',
            'Part Code',
            'Type Foam',
            'Qty Foam (Roll)',
            'Width',
            'Thickness',
            'Scrim',
            'Scrim Width',
            'FT',
            'Roll Tersimpan',
            'Meter (Roll x Qty Foam)',
            'Actual',
            'Keterangan',
            'WIP ID',
            'Meter Schedule Tersimpan',
            'Actual Tersimpan',
        ];
        $sheet->fromArray($headings, null, 'A1');

        foreach ($rows as $offset => $row) {
            $sheetRow = $offset + 2;
            $values = [
                $row['no'],
                $row['start'],
                $row['finish'],
                $row['no_setting'],
                $row['wip_code'],
                $row['foam_code'],
                $row['type_foam'],
                $row['qty_foam'],
                $row['width'],
                $row['thickness'],
                $row['scrim'],
                $row['scrim_width'],
                $row['wip_ft'],
                $row['roll_wip'],
                $row['meter_wip'],
                $row['actual'],
                $row['keterangan'],
                $row['wip_id'],
                $row['schedule_meter'],
                $row['actual_meter'],
            ];
            $sheet->fromArray($values, null, 'A'.$sheetRow);
        }

        $lastRow = max(1, count($rows) + 1);
        $sheet->getStyle('A1:T1')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'D9E2F3'],
            ],
        ]);
        $sheet->setAutoFilter("A1:T{$lastRow}");
        $sheet->freezePane('A2');
        $sheet->getColumnDimension('A')->setWidth(8);
        foreach (range('B', 'T') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $sheet->getPageSetup()->setPrintArea('A1:A1');
    }

    private function uniqueSheetTitle(string $title, array $usedTitles): string
    {
        $title = preg_replace('/[\\\\\\/\\?\\*\\[\\]:]/', '-', trim($title)) ?: 'SCHEDULE WIP';
        $title = mb_substr($title, 0, 31);
        $candidate = $title;
        $suffix = 2;

        while (in_array($candidate, $usedTitles, true) || $candidate === 'DATA') {
            $tail = ' ('.$suffix.')';
            $candidate = mb_substr($title, 0, 31 - mb_strlen($tail)).$tail;
            $suffix++;
        }

        return $candidate;
    }
}
