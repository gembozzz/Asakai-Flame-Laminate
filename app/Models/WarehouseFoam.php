<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WarehouseFoam extends Model
{
    public const STATUS_IN_STOCK = 'in_stock';

    public const STATUS_ISSUED = 'issued';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_AUTO_SCAN = 'auto_scan';

    protected $fillable = [
        'foam_receiving_id',
        'foam_code',
        'lot_looper',
        'lot_foaming',
        'type_foam',
        'size_foam',
        'qty',
        'qty_remaining',
        'location',
        'received_at',
        'issued_at',
        'issued_by',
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
            'qty' => 'decimal:3',
            'qty_remaining' => 'decimal:2',
            'received_at' => 'datetime',
            'issued_at' => 'datetime',
            'auto_created_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WarehouseFoam $foam): void {
            $remaining = (float) ($foam->qty_remaining ?? 0);
            $foam->status = $remaining > 0
                ? self::STATUS_IN_STOCK
                : self::STATUS_ISSUED;
        });
    }

    public function setRemainingQuantity(string|int|float $quantity): void
    {
        $this->qty_remaining = number_format((float) $quantity, 2, '.', '');
    }

    public function getWidthFoamAttribute(): string
    {
        if (! is_string($this->size_foam) || trim($this->size_foam) === '') {
            return '-';
        }

        $dimensions = preg_split('/x/i', preg_replace('/\s+/', '', $this->size_foam));
        if (! is_array($dimensions) || count($dimensions) !== 3) {
            return '-';
        }

        foreach ($dimensions as $dimension) {
            if ($dimension === '' || ! is_numeric($dimension)) {
                return '-';
            }
        }

        return $dimensions[1];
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

    public function autoCreatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auto_created_by');
    }

    public function autoReference(): BelongsTo
    {
        return $this->belongsTo(JoinFoamScan::class, 'auto_ref');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WarehouseFoamMovement::class);
    }
}
