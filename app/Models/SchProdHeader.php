<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchProdHeader extends Model
{
    protected $fillable = [
        'prod_id',
        'schedule_date',
        'shift',
        'schedule_mode',
        'overtime_start',
        'overtime_end',
        'revisi',
        'schedule_version',
        'revision_reason',
        'created_by',
        'archived_at',
    ];

    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
            'revisi' => 'integer',
            'schedule_version' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SchProd::class, 'schprod_id', 'prod_id');
    }

    public function products(): HasMany
    {
        return $this->items()->products()->orderBy('no_urut');
    }

    public function slices(): HasMany
    {
        return $this->hasMany(SchProdSlice::class, 'sch_prod_header_id')->orderBy('slice_order');
    }

    public function urgentLogs(): HasMany
    {
        return $this->hasMany(JoinFabricUrgentLog::class, 'sch_prod_header_id')->orderByDesc('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
