<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JoinFabricTrialQrLog extends Model
{
    protected $fillable = [
        'schedule_identity',
        'payload_hash',
        'sch_prod_header_id',
        'product_uid',
        'qr_lot',
        'qr_qty',
        'user_id',
    ];
}
