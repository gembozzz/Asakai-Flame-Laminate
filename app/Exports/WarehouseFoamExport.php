<?php

namespace App\Exports;

use App\Models\WarehouseFoam;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class WarehouseFoamExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly array $filters
    ) {}

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function query(): Builder
    {
        $query = WarehouseFoam::query();

        if (isset($this->filters['start_date'])) {
            $query->whereDate('received_at', '>=', $this->filters['start_date']);
        }

        if (isset($this->filters['end_date'])) {
            $query->whereDate('received_at', '<=', $this->filters['end_date']);
        }

        if (isset($this->filters['status'])) {
            $query->where('status', $this->filters['status']);
        }
        if (isset($this->filters['source'])) {
            $query->where('source', $this->filters['source']);
        }

        if (isset($this->filters['foam_code'])) {
            $query->where('foam_code', $this->filters['foam_code']);
        }

        if (isset($this->filters['lot_foaming'])) {
            $query->where('lot_foaming', $this->filters['lot_foaming']);
        }

        return $query
            ->orderByDesc('received_at')
            ->orderByDesc('id');
    }

    public function headings(): array
    {
        return [
            'No.',
            'Foam Code',
            'Lot Looper',
            'Type Foam',
            'Qty Foam',
            'Qty Sisa',
            'Size Foam',
            'Width Foam',
            'Lot Foaming',
            'Lokasi',
            'Status',
            'Tanggal Masuk',
            'Aksi',
            'Sumber',
        ];
    }

    public function map(mixed $foam): array
    {
        if (! $foam instanceof WarehouseFoam) {
            throw new \InvalidArgumentException('Warehouse Foam export requires WarehouseFoam rows.');
        }

        return [
            ++$this->rowNumber,
            $foam->foam_code,
            $foam->lot_looper,
            $foam->type_foam,
            $foam->qty,
            $foam->qty_remaining,
            $foam->size_foam,
            $foam->width_foam,
            $foam->lot_foaming,
            $foam->location,
            $foam->status === WarehouseFoam::STATUS_IN_STOCK ? 'In Stock' : 'Issued',
            $foam->received_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '',
            '',
            $foam->source === WarehouseFoam::SOURCE_AUTO_SCAN ? 'Auto' : 'Manual',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'C' => NumberFormat::FORMAT_TEXT,
            'I' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['C', 'I'], true) && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
