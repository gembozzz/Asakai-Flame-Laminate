<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

class JoinFoamTrackingExport implements FromArray, ShouldAutoSize, WithHeadings
{
    /**
     * @param array<int, array<int, mixed>> $rows
     */
    public function __construct(private readonly array $rows) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return [
            'No.',
            'Tipe',
            'WIP Code',
            'Foam Code',
            'Foam Alt',
            'Type Foam',
            'Qty Foam',
            'Qty Foam Alt',
            'Width',
            'Thickness',
            'Scrim',
            'Scrim Width',
            'FT',
            'Roll (Aktual / Target)',
            'Roll Alt (Aktual / Target)',
            'Meter (Aktual / Target)',
            'Status / Aktual',
            'Roll WIP Terbentuk',
        ];
    }
}
