<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FinishGoodMovement extends Model
{
    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_SHIPMENT = 'shipment';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public const TYPE_QUALITY_CHANGE = 'quality_change';

    public const TYPE_VOID = 'void';

    public $timestamps = false;

    protected $fillable = [
        'finish_good_id',
        'type',
        'qty',
        'qty_before',
        'qty_after',
        'reference_no',
        'customer',
        'user_id',
        'notes',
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
        static::updating(static function (): never {
            throw new LogicException('Finish Good movements are immutable.');
        });

        static::deleting(static function (): never {
            throw new LogicException('Finish Good movements are immutable.');
        });
    }

    public function finishGood(): BelongsTo
    {
        return $this->belongsTo(WarehouseFinishGood::class, 'finish_good_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
