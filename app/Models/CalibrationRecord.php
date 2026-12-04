<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CalibrationRecord extends Model
{
    protected $fillable = [
        'instrument_id',
        'plan_id',
        'calibrated_at',
        'result',
        'performed_by',
        'vendor',
        'certificate_no',
        'certificate_path',
        'certificate_name',
        'certificate_legacy',
        'valid_until',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'calibrated_at' => 'date',
            'valid_until' => 'date',
            'certificate_legacy' => 'boolean',
        ];
    }

    public function instrument(): BelongsTo
    {
        return $this->belongsTo(CalibrationInstrument::class, 'instrument_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(CalibrationPlan::class, 'plan_id');
    }
}
