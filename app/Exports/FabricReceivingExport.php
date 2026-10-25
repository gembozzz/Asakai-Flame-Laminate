<?php

namespace App\Exports;

use App\Models\FabricReceiving;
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

class FabricReceivingExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(private readonly array $filters) {}

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function preview(): array
    {
        $query = $this->query();

        return [
            'headings' => $this->headings(),
            'rows' => $query->limit(10)->get()->map(fn (FabricReceiving $receiving): array => $this->map($receiving)),
            'total' => $query->count(),
        ];
    }

    public function query(): Builder
    {
        $query = FabricReceiving::query()->with('createdBy:id,name');
        if (isset($this->filters['start_date'])) {
            $query->whereDate('created_at', '>=', $this->filters['start_date']);
        }
        if (isset($this->filters['end_date'])) {
            $query->whereDate('created_at', '<=', $this->filters['end_date']);
        }

        return $query->orderByDesc('created_at')->orderByDesc('id');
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
            'Tanggal Input',
            'Operator',
            'Aksi',
        ];
    }

    public function map(mixed $receiving): array
    {
        if (! $receiving instanceof FabricReceiving) {
            throw new \InvalidArgumentException('Fabric Receiving export requires FabricReceiving rows.');
        }

        return [
            ++$this->rowNumber,
            $receiving->fabric_code,
            $receiving->fabric,
            $receiving->color,
            $receiving->lot_production,
            $receiving->roll_no,
            (float) $receiving->qty,
            $receiving->created_at->timezone('Asia/Jakarta')->format('d/m/Y H:i:s'),
            $receiving->createdBy?->name ?? '-',
            '',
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
