<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class WarehouseScrimSummaryExport implements Export, WithMultipleSheets
{
    public function __construct(
        private readonly array $filters
    ) {}

    public function sheets(): array
    {
        return [
            new WarehouseScrimSummarySheet($this->filters),
            new WarehouseScrimSummaryLotsSheet($this->filters),
        ];
    }
}
