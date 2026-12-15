<?php

namespace App\Services;

use App\Models\FabricReceiving;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class FabricReceivingTableFilter
{
    public const FILTERABLE_COLUMNS = [
        'receiving_no',
        'received_at',
        'fabric_status',
        'item',
        'fabric_code',
        'fabric',
        'color',
        'lot_production',
        'roll_no',
        'qty',
        'pic',
    ];

    private const DIRECT_COLUMNS = [
        'receiving_no' => 'fabric_receivings.receiving_no',
        'fabric_code' => 'fabric_receivings.fabric_code',
        'fabric' => 'fabric_receivings.fabric',
        'color' => 'fabric_receivings.color',
        'lot_production' => 'fabric_receivings.lot_production',
        'roll_no' => 'fabric_receivings.roll_no',
        'qty' => 'fabric_receivings.qty',
    ];

    public function baseQuery(array $filters): Builder
    {
        return FabricReceiving::query()
            ->when(
                isset($filters['start_date']),
                fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['start_date']),
            )
            ->when(
                isset($filters['end_date']),
                fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['end_date']),
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('fabric_status', $filters['status']),
            );
    }

    public function applyGlobalSearch(Builder $query, string $search): Builder
    {
        $search = trim($search);
        if ($search === '') {
            return $query;
        }

        $like = '%'.$search.'%';

        return $query->where(function (Builder $builder) use ($like): void {
            foreach (self::DIRECT_COLUMNS as $column) {
                $builder->orWhere($column, 'like', $like);
            }

            $builder
                ->orWhere('fabric_receivings.item_id', 'like', $like)
                ->orWhereRaw('CAST(fabric_receivings.qty AS CHAR) LIKE ?', [$like])
                ->orWhereRaw("CAST(fabric_receivings.created_at AS CHAR) LIKE ?", [$like])
                ->orWhereRaw(
                    "CASE fabric_receivings.fabric_status WHEN 'plan' THEN 'Allocated' WHEN 'trial' THEN 'Trial' ELSE 'Common' END LIKE ?",
                    [$like],
                )
                ->orWhereHas('createdBy', fn (Builder $user) => $user->where('name', 'like', $like));
        });
    }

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
            if ($column === 'fabric_status') {
                $this->applyStatusFilter($query, $values);
            } elseif ($column === 'item') {
                $this->applyItemFilter($query, $values);
            } elseif ($column === 'received_at') {
                $this->applyReceivedAtFilter($query, $values);
            } elseif ($column === 'pic') {
                $this->applyPicFilter($query, $values);
            } else {
                $this->applyDirectFilter($query, self::DIRECT_COLUMNS[$column], $values);
            }
        }

        return $query;
    }

    public function options(Builder $query, string $column, string $search = '', int $limit = 500): array
    {
        if (! in_array($column, self::FILTERABLE_COLUMNS, true)) {
            throw ValidationException::withMessages([
                'column' => 'Kolom filter tidak diizinkan.',
            ]);
        }

        $search = trim($search);

        if ($column === 'fabric_status') {
            $options = collect([
                ['value' => 'plan', 'label' => 'Allocated'],
                ['value' => 'common', 'label' => 'Common'],
                ['value' => 'trial', 'label' => 'Trial'],
            ])->filter(function (array $option) use ($query, $search): bool {
                return ($search === '' || stripos($option['label'], $search) !== false)
                    && (clone $query)->where('fabric_status', $option['value'])->exists();
            })->values();

            return ['values' => $options->all(), 'truncated' => false];
        }

        if ($column === 'item') {
            $values = (clone $query)
                ->where('fabric_status', 'plan')
                ->whereNotNull('item_id')
                ->where('item_id', '<>', '')
                ->when($search !== '', fn (Builder $builder) => $builder->where('item_id', 'like', '%'.$search.'%'))
                ->select('item_id')
                ->distinct()
                ->orderBy('item_id')
                ->limit($limit + 1)
                ->pluck('item_id');
            $hasEmpty = (clone $query)
                ->where(function (Builder $builder): void {
                    $builder->where('fabric_status', '<>', 'plan')
                        ->orWhereNull('item_id')
                        ->orWhere('item_id', '');
                })
                ->exists();
            $visibleLimit = $hasEmpty ? max($limit - 1, 0) : $limit;
            $options = $values->take($visibleLimit)->map(static fn (mixed $value): array => [
                'value' => (string) $value,
                'label' => (string) $value,
            ])->values();
            if ($hasEmpty && ($search === '' || stripos('-', $search) !== false)) {
                $options->prepend(['value' => '-', 'label' => '-']);
            }

            return [
                'values' => $options->all(),
                'truncated' => $values->count() > $visibleLimit,
            ];
        }

        if ($column === 'received_at') {
            $values = (clone $query)
                ->select('created_at')
                ->distinct()
                ->orderByDesc('created_at')
                ->limit($limit + 1)
                ->pluck('created_at')
                ->map(static function (mixed $value): string {
                    return Carbon::parse($value)
                        ->timezone('Asia/Jakarta')
                        ->format('d-m-Y H:i');
                })
                ->unique()
                ->values();

            return $this->formatOptions($values, $search, $limit);
        }

        if ($column === 'pic') {
            $valuesQuery = User::query()
                ->whereIn('id', (clone $query)->select('created_by'))
                ->whereNotNull('name')
                ->where('name', '<>', '')
                ->select('name')
                ->distinct()
                ->orderBy('name');
            if ($search !== '') {
                $valuesQuery->where('name', 'like', '%'.$search.'%');
            }
            $values = $valuesQuery->limit($limit + 1)->pluck('name');
            $hasEmpty = (clone $query)->whereNull('created_by')->exists();

            return $this->formatOptions($values, $search, $limit, $hasEmpty);
        }

        $field = self::DIRECT_COLUMNS[$column];
        $valuesQuery = (clone $query)
            ->whereNotNull($field)
            ->where($field, '<>', '')
            ->select($field)
            ->distinct()
            ->orderBy($field);
        if ($search !== '') {
            $valuesQuery->where($field, 'like', '%'.$search.'%');
        }
        $values = $valuesQuery->limit($limit + 1)->pluck($field);
        $hasEmpty = (clone $query)->where(function (Builder $builder) use ($field): void {
            $builder->whereNull($field)->orWhere($field, '');
        })->exists();

        return $this->formatOptions($values, $search, $limit, $hasEmpty);
    }

    private function formatOptions($values, string $search, int $limit, bool $hasEmpty = false): array
    {
        $values = $values
            ->filter(static fn (mixed $value): bool => $search === '' || stripos((string) $value, $search) !== false)
            ->values();
        $visibleLimit = $hasEmpty ? max($limit - 1, 0) : $limit;
        $options = $values->take($visibleLimit)->map(static fn (mixed $value): array => [
            'value' => (string) $value,
            'label' => (string) $value,
        ])->values();
        if ($hasEmpty && ($search === '' || stripos('-', $search) !== false)) {
            $options->prepend(['value' => '-', 'label' => '-']);
        }

        return [
            'values' => $options->all(),
            'truncated' => $values->count() > $visibleLimit,
        ];
    }

    private function applyStatusFilter(Builder $query, array $values): void
    {
        $query->whereIn('fabric_status', $values);
    }

    private function applyItemFilter(Builder $query, array $values): void
    {
        $includeEmpty = in_array('-', $values, true);
        $selected = array_values(array_filter($values, static fn (string $value): bool => $value !== '-'));

        $query->where(function (Builder $builder) use ($includeEmpty, $selected): void {
            if ($selected !== []) {
                $builder->where(function (Builder $plan) use ($selected): void {
                    $plan->where('fabric_status', 'plan')->whereIn('item_id', $selected);
                });
            }
            if ($includeEmpty) {
                $method = $selected === [] ? 'where' : 'orWhere';
                $builder->{$method}(function (Builder $empty): void {
                    $empty->where('fabric_status', '<>', 'plan')
                        ->orWhereNull('item_id')
                        ->orWhere('item_id', '');
                });
            }
        });
    }

    private function applyReceivedAtFilter(Builder $query, array $values): void
    {
        $query->where(function (Builder $builder) use ($values): void {
            foreach ($values as $index => $value) {
                if (preg_match('/^\d{2}-\d{2}-\d{4} \d{2}:\d{2}$/', $value) !== 1) {
                    throw ValidationException::withMessages([
                        'filters.received_at' => 'Filter tanggal receiving tidak valid.',
                    ]);
                }
                $minute = Carbon::createFromFormat('!d-m-Y H:i', $value, 'Asia/Jakarta');
                $parseErrors = Carbon::getLastErrors();
                if ($minute === false || ($parseErrors !== false && ($parseErrors['warning_count'] > 0 || $parseErrors['error_count'] > 0))) {
                    throw ValidationException::withMessages([
                        'filters.received_at' => 'Filter tanggal receiving tidak valid.',
                    ]);
                }
                $minute->setTimezone(config('app.timezone'));

                $method = $index === 0 ? 'whereBetween' : 'orWhereBetween';
                $builder->{$method}('created_at', [
                    $minute->copy()->startOfMinute(),
                    $minute->copy()->endOfMinute(),
                ]);
            }
        });
    }

    private function applyPicFilter(Builder $query, array $values): void
    {
        $includeEmpty = in_array('-', $values, true);
        $selected = array_values(array_filter($values, static fn (string $value): bool => $value !== '-'));

        $query->where(function (Builder $builder) use ($includeEmpty, $selected): void {
            if ($selected !== []) {
                $builder->whereHas('createdBy', fn (Builder $user) => $user->whereIn('name', $selected));
            }
            if ($includeEmpty) {
                $method = $selected === [] ? 'where' : 'orWhere';
                $builder->{$method}(function (Builder $empty): void {
                    $empty->whereNull('created_by')
                        ->orWhereHas('createdBy', fn (Builder $user) => $user->whereNull('name')->orWhere('name', ''));
                });
            }
        });
    }

    private function applyDirectFilter(Builder $query, string $field, array $values): void
    {
        $includeEmpty = in_array('-', $values, true);
        $selected = array_values(array_filter($values, static fn (string $value): bool => $value !== '-'));

        $query->where(function (Builder $builder) use ($field, $includeEmpty, $selected): void {
            if ($selected !== []) {
                $builder->whereIn($field, $selected);
            }
            if ($includeEmpty) {
                $method = $selected === [] ? 'where' : 'orWhere';
                $builder->{$method}(fn (Builder $empty) => $empty->whereNull($field)->orWhere($field, ''));
            }
        });
    }
}
