<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateJoinWipEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'request_id' => ['required', 'uuid'],
            'updated_at' => ['required', 'date'],
            'auto_stock_confirmed' => ['sometimes', 'boolean'],
            'auto_stock_lot' => ['nullable', 'string', 'max:255'],
            'rolls' => ['required', 'array', 'min:1', 'max:50'],
            'rolls.*.entry_roll_id' => ['present', 'nullable', 'integer'],
            'rolls.*.ok' => ['required', 'integer', 'gte:0'],
            'rolls.*.dofu' => ['required', 'integer', 'gte:0'],
            'rolls.*.defects' => ['nullable', 'array', 'max:30'],
            'rolls.*.defects.*.defect_type_id' => ['nullable', 'integer'],
            'rolls.*.defects.*.defect_name_other' => ['nullable', 'string', 'max:100'],
            'rolls.*.defects.*.meter' => ['required', 'integer', 'gte:0'],
            'unassigned_defects' => ['nullable', 'array', 'max:30'],
            'unassigned_defects.*.defect_type_id' => ['nullable', 'integer'],
            'unassigned_defects.*.defect_name_other' => ['nullable', 'string', 'max:100'],
            'unassigned_defects.*.meter' => ['required', 'integer', 'gte:0'],
        ];
    }
}
