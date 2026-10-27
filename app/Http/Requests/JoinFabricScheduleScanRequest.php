<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JoinFabricScheduleScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'schedule_code' => ['required', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'schedule_code.required' => 'QR Schedule Produksi wajib dipindai.',
            'schedule_code.string' => 'QR Schedule Produksi tidak valid.',
            'schedule_code.max' => 'QR Schedule Produksi terlalu panjang.',
        ];
    }
}
