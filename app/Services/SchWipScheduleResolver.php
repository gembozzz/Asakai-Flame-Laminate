<?php

namespace App\Services;

use App\Models\SchWipHeader;
use Illuminate\Validation\ValidationException;

class SchWipScheduleResolver
{
    public function find(string $scheduleCode): SchWipHeader
    {
        $header = SchWipHeader::query()
            ->whereRaw('LOWER(TRIM(wip_id)) = ?', [mb_strtolower(trim($scheduleCode))])
            ->first();

        if (! $header) {
            throw ValidationException::withMessages([
                'schedule_code' => 'Schedule WIP tidak ditemukan.',
            ]);
        }

        return $header;
    }

    public function latestFor(SchWipHeader $header): SchWipHeader
    {
        $latest = $this->activeSchedules($header)
            ->orderByDesc('revisi')
            ->orderByDesc('created_at')
            ->orderByDesc('wip_id')
            ->first();

        if (! $latest) {
            throw ValidationException::withMessages([
                'schedule_code' => 'Schedule WIP tidak ditemukan.',
            ]);
        }

        return $latest;
    }

    public function assertLatestForUpdate(SchWipHeader $header): SchWipHeader
    {
        $lockedHeader = SchWipHeader::query()
            ->whereKey($header->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($this->latestFor($lockedHeader)->isNot($lockedHeader)) {
            throw ValidationException::withMessages([
                'schedule_stale' => 'Jadwal berubah; revisi terbaru perlu dimuat sebelum tindakan dilanjutkan.',
            ]);
        }

        return $lockedHeader;
    }

    private function activeSchedules(SchWipHeader $header)
    {
        return SchWipHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->whereRaw("LOWER(TRIM(COALESCE(shift, ''))) = ?", [
                mb_strtolower(trim((string) $header->shift)),
            ])
            ->whereNull('archived_at');
    }
}
