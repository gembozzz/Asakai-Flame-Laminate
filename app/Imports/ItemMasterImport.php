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
                    'scrim_width' => $this->clean($row['scrim_width'] ?? null),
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
            'scrim_width' => ['nullable', 'numeric', 'min:0'],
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
