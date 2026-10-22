<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseWip extends Model
{
    public const STATUS_IN_STOCK = 'in_stock';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'wip_code',
        'sch_wip_id',
        'schwip_id',
        'wip_type',
        'roll_no',
        'qty',
        'qty_remaining',
        'lot_production',
        'location',
        'produced_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'roll_no' => 'integer',
            'qty' => 'decimal:2',
            'qty_remaining' => 'decimal:2',
            'produced_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WarehouseWip $wip): void {
            if ($wip->status !== self::STATUS_CANCELLED) {
                $wip->status = (float) $wip->qty_remaining > 0
                    ? self::STATUS_IN_STOCK
                    : self::STATUS_ISSUED;
            }
        });
    }

    public function setRemainingQuantity(string|int|float $quantity): void
    {
        $this->qty_remaining = number_format((float) $quantity, 2, '.', '');
    }

    public function cancel(): void
    {
        $this->setRemainingQuantity(0);
        $this->status = self::STATUS_CANCELLED;
    }

    public function scheduleItem(): BelongsTo
    {
        return $this->belongsTo(SchWip::class, 'sch_wip_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function sources(): HasMany
    {
        return $this->hasMany(WarehouseWipSource::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WarehouseWipMovement::class);
    }
}
