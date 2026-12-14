<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Drawing as SharedDrawing;
use PhpOffice\PhpSpreadsheet\Shared\Font as SharedFont;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Pdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Throwable;

class CalibrationScheduleWorkbook
{
    private const TEMPLATE_PATH = 'LIST ALAT UKUR 2027.xlsx';
    private const A3_LANDSCAPE_WIDTH_POINTS = 1190.55;
    private const A3_LANDSCAPE_HEIGHT_POINTS = 841.89;
    private const PDF_PAGE_MARGIN_POINTS = 10.8;
    private const PDF_POINTS_PER_PIXEL = 0.75;
    private const PDF_HEIGHT_SAFETY_RATIO = 0.63;
    private const PDF_DRAWING_WIDTH_SAFETY_RATIO = 0.9;

    public function downloadExcel(string $type, int $year, array $rows, string $filename): BinaryFileResponse
    {
        $spreadsheet = $this->build($type, $year, $rows);
        $path = tempnam(sys_get_temp_dir(), 'calibration-report-');
        if ($path === false) {
            throw new RuntimeException('Tidak dapat menyiapkan file export kalibrasi.');
        }

        (new Xlsx($spreadsheet))->save($path);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function downloadPdf(string $type, int $year, array $rows, string $filename): BinaryFileResponse
    {
        $spreadsheet = $this->build($type, $year, $rows);
        $sheet = $spreadsheet->getActiveSheet();
        $this->preparePdfLayout($sheet, count($rows));
        $this->preparePdfDrawings($sheet);
        $pdfScale = $this->scaleForPdf($spreadsheet, $sheet);
        $path = tempnam(sys_get_temp_dir(), 'calibration-report-');
        if ($path === false) {
            throw new RuntimeException('Tidak dapat menyiapkan file PDF kalibrasi.');
        }

        try {
            $writer = new Dompdf($spreadsheet);
            $writer->setSheetIndex(0);
            $writer->setEditHtmlCallback(function (string $html) use ($pdfScale): string {
                $columnWidths = $this->pdfColumnWidthStyles($html);
                $html = str_replace(
                    '</style>',
                    '@page page0 { margin: 0.15in; } body { margin: 0; padding: 0; } table.sheet0 { width: 100%; table-layout: fixed; }'
                        .$columnWidths['styles'].'</style>',
                    $html,
                );
                $html = preg_replace_callback(
                    '~<td\b[^>]*>~i',
                    static function (array $match) use ($columnWidths): string {
                        $tag = preg_replace_callback(
                            '~\bwidth\s*:\s*([\d.]+)pt\b~i',
                            static function (array $widthMatch) use ($columnWidths): string {
                                $widthPercent = number_format(
                                    ((float) $widthMatch[1] / $columnWidths['total']) * 100,
                                    6,
                                    '.',
                                    '',
                                );

                                return 'width:'.$widthPercent.'%';
                            },
                            $match[0],
                        );
                        if ($tag === null) {
                            throw new RuntimeException('Kolom PDF kalibrasi tidak dapat disiapkan.');
                        }

                        return $tag;
                    },
                    $html,
                );
                if ($html === null) {
                    throw new RuntimeException('Kolom PDF kalibrasi tidak dapat disiapkan.');
                }

                $html = $this->addPdfDocumentLabel($html, 6, 'F-PP05-01', $pdfScale, 8);

                return $this->addPdfDocumentLabel($html, 8, '1 / 1', $pdfScale, 5);
            });
            $writer->save($path);
        } catch (Throwable $exception) {
            if (is_file($path)) {
                unlink($path);
            }
            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return response()->file($path, ['Content-Type' => 'application/pdf'])
            ->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $filename)
            ->deleteFileAfterSend();
    }

    public function build(string $type, int $year, array $rows): Spreadsheet
    {
        if (! in_array($type, ['internal', 'external', 'master'], true)) {
            throw new InvalidArgumentException('Tipe schedule kalibrasi tidak dikenal.');
        }

        $sheetName = $type === 'internal' ? 'INTERNAL' : 'EXTERNAL';
        $templatePath = base_path(self::TEMPLATE_PATH);
        if (! is_file($templatePath)) {
            throw new RuntimeException('Template LIST ALAT UKUR 2027.xlsx tidak ditemukan.');
        }

        $spreadsheet = IOFactory::load($templatePath);
        $sheet = $spreadsheet->getSheetByName($sheetName);
        if (! $sheet) {
            throw new RuntimeException("Sheet {$sheetName} tidak ditemukan pada template kalibrasi.");
        }

        $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($sheet));
        for ($index = $spreadsheet->getSheetCount() - 1; $index >= 0; $index--) {
            if ($spreadsheet->getSheet($index) !== $sheet) {
                $spreadsheet->removeSheetByIndex($index);
            }
        }

        $internal = $sheetName === 'INTERNAL';
        $lastDataRow = $internal ? 213 : 116;
        $footerRow = $lastDataRow + 2;
        $dataCapacity = $lastDataRow - 12;

        if (count($rows) > $dataCapacity) {
            $extraRows = count($rows) - $dataCapacity;
            $this->insertDataRows($sheet, $lastDataRow, $footerRow, $extraRows, $internal ? 'AK' : 'AL');
            $lastDataRow += $extraRows;
        }

        $this->clearRows($sheet, $internal ? 'AJ' : 'AK', 13, $lastDataRow);
        $sheet->setCellValue('AD2', 'Date   : '.CarbonImmutable::now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y'));
        $sheet->setCellValue(
            'B6',
            match ($type) {
                'internal' => "SCHEDULE INTERNAL  KALIBRASI DIMENSIONAL &  MASSA TAHUN {$year}",
                'master' => "SCHEDULE KALIBRASI MASTER ALAT TAHUN {$year}",
                default => "SCHEDULE KALIBRASI GAYA, SUHU, TEKANAN &  KEKERASAN TAHUN {$year}",
            },
        );

        if ($internal) {
            $sheet->setCellValue('L10', $year);
        } else {
            $sheet->setCellValue('K10', $year - 1);
            $sheet->setCellValue('L10', $year);
            $sheet->setCellValue('AJ10', $year + 1);
        }

        foreach ($rows as $offset => $row) {
            $targetRow = 13 + $offset;
            $this->writeRow($sheet, $targetRow, $row, $internal);
        }

        foreach ([11, 12] as $headerRow) {
            $sheet->getRowDimension($headerRow)->setVisible(true);
        }

        $firstUnusedRow = 13 + count($rows);
        $unusedRowCount = max(0, $lastDataRow - $firstUnusedRow + 1);
        if ($unusedRowCount > 0) {
            $sheet->removeRow($firstUnusedRow, $unusedRowCount);
            $lastDataRow -= $unusedRowCount;
        }

        $lastColumn = $internal ? 'AK' : 'AL';
        if ($internal) {
            $sheet->getPageSetup()->setPrintArea("B1:{$lastColumn}".($lastDataRow + 8));
        } else {
            $sheet->getPageSetup()->setPrintArea("B1:{$lastColumn}".($lastDataRow + 6));
        }
        $sheet->getPageSetup()
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight(1);

        $autoFilter = $sheet->getAutoFilter();
        foreach (array_keys($autoFilter->getColumns()) as $column) {
            $autoFilter->clearColumn((string) $column);
        }
        $sheet->setAutoFilter("B10:{$lastColumn}{$lastDataRow}");

        $this->removeColumnsOutsidePrintArea($sheet);

        return $spreadsheet;
    }

    private function preparePdfLayout(Worksheet $sheet, int $dataRowCount): void
    {
        $internal = $sheet->getTitle() === 'INTERNAL';
        $footerRows = $internal ? 8 : 6;
        $printArea = $sheet->getPageSetup()->getPrintArea();
        if (! preg_match('/^B\d+:([A-Z]+)(\d+)$/', $printArea, $matches)) {
            throw new RuntimeException('Area cetak template kalibrasi tidak valid untuk PDF.');
        }

        $lastDataRow = (int) $matches[2] - $footerRows;
        $firstUnusedRow = 13 + $dataRowCount;
        $unusedRowCount = max(0, $lastDataRow - $firstUnusedRow + 1);
        if ($unusedRowCount > 0) {
            $sheet->removeRow($firstUnusedRow, $unusedRowCount);
        }
        $lastPrintRow = (int) $matches[2] - $unusedRowCount;
        for ($row = 13; $row <= $lastPrintRow; $row++) {
            $sheet->getRowDimension($row)->setVisible(true);
        }

        $sheet->getPageSetup()->setPrintArea('A1:'.$matches[1].$lastPrintRow);
        $sheet->mergeCells('AD2:'.$matches[1].'2');
    }

    private function scaleForPdf(Spreadsheet $spreadsheet, Worksheet $sheet): float
    {
        $pageSetup = $sheet->getPageSetup();
        if ($pageSetup->getPaperSize() !== PageSetup::PAPERSIZE_A3
            || $pageSetup->getOrientation() !== PageSetup::ORIENTATION_LANDSCAPE) {
            throw new RuntimeException('Template kalibrasi harus menggunakan kertas A3 landscape untuk PDF.');
        }

        if (! preg_match('/^A\d+:([A-Z]+)(\d+)$/', $pageSetup->getPrintArea(), $matches)) {
            throw new RuntimeException('Area cetak template kalibrasi tidak valid untuk PDF.');
        }

        $lastColumn = Coordinate::columnIndexFromString($matches[1]);
        $lastRow = (int) $matches[2];
        $defaultFont = $spreadsheet->getDefaultStyle()->getFont();
        $defaultColumnWidth = SharedFont::getDefaultColumnWidthByFont($defaultFont);
        $approvalPanelColumn = $sheet->getTitle() === 'INTERNAL' ? 'AC' : 'AD';
        $approvalPanelColumnIndex = Coordinate::columnIndexFromString($approvalPanelColumn);
        $tableWidthPoints = 0.0;
        $approvalPanelWidthPoints = 0.0;
        for ($columnIndex = 1; $columnIndex <= $lastColumn; $columnIndex++) {
            $column = Coordinate::stringFromColumnIndex($columnIndex);
            $columnWidth = $sheet->getColumnDimension($column)->getWidth();
            if ($columnWidth < 0) {
                $columnWidth = $defaultColumnWidth;
            }
            $columnWidthPoints = SharedDrawing::cellDimensionToPixels($columnWidth, $defaultFont)
                * self::PDF_POINTS_PER_PIXEL;
            $tableWidthPoints += $columnWidthPoints;
            if ($columnIndex >= $approvalPanelColumnIndex) {
                $approvalPanelWidthPoints += $columnWidthPoints;
            }
        }
        if ($tableWidthPoints <= 0) {
            throw new RuntimeException('Lebar area cetak template kalibrasi tidak valid untuk PDF.');
        }

        $defaultRowHeight = $sheet->getDefaultRowDimension()->getRowHeight();
        if ($defaultRowHeight <= 0) {
            $defaultRowHeight = SharedFont::getDefaultRowHeightByFont($defaultFont);
        }

        $tableHeight = 0.0;
        for ($row = 1; $row <= $lastRow; $row++) {
            $dimension = $sheet->getRowDimension($row);
            if (! $dimension->getVisible()) {
                continue;
            }

            $rowHeight = $dimension->getRowHeight();
            $tableHeight += $rowHeight > 0 ? $rowHeight : $defaultRowHeight;
        }

        $availableHeight = self::A3_LANDSCAPE_HEIGHT_POINTS - (2 * self::PDF_PAGE_MARGIN_POINTS);
        $scale = min(1.0, ($availableHeight * self::PDF_HEIGHT_SAFETY_RATIO) / $tableHeight);
        if ($scale <= 0) {
            throw new RuntimeException('Skala cetak template kalibrasi tidak valid untuk PDF.');
        }

        for ($columnIndex = 1; $columnIndex <= $lastColumn; $columnIndex++) {
            $column = Coordinate::stringFromColumnIndex($columnIndex);
            $dimension = $sheet->getColumnDimension($column);
            if ($dimension->getWidth() >= 0) {
                $dimension->setWidth($dimension->getWidth() * $scale);
            }
        }

        $sheet->getDefaultRowDimension()->setRowHeight($defaultRowHeight * $scale);
        for ($row = 1; $row <= $lastRow; $row++) {
            $dimension = $sheet->getRowDimension($row);
            if ($dimension->getRowHeight() > 0) {
                $dimension->setRowHeight($dimension->getRowHeight() * $scale);
            }
        }

        $scaledFonts = [];
        foreach ($spreadsheet->getCellXfCollection() as $style) {
            $font = $style->getFont();
            $fontId = spl_object_id($font);
            if (isset($scaledFonts[$fontId])) {
                continue;
            }
            $scaledFonts[$fontId] = true;
            if ($font->getSize() > 0) {
                $font->setSize($font->getSize() * $scale);
            }
        }

        foreach ($sheet->getDrawingCollection() as $drawing) {
            $width = $drawing->getWidth();
            $height = $drawing->getHeight();
            $drawingScale = $scale;
            if ($drawing->getCoordinates() === $approvalPanelColumn.'3') {
                if ($width <= 0 || $approvalPanelWidthPoints <= 0) {
                    throw new RuntimeException('Gambar persetujuan kalibrasi tidak dapat diukur untuk PDF.');
                }

                $availableWidth = self::A3_LANDSCAPE_WIDTH_POINTS - (2 * self::PDF_PAGE_MARGIN_POINTS);
                $approvalPanelMaxScale = ($availableWidth * $approvalPanelWidthPoints / $tableWidthPoints)
                    / (($width + $drawing->getOffsetX()) * self::PDF_POINTS_PER_PIXEL)
                    * self::PDF_DRAWING_WIDTH_SAFETY_RATIO;
                $drawingScale = min($scale, $approvalPanelMaxScale);
            }
            $resizeProportional = $drawing->getResizeProportional();
            $drawing->setResizeProportional(false)
                ->setWidthAndHeight(
                    (int) round($width * $drawingScale),
                    (int) round($height * $drawingScale),
                )
                ->setOffsetX((int) round($drawing->getOffsetX() * $drawingScale))
                ->setOffsetY((int) round($drawing->getOffsetY() * $drawingScale))
                ->setResizeProportional($resizeProportional);
        }

        return $scale;
    }

    private function pdfColumnWidthStyles(string $html): array
    {
        $count = preg_match_all(
            '~table\.sheet0\s+col\.col(\d+)\s*\{\s*width:\s*([\d.]+)pt\s*\}~i',
            $html,
            $matches,
            PREG_SET_ORDER,
        );
        if ($count === false || $count === 0) {
            throw new RuntimeException('Lebar kolom template kalibrasi tidak dapat disiapkan untuk PDF.');
        }

        $totalWidth = array_sum(array_map(
            static fn (array $match): float => (float) $match[2],
            $matches,
        ));
        if ($totalWidth <= 0) {
            throw new RuntimeException('Lebar kolom template kalibrasi tidak valid untuk PDF.');
        }

        $styles = [];
        foreach ($matches as $match) {
            $widthPercent = number_format(((float) $match[2] / $totalWidth) * 100, 6, '.', '');
            $styles[] = 'table.sheet0 col.col'.$match[1].' { width:'.$widthPercent.'% !important; }';
        }

        return [
            'total' => $totalWidth,
            'styles' => implode(' ', $styles),
        ];
    }

    private function addPdfDocumentLabel(
        string $html,
        int $row,
        string $label,
        float $scale,
        int $widthPercent,
    ): string {
        $rowClass = 'row'.($row - 1);
        $pattern = '~(<tr class="'.preg_quote($rowClass, '~').'">.*?<td class="column1[^"]*"[^>]*colspan="[0-9]+"[^>]*)>(.*?)</td>~s';
        if (! preg_match($pattern, $html)) {
            throw new RuntimeException('Label dokumen kalibrasi tidak dapat disiapkan untuk PDF.');
        }

        $fontSize = number_format(14 * $scale, 2, '.', '');
        $html = preg_replace_callback(
            $pattern,
            static function (array $parts) use ($label, $widthPercent, $fontSize): string {
                $labelWidth = $widthPercent;
                $titleWidth = 100 - ($labelWidth * 2);
                $cellStyle = 'border:0;padding:0;margin:0;vertical-align:middle;';

                return $parts[1].'><table style="width:100%;border-collapse:collapse;border:0;"><tr>'
                    .'<td style="width:'.$labelWidth.'%;'.$cellStyle.'font-family:Times New Roman;font-size:'
                    .$fontSize.'pt;font-weight:bold;line-height:1;text-align:center;white-space:nowrap;">'
                    .htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                    .'</td><td style="width:'.$titleWidth.'%;'.$cellStyle.'text-align:center;">'
                    .$parts[2]
                    .'</td><td style="width:'.$labelWidth.'%;'.$cellStyle.'"></td>'
                    .'</tr></table></td>';
            },
            $html,
            1,
        );

        if ($html === null) {
            throw new RuntimeException('Label dokumen kalibrasi tidak dapat disiapkan untuk PDF.');
        }

        return $html;
    }

    private function preparePdfDrawings(Worksheet $sheet): void
    {
        preg_match('/:\$?([A-Z]+)\$?\d+/', $sheet->getPageSetup()->getPrintArea(), $printAreaEnd);
        if (! isset($printAreaEnd[1])) {
            throw new RuntimeException('Area cetak template kalibrasi tidak valid.');
        }
        $lastPrintColumn = Coordinate::columnIndexFromString($printAreaEnd[1]);
        $internal = $sheet->getTitle() === 'INTERNAL';
        $panelCoordinate = $internal ? 'AC3' : 'AD3';
        $panelImage = resource_path(
            'images/'.($internal
                ? 'calibration-internal-approval.png'
                : 'calibration-external-approval.png'),
        );
        $drawings = $sheet->getDrawingCollection();

        if ($internal) {
            $signatureKeys = [];
            foreach ($drawings as $key => $drawing) {
                if ($drawing instanceof Drawing
                    && in_array($drawing->getCoordinates(), ['AC4', 'AF4'], true)) {
                    $signatureKeys[] = $key;
                }
            }
            foreach ($signatureKeys as $key) {
                $drawings->offsetUnset($key);
            }
        }

        foreach ($drawings as $key => $drawing) {
            if (! $drawing instanceof Drawing || strtolower($drawing->getExtension()) !== 'emf') {
                continue;
            }

            [$column] = Coordinate::coordinateFromString($drawing->getCoordinates());
            if (Coordinate::columnIndexFromString($column) > $lastPrintColumn) {
                $sheet->getDrawingCollection()->offsetUnset($key);

                continue;
            }

            if ($drawing->getCoordinates() !== $panelCoordinate || ! is_file($panelImage)) {
                throw new RuntimeException('Gambar EMF pada area cetak template kalibrasi tidak dapat diproses.');
            }

            $width = $drawing->getWidth();
            $height = $drawing->getHeight();
            $resizeProportional = $drawing->getResizeProportional();
            $drawing->setPath($panelImage)
                ->setResizeProportional(false)
                ->setWidthAndHeight($width, $height)
                ->setResizeProportional($resizeProportional);
        }

        $this->removeColumnsOutsidePrintArea($sheet);
    }

    private function removeColumnsOutsidePrintArea(Worksheet $sheet): void
    {
        if (! preg_match('/:\$?([A-Z]+)\$?\d+$/', $sheet->getPageSetup()->getPrintArea(), $matches)) {
            throw new RuntimeException('Area cetak template kalibrasi tidak valid.');
        }

        $lastPrintColumn = Coordinate::columnIndexFromString($matches[1]);
        foreach ($sheet->getDrawingCollection() as $key => $drawing) {
            [$column] = Coordinate::coordinateFromString($drawing->getCoordinates());
            if (Coordinate::columnIndexFromString($column) > $lastPrintColumn) {
                $sheet->getDrawingCollection()->offsetUnset($key);
            }
        }

        $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestColumn());
        if ($highestColumn > $lastPrintColumn) {
            $sheet->removeColumn(
                Coordinate::stringFromColumnIndex($lastPrintColumn + 1),
                $highestColumn - $lastPrintColumn,
            );
        }
    }

