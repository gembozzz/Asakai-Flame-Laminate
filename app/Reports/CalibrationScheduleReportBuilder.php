<?php

namespace App\Reports;

use App\Models\CalibrationInstrument;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

abstract class CalibrationScheduleReportBuilder
{
    /**
     * @return array{year:int,filter:string,search:string,filters:array<string,array<int,string>>}
     */
    protected function validatedFilters(Request $request, string $type): array
    {
        $allowedFilters = [
            'inst_no_new',
            'instrument',
            'department',
            'location',
            'certificate',
            ...array_map(fn (int $month): string => 'month_'.$month, range(1, 12)),
        ];
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'between:2020,2100'],
            'filter' => ['nullable', 'in:'.($type === 'internal' ? 'all,month,late' : 'all,late,soon,scheduled,nocert')],
            'search' => ['nullable', 'string', 'max:200'],
            'filters' => ['nullable', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
        ]);
        $filters = $validated['filters'] ?? [];

        foreach ($filters as $column => $values) {
            if (! in_array($column, $allowedFilters, true)) {
                throw ValidationException::withMessages([
                    'filters.'.$column => 'Kolom filter schedule tidak diizinkan.',
                ]);
            }

            $values = array_values(array_unique(array_map('strval', $values)));
            foreach ($values as $value) {
                $valid = match ($column) {
                    'instrument' => ctype_digit($value),
                    'certificate' => in_array($value, ['available', 'missing', 'none'], true),
                    default => str_starts_with($column, 'month_')
                        ? in_array($value, ['plan', 'late', 'done', 'empty'], true)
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

        return [
            'year' => (int) ($validated['year'] ?? now()->year),
            'filter' => $validated['filter'] ?? 'all',
            'search' => trim($validated['search'] ?? ''),
            'filters' => array_filter($filters, fn (array $values): bool => $values !== []),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, array<int, string>>  $filters
     */
    protected function matchesColumnFilters(array $row, array $filters): bool
    {
        foreach ($filters as $column => $selected) {
            if ($column === 'inst_no_new') {
                $matches = in_array($row['inst_no_new'], $selected, true);
            } elseif ($column === 'instrument') {
                $matches = in_array((string) $row['id'], $selected, true);
            } elseif (in_array($column, ['department', 'location'], true)) {
                $matches = in_array($row[$column] ?: '-', $selected, true);
            } elseif ($column === 'certificate') {
                $matches = in_array($row['certificate'], $selected, true);
            } else {
                preg_match('/^month_(\d{1,2})$/', $column, $monthMatch);
                $month = $row['month_statuses'][(int) $monthMatch[1] - 1] ?? [];
                $matches = array_intersect($selected, $month) !== [];
            }

            if (! $matches) {
                return false;
            }
        }

        return true;
    }

    protected function reportCell(mixed $value = '', string $type = 'text', bool $late = false): array
    {
        if (is_string($value)) {
            $value = mb_strtoupper($value);
        }

        return ['value' => $value ?? '', 'type' => $type, 'late' => $late];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, array<string, mixed>>  $columns
     * @param  array<string, mixed>  $header
     * @return array<string, mixed>
     */
    protected function report(
        string $type,
        int $year,
        string $title,
        string $subtitle,
        array $columns,
        array $header,
        array $rows,
        array $settings,
        array $extra = [],
    ): array {
        return [
            'type' => $type,
            'year' => $year,
            'title' => $title,
            'subtitle' => $subtitle,
            'printed_at' => now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y'),
            'settings' => $settings,
            'columns' => $columns,
            'header' => $header,
            'rows' => $rows,
            'empty' => $rows === [],
            'filename' => "List alat ukur {$year}",
            'footer' => [
                'note' => 'NOTE :',
                'controlled' => 'CONTROLED',
                'monitoring' => '1. PIC MONITORING  KALIBRASI',
                'quality' => '2. HEAD  DEPT  QUALITY',
            ],
            ...$extra,
        ];
    }

    /**
     * @param  array<int, CalibrationInstrument>  $instruments
     * @return array<int, CalibrationInstrument>
     */
    protected function filterBySearch(array $instruments, string $search): array
    {
        if ($search === '') {
            return $instruments;
        }

        $needle = mb_strtolower($search);

        return array_values(array_filter($instruments, static function (CalibrationInstrument $instrument) use ($needle): bool {
            foreach ([
                $instrument->inst_no,
                $instrument->inst_no_new,
                $instrument->name,
                $instrument->brand,
                $instrument->department,
                $instrument->location,
            ] as $value) {
                if ($value !== null && str_contains(mb_strtolower((string) $value), $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }
}
