<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JoinWipEntryDefect extends Model
{
    protected $fillable = [
        'join_wip_entry_id',
        'entry_roll_id',
        'defect_type_id',
        'defect_name_other',
        'needs_review',
        'meter',
    ];

    protected function casts(): array
    {
        return [
            'meter' => 'decimal:2',
            'needs_review' => 'boolean',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JoinWipEntry::class, 'join_wip_entry_id');
    }

    public function defectType(): BelongsTo
    {
        return $this->belongsTo(DefectType::class);
    }

    public function roll(): BelongsTo
    {
        return $this->belongsTo(JoinWipEntryRoll::class, 'entry_roll_id');
    }
}
