<?php

namespace App\Exports;

use App\Models\SchWipHeader;
use App\Support\ScheduleNumberFormatter;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

class SchWipExport implements FromView, ShouldAutoSize, WithDrawings, WithEvents
{
    public function __construct(
        private readonly SchWipHeader $header,
        private readonly array $stockIndicators,
    ) {}

    public function view(): View
    {
        return view('sch-wip.export', [
            'header' => $this->header,
            'stockIndicators' => $this->stockIndicators,
        ]);
    }

    public function drawings(): array
    {
        $directory = storage_path('app/qr');
        $path = $directory.DIRECTORY_SEPARATOR.$this->header->wip_id.'.png';

        if (! File::exists($path)) {
            File::ensureDirectoryExists($directory);

            Builder::create()
                ->writer(new PngWriter)
                ->data((string) $this->header->wip_id)
                ->size(300)
                ->margin(5)
                ->build()
                ->saveToFile($path);
        }

        $drawing = new Drawing;
        $drawing->setName('QR '.$this->header->wip_id);
        $drawing->setDescription('QR code '.$this->header->wip_id);
        $drawing->setPath($path);
        $drawing->setHeight(110);
        $drawing->setCoordinates('X1');

        return [$drawing];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $lastRow = $sheet->getHighestRow();

                $sheet->getPageSetup()
                    ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                    ->setFitToWidth(1)
                    ->setFitToHeight(0);
                $sheet->getPageSetup()->setFitToPage(true);

                $sheet->getStyle("A6:W{$lastRow}")->applyFromArray([
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => 'FFB7B7B7'],
                        ],
                    ],
                ]);
                $sheet->getStyle("S7:S{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode(ScheduleNumberFormatter::excelFormatCode());
                $sheet->getStyle("V7:W{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode(ScheduleNumberFormatter::excelFormatCode(signed: true));

                $sheet->getStyle('A6:W6')->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFE5E7EB'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                $sheet->getStyle('A1:W1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 16],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_LEFT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
                $sheet->getStyle('A2:W3')->applyFromArray([
                    'font' => ['size' => 11],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_LEFT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                $sheet->getRowDimension(1)->setRowHeight(84);
                $sheet->getRowDimension(2)->setRowHeight(22);
                $sheet->getRowDimension(3)->setRowHeight(22);
                $sheet->getRowDimension(4)->setRowHeight(12);
                $sheet->getRowDimension(5)->setRowHeight(12);
                $sheet->getRowDimension(6)->setRowHeight(28);
            },
        ];
    }
}
