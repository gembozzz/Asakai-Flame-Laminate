<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchProd extends Model
{
    protected $fillable = [
        'schprod_id',
        'product_uid',
        'source_product_uid',
        'continuation_index',
        'carryover_source_prod_id',
        'carryover_source_product_uid',
        'carryover_source_planned_roll',
        'carryover_source_actual_roll',
        'carryover_source_planned_meter',
        'carryover_source_actual_meter',
        'carryover_meter_estimated',
        'no_urut',
        'row_type',
        'break_label',
        'start_time',
        'finish_time',
        'time_status',
        'production_type',
        'id_barang',
        'no_setting',
        'customer',
        'model',
        'fabric_code',
        'fabric',
        'color',
        'ft',
        'foam',
        'size_foam',
        'tricot',
        'wip_code',
        'foam_code',
        'foam_alt',
        'scrim_code',
        'qty_roll',
        'speed',
        'preparation_menit',
        'duration_minutes',
        'meter',
        'roll',
        'actual_meter',
        'actual_roll',
        'fabric_actual_roll',
        'fabric_actual_meter',
        'remark',
        'created_by',
        'is_urgent',
        'is_pending_urgent',
        'urgent_note',
        'urgent_created_by',
        'urgent_created_at',
    ];

    protected function casts(): array
    {
        return [
            'no_urut' => 'integer',
            'continuation_index' => 'integer',
            'carryover_source_planned_roll' => 'integer',
            'carryover_source_actual_roll' => 'integer',
            'carryover_source_planned_meter' => 'float',
            'carryover_source_actual_meter' => 'float',
            'carryover_meter_estimated' => 'boolean',
            'qty_roll' => 'float',
            'speed' => 'float',
            'preparation_menit' => 'integer',
            'duration_minutes' => 'integer',
            'meter' => 'float',
            'roll' => 'integer',
            'actual_meter' => 'float',
            'actual_roll' => 'integer',
            'fabric_actual_roll' => 'integer',
            'fabric_actual_meter' => 'float',
            'is_urgent' => 'boolean',
            'is_pending_urgent' => 'boolean',
            'urgent_created_at' => 'datetime',
        ];
    }

    public function header(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(SchProdHeader::class, 'schprod_id', 'prod_id');
    }

    public function joinWip(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SchJoinWip::class, 'sch_prod_id');
    }

    public function joinFabricScans(): HasMany
    {
        return $this->hasMany(JoinFabricScan::class, 'sch_prod_id');
    }

    public function urgentCreator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'urgent_created_by');
    }

    public function segments(): HasMany
    {
        return $this->hasMany(SchProdSegment::class, 'sch_prod_id')->orderBy('seq');
    }

    public function slices(): HasMany
    {
        return $this->hasMany(SchProdSlice::class, 'sch_prod_id')->orderBy('slice_order');
    }

    public function scopeProducts(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where('row_type', 'product')->orWhereNull('row_type');
        });
    }

}
