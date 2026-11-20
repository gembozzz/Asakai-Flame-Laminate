<?php

namespace App\Exports;

use App\Models\WarehouseFabric;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class WarehouseFabricExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(private readonly array $filters) {}

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function query(): Builder
    {
        $query = WarehouseFabric::query();
        foreach (['start_date' => 'received_at', 'end_date' => 'received_at', 'status' => 'status', 'source' => 'source', 'fabric_code' => 'fabric_code', 'color' => 'color', 'lot_production' => 'lot_production'] as $filter => $column) {
            if (! isset($this->filters[$filter])) {
                continue;
            }
            if ($filter === 'start_date') {
                $query->whereDate($column, '>=', $this->filters[$filter]);
            } elseif ($filter === 'end_date') {
                $query->whereDate($column, '<=', $this->filters[$filter]);
            } else {
                $query->where($column, $this->filters[$filter]);
            }
        }

        return $query->orderByDesc('received_at')->orderByDesc('id');
    }

    public function headings(): array
    {
        return [
            'No.',
            'Fabric Code',
            'Fabric',
            'Color',
            'Lot Production',
            'No. Roll',
            'Qty',
            'Qty Sisa',
            'Lokasi',
            'Status',
            'Tanggal Masuk',
            'Aksi',
            'Sumber',
        ];
    }

    public function map(mixed $fabric): array
    {
        if (! $fabric instanceof WarehouseFabric) {
            throw new \InvalidArgumentException('Warehouse Fabric export requires WarehouseFabric rows.');
        }

        return [
            ++$this->rowNumber,
            $fabric->fabric_code,
            $fabric->fabric,
            $fabric->color,
            $fabric->lot_production,
            $fabric->roll_no,
            (float) $fabric->qty,
            (float) $fabric->qty_remaining,
            $fabric->location,
            $fabric->status === WarehouseFabric::STATUS_IN_STOCK ? 'Tersedia' : 'Habis',
            $fabric->received_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '',
            'Ubah Lokasi',
            $fabric->source === WarehouseFabric::SOURCE_AUTO_SCAN ? 'Auto' : 'Manual',
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['B', 'C', 'D', 'E', 'F'], true) && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
