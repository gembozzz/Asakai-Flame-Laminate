<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class WarehouseFabricSummaryExport implements Export, WithMultipleSheets
{
    public function __construct(private readonly array $filters) {}

    /** @return array{WarehouseFabricSummarySheet, WarehouseFabricSummaryLotsSheet} */
    public function sheets(): array
    {
        return [
            new WarehouseFabricSummarySheet($this->filters),
            new WarehouseFabricSummaryLotsSheet($this->filters),
        ];
    }
}
