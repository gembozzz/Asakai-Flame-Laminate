<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JoinFabricManualUsageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'schedule_code' => ['required', 'string', 'max:255'],
            'product_uid' => ['required', 'uuid'],
            'lot_fabric' => ['required', 'string', 'max:100'],
            'qty_fabric' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
