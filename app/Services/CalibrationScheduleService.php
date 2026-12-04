<?php

namespace App\Services;

use App\Models\CalibrationInstrument;
use App\Models\CalibrationPlan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class CalibrationScheduleService
{
    public function createInitialPlans(CalibrationInstrument $instrument, int $startYear): void
    {
        if ($instrument->calibration_type !== 'internal' || ! $instrument->first_plan_month) {
            return;
        }

        foreach ([$startYear, $startYear + 1] as $year) {
            foreach ($this->internalMonths((int) $instrument->first_plan_month) as $month) {
                CalibrationPlan::firstOrCreate([
                    'instrument_id' => $instrument->id,
                    'plan_year' => $year,
                    'plan_month' => $month,
                ]);
            }
        }
    }

    public function regenerateFuturePlans(CalibrationInstrument $instrument): void
    {
        if ($instrument->calibration_type !== 'internal' || ! $instrument->first_plan_month) {
            return;
        }

        $today = CarbonImmutable::today();
        $startYear = (int) ($instrument->plan_start_year ?: $today->year);
        $futurePlans = $instrument->plans()
            ->where(function ($query) use ($today): void {
                $query->where('plan_year', '>', $today->year)
                    ->orWhere(function ($query) use ($today): void {
                        $query->where('plan_year', $today->year)
                            ->where('plan_month', '>=', $today->month);
                    });
            })
            ->whereDoesntHave('record')
            ->get();

        DB::transaction(function () use ($instrument, $futurePlans, $today, $startYear): void {
            foreach ($futurePlans as $plan) {
                $plan->delete();
            }

            foreach ([$startYear, $startYear + 1] as $year) {
                foreach ($this->internalMonths((int) $instrument->first_plan_month) as $month) {
                    if ($year === $today->year && $month < $today->month) {
                        continue;
                    }

                    CalibrationPlan::firstOrCreate([
                        'instrument_id' => $instrument->id,
                        'plan_year' => $year,
                        'plan_month' => $month,
                    ]);
                }
            }
        });
    }

    public function generatePlansForYear(int $year): int
    {
        $created = 0;
        $instruments = CalibrationInstrument::query()
            ->where('is_active', true)
            ->where('calibration_type', 'internal')
            ->whereNotNull('first_plan_month')
            ->get();

        foreach ($instruments as $instrument) {
            foreach ($this->internalMonths((int) $instrument->first_plan_month) as $month) {
                $plan = CalibrationPlan::firstOrCreate([
                    'instrument_id' => $instrument->id,
                    'plan_year' => $year,
                    'plan_month' => $month,
                ]);
                $created += (int) $plan->wasRecentlyCreated;
            }
        }

        return $created;
    }

    public function internalMonths(int $firstMonth): array
    {
        $firstMonth = (($firstMonth - 1) % 6) + 1;

        return [$firstMonth, $firstMonth + 6];
    }

    public function nextExternalDate(CalibrationInstrument $instrument, ?string $calibratedAt = null): ?CarbonImmutable
    {
        $date = $calibratedAt
            ? CarbonImmutable::parse($calibratedAt)
            : ($instrument->last_calibrated_at ? CarbonImmutable::parse($instrument->last_calibrated_at) : null);

        return $date?->addMonthsNoOverflow((int) ($instrument->interval_months ?: 12));
    }
}
