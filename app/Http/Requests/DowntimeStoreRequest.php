<?php

namespace App\Http\Requests;

use App\Models\Downtime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DowntimeStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];
        foreach (['faktor_4m1e', 'end_time', 'action_taken', 'loss_meter'] as $field) {
            if (is_string($this->input($field)) && trim($this->input($field)) === '') {
                $normalized[$field] = null;
            }
        }

        if (is_string($this->input('problem'))) {
            $normalized['problem'] = trim($this->input('problem'));
        }

        $this->merge($normalized);
    }

    public function rules(): array
    {
        $today = CarbonImmutable::today('Asia/Jakarta')->format('Y-m-d');

        return [
            'tanggal' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'machine' => ['required', Rule::in(Downtime::MACHINES)],
            'faktor_4m1e' => ['nullable', Rule::in(Downtime::FAKTOR_4M1E)],
            'problem' => ['required', 'string', 'min:5', 'max:1000'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'status' => ['required', Rule::in([Downtime::STATUS_PENDING, Downtime::STATUS_RESOLVED])],
            'action_taken' => ['nullable', 'string'],
            'loss_meter' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }

    public function messages(): array
    {
        return [
            'tanggal.required' => 'Tanggal wajib diisi.',
            'tanggal.date_format' => 'Tanggal harus menggunakan format tahun-bulan-tanggal (YYYY-MM-DD).',
            'tanggal.before_or_equal' => 'Tanggal tidak boleh lebih dari hari ini.',
            'machine.required' => 'Mesin wajib dipilih.',
            'machine.in' => 'Mesin yang dipilih tidak valid.',
            'faktor_4m1e.in' => 'Faktor 4M1E yang dipilih tidak valid.',
            'problem.required' => 'Problem wajib diisi.',
            'problem.min' => 'Problem minimal 5 karakter.',
            'problem.max' => 'Problem maksimal 1000 karakter.',
            'start_time.required' => 'Jam mulai wajib diisi.',
            'start_time.date_format' => 'Format jam mulai tidak valid.',
            'end_time.date_format' => 'Format jam selesai tidak valid.',
            'status.required' => 'Status wajib dipilih.',
            'status.in' => 'Status yang dipilih tidak valid.',
            'loss_meter.numeric' => 'Estimasi kehilangan produksi harus berupa angka.',
            'loss_meter.min' => 'Estimasi kehilangan produksi tidak boleh kurang dari 0.',
            'loss_meter.max' => 'Estimasi kehilangan produksi terlalu besar.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $endTime = $this->input('end_time');
            $status = $this->input('status');

            if ($status === Downtime::STATUS_RESOLVED && ! $endTime) {
                $validator->errors()->add('end_time', 'Jam selesai wajib diisi untuk downtime yang sudah selesai.');
            }

            if ($status === Downtime::STATUS_PENDING && $endTime) {
                $validator->errors()->add('end_time', 'Kosongkan jam selesai jika downtime masih berlangsung.');
            }

            $startTime = $this->input('start_time');
            if ($endTime && $startTime &&
                preg_match('/^\d{2}:\d{2}$/', $startTime) &&
                preg_match('/^\d{2}:\d{2}$/', $endTime)) {
                [$startHour, $startMinute] = array_map('intval', explode(':', $startTime));
                [$endHour, $endMinute] = array_map('intval', explode(':', $endTime));
                $start = ($startHour * 60) + $startMinute;
                $end = ($endHour * 60) + $endMinute;
                $duration = $end - $start;

                if ($duration < 0) {
                    $duration += 1440;
                }

                if ($duration === 0) {
                    $validator->errors()->add('end_time', 'Durasi downtime harus lebih dari 0 menit.');
                } elseif ($duration > 1440) {
                    $validator->errors()->add('end_time', 'Durasi downtime tidak boleh lebih dari 24 jam.');
                }
            }

        });
    }
}
