<?php

namespace App\Imports;

use App\Models\ItemMaster;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class ItemMasterImport implements SkipsEmptyRows, ToCollection, WithHeadingRow, WithValidation
{
    /**
     * Jumlah baris yang berhasil diproses.
     */
    public int $count = 0;

    public function collection(Collection $rows): void
    {
        foreach ($rows as $row) {
            // updateOrCreate: kalau id_barang sudah ada, datanya diperbarui (tidak dobel)
            ItemMaster::updateOrCreate(
                ['id_barang' => (string) $row['id_barang']],
                [
                    'customer' => (string) $row['customer'],
                    'model' => $this->clean($row['model'] ?? null),
                    'fabric' => $this->clean($row['fabric'] ?? null),
                    'color' => $this->clean($row['color'] ?? null),
                    'foam' => $this->clean($row['foam'] ?? null),
                    'ft' => $this->clean($row['ft'] ?? null),
                    'backing' => $this->clean($row['backing'] ?? null),
                    'wip_code' => $this->clean($row['wip_code'] ?? null),
                    'foam_code' => $this->clean($row['foam_code'] ?? null),
                    'foam_alt' => $this->clean($row['foam_alt'] ?? null),
                    'foam_width' => $this->clean($row['foam_width'] ?? null),
                    'scrim_code' => $this->clean($row['scrim_code'] ?? null),
                    'scrim_width' => $this->clean($row['scrim_width'] ?? null),
                    'id_setting' => $this->clean($row['id_settings'] ?? $row['id_setting'] ?? null),
                    'qty_roll' => $this->clean($row['qtyroll_mtr'] ?? $row['qty_roll_mtr'] ?? $row['qty_roll'] ?? null),
                    'speed' => $this->clean($row['speed'] ?? null),
                ]
            );

            $this->count++;
        }
    }

    /**
     * Aturan validasi per baris (samakan dengan validasi di controller kamu).
     */
    public function rules(): array
    {
        return [
            'id_barang' => ['required'],
            'customer' => ['required'],
            'model' => ['nullable', 'string', 'max:255'],
            'foam_code' => ['nullable', 'string', 'max:255'],
            'foam_alt' => ['nullable', 'string', 'max:255', 'different:foam_code'],
            'foam_width' => ['nullable', 'numeric', 'min:0'],
            'scrim_code' => ['nullable', 'string', 'max:255'],
            'scrim_width' => ['nullable', 'numeric', 'min:0'],
            'id_settings' => ['nullable', function ($attribute, $value, $fail): void {
                if (strlen((string) $value) > 255) {
                    $fail('The id settings field must not be greater than 255 characters.');
                }
            }],
            'id_setting' => ['nullable', function ($attribute, $value, $fail): void {
                if (strlen((string) $value) > 255) {
                    $fail('The id setting field must not be greater than 255 characters.');
                }
            }],
            'qtyroll_mtr' => ['nullable', 'numeric', 'gt:0'],
            'qty_roll_mtr' => ['nullable', 'numeric', 'gt:0'],
            'qty_roll' => ['nullable', 'numeric', 'gt:0'],
            'speed' => ['nullable', 'numeric', 'gt:0'],
        ];
    }

    public function customValidationMessages()
    {
        return [
            'id_barang.required' => 'Kolom ID Barang wajib diisi.',
            'customer.required' => 'Kolom customer wajib diisi.',
        ];
    }

    /**
     * Ubah sel kosong jadi null dan angka jadi string.
     */
    private function clean($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        return (string) $value;
    }
}
