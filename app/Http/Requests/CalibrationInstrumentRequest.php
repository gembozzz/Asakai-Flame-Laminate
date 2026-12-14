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
            'calibration_type' => ['required', Rule::in(['internal', 'external', 'master'])],
        ];
    }
}
