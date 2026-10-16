<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchWipHeader extends Model
{
    protected $primaryKey = 'wip_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'schedule_date',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $header): void {
            if (! $header->wip_id && $header->schedule_date) {
                $header->wip_id = 'wip-'.$header->schedule_date->format('ymd');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SchWip::class, 'schwip_id', 'wip_id');
    }
}
