<?php

namespace App\Exports;

use App\Models\FinishGoodMovement;
use App\Services\FinishGoodShipmentData;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class FinishGoodShipmentExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    public function __construct(private readonly array $filters) {}

    public function collection(): Collection
    {
        return app(FinishGoodShipmentData::class)->query($this->filters)->with('finishGood')->get();
    }

    public function headings(): array
    {
        return ['Nomor DO', 'Customer', 'Tanggal', 'FG Code', 'Fabric', 'Color', 'Lot Fabric', 'Qty Keluar'];
    }

    public function map(mixed $movement): array
    {
        if (! $movement instanceof FinishGoodMovement) {
            throw new \InvalidArgumentException('Shipment export requires FinishGoodMovement rows.');
        }

        return array_values(app(FinishGoodShipmentData::class)->map($movement));
    }
}
