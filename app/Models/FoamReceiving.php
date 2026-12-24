<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoamReceiving extends Model
{
    protected $table = 'foam_receiving';

    protected $fillable = [
        'receiving_no',
        'receiving_batch_id',
        'barcode_raw',
        'foam_code',
        'lot_looper',
        'type_foam',
        'roll',
        'qty_foam',
        'size_foam',
        'lot_foaming',
        'receiving_date',
        'received_by',
        'received_at',
    ];

    protected function casts(): array
    {
        return [
            'roll' => 'integer',
            'qty_foam' => 'decimal:3',
            'receiving_date' => 'date',
            'received_at' => 'datetime',
        ];
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function receivingBatch(): BelongsTo
    {
        return $this->belongsTo(FoamReceivingBatch::class, 'receiving_batch_id');
    }
}
