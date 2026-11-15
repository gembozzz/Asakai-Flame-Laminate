<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TricotTemplate extends Model
{
    protected $fillable = [
        'match_type',
        'match_value',
        'template',
    ];
}
