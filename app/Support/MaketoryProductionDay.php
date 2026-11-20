<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final class MaketoryProductionDay
{
    public function today(): CarbonImmutable
    {
        $timezone = (string) config('maketory.timezone', 'Asia/Jakarta');
        $now = CarbonImmutable::now($timezone);
        $cutoff = (string) config('maketory.production_day_cutoff', '00:00:00');

        if ($now->format('H:i:s') < $cutoff) {
            $now = $now->subDay();
        }

        return $now->startOfDay();
    }
}
