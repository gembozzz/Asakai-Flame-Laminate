<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SchWip extends Model
{
    public const TYPE_REGULAR = 'REGULAR';

    public const TYPE_TRIAL = 'TRIAL';

    protected $fillable = [
        'schwip_id',
        'wip_type',
        'start',
        'finish',
        'no_setting',
        'wip_code',
        'roll',
        'roll_alt',
        'meter',
        'actual',
        'keterangan',
        'foam_code',
        'foam_alt',
        'qty_foam_alt',
        'type_foam',
        'qty_foam',
        'width',
        'thickness',
        'scrim',
        'scrim_code',
        'scrim_width',
        'wip_ft',
    ];

    protected function casts(): array
    {
        return [
            'start' => 'datetime',
            'finish' => 'datetime',
            'roll' => 'integer',
            'roll_alt' => 'integer',
            'actual_roll' => 'integer',
            'actual_roll_alt' => 'integer',
            'meter' => 'decimal:3',
            'actual' => 'decimal:3',
            'actual_meter' => 'decimal:3',
        ];
    }

    public function getStatusAttribute(): string
    {
        if ($this->isTrial()) {
            $actual = (float) $this->actual_meter;
            $target = (float) $this->meter;

            if ($target > 0 && $actual >= $target) {
                return 'Selesai';
            }

            if ($actual > 0) {
                return 'Sedang jalan';
            }
        } else {
            $targetRoll = (int) $this->roll;
            $actualRoll = (int) $this->actual_roll;

            if ($targetRoll > 0 && $actualRoll >= $targetRoll) {
                return 'Selesai';
            }

            if ($actualRoll > 0) {
                return 'Sedang jalan';
            }
        }

        if ($this->start) {
            return 'Sedang jalan';
        }

        if ($this->isTrial() && $this->finish) {
            return 'Selesai';
        }

        return 'Belum jalan';
    }

    public function getMeterDisplayAttribute(): string
    {
        return $this->formatDecimal($this->meter);
    }

    public function getActualDisplayAttribute(): string
    {
        return $this->formatDecimal($this->actual);
    }

    public function getActualMeterDisplayAttribute(): string
    {
        return $this->formatDecimal($this->actual_meter);
    }

    private function formatDecimal(mixed $value): string
    {
        $formatted = rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');

        return $formatted === '' ? '0' : $formatted;
    }

    public function header(): BelongsTo
    {
        return $this->belongsTo(SchWipHeader::class, 'schwip_id', 'wip_id');
    }

    public function scans(): HasMany
    {
        return $this->hasMany(JoinFoamScan::class, 'wip_schedule_item_id');
    }

    public function warehouseWips(): HasMany
    {
        return $this->hasMany(WarehouseWip::class, 'sch_wip_id');
    }

    public function trialUsages(): HasMany
    {
        return $this->hasMany(JoinFoamTrialUsage::class, 'wip_schedule_item_id');
    }

    public function isTrial(): bool
    {
        return $this->wip_type === self::TYPE_TRIAL;
    }
}
