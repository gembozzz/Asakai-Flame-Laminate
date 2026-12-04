<?php

namespace App\Console\Commands;

use App\Services\CalibrationScheduleService;
use Illuminate\Console\Command;

class GenerateCalibrationPlans extends Command
{
    protected $signature = 'calibration:generate-plans {year?}';

    protected $description = 'Buat plan internal untuk alat yang aktif.';

    public function handle(CalibrationScheduleService $schedules): int
    {
        $year = (int) ($this->argument('year') ?: now()->year);
        if ($year < 2020 || $year > 2100) {
            $this->error('Tahun harus berada di antara 2020 dan 2100.');

            return self::FAILURE;
        }

        $created = $schedules->generatePlansForYear($year);
        $this->info("{$created} plan baru dibuat untuk tahun {$year}.");

        return self::SUCCESS;
    }
}
