<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DefectType extends Model
{
    protected $fillable = [
        'name',
        'sort_order',
        'is_active',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function joinWipEntryDefects(): HasMany
    {
        return $this->hasMany(JoinWipEntryDefect::class);
    }
}
