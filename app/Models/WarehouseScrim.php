<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseScrim extends Model
{
    public const STATUS_IN_STOCK = 'in_stock';

    public const STATUS_ISSUED = 'issued';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_AUTO_SCAN = 'auto_scan';

    protected $fillable = [
        'scrim_receiving_id',
        'scrim_code',
        'scrim_type',
        'scrim_width',
        'lot_production',
        'roll_no',
        'qty',
        'qty_remaining',
        'location',
        'received_at',
        'created_by',
        'source',
        'auto_created_at',
        'auto_created_by',
        'auto_ref',
        'auto_key',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'scrim_width' => 'decimal:2',
            'qty' => 'decimal:2',
            'qty_remaining' => 'decimal:2',
            'received_at' => 'datetime',
            'auto_created_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WarehouseScrim $scrim): void {
            $scrim->status = (float) $scrim->qty_remaining > 0
                ? self::STATUS_IN_STOCK
                : self::STATUS_ISSUED;
        });
    }

    public function setRemainingQuantity(string|int|float $quantity): void
    {
        $this->qty_remaining = number_format((float) $quantity, 2, '.', '');
    }

    public function scrimReceiving(): BelongsTo
    {
        return $this->belongsTo(ScrimReceiving::class, 'scrim_receiving_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WarehouseScrimMovement::class);
    }
}
