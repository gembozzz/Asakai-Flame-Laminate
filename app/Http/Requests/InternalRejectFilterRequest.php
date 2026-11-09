<?php

namespace App\Http\Requests;

use App\Services\InternalRejectColumnFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class InternalRejectFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'draw' => ['nullable', 'integer', 'min:0'],
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'min:-1'],
            'search.value' => ['nullable', 'string', 'max:200'],
            'order' => ['nullable', 'array'],
            'order.*.column' => ['required_with:order', 'integer', 'min:0', 'max:12'],
            'order.*.dir' => ['required_with:order', 'in:asc,desc'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'column' => ['sometimes', 'string'],
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
            'option_search' => ['nullable', 'string', 'max:255'],
            'global_search' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $filters = $this->input('filters', []);
            foreach (array_keys(is_array($filters) ? $filters : []) as $column) {
                if (! in_array($column, InternalRejectColumnFilter::FILTERABLE_COLUMNS, true)) {
                    $validator->errors()->add("filters.$column", 'Kolom filter tidak diizinkan.');
                }
            }

            $column = $this->input('column');
            if ($this->routeIs('internal-reject.filter-options') && ! is_string($column)) {
                $validator->errors()->add('column', 'Kolom filter wajib dipilih.');
            }
            if (is_string($column) && ! in_array($column, InternalRejectColumnFilter::FILTERABLE_COLUMNS, true)) {
                $validator->errors()->add('column', 'Kolom filter tidak diizinkan.');
            }
        });
    }
}
