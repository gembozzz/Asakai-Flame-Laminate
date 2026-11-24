<?php

namespace App\Models;

use App\Support\ScheduleShift;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchWipHeader extends Model
{
    protected $primaryKey = 'wip_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'schedule_date',
        'shift',
        'revisi',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $header): void {
            if (! $header->wip_id && $header->schedule_date) {
                $shiftIndex = array_search(trim((string) $header->shift), ScheduleShift::OPTIONS, true);
                if ($shiftIndex !== false) {
                    $header->wip_id = 'PWS'.($shiftIndex + 1).'-'.$header->schedule_date->format('ymd').'-R'.($header->revisi ?? 0);
                } else {
                    $header->wip_id = 'wip-'.$header->schedule_date->format('ymd');
                    if (trim((string) $header->shift) !== '') {
                        $shiftSlug = mb_strtolower(trim((string) $header->shift));
                        $shiftSlug = preg_replace('/[^a-z0-9]+/i', '-', $shiftSlug);
                        $header->wip_id .= '-'.$shiftSlug;
                    }
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'schedule_date' => 'date',
            'revisi' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(SchWip::class, 'schwip_id', 'wip_id');
    }
}
