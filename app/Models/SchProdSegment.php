<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchProdSegment extends Model
{
    protected $fillable = [
        'sch_prod_id',
        'seq',
        'start_time',
        'finish_time',
        'meter',
        'roll',
    ];

    protected function casts(): array
    {
        return [
            'seq' => 'integer',
            'meter' => 'decimal:2',
            'roll' => 'integer',
        ];
    }

    public function productionRow(): BelongsTo
    {
        return $this->belongsTo(SchProd::class, 'sch_prod_id');
    }
}
