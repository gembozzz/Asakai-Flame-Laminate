<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JoinWipEntryAudit extends Model
{
    protected $fillable = [
        'join_wip_entry_id',
        'user_id',
        'request_id',
        'old_values',
        'new_values',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
        ];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JoinWipEntry::class, 'join_wip_entry_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
