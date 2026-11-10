<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SchWipScheduleUpdateRequest extends FormRequest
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
        $rules = SchWipScheduleStoreRequest::rulesFor($items);
        unset($rules['schedule_date'], $rules['shift']);
        $rules['items.*.id'] = ['nullable', 'integer', 'distinct'];

        return $rules;
    }

    public function messages(): array
    {
        return SchWipScheduleStoreRequest::messagesFor($this->input('items', [])) + [
            'items.*.id.integer' => 'Baris :position: ID WIP tidak valid.',
            'items.*.id.distinct' => 'Baris WIP yang sama tidak boleh dikirim lebih dari sekali.',
        ];
    }
}
