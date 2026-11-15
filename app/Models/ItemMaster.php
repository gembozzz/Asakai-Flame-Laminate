<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class ItemMaster extends Model
{
    use HasFactory, Notifiable;

    protected $table = 'item_masters';

    protected $primaryKey = 'id_barang';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id_barang',
        'customer',
        'model',
        'fabric_code',
        'fabric',
        'color',
        'foam',
        'ft',
        'backing',
        'tricot_label',
        'wip_code',
        'foam_code',
        'foam_alt',
        'foam_width',
        'scrim_code',
        'scrim_width',
        'id_setting',
        'qty_roll',
        'speed',
    ];

    protected function casts(): array
    {
        return [
            'foam_width' => 'double',
            'qty_roll' => 'double',
            'speed' => 'double',
        ];
    }

    public function internalRejects()
    {
        return $this->hasMany(
            InternalReject::class,
            'id_barang',
            'id_barang'
        );
    }

    public function outflowDefects()
    {
        return $this->hasMany(
            OutflowDefect::class,
            'id_barang',
            'id_barang'
        );
    }
}
