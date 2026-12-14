<?php

namespace App\Http\Requests;

use App\Models\SchProd;
use App\Support\ScheduleShift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class SchProdScheduleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('schedule_mode')) {
            $this->merge(['schedule_mode' => config('sch_prod.mode', 'two-shift')]);
        }

        $serializedItems = $this->input('_items_payload');
        if (is_string($serializedItems) && $serializedItems !== '') {
            try {
                $items = json_decode($serializedItems, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw ValidationException::withMessages([
                    'items' => 'Data item schedule tidak valid. Muat ulang halaman lalu coba simpan kembali.',
                ]);
            }

            if (! is_array($items)) {
                throw ValidationException::withMessages([
                    'items' => 'Data item schedule tidak valid. Muat ulang halaman lalu coba simpan kembali.',
                ]);
            }

            array_walk_recursive($items, static function (&$value): void {
                if ($value === '') {
                    $value = null;
                }
            });

            $this->merge(['items' => $items]);
        }

        $items = $this->input('items');
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            if (array_key_exists('total_meter', $item)) {
                $items[$index]['total_meter'] = is_numeric($item['total_meter'])
                    ? (string) (int) round((float) $item['total_meter'])
                    : $item['total_meter'];
                $items[$index]['meter'] = $items[$index]['total_meter'];
            } elseif (array_key_exists('meter', $item) && is_numeric($item['meter'])) {
                $items[$index]['meter'] = (string) (int) round((float) $item['meter']);
            }
            if (array_key_exists('total_roll', $item)) {
                $items[$index]['roll'] = $item['total_roll'];
            }
            if (is_array($item['preparation_segments'] ?? null)) {
                $items[$index]['preparation_segments'] = array_values(array_map(
                    static fn ($minutes) => $minutes === '' ? 0 : $minutes,
                    $item['preparation_segments'],
                ));
                $items[$index]['preparation_menit'] = array_sum(array_map(
                    static fn ($minutes): int => is_numeric($minutes) ? max(0, (int) $minutes) : 0,
                    $items[$index]['preparation_segments'],
                ));
            }
            if (is_string($item['fabric_code'] ?? null)) {
                $fabricCode = trim($item['fabric_code']);
                $items[$index]['fabric_code'] = $fabricCode === '' ? null : $fabricCode;
            }

            $items[$index]['production_type'] ??= 'regular';
        }

        $this->merge(['items' => $items]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $hasShiftTwoOvertimeWindow = $this->input('schedule_mode') === 'two-shift'
            && $this->input('shift') === 'Shift 2';
        $rules = [
            'schedule_date' => ['required', 'date_format:Y-m-d'],
            'shift' => [
                'required',
                'string',
                Rule::in($this->input('schedule_mode') === 'one-shift'
                    ? ['Shift 1']
                    : ScheduleShift::OPTIONS),
            ],
            'schedule_mode' => [
                'required',
                'string',
                Rule::in(['one-shift', 'two-shift']),
            ],
            'overtime_start' => [
                Rule::excludeIf(! $hasShiftTwoOvertimeWindow),
                Rule::requiredIf($hasShiftTwoOvertimeWindow),
                'nullable',
                'date_format:H:i',
            ],
            'overtime_end' => [
                Rule::excludeIf(! $hasShiftTwoOvertimeWindow),
                Rule::requiredIf($hasShiftTwoOvertimeWindow),
                'nullable',
                'regex:/^(?:(?:[01][0-9]|2[0-3]):[0-5][0-9]|24:00)$/',
            ],
            'base_revision' => [Rule::requiredIf($this->isMethod('put')), 'nullable', 'integer', 'min:0'],
            'base_schedule_version' => [Rule::requiredIf($this->isMethod('put')), 'nullable', 'integer', 'min:0'],
            'revision_reason' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array'],
            'items.*.product_group' => ['nullable', 'string', 'max:64', 'distinct'],
            'items.*.product_uid' => ['nullable', 'uuid', 'distinct'],
            'items.*.source_product_uid' => ['nullable', 'uuid'],
            'items.*.continuation_index' => ['nullable', 'integer', 'min:0'],
            'items.*.carryover_source_prod_id' => ['nullable', 'string', 'max:100'],
            'items.*.carryover_source_product_uid' => ['nullable', 'uuid', 'distinct'],
            'items.*.carryover_source_planned_roll' => ['nullable', 'integer', 'min:0'],
            'items.*.carryover_source_actual_roll' => ['nullable', 'integer', 'min:0'],
            'items.*.carryover_source_planned_meter' => ['nullable', 'numeric', 'min:0'],
            'items.*.carryover_source_actual_meter' => ['nullable', 'numeric', 'min:0'],
            'items.*.carryover_meter_estimated' => ['nullable', 'boolean'],
            'items.*.is_urgent' => ['nullable', 'boolean'],
            'items.*.urgent_note' => ['nullable', 'string', 'max:1000'],
            'items.*.anchor_product_uid' => ['nullable', 'uuid'],
            'items.*.anchor_slot_no' => ['nullable', 'integer', 'min:0'],
            'items.*.confirm_history_change' => ['nullable', 'boolean'],
            'items.*.segments' => ['prohibited'],
            'items.*.total_meter' => ['nullable', 'numeric', 'min:0'],
            'items.*.total_roll' => ['nullable', 'integer', 'min:0'],
            'items.*.production_type' => ['required', 'string', Rule::in(['regular', 'trial'])],
            'items.*.duration_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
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
            'items.*.process_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'items.*.preparation_menit' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'items.*.preparation_segments' => ['nullable', 'array', 'max:50'],
            'items.*.preparation_segments.*' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'items.*.meter' => ['nullable', 'numeric', 'min:0'],
            'items.*.roll' => ['nullable', 'integer', 'min:0'],
            'items.*.remark' => ['nullable', 'string', 'max:5000'],
        ];

        foreach ((array) $this->input('items', []) as $index => $item) {
            $item = is_array($item) ? $item : [];
            $rules["items.$index.id_barang"] = ($this->input("items.$index.production_type", 'regular') === 'trial')
                ? ['nullable', 'string', 'max:255']
                : ['required', 'string', 'exists:item_masters,id_barang'];
            $hasPositiveValue = static fn ($value): bool => is_numeric($value) && (float) $value > 0;
            $missingAutomaticInput = (array_key_exists('qty_roll', $item) && ! $hasPositiveValue($item['qty_roll']))
                || ! $hasPositiveValue($item['meter'] ?? $item['total_meter'] ?? null)
                || ! $hasPositiveValue($item['speed'] ?? null);
            $isManualTime = ($item['production_type'] ?? 'regular') === 'trial'
                || (array_key_exists('no_setting', $item) && blank($item['no_setting']))
                || $missingAutomaticInput;
            if ($this->isUnscheduledExistingTrial($item)) {
                $rules["items.$index.process_minutes"] = ['nullable', 'integer', 'min:0', 'max:1440'];
            } elseif ($isManualTime) {
                $rules["items.$index.process_minutes"] = ['required', 'integer', 'min:1', 'max:1440'];
            }
        }

        return $rules;
    }

    private function isUnscheduledExistingTrial(array $item): bool
    {
        if (! $this->isMethod('put') || ($item['production_type'] ?? null) !== 'trial') {
            return false;
        }
        if (
            (int) ($item['process_minutes'] ?? 0) !== 0
            || (int) ($item['preparation_menit'] ?? 0) !== 0
            || filled($item['start_time'] ?? null)
            || filled($item['finish_time'] ?? null)
        ) {
            return false;
        }

        $productUid = $item['source_product_uid'] ?? $item['product_uid'] ?? null;
        if (! is_string($productUid) || ! Str::isUuid($productUid)) {
            return false;
        }

        return SchProd::query()
            ->where('product_uid', $productUid)
            ->where('row_type', 'product')
            ->where('production_type', 'trial')
            ->whereNull('duration_minutes')
            ->whereNull('start_time')
            ->whereNull('finish_time')
            ->exists();
    }

    public function messages(): array
    {
        return [
            'schedule_date.required' => 'Tanggal jadwal wajib diisi.',
            'schedule_date.date_format' => 'Tanggal jadwal tidak valid.',
            'shift.required' => 'Shift wajib dipilih.',
            'shift.in' => 'Shift harus Shift 1 atau Shift 2.',
            'schedule_mode.required' => 'Mode schedule wajib dipilih.',
            'schedule_mode.in' => 'Mode schedule harus 1 Shift atau 2 Shift.',
            'overtime_start.required' => 'Jam mulai overtime Shift 2 wajib diisi.',
            'overtime_start.date_format' => 'Jam mulai overtime tidak valid.',
            'overtime_end.required' => 'Jam selesai overtime Shift 2 wajib diisi.',
            'overtime_end.regex' => 'Jam selesai overtime tidak valid.',
            'items.required' => 'Tambahkan minimal satu baris schedule.',
            'items.min' => 'Tambahkan minimal satu baris schedule.',
            'items.*.id_barang.required' => 'Pilih Item Master untuk setiap baris regular.',
            'items.*.id_barang.exists' => 'Item Master yang dipilih tidak ditemukan.',
            'items.*.wip_code.max' => 'WIP Code maksimal 255 karakter.',
        ];
    }
}
