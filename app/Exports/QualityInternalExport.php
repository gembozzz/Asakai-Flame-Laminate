<?php

namespace App\Exports;

use App\Exports\Concerns\ReportHeader;
use App\Models\InternalReject;
use App\Services\InternalRejectColumnFilter;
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

class QualityInternalExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
{
    use ReportHeader;

    public function __construct(
        private readonly string $start,
        private readonly string $end,
        string $printedBy,
        CarbonImmutable $printedAt,
        bool $hasData,
        private readonly array $filters,
        private readonly string $globalSearch,
        private readonly InternalRejectColumnFilter $columnFilter,
    ) {
        $this->initializeReportHeader(
            'LAPORAN QUALITY INTERNAL',
            $start,
            $end,
            $printedBy,
            $printedAt,
            $hasData
        );
    }

    public function query(): Builder
    {
        $query = InternalReject::query()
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
                'employee_id',
                'lot_production',
                'finding_date',
                'defect_type',
                'defect_qty',
            ])
            ->with([
                'employee:id,employee_name',
                'itemMaster:id_barang,customer,model,fabric_code,fabric,color,ft,foam,backing,wip_code',
            ])
            ->whereBetween('finding_date', [$this->start, $this->end])
            ->orderBy('finding_date')
            ->orderBy('id');

        $this->columnFilter->applyGlobalSearch($query, $this->globalSearch);
        $this->columnFilter->applyFilters($query, $this->filters);

        return $query;
    }

    public function headings(): array
    {
        return [
            'Lot Produksi',
            'Tanggal Temuan',
            'Karyawan',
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
            'Defect Type',
            'Defect Qty',
        ];
    }

    public function map(mixed $reject): array
    {
        if (! $reject instanceof InternalReject) {
            throw new InvalidArgumentException('Quality Internal export requires InternalReject rows.');
        }

        return [
            (string) ($reject->lot_production ?? ''),
            Date::dateTimeToExcel(CarbonImmutable::parse($reject->finding_date, 'Asia/Jakarta')),
            $reject->employee?->employee_name ?? '-',
            (string) ($reject->id_barang ?? '-'),
            ucfirst($reject->production_type ?? 'regular'),
            $reject->itemSpecification('customer') ?? '-',
            $reject->itemSpecification('model') ?? '-',
            $reject->itemSpecification('fabric_code') ?? '-',
            $reject->itemSpecification('fabric') ?? '-',
            $reject->itemSpecification('color') ?? '-',
            $reject->itemSpecification('ft') ?? '-',
            $reject->itemSpecification('foam') ?? '-',
            $reject->itemSpecification('backing') ?? '-',
            $reject->itemSpecification('wip_code') ?? '-',
            (string) $reject->defect_type,
            (float) $reject->defect_qty,
        ];
    }

    public function preview(int $limit = 10): array
    {
        $query = $this->query();
        $total = (clone $query)->count();
        $rows = $query->limit($limit)->get()->map(function (InternalReject $reject): array {
            $row = $this->map($reject);
            $row[1] = CarbonImmutable::parse($reject->finding_date, 'Asia/Jakarta')->format('d/m/Y');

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
            'D' => NumberFormat::FORMAT_TEXT,
            'P' => '#,##0.##',
        ];
    }

    protected function reportTotals(Worksheet $sheet, int $firstDataRow, int $lastDataRow): ?array
    {
        $query = InternalReject::query()->whereBetween('finding_date', [$this->start, $this->end]);
        $this->columnFilter->applyGlobalSearch($query, $this->globalSearch);
        $this->columnFilter->applyFilters($query, $this->filters);

        return [
            ...array_replace(array_fill(0, 16, null), [
                0 => 'TOTAL',
                15 => (float) $query->sum('defect_qty'),
            ]),
        ];
    }
}
