<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DefectPhoto extends Model
{
    protected $fillable = [
        'internal_reject_id',
        'outflow_defect_id',
        'path',
    ];

    public function internalReject()
    {
        return $this->belongsTo(InternalReject::class);
    }

    public function outflowDefect()
    {
        return $this->belongsTo(OutflowDefect::class);
    }
}
