<?php

namespace App\Imports;

use App\Models\ItemMaster;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class ItemMasterSheetImport implements SkipsEmptyRows, ToCollection, WithCalculatedFormulas, WithHeadingRow, WithValidation
{
    public int $count;

    public function __construct(
        private readonly int $headingRow,
        int &$count,
    ) {
        $this->count = &$count;
    }

    public function headingRow(): int
    {
        return $this->headingRow;
    }

    public function isEmptyWhen(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && (! is_string($value) || trim($value) !== '')) {
                return false;
            }
        }

        return true;
    }

    public function prepareForValidation(array $row, int $index): array
    {
        foreach ([
            'foam_width',
            'scrim_width',
            'qtyroll_mtr',
            'qty_roll_mtr',
            'qty_roll',
            'speed',
            'speed_mmenit',
        ] as $column) {
            if (array_key_exists($column, $row)) {
                $row[$column] = $this->cleanOptionalNumber($row[$column]);
            }
        }

        return $row;
    }

    public function collection(Collection $rows): void
    {
        foreach ($rows as $row) {
            ItemMaster::updateOrCreate(
                ['id_barang' => (string) $row['id_barang']],
                [
                    'customer' => (string) $row['customer'],
                    'model' => $this->clean($row['model'] ?? null),
                    'fabric_code' => $this->cleanFabricCode($row['fabric_code'] ?? null),
                    'fabric' => $this->clean($row['fabric'] ?? null),
                    'color' => $this->clean($row['color'] ?? null),
                    'foam' => $this->clean($row['foam'] ?? null),
                    'ft' => $this->clean($row['ft'] ?? null),
                    'backing' => $this->clean($row['backing'] ?? null),
                    'wip_code' => $this->clean($row['wip_code'] ?? null),
                    'foam_code' => $this->clean($row['foam_code'] ?? null),
                    'foam_alt' => $this->clean($row['foam_alt'] ?? null),
                    'foam_width' => $this->cleanOptionalNumber($row['foam_width'] ?? null),
                    'scrim_code' => $this->clean($row['scrim_code'] ?? null),
                    'scrim_width' => $this->cleanOptionalNumber($row['scrim_width'] ?? null),
                    'id_setting' => $this->clean($row['id_settings'] ?? $row['id_setting'] ?? null),
                    'qty_roll' => $this->cleanOptionalNumber($row['qtyroll_mtr'] ?? $row['qty_roll_mtr'] ?? $row['qty_roll'] ?? null),
                    'speed' => $this->cleanOptionalNumber($row['speed_mmenit'] ?? $row['speed'] ?? null),
                ],
            );

            $this->count++;
        }
    }

    public function rules(): array
    {
        return [
            'id_barang' => ['required'],
            'customer' => ['required'],
            'model' => ['nullable', 'string', 'max:255'],
            'fabric_code' => ['nullable', 'string', 'max:255'],
            'foam_code' => ['nullable', 'string', 'max:255'],
            'foam_alt' => ['nullable', 'string', 'max:255', 'different:foam_code'],
            'foam_width' => ['nullable', 'numeric', 'min:0'],
            'scrim_code' => ['nullable', 'string', 'max:255'],
            'scrim_width' => ['nullable', 'numeric', 'min:0'],
            'id_settings' => ['nullable', function ($attribute, $value, $fail): void {
                if (strlen((string) $value) > 255) {
                    $fail('ID setting maksimal 255 karakter.');
                }
            }],
            'id_setting' => ['nullable', function ($attribute, $value, $fail): void {
                if (strlen((string) $value) > 255) {
                    $fail('ID setting maksimal 255 karakter.');
                }
            }],
            'qtyroll_mtr' => ['nullable', 'numeric', 'gt:0'],
            'qty_roll_mtr' => ['nullable', 'numeric', 'gt:0'],
            'qty_roll' => ['nullable', 'numeric', 'gt:0'],
            'speed' => ['nullable', 'numeric', 'gt:0'],
            'speed_mmenit' => ['nullable', 'numeric', 'gt:0'],
        ];
    }

    public function customValidationMessages(): array
    {
        return [
            'id_barang.required' => 'Kolom ID Barang wajib diisi.',
            'customer.required' => 'Kolom pelanggan wajib diisi.',
            'foam_alt.different' => 'Foam alternatif tidak boleh sama dengan kode foam.',
        ];
    }

    private function clean($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return (string) $value;
    }

    private function cleanFabricCode($value): ?string
    {
        $fabricCode = $this->clean($value);

        return $fabricCode === null ? null : (trim($fabricCode) ?: null);
    }

    private function cleanOptionalNumber($value): ?string
    {
        $number = $this->clean($value);

        return $number === '-' ? null : $number;
    }
}
