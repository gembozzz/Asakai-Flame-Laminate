<?php

namespace App\Exports;

use App\Models\FoamReceiving;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;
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

class FoamReceivingExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithHeadings, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly string $date
    ) {}

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function query(): Builder
    {
        return FoamReceiving::query()
            ->with('receivedBy:id,name')
            ->whereDate('receiving_date', $this->date)
            ->orderByDesc('received_at')
            ->orderByDesc('id');
    }

    public function preview(): array
    {
        $receivings = $this->collection();

        return [
            'headings' => $this->headings(),
            'rows' => $receivings->take(10)->map(
                fn (FoamReceiving $receiving): array => $this->map($receiving)
            ),
            'total' => $receivings->count(),
        ];
    }

    public function headings(): array
    {
        return [
            'No.',
            'Receiving No',
            'Tanggal Receiving',
            'Foam Code',
            'Lot Looper',
            'Type Foam',
            'Roll',
            'Qty Foam',
            'Size Foam',
            'Lot Foaming',
            'Operator',
            'Aksi',
        ];
    }

    public function map(mixed $receiving): array
    {
        if (! $receiving instanceof FoamReceiving) {
            throw new InvalidArgumentException('Foam Receiving export requires FoamReceiving rows.');
        }

        return [
            ++$this->rowNumber,
            $receiving->receiving_no,
            $receiving->received_at->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            $receiving->foam_code,
            $receiving->lot_looper,
            $receiving->type_foam,
            $receiving->roll,
            $receiving->qty_foam,
            $receiving->size_foam,
            $receiving->lot_foaming,
            $receiving->receivedBy?->name,
            '',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'J' => NumberFormat::FORMAT_TEXT,
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['B', 'J'], true) && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
