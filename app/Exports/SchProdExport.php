<?php

namespace App\Exports;

use App\Support\ScheduleNumberFormatter;
use App\Support\ScheduleQrCode;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class SchProdExport implements FromView, ShouldAutoSize, WithDrawings, WithEvents
{
    public function __construct(
        private readonly Collection $headers,
        private readonly array $stockIndicators,
    ) {}

    public function view(): View
    {
        return view('sch-prod.export', [
            'headers' => $this->headers,
            'stockIndicators' => $this->stockIndicators,
        ]);
    }

    public function drawings(): array
    {
        $drawings = [];
        $row = 2;

        foreach ($this->headers as $header) {
            $drawing = new Drawing;
            $drawing->setName('QR '.$header->prod_id);
            $drawing->setDescription('QR code '.$header->prod_id);
            $drawing->setPath(ScheduleQrCode::filePath((string) $header->prod_id));
            $drawing->setHeight(75);
            $drawing->setCoordinates('AA'.$row);
            $drawings[] = $drawing;
            $displayRows = $header->relationLoaded('displayRows')
                ? $header->getRelation('displayRows')
                : null;
            $row += ($displayRows?->count() ?? $header->items->count()) + 1;
        }

        return $drawings;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $event->sheet->getDelegate()
                    ->getStyle('N:N')
                    ->getNumberFormat()
                    ->setFormatCode(ScheduleNumberFormatter::excelFormatCode(signed: true));
            },
        ];
    }
}
