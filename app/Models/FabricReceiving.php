<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class FabricReceiving extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'fabric_code',
        'fabric',
        'color',
        'lot_production',
        'roll_no',
        'qty',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function warehouseFabric(): HasOne
    {
        return $this->hasOne(WarehouseFabric::class, 'fabric_receiving_id');
    }
}
