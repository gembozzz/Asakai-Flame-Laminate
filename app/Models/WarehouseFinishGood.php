<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class WarehouseFinishGood extends Model
{
    use SoftDeletes;

    public const QUALITY_OK = 'ok';

    public const QUALITY_HOLD = 'hold';

    public const QUALITY_REPAIR = 'repair';

    public const QUALITY_NG = 'ng';

    protected $fillable = [
        'fg_code',
        'join_fabric_id',
        'sch_prod_id',
        'prod_id',
        'no_id',
        'no_setting',
        'product_uid',
        'wip_code',
        'customer',
        'fabric',
        'color',
        'ft',
        'foam_code',
        'size_foam',
        'tricot',
        'lot_fabric',
        'lot_foaming',
        'source_type',
        'production_date',
        'shift',
        'produced_by',
        'qty_initial',
        'qty_remaining',
        'quality_status',
        'location',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'production_date' => 'date',
            'qty_initial' => 'decimal:2',
            'qty_remaining' => 'decimal:2',
        ];
    }

    public function joinFabricScan(): BelongsTo
    {
        return $this->belongsTo(JoinFabricScan::class, 'join_fabric_id');
    }


    public function scheduleProduct(): BelongsTo
    {
        return $this->belongsTo(SchProd::class, 'sch_prod_id');
    }

    public function producedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'produced_by');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(FinishGoodMovement::class, 'finish_good_id');
    }

    public function stockStatus(): string
    {
        if ((float) $this->qty_remaining <= 0) {
            return 'habis';
        }

        return (float) $this->qty_remaining < (float) $this->qty_initial ? 'sebagian' : 'tersedia';
    }
}
