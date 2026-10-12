<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class Employee extends Model
{
    use HasFactory, Notifiable;

    protected $table = 'employees';

    protected $fillable = [
        'nik',
        'employee_name',
        'departement',
        'employee_photo',
    ];

    public function attendances()
    {
        return $this->hasMany(Attendance::class, 'employee_id');
    }

    public function internalRejects()
    {
        return $this->hasMany(InternalReject::class, 'employee_id');
    }
}
