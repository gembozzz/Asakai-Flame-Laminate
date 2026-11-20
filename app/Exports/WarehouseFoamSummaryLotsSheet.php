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

class WarehouseFoamSummaryLotsSheet extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithMapping, WithTitle
{
    public function __construct(
        private readonly array $filters
    ) {}

    public function collection(): Collection
    {
        return $this->query()->get();
    }

    public function query(): Builder
    {
        $query = DB::table('warehouse_foams as foam_lots')
            ->select('foam_lots.foam_code', 'foam_lots.type_foam', 'foam_lots.size_foam', 'foam_lots.lot_foaming')
            ->selectRaw("COUNT(CASE WHEN foam_lots.status = 'in_stock' THEN 1 END) as roll_in_stock")
            ->selectRaw("COUNT(CASE WHEN foam_lots.status = 'in_stock' AND foam_lots.qty_remaining < foam_lots.qty THEN 1 END) as roll_partial")
            ->selectRaw("SUM(CASE WHEN foam_lots.status = 'in_stock' THEN foam_lots.qty_remaining ELSE 0 END) as qty_in_stock")
            ->selectRaw("COUNT(CASE WHEN foam_lots.status = 'issued' THEN 1 END) as roll_issued")
            ->selectRaw("MIN(CASE WHEN foam_lots.status = 'in_stock' THEN foam_lots.received_at END) as oldest_received_at")
            ->selectRaw('MIN(foam_lots.received_at) as fifo_received_at');

        if (isset($this->filters['start_date'])) {
            $query->whereDate('foam_lots.received_at', '>=', $this->filters['start_date']);
        }

        if (isset($this->filters['end_date'])) {
            $query->whereDate('foam_lots.received_at', '<=', $this->filters['end_date']);
        }

        if (isset($this->filters['type_foam'])) {
            if ($this->filters['type_foam'] === '__empty__') {
                $query->whereNull('foam_lots.type_foam');
            } else {
                $query->where('foam_lots.type_foam', $this->filters['type_foam']);
            }
        }

        $query->groupBy('foam_lots.foam_code', 'foam_lots.type_foam', 'foam_lots.size_foam', 'foam_lots.lot_foaming');

        $stock = $this->filters['stock'] ?? (($this->filters['show_zero'] ?? false) ? 'all' : 'available');
        if ($stock !== 'all') {
            $stockCondition = $stock === 'empty' ? '= 0' : '> 0';
            $query->whereExists(function ($eligibleFoam) use ($stockCondition): void {
                $eligibleFoam
                    ->selectRaw('1')
                    ->from('warehouse_foams as eligible_foam')
                    ->whereColumn('eligible_foam.foam_code', 'foam_lots.foam_code')
                    ->whereColumn('eligible_foam.size_foam', 'foam_lots.size_foam')
                    ->where(function ($typeMatch): void {
                        $typeMatch
                            ->whereColumn('eligible_foam.type_foam', 'foam_lots.type_foam')
                            ->orWhere(function ($bothTypesNull): void {
                                $bothTypesNull
                                    ->whereNull('eligible_foam.type_foam')
                                    ->whereNull('foam_lots.type_foam');
                            });
                    })
                    ->groupBy('eligible_foam.foam_code', 'eligible_foam.type_foam', 'eligible_foam.size_foam')
                    ->havingRaw("SUM(CASE WHEN eligible_foam.status = 'in_stock' THEN 1 ELSE 0 END) {$stockCondition}");

                if (isset($this->filters['start_date'])) {
                    $eligibleFoam->whereDate('eligible_foam.received_at', '>=', $this->filters['start_date']);
                }

                if (isset($this->filters['end_date'])) {
                    $eligibleFoam->whereDate('eligible_foam.received_at', '<=', $this->filters['end_date']);
                }

                if (isset($this->filters['type_foam'])) {
                    if ($this->filters['type_foam'] === '__empty__') {
                        $eligibleFoam->whereNull('eligible_foam.type_foam');
                    } else {
                        $eligibleFoam->where('eligible_foam.type_foam', $this->filters['type_foam']);
                    }
                }
            });
        }

        return $query
            ->orderBy('fifo_received_at');
    }

    public function headings(): array
    {
        return [
            'Foam Code',
            'Type Foam',
            'Size Foam',
            'Lot Foaming',
            'Roll In Stock',
            'Roll Sisa',
            'Qty In Stock',
            'Roll Issued',
            'Masuk Terlama',
        ];
    }

    public function map(mixed $row): array
    {
        return [
            $row->foam_code,
            $row->type_foam,
            $row->size_foam,
            $row->lot_foaming,
            (int) $row->roll_in_stock,
            (int) $row->roll_partial,
            (float) $row->qty_in_stock,
            (int) $row->roll_issued,
            $row->oldest_received_at
                ? Carbon::parse($row->oldest_received_at)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
                : '',
        ];
    }

    public function title(): string
    {
        return 'Rincian per Lot';
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        if ($cell->getColumn() === 'D' && $cell->getRow() > 1) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
