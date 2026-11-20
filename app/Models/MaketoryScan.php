<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaketoryScan extends Model
{
    protected $fillable = [
        'scan_date',
        'fabric_id',
        'lot',
        'qty',
        'unit',
        'raw_code',
        'scanned_by',
        'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'scan_date' => 'date',
            'qty' => 'decimal:2',
            'scanned_at' => 'datetime',
        ];
    }

    public function scanner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }
}
