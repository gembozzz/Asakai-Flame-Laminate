<?php

namespace App\Reports;

use App\Models\CalibrationInstrument;
use App\Models\CalibrationRecord;
use App\Services\CalibrationReportSettings;
use App\Services\CalibrationScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

class CalibrationInternalReport extends CalibrationScheduleReportBuilder
{
    public function __construct(
        private readonly CalibrationScheduleService $schedules,
        private readonly CalibrationReportSettings $settings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        $filters = $this->validatedFilters($request, 'internal');
        $year = $filters['year'];
        $today = CarbonImmutable::today();
        $query = CalibrationInstrument::query()
            ->with([
                'plans' => fn (HasMany $builder) => $builder->where('plan_year', $year)->with('record'),
                'records' => fn (HasMany $builder) => $builder->orderByDesc('calibrated_at')->orderByDesc('id'),
            ])
            ->where('is_active', true)
            ->where('calibration_type', 'internal')
            ->when($filters['filter'] === 'month', function (Builder $builder) use ($year, $today): void {
                $month = $year > $today->year ? 1 : $today->month;
                $builder->whereHas('plans', fn (Builder $plans): Builder => $plans
                    ->where('plan_year', $year)
                    ->where('plan_month', $month)
                    ->whereDoesntHave('record'));
            })
            ->orderByRaw('COALESCE(inst_no_new, inst_no)')
            ->orderBy('id');
        $instruments = $this->filterBySearch($query->get()->all(), $filters['search']);
        $rows = [];

        foreach ($instruments as $instrument) {
            $plans = $instrument->plans->groupBy('plan_month');
            $records = $instrument->records
                ->filter(fn (CalibrationRecord $record): bool => (int) $record->calibrated_at->year === $year)
                ->groupBy(fn (CalibrationRecord $record): int => (int) $record->calibrated_at->month);
            $months = [];
            $monthStatuses = [];
            foreach (range(1, 12) as $month) {
                $monthPlans = $plans->get($month, collect());
                $plan = $monthPlans->first();
                $actual = $records->get($month)?->first();
                $late = $plan !== null && $plan->record === null
                    && $this->schedules->isLate($this->schedules->internalPlanDate($plan), 'internal', $today);
                $planStatus = $plan ? ($late ? 'late' : 'plan') : null;
                $statuses = [];
                if ($actual) {
                    $statuses[] = 'done';
                }
                if ($planStatus) {
                    $statuses[] = $planStatus;
                }
                $monthStatuses[] = $statuses ?: ['empty'];
                $months[$month] = [
                    'plan' => $plan !== null,
                    'late' => $late,
                    'actual' => $actual,
                ];
            }
            if ($filters['filter'] === 'late' && ! collect($monthStatuses)->contains(fn (array $statuses): bool => in_array('late', $statuses, true))) {
                continue;
            }
            $latestRecord = $instrument->records->first();
            $yearHasRecord = $records->isNotEmpty();
            $hasCertificate = $records->flatten()->contains(
                fn (CalibrationRecord $record): bool => $record->certificate_path || $record->certificate_legacy,
            );
            $candidate = [
                'id' => $instrument->id,
                'inst_no_new' => $instrument->inst_no_new ?: '-',
                'department' => $instrument->department,
                'location' => $instrument->location,
                'certificate' => ! $yearHasRecord ? 'none' : ($hasCertificate ? 'available' : 'missing'),
                'month_statuses' => $monthStatuses,
            ];
            if (! $this->matchesColumnFilters($candidate, $filters['filters'])) {
                continue;
            }

            $rows[] = $this->makeRow($instrument, $candidate, $months, $latestRecord);
        }

        if ($filters['filter'] === 'month') {
            $month = $year > $today->year ? 1 : $today->month;
            $rows = array_values(array_filter($rows, static fn (array $row): bool => $row['month_data'][$month]['plan'] && ! $row['month_data'][$month]['actual']));
        }

        $columns = $this->columns();

        return $this->report(
            'internal',
            $year,
            "SCHEDULE INTERNAL  KALIBRASI DIMENSIONAL &  MASSA TAHUN {$year}",
            'IPI KARAWANG PLANT',
            $columns,
            [
                'fixed' => array_slice($columns, 0, 9),
                'year' => $year,
                'months' => range(1, 12),
                'trailing' => [$columns[33]],
            ],
            array_map(fn (array $row, int $index): array => $this->numberRow($row, $index + 1), $rows, array_keys($rows)),
            $this->settings->get(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function makeRow(CalibrationInstrument $instrument, array $candidate, array $months, ?CalibrationRecord $latestRecord): array
    {
        $cells = [
            $this->reportCell('', 'number'),
            $this->reportCell($instrument->inst_no_new ?: '-', 'instrument_no'),
            $this->reportCell($instrument->name, 'name'),
            $this->reportCell($instrument->brand ?: '-', 'text'),
            $this->reportCell($instrument->capacity ?: '-', 'text'),
            $this->reportCell($instrument->department ?: '-', 'department'),
            $this->reportCell($this->plantLabel($instrument->location), 'plant'),
            $this->reportCell('6 Bln', 'text'),
            $this->reportCell('Internal', 'text'),
        ];
        foreach ($months as $month) {
            $cells[] = $this->reportCell($month['plan'] ? '○' : '', 'plan', $month['late']);
            $cells[] = $this->reportCell($month['actual'] ? '○' : '', 'actual');
        }
        $remark = trim((string) $latestRecord?->notes);
        if ($remark === '' && $latestRecord?->result === 'fail') {
            $remark = 'Rusak';
        }
        $cells[] = $this->reportCell($remark, 'remark');

        return [
            'id' => $instrument->id,
            'inst_no_new' => $candidate['inst_no_new'],
            'department' => $candidate['department'],
            'location' => $candidate['location'],
            'certificate' => $candidate['certificate'],
            'month_statuses' => $candidate['month_statuses'],
            'month_data' => $months,
            'cells' => $cells,
        ];
    }

    private function plantLabel(?string $location): string
    {
        return match (mb_strtoupper(trim((string) $location))) {
            'KARAWANG 1' => 'KARAWANG  1',
            'KARAWANG 2' => 'KARAWANG  2',
            default => mb_strtoupper((string) $location),
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function columns(): array
    {
        $columns = [];
        foreach ([
            ['No.', 4.3, 'number'],
            ['Inst No. new', 12.11, 'instrument_no'],
            ['Instrument Name', 32, 'name'],
            ['Merk', 21, 'text'],
            ['Kap', 14.5, 'text'],
            ['Dept', 17, 'department'],
            ['PLANT', 17.89, 'plant'],
            ['Durasi Cal', 9.89, 'text'],
            ['Cal Intern/Extern', 13.44, 'text'],
        ] as [$label, $width, $kind]) {
            $columns[] = ['label' => $label, 'width' => $width, 'kind' => $kind, 'span' => 1];
        }
        foreach (range(1, 12) as $month) {
            $columns[] = ['label' => 'Plan', 'width' => 5.2, 'kind' => 'plan', 'month' => $month, 'span' => 1];
            $columns[] = ['label' => 'Act', 'width' => 5.2, 'kind' => 'actual', 'month' => $month, 'span' => 1];
        }
        $columns[] = ['label' => 'Remark', 'width' => 11.44, 'widths' => [6.33, 5.11], 'kind' => 'remark', 'span' => 2];

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function numberRow(array $row, int $number): array
    {
        $row['cells'][0]['value'] = $number;

        return $row;
    }
}