    private function clearRows(Worksheet $sheet, string $lastColumn, int $startRow, int $endRow): void
    {
        for ($row = $startRow; $row <= $endRow; $row++) {
            for ($column = 2; $column <= Coordinate::columnIndexFromString($lastColumn); $column++) {
                $coordinate = Coordinate::stringFromColumnIndex($column).$row;
                if ($this->isMergedCellInterior($sheet, $coordinate)) {
                    continue;
                }
                $sheet->setCellValue($coordinate, null);
            }
        }
    }

    private function writeRow(Worksheet $sheet, int $targetRow, array $row, bool $internal): void
    {
        $fields = [
            'B' => $row[0] ?? null,
            'D' => $row[1] ?? null,
            'E' => $row[2] ?? null,
            'F' => $row[3] ?? null,
            'G' => $row[4] ?? null,
            'H' => $row[5] ?? null,
            'I' => $row[6] ?? null,
            'J' => $row[7] ?? null,
        ];

        if ($internal) {
            $fields['K'] = 'OK';
        } else {
            $date = $row[8] ?? null;
            $fields['K'] = $date ? CarbonImmutable::parse($date)->toDate() : null;
        }

        foreach ($fields as $column => $value) {
            $sheet->setCellValue($column.$targetRow, $value);
        }

        for ($monthOffset = 0; $monthOffset < 24; $monthOffset++) {
            $column = Coordinate::stringFromColumnIndex(12 + $monthOffset);
            $coordinate = $column.$targetRow;
            $this->writeScheduleCell($sheet, $coordinate, $row[9 + $monthOffset] ?? null);
        }

        if ($internal) {
            $sheet->setCellValue('AJ'.$targetRow, $row[33] ?? null);
        } else {
            $this->writeScheduleCell($sheet, 'AJ'.$targetRow, $row[33] ?? null);
            $sheet->setCellValue('AK'.$targetRow, $row[34] ?? null);
        }
    }

