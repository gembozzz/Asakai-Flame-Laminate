<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WarehouseScrimMovement extends Model
{
    public const TYPE_IN = 'in';

    public const TYPE_OUT = 'out';

    public const TYPE_REVERSE = 'reverse';

    public const TYPE_ADJUSTMENT = 'adjustment';

    public $timestamps = false;

    protected $fillable = [
        'warehouse_scrim_id',
        'type',
        'qty',
        'qty_before',
        'qty_after',
        'reference_type',
        'reference_id',
        'reverses_movement_id',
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

    public function warehouseScrim(): BelongsTo
    {
        return $this->belongsTo(WarehouseScrim::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
