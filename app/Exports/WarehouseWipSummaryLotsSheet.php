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

class WarehouseWipSummaryLotsSheet implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithTitle
{
    public function __construct(
        private readonly array $filters,
    ) {}

    public function query(): Builder
    {
        $query = DB::table('warehouse_wips')
            ->where('status', '!=', WarehouseWip::STATUS_CANCELLED)
            ->select('wip_code', 'lot_production')
            ->selectRaw('COUNT(*) as total_rolls')
            ->selectRaw('COUNT(CASE WHEN status = ? AND qty_remaining > 0 THEN 1 END) as available_rolls', [WarehouseWip::STATUS_IN_STOCK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN qty_remaining ELSE 0 END) as available_qty', [WarehouseWip::STATUS_IN_STOCK])
            ->selectRaw('COUNT(CASE WHEN status = ? THEN 1 END) as exhausted_rolls', [WarehouseWip::STATUS_ISSUED])
            ->selectRaw('MIN(produced_at) as oldest_produced_at')
            ->selectRaw('MAX(produced_at) as newest_produced_at')
            ->groupBy('wip_code', 'lot_production');

        if (isset($this->filters['start_date'])) {
            $query->whereDate('produced_at', '>=', $this->filters['start_date']);
        }
        if (isset($this->filters['end_date'])) {
            $query->whereDate('produced_at', '<=', $this->filters['end_date']);
        }
        if (isset($this->filters['wip_code'])) {
            $query->where('wip_code', $this->filters['wip_code']);
        }

        $stock = $this->filters['stock'] ?? 'available';
        if ($stock !== 'all') {
            $stockCondition = $stock === 'empty' ? '= 0' : '> 0';
            $query->whereExists(function ($eligibleWip) use ($stockCondition): void {
                $eligibleWip
                    ->selectRaw('1')
                    ->from('warehouse_wips as eligible_wip')
                    ->whereColumn('eligible_wip.wip_code', 'warehouse_wips.wip_code')
                    ->where('eligible_wip.status', '!=', WarehouseWip::STATUS_CANCELLED)
                    ->groupBy('eligible_wip.wip_code')
                    ->havingRaw(
                        'COUNT(CASE WHEN eligible_wip.status = ? AND eligible_wip.qty_remaining > 0 THEN 1 END) '.$stockCondition,
                        [WarehouseWip::STATUS_IN_STOCK],
                    );

                if (isset($this->filters['start_date'])) {
                    $eligibleWip->whereDate('eligible_wip.produced_at', '>=', $this->filters['start_date']);
                }
                if (isset($this->filters['end_date'])) {
                    $eligibleWip->whereDate('eligible_wip.produced_at', '<=', $this->filters['end_date']);
                }
                if (isset($this->filters['wip_code'])) {
                    $eligibleWip->where('eligible_wip.wip_code', $this->filters['wip_code']);
                }
            });
        }

        return $query->orderBy('wip_code')->orderBy('lot_production');
    }

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function headings(): array
    {
        return [
            'WIP Code',
            'Lot Production',
            'Jumlah Roll',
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
            $row->wip_code,
            $row->lot_production,
            (int) $row->total_rolls,
            (int) $row->available_rolls,
            (float) $row->available_qty,
            (int) $row->exhausted_rolls,
            $this->formatDate($row->oldest_produced_at),
            $this->formatDate($row->newest_produced_at),
        ];
    }

    public function title(): string
    {
        return 'Detail per Lot Production';
    }

    private function formatDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '';
    }
}
