<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class CalibrationScheduleReportRenderer
{
    private const BORDER = [
        'borders' => [
            'allBorders' => [
                'borderStyle' => Border::BORDER_THIN,
                'color' => ['rgb' => '000000'],
            ],
        ],
    ];

    /**
     * @param  array<string, mixed>  $report
     */
    public function downloadExcel(array $report): BinaryFileResponse
    {
        $spreadsheet = $this->buildWorkbook($report);
        $path = tempnam(sys_get_temp_dir(), 'calibration-report-');
        if ($path === false) {
            throw new RuntimeException('Tidak dapat menyiapkan file export kalibrasi.');
        }

        try {
            (new Xlsx($spreadsheet))->save($path);
        } catch (\Throwable $exception) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return response()->download($path, $report['filename'].'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /**
     * @param  array<string, mixed>  $report
     */
    public function downloadPdf(array $report): Response
    {
        $pdf = Pdf::loadView('pdf.reports.calibration-schedule.'.$report['type'], [
            'report' => $report,
            'columnWidthRow' => $this->pdfColumnWidthRow($report['columns']),
        ])
            ->setPaper('a3', 'landscape');
        $pdf->render();
        $canvas = $pdf->getDomPDF()->getCanvas();
        $font = $pdf->getDomPDF()->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $pageText = 'Hal. {PAGE_NUM} / {PAGE_COUNT}';
        $fontSize = 9;
        $width = $pdf->getDomPDF()->getFontMetrics()->getTextWidth($pageText, $font, $fontSize);
        $canvas->page_text(
            $canvas->get_width() - 15 - $width,
            10,
            $pageText,
            $font,
            $fontSize,
            [0, 0, 0],
        );

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$report['filename'].'.pdf"',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $columns
     */
    private function pdfColumnWidthRow(array $columns): string
    {
        $widths = array_map(static fn (array $column): float => (float) ($column['width'] ?? 0), $columns);
        $totalWidth = array_sum($widths);
        if ($totalWidth <= 0 || $widths === [] || min($widths) <= 0) {
            throw new RuntimeException('Lebar kolom laporan kalibrasi tidak valid.');
        }

        $html = '<tr class="column-widths">';
        foreach ($widths as $width) {
            $percentage = number_format($width / $totalWidth * 100, 5, '.', '');
            $html .= '<th style="width: '.$percentage.'%"></th>';
        }

        return $html.'</tr>';
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function buildWorkbook(array $report): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(match ($report['type']) {
            'internal' => 'INTERNAL',
            'external' => 'EXTERNAL',
            default => 'MASTER KALIBRASI',
        });
        $sheet->setShowGridlines(false);
        $columns = $report['columns'];
        $startColumn = 2;
        $lastColumn = $this->lastColumn($columns, $startColumn);
        $this->setColumnWidths($sheet, $columns, $startColumn);
        $this->writeCover($sheet, $report, $startColumn, $lastColumn);
        $this->writeTableHeader($sheet, $report, $startColumn);
        $headerEnd = 12;

        if ($report['empty']) {
            $emptyRow = $headerEnd + 1;
            $sheet->mergeCells(Coordinate::stringFromColumnIndex($startColumn).$emptyRow.':'.$lastColumn.$emptyRow);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($startColumn).$emptyRow, 'Tidak ada data');
            $sheet->getStyle(Coordinate::stringFromColumnIndex($startColumn).$emptyRow.':'.$lastColumn.$emptyRow)
                ->applyFromArray(self::BORDER + [
                    'font' => ['name' => 'Times New Roman', 'size' => 11],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);
            $lastDataRow = $emptyRow;
        } else {
            foreach ($report['rows'] as $rowIndex => $row) {
                $rowNumber = $headerEnd + 1 + $rowIndex;
                $this->writeDataRow($sheet, $report, $row, $rowNumber, $startColumn);
            }
            $lastDataRow = $headerEnd + count($report['rows']);
        }

        $footerStart = $lastDataRow + 2;
        $this->writeFooter($sheet, $report, $footerStart, $startColumn, $lastColumn);
        $pageSetup = $sheet->getPageSetup();
        $pageSetup->setPaperSize(PageSetup::PAPERSIZE_A3)
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setScale(match ($report['type']) {
                'internal' => 65,
                'external' => 70,
                default => 75,
            })
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(10, 12);
        $sheet->getPageMargins()
            ->setLeft(0.2)
            ->setRight(0.2)
            ->setTop(0.2)
            ->setBottom(0.2)
            ->setHeader(0.1)
            ->setFooter(0.1);
        $sheet->getHeaderFooter()->setOddHeader('&RHal. &P / &N');
        $printBottom = $footerStart + 4;
        $sheet->getStyle('B2:'.$lastColumn.$printBottom)->applyFromArray([
            'borders' => [
                'outline' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => '000000'],
                ],
            ],
        ]);
        $sheet->getPageSetup()->setPrintArea('B2:'.$lastColumn.$printBottom);

        return $spreadsheet;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeCover(Worksheet $sheet, array $report, int $startColumn, string $lastColumn): void
    {
        $lastIndex = Coordinate::columnIndexFromString($lastColumn);
        $columnWidths = $this->expandedColumnWidths($report['columns']);
        $totalWidth = array_sum($columnWidths);
        $signatureWidth = 0.0;
        $signatureOffset = count($columnWidths) - 3;
        foreach ($columnWidths as $offset => $width) {
            $signatureWidth += $width;
            if ($signatureWidth >= $totalWidth * 0.72) {
                $signatureOffset = $offset + 1;
                break;
            }
        }
        $signatureStart = min($lastIndex - 5, $startColumn + $signatureOffset);
        $leftEnd = $signatureStart - 1;
        $leftEndLetter = Coordinate::stringFromColumnIndex($leftEnd);
        $signatureStartLetter = Coordinate::stringFromColumnIndex($signatureStart);
        $leftWidth = array_sum(array_slice($columnWidths, 0, $signatureOffset));
        $documentWidth = 0.0;
        $documentEnd = $startColumn;
        foreach (array_slice($columnWidths, 0, $signatureOffset) as $offset => $width) {
            $documentWidth += $width;
            $documentEnd = $startColumn + $offset;
            if ($documentWidth >= $leftWidth * 0.08) {
                break;
            }
        }
        $docColumn = Coordinate::stringFromColumnIndex($documentEnd);
        $titleStart = Coordinate::stringFromColumnIndex($documentEnd + 1);
        $sheet->mergeCells("B2:{$leftEndLetter}2");
        $sheet->mergeCells("{$signatureStartLetter}2:{$lastColumn}2");
        $sheet->setCellValue('B2', 'PT INOAC POLYTECHNO INDONESIA');
        $sheet->setCellValue($signatureStartLetter.'2', 'Date : '.$report['printed_at']);
        $sheet->mergeCells("B3:{$leftEndLetter}3");
        $sheet->setCellValue('B3', $report['settings']['lab_title']);
        $sheet->mergeCells("B4:{$docColumn}4");
        $sheet->setCellValue('B4', $report['settings']['doc_no']);
        $sheet->mergeCells("{$titleStart}4:{$leftEndLetter}4");
        $sheet->setCellValue($titleStart.'4', $report['title']);
        $sheet->mergeCells("B5:{$leftEndLetter}5");
        $sheet->setCellValue('B5', $report['subtitle']);
        $sheet->getStyle("B2:{$leftEndLetter}5")->applyFromArray([
            'font' => ['name' => 'Times New Roman', 'size' => 20, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ...self::BORDER,
        ]);
        $sheet->getStyle("{$signatureStartLetter}2:{$lastColumn}2")->applyFromArray(self::BORDER + [
            'font' => ['name' => 'Times New Roman', 'size' => 14, 'bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle("{$signatureStartLetter}2:{$lastColumn}2")->getAlignment()->setShrinkToFit(true);
        $sheet->getStyle('B4')->getFont()->setSize(9);
        $sheet->getStyle($titleStart.'4')->getFont()->setItalic(true)->setSize(20);
        $sheet->getStyle("B5:{$leftEndLetter}5")->getFont()->setSize(16)->setBold(false);

        $signatureLabels = ['Approved', 'Checked', 'Prepared'];
        $signatureNames = [
            $report['settings']['approved_by'],
            $report['settings']['checked_by'],
            $report['settings']['prepared_by'],
        ];
        $signatureColumnWidths = array_slice($columnWidths, $signatureOffset);
        $sectionWidth = array_sum($signatureColumnWidths) / 3;
        $sectionStarts = [];
        $sectionEnds = [];
        $runningWidth = 0.0;
        foreach ($signatureColumnWidths as $offset => $width) {
            $runningWidth += $width;
            if (count($sectionEnds) < 2 && $runningWidth >= $sectionWidth * (count($sectionEnds) + 1)) {
                $sectionEnds[] = $signatureStart + $offset;
            }
        }
        $sectionStarts = [$signatureStart, $sectionEnds[0] + 1, $sectionEnds[1] + 1];
        $sectionEnds[] = $lastIndex;
        for ($index = 0; $index < 3; $index++) {
            $from = $sectionStarts[$index];
            $to = $sectionEnds[$index];
            $fromLetter = Coordinate::stringFromColumnIndex($from);
            $toLetter = Coordinate::stringFromColumnIndex($to);
            $sheet->mergeCells("{$fromLetter}3:{$toLetter}3");
            $sheet->mergeCells("{$fromLetter}4:{$toLetter}4");
            $sheet->mergeCells("{$fromLetter}5:{$toLetter}5");
            $sheet->setCellValue("{$fromLetter}3", $signatureLabels[$index]);
            $sheet->setCellValue("{$fromLetter}5", $signatureNames[$index]);
            $sheet->getStyle("{$fromLetter}3:{$toLetter}5")->applyFromArray(self::BORDER + [
                'font' => ['name' => 'Times New Roman', 'size' => 11],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'shrinkToFit' => true,
                ],
            ]);
            $sheet->getStyle("{$fromLetter}5")->getFont()->setItalic(true)->setSize(9);
        }
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(25.5);
        $sheet->getRowDimension(4)->setRowHeight(45);
        $sheet->getRowDimension(5)->setRowHeight(17);
        $sheet->getRowDimension(9)->setRowHeight(9);
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeTableHeader(Worksheet $sheet, array $report, int $startColumn): void
    {
        $header = $report['header'];
        if ($report['type'] === 'internal') {
            $column = $startColumn;
            foreach ($header['fixed'] as $fixed) {
                $to = $column + ($fixed['span'] ?? 1) - 1;
                $label = $fixed['label'] === 'Cal Intern/Extern' ? "Cal\nIntern/Extern" : $fixed['label'];
                $this->mergedHeader($sheet, $column, $to, 10, 12, $label, $fixed['kind']);
                $column = $to + 1;
            }
            $monthStart = $column;
            $sheet->mergeCells(Coordinate::stringFromColumnIndex($monthStart).'10:'.Coordinate::stringFromColumnIndex($monthStart + 23).'10');
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($monthStart).'10', (string) $header['year']);
            $this->styleHeaderRange($sheet, Coordinate::stringFromColumnIndex($monthStart).'10:'.Coordinate::stringFromColumnIndex($monthStart + 23).'10', 'year');
            for ($month = 0; $month < 12; $month++) {
                $first = $monthStart + $month * 2;
                $this->mergedHeader($sheet, $first, $first + 1, 11, 11, $this->monthName($month + 1), 'month');
                $this->mergedHeader($sheet, $first, $first, 12, 12, 'Plan', 'plan');
                $this->mergedHeader($sheet, $first + 1, $first + 1, 12, 12, 'Act', 'actual');
            }
            $remark = $monthStart + 24;
            $this->mergedHeader($sheet, $remark, $remark + 1, 10, 12, 'Remark', 'remark');
            $this->setHeaderRowHeights($sheet, $report['type']);

            return;
        }

        if ($report['type'] === 'external') {
            $column = $startColumn;
            foreach ($header['fixed'] as $fixed) {
                $this->mergedHeader($sheet, $column, $column, 10, 12, $fixed['label'], $fixed['kind']);
                $column++;
            }
            $this->yearOneColumnHeader($sheet, $column, $header['previous_year'], 'Act', 'previous');
            $column++;
            $sheet->mergeCells(Coordinate::stringFromColumnIndex($column).'10:'.Coordinate::stringFromColumnIndex($column + 23).'10');
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($column).'10', (string) $header['year']);
            $this->styleHeaderRange($sheet, Coordinate::stringFromColumnIndex($column).'10:'.Coordinate::stringFromColumnIndex($column + 23).'10', 'current_year');
            for ($month = 0; $month < 12; $month++) {
                $first = $column + $month * 2;
                $this->mergedHeader($sheet, $first, $first + 1, 11, 11, $this->monthName($month + 1), 'current_year');
                $this->mergedHeader($sheet, $first, $first, 12, 12, 'Plan', 'current_year');
                $this->mergedHeader($sheet, $first + 1, $first + 1, 12, 12, 'Act', 'current_year');
            }
            $column += 24;
            $this->yearOneColumnHeader($sheet, $column, $header['next_year'], 'Plan', 'next_year');
            $column++;
            $this->mergedHeader($sheet, $column, $column + 1, 10, 12, 'Remark', 'remark');
            $this->setHeaderRowHeights($sheet, $report['type']);

            return;
        }

        $column = $startColumn;
        foreach ($header['fixed'] as $fixed) {
            $this->mergedHeader($sheet, $column, $column, 10, 12, $fixed['label'], $fixed['kind']);
            $column++;
        }
        foreach ($header['year_blocks'] as $block) {
            $width = count($block['months']) * 2;
            $from = $column;
            $to = $column + $width - 1;
            $this->mergedHeader($sheet, $from, $to, 10, 10, (string) $block['year'], 'master_year');
            foreach ($block['months'] as $month) {
                $this->mergedHeader($sheet, $column, $column + 1, 11, 11, $this->monthName($month, true), 'period');
                $this->mergedHeader($sheet, $column, $column, 12, 12, 'Plan', 'period');
                $this->mergedHeader($sheet, $column + 1, $column + 1, 12, 12, 'Act', 'period');
                $column += 2;
            }
        }
        $this->mergedHeader($sheet, $column, $column, 10, 12, 'NO SERTIFIKAT', 'certificate_no');
        $this->mergedHeader($sheet, $column + 1, $column + 1, 10, 12, 'VENDOR', 'vendor');
        $this->setHeaderRowHeights($sheet, $report['type']);
    }

    private function setHeaderRowHeights(Worksheet $sheet, string $reportType): void
    {
        $sheet->getRowDimension(10)->setRowHeight(match ($reportType) {
            'external' => 25.5,
            'master' => 27,
            default => 18,
        });
        $sheet->getRowDimension(11)->setRowHeight(18);
        $sheet->getRowDimension(12)->setRowHeight(18);
    }

    private function yearOneColumnHeader(Worksheet $sheet, int $column, int $year, string $subheading, string $kind): void
    {
        $letter = Coordinate::stringFromColumnIndex($column);
        $sheet->mergeCells("{$letter}10:{$letter}11");
        $sheet->setCellValue("{$letter}10", (string) $year);
        $this->styleHeaderRange($sheet, "{$letter}10:{$letter}11", $kind);
        $this->mergedHeader($sheet, $column, $column, 12, 12, $subheading, $kind);
    }

    private function mergedHeader(
        Worksheet $sheet,
        int $fromColumn,
        int $toColumn,
        int $fromRow,
        int $toRow,
        string $label,
        string $kind,
    ): void {
        $from = Coordinate::stringFromColumnIndex($fromColumn).$fromRow;
        $to = Coordinate::stringFromColumnIndex($toColumn).$toRow;
        if ($from !== $to) {
            $sheet->mergeCells($from.':'.$to);
        }
        $sheet->setCellValue($from, $label);
        $this->styleHeaderRange($sheet, $from.':'.$to, $kind);
    }

    private function styleHeaderRange(Worksheet $sheet, string $range, string $kind): void
    {
        $fill = match ($kind) {
            'current_year' => 'FABF8F',
            'period' => 'FCD5B6',
            'next_year', 'certificate_no', 'vendor' => 'FFFF00',
            default => 'EBF1DE',
        };
        $font = ['name' => 'Arial', 'size' => 11, 'bold' => true, 'color' => ['rgb' => '000000']];
        if (in_array($kind, ['plan', 'actual'], true)) {
            $font['size'] = 8;
        } elseif ($kind === 'current_year') {
            $font['size'] = 20;
        } elseif ($kind === 'master_year') {
            $font['size'] = 22;
            $font['color'] = ['rgb' => 'FF0000'];
        } elseif ($kind === 'next_year') {
            $font['color'] = ['rgb' => '000000'];
        }
        $sheet->getStyle($range)->applyFromArray(self::BORDER + [
            'font' => $font,
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
    }

    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $row
     */
    private function writeDataRow(Worksheet $sheet, array $report, array $row, int $rowNumber, int $startColumn): void
    {
        $column = $startColumn;
        foreach ($report['columns'] as $index => $definition) {
            $cell = $row['cells'][$index];
            $span = $definition['span'] ?? 1;
            $from = Coordinate::stringFromColumnIndex($column).$rowNumber;
            $to = Coordinate::stringFromColumnIndex($column + $span - 1).$rowNumber;
            if ($span > 1) {
                $sheet->mergeCells($from.':'.$to);
            }
            $sheet->setCellValue($from, $cell['value']);
            $style = [
                'font' => ['name' => 'Times New Roman', 'size' => $report['type'] === 'external' ? 10 : 11],
                'alignment' => [
                    'horizontal' => $cell['type'] === 'remark'
                        ? Alignment::HORIZONTAL_LEFT
                        : Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                ...self::BORDER,
            ];
            if (in_array($cell['type'], ['plan', 'future_plan'], true)) {
                $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D9D9D9']];
                $style['font'] = ['name' => 'Arial', 'size' => 14, 'color' => ['rgb' => $cell['late'] ? 'FF0000' : '000000']];
            } elseif (in_array($cell['type'], ['actual', 'last_date'], true)) {
                $style['font'] = ['name' => 'Arial', 'size' => 14, 'color' => ['rgb' => '000000']];
                if ($cell['type'] === 'last_date' && $cell['late']) {
                    $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFC000']];
                }
            } elseif ($cell['type'] === 'instrument_no') {
                $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '8DB4E3']];
            } elseif ($cell['type'] === 'department') {
                $key = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $cell['value'])));
                $fill = $report['settings']['department_colors'][$key] ?? $report['settings']['department_colors']['default'] ?? '#00B0F0';
                $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ltrim($fill, '#')]];
            } elseif ($cell['type'] === 'plant') {
                $key = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) $cell['value'])));
                $fill = $report['settings']['plant_colors'][$key] ?? '#FFFFFF';
                if ($report['type'] === 'internal') {
                    $style['font'] = ['name' => 'Arial', 'size' => 10];
                } else {
                    $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => ltrim($fill, '#')]];
                }
            } elseif ($cell['type'] === 'remark' && mb_strtolower(trim((string) $cell['value'])) === 'rusak') {
                $style['font']['color'] = ['rgb' => 'FF0000'];
            } elseif ($cell['type'] === 'certificate_no') {
                $style['fill'] = ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2DBDB']];
            }
            $sheet->getStyle($from.':'.$to)->applyFromArray($style);
            $column += $span;
        }
        $sheet->getRowDimension($rowNumber)->setRowHeight(match ($report['type']) {
            'internal' => 20.4,
            'external' => 24,
            default => 30,
        });
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeFooter(Worksheet $sheet, array $report, int $startRow, int $startColumn, string $lastColumn): void
    {
        $lastIndex = Coordinate::columnIndexFromString($lastColumn);
        $widths = $this->expandedColumnWidths($report['columns']);
        $totalWidth = array_sum($widths);
        $boundaries = [];
        foreach ([0.4, 0.6, 0.8] as $portion) {
            $runningWidth = 0.0;
            $boundary = $startColumn;
            foreach ($widths as $index => $width) {
                $runningWidth += $width;
                if ($runningWidth >= $totalWidth * $portion) {
                    $boundary = $startColumn + $index;
                    break;
                }
            }
            $boundaries[] = min($lastIndex - (2 - count($boundaries)), $boundary);
        }

        [$noteEndIndex, $controlledEndIndex, $monitorEndIndex] = $boundaries;
        $noteStart = Coordinate::stringFromColumnIndex($startColumn);
        $noteEnd = Coordinate::stringFromColumnIndex($noteEndIndex);
        $controlledStart = Coordinate::stringFromColumnIndex($noteEndIndex + 1);
        $controlledEnd = Coordinate::stringFromColumnIndex($controlledEndIndex);
        $monitorStart = Coordinate::stringFromColumnIndex($controlledEndIndex + 1);
        $monitorEnd = Coordinate::stringFromColumnIndex($monitorEndIndex);
        $lastRow = $startRow + 4;
        $noteRange = "{$noteStart}{$startRow}:{$noteEnd}{$lastRow}";
        $sheet->mergeCells($noteRange);
        $sheet->setCellValue("{$noteStart}{$startRow}", $report['footer']['note']);
        $sheet->getStyle($noteRange)->applyFromArray(self::BORDER + [
            'font' => ['name' => 'Times New Roman', 'size' => 11, 'bold' => true, 'italic' => true],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_TOP,
                'indent' => 1,
            ],
        ]);
        for ($offset = 0; $offset <= 4; $offset++) {
            $row = $startRow + $offset;
            $sheet->getRowDimension($row)->setRowHeight(18);
        }
        $this->mergeFooter($sheet, "{$controlledStart}{$startRow}:{$controlledEnd}{$lastRow}", $report['footer']['controlled']);
        $this->mergeFooter($sheet, "{$monitorStart}{$startRow}:{$monitorEnd}{$lastRow}", $report['footer']['monitoring']);
        $this->mergeFooter($sheet, Coordinate::stringFromColumnIndex($monitorEndIndex + 1).$startRow.':'.$lastColumn.$lastRow, $report['footer']['quality']);
    }

    private function mergeFooter(Worksheet $sheet, string $range, string $value): void
    {
        [$from] = explode(':', $range);
        $sheet->mergeCells($range);
        $sheet->setCellValue($from, $value);
        $sheet->getStyle($range)->applyFromArray(self::BORDER + [
            'font' => ['name' => 'Times New Roman', 'size' => 11],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);
    }

    private function setColumnWidths(Worksheet $sheet, array $columns, int $startColumn): void
    {
        foreach ($this->expandedColumnWidths($columns) as $offset => $width) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($startColumn + $offset))->setWidth($width);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $columns
     * @return array<int, float>
     */
    private function expandedColumnWidths(array $columns): array
    {
        $widths = [];
        foreach ($columns as $definition) {
            $span = $definition['span'] ?? 1;
            for ($offset = 0; $offset < $span; $offset++) {
                $widths[] = (float) ($definition['widths'][$offset] ?? ((float) $definition['width'] / $span));
            }
        }

        return $widths;
    }

    private function lastColumn(array $columns, int $startColumn): string
    {
        $last = $startColumn;
        foreach ($columns as $definition) {
            $last += $definition['span'] ?? 1;
        }

        return Coordinate::stringFromColumnIndex($last - 1);
    }

    private function monthName(int $month, bool $uppercase = false): string
    {
        $name = $uppercase
            ? match ($month) {
                1 => 'JAN',
                2 => 'FEB',
                3 => 'MARET',
                4 => 'APR',
                5 => 'MAY',
                6 => 'JUN',
                7 => 'JUL',
                8 => 'AGU',
                9 => 'SEP',
                10 => 'OKT',
                11 => 'NOV',
                default => 'DES',
            }
        : match ($month) {
            1 => 'Jan',
            2 => 'Feb',
            3 => 'Mar',
            4 => 'Apr',
            5 => 'May',
            6 => 'Jun',
            7 => 'Jul',
            8 => 'Aug',
            9 => 'Sep',
            10 => 'Oct',
            11 => 'Nov',
            default => 'Dec',
        };

        return $name;
    }
}
