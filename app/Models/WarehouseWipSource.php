<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseWipSource extends Model
{
    protected $fillable = [
        'warehouse_wip_id',
        'join_foam_scan_id',
        'join_foam_scan_id_snapshot',
    ];

    public function warehouseWip(): BelongsTo
    {
        return $this->belongsTo(WarehouseWip::class);
    }

    public function scan(): BelongsTo
    {
        return $this->belongsTo(JoinFoamScan::class, 'join_foam_scan_id');
    }
}
