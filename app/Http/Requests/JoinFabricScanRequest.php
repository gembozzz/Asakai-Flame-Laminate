<?php

namespace App\Http\Requests;

use App\Support\JoinFabricConfirmationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JoinFabricScanRequest extends FormRequest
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
            'auto_stock_confirmed' => ['nullable', 'boolean'],
            'confirmation_type' => [
                'nullable',
                'string',
                Rule::in([
                    JoinFabricConfirmationType::REPAIR,
                    JoinFabricConfirmationType::NEW_ROLL,
                    JoinFabricConfirmationType::URGENT,
                ]),
            ],
            'urgent' => ['nullable', 'array'],
            'urgent.rolls' => [
                'required_if:confirmation_type,'.JoinFabricConfirmationType::URGENT,
                'integer',
                'min:1',
                'max:50',
            ],
            'urgent.anchor_product_uid' => ['nullable', 'uuid'],
            'urgent.anchor_slot_no' => [
                'required_if:confirmation_type,'.JoinFabricConfirmationType::URGENT,
                'integer',
                'min:0',
            ],
            'urgent.preparation_menit' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'urgent.note' => ['nullable', 'string', 'max:1000'],
            'confirmation_revision' => ['nullable', 'integer', 'min:0'],
            'confirmation_schedule_version' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function messages(): array
    {
        return [
            'schedule_code.required' => 'QR Schedule Produksi wajib dipindai.',
            'schedule_code.string' => 'QR Schedule Produksi tidak valid.',
            'schedule_code.max' => 'QR Schedule Produksi terlalu panjang.',
            'barcode.required' => 'Barcode kain wajib dipindai.',
            'barcode.string' => 'Barcode kain tidak valid.',
            'barcode.max' => 'Barcode kain maksimal 255 karakter.',
        ];
    }
}
