<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use App\Models\Concerns\NotifiesDashboard;

class WorkAccident extends Model
{
    use HasFactory, Notifiable, NotifiesDashboard;

    public string $dashboardChart = 'acc';

    protected $fillable = [
        'employee_id',
        'user_id',
        'date_of_accident',
        'types_of_accident',
        'location_of_accident',
        'chronology',
        'type_of_injury',
        'treatment',
        'status',
        'accident_photo',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
