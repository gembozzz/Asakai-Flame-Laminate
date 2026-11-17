<?php

namespace App\Models;

use App\Support\JoinFabricScanType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JoinFabricScan extends Model
{
    public const TYPE_REGULAR = JoinFabricScanType::REGULAR;

    public const TYPE_REPAIR = JoinFabricScanType::REPAIR;

    public const TYPE_MANUAL = JoinFabricScanType::MANUAL;

    protected $fillable = [
        'sch_prod_id',
        'scan_type',
        'repair_of_scan_id',
        'repair_header_id',
        'product_uid',
        'product_snapshot',
        'slot_no',
        'id_barang',
        'lot_fabric',
        'qty_fabric',
        'notes',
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

    public function repairSource(): BelongsTo
    {
        return $this->belongsTo(self::class, 'repair_of_scan_id');
    }

    public function repairs(): HasMany
    {
        return $this->hasMany(self::class, 'repair_of_scan_id');
    }

    public function repairHeader(): BelongsTo
    {
        return $this->belongsTo(SchProdHeader::class, 'repair_header_id');
    }

    public function finishGood(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(WarehouseFinishGood::class, 'join_fabric_id');
    }
}
