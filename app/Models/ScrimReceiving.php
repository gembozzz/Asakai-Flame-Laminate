<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ScrimReceiving extends Model
{
    protected $fillable = [
        'receiving_no',
        'receiving_batch_id',
        'scrim_code',
        'scrim_type',
        'scrim_width',
        'lot_production',
        'roll_no',
        'qty',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'scrim_width' => 'float',
            'qty' => 'float',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receivingBatch(): BelongsTo
    {
        return $this->belongsTo(ScrimReceivingBatch::class, 'receiving_batch_id');
    }

    public function warehouseScrim(): HasOne
    {
        return $this->hasOne(WarehouseScrim::class, 'scrim_receiving_id');
    }
}
