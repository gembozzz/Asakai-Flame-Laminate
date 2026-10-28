<?php

namespace App\Http\Requests;

use App\Services\ItemMasterColumnFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ItemMasterFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'column' => ['sometimes', 'string'],
            'filters' => ['sometimes', 'array'],
            'filters.*' => ['array', 'max:500'],
            'filters.*.*' => ['string', 'max:255'],
            'option_search' => ['nullable', 'string', 'max:255'],
            'global_search' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $filters = $this->input('filters', []);
            foreach (array_keys(is_array($filters) ? $filters : []) as $column) {
                if (! in_array($column, ItemMasterColumnFilter::FILTERABLE_COLUMNS, true)) {
                    $validator->errors()->add("filters.$column", 'Kolom filter tidak diizinkan.');
                }
            }

            $column = $this->input('column');
            if ($this->routeIs('item-master.filter-options') && ! is_string($column)) {
                $validator->errors()->add('column', 'Kolom filter wajib dipilih.');
            }
            if (is_string($column) && ! in_array($column, ItemMasterColumnFilter::FILTERABLE_COLUMNS, true)) {
                $validator->errors()->add('column', 'Kolom filter tidak diizinkan.');
            }
        });
    }
}
