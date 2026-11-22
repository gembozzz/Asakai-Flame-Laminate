<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JoinFabricRepairScanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'schedule_code' => ['required', 'string', 'max:255'],
            'barcode' => ['required', 'string', 'max:255'],
            'repair_qty' => ['required', 'numeric', 'decimal:0,2', 'gt:0'],
            'repair_note' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'repair_qty.gt' => 'Qty repair harus lebih dari 0.',
            'repair_note.required' => 'Catatan repair wajib diisi.',
            'repair_note.min' => 'Catatan repair minimal 3 karakter.',
        ];
    }
}
