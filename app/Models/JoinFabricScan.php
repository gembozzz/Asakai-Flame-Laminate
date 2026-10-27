<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JoinFabricScan extends Model
{
    protected $fillable = [
        'sch_prod_id',
        'product_uid',
        'product_snapshot',
        'slot_no',
        'id_barang',
        'lot_fabric',
        'qty_fabric',
        'scanned_at',
        'barcode',
        'warehouse_fabric_id',
        'user_id',
        'canceled_slot_no',
        'canceled_at',
        'canceled_by',
    ];

    protected function casts(): array
    {
        return [
            'slot_no' => 'integer',
            'canceled_slot_no' => 'integer',
            'qty_fabric' => 'decimal:2',
            'product_snapshot' => 'array',
            'scanned_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    public function scheduleProduct(): BelongsTo
    {
        return $this->belongsTo(SchProd::class, 'sch_prod_id');
    }

    public function warehouseFabric(): BelongsTo
    {
        return $this->belongsTo(WarehouseFabric::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function canceledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'canceled_by');
    }
}
