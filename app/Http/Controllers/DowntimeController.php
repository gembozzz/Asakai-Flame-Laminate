<?php

namespace App\Http\Controllers;

use App\Http\Requests\DowntimeStoreRequest;
use App\Http\Requests\DowntimeUpdateRequest;
use App\Models\Downtime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DowntimeController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'start_date.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end_date.date_format' => 'Format tanggal akhir harus YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
        ]);

        $downtimes = Downtime::query()
            ->with('reporter:id,name')
            ->when(
                $filters['start_date'] ?? null,
                fn ($query, $start) => $query->where('tanggal', '>=', $start)
            )
            ->when(
                $filters['end_date'] ?? null,
                fn ($query, $end) => $query->where('tanggal', '<=', $end)
            )
            ->orderByDesc('tanggal')
            ->orderByDesc('report_no')
            ->get();

        return view('downtime.downtime', compact('downtimes'));
    }

    public function data(Request $request): JsonResponse
    {
        if ($request->has('draw')) {
            $request->validate([
                'draw' => ['integer', 'min:0'],
                'start' => ['nullable', 'integer', 'min:0'],
                'length' => ['nullable', 'integer'],
                'search.value' => ['nullable', 'string', 'max:200'],
                'order' => ['nullable', 'array'],
                'order.*.column' => ['required_with:order', 'integer', 'min:0', 'max:11'],
                'order.*.dir' => ['required_with:order', 'in:asc,desc'],
            ], [
                'search.value.max' => 'Kata pencarian maksimal 200 karakter.',
            ]);
        }
        [$start, $end] = $this->validatedFilters($request);
        $query = $this->filteredQuery($start, $end);
        $recordsTotal = (clone $query)->count('downtimes.id');

        $search = trim((string) $request->input('search.value', ''));
        $filtered = clone $query;
        if ($search !== '') {
            $filtered->where(function (QueryBuilder $searchQuery) use ($search): void {
                $like = '%'.$search.'%';
                $searchQuery
                    ->where('downtimes.report_no', 'like', $like)
                    ->orWhere('downtimes.machine', 'like', $like)
                    ->orWhere('downtimes.faktor_4m1e', 'like', $like)
                    ->orWhere('downtimes.problem', 'like', $like)
                    ->orWhere('downtimes.status', 'like', $like)
                    ->orWhere('users.name', 'like', $like)
                    ->orWhere('downtimes.tanggal', 'like', $like);
            });
        }
        $recordsFiltered = (clone $filtered)->count('downtimes.id');

        $sortable = [
            0 => 'downtimes.report_no',
            1 => 'downtimes.tanggal',
            2 => 'downtimes.machine',
            3 => 'downtimes.faktor_4m1e',
            4 => 'downtimes.problem',
            5 => 'downtimes.start_time',
            6 => 'downtimes.end_time',
            7 => 'downtimes.duration_minutes',
            8 => 'downtimes.loss_meter',
            9 => 'downtimes.status',
            10 => 'users.name',
        ];
        $orders = $request->input('order', []);
        $ordered = false;
        foreach ($orders as $order) {
            $column = (int) ($order['column'] ?? -1);
            if (! isset($sortable[$column])) {
                continue;
            }

            $direction = ($order['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
            $filtered->orderBy($sortable[$column], $direction);
            $ordered = true;
        }
        if (! $ordered) {
            $filtered->orderByDesc('downtimes.tanggal')->orderByDesc('downtimes.report_no');
        }

        $length = min(max((int) $request->input('length', 10), 1), 100);
        $startRow = max(0, (int) $request->input('start', 0));
        $filtered->offset($startRow)->limit($length);

        $rows = $filtered
            ->select([
                'downtimes.id',
                'downtimes.report_no',
                'downtimes.tanggal',
                'downtimes.machine',
                'downtimes.faktor_4m1e',
                'downtimes.problem',
                'downtimes.start_time',
                'downtimes.end_time',
                'downtimes.duration_minutes',
                'downtimes.loss_meter',
                'downtimes.status',
                'users.name as reporter',
            ])
            ->get()
            ->map(fn (object $row): array => [
                'id' => $row->id,
                'report_no' => $row->report_no,
                'tanggal' => CarbonImmutable::parse($row->tanggal, 'Asia/Jakarta')->toDateString(),
                'machine' => $row->machine,
                'faktor_4m1e' => $row->faktor_4m1e,
                'problem' => $row->problem,
                'start_time' => $this->formatTime($row->start_time),
                'end_time' => $this->formatTime($row->end_time),
                'duration_minutes' => $row->duration_minutes,
                'loss_meter' => $row->loss_meter,
                'status' => $row->status,
                'reporter' => $row->reporter,
                'can_edit' => $request->user()->can('downtime.edit'),
                'can_delete' => $request->user()->can('downtime.delete'),
            ]);

        return response()->json([
            'draw' => (int) $request->input('draw', 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    public function store(DowntimeStoreRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();
        $validated['problem'] = trim($validated['problem']);
        $validated['duration_minutes'] = $this->durationMinutes(
            $validated['start_time'],
            $validated['end_time'] ?? null
        );
        $validated['reported_by'] = $request->user()->getAuthIdentifier();

        $downtime = null;
        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                $downtime = DB::transaction(function () use ($validated): Downtime {
                    $date = $validated['tanggal'];
                    DB::table('downtimes')
                        ->where('tanggal', $date)
                        ->orderByDesc('report_no')
                        ->lockForUpdate()
                        ->get(['id']);

                    $prefix = 'DT-'.CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Jakarta')->format('ymd');
                    $latest = DB::table('downtimes')
                        ->where('report_no', 'like', $prefix.'%')
                        ->orderByDesc('report_no')
                        ->value('report_no');
                    $sequence = $latest ? ((int) substr($latest, -3)) + 1 : 1;
                    if ($sequence > 999) {
                        throw ValidationException::withMessages([
                            'report_no' => 'Batas pembuatan 999 downtime per tanggal telah tercapai.',
                        ]);
                    }

                    $record = Downtime::query()->create($validated + [
                        'report_no' => $prefix.sprintf('%03d', $sequence),
                    ]);

                    return $record->load('reporter:id,name');
                }, 5);
                break;
            } catch (QueryException $exception) {
                if (! $this->isReportNumberCollision($exception) || $attempt === 4) {
                    throw $exception;
                }
            }
        }

        if (! $request->expectsJson()) {
            return redirect()
                ->route('downtime')
                ->with('success', 'Downtime berhasil disimpan.');
        }

        return response()->json([
            'message' => 'Downtime berhasil disimpan.',
            'downtime' => $downtime,
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $downtime = Downtime::query()->with('reporter:id,name')->findOrFail($id);

        return response()->json([
            'id' => $downtime->id,
            'report_no' => $downtime->report_no,
            'tanggal' => $downtime->tanggal->toDateString(),
            'machine' => $downtime->machine,
            'faktor_4m1e' => $downtime->faktor_4m1e,
            'problem' => $downtime->problem,
            'start_time' => $this->formatTime($downtime->start_time),
            'end_time' => $this->formatTime($downtime->end_time),
            'duration_minutes' => $downtime->duration_minutes,
            'status' => $downtime->status,
            'action_taken' => $downtime->action_taken,
            'loss_meter' => $downtime->loss_meter,
            'reporter' => $downtime->reporter?->name,
            'created_at' => $downtime->created_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i:s'),
            'updated_at' => $downtime->updated_at?->timezone('Asia/Jakarta')->format('d-m-Y H:i:s'),
        ]);
    }

    public function update(DowntimeUpdateRequest $request, int $id): JsonResponse|RedirectResponse
    {
        $downtime = Downtime::query()->findOrFail($id);
        $validated = $request->validated();
        $validated['problem'] = trim($validated['problem']);
        $validated['duration_minutes'] = $this->durationMinutes(
            $validated['start_time'],
            $validated['end_time'] ?? null
        );

        $downtime->update($validated);
        $downtime->load('reporter:id,name');

        if (! $request->expectsJson()) {
            return redirect()
                ->route('downtime')
                ->with('success', 'Downtime berhasil diperbarui.');
        }

        return response()->json([
            'message' => 'Downtime berhasil diperbarui.',
            'downtime' => $downtime,
        ]);
    }

    public function destroy(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $downtime = Downtime::query()->findOrFail($id);
        $downtime->delete();

        if (! $request->expectsJson()) {
            return redirect()
                ->route('downtime')
                ->with('success', 'Downtime berhasil dihapus.');
        }

        return response()->json(['message' => 'Downtime berhasil dihapus.']);
    }

    private function validatedFilters(Request $request): array
    {
        $validated = validator([
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ], [
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'start_date.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end_date.date_format' => 'Format tanggal akhir harus YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal mulai.',
        ])->validate();

        return [
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null,
        ];
    }

    private function filteredQuery(
        ?string $start,
        ?string $end
    ): QueryBuilder {
        return DB::table('downtimes')
            ->leftJoin('users', 'users.id', '=', 'downtimes.reported_by')
            ->whereNull('downtimes.deleted_at')
            ->when($start && $end, fn (QueryBuilder $query) => $query->whereBetween('downtimes.tanggal', [$start, $end]))
            ->when($start && ! $end, fn (QueryBuilder $query) => $query->where('downtimes.tanggal', $start))
            ->when(! $start && $end, fn (QueryBuilder $query) => $query->where('downtimes.tanggal', $end));
    }

    private function durationMinutes(string $start, ?string $end): ?int
    {
        if ($end === null || $end === '') {
            return null;
        }

        [$startHour, $startMinute] = array_map('intval', explode(':', $start));
        [$endHour, $endMinute] = array_map('intval', explode(':', $end));
        $duration = (($endHour * 60) + $endMinute) - (($startHour * 60) + $startMinute);

        return $duration < 0 ? $duration + 1440 : $duration;
    }

    private function formatTime(?string $time): ?string
    {
        return $time ? substr($time, 0, 5) : null;
    }

    private function isReportNumberCollision(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'downtimes.report_no') ||
            (str_contains($message, 'duplicate') && str_contains($message, 'report_no'));
    }
}
