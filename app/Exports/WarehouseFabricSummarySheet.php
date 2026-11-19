<?php

namespace App\Exports;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class WarehouseFabricSummarySheet extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    private int $rowNumber = 0;

    public function __construct(private readonly array $filters) {}

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function query(): Builder
    {
        $query = $this->baseQuery()
            ->select('fabric_code', 'fabric', 'color')
            ->selectRaw('COUNT(DISTINCT lot_production) as lot_count')
            ->selectRaw('COUNT(*) as roll_count')
            ->selectRaw("COUNT(CASE WHEN status = 'in_stock' THEN 1 END) as available_count")
            ->selectRaw("SUM(CASE WHEN status = 'in_stock' THEN qty_remaining ELSE 0 END) as available_qty")
            ->selectRaw("COUNT(CASE WHEN status = 'issued' THEN 1 END) as exhausted_count")
            ->selectRaw('MIN(received_at) as oldest_received_at')
            ->selectRaw('MAX(received_at) as newest_received_at')
            ->groupBy('fabric_code', 'fabric', 'color');

        $stock = $this->filters['stock'] ?? (($this->filters['show_zero'] ?? false) ? 'all' : 'available');
        if ($stock === 'available') {
            $query->havingRaw("SUM(CASE WHEN status = 'in_stock' THEN qty_remaining ELSE 0 END) > 0");
        } elseif ($stock === 'empty') {
            $query->havingRaw("SUM(CASE WHEN status = 'in_stock' THEN qty_remaining ELSE 0 END) = 0");
        }

        return $query->orderBy('fabric_code')->orderBy('fabric')->orderBy('color');
    }

    public function headings(): array
    {
        return [
            'No.',
            'Fabric Code',
            'Fabric',
            'Color',
            'Jumlah Lot',
            'Roll Tersedia',
            'Meter Tersedia',
            'Roll Habis',
            'Masuk Terlama',
            'Masuk Terbaru',
            'Aksi',
        ];
    }

    public function map(mixed $row): array
    {
        return [
            ++$this->rowNumber,
            $row->fabric_code,
            $row->fabric,
            $row->color,
            (int) $row->lot_count,
            (int) $row->available_count,
            (float) $row->available_qty,
            (int) $row->exhausted_count,
            $this->formatDate($row->oldest_received_at),
            $this->formatDate($row->newest_received_at),
            'Detail',
        ];
    }

    public function title(): string
    {
        return 'Ringkasan Fabric';
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['B', 'C', 'D'], true) && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    private function baseQuery(): Builder
    {
        $query = DB::table('warehouse_fabrics')->whereNull('deleted_at');
        foreach (['start_date' => '>=', 'end_date' => '<='] as $filter => $operator) {
            if (isset($this->filters[$filter])) {
                $query->whereDate('received_at', $operator, $this->filters[$filter]);
            }
        }
        foreach (['fabric_code', 'color'] as $filter) {
            if (isset($this->filters[$filter])) {
                $query->where($filter, $this->filters[$filter]);
            }
        }

        return $query;
    }

    private function formatDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '';
    }
}
