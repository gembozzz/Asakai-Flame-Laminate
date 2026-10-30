<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchProdSegment extends Model
{
    protected $fillable = [
        'sch_prod_id',
        'sch_prod_slice_id',
        'seq',
        'segment_type',
        'start_time',
        'finish_time',
        'meter',
        'roll',
        'preparation_minutes',
        'process_minutes',
        'duration_minutes',
    ];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'meter' => 'decimal:2',
            'roll' => 'integer',
            'preparation_minutes' => 'integer',
            'process_minutes' => 'integer',
            'duration_minutes' => 'integer',
        ];
    }

    public function productionRow(): BelongsTo
    {
        return $this->belongsTo(SchProd::class, 'sch_prod_id');
    }

    public function slice(): BelongsTo
    {
        return $this->belongsTo(SchProdSlice::class, 'sch_prod_slice_id');
    }
}
