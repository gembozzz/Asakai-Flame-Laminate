<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use App\Models\Concerns\NotifiesDashboard;


class Attendance extends Model
{
    use HasFactory, Notifiable, NotifiesDashboard;

    public string $dashboardChart = 'abs';

    protected $table = 'attendances';

    protected $fillable = [
        'employee_id',
        'attendance_date',
        'status',
        'notes',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }
}
