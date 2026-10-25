<?php

namespace App\Http\Requests;

use App\Models\SchWip;
use App\Support\ScheduleShift;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SchWipScheduleStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return self::rulesFor($this->input('items', []));
    }

    public static function rulesFor(array $items): array
    {
        $rules = [
            'schedule_date' => ['required', 'date'],
            'shift' => ['required', 'string', Rule::in(ScheduleShift::OPTIONS)],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array'],
        ];

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $prefix = "items.$index";
            $trial = ($item['wip_type'] ?? null) === SchWip::TYPE_TRIAL;
            $rules["$prefix.wip_type"] = ['required', 'in:REGULAR,TRIAL'];
            $rules["$prefix.wip_code"] = $trial ? ['nullable', 'string'] : ['required', 'string'];
            $rules["$prefix.foam_code"] = $trial ? ['required', 'string', 'max:255'] : ['nullable', 'string'];
            $rules["$prefix.foam_alt"] = ['nullable', 'string', 'max:255', "different:$prefix.foam_code"];
            $rules["$prefix.type_foam"] = $trial ? ['required', 'string', 'max:255'] : ['nullable', 'string'];
            $rules["$prefix.roll"] = ['nullable', 'integer', 'min:0'];
            $rules["$prefix.roll_alt"] = ['nullable', 'integer', 'min:0'];
            $rules["$prefix.meter"] = $trial
                ? ['required', 'numeric', 'min:0.01']
                : ['nullable', 'numeric', 'min:0'];
            $rules["$prefix.actual"] = ['nullable', 'numeric', 'min:0'];
            $rules["$prefix.qty_foam"] = $trial ? ['nullable', 'numeric'] : ['nullable'];
            $rules["$prefix.qty_foam_alt"] = ['nullable', 'numeric', 'min:0.01'];
            $rules["$prefix.width"] = $trial ? ['nullable', 'numeric'] : ['nullable'];
            $rules["$prefix.thickness"] = $trial ? ['nullable', 'numeric'] : ['nullable'];
            $rules["$prefix.scrim"] = ['nullable', 'string'];
            $rules["$prefix.scrim_code"] = ['nullable', 'string', 'max:255'];
            $rules["$prefix.scrim_width"] = $trial ? ['nullable', 'numeric'] : ['nullable'];
            $rules["$prefix.wip_ft"] = $trial ? ['nullable', 'numeric'] : ['nullable'];
            $rules["$prefix.keterangan"] = ['nullable', 'string'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return self::messagesFor();
    }

    public static function messagesFor(array $items = []): array
    {
        $messages = [
            'schedule_date.required' => 'Tanggal Jadwal wajib diisi.',
            'schedule_date.date' => 'Tanggal Jadwal tidak valid.',
            'shift.required' => 'Shift wajib dipilih.',
            'shift.in' => 'Shift harus Shift 1 atau Shift 2.',
            'items.required' => 'Tambahkan minimal satu baris WIP.',
            'items.array' => 'Format daftar baris WIP tidak valid.',
            'items.min' => 'Tambahkan minimal satu baris WIP.',
            'items.*.array' => 'Setiap baris WIP harus berupa data yang valid.',
        ];

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $line = $index + 1;
            $prefix = "items.$index";
            $messages["$prefix.wip_type.required"] = "Baris $line: Tipe wajib dipilih.";
            $messages["$prefix.wip_type.in"] = "Baris $line: Tipe harus REGULAR atau TRIAL.";
            $messages["$prefix.wip_code.required"] = "Baris $line: WIP Code wajib diisi.";
            $messages["$prefix.wip_code.string"] = "Baris $line: WIP Code harus berupa teks.";
            $messages["$prefix.foam_code.required"] = "Baris $line: Foam Code wajib diisi untuk TRIAL.";
            $messages["$prefix.foam_code.string"] = "Baris $line: Foam Code harus berupa teks.";
            $messages["$prefix.foam_code.max"] = "Baris $line: Foam Code terlalu panjang.";
            $messages["$prefix.foam_alt.string"] = "Baris $line: Foam Alt harus berupa teks.";
            $messages["$prefix.foam_alt.max"] = "Baris $line: Foam Alt maksimal 255 karakter.";
            $messages["$prefix.foam_alt.different"] = "Baris $line: Foam Alt tidak boleh sama dengan Foam Code.";
            $messages["$prefix.type_foam.required"] = "Baris $line: Type Foam wajib diisi untuk TRIAL.";
            $messages["$prefix.type_foam.string"] = "Baris $line: Type Foam harus berupa teks.";
            $messages["$prefix.type_foam.max"] = "Baris $line: Type Foam terlalu panjang.";
            $messages["$prefix.roll.integer"] = "Baris $line: Roll harus berupa bilangan bulat.";
            $messages["$prefix.roll_alt.integer"] = "Baris $line: Roll Alt harus berupa bilangan bulat.";
            $messages["$prefix.roll_alt.min"] = "Baris $line: Roll Alt minimal 0.";
            $messages["$prefix.qty_foam_alt.numeric"] = "Baris $line: Qty Foam Alt harus berupa angka.";
            $messages["$prefix.qty_foam_alt.min"] = "Baris $line: Qty Foam Alt minimal 0,01 m.";
            $messages["$prefix.meter.numeric"] = "Baris $line: Meter harus berupa angka.";
            $messages["$prefix.meter.required"] = "Baris $line: Meter wajib diisi untuk TRIAL.";
            $messages["$prefix.meter.min"] = "Baris $line: Meter minimal 0,01 untuk TRIAL.";
            $messages["$prefix.actual.numeric"] = "Baris $line: Aktual harus berupa angka.";
            $messages["$prefix.qty_foam.numeric"] = "Baris $line: Qty Foam harus berupa angka.";
            $messages["$prefix.width.numeric"] = "Baris $line: Width harus berupa angka.";
            $messages["$prefix.thickness.numeric"] = "Baris $line: Thickness harus berupa angka.";
            $messages["$prefix.scrim_width.numeric"] = "Baris $line: Scrim Width harus berupa angka.";
            $messages["$prefix.wip_ft.numeric"] = "Baris $line: FT harus berupa angka.";
            $messages["$prefix.scrim.string"] = "Baris $line: Scrim harus berupa teks.";
            $messages["$prefix.scrim_code.string"] = "Baris $line: Scrim Code harus berupa teks.";
            $messages["$prefix.scrim_code.max"] = "Baris $line: Scrim Code maksimal 255 karakter.";
            $messages["$prefix.keterangan.string"] = "Baris $line: Keterangan harus berupa teks.";
        }

        return $messages;
    }
}
