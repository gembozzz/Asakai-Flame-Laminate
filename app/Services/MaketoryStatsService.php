<?php

namespace App\Services;

use App\Models\MaketoryScan;
use App\Models\SchProd;
use App\Models\SchProdHeader;
use App\Support\MaketoryProductionDay;
use Carbon\CarbonImmutable;

class MaketoryStatsService
{
    public function __construct(private readonly MaketoryProductionDay $productionDay) {}

    /**
     * @return array{schedule: float, actual: float, achievement: float|string, production_date: string, unit: string, scan_count: int}
     */
    public function today(): array
    {
        return $this->forDate($this->productionDate());
    }

    public function productionDate(): CarbonImmutable
    {
        return $this->productionDay->today();
    }

    /**
     * @return array{schedule: float, actual: float, achievement: float|string, production_date: string, unit: string, scan_count: int}
     */
    public function forDate(CarbonImmutable $date): array
    {
        $latestSchedules = SchProdHeader::query()
            ->whereDate('schedule_date', $date->toDateString())
            ->whereNull('archived_at')
            ->whereRaw(
                'id = (SELECT latest.id FROM sch_prod_headers AS latest WHERE latest.schedule_date = sch_prod_headers.schedule_date AND latest.shift = sch_prod_headers.shift AND latest.archived_at IS NULL ORDER BY latest.id DESC LIMIT 1)'
            )
            ->whereHas('items')
            ->select('prod_id');

        $schedule = (float) SchProd::query()
            ->products()
            ->whereIn('schprod_id', $latestSchedules)
            ->sum('meter');
        $actual = (float) MaketoryScan::query()
            ->whereDate('scan_date', $date->toDateString())
            ->sum('qty');
        $scanCount = MaketoryScan::query()
            ->whereDate('scan_date', $date->toDateString())
            ->count();
        $schedule = round($schedule, 2);
        $actual = round($actual, 2);

        return [
            'schedule' => $schedule,
            'actual' => $actual,
            'achievement' => $schedule > 0 ? round($actual / $schedule * 100, 1) : '-',
            'production_date' => $date->toDateString(),
            'unit' => 'M',
            'scan_count' => $scanCount,
        ];
    }
}
