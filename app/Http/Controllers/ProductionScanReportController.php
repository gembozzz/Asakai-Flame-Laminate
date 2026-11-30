<?php

namespace App\Http\Controllers;

use App\Support\ScheduleCode;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductionScanReportController extends Controller
{
    private const PAGE_SIZE = 100;

    private ?array $joinWipDefectColumnCache = null;

    public function index(string $process): View
    {
        $this->reportTitle($process);

        return view('production.reports.'.$process, [
            'process' => $process,
            'dataUrl' => route('reports.'.$process.'.data'),
            'optionsUrl' => route('reports.'.$process.'.options'),
            'defectColumns' => $process === 'join-wip' ? $this->joinWipDefectColumns() : [],
        ]);
    }

    public function data(Request $request, string $process): JsonResponse
    {
        $this->reportTitle($process);
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'schedule_id' => ['nullable', 'string', 'max:150'],
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['nullable', 'max:150'],
            'filters.*.*' => ['string', 'max:150'],
            'column_filters' => ['sometimes', 'array'],
            'column_filters.*' => ['nullable', 'max:150'],
            'column_filters.*.*' => ['string', 'max:150'],
            'search.value' => ['nullable', 'string', 'max:200'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:-1', 'max:100'],
            'draw' => ['nullable', 'integer', 'min:0'],
            'order.0.column' => ['nullable', 'integer', 'min:0'],
            'order.0.dir' => ['nullable', 'in:asc,desc'],
        ]);

        $defectColumns = $process === 'join-wip' ? $this->joinWipDefectColumns() : [];
        $query = $this->query($process);
        $this->applyDateFilters($query, $process, $validated);
        $this->applyScheduleFilter($query, $process, trim((string) ($validated['schedule_id'] ?? '')));
        $this->applyToolbarFilters($query, $process, $validated['filters'] ?? []);
        $this->applyColumnFilters($query, $process, $validated['column_filters'] ?? []);
        $recordsTotal = (clone $query)->count();

        $search = trim((string) data_get($validated, 'search.value', ''));
        if ($search !== '') {
            $this->applySearch($query, $process, $search);
        }

        $recordsFiltered = (clone $query)->count();
        $orderIndex = (int) data_get($validated, 'order.0.column', -1);
        $orderKey = $request->input('columns.'.$orderIndex.'.data', '');
        $sortColumn = is_string($orderKey) ? $this->sortColumn($process, $orderKey) : null;

        if ($sortColumn !== null) {
            $query->orderBy($sortColumn, $validated['order'][0]['dir'] ?? 'asc');
        } else {
            $query->orderBy($this->timestampColumn($process), 'desc');
        }

        $offset = (int) ($validated['start'] ?? 0);
        $length = (int) ($validated['length'] ?? 25);
        $rows = $query
            ->offset($offset)
            ->limit($length === -1 ? self::PAGE_SIZE : max(1, $length))
            ->get()
            ->values()
            ->map(fn (object $row, int $index): array => $this->serializeRow(
                $process,
                $row,
                $offset + $index + 1,
                $defectColumns,
            ));

        return response()->json([
            'draw' => (int) ($validated['draw'] ?? 0),
            'recordsTotal' => $recordsTotal,
            'recordsFiltered' => $recordsFiltered,
            'data' => $rows,
        ]);
    }

    public function options(Request $request, string $process): JsonResponse
    {
        $this->reportTitle($process);
        $validated = $request->validate([
            'field' => ['nullable', 'string', 'max:50'],
            'column' => ['nullable', 'string', 'max:50'],
            'option_search' => ['nullable', 'string', 'max:150'],
            'global_search' => ['nullable', 'string', 'max:200'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'schedule_id' => ['nullable', 'string', 'max:150'],
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['nullable', 'max:150'],
            'filters.*.*' => ['string', 'max:150'],
            'column_filters' => ['sometimes', 'array'],
            'column_filters.*' => ['nullable', 'max:150'],
            'column_filters.*.*' => ['string', 'max:150'],
        ]);

        $columnRequest = isset($validated['column']);
        $field = $validated['column'] ?? $validated['field'] ?? '';
        $allowedColumn = array_key_exists($field, $this->columnFilterColumns($process));
        $allowedToolbarField = $field === 'schedule_id' || array_key_exists($field, $this->filterColumns($process));
        abort_unless($columnRequest ? $allowedColumn : $allowedToolbarField, 404);
        $search = trim((string) ($validated['option_search'] ?? ''));
        $query = $this->query($process);
        $this->applyDateFilters($query, $process, $validated);

        if ($columnRequest || $field !== 'schedule_id') {
            $this->applyScheduleFilter($query, $process, trim((string) ($validated['schedule_id'] ?? '')));
        }
        if ($columnRequest) {
            $this->applyToolbarFilters($query, $process, $validated['filters'] ?? [], $field);
            $this->applyColumnFilters($query, $process, $validated['column_filters'] ?? [], $field);
            $globalSearch = trim((string) ($validated['global_search'] ?? ''));
            if ($globalSearch !== '') {
                $this->applySearch($query, $process, $globalSearch);
            }
            $result = $this->columnFilterOptions($query, $process, $field, $search);
        } elseif ($field !== 'schedule_id') {
            $this->applyToolbarFilters($query, $process, $validated['filters'] ?? [], $field);
            $result = $this->toolbarOptions($query, $process, $field, $search);
        } else {
            $result = $this->scheduleOptions($query, $process, $search);
        }

        return response()->json([
            'field' => $field,
            ...$result,
        ])->header('Cache-Control', 'private, max-age=30');
    }

    private function query(string $process): Builder
    {
        return match ($process) {
            'join-fabric' => DB::table('join_fabric_scans as scans')
                ->leftJoin('sch_prods as items', 'items.id', '=', 'scans.sch_prod_id')
                ->leftJoin('sch_prod_headers as schedules', 'schedules.prod_id', '=', 'items.schprod_id')
                ->leftJoin('sch_prod_headers as repair_schedules', 'repair_schedules.id', '=', 'scans.repair_header_id')
                ->leftJoin('users', 'users.id', '=', 'scans.user_id')
                ->whereNull('scans.deleted_at')
                ->whereNull('scans.canceled_at')
                ->selectRaw("
                    COALESCE(schedules.prod_id, repair_schedules.prod_id, items.schprod_id, '') AS schedule_id,
                    COALESCE(schedules.schedule_date, repair_schedules.schedule_date) AS schedule_date,
                    ".$this->fabricTypeExpression()." AS type,
                    COALESCE(scans.id_barang, '') AS id_barang,
                    COALESCE(scans.lot_fabric, '') AS lot_fabric,
                    CASE WHEN scans.scan_type = 'repair' OR scans.remark = 'repair'
                        THEN COALESCE(scans.repair_qty, scans.qty_fabric)
                        ELSE scans.qty_fabric
                    END AS qty_fabric,
                    COALESCE(items.customer, '') AS customer,
                    COALESCE(items.fabric, '') AS fabric,
                    COALESCE(items.color, '') AS color,
                    COALESCE(items.ft, '') AS ft,
                    COALESCE(items.foam, '') AS foam,
                    COALESCE(items.size_foam, '') AS size_foam,
                    COALESCE(items.tricot, '') AS scrim,
                    scans.scanned_at,
                    COALESCE(users.name, '') AS operator
                "),
            'join-wip' => $this->joinWipReportQuery(),
            'join-foam' => DB::table('join_foam_scans as scans')
                ->join('sch_wips as items', 'items.id', '=', 'scans.wip_schedule_item_id')
                ->join('sch_wip_headers as schedules', 'schedules.wip_id', '=', 'items.schwip_id')
                ->leftJoin('users', 'users.id', '=', 'scans.scanned_by')
                ->selectRaw("
                    schedules.wip_id AS schedule_id,
                    schedules.schedule_date,
                    COALESCE(items.wip_code, '') AS wip_code,
                    COALESCE(scans.foam_code_scan, '') AS foam_code,
                    COALESCE(scans.lot_looper, '') AS lot_looper,
                    COALESCE(scans.lot_produksi, '') AS lot_produksi,
                    scans.aktual AS actual_meter,
                    CASE WHEN scans.is_alt = 1 THEN 'Alternatif' ELSE 'Reguler' END AS material_type,
                    scans.scanned_at,
                    COALESCE(users.name, '') AS operator
                "),
        };
    }

    private function joinWipReportQuery(): Builder
    {
        $defectColumns = $this->joinWipDefectColumns();
        $defectTotals = DB::table('join_wip_entry_defects')
            ->select('join_wip_entry_id')
            ->selectRaw('SUM(meter) AS ng_meter');

        foreach ($defectColumns as $defectColumn) {
            $columnKey = $defectColumn['key'];
            if ($defectColumn['type_id'] !== null) {
                $defectTotals->selectRaw(
                    'SUM(CASE WHEN defect_type_id = ? THEN meter ELSE 0 END) AS '.$columnKey,
                    [$defectColumn['type_id']],
                );
            } else {
                $defectTotals->selectRaw(
                    'SUM(CASE WHEN defect_type_id IS NULL AND LOWER(TRIM(defect_name_other)) = ? THEN meter ELSE 0 END) AS '.$columnKey,
                    [mb_strtolower($defectColumn['label'])],
                );
            }
        }

        $defectTotals->groupBy('join_wip_entry_id');
        $selects = [
            "COALESCE(schedules.prod_id, items.schprod_id, '') AS production_schedule_id",
            'schedules.schedule_date',
            'join_items.foam_code AS foam_code',
            'join_items.type_foam AS type_foam',
            'join_items.width AS width',
            'join_items.thickness AS thickness',
            'join_items.scrim AS scrim',
            'join_items.wip_ft AS wip_ft',
            "COALESCE(items.id_barang, '') AS id_barang",
            "COALESCE(entries.wip_code, '') AS wip_code",
            'join_items.wip_code AS plan_wip_code',
            "COALESCE(entries.substitute_reason, '') AS substitute_reason",
            'entries.actual_meter',
            'entries.good_meter',
            'entries.dofu_meter',
            'COALESCE(defects.ng_meter, 0) AS ng_meter',
        ];

        foreach ($defectColumns as $defectColumn) {
            $columnKey = $defectColumn['key'];
            $selects[] = 'COALESCE(defects.'.$columnKey.', 0) AS '.$columnKey;
        }

        $selects[] = "COALESCE(entries.note, '') AS note";
        $selects[] = 'entries.created_at AS scanned_at';
        $selects[] = "COALESCE(users.name, '') AS operator";

        return DB::table('join_wip_entries as entries')
            ->join('sch_join_wips as join_items', 'join_items.id', '=', 'entries.sch_join_wip_id')
            ->leftJoinSub(
                $defectTotals,
                'defects',
                fn ($join) => $join->on('defects.join_wip_entry_id', '=', 'entries.id'),
            )
            ->leftJoin('sch_prods as items', 'items.id', '=', 'join_items.sch_prod_id')
            ->leftJoin('sch_prod_headers as schedules', 'schedules.prod_id', '=', 'items.schprod_id')
            ->leftJoin('users', 'users.id', '=', 'entries.created_by')
            ->whereNull('entries.canceled_at')
            ->selectRaw(implode(",\n", $selects));
    }

    private function joinWipDefectColumns(): array
    {
        if ($this->joinWipDefectColumnCache !== null) {
            return $this->joinWipDefectColumnCache;
        }

        $columns = DB::table('defect_types')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(static fn (object $type): array => [
                'key' => 'defect_type_'.$type->id,
                'label' => (string) $type->name,
                'type_id' => (int) $type->id,
            ])
            ->all();

        $otherNames = DB::table('join_wip_entry_defects as defects')
            ->join('join_wip_entries as entries', 'entries.id', '=', 'defects.join_wip_entry_id')
            ->whereNull('entries.canceled_at')
            ->whereNull('defects.defect_type_id')
            ->whereNotNull('defects.defect_name_other')
            ->whereRaw("TRIM(defects.defect_name_other) <> ''")
            ->orderBy('defects.defect_name_other')
            ->pluck('defects.defect_name_other')
            ->map(static fn (string $name): string => trim($name))
            ->filter()
            ->unique(static fn (string $name): string => mb_strtolower($name))
            ->values();

        foreach ($otherNames as $index => $name) {
            $columns[] = [
                'key' => 'defect_other_'.($index + 1),
                'label' => $name,
                'type_id' => null,
            ];
        }

        $this->joinWipDefectColumnCache = $columns;

        return $columns;
    }

    private function applyDateFilters(Builder $query, string $process, array $filters): void
    {
        $column = $this->timestampColumn($process);
        $timezone = config('app.timezone');

        if (! empty($filters['start_date'])) {
            $start = Carbon::createFromFormat('!Y-m-d', $filters['start_date'], $timezone)->startOfDay();
            $query->where($column, '>=', $start->toDateTimeString());
        }
        if (! empty($filters['end_date'])) {
            $endExclusive = Carbon::createFromFormat('!Y-m-d', $filters['end_date'], $timezone)->addDay()->startOfDay();
            $query->where($column, '<', $endExclusive->toDateTimeString());
        }
    }

    private function applyScheduleFilter(Builder $query, string $process, string $scheduleId): void
    {
        if ($scheduleId === '') {
            return;
        }

        if ($process === 'join-foam') {
            $query->where('schedules.wip_id', '=', $scheduleId);

            return;
        }

        if ($process === 'join-wip') {
            $productionId = $this->productionScheduleSearch($scheduleId);
            $query->where(function (Builder $builder) use ($productionId): void {
                $builder->where('schedules.prod_id', '=', $productionId)
                    ->orWhere('items.schprod_id', '=', $productionId);
            });

            return;
        }

        $query->where(function (Builder $builder) use ($scheduleId): void {
            $builder->where('schedules.prod_id', '=', $scheduleId)
                ->orWhere('repair_schedules.prod_id', '=', $scheduleId)
                ->orWhere('items.schprod_id', '=', $scheduleId);
        });
    }

    private function applyToolbarFilters(Builder $query, string $process, array $filters, ?string $exceptField = null): void
    {
        $columns = $this->filterColumns($process);
        foreach ($filters as $field => $value) {
            if ($field === $exceptField || ! isset($columns[$field])) {
                continue;
            }

            $values = is_array($value) ? $value : [$value];
            $values = array_values(array_unique(array_filter(
                array_map(
                    static fn (mixed $selected): string => is_string($selected) ? mb_strtolower(trim($selected)) : '',
                    $values,
                ),
                static fn (string $selected): bool => $selected !== '',
            )));
            if ($values === []) {
                continue;
            }

            $expression = $columns[$field];
            $placeholders = implode(', ', array_fill(0, count($values), '?'));
            $query->whereRaw('LOWER(CAST('.$expression.' AS CHAR)) IN ('.$placeholders.')', $values);
        }
    }

    private function applyColumnFilters(Builder $query, string $process, array $filters, ?string $exceptField = null): void
    {
        $columns = $this->columnFilterColumns($process);
        foreach ($filters as $field => $value) {
            if ($field === $exceptField || ! isset($columns[$field])) {
                continue;
            }

            $values = is_array($value) ? $value : [$value];
            $emptySelected = in_array('__empty__', $values, true);
            $values = array_values(array_unique(array_filter(
                array_map(function (mixed $selected) use ($process, $field): string {
                    if (! is_string($selected) || $selected === '__empty__') {
                        return '';
                    }

                    if ($process === 'join-wip' && $field === 'schedule_id') {
                        $selected = $this->productionScheduleSearch($selected);
                    }

                    return mb_strtolower(trim($selected));
                }, $values),
                static fn (string $selected): bool => $selected !== '',
            )));
            if ($values === [] && ! $emptySelected) {
                continue;
            }

            $expression = $columns[$field];
            $query->where(function (Builder $builder) use ($expression, $values, $emptySelected): void {
                if ($values !== []) {
                    $placeholders = implode(', ', array_fill(0, count($values), '?'));
                    $builder->whereRaw('LOWER(CAST('.$expression.' AS CHAR)) IN ('.$placeholders.')', $values);
                }

                if ($emptySelected) {
                    $emptyFilter = static function (Builder $emptyQuery) use ($expression): void {
                        $emptyQuery->whereRaw('('.$expression.') IS NULL')
                            ->orWhereRaw('CAST('.$expression.' AS CHAR) = ?', ['']);
                    };
                    if ($values === []) {
                        $builder->where($emptyFilter);
                    } else {
                        $builder->orWhere($emptyFilter);
                    }
                }
            });
        }
    }

    private function applySearch(Builder $query, string $process, string $search): void
    {
        $like = '%'.$search.'%';
        $columns = match ($process) {
            'join-fabric' => [
                'schedules.prod_id', 'repair_schedules.prod_id', 'items.schprod_id',
                'items.no_urut', 'scans.scan_type', 'items.production_type', 'scans.barcode',
                'scans.id_barang', 'items.customer', 'items.fabric', 'items.color', 'items.ft',
                'items.foam', 'items.size_foam', 'items.tricot', 'scans.lot_fabric',
                'scans.qty_fabric', 'users.name',
            ],
            'join-wip' => [
                'schedules.prod_id', 'items.schprod_id',
                'join_items.foam_code', 'join_items.type_foam', 'join_items.width',
                'join_items.thickness', 'join_items.scrim', 'join_items.wip_ft',
                'join_items.wip_code',
                'items.id_barang', 'join_items.wip_code', 'entries.wip_code', 'entries.actual_meter',
                    'entries.good_meter', 'entries.substitute_reason', 'entries.note', 'users.name',
            ],
            'join-foam' => [
                'schedules.wip_id', 'items.wip_code', 'items.wip_type',
                'scans.foam_code_scan', 'scans.lot_looper', 'scans.lot_produksi',
                'scans.aktual', 'scans.is_alt', 'scans.barcode_raw', 'users.name',
            ],
        };

        $productionSearch = $process === 'join-wip' ? $this->productionScheduleSearch($search) : $search;
        $defectColumns = $process === 'join-wip' ? $this->joinWipDefectColumns() : [];
        $query->where(function (Builder $builder) use (
            $columns,
            $defectColumns,
            $like,
            $process,
            $productionSearch,
            $search,
        ): void {
            foreach ($columns as $index => $column) {
                $method = $index === 0 ? 'where' : 'orWhere';
                $builder->{$method}($column, 'like', $like);
            }

            if ($process === 'join-wip' && $productionSearch !== $search) {
                $builder->orWhere('schedules.prod_id', 'like', '%'.$productionSearch.'%')
                    ->orWhere('items.schprod_id', 'like', '%'.$productionSearch.'%');
            }
            if ($process === 'join-wip') {
                $builder->orWhereRaw('CAST(COALESCE(defects.ng_meter, 0) AS CHAR) LIKE ?', [$like]);
                foreach ($defectColumns as $defectColumn) {
                    $builder->orWhereRaw(
                        'CAST(COALESCE(defects.'.$defectColumn['key'].', 0) AS CHAR) LIKE ?',
                        [$like],
                    );
                }
            }
            if ($process === 'join-foam') {
                $builder->orWhereRaw(
                    "CASE WHEN scans.is_alt = 1 THEN 'Alternatif' ELSE 'Reguler' END LIKE ?",
                    [$like],
                );
            }
        });
    }

    private function scheduleOptions(Builder $query, string $process, string $search): array
    {
        [$scheduleExpression, $dateExpression, $revisionExpression] = $this->scheduleOptionExpressions($process);
        $query->select([])
            ->selectRaw($scheduleExpression.' AS schedule_option_id, '.$dateExpression.' AS schedule_date, '.$revisionExpression.' AS schedule_revision')
            ->whereRaw($scheduleExpression.' IS NOT NULL AND '.$scheduleExpression." <> ''")
            ->distinct()
            ->orderByDesc('schedule_date')
            ->orderByDesc('schedule_revision')
            ->orderBy('schedule_option_id');

        if ($search !== '') {
            $searchCode = $process === 'join-wip' ? $this->productionScheduleSearch($search) : $search;
            $like = '%'.$searchCode.'%';
            $query->where(function (Builder $builder) use ($scheduleExpression, $dateExpression, $revisionExpression, $like): void {
                $builder->whereRaw($scheduleExpression.' LIKE ?', [$like])
                    ->orWhereRaw('CAST('.$dateExpression.' AS CHAR) LIKE ?', [$like])
                    ->orWhereRaw('CAST('.$revisionExpression.' AS CHAR) LIKE ?', [$like]);
            });
        }

        $rows = $query->limit(self::PAGE_SIZE + 1)->get();
        $truncated = $rows->count() > self::PAGE_SIZE;

        $options = $rows->take(self::PAGE_SIZE)->map(function (object $row) use ($process): array {
            $value = (string) $row->schedule_option_id;
            if ($process === 'join-wip' && ScheduleCode::isProduction($value)) {
                $value = ScheduleCode::toJoinWip($value);
            }

            $date = $row->schedule_date
                ? Carbon::parse($row->schedule_date)->locale('id')->translatedFormat('d M Y')
                : '-';
            $revision = max(0, (int) $row->schedule_revision);

            return [
                'value' => $value,
                'label' => $value.' · '.$date.' · Revisi '.$revision,
            ];
        })->values()->all();

        return ['options' => $options, 'truncated' => $truncated];
    }

    private function toolbarOptions(Builder $query, string $process, string $field, string $search): array
    {
        $expression = $this->filterColumns($process)[$field];
        $query->select([])
            ->selectRaw($expression.' AS option_value')
            ->whereRaw($expression.' IS NOT NULL')
            ->whereRaw($expression." <> ''")
            ->distinct()
            ->orderBy('option_value');

        if ($search !== '') {
            $query->whereRaw('CAST('.$expression.' AS CHAR) LIKE ?', ['%'.$search.'%']);
        }

        $values = $query->limit(self::PAGE_SIZE + 1)->pluck('option_value');
        $truncated = $values->count() > self::PAGE_SIZE;
        $options = $values->take(self::PAGE_SIZE)->map(static function (mixed $value) use ($field): array {
            $value = (string) $value;
            $label = $field === 'type' ? ucfirst(mb_strtolower($value)) : $value;

            return ['value' => $value, 'label' => $label];
        })->values()->all();

        return ['options' => $options, 'truncated' => $truncated];
    }

    private function columnFilterOptions(Builder $query, string $process, string $field, string $search): array
    {
        $expression = $this->columnFilterColumns($process)[$field];
        $query->select([])
            ->selectRaw($expression.' AS option_value')
            ->distinct()
            ->orderBy('option_value');

        if ($search !== '') {
            $searchValue = $search;
            if ($process === 'join-wip' && $field === 'schedule_id') {
                $searchValue = $this->productionScheduleSearch($search);
            }
            $dateSearch = $field === 'schedule_date'
                ? preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', $search) === 1
                : $field === 'scanned_at'
                    && preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}(?: \d{1,2}:\d{2}:\d{2})?$/', $search) === 1;
            if ($dateSearch) {
                $hasTime = str_contains($search, ' ');
                $format = $hasTime ? '!d/m/Y H:i:s' : '!d/m/Y';
                $parsedDate = \DateTimeImmutable::createFromFormat($format, $search);
                $parseErrors = \DateTimeImmutable::getLastErrors();
                if ($parsedDate !== false && ($parseErrors === false || (
                    $parseErrors['warning_count'] === 0 && $parseErrors['error_count'] === 0
                ))) {
                    $searchValue = $parsedDate->format($hasTime ? 'Y-m-d H:i:s' : 'Y-m-d');
                }
            }
            $query->whereRaw('LOWER(CAST('.$expression.' AS CHAR)) LIKE ?', ['%'.mb_strtolower($searchValue).'%']);
        }

        $rows = $query->limit(self::PAGE_SIZE + 1)->get();
        $values = $rows->map(function (object $row) use ($process, $field): array {
            $rawValue = $row->option_value;
            if ($rawValue === null || $rawValue === '') {
                return ['value' => '__empty__', 'label' => '(Kosong)'];
            }

            $value = (string) $rawValue;
            if ($process === 'join-wip' && $field === 'schedule_id' && ScheduleCode::isProduction($value)) {
                $value = ScheduleCode::toJoinWip($value);
            }

            return [
                'value' => $value,
                'label' => $this->columnFilterOptionLabel($process, $field, $value),
            ];
        })->unique('value')->values();
        $truncated = $values->count() > self::PAGE_SIZE;

        return [
            'values' => $values->take(self::PAGE_SIZE)->all(),
            'truncated' => $truncated,
        ];
    }

    private function columnFilterOptionLabel(string $process, string $field, mixed $value): string
    {
        if ($field === 'schedule_date') {
            return Carbon::parse($value)->format('d/m/Y');
        }
        if ($field === 'scanned_at') {
            if ($process === 'join-wip') {
                return Carbon::parse($value)->format('d/m/Y');
            }

            return Carbon::parse($value)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s');
        }
        if (in_array($field, ['type', 'material_type'], true)) {
            return ucfirst(mb_strtolower((string) $value));
        }

        return (string) $value;
    }

    private function scheduleOptionExpressions(string $process): array
    {
        return match ($process) {
            'join-fabric' => [
                "COALESCE(schedules.prod_id, repair_schedules.prod_id, items.schprod_id, '')",
                'COALESCE(schedules.schedule_date, repair_schedules.schedule_date)',
                'COALESCE(schedules.revisi, repair_schedules.revisi, 0)',
            ],
            'join-wip' => [
                "COALESCE(schedules.prod_id, items.schprod_id, '')",
                'schedules.schedule_date',
                'COALESCE(schedules.revisi, 0)',
            ],
            'join-foam' => [
                'schedules.wip_id',
                'schedules.schedule_date',
                'COALESCE(schedules.revisi, 0)',
            ],
        };
    }

    private function filterColumns(string $process): array
    {
        return match ($process) {
            'join-fabric' => [
                'type' => $this->fabricTypeExpression(),
                'id_barang' => 'scans.id_barang',
                'customer' => 'items.customer',
                'fabric' => 'items.fabric',
                'color' => 'items.color',
                'ft' => 'items.ft',
                'foam' => 'items.foam',
                'size_foam' => 'items.size_foam',
                'scrim' => 'items.tricot',
                'operator' => 'users.name',
            ],
            'join-wip' => [
                'id_barang' => 'items.id_barang',
                'wip_plan_code' => 'join_items.wip_code',
                'wip_actual_code' => 'entries.wip_code',
                'operator' => 'users.name',
            ],
            'join-foam' => [
                'type' => 'LOWER(items.wip_type)',
                'wip_code' => 'items.wip_code',
                'foam_code' => 'scans.foam_code_scan',
                'operator' => 'users.name',
            ],
        };
    }

    private function columnFilterColumns(string $process): array
    {
        $columns = match ($process) {
            'join-fabric' => [
                'schedule_id' => $this->scheduleOptionExpressions($process)[0],
                'schedule_date' => $this->scheduleOptionExpressions($process)[1],
                'type' => $this->fabricTypeExpression(),
                'id_barang' => 'COALESCE(scans.id_barang, \'\')',
                'customer' => "COALESCE(items.customer, '')",
                'fabric' => "COALESCE(items.fabric, '')",
                'color' => "COALESCE(items.color, '')",
                'ft' => "COALESCE(items.ft, '')",
                'foam' => "COALESCE(items.foam, '')",
                'size_foam' => "COALESCE(items.size_foam, '')",
                'scrim' => "COALESCE(items.tricot, '')",
                'lot_fabric' => 'COALESCE(scans.lot_fabric, \'\')',
                'qty_fabric' => "CASE WHEN scans.scan_type = 'repair' OR scans.remark = 'repair' THEN COALESCE(scans.repair_qty, scans.qty_fabric) ELSE scans.qty_fabric END",
                'scanned_at' => 'scans.scanned_at',
                'operator' => "COALESCE(users.name, '')",
            ],
            'join-wip' => [
                'schedule_id' => $this->scheduleOptionExpressions($process)[0],
                'schedule_date' => $this->scheduleOptionExpressions($process)[1],
                'foam_code' => "COALESCE(join_items.foam_code, '')",
                'type_foam' => "COALESCE(join_items.type_foam, '')",
                'width' => "COALESCE(join_items.width, '')",
                'thickness' => "COALESCE(join_items.thickness, '')",
                'scrim' => "COALESCE(join_items.scrim, '')",
                'wip_ft' => "COALESCE(join_items.wip_ft, '')",
                'id_barang' => "COALESCE(items.id_barang, '')",
                'wip_plan_code' => "COALESCE(join_items.wip_code, '')",
                'wip_actual_code' => "COALESCE(entries.wip_code, '')",
                'substitute_reason' => "COALESCE(entries.substitute_reason, '')",
                'actual_meter' => 'entries.actual_meter',
                'good_meter' => 'entries.good_meter',
                'dofu_meter' => 'entries.dofu_meter',
                'ng_meter' => 'COALESCE(defects.ng_meter, 0)',
                'note' => "COALESCE(entries.note, '')",
                'scanned_at' => 'DATE(entries.created_at)',
                'operator' => "COALESCE(users.name, '')",
            ],
            'join-foam' => [
                'schedule_id' => 'schedules.wip_id',
                'schedule_date' => 'schedules.schedule_date',
                'wip_code' => "COALESCE(items.wip_code, '')",
                'foam_code' => "COALESCE(scans.foam_code_scan, '')",
                'lot_looper' => "COALESCE(scans.lot_looper, '')",
                'lot_produksi' => "COALESCE(scans.lot_produksi, '')",
                'actual_meter' => 'scans.aktual',
                'material_type' => "CASE WHEN scans.is_alt = 1 THEN 'Alternatif' ELSE 'Reguler' END",
                'scanned_at' => 'scans.scanned_at',
                'operator' => "COALESCE(users.name, '')",
            ],
        };

        if ($process === 'join-wip') {
            foreach ($this->joinWipDefectColumns() as $defectColumn) {
                $columnKey = $defectColumn['key'];
                $columns[$columnKey] = 'COALESCE(defects.'.$columnKey.', 0)';
            }
        }

        return $columns;
    }

    private function fabricTypeExpression(): string
    {
        return "CASE WHEN scans.scan_type = 'repair' OR scans.remark = 'repair' THEN 'repair' WHEN items.production_type = 'trial' THEN 'trial' ELSE 'regular' END";
    }

    private function sortColumn(string $process, string $key): ?string
    {
        $columns = match ($process) {
            'join-fabric' => [
                'schedule_id' => 'schedules.prod_id',
                'schedule_date' => 'schedules.schedule_date',
                'type' => 'items.production_type',
                'id_barang' => 'scans.id_barang',
                'customer' => 'items.customer',
                'fabric' => 'items.fabric',
                'color' => 'items.color',
                'ft' => 'items.ft',
                'foam' => 'items.foam',
                'size_foam' => 'items.size_foam',
                'scrim' => 'items.tricot',
                'lot_fabric' => 'scans.lot_fabric',
                'qty_fabric' => 'scans.qty_fabric',
                'scanned_at' => 'scans.scanned_at',
                'operator' => 'users.name',
            ],
            'join-wip' => [
                'schedule_id' => 'schedules.prod_id',
                'foam_code' => 'join_items.foam_code',
                'type_foam' => 'join_items.type_foam',
                'width' => 'join_items.width',
                'thickness' => 'join_items.thickness',
                'scrim' => 'join_items.scrim',
                'wip_ft' => 'join_items.wip_ft',
                'id_barang' => 'items.id_barang',
                'wip_plan_code' => 'join_items.wip_code',
                'wip_actual_code' => 'entries.wip_code',
                'actual_meter' => 'entries.actual_meter',
                'good_meter' => 'entries.good_meter',
                'dofu_meter' => 'entries.dofu_meter',
                'ng_meter' => 'defects.ng_meter',
                'note' => 'entries.note',
                'scanned_at' => 'entries.created_at',
                'operator' => 'users.name',
            ],
            'join-foam' => [
                'schedule_id' => 'schedules.wip_id',
                'schedule_date' => 'schedules.schedule_date',
                'wip_code' => 'items.wip_code',
                'foam_code' => 'scans.foam_code_scan',
                'lot_looper' => 'scans.lot_looper',
                'lot_produksi' => 'scans.lot_produksi',
                'actual_meter' => 'scans.aktual',
                'material_type' => 'scans.is_alt',
                'scanned_at' => 'scans.scanned_at',
                'operator' => 'users.name',
            ],
        };

        if ($process === 'join-wip') {
            foreach ($this->joinWipDefectColumns() as $defectColumn) {
                $columns[$defectColumn['key']] = 'defects.'.$defectColumn['key'];
            }
        }

        return $columns[$key] ?? null;
    }

    private function timestampColumn(string $process): string
    {
        return $process === 'join-wip' ? 'entries.created_at' : 'scans.scanned_at';
    }

    private function serializeRow(string $process, object $row, int $rowNumber, array $defectColumns = []): array
    {
        $scheduleId = $process === 'join-wip'
            ? $this->joinWipScheduleCode((string) $row->production_schedule_id)
            : $this->displayValue($row->schedule_id ?? null);

        if ($process === 'join-fabric') {
            return [
                'row_number' => $rowNumber,
                'schedule_id' => $scheduleId,
                'scanned_at' => $this->formatScanTime($row->scanned_at ?? null),
                'type' => ucfirst(mb_strtolower((string) $row->type)),
                'id_barang' => $this->displayValue($row->id_barang ?? null),
                'customer' => $this->displayValue($row->customer ?? null),
                'fabric' => $this->displayValue($row->fabric ?? null),
                'color' => $this->displayValue($row->color ?? null),
                'ft' => $this->displayValue($row->ft ?? null),
                'foam' => $this->displayValue($row->foam ?? null),
                'size_foam' => $this->displayValue($row->size_foam ?? null),
                'scrim' => $this->displayValue($row->scrim ?? null),
                'lot_fabric' => $this->displayValue($row->lot_fabric ?? null),
                'qty_fabric' => $this->displayValue($row->qty_fabric ?? null),
                'operator' => $this->displayValue($row->operator ?? null),
            ];
        }

        if ($process === 'join-wip') {
            $defectValues = [];
            foreach ($defectColumns as $defectColumn) {
                $columnKey = $defectColumn['key'];
                $defectValues[$columnKey] = $this->displayValue($row->{$columnKey} ?? 0);
            }

            return [
                'row_number' => $rowNumber,
                'schedule_id' => $scheduleId,
                'scanned_at' => $this->formatScanDate($row->scanned_at ?? null),
                'foam_code' => $this->displayValue($row->foam_code ?? null),
                'type_foam' => $this->displayValue($row->type_foam ?? null),
                'width' => $this->displayValue($row->width ?? null),
                'thickness' => $this->displayValue($row->thickness ?? null),
                'scrim' => $this->displayValue($row->scrim ?? null),
                'wip_ft' => $this->displayValue($row->wip_ft ?? null),
                'id_barang' => $this->displayValue($row->id_barang ?? null),
                'wip_plan_code' => $this->displayValue($row->plan_wip_code ?? $row->wip_code ?? null),
                'wip_actual_code' => $this->displayValue($row->wip_code ?? null),
                'substitute_reason' => $this->joinWipSubstituteReason(
                    $row->plan_wip_code ?? null,
                    $row->wip_code ?? null,
                    $row->substitute_reason ?? null,
                ),
                'actual_meter' => $this->displayValue($row->actual_meter ?? null),
                'good_meter' => $this->displayValue($row->good_meter ?? null),
                'dofu_meter' => $this->displayValue($row->dofu_meter ?? null),
                'ng_meter' => $this->displayValue($row->ng_meter ?? null),
                ...$defectValues,
                'note' => $this->displayValue($row->note ?? null),
                'operator' => $this->displayValue($row->operator ?? null),
            ];
        }

        return [
            'row_number' => $rowNumber,
            'schedule_id' => $scheduleId,
            'scanned_at' => $this->formatScanTime($row->scanned_at ?? null),
            'wip_code' => $this->displayValue($row->wip_code ?? null),
            'foam_code' => $this->displayValue($row->foam_code ?? null),
            'lot_looper' => $this->displayValue($row->lot_looper ?? null),
            'lot_produksi' => $this->displayValue($row->lot_produksi ?? null),
            'actual_meter' => $this->displayValue($row->actual_meter ?? null),
            'material_type' => $this->displayValue($row->material_type ?? null),
            'operator' => $this->displayValue($row->operator ?? null),
        ];
    }

    private function displayValue(mixed $value): mixed
    {
        return $value === null || $value === '' ? '-' : $value;
    }

    private function formatScheduleDate(mixed $value): string
    {
        return $value ? Carbon::parse($value)->format('d/m/Y') : '-';
    }

    private function formatScanTime(mixed $value): string
    {
        return $value
            ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d/m/Y H:i:s')
            : '-';
    }

    private function formatScanDate(mixed $value): string
    {
        return $value
            ? Carbon::parse($value)->timezone('Asia/Jakarta')->format('d/m/Y')
            : '-';
    }

    private function joinWipScheduleCode(string $productionCode): string
    {
        if (ScheduleCode::isProduction($productionCode)) {
            return ScheduleCode::toJoinWip($productionCode);
        }

        return (string) $this->displayValue($productionCode);
    }

    private function joinWipSubstituteReason(mixed $planCode, mixed $actualCode, mixed $storedReason): mixed
    {
        if (
            mb_strtoupper(trim((string) $planCode)) === mb_strtoupper(trim((string) $actualCode))
            || trim((string) $actualCode) === ''
        ) {
            return '-';
        }

        return match ($storedReason) {
            'spesifikasi_sama' => 'Pengganti · Spesifikasi sama',
            'foam_alt' => 'Pengganti · Foam alt',
            'plan' => '-',
            default => 'Pengganti',
        };
    }

    private function productionScheduleSearch(string $scheduleId): string
    {
        if (stripos($scheduleId, 'PJWS') === 0) {
            return 'PS'.substr($scheduleId, 4);
        }

        if (stripos($scheduleId, 'jwip-') === 0) {
            return ScheduleCode::toProduction($scheduleId);
        }

        return $scheduleId;
    }

    private function reportTitle(string $process): string
    {
        return match ($process) {
            'join-fabric' => 'Report Join Fabric',
            'join-wip' => 'Report Join WIP',
            'join-foam' => 'Report Join Foam',
            default => abort(404),
        };
    }
}
