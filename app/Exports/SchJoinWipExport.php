<?php

namespace App\Exports;

use App\Support\ScheduleQrCode;
use App\Support\ScheduleCode;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithDrawings;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class SchJoinWipExport implements FromView, ShouldAutoSize, WithDrawings
{
    public function __construct(
        private readonly Collection $rows,
        private readonly array $stockIndicators,
    ) {}

    public function view(): View
    {
        return view('sch-join-wip.export', [
            'rows' => $this->rows,
            'stockIndicators' => $this->stockIndicators,
        ]);
    }

    public function drawings(): array
    {
        $drawings = [];
        $row = 2;

        foreach ($this->rows->groupBy(fn ($item) => $item->tanggal->toDateString()) as $dateRows) {
            $row++;

            foreach ($dateRows->groupBy('shift') as $shiftRows) {
                $prodId = $shiftRows->first()?->productionRow?->header?->prod_id;
                if ($prodId) {
                    $drawing = new Drawing;
                    $joinWipCode = ScheduleCode::toJoinWip((string) $prodId);
                    $drawing->setName('QR '.$joinWipCode);
                    $drawing->setDescription('QR code '.$joinWipCode);
                    $drawing->setPath(ScheduleQrCode::filePath($joinWipCode));
                    $drawing->setHeight(60);
                    $drawing->setCoordinates('O'.$row);
                    $drawings[] = $drawing;
                }

                $row += $shiftRows->count() + 1;
            }
        }

        return $drawings;
    }
}