    private function writeScheduleCell(Worksheet $sheet, string $coordinate, mixed $value): void
    {
        $sheet->setCellValue($coordinate, $value);
        if ($value === 'o') {
            $sheet->getStyle($coordinate)->getFont()->setName('Castellar')->setSize(20);
        }
    }

    private function isMergedCellInterior(Worksheet $sheet, string $coordinate): bool
    {
        foreach ($sheet->getMergeCells() as $mergedRange) {
            preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/', $mergedRange, $match);
            if (! $match || $coordinate === $match[1].$match[2]) {
                continue;
            }
            [$column, $row] = Coordinate::coordinateFromString($coordinate);
            $columnIndex = Coordinate::columnIndexFromString($column);
            $startColumnIndex = Coordinate::columnIndexFromString($match[1]);
            $endColumnIndex = Coordinate::columnIndexFromString($match[3]);
            if ((int) $row >= (int) $match[2]
                && (int) $row <= (int) $match[4]
                && $columnIndex >= $startColumnIndex
                && $columnIndex <= $endColumnIndex) {
                return true;
            }
        }

        return false;
    }

    private function insertDataRows(Worksheet $sheet, int $lastDataRow, int $footerRow, int $extraRows, string $lastColumn): void
    {
        $sheet->insertNewRowBefore($footerRow, $extraRows);
        $styleRange = 'B'.$lastDataRow.':'.$lastColumn.$lastDataRow;
        for ($row = $lastDataRow + 1; $row <= $lastDataRow + $extraRows; $row++) {
            $sheet->duplicateStyle($sheet->getStyle($styleRange), 'B'.$row.':'.$lastColumn.$row);
            $sheet->getRowDimension($row)->setRowHeight($sheet->getRowDimension($lastDataRow)->getRowHeight());
        }
    }
}
