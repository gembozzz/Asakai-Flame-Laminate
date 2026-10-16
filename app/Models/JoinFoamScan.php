<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JoinFoamScan extends Model
{
    protected $fillable = [
        'wip_schedule_item_id',
        'barcode_raw',
        'foam_code_scan',
        'aktual',
        'lot_produksi',
        'scanned_by',
        'scanned_at',
    ];

    protected function casts(): array
    {
        return [
            'aktual' => 'decimal:3',
            'scanned_at' => 'datetime',
        ];
    }

    public function wipScheduleItem(): BelongsTo
    {
        return $this->belongsTo(SchWip::class, 'wip_schedule_item_id');
    }

    public function scannedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanned_by');
    }
}
