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

    public function regeneratePlans(CalibrationInstrument $instrument): void
    {
        if ($instrument->calibration_type !== 'internal' || ! $instrument->first_plan_month) {
            return;
        }

        $startYear = (int) ($instrument->plan_start_year ?: CarbonImmutable::today()->year);
        $targetYears = [$startYear, $startYear + 1];
        $plans = $instrument->plans()->with('record')->get();
        $uncompletedPlans = $plans->filter(fn (CalibrationPlan $plan): bool => $plan->record === null);

        DB::transaction(function () use ($instrument, $plans, $uncompletedPlans, $targetYears, $startYear): void {
            foreach ($uncompletedPlans as $plan) {
                $plan->delete();
            }

            foreach ($targetYears as $year) {
                $planMonths = $this->internalMonths((int) $instrument->first_plan_month);
                $completedPlans = $plans
                    ->filter(fn (CalibrationPlan $plan): bool => $plan->plan_year === $year && $plan->record !== null)
                    ->sortBy('plan_month')
                    ->values();
                $plansByTargetMonth = $completedPlans
                    ->filter(fn (CalibrationPlan $plan): bool => in_array($plan->plan_month, $planMonths, true))
                    ->keyBy('plan_month');
                $assignedPlans = collect();
                foreach ($planMonths as $month) {
                    $existing = $plansByTargetMonth->get($month);
                    if ($existing) {
                        $assignedPlans->put($month, $existing);
                        continue;
                    }

                    $next = $completedPlans->first(
                        fn (CalibrationPlan $plan): bool => ! $assignedPlans->contains('id', $plan->id),
                    );
                    if ($next) {
                        $assignedPlans->put($month, $next);
                    }
                }

                foreach ($assignedPlans->values() as $index => $plan) {
                    $plan->update(['plan_month' => 13 + $index]);
                }
                foreach ($assignedPlans as $month => $plan) {
                    $plan->update(['plan_year' => $year, 'plan_month' => $month]);
                }

                foreach ($planMonths as $month) {
                    CalibrationPlan::firstOrCreate([
                        'instrument_id' => $instrument->id,
                        'plan_year' => $year,
                        'plan_month' => $month,
                    ]);
                }
            }
        });
    }

    public function plansNeedRegeneration(CalibrationInstrument $instrument): bool
    {
        if ($instrument->calibration_type !== 'internal' || ! $instrument->first_plan_month) {
            return false;
        }

        $startYear = (int) ($instrument->plan_start_year ?: CarbonImmutable::today()->year);
        $plans = $instrument->plans()->with('record')->get(['id', 'plan_year', 'plan_month']);
        $completedPlans = $plans
            ->filter(fn (CalibrationPlan $plan): bool => $plan->record !== null)
            ->map(fn (CalibrationPlan $plan): string => $plan->plan_year.'-'.$plan->plan_month)
            ->all();
        $actualUncompletedPlans = $plans
            ->reject(fn (CalibrationPlan $plan): bool => $plan->record !== null)
            ->map(fn (CalibrationPlan $plan): string => $plan->plan_year.'-'.$plan->plan_month)
            ->sort()
            ->values()
            ->all();
        $expectedUncompletedPlans = collect([$startYear, $startYear + 1])
            ->flatMap(fn (int $year): array => collect($this->internalMonths((int) $instrument->first_plan_month))
                ->map(fn (int $month): string => $year.'-'.$month)
                ->all())
            ->reject(fn (string $plan): bool => in_array($plan, $completedPlans, true))
            ->sort()
            ->values()
            ->all();

        return $actualUncompletedPlans !== $expectedUncompletedPlans;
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
