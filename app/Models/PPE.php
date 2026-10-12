<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class PPE extends Model
{
    use HasFactory, Notifiable;

    protected $table = 'ppes';

    protected $fillable = [
        'ppe_name',
        'ppe_type',
        'ppe_description',
        'ppe_photo',
    ];
}
