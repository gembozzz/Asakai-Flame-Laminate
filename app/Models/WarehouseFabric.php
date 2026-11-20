<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarehouseFabric extends Model
{
    use SoftDeletes;

    public const STATUS_IN_STOCK = 'in_stock';

    public const STATUS_ISSUED = 'issued';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_AUTO_SCAN = 'auto_scan';

    protected $fillable = [
        'fabric_receiving_id',
        'fabric_code',
        'fabric',
        'color',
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
            'qty' => 'decimal:2',
            'qty_remaining' => 'decimal:2',
            'received_at' => 'datetime',
            'auto_created_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WarehouseFabric $fabric): void {
            $fabric->status = (float) $fabric->qty_remaining > 0
                ? self::STATUS_IN_STOCK
                : self::STATUS_ISSUED;
        });
    }

    public function setRemainingQuantity(string|int|float $quantity): void
    {
        $this->qty_remaining = number_format((float) $quantity, 2, '.', '');
    }

    public function fabricReceiving(): BelongsTo
    {
        return $this->belongsTo(FabricReceiving::class, 'fabric_receiving_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function autoCreatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auto_created_by');
    }

    public function autoReference(): BelongsTo
    {
        return $this->belongsTo(JoinFabricScan::class, 'auto_ref');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WarehouseFabricMovement::class);
    }
}
