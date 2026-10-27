<?php

namespace App\Services;

use App\Models\SchJoinWip;
use Illuminate\Support\Collection;

class SchJoinWipPresentationService
{
    private const SPECIFICATION_FIELDS = [
        'foam_code',
        'foam_alt',
        'type_foam',
        'width',
        'thickness',
        'scrim',
        'scrim_code',
        'scrim_width',
        'wip_ft',
    ];

    private const SEARCH_FIELDS = [
        'wip_code',
        'foam_code',
        'type_foam',
        'width',
        'thickness',
        'scrim',
        'scrim_code',
        'scrim_width',
        'wip_ft',
    ];

    public function aggregate(Collection $rows): Collection
    {
        return $rows
            ->groupBy(fn (SchJoinWip $row): string => $this->baseKey($row))
            ->map(function (Collection $sameWipRows): SchJoinWip {
                $hasSpecificationConflict = $sameWipRows
                    ->groupBy(fn (SchJoinWip $row): string => $this->specificationKey($row))
                    ->count() > 1;

                return $this->combine($sameWipRows, $hasSpecificationConflict);
            })
            ->sort(function (SchJoinWip $left, SchJoinWip $right): int {
                $dateCompare = strcmp((string) $left->tanggal, (string) $right->tanggal);
                if ($dateCompare !== 0) {
                    return $dateCompare;
                }

                $shiftCompare = strcmp(mb_strtolower((string) $left->shift), mb_strtolower((string) $right->shift));
                if ($shiftCompare !== 0) {
                    return $shiftCompare;
                }

                return (int) $left->no_urut <=> (int) $right->no_urut;
            })
            ->values();
    }

    public function filter(Collection $rows, ?string $startDate, ?string $endDate, ?string $search): Collection
    {
        $search = trim((string) $search);

        return $rows->filter(function (SchJoinWip $row) use ($startDate, $endDate, $search): bool {
            $date = $row->tanggal?->format('Y-m-d') ?? (string) $row->tanggal;
            if ($startDate && $date < $startDate) {
                return false;
            }
            if ($endDate && $date > $endDate) {
                return false;
            }
            if ($search === '') {
                return true;
            }

            foreach (self::SEARCH_FIELDS as $field) {
                if (mb_stripos((string) $row->{$field}, $search) !== false) {
                    return true;
                }
            }

            return false;
        })->values();
    }

    private function combine(Collection $rows, bool $hasSpecificationConflict): SchJoinWip
    {
        $rows = $rows->sortBy([
            ['no_urut', 'asc'],
            ['id', 'asc'],
        ])->values();
        /** @var SchJoinWip $combined */
        $combined = clone $rows->first();

        foreach (['roll', 'meter', 'actual_roll', 'actual_meter'] as $field) {
            $values = $rows->pluck($field)->filter(fn ($value): bool => is_numeric($value));
            $combined->setAttribute($field, $values->isEmpty() ? null : $values->sum());
        }

        $combined->setAttribute('no_urut', $rows->min('no_urut'));
        $combined->setAttribute('start_time', $this->minTime($rows->pluck('start_time')));
        $combined->setAttribute('finish_time', $this->maxTime($rows->pluck('finish_time')));
        $combined->setAttribute('presentation_source_count', $rows->count());
        $combined->setAttribute('presentation_source_ids', $rows->pluck('id')->all());
        $combined->setAttribute(
            'presentation_product_uids',
            $rows->pluck('product_uid')->filter()->unique()->values()->all(),
        );
        $combined->setAttribute('presentation_source_details', $rows->map(
            fn (SchJoinWip $row): array => [
                'id_barang' => $row->productionRow?->id_barang,
                'meter' => $row->meter,
                'roll' => $row->roll,
            ],
        )->all());
        $combined->setAttribute('presentation_specification_conflict', $hasSpecificationConflict);

        return $combined;
    }

    private function baseKey(SchJoinWip $row): string
    {
        return json_encode([
            $row->tanggal?->format('Y-m-d') ?? (string) $row->tanggal,
            mb_strtolower(trim((string) $row->shift)),
            $row->productionRow?->header?->revisi,
            mb_strtolower(trim((string) $row->wip_code)),
        ], JSON_THROW_ON_ERROR);
    }

    private function specificationKey(SchJoinWip $row): string
    {
        return json_encode(
            array_map(
                fn (string $field): string => mb_strtolower(trim((string) $row->{$field})),
                self::SPECIFICATION_FIELDS,
            ),
            JSON_THROW_ON_ERROR,
        );
    }

    private function minTime(Collection $times): ?string
    {
        return $times->filter()->map(fn ($time): string => (string) $time)->sort()->first();
    }

    private function maxTime(Collection $times): ?string
    {
        return $times->filter()->map(fn ($time): string => (string) $time)->sortDesc()->first();
    }
}
