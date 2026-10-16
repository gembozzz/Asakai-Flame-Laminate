<?php

namespace App\Exports\Concerns;

use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

trait ReportHeader
{
    protected string $reportTitle;

    protected string $startDate;

    protected string $endDate;

    protected string $printedBy;

    protected CarbonImmutable $printedAt;

    protected bool $hasReportData;

    protected function initializeReportHeader(
        string $reportTitle,
        string $startDate,
        string $endDate,
        string $printedBy,
        CarbonImmutable $printedAt,
        bool $hasReportData
    ): void {
        $this->reportTitle = $reportTitle;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->printedBy = $printedBy;
        $this->printedAt = $printedAt;
        $this->hasReportData = $hasReportData;
    }

    public function startCell(): string
    {
        return 'A5';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastColumn = Coordinate::stringFromColumnIndex(count($this->headings()));
                $lastDataRow = max(5, $sheet->getHighestRow());

                $sheet->setCellValue('A1', 'PT. INOAC POLYTECHNO INDONESIA');
                $sheet->setCellValue('A2', 'FLAME LAMINATE - KARAWANG PLANT');
                $sheet->mergeCells("B1:{$lastColumn}2");
                $sheet->setCellValue('B1', $this->reportTitle);
                $sheet->mergeCells("A3:{$lastColumn}3");
                $sheet->setCellValue('A3', $this->reportPeriodText());

                $sheet->getStyle('A1:A2')->getFont()->setBold(true)->setSize(10);
                $sheet->getStyle("B1:{$lastColumn}2")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 16],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);
                $sheet->getStyle("A1:{$lastColumn}3")->getAlignment()
                    ->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle("A3:{$lastColumn}3")->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_LEFT);

                $sheet->getRowDimension(1)->setRowHeight(24);
                $sheet->getRowDimension(2)->setRowHeight(24);
                $sheet->getRowDimension(3)->setRowHeight(22);
                $sheet->getRowDimension(4)->setRowHeight(12);
                $sheet->getRowDimension(5)->setRowHeight(28);

                $sheet->getStyle("A5:{$lastColumn}{$lastDataRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => 'FFB7B7B7'],
                        ],
                    ],
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_TOP,
                        'wrapText' => true,
                    ],
                ]);
                $sheet->getStyle("A5:{$lastColumn}5")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFE5E7EB'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);

                if (! $this->hasReportData) {
                    $sheet->mergeCells("A6:{$lastColumn}6");
                    $sheet->setCellValue('A6', 'Tidak ada data pada periode ini');
                    $sheet->getStyle("A6:{$lastColumn}6")->applyFromArray([
                        'borders' => [
                            'allBorders' => [
                                'borderStyle' => Border::BORDER_THIN,
                                'color' => ['argb' => 'FFB7B7B7'],
                            ],
                        ],
                        'alignment' => [
                            'horizontal' => Alignment::HORIZONTAL_CENTER,
                            'vertical' => Alignment::VERTICAL_CENTER,
                        ],
                    ]);
                    $lastDataRow = 6;
                } else {
                    $totals = $this->reportTotals($sheet, 6, $lastDataRow);

                    if ($totals !== null) {
                        $lastDataRow++;
                        foreach ($totals as $index => $value) {
                            if ($value !== null) {
                                $cell = Coordinate::stringFromColumnIndex($index + 1).$lastDataRow;
                                $sheet->setCellValue($cell, $value);
                            }
                        }

                        $sheet->getStyle("A{$lastDataRow}:{$lastColumn}{$lastDataRow}")->applyFromArray([
                            'font' => ['bold' => true],
                            'borders' => [
                                'allBorders' => [
                                    'borderStyle' => Border::BORDER_THIN,
                                    'color' => ['argb' => 'FFB7B7B7'],
                                ],
                            ],
                            'alignment' => [
                                'vertical' => Alignment::VERTICAL_CENTER,
                                'wrapText' => true,
                            ],
                        ]);
                        $sheet->getStyle("A{$lastDataRow}:{$lastColumn}{$lastDataRow}")
                            ->getFill()->setFillType(Fill::FILL_SOLID)
                            ->getStartColor()->setARGB('FFF3F4F6');

                        foreach ($this->columnFormats() as $column => $format) {
                            $sheet->getStyle("{$column}{$lastDataRow}")
                                ->getNumberFormat()->setFormatCode($format);
                        }
                    }
                }

                $sheet->freezePane('A6');
                $sheet->getPageSetup()
                    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                    ->setPaperSize(PageSetup::PAPERSIZE_A4)
                    ->setFitToWidth(1)
                    ->setFitToHeight(0)
                    ->setFitToPage(true)
                    ->setHorizontalCentered(true)
                    ->setRowsToRepeatAtTopByStartAndEnd(5, 5);
                $sheet->getPageMargins()
                    ->setTop(0.2)
                    ->setBottom(0.2)
                    ->setLeft(0.2)
                    ->setRight(0.2)
                    ->setHeader(0.1)
                    ->setFooter(0.1);
                $sheet->getHeaderFooter()->setOddFooter(
                    '&LDicetak: '.$this->printedAt->format('d/m/Y H:i').' oleh '.$this->printedBy
                    .'&RHalaman &P dari &N'
                );
                $sheet->getPageSetup()->setPrintArea("A1:{$lastColumn}{$lastDataRow}");

                for ($column = 1; $column <= count($this->headings()); $column++) {
                    $dimension = $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column));
                    $dimension->setAutoSize(true);
                }

                $sheet->calculateColumnWidths();

                for ($column = 1; $column <= count($this->headings()); $column++) {
                    $dimension = $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column));
                    if ($dimension->getWidth() > 44) {
                        $dimension->setAutoSize(false);
                        $dimension->setWidth(44);
                    }
                }
            },
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    protected function reportTotals(Worksheet $sheet, int $firstDataRow, int $lastDataRow): ?array
    {
        return null;
    }

    protected function reportPeriodText(): string
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $this->startDate, 'Asia/Jakarta')->locale('id');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $this->endDate, 'Asia/Jakarta')->locale('id');

        if ($this->startDate === $this->endDate) {
            $weekday = str_replace('Jumat', "Jum'at", $start->translatedFormat('l'));

            return mb_strtoupper("HARI / TANGGAL : {$weekday} / ".$start->translatedFormat('j F Y'), 'UTF-8');
        }

        return mb_strtoupper(
            'PERIODE : '.$start->translatedFormat('j F Y').' s/d '.$end->translatedFormat('j F Y'),
            'UTF-8'
        );
    }
}
