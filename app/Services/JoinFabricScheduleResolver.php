<?php

namespace App\Services;

use App\Models\SchProdHeader;
use Illuminate\Validation\ValidationException;

class JoinFabricScheduleResolver
{
    public function resolve(string $scheduleCode): SchProdHeader
    {
        $normalizedCode = mb_strtolower(trim($scheduleCode));
        $header = SchProdHeader::query()
            ->whereRaw('LOWER(TRIM(prod_id)) = ?', [$normalizedCode])
            ->first();

        if (! $header) {
            throw ValidationException::withMessages([
                'schedule_code' => 'QR Schedule Produksi tidak ditemukan.',
            ]);
        }

        $latest = $this->latestFor($header);

        if ($latest->isNot($header)) {
            throw ValidationException::withMessages([
                'schedule_code' => 'Ada revisi yang lebih baru, scan QR jadwal terbaru.',
            ]);
        }

        return $header;
    }

    public function assertLatestForUpdate(SchProdHeader $header): SchProdHeader
    {
        $lockedHeader = SchProdHeader::query()
            ->whereKey($header->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        $latest = $this->latestFor($lockedHeader);
        if ($latest->isNot($lockedHeader)) {
            throw ValidationException::withMessages([
                'schedule_code' => 'Ada revisi yang lebih baru, scan QR jadwal terbaru.',
            ]);
        }

        return $lockedHeader;
    }

    private function latestFor(SchProdHeader $header): SchProdHeader
    {
        return SchProdHeader::query()
            ->whereDate('schedule_date', $header->schedule_date->toDateString())
            ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim($header->shift))])
            ->orderByDesc('revisi')
            ->orderByDesc('id')
            ->firstOrFail();
    }
}
