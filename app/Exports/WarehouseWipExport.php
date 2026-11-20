<?php

namespace App\Exports;

use App\Models\WarehouseWip;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class WarehouseWipExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping
{
    private int $rowNumber = 0;

    public function __construct(
        private readonly array $filters,
    ) {}

    public function query(): Builder
    {
        return WarehouseWip::query()
            ->when(! ($this->filters['show_cancelled'] ?? false), fn (Builder $query) => $query->where('status', '!=', WarehouseWip::STATUS_CANCELLED))
            ->when(isset($this->filters['start_date']), fn (Builder $query) => $query->whereDate('produced_at', '>=', $this->filters['start_date']))
            ->when(isset($this->filters['end_date']), fn (Builder $query) => $query->whereDate('produced_at', '<=', $this->filters['end_date']))
            ->when(
                isset($this->filters['stock']) && $this->filters['stock'] !== 'all',
                fn (Builder $query) => $query->where(
                    'status',
                    $this->filters['stock'] === 'empty'
                        ? WarehouseWip::STATUS_ISSUED
                        : WarehouseWip::STATUS_IN_STOCK,
                ),
            )
            ->when(
                ! isset($this->filters['stock']) && isset($this->filters['status']),
                fn (Builder $query) => $query->where('status', $this->filters['status']),
            )
            ->when(isset($this->filters['wip_code']), fn (Builder $query) => $query->where('wip_code', $this->filters['wip_code']))
            ->when(isset($this->filters['lot_production']), fn (Builder $query) => $query->where('lot_production', $this->filters['lot_production']))
            ->when(isset($this->filters['source']), fn (Builder $query) => $query->where('source', $this->filters['source']))
            ->orderByDesc('produced_at')
            ->orderByDesc('id');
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
            'Roll',
            'Qty (m)',
            'Qty Sisa (m)',
            'Lot Production',
            'Jadwal',
            'Lokasi',
            'Status',
            'Tanggal Produksi',
            'Sumber',
        ];
    }

    public function map(mixed $wip): array
    {
        if (! $wip instanceof WarehouseWip) {
            throw new \InvalidArgumentException('Warehouse WIP export requires WarehouseWip rows.');
        }

        return [
            ++$this->rowNumber,
            $wip->wip_code,
            $wip->roll_no,
            (float) $wip->qty,
            (float) $wip->qty_remaining,
            $wip->lot_production,
            $wip->schwip_id,
            $wip->location,
            match ($wip->status) {
                WarehouseWip::STATUS_IN_STOCK => 'Tersedia',
                WarehouseWip::STATUS_ISSUED => 'Habis',
                default => 'Dibatalkan',
            },
            $this->formatDate($wip->produced_at?->toDateTimeString()),
            $wip->source === WarehouseWip::SOURCE_AUTO_SCAN ? 'Auto' : 'Manual',
        ];
    }

    private function formatDate(?string $date): string
    {
        return $date ? Carbon::parse($date)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : '';
    }
}
