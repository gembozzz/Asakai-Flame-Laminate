<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JoinWipEntry extends Model
{
    protected $fillable = [
        'sch_join_wip_id',
        'product_uid',
        'product_snapshot',
        'wip_code',
        'substitute_reason',
        'actual_meter',
        'good_meter',
        'dofu_meter',
        'stock_shortage',
        'note',
        'created_by',
        'defects_updated_by',
        'defects_updated_at',
        'canceled_at',
        'canceled_by',
    ];

    protected function casts(): array
    {
        return [
            'actual_meter' => 'decimal:2',
            'good_meter' => 'decimal:2',
            'dofu_meter' => 'decimal:2',
            'stock_shortage' => 'decimal:2',
            'product_snapshot' => 'array',
            'defects_updated_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    public function scheduleRow(): BelongsTo
    {
        return $this->belongsTo(SchJoinWip::class, 'sch_join_wip_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function defectsUpdatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'defects_updated_by');
    }

    public function canceledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'canceled_by');
    }

    public function defects(): HasMany
    {
        return $this->hasMany(JoinWipEntryDefect::class);
    }

    public function rolls(): HasMany
    {
        return $this->hasMany(JoinWipEntryRoll::class);
    }

    public function audits(): HasMany
    {
        return $this->hasMany(JoinWipEntryAudit::class);
    }

    public function latestEditAudit(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(JoinWipEntryAudit::class)->latestOfMany('id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WarehouseWipMovement::class, 'reference_id')
            ->where('reference_type', $this->getMorphClass());
    }


    public function isCanceled(): bool
    {
        return $this->canceled_at !== null;
    }
}
