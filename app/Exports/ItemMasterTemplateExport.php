<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;

class ItemMasterTemplateExport implements FromArray
{
    public function array(): array
    {
        return [[
            'id_barang',
            'customer',
            'model',
            'fabric_code',
            'fabric',
            'color',
            'foam',
            'ft',
            'backing',
            'wip_code',
            'foam_code',
            'foam_alt',
            'foam_width',
            'scrim_code',
            'scrim_width',
            'Id Settings',
            'Qty/Roll (mtr)',
            'Speed (m/menit)',
        ]];
    }
}
