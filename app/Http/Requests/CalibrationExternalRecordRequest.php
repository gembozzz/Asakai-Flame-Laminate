<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalibrationExternalRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'record_id' => ['nullable', 'integer', Rule::exists('calibration_records', 'id')],
            'calibrated_at' => ['required', 'date'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'certificate_no' => ['nullable', 'string', 'max:255'],
            'certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return ['calibrated_at.required' => 'Tanggal kalibrasi aktual wajib diisi.'];
    }
}
