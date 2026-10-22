<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class JoinFoamScan extends Model
{
    protected $fillable = [
        'wip_schedule_item_id',
        'barcode_raw',
        'warehouse_foam_id',
        'warehouse_foam_movement_id',
        'warehouse_wip_id',
        'foam_code_scan',
        'scrim_code_used',
        'scrim_shortage',
        'is_alt',
        'aktual',
        'lot_looper',
        'lot_produksi',
        'scanned_by',
        'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'aktual' => 'decimal:3',
            'scrim_shortage' => 'decimal:2',
            'is_alt' => 'boolean',
            'scanned_at' => 'datetime',
        ];
    }

    public function wipScheduleItem(): BelongsTo
    {
        return $this->belongsTo(SchWip::class, 'wip_schedule_item_id');
    }

    public function scannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }

    public function warehouseFoam(): BelongsTo
    {
        return $this->belongsTo(WarehouseFoam::class);
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(WarehouseFoamMovement::class, 'warehouse_foam_movement_id');
    }

    public function warehouseWip(): BelongsTo
    {
        return $this->belongsTo(WarehouseWip::class);
    }

    public function scrimMovements(): MorphMany
    {
        return $this->morphMany(WarehouseScrimMovement::class, 'reference')
            ->where('type', WarehouseScrimMovement::TYPE_OUT)
            ->with('warehouseScrim')
            ->orderBy('id');
    }
}
