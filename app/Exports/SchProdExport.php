<?php

namespace App\Exports;

use App\Support\ScheduleCode;
use App\Support\ScheduleQrCode;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SchProdExport
{
    private const DATA_START_ROW = 7;

    private const TEMPLATE_DATA_ROWS = 42;

    public function __construct(
        private readonly Collection $schedules,
        private readonly array $stockIndicators,
    ) {}

    public function download(string $filename): StreamedResponse
    {
        $workbook = $this->workbook();

        return response()->streamDownload(function () use ($workbook): void {
            (new Xlsx($workbook))->save('php://output');
            $workbook->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function workbook(): Spreadsheet
    {
        $templatePath = storage_path('app/templates/schedule-production.xlsx');
        if (! is_file($templatePath)) {
            throw new RuntimeException('Template Schedule Production tidak ditemukan: '.$templatePath);
        }

        $workbook = IOFactory::load($templatePath);
        $scheduleSheet = $workbook->getSheetByName('SCHEDULE');
        if (! $scheduleSheet) {
            throw new RuntimeException('Sheet SCHEDULE tidak ditemukan pada template Schedule Production.');
        }

        for ($index = $workbook->getSheetCount() - 1; $index >= 0; $index--) {
            if ($workbook->getSheet($index) !== $scheduleSheet) {
                $workbook->removeSheetByIndex($index);
            }
        }

        $this->writeScheduleSheet($scheduleSheet, $this->schedules->first());
        $dataSheet = $workbook->createSheet(1);
        $dataSheet->setTitle('DATA');
        $this->writeDataSheet($dataSheet);

        $scheduleNumber = 2;
        foreach ($this->schedules->slice(1) as $schedule) {
            $templateWorkbook = IOFactory::load($templatePath);
            $templateSheet = $templateWorkbook->getSheetByName('SCHEDULE');
            if (! $templateSheet) {
                throw new RuntimeException('Sheet SCHEDULE tidak ditemukan pada template Schedule Production.');
            }
            $sheetTitle = 'SCHEDULE '.$scheduleNumber;
            $templateSheet->setTitle($sheetTitle);
            $workbook->addExternalSheet($templateSheet);
            $this->writeScheduleSheet($workbook->getSheetByName($sheetTitle), $schedule);
            $templateWorkbook->disconnectWorksheets();
            $scheduleNumber++;
        }

        $workbook->setActiveSheetIndex(0);

        return $workbook;
    }

    private function writeScheduleSheet(Worksheet $sheet, ?array $schedule): void
    {
        $dataRows = $schedule['rows'] ?? collect();
        $dataCount = $dataRows->count();
        $templateRowStyles = [];
        foreach (range('A', 'P') as $column) {
            $templateRowStyles[$column] = $sheet->getStyle($column.'9')->exportArray();
        }
        $trialCellStyles = [
            'D' => $sheet->getStyle('D13')->exportArray(),
            'E' => $sheet->getStyle('E13')->exportArray(),
        ];
        $totalCellStyles = [
            'M' => $sheet->getStyle('M49')->exportArray(),
            'N' => $sheet->getStyle('N49')->exportArray(),
            'O' => $sheet->getStyle('O49')->exportArray(),
        ];
        $scheduleFill = $sheet->getStyle('M9')->getFill()->exportArray();
        $actFill = $sheet->getStyle('O9')->getFill()->exportArray();
        $dataRowHeight = $sheet->getRowDimension(9)->getRowHeight();

        if ($dataCount > self::TEMPLATE_DATA_ROWS) {
            $sheet->insertNewRowBefore(49, $dataCount - self::TEMPLATE_DATA_ROWS);
        } elseif ($dataCount < self::TEMPLATE_DATA_ROWS) {
            $sheet->removeRow(self::DATA_START_ROW + $dataCount, self::TEMPLATE_DATA_ROWS - $dataCount);
        }

        $header = $schedule['header'] ?? null;
        $revision = (int) ($schedule['revision'] ?? 0);
        $revisions = range(0, max(0, $revision));
        $sheet->setCellValue('A1', 'PT. INOAC POLYTECHNO INDONESIA');
        $sheet->setCellValue('A2', 'FLAME LAMINATE - KARAWANG PLANT');
        $sheet->unmergeCells('I1:N1');
        $sheet->unmergeCells('I2:N2');
        $sheet->unmergeCells('O1:P2');
        $sheet->mergeCells('I1:P1');
        $sheet->mergeCells('I2:P2');
        $sheet->setCellValue('A3', 'SCHEDULE PRODUCTION');
        $sheet->getRowDimension(1)->setRowHeight(15);
        $sheet->getRowDimension(2)->setRowHeight(12.6);
        $sheet->setCellValue('I1', $schedule['shift'] ?? '');
        $sheet->setCellValue('I2', 'REVISI '.implode(' ', $revisions));
        $sheet->getStyle('I1:P2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->setCellValue(
            'A4',
            $schedule
                ? 'HARI / TANGGAL : '.$schedule['weekday'].' / '.$schedule['date']
                : 'HARI / TANGGAL :',
        );
        $sheet->getStyle('M5:N6')->applyFromArray(['fill' => $scheduleFill]);
        $sheet->getStyle('O5')->applyFromArray(['fill' => $actFill]);

        $qrFabricDrawing = null;
        $signatureDrawing = null;
        foreach ($sheet->getDrawingCollection() as $drawing) {
            if (in_array($drawing->getCoordinates(), ['O1', 'P1'], true)
                || str_contains(mb_strtolower($drawing->getDescription()), 'qr')) {
                $qrFabricDrawing = $drawing;
            } elseif ($drawing instanceof Drawing
                && str_ends_with(mb_strtolower($drawing->getPath()), '.emf')) {
                $signatureDrawing = $drawing;
            }
        }

        foreach ($dataRows as $offset => $row) {
            $rowNumber = self::DATA_START_ROW + $offset;
            foreach ($templateRowStyles as $column => $style) {
                $sheet->getStyle($column.$rowNumber)->applyFromArray($style);
            }
            if ($row['is_trial']) {
                foreach ($trialCellStyles as $column => $style) {
                    $sheet->getStyle($column.$rowNumber)->applyFromArray($style);
                }
            }
            $sheet->getRowDimension($rowNumber)->setRowHeight($dataRowHeight);

            $values = [
                $row['no'], $row['start'], $row['finish'], $row['id'], $row['setting'],
                $row['customer'], $row['fabric'], $row['color'], $row['ft'], $row['foam'],
                $row['size_foam'], $row['tricot'], $row['meter'], $row['roll'], $row['act'], $row['remark'],
            ];
            foreach ($values as $index => $value) {
                $cell = Coordinate::stringFromColumnIndex($index + 1).$rowNumber;
                if (in_array($index, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 14, 15], true)) {
                    $sheet->setCellValueExplicit($cell, (string) ($value ?? ''), DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($cell, $value);
                }
            }
        }

        $totalRow = self::DATA_START_ROW + $dataCount;
        $labelRow = $totalRow + 1;
        $spacerRow = $labelRow + 1;
        $signatureStart = $spacerRow + 1;
        $signatureEnd = $signatureStart + 3;
        $qrCaptionRow = $signatureEnd;
        foreach ($totalCellStyles as $column => $style) {
            $sheet->getStyle($column.$totalRow)->applyFromArray($style);
        }
        $sheet->getStyle('O'.$labelRow)->applyFromArray(['fill' => $actFill]);
        $sheet->setCellValue($this->cell('M', $totalRow), $schedule['total_meter'] ?? 0);
        $sheet->setCellValue($this->cell('N', $totalRow), $schedule['total_roll'] ?? 0);
        if (isset($schedule['total_actual_meter'])) {
            $sheet->setCellValue($this->cell('O', $totalRow), $schedule['total_actual_meter']);
        }
        $sheet->setCellValue($this->cell('M', $labelRow), 'Meter');
        $sheet->setCellValue($this->cell('N', $labelRow), 'Roll');
        $sheet->setCellValue($this->cell('O', $labelRow), 'H');
        foreach (range('A', 'P') as $column) {
            $sheet->setCellValue($column.$spacerRow, null);
        }
        $sheet->getStyle('A'.$spacerRow.':P'.$spacerRow)->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_NONE]],
            'fill' => ['fillType' => Fill::FILL_NONE],
        ]);
        $sheet->getRowDimension($spacerRow)->setRowHeight(5);
        $sheet->getRowDimension($signatureStart)->setRowHeight(13.95);
        $sheet->getRowDimension($signatureStart + 1)->setRowHeight(12.6);
        $sheet->getRowDimension($signatureStart + 2)->setRowHeight(36);
        $sheet->getRowDimension($qrCaptionRow)->setRowHeight(13.95);
        $sheet->getPageSetup()->setPrintArea("A1:P{$qrCaptionRow}");
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(5, 6);
        $sheet->getHeaderFooter()->setOddFooter('&R&P');

        $sheet->mergeCells('N'.$qrCaptionRow.':O'.$qrCaptionRow);
        $sheet->setCellValue('N'.$qrCaptionRow, $schedule && $header ? 'JOIN WIP' : '');
        $sheet->setCellValue('P'.$qrCaptionRow, $schedule && $header ? 'JOIN FABRIC' : '');
        $sheet->getStyle('N'.$qrCaptionRow.':P'.$qrCaptionRow)->applyFromArray([
            'font' => ['size' => 7, 'bold' => true],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        if ($signatureDrawing) {
            $signatureDrawing->setCoordinates('A'.$signatureStart);
        }
        if ($schedule && $header) {
            if (str_starts_with(mb_strtolower((string) $header->prod_id), 'prod-')) {
                $joinWipDrawing = new Drawing;
                $joinWipDrawing->setName('QR Join WIP '.$header->prod_id);
                $joinWipCode = ScheduleCode::toJoinWip((string) $header->prod_id);
                $joinWipDrawing->setDescription('QR Join WIP '.$joinWipCode);
                $joinWipDrawing->setPath(ScheduleQrCode::filePath($joinWipCode));
                $joinWipDrawing->setCoordinates('O'.$signatureStart);
                $joinWipDrawing->setOffsetX(0);
                $joinWipDrawing->setOffsetY(0);
                $joinWipDrawing->setWidth(64);
                $joinWipDrawing->setHeight(64);
                $joinWipDrawing->setWorksheet($sheet);
            }

            if (! $qrFabricDrawing instanceof Drawing) {
                $qrFabricDrawing = new Drawing;
                $qrFabricDrawing->setWorksheet($sheet);
            }
            $qrFabricDrawing->setName('QR Join Fabric '.$header->prod_id);
            $qrFabricDrawing->setDescription('QR Join Fabric '.$header->prod_id);
            $qrFabricDrawing->setPath(ScheduleQrCode::filePath((string) $header->prod_id));
            $qrFabricDrawing->setCoordinates('O'.$signatureStart);
            $qrFabricDrawing->setOffsetX(76);
            $qrFabricDrawing->setOffsetY(0);
            $qrFabricDrawing->setWidth(64);
            $qrFabricDrawing->setHeight(64);
        }
    }

    private function writeDataSheet(Worksheet $sheet): void
    {
        $headings = [
            'No.', 'Jadwal waktu', 'Tipe', 'No. ID', 'No. Setting', 'Customer', 'Model',
            'Fabric Code', 'Fabric', 'Color', 'FT', 'Foam', 'WIP Code', 'Stok WIP (m)',
            'Size Foam', 'Tricot', 'Meter', 'Roll', 'Act Mtr', 'Act R', 'Remark', 'Foam Code',
            'Foam Alt', 'Scrim Code', 'Qty/Roll', 'Speed', 'Production Type', 'product_uid',
            'Potongan', 'Schedule Date', 'Shift', 'Revision',
        ];
        $sheet->fromArray($headings, null, 'A1');
        $rowNumber = 2;

        foreach ($this->schedules as $schedule) {
            foreach ($schedule['rows'] as $row) {
                $item = $row['technical'];
                $wipStock = '';
                if ($item['join_wip_id'] !== null && ! $item['is_trial'] && $item['potongan'] === '') {
                    $wipStock = $this->stockIndicators[$item['join_wip_id']]['display'] ?? '';
                }
                $values = [
                    $row['no'],
                    $row['start'] === '' && $row['finish'] === ''
                        ? ''
                        : trim($row['start'].' – '.$row['finish']),
                    $item['type'],
                    $item['id'],
                    $item['setting'],
                    $item['customer'],
                    $item['model'],
                    $item['fabric_code'],
                    $item['fabric'],
                    $item['color'],
                    $item['ft'],
                    $item['foam'],
                    $item['wip_code'],
                    $wipStock,
                    $item['size_foam'],
                    $item['tricot'],
                    $item['meter'],
                    $item['roll'],
                    $item['actual_meter'],
                    $item['actual_roll'],
                    $item['remark'],
                    $item['foam_code'],
                    $item['foam_alt'],
                    $item['scrim_code'],
                    $item['qty_roll'],
                    $item['speed'],
                    $item['is_break'] ? '' : $item['type'],
                    $item['product_uid'],
                    $item['potongan'],
                    $schedule['header']->schedule_date->toDateString(),
                    $schedule['header']->shift,
                    $schedule['header']->revisi,
                ];
                $sheet->fromArray($values, null, 'A'.$rowNumber);
                $rowNumber++;
            }
        }

        $lastRow = max(1, $rowNumber - 1);
        $sheet->getStyle("A1:AF{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => 'FF000000'],
                ],
            ],
        ]);
        $sheet->getStyle('A1:AF1')->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
        ]);
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:AF{$lastRow}");
    }

    private function cell(string $column, int $row): string
    {
        return $column.$row;
    }
}
