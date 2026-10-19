<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseFoam extends Model
{
    public const STATUS_IN_STOCK = 'in_stock';

    public const STATUS_ISSUED = 'issued';

    protected $fillable = [
        'foam_receiving_id',
        'foam_code',
        'lot_looper',
        'lot_foaming',
        'type_foam',
        'size_foam',
        'qty',
        'location',
        'status',
        'received_at',
        'issued_at',
        'issued_by',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:3',
            'received_at' => 'datetime',
            'issued_at' => 'datetime',
        ];
    }

    public function foamReceiving(): BelongsTo
    {
        return $this->belongsTo(FoamReceiving::class, 'foam_receiving_id');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
