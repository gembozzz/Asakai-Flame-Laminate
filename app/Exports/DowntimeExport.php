<?php

namespace App\Exports;

use App\Exports\Concerns\ReportHeader;
use App\Models\Downtime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\FromQuery;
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

class DowntimeExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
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
            'LAPORAN DOWNTIME',
            $start,
            $end,
            $printedBy,
            $printedAt,
            $hasData
        );
    }

    public function query(): Builder
    {
        return Downtime::query()
            ->select([
                'id',
                'report_no',
                'tanggal',
                'machine',
                'faktor_4m1e',
                'problem',
                'start_time',
                'end_time',
                'duration_minutes',
                'loss_meter',
                'status',
                'reported_by',
            ])
            ->with('reporter:id,name')
            ->whereBetween('tanggal', [$this->start, $this->end])
            ->orderByDesc('tanggal')
            ->orderByDesc('report_no');
    }

    public function headings(): array
    {
        return [
            'Report No',
            'Tanggal',
            'Machine',
            'Faktor 4M1E',
            'Problem',
            'Jam Mulai',
            'Jam Selesai',
            'Durasi (menit)',
            'Loss (m)',
            'Status',
            'Reporter',
        ];
    }

    public function map(mixed $downtime): array
    {
        if (! $downtime instanceof Downtime) {
            throw new InvalidArgumentException('Downtime export requires Downtime rows.');
        }

        return [
            $downtime->report_no,
            Date::dateTimeToExcel(CarbonImmutable::parse($downtime->tanggal, 'Asia/Jakarta')),
            $downtime->machine,
            $downtime->faktor_4m1e ?? '-',
            $downtime->problem,
            $downtime->start_time ? substr((string) $downtime->start_time, 0, 5) : '-',
            $downtime->end_time ? substr((string) $downtime->end_time, 0, 5) : '-',
            $downtime->duration_minutes,
            $downtime->loss_meter,
            $downtime->status,
            $downtime->reporter?->name ?? '-',
        ];
    }

    public function columnFormats(): array
    {
        return [
            'B' => 'dd/mm/yyyy',
            'H' => NumberFormat::FORMAT_NUMBER,
            'I' => '#,##0.00',
        ];
    }

    protected function reportTotals(Worksheet $sheet, int $firstDataRow, int $lastDataRow): ?array
    {
        $totals = DB::table('downtimes')
            ->whereNull('deleted_at')
            ->whereBetween('tanggal', [$this->start, $this->end])
            ->selectRaw('COALESCE(SUM(duration_minutes), 0) AS total_duration')
            ->selectRaw('COALESCE(SUM(loss_meter), 0) AS total_loss')
            ->first();

        return [
            'TOTAL',
            null,
            null,
            null,
            null,
            null,
            null,
            (int) $totals->total_duration,
            (float) $totals->total_loss,
            null,
            null,
        ];
    }
}
