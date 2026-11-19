<?php

namespace App\Exports;

use App\Models\WarehouseFabric;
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

class WarehouseFabricSummaryLotsSheet extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    public function __construct(private readonly array $filters) {}

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function query(): Builder
    {
        $query = DB::table('warehouse_fabrics')
            ->select('fabric_code', 'fabric', 'color', 'lot_production', 'roll_no', 'status', 'qty_remaining', 'received_at')
            ->whereNull('deleted_at');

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
        $stock = $this->filters['stock'] ?? (($this->filters['show_zero'] ?? false) ? 'all' : 'available');
        if ($stock !== 'all') {
            $stockCondition = $stock === 'empty' ? '= 0' : '> 0';
            $query->whereExists(function ($available) use ($stockCondition): void {
                $available->selectRaw('1')
                    ->from('warehouse_fabrics as available_fabrics')
                    ->whereColumn('available_fabrics.fabric_code', 'warehouse_fabrics.fabric_code')
                    ->whereColumn('available_fabrics.fabric', 'warehouse_fabrics.fabric')
                    ->whereColumn('available_fabrics.color', 'warehouse_fabrics.color')
                    ->whereNull('available_fabrics.deleted_at');

                foreach (['start_date' => '>=', 'end_date' => '<='] as $filter => $operator) {
                    if (isset($this->filters[$filter])) {
                        $available->whereDate('available_fabrics.received_at', $operator, $this->filters[$filter]);
                    }
                }
                foreach (['fabric_code', 'color'] as $filter) {
                    if (isset($this->filters[$filter])) {
                        $available->where("available_fabrics.{$filter}", $this->filters[$filter]);
                    }
                }

                $available->groupBy(
                    'available_fabrics.fabric_code',
                    'available_fabrics.fabric',
                    'available_fabrics.color',
                )->havingRaw(
                    'SUM(CASE WHEN available_fabrics.status = ? THEN available_fabrics.qty_remaining ELSE 0 END) '.$stockCondition,
                    [WarehouseFabric::STATUS_IN_STOCK],
                );
            });
        }

        return $query
            ->orderBy('fabric_code')
            ->orderBy('fabric')
            ->orderBy('color')
            ->orderBy('lot_production')
            ->orderBy('roll_no')
            ->orderBy('id');
    }

    public function headings(): array
    {
        return [
            'Fabric Code',
            'Fabric',
            'Color',
            'Lot Production',
            'No. Roll',
            'Jumlah Roll',
            'Roll Tersedia',
            'Roll Habis',
            'Meter Tersedia',
            'Tanggal Masuk',
        ];
    }

    public function map(mixed $row): array
    {
        return [
            $row->fabric_code,
            $row->fabric,
            $row->color,
            $row->lot_production,
            $row->roll_no,
            1,
            $row->status === WarehouseFabric::STATUS_IN_STOCK ? 1 : 0,
            $row->status === WarehouseFabric::STATUS_ISSUED ? 1 : 0,
            $row->status === WarehouseFabric::STATUS_IN_STOCK ? (float) $row->qty_remaining : 0.0,
            $this->formatDate($row->received_at),
        ];
    }

    public function title(): string
    {
        return 'Rincian per Roll';
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (in_array($cell->getColumn(), ['A', 'B', 'C', 'D', 'E'], true) && $cell->getRow() > 1) {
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
