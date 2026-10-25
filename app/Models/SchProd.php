<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SchProd extends Model
{
    protected $fillable = [
        'schprod_id',
        'no_urut',
        'start_time',
        'finish_time',
        'time_status',
        'id_barang',
        'no_setting',
        'customer',
        'model',
        'fabric_code',
        'fabric',
        'color',
        'ft',
        'foam',
        'size_foam',
        'tricot',
        'wip_code',
        'foam_code',
        'foam_alt',
        'scrim_code',
        'qty_roll',
        'speed',
        'meter',
        'roll',
        'actual_meter',
        'actual_roll',
        'remark',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'no_urut' => 'integer',
            'qty_roll' => 'float',
            'speed' => 'float',
            'meter' => 'float',
            'roll' => 'integer',
            'actual_meter' => 'float',
            'actual_roll' => 'integer',
        ];
    }

    public function header(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SchProdHeader::class, 'schprod_id', 'prod_id');
    }

    public function joinWip(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SchJoinWip::class, 'sch_prod_id');
    }

}
