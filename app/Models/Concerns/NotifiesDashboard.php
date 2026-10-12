<?php

namespace App\Models\Concerns;

use App\Events\DashboardUpdated;

trait NotifiesDashboard
{
    public static function bootNotifiesDashboard(): void
    {
        $notify = function ($model) {
            try {
                DashboardUpdated::dispatch($model->dashboardChart);
            } catch (\Throwable $e) {
                report($e); // input data tidak boleh gagal hanya karena Reverb mati
            }
        };

        static::saved($notify);
        static::deleted($notify);
    }
}
