<?php

namespace App\Reports;

use App\Models\CalibrationInstrument;
use App\Models\CalibrationRecord;
use App\Services\CalibrationReportSettings;
use App\Services\CalibrationScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;

class CalibrationExternalReport extends CalibrationScheduleReportBuilder
{
    public function __construct(
        protected readonly CalibrationScheduleService $schedules,
        protected readonly CalibrationReportSettings $settings,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Request $request): array
    {
        return $this->buildForType($request, 'external');
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildForType(Request $request, string $type): array
    {
        $filters = $this->validatedFilters($request, $type);
        $year = $filters['year'];
        $today = CarbonImmutable::today();
        $instruments = CalibrationInstrument::query()
            ->with(['records' => fn (HasMany $builder): HasMany => $builder->orderByDesc('calibrated_at')->orderByDesc('id')])
            ->where('is_active', true)
            ->where('calibration_type', $type)
            ->orderByRaw('COALESCE(inst_no_new, inst_no)')
            ->orderBy('id')
            ->get()
            ->all();
        $instruments = $this->filterBySearch($instruments, $filters['search']);
        $data = [];

        foreach ($instruments as $instrument) {
            $records = $instrument->records;
            $latestRecord = $records->first();
            $lastDate = $latestRecord?->calibrated_at
                ? CarbonImmutable::parse($latestRecord->calibrated_at)
                : ($instrument->last_calibrated_at ? CarbonImmutable::parse($instrument->last_calibrated_at) : null);
            $interval = (int) ($instrument->interval_months ?: 12);
            $nextDate = $lastDate?->addMonthsNoOverflow($interval);
            $days = $nextDate ? (int) $today->diffInDays($nextDate, false) : null;
            $late = $nextDate && $this->schedules->isLate($nextDate, $type, $today);
            $status = $days === null ? 'Data kosong' : ($late ? 'Terlambat' : ($days <= 90 ? 'Segera' : 'Terjadwal'));
            $yearRecords = $records->filter(fn (CalibrationRecord $record): bool => (int) $record->calibrated_at->year === $year);
            $recordsByMonth = $yearRecords->groupBy(fn (CalibrationRecord $record): int => (int) $record->calibrated_at->month);
            $planDates = $this->schedules->externalPlanDates($instrument);
            $planDatesByMonth = $planDates
                ->filter(fn (CarbonImmutable $date): bool => $date->year === $year)
                ->groupBy(fn (CarbonImmutable $date): int => $date->month);
            $months = [];
            $monthStatuses = [];
            foreach (range(1, 12) as $month) {
                $actual = $recordsByMonth->get($month)?->first();
                $monthPlans = $planDatesByMonth->get($month, collect());
                $planDate = $monthPlans->sortBy(fn (CarbonImmutable $date): string => $date->toDateString())->first();
                $hasCompletedPlan = $monthPlans->contains(
                    fn (CarbonImmutable $date): bool => $records->contains(
                        fn (CalibrationRecord $record): bool => CarbonImmutable::parse($record->calibrated_at)->greaterThanOrEqualTo($date),
                    ),
                );
                $planLate = $planDate !== null && ! $actual && ! $hasCompletedPlan
                    && $this->schedules->isLate($planDate, $type, $today);
                $planStatus = $planDate === null ? null : ($planLate ? 'late' : 'plan');
                $statuses = [];
                if ($actual) {
                    $statuses[] = 'done';
                }
                if ($planStatus) {
                    $statuses[] = $planStatus;
                }
                $monthStatuses[] = $statuses ?: ['empty'];
                $months[$month] = [
                    'plan' => $planDate !== null,
                    'late' => $planLate,
                    'actual' => $actual,
                ];
            }
            $certificate = $yearRecords->isEmpty()
                ? 'none'
                : ($yearRecords->contains(fn (CalibrationRecord $record): bool => $record->certificate_path || $record->certificate_legacy)
                    ? 'available'
                    : 'missing');
            $candidate = [
                'id' => $instrument->id,
                'inst_no_new' => $instrument->inst_no_new ?: '-',
                'department' => $instrument->department,
                'location' => $instrument->location,
                'certificate' => $certificate,
                'month_statuses' => $monthStatuses,
            ];
            if (! $this->matchesStatusFilter($filters['filter'], $status, $certificate)
                || ! $this->matchesColumnFilters($candidate, $filters['filters'])) {
                continue;
            }

            $data[] = [
                'instrument' => $instrument,
                'latest_record' => $latestRecord,
                'last_date' => $lastDate,
                'next_date' => $nextDate,
                'status' => $status,
                'certificate' => $certificate,
                'months' => $months,
                'month_statuses' => $monthStatuses,
            ];
        }

        usort($data, static fn (array $left, array $right): int => ($left['next_date']?->toDateString() ?? '9999-12-31')
            <=> ($right['next_date']?->toDateString() ?? '9999-12-31'));

        if ($type === 'master') {
            return $this->buildMasterReport($year, $data);
        }

        $columns = $this->externalColumns();
        $rows = [];
        foreach ($data as $index => $item) {
            $rows[] = $this->externalRow($item, $index + 1, $year);
        }

        return $this->report(
            'external',
            $year,
            "SCHEDULE KALIBRASI GAYA, SUHU, TEKANAN &  KEKERASAN TAHUN {$year}",
            'IPI KARAWANG ',
            $columns,
            [
                'fixed' => array_slice($columns, 0, 8),
                'previous_year' => $year - 1,
                'year' => $year,
                'months' => range(1, 12),
                'next_year' => $year + 1,
                'trailing' => [$columns[34]],
            ],
            $rows,
            $this->settings->get(),
        );
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    protected function externalRow(array $item, int $number, int $year): array
    {
        /** @var CalibrationInstrument $instrument */
        $instrument = $item['instrument'];
        /** @var CalibrationRecord|null $latestRecord */
        $latestRecord = $item['latest_record'];
        $lastDate = $item['last_date'];
        $overdue = $item['next_date'] !== null && $this->schedules->isLate(
            $item['next_date'],
            $instrument->calibration_type,
        );
        $cells = [
            $this->reportCell($number, 'number'),
            $this->reportCell($instrument->inst_no_new ?: '-', 'instrument_no'),
            $this->reportCell($instrument->name, 'name'),
            $this->reportCell($instrument->brand ?: '-', 'text'),
            $this->reportCell($instrument->capacity ?: '-', 'text'),
            $this->reportCell($instrument->department ?: '-', 'department'),
            $this->reportCell($instrument->location ?: '-', 'plant'),
            $this->reportCell(((int) ($instrument->interval_months ?: 12) / 12).' Tahun', 'text'),
            $this->reportCell($lastDate ? '○' : '', 'last_date', (bool) $overdue),
        ];
        foreach ($item['months'] as $month) {
            $cells[] = $this->reportCell($month['plan'] ? '○' : '', 'plan', $month['late']);
            $cells[] = $this->reportCell($month['actual'] ? '○' : '', 'actual');
        }
        $cells[] = $this->reportCell(
            $item['next_date']?->year === $year + 1 ? '○' : '',
            'future_plan',
            (bool) ($item['next_date'] && $this->schedules->isLate($item['next_date'], $instrument->calibration_type)),
        );
        $remark = trim((string) $latestRecord?->notes);
        if ($remark === '' && $latestRecord?->result === 'fail') {
            $remark = 'Rusak';
        }
        $cells[] = $this->reportCell($remark, 'remark');

        return [
            'id' => $instrument->id,
            'inst_no_new' => $instrument->inst_no_new ?: '-',
            'department' => $instrument->department,
            'location' => $instrument->location,
            'certificate' => $item['certificate'],
            'month_statuses' => $item['month_statuses'],
            'cells' => $cells,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function externalColumns(): array
    {
        $columns = [];
        foreach ([
            ['No.', 4.3, 'number'],
            ['Inst No.NEW', 12, 'instrument_no'],
            ['Instrument Name', 34, 'name'],
            ['Merk', 19.5, 'text'],
            ['Kap', 17.5, 'text'],
            ['Dept', 17, 'department'],
            ['PLANT', 15.66, 'plant'],
            ['Durasi Cal', 10.66, 'text'],
            ['Act', 5.4, 'last_date'],
        ] as [$label, $width, $kind]) {
            $columns[] = ['label' => $label, 'width' => $width, 'kind' => $kind, 'span' => 1];
        }
        foreach (range(1, 12) as $month) {
            $columns[] = ['label' => 'Plan', 'width' => 5.4, 'kind' => 'plan', 'month' => $month, 'span' => 1];
            $columns[] = ['label' => 'Act', 'width' => 5.4, 'kind' => 'actual', 'month' => $month, 'span' => 1];
        }
        $columns[] = ['label' => 'Plan', 'width' => 5.4, 'kind' => 'future_plan', 'span' => 1];
        $columns[] = ['label' => 'Remark', 'width' => 12.88, 'kind' => 'remark', 'span' => 2];

        return $columns;
    }

    protected function matchesStatusFilter(string $filter, string $status, string $certificate): bool
    {
        return match ($filter) {
            'late' => $status === 'Terlambat',
            'soon' => $status === 'Segera',
            'scheduled' => $status === 'Terjadwal',
            'nocert' => $certificate !== 'available',
            default => true,
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $data
     * @return array<string, mixed>
     */
    protected function buildMasterReport(int $year, array $data): array
    {
        $yearBlocks = [];
        $omittedPeriods = [];
        foreach (range($year - 5, $year) as $blockYear) {
            $counts = array_fill(1, 12, 0);
            foreach ($data as $item) {
                /** @var CalibrationInstrument $instrument */
                $instrument = $item['instrument'];
                $monthsWithActivity = [];
                foreach ($this->schedules->externalPlanDates($instrument) as $date) {
                    if ($date->year === $blockYear) {
                        $monthsWithActivity[$date->month] = true;
                    }
                }
                foreach ($instrument->records as $record) {
                    if ((int) $record->calibrated_at->year === $blockYear) {
                        $monthsWithActivity[$record->calibrated_at->month] = true;
                    }
                }
                foreach (array_keys($monthsWithActivity) as $month) {
                    $counts[$month]++;
                }
            }
            $months = array_keys(array_filter($counts, static fn (int $count): bool => $count > 0));
            if (count($months) > 4) {
                usort($months, static fn (int $left, int $right): int => $counts[$right] <=> $counts[$left] ?: $left <=> $right);
                $selectedMonths = array_slice($months, 0, 4);
                $omittedPeriods[$blockYear] = array_values(array_diff($months, $selectedMonths));
                $months = $selectedMonths;
            }
            sort($months);
            $yearBlocks[] = ['year' => $blockYear, 'months' => $months ?: [1]];
        }

        $columns = [];
        foreach ([
            ['No.', 4.3, 'number'],
            ['Inst No.', 12.89, 'instrument_no'],
            ['Nama Alat', 32, 'name'],
            ['Dep', 17, 'department'],
            ['KELAS', 8.5, 'class'],
            ['Durasi Cal', 9.5, 'duration'],
        ] as [$label, $width, $kind]) {
            $columns[] = ['label' => $label, 'width' => $width, 'kind' => $kind, 'span' => 1];
        }
        foreach ($yearBlocks as $block) {
            foreach ($block['months'] as $month) {
                $columns[] = ['label' => 'Plan', 'width' => 5.2, 'kind' => 'plan', 'year' => $block['year'], 'month' => $month, 'span' => 1];
                $columns[] = ['label' => 'Act', 'width' => 5.2, 'kind' => 'actual', 'year' => $block['year'], 'month' => $month, 'span' => 1];
            }
        }
        $columns[] = ['label' => 'NO SERTIFIKAT', 'width' => 22.33, 'kind' => 'certificate_no', 'span' => 1];
        $columns[] = ['label' => 'VENDOR', 'width' => 12, 'kind' => 'vendor', 'span' => 1];

        $rows = [];
        foreach ($data as $index => $item) {
            /** @var CalibrationInstrument $instrument */
            $instrument = $item['instrument'];
            $latestRecord = $item['latest_record'];
            $cells = [
                $this->reportCell($index + 1, 'number'),
                $this->reportCell($instrument->inst_no_new ?: $instrument->inst_no ?: '-', 'instrument_no'),
                $this->reportCell($instrument->name, 'name'),
                $this->reportCell($instrument->department ?: $instrument->location ?: '-', 'department'),
                $this->reportCell($this->instrumentClass($instrument->capacity), 'class'),
                $this->reportCell(((int) ($instrument->interval_months ?: 24) / 12).' th', 'duration'),
            ];
            $masterMonths = [];
            foreach ($yearBlocks as $block) {
                $planDates = $this->schedules->externalPlanDates($instrument)
                    ->filter(fn (CarbonImmutable $date): bool => $date->year === $block['year']);
                $recordsByMonth = $instrument->records
                    ->filter(fn (CalibrationRecord $record): bool => (int) $record->calibrated_at->year === $block['year'])
                    ->groupBy(fn (CalibrationRecord $record): int => (int) $record->calibrated_at->month);
                foreach ($block['months'] as $month) {
                    $monthPlanDates = $planDates->filter(fn (CarbonImmutable $date): bool => $date->month === $month);
                    $actual = $recordsByMonth->get($month)?->first();
                    $latePlan = $monthPlanDates->contains(fn (CarbonImmutable $date): bool => ! $instrument->records
                        ->contains(fn (CalibrationRecord $record): bool => CarbonImmutable::parse($record->calibrated_at)->greaterThanOrEqualTo($date))
                        && $this->schedules->isLate($date, 'master'));
                    $cells[] = $this->reportCell($monthPlanDates->isNotEmpty() ? '○' : '', 'plan', $latePlan);
                    $cells[] = $this->reportCell($actual ? '○' : '', 'actual');
                    if ($block['year'] === $year) {
                        $statuses = [];
                        if ($actual) {
                            $statuses[] = 'done';
                        }
                        if ($monthPlanDates->isNotEmpty()) {
                            $statuses[] = $latePlan ? 'late' : 'plan';
                        }
                        $masterMonths[$month - 1] = $statuses ?: ['empty'];
                    }
                }
            }
            $cells[] = $this->reportCell($latestRecord?->certificate_no ?? '', 'certificate_no');
            $cells[] = $this->reportCell($latestRecord?->vendor ?? '', 'vendor');
            $rows[] = [
                'id' => $instrument->id,
                'inst_no_new' => $instrument->inst_no_new ?: $instrument->inst_no ?: '-',
                'department' => $instrument->department,
                'location' => $instrument->location,
                'certificate' => $item['certificate'],
                'month_statuses' => array_replace(array_fill(0, 12, ['empty']), $masterMonths),
                'cells' => $cells,
            ];
        }

        return $this->report(
            'master',
            $year,
            'SCHEDULE KALIBRASI MASTER',
            'IPI KARAWANG ',
            $columns,
            ['fixed' => array_slice($columns, 0, 6), 'year_blocks' => $yearBlocks],
            $rows,
            $this->settings->get(),
            ['omitted_period_months' => $omittedPeriods],
        );
    }

    private function instrumentClass(?string $capacity): string
    {
        $capacity = trim((string) $capacity);

        return preg_match('/^(?:F|M)\d+(?:\b|$)/i', $capacity) ? $capacity : '';
    }
}
