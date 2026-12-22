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
            'schedule_code' => ['required_without:schedule_date', 'nullable', 'string', 'max:255'],
            'schedule_date' => ['required_without:schedule_code', 'nullable', 'date_format:Y-m-d'],
            'shift' => ['required_with:schedule_date', 'nullable', 'string', 'max:50'],
            'exact_revision' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'schedule_code.required' => 'QR Schedule Produksi wajib dipindai.',
            'schedule_code.string' => 'QR Schedule Produksi tidak valid.',
            'schedule_code.max' => 'QR Schedule Produksi terlalu panjang.',
            'schedule_date.required_without' => 'Tanggal jadwal wajib dipilih.',
            'schedule_date.date_format' => 'Tanggal jadwal tidak valid.',
            'shift.required_with' => 'Shift jadwal wajib dipilih.',
        ];
    }
}
