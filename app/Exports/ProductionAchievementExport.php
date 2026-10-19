<?php

namespace App\Exports;

use App\Exports\Concerns\ReportHeader;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductionAchievementExport extends DefaultValueBinder implements FromCollection, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
{
    use ReportHeader;

    private ?Collection $dailyRows = null;

    public function __construct(
        private readonly string $start,
        private readonly string $end,
        string $printedBy,
        CarbonImmutable $printedAt,
        bool $hasData
    ) {
        $this->initializeReportHeader(
            'LAPORAN PENCAPAIAN PRODUKSI',
            $start,
            $end,
            $printedBy,
            $printedAt,
            $hasData
        );
    }

    public function collection(): Collection
    {
        if (! $this->hasReportData) {
            return collect();
        }

        $productionRows = DB::table('prod_achievs')
            ->whereBetween('prod_date', [$this->start, $this->end])
            ->select('prod_date')
            ->selectRaw('COALESCE(SUM(prod_target), 0) AS schedule')
            ->selectRaw('COALESCE(SUM(prod_realization), 0) AS actual')
            ->groupBy('prod_date')
            ->get()
            ->keyBy('prod_date');

        $start = CarbonImmutable::createFromFormat('!Y-m-d', $this->start, 'Asia/Jakarta');
        $end = CarbonImmutable::createFromFormat('!Y-m-d', $this->end, 'Asia/Jakarta');
        $rows = collect();

        foreach (CarbonPeriod::create($start, $end) as $date) {
            $dateString = $date->format('Y-m-d');
            $production = $productionRows->get($dateString);
            $schedule = $production === null ? 0.0 : (float) $production->schedule;
            $actual = $production === null ? 0.0 : (float) $production->actual;

            $rows->push((object) [
                'date' => $dateString,
                'schedule' => $schedule,
                'actual' => $actual,
                'balance' => $actual > 0 ? $actual - $schedule : 0,
                'achievement' => $schedule > 0 ? $actual / $schedule : '-',
            ]);
        }

        return $this->dailyRows = $rows;
    }

    public function headings(): array
    {
        return [
            'Tanggal Produksi',
            'Schedule',
            'Aktual',
            'Balance',
            'Pencapaian %',
        ];
    }

    public function map(mixed $row): array
    {
        if (! is_object($row) || ! isset($row->date, $row->schedule, $row->actual, $row->balance, $row->achievement)) {
            throw new InvalidArgumentException('Production Achievement export requires daily summary rows.');
        }

        return [
            Date::dateTimeToExcel(CarbonImmutable::parse($row->date, 'Asia/Jakarta')),
            (float) $row->schedule,
            (float) $row->actual,
            (float) $row->balance,
            $row->achievement,
        ];
    }

    public function preview(int $limit = 10): array
    {
        $rows = $this->collection();

        return [
            'headings' => $this->headings(),
            'rows' => $rows->take($limit)->map(function (object $row): array {
                $mapped = $this->map($row);
                $mapped[0] = CarbonImmutable::parse($row->date, 'Asia/Jakarta')->format('d/m/Y');

                return $mapped;
            })->all(),
            'total' => $rows->count(),
        ];
    }

    public function columnFormats(): array
    {
        return [
            'A' => 'dd/mm/yyyy',
            'B' => '#,##0.##',
            'C' => '#,##0.##',
            'D' => '#,##0.##',
            'E' => '0.0%',
        ];
    }

    protected function reportTotals(Worksheet $sheet, int $firstDataRow, int $lastDataRow): ?array
    {
        $rows = $this->dailyRows ?? $this->collection();
        $schedule = (float) $rows->sum('schedule');
        $actual = (float) $rows->sum('actual');

        return [
            'TOTAL',
            $schedule,
            $actual,
            $actual > 0 ? $actual - $schedule : 0,
            $schedule > 0 ? $actual / $schedule : '-',
        ];
    }
}
