<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchJoinWip extends Model
{
    protected $fillable = [
        'sch_prod_id',
        'tanggal',
        'no_urut',
        'wip_code',
        'foam_code',
        'foam_alt',
        'type_foam',
        'width',
        'thickness',
        'scrim',
        'scrim_code',
        'scrim_width',
        'wip_ft',
        'meter',
        'roll',
        'actual_meter',
        'actual_roll',
        'start_time',
        'finish_time',
        'shift',
        'keterangan',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'no_urut' => 'integer',
            'meter' => 'float',
            'roll' => 'integer',
            'actual_meter' => 'float',
            'actual_roll' => 'integer',
        ];
    }

    public function productionRow(): BelongsTo
    {
        return $this->belongsTo(SchProd::class, 'sch_prod_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(JoinWipEntry::class, 'sch_join_wip_id');
    }

    public function hasCompleteSpecification(): bool
    {
        foreach ([
            'foam_code',
            'type_foam',
            'width',
            'thickness',
            'scrim',
            'scrim_code',
            'scrim_width',
            'wip_ft',
        ] as $field) {
            if (trim((string) $this->{$field}) === '') {
                return false;
            }
        }

        return true;
    }

    public function scheduleStatus(): string
    {
        $meter = (float) $this->meter;
        $actual = (float) $this->actual_meter;

        if ($meter > 0 && $actual >= $meter) {
            return 'Selesai';
        }
        if ($actual > 0) {
            return rtrim(rtrim(number_format($actual, 2, '.', ''), '0'), '.').' m';
        }

        return 'Belum jalan';
    }
}
