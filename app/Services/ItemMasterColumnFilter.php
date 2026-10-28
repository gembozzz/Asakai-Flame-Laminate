<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ItemMasterColumnFilter
{
    public const EMPTY_VALUE = '__empty__';

    public const FILTERABLE_COLUMNS = [
        'id_barang',
        'customer',
        'model',
        'fabric_code',
        'fabric',
        'color',
        'foam',
        'ft',
        'backing',
        'wip_code',
        'foam_code',
        'foam_alt',
        'foam_width',
        'scrim_code',
        'scrim_width',
        'id_setting',
        'qty_roll',
        'speed',
    ];

    private const NUMERIC_COLUMNS = [
        'foam_width',
        'scrim_width',
        'qty_roll',
        'speed',
    ];

    private const NULL_ONLY_COLUMNS = [
        'foam_width',
        'qty_roll',
        'speed',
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
            $includeEmpty = in_array(self::EMPTY_VALUE, $values, true);
            $selectedValues = array_values(array_filter(
                $values,
                static fn (string $value): bool => $value !== self::EMPTY_VALUE,
            ));

            $query->where(function (Builder $columnQuery) use ($column, $includeEmpty, $selectedValues): void {
                if ($selectedValues !== []) {
                    $columnQuery->whereIn($column, $selectedValues);
                }

                if ($includeEmpty) {
                    $method = $selectedValues === [] ? 'where' : 'orWhere';
                    $columnQuery->{$method}(fn (Builder $emptyQuery) => $this->whereEmpty($emptyQuery, $column));
                }
            });
        }

        return $query;
    }

    public function applyGlobalSearch(Builder $query, string $search): Builder
    {
        $search = trim($search);
        if ($search === '') {
            return $query;
        }

        return $query->where(function (Builder $searchQuery) use ($search): void {
            foreach (self::FILTERABLE_COLUMNS as $column) {
                $searchQuery->orWhere($column, 'like', '%'.$search.'%');
            }
        });
    }

    public function options(
        Builder $query,
        string $column,
        string $search = '',
        int $limit = 500,
    ): array {
        if (! in_array($column, self::FILTERABLE_COLUMNS, true)) {
            throw ValidationException::withMessages([
                'column' => 'Kolom filter tidak diizinkan.',
            ]);
        }

        $query = clone $query;
        $search = trim($search);
        if ($search !== '') {
            $query->where($column, 'like', '%'.$search.'%');
        }

        $hasEmpty = (clone $query)
            ->where(fn (Builder $emptyQuery) => $this->whereEmpty($emptyQuery, $column))
            ->exists();
        $valuesQuery = (clone $query)
            ->whereNotNull($column)
            ->select($column)
            ->distinct();
        if (! in_array($column, self::NULL_ONLY_COLUMNS, true)) {
            $valuesQuery->where($column, '<>', '');
        }

        if (in_array($column, self::NUMERIC_COLUMNS, true)) {
            $valuesQuery->orderByRaw("CAST($column AS DECIMAL(20, 6))")->orderBy($column);
        } else {
            $valuesQuery->orderBy($column);
        }

        $values = $valuesQuery->limit($limit + 1)->pluck($column);
        $visibleLimit = $hasEmpty ? max($limit - 1, 0) : $limit;
        $truncated = $values->count() > $visibleLimit;
        $options = $values->take($visibleLimit)
            ->map(static fn (mixed $value): array => [
                'value' => (string) $value,
                'label' => (string) $value,
            ])
            ->values();

        if ($hasEmpty) {
            $options->prepend([
                'value' => self::EMPTY_VALUE,
                'label' => '(Kosong)',
            ]);
        }

        return [
            'values' => $options->all(),
            'truncated' => $truncated,
        ];
    }

    private function whereEmpty(Builder $query, string $column): void
    {
        $query->whereNull($column);
        if (! in_array($column, self::NULL_ONLY_COLUMNS, true)) {
            $query->orWhere($column, '');
        }
    }
}
