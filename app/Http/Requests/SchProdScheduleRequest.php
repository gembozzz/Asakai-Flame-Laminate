<?php

namespace App\Http\Requests;

use App\Support\ScheduleShift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SchProdScheduleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            if (array_key_exists('total_meter', $item)) {
                $items[$index]['meter'] = $item['total_meter'];
            }
            if (array_key_exists('total_roll', $item)) {
                $items[$index]['roll'] = $item['total_roll'];
            }
            if (is_string($item['fabric_code'] ?? null)) {
                $fabricCode = trim($item['fabric_code']);
                $items[$index]['fabric_code'] = $fabricCode === '' ? null : $fabricCode;
            }
        }

        $this->merge(['items' => $items]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'schedule_date' => ['required', 'date_format:Y-m-d'],
            'shift' => ['required', 'string', Rule::in(ScheduleShift::OPTIONS)],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array'],
            'items.*.product_group' => ['nullable', 'string', 'max:64', 'distinct'],
            'items.*.segments' => ['prohibited'],
            'items.*.total_meter' => ['nullable', 'numeric', 'min:0'],
            'items.*.total_roll' => ['nullable', 'integer', 'min:0'],
            'items.*.id_barang' => ['required', 'string', 'exists:item_masters,id_barang'],
            'items.*.start_time' => ['nullable', 'date_format:H:i'],
            'items.*.finish_time' => ['nullable', 'date_format:H:i'],
            'items.*.no_setting' => ['nullable', 'string', 'max:255'],
            'items.*.customer' => ['nullable', 'string', 'max:255'],
            'items.*.model' => ['nullable', 'string', 'max:255'],
            'items.*.fabric_code' => ['nullable', 'string', 'max:255'],
            'items.*.fabric' => ['nullable', 'string', 'max:255'],
            'items.*.color' => ['nullable', 'string', 'max:255'],
            'items.*.ft' => ['nullable', 'string', 'max:255'],
            'items.*.foam' => ['nullable', 'string', 'max:255'],
            'items.*.size_foam' => ['nullable', 'string', 'max:255'],
            'items.*.tricot' => ['nullable', 'string', 'max:255'],
            'items.*.wip_code' => ['nullable', 'string', 'max:255'],
            'items.*.foam_code' => ['nullable', 'string', 'max:255'],
            'items.*.foam_alt' => ['nullable', 'string', 'max:255'],
            'items.*.scrim_code' => ['nullable', 'string', 'max:255'],
            'items.*.qty_roll' => ['nullable', 'numeric', 'min:0'],
            'items.*.speed' => ['nullable', 'numeric', 'min:0'],
            'items.*.preparation_menit' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'items.*.meter' => ['nullable', 'numeric', 'min:0'],
            'items.*.roll' => ['nullable', 'integer', 'min:0'],
            'items.*.remark' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'schedule_date.required' => 'Tanggal jadwal wajib diisi.',
            'schedule_date.date_format' => 'Tanggal jadwal tidak valid.',
            'shift.required' => 'Shift wajib dipilih.',
            'shift.in' => 'Shift harus Shift 1 atau Shift 2.',
            'items.required' => 'Tambahkan minimal satu baris schedule.',
            'items.min' => 'Tambahkan minimal satu baris schedule.',
            'items.*.id_barang.required' => 'Pilih Item Master untuk setiap baris.',
            'items.*.id_barang.exists' => 'Item Master yang dipilih tidak ditemukan.',
            'items.*.wip_code.max' => 'WIP Code maksimal 255 karakter.',
        ];
    }
}
