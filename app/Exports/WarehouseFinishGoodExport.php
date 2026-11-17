<?php

namespace App\Exports;

use App\Models\WarehouseFinishGood;
use App\Services\FinishGoodReportData;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class WarehouseFinishGoodExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(private readonly array $filters) {}

    public function collection(): Collection
    {
        return app(FinishGoodReportData::class)->query($this->filters)->get();
    }

    public function headings(): array
    {
        return [
            'No.',
            'FG Code',
            'Tgl Produksi',
            'Shift',
            'Customer',
            'Fabric',
            'Color',
            'FT',
            'Size Foam',
            'Lot Fabric',
            'Qty Awal',
            'Sisa',
            'Status Stok',
            'Kualitas',
            'Tipe',
            'Lokasi',
        ];
    }

    public function map(mixed $finishGood): array
    {
        if (! $finishGood instanceof WarehouseFinishGood) {
            throw new \InvalidArgumentException('Finish Good export requires WarehouseFinishGood rows.');
        }
        $row = app(FinishGoodReportData::class)->map($finishGood);

        return [
            ++$this->rowNumber,
            $row['fg_code'],
            $row['production_date'],
            $row['shift'],
            $row['customer'],
            $row['fabric'],
            $row['color'],
            $row['ft'],
            $row['size_foam'],
            $row['lot_fabric'],
            $row['qty_initial'],
            $row['qty_remaining'],
            $row['stock_status'],
            $row['quality_status'],
            $row['source_type'],
            $row['location'],
        ];
    }
}
