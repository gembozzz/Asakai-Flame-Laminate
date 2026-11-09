<?php

namespace App\Exports;

use App\Exports\Concerns\ReportHeader;
use App\Models\OutflowDefect;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class QualityExternalExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
{
    use ReportHeader;

    public function __construct(
        private readonly string $start,
        private readonly string $end,
        string $printedBy,
        CarbonImmutable $printedAt,
        bool $hasData
    ) {
        $this->initializeReportHeader(
            'LAPORAN QUALITY EXTERNAL',
            $start,
            $end,
            $printedBy,
            $printedAt,
            $hasData
        );
    }

    public function query(): Builder
    {
        return OutflowDefect::query()
            ->select([
                'id',
                'id_barang',
                'production_type',
                'item_customer',
                'item_model',
                'item_fabric_code',
                'item_fabric',
                'item_color',
                'item_ft',
                'item_foam',
                'item_backing',
                'item_wip_code',
                'lot_production',
                'finding_date',
                'status',
                'defect_type',
                'defect_qty',
            ])
            ->with([
                'itemMaster:id_barang,customer,model,fabric_code,fabric,color,ft,foam,backing,wip_code',
            ])
            ->whereBetween('finding_date', [$this->start, $this->end])
            ->orderBy('finding_date')
            ->orderBy('id');
    }

    public function headings(): array
    {
        return [
            'Lot Produksi',
            'Tanggal Temuan',
            'Id Barang',
            'Production Type',
            'Customer',
            'Model',
            'Fabric Code',
            'Fabric',
            'Color',
            'FT',
            'Foam',
            'Backing',
            'WIP Code',
            'Status',
            'Defect Type',
            'Defect Qty',
        ];
    }

    public function map(mixed $defect): array
    {
        if (! $defect instanceof OutflowDefect) {
            throw new InvalidArgumentException('Quality External export requires OutflowDefect rows.');
        }

        return [
            (string) ($defect->lot_production ?? ''),
            Date::dateTimeToExcel(CarbonImmutable::parse($defect->finding_date, 'Asia/Jakarta')),
            (string) ($defect->id_barang ?? '-'),
            ucfirst($defect->production_type ?? 'regular'),
            $defect->itemSpecification('customer') ?? '-',
            $defect->itemSpecification('model') ?? '-',
            $defect->itemSpecification('fabric_code') ?? '-',
            $defect->itemSpecification('fabric') ?? '-',
            $defect->itemSpecification('color') ?? '-',
            $defect->itemSpecification('ft') ?? '-',
            $defect->itemSpecification('foam') ?? '-',
            $defect->itemSpecification('backing') ?? '-',
            $defect->itemSpecification('wip_code') ?? '-',
            match ($defect->status) {
                'complain' => 'Complain',
                'claim' => 'Claim',
                default => (string) $defect->status,
            },
            (string) $defect->defect_type,
            (float) $defect->defect_qty,
        ];
    }

    public function preview(int $limit = 10): array
    {
        $query = $this->query();
        $total = (clone $query)->count();
        $rows = $query->limit($limit)->get()->map(function (OutflowDefect $defect): array {
            $row = $this->map($defect);
            $row[1] = CarbonImmutable::parse($defect->finding_date, 'Asia/Jakarta')->format('d/m/Y');

            return $row;
        })->all();

        return [
            'headings' => $this->headings(),
            'rows' => $rows,
            'total' => $total,
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => NumberFormat::FORMAT_TEXT,
            'B' => 'dd/mm/yyyy',
            'C' => NumberFormat::FORMAT_TEXT,
            'P' => '#,##0.##',
        ];
    }

    protected function reportTotals(Worksheet $sheet, int $firstDataRow, int $lastDataRow): ?array
    {
        return [
            ...array_replace(array_fill(0, 16, null), [
                0 => 'TOTAL',
                15 => (float) OutflowDefect::query()
                ->whereBetween('finding_date', [$this->start, $this->end])
                ->sum('defect_qty'),
            ]),
        ];
    }
}
