<?php

namespace App\Http\Controllers;

use App\Models\CalibrationInstrument;
use App\Models\CalibrationPlan;
use App\Models\CalibrationRecord;
use App\Services\CalibrationScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CalibrationReminderController extends Controller
{
    public function index(Request $request, CalibrationScheduleService $schedules): JsonResponse
    {
        $today = CarbonImmutable::today();
        $items = collect();
        $user = $request->user();

        if ($user->can('calibration-internal.view')) {
            $plans = CalibrationPlan::query()
                ->with('instrument')
                ->whereDoesntHave('record')
                ->whereHas('instrument', fn ($query) => $query
                    ->where('is_active', true)
                    ->where('calibration_type', 'internal'))
                ->get();

            foreach ($plans as $plan) {
                $date = $schedules->internalPlanDate($plan);
                if ($date->subDays(CalibrationScheduleService::REMINDER_LEAD_DAYS)->greaterThan($today)) {
                    continue;
                }

                $items->push($this->reminderItem(
                    id: 'internal-'.$plan->id,
                    type: 'internal',
                    instrument: $plan->instrument,
                    date: $date,
                    graceMonths: CalibrationScheduleService::INTERNAL_GRACE_MONTHS,
                    today: $today,
                ));
            }
        }

        if ($user->can('calibration-external.view')) {
            $instruments = CalibrationInstrument::query()
                ->with(['records' => fn ($query) => $query->orderByDesc('calibrated_at')->orderByDesc('id')])
                ->where('is_active', true)
                ->where('calibration_type', 'external')
                ->get();

            foreach ($instruments as $instrument) {
                foreach ($schedules->externalPlanDates($instrument) as $date) {
                    $completed = $instrument->records->contains(
                        fn (CalibrationRecord $record): bool => CarbonImmutable::parse($record->calibrated_at)
                            ->greaterThanOrEqualTo($date),
                    );
                    if ($completed || $date->subDays(CalibrationScheduleService::REMINDER_LEAD_DAYS)->greaterThan($today)) {
                        continue;
                    }

                    $items->push($this->reminderItem(
                        id: 'external-'.$instrument->id.'-'.$date->toDateString(),
                        type: 'external',
                        instrument: $instrument,
                        date: $date,
                        graceMonths: CalibrationScheduleService::EXTERNAL_GRACE_MONTHS,
                        today: $today,
                    ));
                }
            }
        }

        $items = $items
            ->sortBy(fn (array $item): string => $item['plan_date'])
            ->values();

        return response()->json([
            'total' => $items->count(),
            'items' => $items->take(20)->values(),
        ]);
    }

    private function reminderItem(
        string $id,
        string $type,
        CalibrationInstrument $instrument,
        CarbonImmutable $date,
        int $graceMonths,
        CarbonImmutable $today,
    ): array {
        $graceDeadline = $date->addMonthsNoOverflow($graceMonths);
        $late = $today->greaterThan($graceDeadline);
        $status = $late ? 'late' : ($today->greaterThanOrEqualTo($date) ? 'grace' : 'upcoming');
        $routeName = $type === 'internal' ? 'calibration-internal' : 'calibration-external';

        return [
            'id' => $id,
            'type' => $type,
            'type_label' => $type === 'internal' ? 'Internal' : 'External',
            'instrument' => $instrument->inst_no_new ?: $instrument->inst_no ?: '-',
            'name' => $instrument->name,
            'plan_date' => $date->toDateString(),
            'plan_date_label' => $date->format('d M Y'),
            'grace_deadline_label' => $graceDeadline->format('d M Y'),
            'status' => $status,
            'status_label' => match ($status) {
                'late' => 'Terlambat',
                'grace' => 'Masa tenggang',
                default => 'Mendatang',
            },
            'url' => route($routeName, ['year' => $date->year]),
        ];
    }
}
