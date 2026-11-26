<?php

namespace App\Models;

use App\Support\SchProdSliceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchProdSlice extends Model
{
    protected $fillable = [
        'sch_prod_header_id',
        'sch_prod_id',
        'product_uid',
        'slice_order',
        'base_no_urut',
        'slot_start',
        'slot_end',
        'slice_type',
        'anchor_product_uid',
        'anchor_slot_no',
        'urgent_label_suffix',
        'meter',
        'roll',
        'preparation_minutes',
        'start_time',
        'finish_time',
        'time_status',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'slice_order' => 'integer',
            'base_no_urut' => 'integer',
            'slot_start' => 'integer',
            'slot_end' => 'integer',
            'anchor_slot_no' => 'integer',
            'meter' => 'decimal:2',
            'roll' => 'integer',
            'preparation_minutes' => 'integer',
        ];
    }

    public function header(): BelongsTo
    {
        return $this->belongsTo(SchProdHeader::class, 'sch_prod_header_id');
    }

    public function productionRow(): BelongsTo
    {
        return $this->belongsTo(SchProd::class, 'sch_prod_id');
    }

    public function segments(): HasMany
    {
        return $this->hasMany(SchProdSegment::class, 'sch_prod_slice_id')->orderBy('seq');
    }
}
