<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class QualityTrendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source' => ['required', Rule::in(['internal', 'external', 'outflow'])],
            'period' => ['required', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
            'year' => ['sometimes', 'required', 'integer', 'between:1900,2100'],
            'month' => ['sometimes', 'required', 'integer', 'between:1,12'],
            'year_from' => ['sometimes', 'required', 'integer', 'between:1900,2100'],
            'year_to' => ['sometimes', 'required', 'integer', 'between:1900,2100'],
            'types' => ['required', 'array', 'min:1', 'max:6'],
            'types.*' => ['required', 'string', 'max:120'],
            'compare' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $allowed = ['source', 'period', 'year', 'month', 'year_from', 'year_to', 'types', 'compare'];
            foreach (array_diff(array_keys($this->all()), $allowed) as $key) {
                $validator->errors()->add($key, 'Parameter tidak dikenal untuk tren defect.');
            }

            $period = $this->input('period');
            $hasYear = $this->exists('year');
            $hasMonth = $this->exists('month');
            $hasYearFrom = $this->exists('year_from');
            $hasYearTo = $this->exists('year_to');

            if (in_array($period, ['daily', 'weekly'], true) && (!$hasYear || !$hasMonth)) {
                $validator->errors()->add('period', 'Periode harian dan mingguan memerlukan tahun dan bulan.');
            }

            if ($period === 'monthly' && (!$hasYear || $hasMonth)) {
                $validator->errors()->add('period', 'Periode bulanan hanya memerlukan tahun.');
            }

            if ($period !== 'yearly' && ($hasYearFrom || $hasYearTo)) {
                $validator->errors()->add('period', 'Rentang tahun hanya berlaku untuk periode tahunan.');
            }

            if ($period === 'yearly' && ($hasYear || $hasMonth || $hasYearFrom !== $hasYearTo)) {
                $validator->errors()->add('period', 'Periode tahunan memerlukan pasangan tahun awal dan akhir.');
            }

            if ($hasYearFrom && $hasYearTo) {
                $from = filter_var($this->input('year_from'), FILTER_VALIDATE_INT);
                $to = filter_var($this->input('year_to'), FILTER_VALIDATE_INT);
                if ($from !== false && $to !== false && ($from > $to || $to - $from >= 50)) {
                    $validator->errors()->add('year_to', 'Rentang tahunan harus berurutan dan maksimal 50 tahun.');
                }
            }

            if (is_array($this->input('types')) && count(array_unique(array_map(
                static fn ($type): string => strtolower(trim((string) $type)),
                $this->input('types')
            ))) > 6) {
                $validator->errors()->add('types', 'Maksimal 6 defect dapat dipilih.');
            }

            if ($this->boolean('compare') && is_array($this->input('types')) && count(array_unique(array_map(
                static fn ($type): string => strtolower(trim((string) $type)),
                $this->input('types')
            ))) > 1) {
                $validator->errors()->add('compare', 'Perbandingan hanya dapat digunakan untuk satu defect.');
            }
        });
    }
}
