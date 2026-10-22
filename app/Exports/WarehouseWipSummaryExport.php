<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class WarehouseWipSummaryExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly array $filters,
    ) {}

    public function sheets(): array
    {
        return [
            new WarehouseWipSummarySheet($this->filters),
            new WarehouseWipSummaryLotsSheet($this->filters),
        ];
    }
}
