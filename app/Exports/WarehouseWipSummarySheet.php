<?php

namespace App\Exports;

use App\Models\WarehouseWip;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;

class WarehouseWipSummarySheet implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithTitle
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly array $filters,
    ) {}

    public function query(): Builder
    {
        $query = $this->baseQuery()
            ->select('wip_code')
            ->selectRaw('COUNT(DISTINCT lot_production) as lot_count')
            ->selectRaw('COUNT(CASE WHEN status = ? AND qty_remaining > 0 THEN 1 END) as available_rolls', [WarehouseWip::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseWip::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_rolls', [WarehouseWip::STATUS_ISSUED])
            ->selectRaw('MIN(produced_at) as oldest_produced_at')
            ->selectRaw('MAX(produced_at) as newest_produced_at')
            ->groupBy('wip_code');

        $stock = $this->filters['stock'] ?? 'available';
        if ($stock === 'available') {
            $query->havingRaw(
                'COUNT(CASE WHEN status = ? AND qty_remaining > 0 THEN 1 END) > 0',
                [WarehouseWip::STATUS_IN_STOCK],
            );
        } elseif ($stock === 'empty') {
            $query->havingRaw(
                'COUNT(CASE WHEN status = ? AND qty_remaining > 0 THEN 1 END) = 0',
                [WarehouseWip::STATUS_IN_STOCK],
            );
        }

        return $query->orderBy('wip_code');
    }

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function headings(): array
    {
        return [
            'No.',
            'WIP Code',
            'Jumlah Lot',
            'Roll Tersedia',
            'Meter Tersedia',
            'Roll Habis',
            'Masuk Terlama',
            'Masuk Terbaru',
        ];
    }

    public function map(mixed $row): array
    {
        return [
            ++$this->rowNumber,
            $row->wip_code,
            (int) $row->lot_count,
            (int) $row->available_rolls,
            (float) $row->available_qty,
            (int) $row->exhausted_rolls,
            $this->formatDate($row->oldest_produced_at),
            $this->formatDate($row->newest_produced_at),
        ];
    }

    public function title(): string
    {
        return 'Ringkasan WIP';
    }

    private function baseQuery(): Builder
    {
        $query = DB::table('warehouse_wips')->where('status', '!=', WarehouseWip::STATUS_CANCELLED);
        if (isset($this->filters['start_date'])) {
            $query->whereDate('produced_at', '>=', $this->filters['start_date']);
        }
        if (isset($this->filters['end_date'])) {
            $query->whereDate('produced_at', '<=', $this->filters['end_date']);
        }
        if (isset($this->filters['wip_code'])) {
            $query->where('wip_code', $this->filters['wip_code']);
        }

        return $query;
    }

    private function formatDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '';
    }
}
