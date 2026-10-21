<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class JoinFoamTrialUsage extends Model
{
    protected $fillable = [
        'wip_schedule_item_id',
        'meter',
        'scrim_code_used',
        'scrim_shortage',
        'warehouse_foam_id',
        'warehouse_foam_movement_id',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'meter' => 'decimal:2',
            'scrim_shortage' => 'decimal:2',
        ];
    }

    public function wipScheduleItem(): BelongsTo
    {
        return $this->belongsTo(SchWip::class, 'wip_schedule_item_id');
    }

    public function warehouseFoam(): BelongsTo
    {
        return $this->belongsTo(WarehouseFoam::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(WarehouseFoamMovement::class, 'warehouse_foam_movement_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scrimMovements(): MorphMany
    {
        return $this->morphMany(WarehouseScrimMovement::class, 'reference')
            ->where('type', WarehouseScrimMovement::TYPE_OUT)
            ->with('warehouseScrim')
            ->orderBy('id');
    }
}
