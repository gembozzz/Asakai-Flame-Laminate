<?php

namespace App\Http\Controllers;

use App\Http\Requests\CalibrationExternalRecordRequest;
use App\Http\Requests\CalibrationInstrumentRequest;
use App\Http\Requests\CalibrationInternalRecordRequest;
use App\Models\CalibrationInstrument;
use App\Models\CalibrationPlan;
use App\Models\CalibrationRecord;
use App\Services\CalibrationImportService;
use App\Services\CalibrationScheduleService;
use App\Services\CertificateUploadService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CalibrationController extends Controller
{
    private const MASTER_FILTERABLE_COLUMNS = [
        'inst_no',
        'inst_no_new',
        'name',
        'brand',
        'capacity',
        'department',
        'location',
        'type',
        'frequency',
        'plan',
    ];

    public function master(): \Illuminate\View\View
    {
        return view('calibration.master', [
            'suggestions' => $this->masterSuggestions(),
            'counts' => [
                'all' => CalibrationInstrument::count(),
                'internal' => CalibrationInstrument::where('calibration_type', 'internal')->count(),
                'external' => CalibrationInstrument::where('calibration_type', 'external')->count(),
                'master' => CalibrationInstrument::where('calibration_type', 'master')->count(),
            ],
        ]);
    }

    public function masterData(Request $request): JsonResponse
    {
        $request->validate([
            'draw' => ['nullable', 'integer', 'min:0'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:1', 'max:100'],
            'search.value' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', 'in:all,internal,external,master'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
        ]);

        $query = CalibrationInstrument::query()->where('is_active', true);
        $type = $request->input('type', 'all');
        if ($type !== 'all') {
            $query->where('calibration_type', $type);
        }

        $recordsTotal = (clone $query)->count();
        $search = trim((string) $request->input('search.value', ''));
        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                foreach (['inst_no', 'inst_no_new', 'name', 'brand', 'capacity', 'department', 'location'] as $column) {
                    $builder->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        }
        $instruments = $query->with('plans')
            ->orderByRaw('COALESCE(inst_no_new, inst_no)')
            ->orderBy('id')
            ->get();
        $filters = $request->input('filters', []);
        foreach (array_keys($filters) as $column) {
            if (! in_array($column, self::MASTER_FILTERABLE_COLUMNS, true)) {
                throw ValidationException::withMessages([
                    "filters.$column" => 'Kolom filter tidak diizinkan.',
                ]);
            }
        }

        $rows = $instruments->map(function (CalibrationInstrument $instrument): array {
            $values = $this->masterColumnValues($instrument);
            $editPayload = [
                'id' => $instrument->id,
                'inst_no' => $values['inst_no'],
                'name' => $instrument->name,
                'brand' => $instrument->brand,
                'capacity' => $instrument->capacity,
                'department' => $instrument->department,
                'location' => $instrument->location,
                'calibration_type' => $instrument->calibration_type,
            ];

            return [
                'values' => $values,
                'row' => [
                    'inst_no' => '<strong>'.e($values['inst_no']).'</strong>',
                    'name' => e($values['name']),
                    'brand' => e($values['brand']),
                    'capacity' => e($values['capacity']),
                    'department' => e($values['department']),
                    'location' => e($values['location']),
                    'type' => match ($instrument->calibration_type) {
                        'internal' => '<span class="kal-badge kal-badge-internal">Internal</span>',
                        'master' => '<span class="kal-badge kal-badge-external">Master Alat</span>',
                        default => '<span class="kal-badge kal-badge-external">External</span>',
                    },
                    'frequency' => e($values['frequency']),
                    'plan' => e($values['plan']),
                    'actions' => $this->masterActions($instrument, $editPayload),
                ],
            ];
        });
        $rows = $rows->filter(fn (array $item): bool => $this->matchesCalibrationFilters($item['values'], $filters));
        $recordsFiltered = $rows->count();
        $start = max(0, (int) $request->input('start', 0));
        $length = (int) $request->input('length', 10);
        $rows = $rows->slice($start, $length)->values()->map(
            fn (array $item, int $index): array => [
                'number' => (string) ($start + $index + 1),
                ...$item['row'],
            ],
        );

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    public function masterFilterOptions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'column' => ['required', 'string', 'in:'.implode(',', self::MASTER_FILTERABLE_COLUMNS)],
            'type' => ['nullable', 'in:all,internal,external,master'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
            'option_search' => ['nullable', 'string', 'max:255'],
            'global_search' => ['nullable', 'string', 'max:200'],
        ]);
        $column = $validated['column'];
        $filters = $validated['filters'] ?? [];
        foreach (array_keys($filters) as $filterColumn) {
            if (! in_array($filterColumn, self::MASTER_FILTERABLE_COLUMNS, true)) {
                throw ValidationException::withMessages([
                    "filters.$filterColumn" => 'Kolom filter tidak diizinkan.',
                ]);
            }
        }

        $query = CalibrationInstrument::query()->where('is_active', true);
        $type = $validated['type'] ?? 'all';
        if ($type !== 'all') {
            $query->where('calibration_type', $type);
        }
        $search = trim($validated['global_search'] ?? '');
        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                foreach (['inst_no', 'inst_no_new', 'name', 'brand', 'capacity', 'department', 'location'] as $field) {
                    $builder->orWhere($field, 'like', '%'.$search.'%');
                }
            });
        }

        $values = $query->with('plans')
            ->orderByRaw('COALESCE(inst_no_new, inst_no)')
            ->orderBy('id')
            ->get()
            ->map(fn (CalibrationInstrument $instrument): array => $this->masterColumnValues($instrument))
            ->filter(fn (array $row): bool => $this->matchesCalibrationFilters($row, $filters, $column))
            ->pluck($column)
            ->unique()
            ->filter(fn (string $value): bool => stripos($value, $validated['option_search'] ?? '') !== false)
            ->sort(fn (string $left, string $right): int => strnatcasecmp($left, $right))
            ->values();

        return response()->json([
            'column' => $column,
            'values' => $values->take(500)->map(fn (string $value): array => [
                'value' => $value,
                'label' => $value,
            ])->all(),
            'truncated' => $values->count() > 500,
        ]);
    }

    private function masterColumnValues(CalibrationInstrument $instrument): array
    {
        $instrumentNo = $instrument->inst_no_new ?: $instrument->inst_no ?: '-';
        $nextDate = in_array($instrument->calibration_type, ['external', 'master'], true)
            ? app(CalibrationScheduleService::class)->nextExternalDate($instrument)
            : null;
        $internalMonths = $instrument->calibration_type === 'internal' && $instrument->first_plan_month
            ? app(CalibrationScheduleService::class)->internalMonths((int) $instrument->first_plan_month)
            : [];
        if ($instrument->calibration_type === 'internal' && $internalMonths === []) {
            $plans = $instrument->relationLoaded('plans')
                ? $instrument->plans
                : $instrument->plans()->get();
            $internalMonths = $plans
                ->where('plan_year', $instrument->plan_start_year ?: now()->year)
                ->sortBy('plan_month')
                ->pluck('plan_month')
                ->all();
        }

        return [
            'inst_no' => $instrumentNo,
            'inst_no_new' => $instrumentNo,
            'name' => $instrument->name,
            'brand' => $instrument->brand ?: '-',
            'capacity' => $instrument->capacity ?: '-',
            'department' => $instrument->department,
            'location' => $instrument->location,
            'type' => match ($instrument->calibration_type) {
                'internal' => 'Internal',
                'master' => 'Master Alat',
                default => 'External',
            },
            'frequency' => $instrument->calibration_type === 'internal'
                ? (count($internalMonths) === 1 ? '1× / tahun' : (count($internalMonths) === 0 ? 'Belum diatur' : '2× / tahun · 6 bln'))
                : ($instrument->interval_months ? '1× per '.((int) $instrument->interval_months / 12).' tahun' : 'Belum diatur'),
            'plan' => $instrument->calibration_type === 'internal'
                ? (collect($internalMonths)->map(fn (int $month): string => self::monthShort($month))->implode(' · ') ?: '-')
                : ($nextDate ? self::monthShort($nextDate->month).' '.$nextDate->year : 'Belum ada data'),
        ];
    }

    private function matchesCalibrationFilters(array $row, array $filters, ?string $exceptColumn = null): bool
    {
        foreach ($filters as $column => $values) {
            if ($column === $exceptColumn || $values === []) {
                continue;
            }
            $selected = array_map(fn (string $value): string => mb_strtolower(trim($value)), $values);
            if (! in_array(mb_strtolower(trim((string) ($row[$column] ?? ''))), $selected, true)) {
                return false;
            }
        }

        return true;
    }

    private function masterSuggestions(): array
    {
        $suggestions = config('calibration.suggestions', []);
        foreach (['name', 'brand', 'department'] as $column) {
            $storedValues = CalibrationInstrument::query()
                ->whereNotNull($column)
                ->where($column, '<>', '')
                ->distinct()
                ->pluck($column)
                ->all();
            $unique = [];
            foreach ([...($suggestions[$column] ?? []), ...$storedValues] as $value) {
                $normalized = mb_strtolower(trim((string) $value));
                if ($normalized !== '') {
                    $unique[$normalized] = trim((string) $value);
                }
            }
            natcasesort($unique);
            $suggestions[$column] = array_values($unique);
        }

        return $suggestions;
    }

    public function importInstruments(Request $request, CalibrationImportService $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:20480'],
            'dry_run' => ['sometimes', 'boolean'],
        ]);

        $file = $request->file('file');
        $dryRun = $request->boolean('dry_run');

        try {
            $summary = $dryRun
                ? $importer->importWorkbook($file->getPathname(), true)
                : DB::transaction(fn (): array => $importer->importWorkbook($file->getPathname()));
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'File Excel tidak dapat diproses. Pastikan workbook berisi sheet INTERNAL atau EXTERNAL dengan format daftar alat ukur.',
            ], 422);
        }

        return response()->json($summary);
    }

    public function storeInstrument(
        CalibrationInstrumentRequest $request,
    ): JsonResponse {
        $data = $this->instrumentData($request->validated());
        $instrument = CalibrationInstrument::create($data + [
            'first_plan_month' => null,
            'plan_day' => 25,
            'plan_start_year' => null,
            'interval_months' => null,
            'last_calibrated_at' => null,
        ]);

        return response()->json([
            'message' => 'Alat '.$instrument->inst_no_new.' berhasil disimpan. Atur schedule melalui halaman Schedule '.$this->calibrationTypeLabel($instrument->calibration_type).'.',
            'instrument' => $instrument,
        ], 201);
    }

    public function updateInstrument(
        CalibrationInstrumentRequest $request,
        CalibrationInstrument $instrument,
    ): JsonResponse {
        $data = $this->instrumentData($request->validated());
        $typeChanged = $instrument->calibration_type !== $data['calibration_type'];

        if ($typeChanged && ($instrument->records()->exists() || $instrument->plans()->exists())) {
            throw ValidationException::withMessages([
                'calibration_type' => 'Tipe kalibrasi tidak dapat diubah setelah alat memiliki schedule atau riwayat aktual.',
            ]);
        }

        if ($typeChanged) {
            $instrument->forceFill([
                'interval_months' => null,
                'first_plan_month' => null,
                'plan_day' => 25,
                'plan_start_year' => null,
                'last_calibrated_at' => null,
            ]);
        }
        $instrument->fill($data)->save();
        $instrument->refresh();

        return response()->json([
            'message' => 'Data alat '.($instrument->inst_no_new ?: $instrument->inst_no).' berhasil diperbarui.',
            'instrument' => $instrument,
        ]);
    }

    public function updateInternalSchedule(
        Request $request,
        CalibrationInstrument $instrument,
        CalibrationScheduleService $schedules,
    ): JsonResponse {
        abort_unless($instrument->calibration_type === 'internal', 404);

        $validated = $request->validate([
            'first_plan_month' => ['required', 'integer', 'between:1,12'],
            'plan_day' => ['required', 'integer', 'between:1,31'],
            'plan_start_year' => ['required', 'integer', 'between:2020,2100'],
        ]);
        $month = (int) $validated['first_plan_month'];
        DB::transaction(function () use ($instrument, $month, $validated, $schedules): void {
            $instrument->forceFill([
                'first_plan_month' => $month > 6 ? $month - 6 : $month,
                'plan_day' => (int) $validated['plan_day'],
                'plan_start_year' => (int) $validated['plan_start_year'],
            ])->save();
            $schedules->regeneratePlans($instrument);
        });

        return response()->json([
            'message' => 'Schedule Internal untuk '.($instrument->inst_no_new ?: $instrument->inst_no).' berhasil disimpan.',
        ]);
    }

    public function updateExternalSchedule(
        Request $request,
        CalibrationInstrument $instrument,
    ): JsonResponse {
        return $this->updateIntervalSchedule($request, $instrument, 'external');
    }

    public function updateMasterSchedule(
        Request $request,
        CalibrationInstrument $instrument,
    ): JsonResponse {
        return $this->updateIntervalSchedule($request, $instrument, 'master');
    }

    private function updateIntervalSchedule(
        Request $request,
        CalibrationInstrument $instrument,
        string $type,
    ): JsonResponse {
        abort_unless($instrument->calibration_type === $type, 404);

        $validated = $request->validate([
            'interval_months' => ['required', 'integer', 'in:12,24'],
            'last_calibrated_at' => ['nullable', 'date'],
        ]);
        $latestRecord = $instrument->records()
            ->orderByDesc('calibrated_at')
            ->orderByDesc('id')
            ->first();
        $lastDate = $validated['last_calibrated_at']
            ?? $latestRecord?->calibrated_at?->toDateString()
            ?? $instrument->last_calibrated_at?->toDateString();

        if ($latestRecord && $lastDate !== $latestRecord->calibrated_at?->toDateString()) {
            throw ValidationException::withMessages([
                'last_calibrated_at' => 'Tanggal kalibrasi terakhir mengikuti riwayat aktual dan tidak dapat diubah dari pengaturan schedule.',
            ]);
        }

        DB::transaction(function () use ($instrument, $validated, $lastDate, $latestRecord, $request): void {
            $instrument->forceFill([
                'interval_months' => (int) $validated['interval_months'],
                'last_calibrated_at' => $lastDate,
            ])->save();

            if (! $latestRecord && $lastDate) {
                $instrument->records()->create([
                    'calibrated_at' => $lastDate,
                    'result' => 'pass',
                    'created_by' => $request->user()->getAuthIdentifier(),
                    'updated_by' => $request->user()->getAuthIdentifier(),
                ]);
            }
        });

        return response()->json([
            'message' => 'Schedule '.($type === 'master' ? 'Master Alat' : 'External').' untuk '.($instrument->inst_no_new ?: $instrument->inst_no).' berhasil disimpan.',
        ]);
    }

    public function destroyInstrument(CalibrationInstrument $instrument): JsonResponse
    {
        $instrument->delete();

        return response()->json(['message' => 'Alat berhasil diarsipkan. Riwayat kalibrasi tetap disimpan.']);
    }

    public function internal(): \Illuminate\View\View
    {
        return view('calibration.internal');
    }

    public function internalData(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'between:2020,2100'],
            'filter' => ['nullable', 'in:all,month,late'],
            'search' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
        ]);
        $selectedFilters = $this->validateScheduleFilters($validated['filters'] ?? []);
        $year = (int) ($validated['year'] ?? now()->year);
        $filter = $validated['filter'] ?? 'all';
        $search = trim($validated['search'] ?? '');
        $today = CarbonImmutable::today();
        $schedules = app(CalibrationScheduleService::class);

        $instrumentQuery = CalibrationInstrument::query()
            ->where('is_active', true)
            ->where('calibration_type', 'internal')
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                foreach (['inst_no', 'inst_no_new', 'name', 'brand', 'department', 'location'] as $column) {
                    $query->orWhere($column, 'like', '%'.$search.'%');
                }
            }))
            ->when($filter === 'month', fn (Builder $query) => $query->whereHas('plans', function (Builder $query) use ($year, $today): void {
                $month = $year > $today->year ? 1 : $today->month;
                $query->where('plan_year', $year)->where('plan_month', $month)->whereDoesntHave('record');
            }))
            ->orderByRaw('COALESCE(inst_no_new, inst_no)')
            ->orderBy('id');

        $instruments = $instrumentQuery->get();
        $instrumentIds = $instruments->pluck('id');
        $plans = CalibrationPlan::query()
            ->with('record')
            ->whereIn('instrument_id', $instrumentIds)
            ->where('plan_year', $year)
            ->get()
            ->groupBy('instrument_id');
        $yearRecords = CalibrationRecord::query()
            ->with('plan')
            ->whereIn('instrument_id', $instrumentIds)
            ->whereYear('calibrated_at', $year)
            ->orderByDesc('calibrated_at')
            ->get()
            ->groupBy('instrument_id');

        $rows = $instruments->map(function (CalibrationInstrument $instrument) use ($plans, $yearRecords, $year, $today, $schedules): array {
            $instrumentPlans = $plans->get($instrument->id, collect())->keyBy('plan_month');
            $actualRecords = $yearRecords->get($instrument->id, collect())
                ->groupBy(fn (CalibrationRecord $record): int => (int) $record->calibrated_at->month);
            $recordPayload = function (?CalibrationRecord $record, ?CalibrationPlan $plan = null): ?array {
                if (! $record) {
                    return null;
                }

                $recordPlan = $plan ?: $record->plan;

                return [
                    'id' => $record->id,
                    'plan_id' => $record->plan_id,
                    'plan_month' => $recordPlan?->plan_month,
                    'plan_year' => $recordPlan?->plan_year,
                    'calibrated_at' => $record->calibrated_at?->format('Y-m-d'),
                    'date' => $record->calibrated_at?->format('d/m'),
                    'result' => $record->result,
                    'performed_by' => $record->performed_by,
                    'certificate_no' => $record->certificate_no,
                    'certificate_name' => $record->certificate_name,
                    'certificate_url' => $record->certificate_path ? route('calibration.certificate', $record) : null,
                    'notes' => $record->notes,
                ];
            };
            $months = [];
            foreach (range(1, 12) as $month) {
                $plan = $instrumentPlans->get($month);
                $actual = $actualRecords->get($month)?->first();
                $planRecord = $plan?->record;
                $planStatus = ! $plan ? null : (
                    $planRecord || ! $schedules->isLate(
                        $schedules->internalPlanDate($plan),
                        'internal',
                        $today,
                    ) ? 'plan' : 'late'
                );
                $actualPayload = $recordPayload($actual);
                $months[] = [
                    'month' => $month,
                    'plan_id' => $plan?->id ?: $actual?->plan_id,
                    'plan_month' => $plan?->plan_month ?? $actualPayload['plan_month'] ?? null,
                    'plan_year' => $plan?->plan_year ?? $actualPayload['plan_year'] ?? null,
                    'plan_status' => $planStatus,
                    'record_id' => $actual?->id ?: $planRecord?->id,
                    'status' => $actual ? 'done' : ($planStatus ?: 'empty'),
                    'date' => $actualPayload['date'] ?? null,
                    'record' => $actualPayload ?: $recordPayload($planRecord, $plan),
                    'plan_record' => $recordPayload($planRecord, $plan),
                    'actual' => $actualPayload,
                ];
            }
            $instrumentRecords = $yearRecords->get($instrument->id, collect());
            $latestRecord = $instrumentRecords->first();
            $certificateRecords = $instrumentRecords->filter(
                fn (CalibrationRecord $record): bool => (bool) ($record->certificate_path || $record->certificate_legacy),
            );
            $previewableCertificates = $certificateRecords
                ->filter(fn (CalibrationRecord $record): bool => (bool) $record->certificate_path)
                ->map(function (CalibrationRecord $record): array {
                    $extension = strtolower(pathinfo($record->certificate_path, PATHINFO_EXTENSION));

                    return [
                        'record_id' => $record->id,
                        'url' => route('calibration.certificate.preview', $record),
                        'type' => in_array($extension, ['jpg', 'jpeg', 'png'], true)
                            ? 'image'
                            : ($extension === 'pdf' ? 'pdf' : 'file'),
                        'date' => $record->calibrated_at?->format('d/m'),
                    ];
                })
                ->values()
                ->all();
            $latestPreviewableCertificate = $certificateRecords->first(
                fn (CalibrationRecord $record): bool => (bool) $record->certificate_path,
            );
            $certificateExtension = strtolower(pathinfo($latestPreviewableCertificate?->certificate_path ?? '', PATHINFO_EXTENSION));

            return [
                'id' => $instrument->id,
                'inst_no' => $instrument->inst_no ?: '-',
                'inst_no_new' => $instrument->inst_no_new ?: '-',
                'name' => $instrument->name,
                'brand' => $instrument->brand,
                'capacity' => $instrument->capacity,
                'department' => $instrument->department,
                'location' => $instrument->location,
                'first_plan_month' => $instrument->first_plan_month,
                'plan_day' => $instrument->plan_day ?: 25,
                'plan_start_year' => $instrument->plan_start_year,
                'months' => $months,
                'certificate' => ! $latestRecord ? 'none' : (
                    $certificateRecords->isNotEmpty() ? 'available' : 'missing'
                ),
                'certificates' => $previewableCertificates,
                'certificate_preview_url' => $latestPreviewableCertificate?->certificate_path
                    ? route('calibration.certificate.preview', $latestPreviewableCertificate)
                    : null,
                'certificate_preview_type' => in_array($certificateExtension, ['jpg', 'jpeg', 'png'], true)
                    ? 'image'
                    : ($certificateExtension === 'pdf' ? 'pdf' : null),
                'certificate_name' => $latestPreviewableCertificate?->certificate_name,
                'latest_record_id' => $latestRecord?->id,
            ];
        })->filter(function (array $row) use ($filter, $selectedFilters): bool {
            $matchesLateFilter = $filter !== 'late' || collect($row['months'])
                ->contains(fn (array $month): bool => $month['plan_status'] === 'late');

            return $matchesLateFilter && $this->scheduleRowMatchesFilters($row, $selectedFilters);
        })
            ->values();
        $total = $rows->count();
        $lastPage = max(1, (int) ceil($total / 10));
        $page = min(max(1, (int) ($validated['page'] ?? 1)), $lastPage);
        $pageRows = $rows->slice(($page - 1) * 10, 10)->values();
        $filterOptions = $this->scheduleFilterOptions(
            CalibrationInstrument::query()
                ->where('is_active', true)
                ->where('calibration_type', 'internal')
                ->orderByRaw('COALESCE(inst_no_new, inst_no)')
                ->orderBy('id')
                ->get(['id', 'inst_no', 'inst_no_new', 'name', 'brand', 'capacity', 'department', 'location']),
        );

        $activeIds = CalibrationInstrument::query()
            ->where('is_active', true)
            ->where('calibration_type', 'internal')
            ->pluck('id');
        $yearPlans = CalibrationPlan::query()->whereIn('instrument_id', $activeIds)->where('plan_year', $year);
        $planCount = (clone $yearPlans)->count();
        $doneCount = CalibrationRecord::query()->whereIn('plan_id', (clone $yearPlans)->select('id'))->count();
        $summaryMonth = $year > $today->year ? 1 : $today->month;
        $monthPlanQuery = CalibrationPlan::query()
            ->whereIn('instrument_id', $activeIds)
            ->where('plan_year', $year)
            ->where('plan_month', $summaryMonth)
            ->whereDoesntHave('record');
        $lateCount = CalibrationPlan::query()
            ->whereIn('instrument_id', $activeIds)
            ->whereDoesntHave('record')
            ->get()
            ->filter(fn (CalibrationPlan $plan): bool => $schedules->isLate(
                $schedules->internalPlanDate($plan),
                'internal',
                $today,
            ))
            ->count();

        return response()->json([
            'rows' => $pageRows,
            'pagination' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'from' => $total ? (($page - 1) * 10 + 1) : null,
                'to' => $total ? min($page * 10, $total) : null,
                'total' => $total,
            ],
            'summary' => [
                'total_instruments' => CalibrationInstrument::where('is_active', true)->where('calibration_type', 'internal')->count(),
                'plan_count' => $planCount,
                'done_count' => $doneCount,
                'completion_percent' => $planCount > 0 ? round($doneCount / $planCount * 100, 1) : 0,
                'month_pending' => $monthPlanQuery->count(),
                'late_count' => $lateCount,
                'month_label' => $year > $today->year ? 'Januari '.$year : self::monthLong($summaryMonth),
            ],
            'year' => $year,
            'months' => collect(range(1, 12))->map(fn (int $month): array => [
                'number' => $month,
                'label' => self::monthShort($month),
                'plans' => (clone $yearPlans)->where('plan_month', $month)->count(),
            ]),
            'filter_options' => $filterOptions,
        ]);
    }

    public function external(): \Illuminate\View\View
    {
        return $this->schedulePage('external');
    }

    public function masterSchedule(): \Illuminate\View\View
    {
        return $this->schedulePage('master');
    }

    private function schedulePage(string $type): \Illuminate\View\View
    {
        $master = $type === 'master';

        return view('calibration.external', [
            'scheduleTypeLabel' => $master ? 'Master Alat' : 'External',
            'scheduleTotalLabel' => $master ? 'Total Master Alat' : 'Total alat external',
            'scheduleDescription' => $master
                ? 'Schedule kalibrasi Master Alat · plan mengikuti interval kalibrasi yang ditentukan.'
                : 'Gaya, Suhu, Tekanan & Kekerasan · IPI Karawang · dikalibrasi lab/vendor luar',
            'scheduleDataUrl' => route($master ? 'calibration-master-schedule.data' : 'calibration-external.data'),
            'scheduleRecordUrl' => route(
                $master ? 'calibration-master-schedule.record.store' : 'calibration-external.record.store',
                ['instrument' => '__ID__'],
            ),
            'scheduleRecordPermission' => $master
                ? 'calibration-master-schedule.record'
                : 'calibration-external.record',
            'scheduleSetupUrl' => route(
                $master ? 'calibration-master-schedule.setup' : 'calibration-external.setup',
                ['instrument' => '__ID__'],
            ),
            'scheduleSetupPermission' => $master
                ? 'calibration-master-schedule.setup'
                : 'calibration-external.setup',
            'scheduleType' => $type,
            'scheduleTypeLabel' => $master ? 'Master Alat' : 'External',
            'scheduleExportUrl' => route($master ? 'calibration.master-schedule.export' : 'calibration.external.export'),
            'schedulePdfUrl' => route($master ? 'calibration.master-schedule.pdf' : 'calibration.external.pdf'),
        ]);
    }

    public function externalData(Request $request): JsonResponse
    {
        return $this->intervalScheduleData($request, 'external');
    }

    public function masterScheduleData(Request $request): JsonResponse
    {
        return $this->intervalScheduleData($request, 'master');
    }

    private function intervalScheduleData(Request $request, string $type): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'between:2020,2100'],
            'filter' => ['nullable', 'in:all,late,soon,scheduled,nocert'],
            'search' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'min:1'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
        ]);
        $selectedFilters = $this->validateScheduleFilters($validated['filters'] ?? []);
        $year = (int) ($validated['year'] ?? now()->year);
        $filter = $validated['filter'] ?? 'all';
        $search = trim($validated['search'] ?? '');
        $today = CarbonImmutable::today();
        $schedules = app(CalibrationScheduleService::class);
        $instruments = CalibrationInstrument::query()
            ->with(['records' => fn ($query) => $query->orderByDesc('calibrated_at')->orderByDesc('id')])
            ->where('is_active', true)
            ->where('calibration_type', $type)
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $query) use ($search): void {
                foreach (['inst_no', 'inst_no_new', 'name', 'brand', 'department', 'location'] as $column) {
                    $query->orWhere($column, 'like', '%'.$search.'%');
                }
            }))
            ->get()
            ->map(function (CalibrationInstrument $instrument) use ($today, $year, $schedules, $type): array {
                $record = $instrument->records->first();
                $storedDate = $instrument->last_calibrated_at;
                $recordDate = $record?->calibrated_at;
                $lastDate = $recordDate ?: $storedDate;
                $nextDate = $lastDate
                    ? CarbonImmutable::parse($lastDate)->addMonthsNoOverflow((int) ($instrument->interval_months ?: 12))
                    : null;
                $days = $nextDate ? (int) $today->diffInDays($nextDate, false) : null;
                $isLate = $nextDate && $schedules->isLate(
                    $nextDate,
                    $type,
                    $today,
                );
                $status = $days === null ? 'Data kosong' : (
                    $isLate ? 'Terlambat' : ($days <= 90 ? 'Segera' : 'Terjadwal')
                );
                $planDatesByMonth = $schedules->externalPlanDates($instrument)
                    ->filter(fn (CarbonImmutable $date): bool => $date->year === $year)
                    ->map(fn (CarbonImmutable $date): array => [
                        'date' => $date,
                        'completed' => $instrument->records->contains(
                            fn (CalibrationRecord $item): bool => CarbonImmutable::parse($item->calibrated_at)->greaterThanOrEqualTo($date),
                        ),
                    ])
                    ->groupBy(fn (array $plan): int => (int) $plan['date']->month);
                $yearRecords = $instrument->records
                    ->filter(fn (CalibrationRecord $item): bool => (int) $item->calibrated_at->year === $year);
                $recordsByMonth = $yearRecords->groupBy(fn (CalibrationRecord $item): int => (int) $item->calibrated_at->month);
                $months = collect(range(1, 12))->map(function (int $month) use ($recordsByMonth, $planDatesByMonth, $today, $year, $schedules, $type): array {
                    $actual = $recordsByMonth->get($month)?->first();
                    $monthPlans = $planDatesByMonth->get($month, collect());
                    $planDate = $monthPlans
                        ->sortBy(fn (array $plan): string => $plan['date']->toDateString())
                        ->first()['date'] ?? null;
                    $hasCompletedPlan = $monthPlans->contains(fn (array $plan): bool => $plan['completed']);
                    $planStatus = ! $planDate ? null : (
                        $actual || $hasCompletedPlan || ! $schedules->isLate(
                            $planDate,
                            $type,
                            $today,
                        )
                            ? 'plan'
                            : 'late'
                    );
                    $cellStatus = $actual
                        ? 'done'
                        : ($planStatus ?: 'empty');

                    return [
                        'month' => $month,
                        'status' => $cellStatus,
                        'plan_status' => $planStatus,
                        'date' => $actual?->calibrated_at?->format('d/m'),
                        'record_id' => $actual?->id,
                        'record' => $actual ? [
                            'id' => $actual->id,
                            'calibrated_at' => $actual->calibrated_at?->format('Y-m-d'),
                            'vendor' => $actual->vendor,
                            'certificate_no' => $actual->certificate_no,
                            'notes' => $actual->notes,
                        ] : null,
                        'plan_date' => $planDate?->format('Y-m-d'),
                        'plan_date_label' => $planDate?->format('j M Y'),
                    ];
                })->all();
                $certificates = $yearRecords
                    ->map(function (CalibrationRecord $item): ?array {
                        $type = $this->previewableCertificateType($item->certificate_path);
                        if ($type === null) {
                            return null;
                        }

                        return [
                            'record_id' => $item->id,
                            'url' => route('calibration.certificate.preview', $item),
                            'type' => $type,
                            'date' => $item->calibrated_at?->format('d/m'),
                        ];
                    })
                    ->filter()
                    ->values()
                    ->all();

                return [
                    'id' => $instrument->id,
                    'inst_no' => $instrument->inst_no ?: '-',
                    'inst_no_new' => $instrument->inst_no_new ?: '-',
                    'name' => $instrument->name,
                    'brand' => $instrument->brand,
                    'capacity' => $instrument->capacity,
                    'department' => $instrument->department,
                    'location' => $instrument->location,
                    'interval_months' => $instrument->interval_months ?: 12,
                    'last_calibrated_at' => $lastDate?->format('d M Y'),
                    'last_date_value' => $lastDate?->format('Y-m-d'),
                    'next_date' => $nextDate?->format('Y-m-d'),
                    'next_date_label' => $nextDate?->format('j M Y'),
                    'days' => $days,
                    'status' => $status,
                    'certificate' => $yearRecords->isEmpty()
                        ? 'none'
                        : (count($certificates) > 0 ? 'available' : 'missing'),
                    'certificates' => $certificates,
                    'certificate_record_id' => $record?->id,
                    'latest_record_id' => $record?->id,
                    'months' => $months,
                ];
            })
            ->filter(function (array $row) use ($filter, $selectedFilters): bool {
                $matchesStatus = match ($filter) {
                    'late' => $row['status'] === 'Terlambat',
                    'soon' => $row['status'] === 'Segera',
                    'scheduled' => $row['status'] === 'Terjadwal',
                    'nocert' => $row['certificate'] !== 'available',
                    default => true,
                };
                return $matchesStatus && $this->scheduleRowMatchesFilters($row, $selectedFilters);
            })
            ->sortBy(fn (array $row) => $row['next_date'] ?? '9999-12-31')
            ->values();

        $total = $instruments->count();
        $lastPage = max(1, (int) ceil($total / 10));
        $page = min(max(1, (int) ($validated['page'] ?? 1)), $lastPage);
        $pageRows = $instruments->slice(($page - 1) * 10, 10)->values();
        $base = CalibrationInstrument::query()
            ->with(['records' => fn ($query) => $query->orderByDesc('calibrated_at')->orderByDesc('id')])
            ->where('is_active', true)
            ->where('calibration_type', $type)
            ->orderByRaw('COALESCE(inst_no_new, inst_no)')
            ->orderBy('id')
            ->get();
        $summaryRows = $base->map(function (CalibrationInstrument $instrument) use ($today, $schedules, $type): array {
            $record = $instrument->records->first();
            $storedDate = $instrument->last_calibrated_at;
            $recordDate = $record?->calibrated_at;
            $lastDate = $recordDate ?: $storedDate;
            $date = $lastDate
                ? CarbonImmutable::parse($lastDate)->addMonthsNoOverflow((int) ($instrument->interval_months ?: 12))
                : null;
            $days = $date ? (int) $today->diffInDays($date, false) : null;
            $late = $date && $schedules->isLate(
                $date,
                $type,
                $today,
            );
            $soon = $date && ! $late && $days <= 90;

            return [
                'days' => $days,
                'late' => $late,
                'soon' => $soon,
                'next_date' => $date,
                'plan_dates' => $schedules->externalPlanDates($instrument),
                'certified' => $record && $this->previewableCertificateType($record->certificate_path) !== null,
            ];
        });
        $monthPlanCounts = collect(range(1, 12))->mapWithKeys(fn (int $month): array => [
            $month => $summaryRows->sum(fn (array $row): int => $row['plan_dates']
                ->filter(fn (CarbonImmutable $date): bool => $date->year === $year && $date->month === $month)
                ->count()),
        ]);
        $totalInstruments = $summaryRows->count();
        $certified = $summaryRows->where('certified', true)->count();
        $late = $summaryRows->where('late', true)->count();
        $soon = $summaryRows->where('soon', true)->count();
        $scheduled = $summaryRows->filter(fn (array $row): bool => $row['days'] !== null && ! $row['late'] && ! $row['soon'])->count();
        $filterOptions = $this->scheduleFilterOptions($base);

        return response()->json([
            'rows' => $pageRows,
            'pagination' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'from' => $total ? (($page - 1) * 10 + 1) : null,
                'to' => min($page * 10, $total),
                'total' => $total,
            ],
            'year' => $year,
            'months' => collect(range(1, 12))->map(fn (int $month): array => [
                'number' => $month,
                'label' => self::monthShort($month),
                'plans' => $monthPlanCounts->get($month, 0),
            ]),
            'filter_options' => $filterOptions,
            'summary' => [
                'total' => $totalInstruments,
                'late' => $late,
                'soon' => $soon,
                'certified' => $certified,
                'certificate_percent' => $totalInstruments ? round($certified / $totalInstruments * 100, 1) : 0,
                'scheduled' => $scheduled,
                'without_certificate' => $totalInstruments - $certified,
            ],
        ]);
    }

    public function storeInternalRecord(
        CalibrationInternalRecordRequest $request,
        CalibrationInstrument $instrument,
        CertificateUploadService $certificates,
    ): JsonResponse {
        $plan = CalibrationPlan::query()
            ->whereKey($request->integer('plan_id'))
            ->where('instrument_id', $instrument->id)
            ->first();

        if (! $plan || $instrument->calibration_type !== 'internal') {
            throw ValidationException::withMessages(['plan_id' => 'Plan kalibrasi tidak ditemukan untuk alat dan tahun tersebut.']);
        }

        $existing = CalibrationRecord::query()->where('plan_id', $plan->id)->first();
        $upload = $request->file('certificate');
        $newPath = $upload ? $certificates->store($upload, $instrument->id, $plan->plan_year) : null;
        $oldPath = $existing?->certificate_path;

        try {
            $record = DB::transaction(function () use ($request, $instrument, $plan, $existing, $upload, $newPath): CalibrationRecord {
                $remove = $request->boolean('remove_certificate');
                $record = $existing ?: new CalibrationRecord(['instrument_id' => $instrument->id, 'plan_id' => $plan->id]);
                $record->fill([
                    'calibrated_at' => $request->validated('calibrated_at'),
                    'result' => $request->validated('result'),
                    'performed_by' => $request->validated('performed_by'),
                    'certificate_no' => $request->validated('certificate_no'),
                    'notes' => $request->validated('notes'),
                    'updated_by' => $request->user()->id,
                ]);
                if (! $existing) {
                    $record->created_by = $request->user()->id;
                }
                if ($upload) {
                    $record->certificate_path = $newPath;
                    $record->certificate_name = $upload->getClientOriginalName();
                    $record->certificate_legacy = false;
                } elseif ($remove) {
                    $record->certificate_path = null;
                    $record->certificate_name = null;
                    $record->certificate_legacy = false;
                }
                $record->save();

                return $record;
            });
        } catch (\Throwable $exception) {
            $certificates->delete($newPath);
            throw $exception;
        }

        if ($oldPath && ($newPath || $request->boolean('remove_certificate'))) {
            $certificates->delete($oldPath);
        }

        return response()->json([
            'message' => 'Aktual '.($instrument->inst_no_new ?: $instrument->inst_no).' ('.self::monthLong($plan->plan_month).' '.$plan->plan_year.') tersimpan'.($record->certificate_path ? ' beserta sertifikat.' : '. Sertifikat belum diunggah.'),
            'record' => $record,
        ]);
    }

    public function storeExternalRecord(
        CalibrationExternalRecordRequest $request,
        CalibrationInstrument $instrument,
        CertificateUploadService $certificates,
        CalibrationScheduleService $schedules,
    ): JsonResponse {
        return $this->storeIntervalBasedRecord($request, $instrument, $certificates, $schedules, 'external');
    }

    public function storeMasterScheduleRecord(
        CalibrationExternalRecordRequest $request,
        CalibrationInstrument $instrument,
        CertificateUploadService $certificates,
        CalibrationScheduleService $schedules,
    ): JsonResponse {
        return $this->storeIntervalBasedRecord($request, $instrument, $certificates, $schedules, 'master');
    }

    private function storeIntervalBasedRecord(
        CalibrationExternalRecordRequest $request,
        CalibrationInstrument $instrument,
        CertificateUploadService $certificates,
        CalibrationScheduleService $schedules,
        string $type,
    ): JsonResponse {
        if ($instrument->calibration_type !== $type) {
            abort(404);
        }
        $recordId = $request->validated('record_id');
        $existing = $recordId
            ? $instrument->records()->whereKey($recordId)->firstOrFail()
            : null;
        $oldPath = $existing?->certificate_path;
        $date = CarbonImmutable::parse($request->validated('calibrated_at'));
        $upload = $request->file('certificate');
        $newPath = $upload ? $certificates->store($upload, $instrument->id, $date->year) : null;

        try {
            $record = DB::transaction(function () use ($request, $instrument, $date, $upload, $newPath, $existing): CalibrationRecord {
                $record = $existing ?: new CalibrationRecord(['instrument_id' => $instrument->id]);
                $record->fill([
                    'calibrated_at' => $date->toDateString(),
                    'result' => 'pass',
                    'vendor' => $request->validated('vendor'),
                    'certificate_no' => $request->validated('certificate_no'),
                    'notes' => $request->validated('notes'),
                    'updated_by' => $request->user()->id,
                ]);
                if (! $existing) {
                    $record->created_by = $request->user()->id;
                }
                if ($upload) {
                    $record->certificate_path = $newPath;
                    $record->certificate_name = $upload->getClientOriginalName();
                    $record->certificate_legacy = false;
                }
                $record->save();
                $instrument->update([
                    'last_calibrated_at' => $instrument->records()->max('calibrated_at'),
                ]);

                return $record;
            });
        } catch (\Throwable $exception) {
            $certificates->delete($newPath);
            throw $exception;
        }

        if ($oldPath && $newPath && $oldPath !== $newPath) {
            $certificates->delete($oldPath);
        }

        $nextDate = $schedules->nextExternalDate($instrument->refresh());
        $isUpdate = $existing !== null;

        return response()->json([
            'message' => 'Aktual '.($instrument->inst_no_new ?: $instrument->inst_no).' '.($isUpdate ? 'diperbarui.' : 'tersimpan.').' Jadwal berikutnya '.$nextDate?->format('j M Y').($record->certificate_path ? '.' : ' (sertifikat belum diunggah).'),
            'record' => $record,
        ], $isUpdate ? 200 : 201);
    }

    private function validateScheduleFilters(array $filters): array
    {
        $monthColumns = array_map(fn (int $month): string => 'month_'.$month, range(1, 12));
        $allowedColumns = ['inst_no_new', 'instrument', 'department', 'location', 'certificate', ...$monthColumns];
        $cellStatuses = ['plan', 'late', 'done', 'empty'];
        $certificateStatuses = ['available', 'missing', 'none'];

        foreach ($filters as $column => $values) {
            if (! in_array($column, $allowedColumns, true)) {
                throw ValidationException::withMessages([
                    'filters.'.$column => 'Kolom filter schedule tidak diizinkan.',
                ]);
            }

            $values = array_values(array_unique(array_map('strval', $values)));
            foreach ($values as $value) {
                $valid = match ($column) {
                    'instrument' => ctype_digit($value),
                    'certificate' => in_array($value, $certificateStatuses, true),
                    default => in_array($column, $monthColumns, true)
                        ? in_array($value, $cellStatuses, true)
                        : true,
                };
                if (! $valid) {
                    throw ValidationException::withMessages([
                        'filters.'.$column => 'Pilihan filter schedule tidak valid.',
                    ]);
                }
            }
            $filters[$column] = $values;
        }

        return array_filter($filters, fn (array $values): bool => $values !== []);
    }

    private function previewableCertificateType(?string $path): ?string
    {
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg', 'png' => 'image',
            'pdf' => 'pdf',
            default => null,
        };
    }

    private function scheduleRowMatchesFilters(array $row, array $filters): bool
    {
        foreach ($filters as $column => $selected) {
            if ($column === 'inst_no_new') {
                $matches = in_array($row['inst_no_new'], $selected, true);
            } elseif ($column === 'instrument') {
                $matches = in_array((string) $row['id'], $selected, true);
            } elseif ($column === 'department' || $column === 'location') {
                $matches = in_array($row[$column] ?: '-', $selected, true);
            } elseif ($column === 'certificate') {
                $matches = in_array($row['certificate'], $selected, true);
            } else {
                preg_match('/^month_(\d{1,2})$/', $column, $monthMatch);
                $cell = $row['months'][(int) $monthMatch[1] - 1] ?? [];
                $statuses = [];
                if (! empty($cell['actual']) || ($cell['status'] ?? null) === 'done') {
                    $statuses[] = 'done';
                }
                if (in_array($cell['plan_status'] ?? null, ['plan', 'late'], true)) {
                    $statuses[] = $cell['plan_status'];
                } elseif (in_array($cell['status'] ?? null, ['plan', 'late'], true)) {
                    $statuses[] = $cell['status'];
                }
                if ($statuses === []) {
                    $statuses[] = 'empty';
                }
                $matches = array_intersect($selected, $statuses) !== [];
            }

            if (! $matches) {
                return false;
            }
        }

        return true;
    }

    private function scheduleFilterOptions(Collection $instruments): array
    {
        $options = [
            'inst_no_new' => $instruments
                ->map(fn (CalibrationInstrument $instrument): array => [
                    'value' => $instrument->inst_no_new ?: '-',
                    'label' => $instrument->inst_no_new ?: '-',
                ])
                ->unique('value')
                ->values()
                ->all(),
            'instrument' => $instruments
                ->map(function (CalibrationInstrument $instrument): array {
                    $parts = array_filter([
                        $instrument->inst_no_new ?: $instrument->inst_no ?: '-',
                        $instrument->name,
                        $instrument->brand,
                        $instrument->capacity,
                    ], fn (?string $value): bool => $value !== null && $value !== '');

                    return [
                        'value' => (string) $instrument->id,
                        'label' => implode(' · ', $parts),
                    ];
                })
                ->values()
                ->all(),
            'department' => $instruments
                ->map(fn (CalibrationInstrument $instrument): array => [
                    'value' => $instrument->department ?: '-',
                    'label' => $instrument->department ?: '-',
                ])
                ->unique('value')
                ->values()
                ->all(),
            'location' => $instruments
                ->map(fn (CalibrationInstrument $instrument): array => [
                    'value' => $instrument->location ?: '-',
                    'label' => $instrument->location ?: '-',
                ])
                ->unique('value')
                ->values()
                ->all(),
            'certificate' => [
                ['value' => 'available', 'label' => 'Ada sertifikat'],
                ['value' => 'missing', 'label' => 'Belum upload'],
                ['value' => 'none', 'label' => 'Tidak ada aktual'],
            ],
        ];
        $monthOptions = [
            ['value' => 'plan', 'label' => 'Plan'],
            ['value' => 'late', 'label' => 'Terlambat'],
            ['value' => 'done', 'label' => 'Aktual'],
            ['value' => 'empty', 'label' => 'Kosong'],
        ];
        foreach (range(1, 12) as $month) {
            $options['month_'.$month] = $monthOptions;
        }

        return $options;
    }

    public function destroyInternalRecord(
        CalibrationInstrument $instrument,
        CalibrationPlan $plan,
        CertificateUploadService $certificates,
    ): JsonResponse {
        abort_unless($instrument->calibration_type === 'internal' && $plan->instrument_id === $instrument->id, 404);
        $record = CalibrationRecord::query()->where('plan_id', $plan->id)->firstOrFail();
        $path = $record->certificate_path;
        $record->delete();
        $certificates->delete($path);

        return response()->json(['message' => 'Aktual '.($instrument->inst_no_new ?: $instrument->inst_no).' dihapus.']);
    }

    public function certificate(CalibrationRecord $record): StreamedResponse
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');
        abort_unless($record->certificate_path && $disk->exists($record->certificate_path), 404);

        return $disk->download(
            $record->certificate_path,
            $record->certificate_name ?: basename($record->certificate_path),
        );
    }

    public function certificatePreview(CalibrationRecord $record): StreamedResponse
    {
        $path = $record->certificate_path;
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        $contentType = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => null,
        };
        abort_if($contentType === null, 415, 'Format sertifikat tidak didukung untuk preview.');

        return $disk->response(
            $path,
            $record->certificate_name ?: basename($path),
            ['Content-Type' => $contentType, 'X-Content-Type-Options' => 'nosniff'],
            'inline',
        );
    }

    private function instrumentData(array $data): array
    {
        $instrumentNo = ($data['inst_no_new'] ?? null) ?: $data['inst_no'];
        $data['inst_no'] = $instrumentNo;
        $data['inst_no_new'] = $instrumentNo;

        return $data + ['is_active' => true];
    }

    private function calibrationTypeLabel(string $type): string
    {
        return match ($type) {
            'internal' => 'Internal',
            'master' => 'Master Alat',
            default => 'External',
        };
    }

    private function masterActions(CalibrationInstrument $instrument, array $payload): string
    {
        $actions = '';
        if (request()->user()->can('calibration-master.edit')) {
            $actions .= '<button type="button" class="kal-action-edit" data-calibration-edit="'.e(json_encode($payload)).'" aria-label="Edit alat" title="Edit">'
                . '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m15 5 4 4M4 20l4.4-1 11-11a2.1 2.1 0 0 0-3-3l-11 11L4 20Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>'
                . '</button>';
        }
        if (request()->user()->can('calibration-master.delete')) {
            $actions .= '<button type="button" class="kal-action-delete" data-calibration-delete="'.e(route('calibration-master.destroy', $instrument)).'" aria-label="Hapus alat" title="Hapus">'
                . '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M10 11v6m4-6v6M5 7l1 14h12l1-14M9 7V4h6v3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>'
                . '</button>';
        }

        return '<div class="kal-actions">'.$actions.'</div>';
    }

    public static function monthShort(int $month): string
    {
        return [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][$month] ?? '';
    }

    public static function monthLong(int $month): string
    {
        return [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$month] ?? '';
    }
}
