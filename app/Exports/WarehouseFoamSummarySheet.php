<?php

namespace App\Exports;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

class WarehouseFoamSummarySheet implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithTitle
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
        $query = $this->baseQuery()
            ->select('foam_code', 'type_foam', 'size_foam')
            ->selectRaw("COUNT(CASE WHEN status = 'in_stock' THEN 1 END) as roll_in_stock")
            ->selectRaw("COUNT(CASE WHEN status = 'in_stock' AND qty_remaining < qty THEN 1 END) as roll_partial")
            ->selectRaw("SUM(CASE WHEN status = 'in_stock' THEN qty_remaining ELSE 0 END) as qty_in_stock")
            ->selectRaw("COUNT(DISTINCT CASE WHEN status = 'in_stock' THEN lot_foaming END) as lot_count")
            ->selectRaw("COUNT(CASE WHEN status = 'issued' THEN 1 END) as roll_issued")
            ->selectRaw("MIN(CASE WHEN status = 'in_stock' THEN received_at END) as oldest_received_at")
            ->selectRaw("MAX(CASE WHEN status = 'in_stock' THEN received_at END) as newest_received_at")
            ->groupBy('foam_code', 'type_foam', 'size_foam');

        $stock = $this->filters['stock'] ?? (($this->filters['show_zero'] ?? false) ? 'all' : 'available');
        if ($stock === 'available') {
            $query->havingRaw("SUM(CASE WHEN status = 'in_stock' THEN 1 ELSE 0 END) > 0");
        } elseif ($stock === 'empty') {
            $query->havingRaw("SUM(CASE WHEN status = 'in_stock' THEN 1 ELSE 0 END) = 0");
        }

        return $query
            ->orderBy('foam_code')
            ->orderBy('type_foam')
            ->orderBy('size_foam');
    }

    public function headings(): array
    {
        return [
            'No.',
            'Foam Code',
            'Type Foam',
            'Size Foam',
            'Jumlah Lot',
            'Roll In Stock',
            'Roll Sisa',
            'Qty In Stock',
            'Roll Issued',
            'Masuk Terlama',
            'Masuk Terbaru',
            'Aksi',
        ];
    }

    public function map(mixed $row): array
    {
        return [
            ++$this->rowNumber,
            $row->foam_code,
            $row->type_foam,
            $row->size_foam,
            (int) $row->lot_count,
            (int) $row->roll_in_stock,
            (int) $row->roll_partial,
            (float) $row->qty_in_stock,
            (int) $row->roll_issued,
            $this->formatDate($row->oldest_received_at),
            $this->formatDate($row->newest_received_at),
            'Detail',
        ];
    }

    public function title(): string
    {
        return 'Ringkasan Foam';
    }

    private function baseQuery(): Builder
    {
        $query = DB::table('warehouse_foams');

        if (isset($this->filters['start_date'])) {
            $query->whereDate('received_at', '>=', $this->filters['start_date']);
        }

        if (isset($this->filters['end_date'])) {
            $query->whereDate('received_at', '<=', $this->filters['end_date']);
        }

        if (isset($this->filters['type_foam'])) {
            if ($this->filters['type_foam'] === '__empty__') {
                $query->whereNull('type_foam');
            } else {
                $query->where('type_foam', $this->filters['type_foam']);
            }
        }

        return $query;
    }

    private function formatDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '';
    }
}
