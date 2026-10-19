<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class WarehouseFoamMovement extends Model
{
    public const TYPE_IN = 'in';

    public const TYPE_OUT = 'out';

    public const TYPE_REVERSE = 'reverse';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const REFERENCE_MOVEMENT = 'warehouse_foam_movement';

    public $timestamps = false;

    protected $fillable = [
        'warehouse_foam_id',
        'type',
        'qty',
        'qty_before',
        'qty_after',
        'reference_type',
        'reference_id',
        'note',
        'user_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
            'qty_before' => 'decimal:2',
            'qty_after' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Warehouse foam movements are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Warehouse foam movements are immutable.');
        });
    }

    public function warehouseFoam(): BelongsTo
    {
        return $this->belongsTo(WarehouseFoam::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
