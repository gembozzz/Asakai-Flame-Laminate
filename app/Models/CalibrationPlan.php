<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CalibrationPlan extends Model
{
    protected $fillable = ['instrument_id', 'plan_year', 'plan_month', 'plan_day'];

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(CalibrationInstrument::class, 'instrument_id');
    }

    public function record(): HasOne
    {
        return $this->hasOne(CalibrationRecord::class, 'plan_id');
    }
}
