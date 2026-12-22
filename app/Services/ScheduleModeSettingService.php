<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ScheduleModeSettingService
{
    private const KEY = 'sch_prod_shift_mode';

    public function getMode(): string
    {
        if (Schema::hasTable('app_settings')) {
            $mode = DB::table('app_settings')->where('key', self::KEY)->value('value');
            if (in_array($mode, ['one-shift', 'two-shift'], true)) {
                return $mode;
            }
        }

        $mode = config('sch_prod.mode', 'one-shift');

        return in_array($mode, ['one-shift', 'two-shift'], true) ? $mode : 'one-shift';
    }

    public function setMode(string $mode): void
    {
        if (! in_array($mode, ['one-shift', 'two-shift'], true)) {
            throw new \InvalidArgumentException('Mode schedule tidak valid.');
        }

        if (! Schema::hasTable('app_settings')) {
            throw new \LogicException('Tabel pengaturan aplikasi belum tersedia.');
        }

        DB::table('app_settings')->updateOrInsert(
            ['key' => self::KEY],
            ['value' => $mode, 'updated_at' => now()],
        );
    }
}
