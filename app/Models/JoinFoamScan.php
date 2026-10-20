<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JoinFoamScan extends Model
{
    protected $fillable = [
        'wip_schedule_item_id',
        'barcode_raw',
        'warehouse_foam_id',
        'warehouse_foam_movement_id',
        'foam_code_scan',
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
}
