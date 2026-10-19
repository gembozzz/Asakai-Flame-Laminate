<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class WarehouseFoamSummaryExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly array $filters
    ) {}

    public function sheets(): array
    {
        return [
            new WarehouseFoamSummarySheet($this->filters),
            new WarehouseFoamSummaryLotsSheet($this->filters),
        ];
    }
}
