<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\InternalReject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class InternalRejectColumnFilter
{
    public const EMPTY_VALUE = '__empty__';
    public const HAS_PHOTOS = '__has_photos__';
    public const NO_PHOTOS = '__no_photos__';

    public const FILTERABLE_COLUMNS = [
        'lot_production',
        'finding_date',
        'employee',
        'id_barang',
        'production_type',
        'customer',
        'model',
        'fabric',
        'defect_type',
        'defect_qty',
        'photos',
    ];

    private const DIRECT_COLUMNS = [
        'lot_production' => 'internal_rejects.lot_production',
        'finding_date' => 'internal_rejects.finding_date',
        'id_barang' => 'internal_rejects.id_barang',
        'production_type' => 'internal_rejects.production_type',
        'defect_type' => 'internal_rejects.defect_type',
        'defect_qty' => 'internal_rejects.defect_qty',
    ];

    private const ITEM_COLUMNS = [
        'customer' => ['item_customer', 'customer'],
        'model' => ['item_model', 'model'],
        'fabric' => ['item_fabric', 'fabric'],
    ];

    private const NULL_ONLY_COLUMNS = [
        'defect_qty',
    ];

    public function applyFilters(Builder $query, array $filters, ?string $exceptColumn = null): Builder
    {
        foreach ($filters as $column => $values) {
            if (! in_array($column, self::FILTERABLE_COLUMNS, true)) {
                throw ValidationException::withMessages([
                    "filters.$column" => 'Kolom filter tidak diizinkan.',
                ]);
            }
            if ($column === $exceptColumn || ! is_array($values) || $values === []) {
                continue;
            }

            $values = array_values(array_unique(array_map('strval', $values)));
            if ($column === 'photos') {
                $this->applyPhotoFilter($query, $values);
            } elseif ($column === 'employee') {
                $this->applyRelationFilter($query, 'employee', 'employee_name', $values);
            } elseif (isset(self::ITEM_COLUMNS[$column])) {
                $this->applyItemFilter($query, $column, $values);
            } else {
                $this->applyDirectFilter($query, self::DIRECT_COLUMNS[$column], $values);
            }
        }

        return $query;
    }

    public function applyGlobalSearch(Builder $query, string $search): Builder
    {
        $search = trim($search);
        if ($search === '') {
            return $query;
        }

        $like = '%'.$search.'%';
        return $query->where(function (Builder $builder) use ($like): void {
            $builder
                ->where('internal_rejects.lot_production', 'like', $like)
                ->orWhere('internal_rejects.finding_date', 'like', $like)
                ->orWhere('internal_rejects.defect_type', 'like', $like)
                ->orWhereRaw('CAST(internal_rejects.defect_qty AS CHAR) LIKE ?', [$like])
                ->orWhereHas('employee', fn (Builder $employeeQuery) => $employeeQuery->where('employee_name', 'like', $like))
                ->orWhere('internal_rejects.id_barang', 'like', $like);

            foreach (QualityProductionSpecification::ITEM_FIELDS as $field) {
                $snapshot = 'item_'.$field;
                $builder->orWhereRaw(
                    $this->itemValueExpression($snapshot, $field).' LIKE ?',
                    [$like],
                );
            }
        });
    }

    public function options(Builder $query, string $column, string $search = '', int $limit = 500): array
    {
        if (! in_array($column, self::FILTERABLE_COLUMNS, true)) {
            throw ValidationException::withMessages([
                'column' => 'Kolom filter tidak diizinkan.',
            ]);
        }

        $search = trim($search);
        if ($column === 'photos') {
            $values = [];
            if (
                (clone $query)->where(fn (Builder $builder) => $this->whereHasPhotos($builder))->exists()
                && ($search === '' || stripos('Ada foto', $search) !== false)
            ) {
                $values[] = ['value' => self::HAS_PHOTOS, 'label' => 'Ada foto'];
            }
            if (
                (clone $query)->where(fn (Builder $builder) => $this->whereHasNoPhotos($builder))->exists()
                && ($search === '' || stripos('Tidak ada foto', $search) !== false)
            ) {
                $values[] = ['value' => self::NO_PHOTOS, 'label' => 'Tidak ada foto'];
            }
            return ['values' => $values, 'truncated' => false];
        }

        if ($column === 'employee') {
            $valuesQuery = Employee::query()
                ->whereIn('id', (clone $query)->select('employee_id'))
                ->select('employee_name')
                ->whereNotNull('employee_name')
                ->where('employee_name', '<>', '')
                ->distinct()
                ->orderBy('employee_name');
            $field = 'employee_name';
        } elseif (isset(self::ITEM_COLUMNS[$column])) {
            [$snapshot, $field] = self::ITEM_COLUMNS[$column];
            $expression = $this->itemValueExpression($snapshot, $field);
            $valuesQuery = (clone $query)
                ->whereRaw($expression.' IS NOT NULL')
                ->whereRaw($expression." <> ''")
                ->selectRaw($expression.' AS filter_value')
                ->distinct()
                ->orderBy('filter_value');
            if ($search !== '') {
                $valuesQuery->whereRaw($expression.' like ?', ['%'.$search.'%']);
            }

            $values = $valuesQuery->limit($limit + 1)->pluck('filter_value');
            $hasEmpty = (clone $query)->whereRaw('('.$expression.' IS NULL OR '.$expression." = '')")->exists();
            $visibleLimit = $hasEmpty ? max($limit - 1, 0) : $limit;
            $options = $values->take($visibleLimit)
                ->map(static fn (mixed $value): array => [
                    'value' => (string) $value,
                    'label' => (string) $value,
                ])
                ->values();

            if ($hasEmpty) {
                $options->prepend(['value' => self::EMPTY_VALUE, 'label' => '(Kosong)']);
            }

            return [
                'values' => $options->all(),
                'truncated' => $values->count() > $visibleLimit,
            ];
        } else {
            $field = self::DIRECT_COLUMNS[$column];
            $valuesQuery = (clone $query)
                ->whereNotNull($field)
                ->select($field)
                ->distinct()
                ->orderBy($field);
            if (! in_array($column, self::NULL_ONLY_COLUMNS, true)) {
                $valuesQuery->where($field, '<>', '');
            }
        }

        if ($search !== '') {
            $valuesQuery->where($field, 'like', '%'.$search.'%');
        }

        $values = $valuesQuery->limit($limit + 1)->pluck($field);
        $hasEmpty = (clone $query)->where(function (Builder $builder) use ($column): void {
            $this->applyEmptyFilter($builder, $column);
        })->exists();
        $visibleLimit = $hasEmpty ? max($limit - 1, 0) : $limit;
        $options = $values->take($visibleLimit)
            ->map(static fn (mixed $value): array => [
                'value' => (string) $value,
                'label' => $column === 'production_type'
                    ? ucfirst((string) $value)
                    : (string) $value,
            ])
            ->values();

        if ($hasEmpty) {
            $options->prepend(['value' => self::EMPTY_VALUE, 'label' => '(Kosong)']);
        }

        return [
            'values' => $options->all(),
            'truncated' => $values->count() > $visibleLimit,
        ];
    }

    private function applyDirectFilter(Builder $query, string $column, array $values): void
    {
        $includeEmpty = in_array(self::EMPTY_VALUE, $values, true);
        $selected = array_values(array_filter($values, static fn (string $value): bool => $value !== self::EMPTY_VALUE));

        $query->where(function (Builder $builder) use ($column, $includeEmpty, $selected): void {
            if ($selected !== []) {
                $builder->whereIn($column, $selected);
            }
            if ($includeEmpty) {
                $method = $selected === [] ? 'where' : 'orWhere';
                $builder->{$method}(function (Builder $empty) use ($column): void {
                    $empty->whereNull($column);
                    if (! in_array($column, self::NULL_ONLY_COLUMNS, true)) {
                        $empty->orWhere($column, '');
                    }
                });
            }
        });
    }

    private function applyRelationFilter(Builder $query, string $relation, string $column, array $values): void
    {
        $includeEmpty = in_array(self::EMPTY_VALUE, $values, true);
        $selected = array_values(array_filter($values, static fn (string $value): bool => $value !== self::EMPTY_VALUE));

        $query->where(function (Builder $builder) use ($relation, $column, $includeEmpty, $selected): void {
            if ($selected !== []) {
                $builder->whereHas($relation, fn (Builder $related) => $related->whereIn($column, $selected));
            }
            if ($includeEmpty) {
                $method = $selected === [] ? 'where' : 'orWhere';
                $builder->{$method}(function (Builder $empty) use ($relation, $column): void {
                    $empty->whereDoesntHave($relation)
                        ->orWhereHas($relation, function (Builder $related) use ($column): void {
                            $related->whereNull($column)->orWhere($column, '');
                        });
                });
            }
        });
    }

    private function applyItemFilter(Builder $query, string $column, array $values): void
    {
        [$snapshot, $field] = self::ITEM_COLUMNS[$column];
        $expression = $this->itemValueExpression($snapshot, $field);
        $includeEmpty = in_array(self::EMPTY_VALUE, $values, true);
        $selected = array_values(array_filter($values, static fn (string $value): bool => $value !== self::EMPTY_VALUE));

        $query->where(function (Builder $builder) use ($expression, $includeEmpty, $selected): void {
            if ($selected !== []) {
                $placeholders = implode(', ', array_fill(0, count($selected), '?'));
                $builder->whereRaw($expression.' IN ('.$placeholders.')', $selected);
            }
            if ($includeEmpty) {
                $method = $selected === [] ? 'whereRaw' : 'orWhereRaw';
                $builder->{$method}('('.$expression.' IS NULL OR '.$expression." = '')");
            }
        });
    }

    private function itemValueExpression(string $snapshot, string $field): string
    {
        return "COALESCE(NULLIF(internal_rejects.{$snapshot}, ''), "
            ."(SELECT item_masters.{$field} FROM item_masters "
            .'WHERE item_masters.id_barang = internal_rejects.id_barang))';
    }

    private function applyPhotoFilter(Builder $query, array $values): void
    {
        $hasPhotos = in_array(self::HAS_PHOTOS, $values, true);
        $hasNoPhotos = in_array(self::NO_PHOTOS, $values, true);
        $query->where(function (Builder $builder) use ($hasPhotos, $hasNoPhotos): void {
            if ($hasPhotos) {
                $builder->where(fn (Builder $withPhotos) => $this->whereHasPhotos($withPhotos));
            }
            if ($hasNoPhotos) {
                $method = $hasPhotos ? 'orWhere' : 'where';
                $builder->{$method}(fn (Builder $withoutPhotos) => $this->whereHasNoPhotos($withoutPhotos));
            }
        });
    }

    private function applyEmptyFilter(Builder $query, string $column): void
    {
        if ($column === 'employee') {
            $query->whereDoesntHave('employee')
                ->orWhereHas('employee', fn (Builder $related) => $related->whereNull('employee_name')->orWhere('employee_name', ''));
            return;
        }
        if (isset(self::ITEM_COLUMNS[$column])) {
            [$snapshot, $field] = self::ITEM_COLUMNS[$column];
            $expression = $this->itemValueExpression($snapshot, $field);
            $query->whereRaw('('.$expression.' IS NULL OR '.$expression." = '')");
            return;
        }
        if (isset(self::DIRECT_COLUMNS[$column])) {
            $field = self::DIRECT_COLUMNS[$column];
            $query->whereNull($field);
            if (! in_array($column, self::NULL_ONLY_COLUMNS, true)) {
                $query->orWhere($field, '');
            }
        }
    }

    private function whereHasPhotos(Builder $query): void
    {
        $query->whereHas('photos')->orWhere(function (Builder $legacy): void {
            $legacy->whereDoesntHave('photos')->whereNotNull('defect_photo')->where('defect_photo', '<>', '');
        });
    }

    private function whereHasNoPhotos(Builder $query): void
    {
        $query->whereDoesntHave('photos')->where(function (Builder $legacy): void {
            $legacy->whereNull('defect_photo')->orWhere('defect_photo', '');
        });
    }
}
