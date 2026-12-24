<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use JsonException;
use RuntimeException;

class CalibrationReportSettings
{
    /**
     * @return array<string, mixed>
     */
    public function get(): array
    {
        $settings = config('calibration_report');
        $stored = DB::table('app_settings')->where('key', 'calibration_report')->value('value');
        if ($stored === null) {
            return $settings;
        }

        try {
            $overrides = json_decode($stored, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Pengaturan calibration_report di app_settings bukan JSON yang valid.', 0, $exception);
        }
        if (! is_array($overrides)) {
            throw new RuntimeException('Pengaturan calibration_report harus berupa objek JSON.');
        }

        return array_replace_recursive($settings, $overrides);
    }
}
