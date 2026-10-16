<?php

namespace App\Exports;

use App\Exports\Concerns\ReportHeader;
use App\Models\Attendance;
use App\Models\Employee;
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
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

class AttendanceExport extends DefaultValueBinder implements FromQuery, ShouldAutoSize, WithColumnFormatting, WithCustomValueBinder, WithCustomStartCell, WithEvents, WithHeadings, WithMapping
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
            'LAPORAN ATTENDANCE',
            $start,
            $end,
            $printedBy,
            $printedAt,
            $hasData
        );
    }

    public function query(): Builder
    {
        return Attendance::query()
            ->select(['id', 'employee_id', 'attendance_date', 'status', 'notes'])
            ->with('employee:id,nik,employee_name,departement')
            ->whereBetween('attendance_date', [$this->start, $this->end])
            ->orderBy('attendance_date')
            ->orderBy(
                Employee::query()
                    ->select('employee_name')
                    ->whereColumn('employees.id', 'attendances.employee_id')
                    ->limit(1)
            )
            ->orderBy('id');
    }

    public function headings(): array
    {
        return [
            'Nama',
            'NIK',
            'Departemen',
            'Tanggal Absensi',
            'Status Kehadiran',
            'Keterangan',
        ];
    }

    public function map(mixed $attendance): array
    {
        if (! $attendance instanceof Attendance) {
            throw new InvalidArgumentException('Attendance export requires Attendance rows.');
        }

        return [
            $attendance->employee?->employee_name ?? '-',
            (string) ($attendance->employee?->nik ?? '-'),
            $attendance->employee?->departement ?? '-',
            Date::dateTimeToExcel(CarbonImmutable::parse($attendance->attendance_date, 'Asia/Jakarta')),
            match ($attendance->status) {
                'present' => 'Hadir',
                'absent' => 'Cuti',
                'sick' => 'Sakit',
                'dispense' => 'Dispensasi',
                default => (string) $attendance->status,
            },
            $attendance->notes ?? '',
        ];
    }

    public function preview(int $limit = 10): array
    {
        $query = $this->query();
        $total = (clone $query)->count();
        $rows = $query->limit($limit)->get()->map(function (Attendance $attendance): array {
            $row = $this->map($attendance);
            $row[3] = CarbonImmutable::parse($attendance->attendance_date, 'Asia/Jakarta')->format('d/m/Y');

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
            'B' => NumberFormat::FORMAT_TEXT,
            'D' => 'dd/mm/yyyy',
        ];
    }
}
