<?php

namespace App\Exports;

use App\Models\WarehouseScrim;
use Carbon\Carbon;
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

class WarehouseScrimSummaryLotsSheet extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    public function __construct(
        private readonly array $filters
    ) {}

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function query(): \Illuminate\Database\Query\Builder
    {
        $query = DB::table('warehouse_scrims')
            ->select('scrim_code', 'scrim_type', 'scrim_width', 'lot_production')
            ->selectRaw('COUNT(*) as data_count')
            ->selectRaw("COUNT(CASE WHEN status = 'in_stock' THEN 1 END) as available_count")
            ->selectRaw("COUNT(CASE WHEN status = 'issued' THEN 1 END) as exhausted_count")
            ->selectRaw("SUM(CASE WHEN status = 'in_stock' THEN qty_remaining ELSE 0 END) as available_qty")
            ->selectRaw('MIN(received_at) as oldest_received_at')
            ->selectRaw('MAX(received_at) as newest_received_at');

        if (isset($this->filters['start_date'])) {
            $query->whereDate('received_at', '>=', $this->filters['start_date']);
        }

        if (isset($this->filters['end_date'])) {
            $query->whereDate('received_at', '<=', $this->filters['end_date']);
        }

        if (isset($this->filters['scrim_type'])) {
            $query->where('scrim_type', $this->filters['scrim_type']);
        }

        return $query
            ->groupBy('scrim_code', 'scrim_type', 'scrim_width', 'lot_production')
            ->orderBy('scrim_code')
            ->orderBy('scrim_type')
            ->orderBy('scrim_width')
            ->orderBy('lot_production');
    }

    public function headings(): array
    {
        return [
            'Scrim Code',
            'Scrim Type',
            'Scrim Width',
            'Lot Production',
            'Jumlah Data',
            'Data Tersedia',
            'Data Habis',
            'Qty Tersedia',
            'Masuk Terlama',
            'Masuk Terbaru',
        ];
    }

    public function map(mixed $row): array
    {
        return [
            $row->scrim_code,
            $row->scrim_type,
            (float) $row->scrim_width,
            $row->lot_production,
            (int) $row->data_count,
            (int) $row->available_count,
            (int) $row->exhausted_count,
            (float) $row->available_qty,
            $this->formatDate($row->oldest_received_at),
            $this->formatDate($row->newest_received_at),
        ];
    }

    public function title(): string
    {
        return 'Rincian per Lot';
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['A', 'B', 'D'], true) && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    private function formatDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '';
    }
}
