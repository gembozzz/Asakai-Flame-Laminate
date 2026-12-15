<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class FabricReceiving extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'fabric_code',
        'fabric',
        'color',
        'receiving_no',
        'receiving_batch_id',
        'fabric_status',
        'item_id',
        'trial_id',
        'trial_customer',
        'trial_model',
        'trial_fabric_name',
        'trial_color',
        'trial_foam_type',
        'trial_ft',
        'trial_size_foam',
        'trial_scrim',
        'lot_production',
        'roll_no',
        'qty',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:2',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function warehouseFabric(): HasOne
    {
        return $this->hasOne(WarehouseFabric::class, 'fabric_receiving_id');
    }

    public function itemMaster(): BelongsTo
    {
        return $this->belongsTo(ItemMaster::class, 'item_id', 'id_barang');
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(FabricReceivingBatch::class, 'receiving_batch_id');
    }
}
