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
            ->select('scrim_code', 'scrim_type', 'scrim_width', 'lot_production', 'roll_no', 'status', 'qty_remaining', 'received_at');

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
            ->orderBy('scrim_code')
            ->orderBy('scrim_type')
            ->orderBy('scrim_width')
            ->orderBy('lot_production')
            ->orderBy('roll_no')
            ->orderBy('id');
    }

    public function headings(): array
    {
        return [
            'Scrim Code',
            'Scrim Type',
            'Scrim Width',
            'Roll Production',
            'No. Roll',
            'Jumlah Roll',
            'Roll Tersedia',
            'Roll Habis',
            'Total Meter Tersedia',
            'Tanggal Masuk',
        ];
    }

    public function map(mixed $row): array
    {
        return [
            $row->scrim_code,
            $row->scrim_type,
            (float) $row->scrim_width,
            $row->lot_production,
            $row->roll_no,
            1,
            $row->status === WarehouseScrim::STATUS_IN_STOCK ? 1 : 0,
            $row->status === WarehouseScrim::STATUS_ISSUED ? 1 : 0,
            $row->status === WarehouseScrim::STATUS_IN_STOCK ? (float) $row->qty_remaining : 0.0,
            $this->formatDate($row->received_at),
        ];
    }

    public function title(): string
    {
        return 'Rincian per Roll';
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['A', 'B', 'D', 'E'], true) && $cell->getRow() > 1) {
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
