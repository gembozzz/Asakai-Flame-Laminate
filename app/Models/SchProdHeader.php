<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchProdHeader extends Model
{
    protected $fillable = [
        'prod_id',
        'schedule_date',
        'shift',
        'revisi',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
            'revisi' => 'integer',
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
}
