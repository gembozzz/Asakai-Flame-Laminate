<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use App\Models\Concerns\NotifiesDashboard;

class ProdAchiev extends Model
{
    use HasFactory, Notifiable, NotifiesDashboard;

    public string $dashboardChart = 'prod';

    protected $table = 'prod_achievs';

    protected $fillable = [
        'user_id',
        'prod_date',
        'prod_target',
        'prod_realization',
        'prod_variance',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    protected $casts = [
        'prod_date' => 'date',
    ];
}
