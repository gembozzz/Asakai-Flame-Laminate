<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JoinWipEntryRoll extends Model
{
    protected $fillable = [
        'join_wip_entry_id',
        'roll_no',
        'ok_meter',
        'dofu_meter',
    ];

    protected function casts(): array
    {
        return [
            'roll_no' => 'integer',
            'ok_meter' => 'decimal:2',
            'dofu_meter' => 'decimal:2',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JoinWipEntry::class, 'join_wip_entry_id');
    }

    public function defects(): HasMany
    {
        return $this->hasMany(JoinWipEntryDefect::class, 'entry_roll_id');
    }
}
