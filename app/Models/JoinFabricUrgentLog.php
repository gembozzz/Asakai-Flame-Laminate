<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JoinFabricUrgentLog extends Model
{
    protected $fillable = [
        'sch_prod_header_id',
        'product_uid',
        'event_type',
        'anchor_product_uid',
        'anchor_slot_no',
        'previous_anchor_product_uid',
        'previous_anchor_slot_no',
        'roll_delta',
        'note',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'anchor_slot_no' => 'integer',
            'previous_anchor_slot_no' => 'integer',
            'roll_delta' => 'integer',
        ];
    }

    public function header(): BelongsTo
    {
        return $this->belongsTo(SchProdHeader::class, 'sch_prod_header_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
