<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CalibrationInstrument extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'inst_no',
        'inst_no_new',
        'import_key',
        'name',
        'brand',
        'capacity',
        'department',
        'location',
        'calibration_type',
        'interval_months',
        'first_plan_month',
        'plan_day',
        'plan_start_year',
        'last_calibrated_at',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'last_calibrated_at' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function plans(): HasMany
    {
        return $this->hasMany(CalibrationPlan::class, 'instrument_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(CalibrationRecord::class, 'instrument_id');
    }
}
