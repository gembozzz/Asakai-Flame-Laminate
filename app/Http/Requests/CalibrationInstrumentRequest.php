<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalibrationInstrumentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $instrumentNo = $this->input('inst_no_new') ?: $this->input('inst_no');
        if ($instrumentNo !== null) {
            $this->merge(['inst_no' => $instrumentNo]);
        }

        if ($this->input('calibration_type') === 'internal' && is_numeric($this->input('first_plan_month'))) {
            $month = (int) $this->input('first_plan_month');
            $this->merge(['first_plan_month' => $month > 6 ? $month - 6 : $month]);
        }

        if ($this->input('calibration_type') === 'internal' && ! $this->filled('plan_day')) {
            $this->merge(['plan_day' => 25]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $instrument = $this->route('instrument');

        return [
            'inst_no' => [
                'required',
                'string',
                'max:100',
                Rule::unique('calibration_instruments', 'inst_no')
                    ->where(fn ($query) => $query->whereNull('import_key')->whereNull('deleted_at'))
                    ->ignore($instrument?->id),
            ],
            'inst_no_new' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'capacity' => ['nullable', 'string', 'max:255'],
            'department' => ['required', 'string', 'max:255'],
            'location' => ['required', Rule::in(config('calibration.suggestions.location', []))],
            'calibration_type' => ['required', Rule::in(['internal', 'external'])],
            'first_plan_month' => ['required', 'integer', 'between:1,12'],
            'plan_day' => [
                Rule::requiredIf(fn () => $this->input('calibration_type') === 'internal'),
                'nullable',
                'integer',
                'between:1,31',
            ],
            'plan_start_year' => [
                Rule::requiredIf(fn () => $this->input('calibration_type') === 'internal'),
                'nullable',
                'integer',
                'between:2020,2100',
            ],
            'interval_months' => [
                Rule::requiredIf(fn () => $this->input('calibration_type') === 'external'),
                'nullable',
                'integer',
                Rule::in([12, 24]),
            ],
            'last_calibrated_at' => ['nullable', 'date'],
        ];
    }
}
