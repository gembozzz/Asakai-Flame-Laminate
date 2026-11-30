<?php

namespace App\Exports;

use App\Models\WarehouseScrim;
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

class WarehouseScrimExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping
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
        $query = WarehouseScrim::query();

        if (isset($this->filters['start_date'])) {
            $query->whereDate('received_at', '>=', $this->filters['start_date']);
        }

        if (isset($this->filters['end_date'])) {
            $query->whereDate('received_at', '<=', $this->filters['end_date']);
        }

        if (isset($this->filters['status'])) {
            $query->where('status', $this->filters['status']);
        }

        if (isset($this->filters['scrim_code'])) {
            $query->where('scrim_code', $this->filters['scrim_code']);
        }

        if (isset($this->filters['lot_production'])) {
            $query->where('lot_production', $this->filters['lot_production']);
        }
        if (isset($this->filters['roll_no'])) {
            $query->where('roll_no', $this->filters['roll_no']);
        }

        return $query->orderByDesc('received_at')->orderByDesc('id');
    }

    public function headings(): array
    {
        return [
            'No.',
            'Scrim Code',
            'Scrim Type',
            'Scrim Width',
            'Roll Production',
            'No. Roll',
            'Qty',
            'Qty Sisa',
            'Lokasi',
            'Status',
            'Tanggal Masuk',
            'Sumber',
            'Aksi',
        ];
    }

    public function map(mixed $scrim): array
    {
        if (! $scrim instanceof WarehouseScrim) {
            throw new \InvalidArgumentException('Warehouse Scrim export requires WarehouseScrim rows.');
        }

        return [
            ++$this->rowNumber,
            $scrim->scrim_code,
            $scrim->scrim_type ?: '-',
            $scrim->scrim_width === null ? '-' : (float) $scrim->scrim_width,
            $scrim->lot_production ?: '-',
            $scrim->roll_no ?: '-',
            (float) $scrim->qty,
            (float) $scrim->qty_remaining,
            $scrim->location ?: '-',
            $scrim->status === WarehouseScrim::STATUS_IN_STOCK ? 'Tersedia' : 'Habis',
            $scrim->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            $scrim->source === WarehouseScrim::SOURCE_AUTO_SCAN
                ? ($scrim->completed_at ? 'Auto (dilengkapi)' : 'Auto')
                : 'Manual',
            'Ubah Lokasi',
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['B', 'C', 'E', 'F', 'L'], true) && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
