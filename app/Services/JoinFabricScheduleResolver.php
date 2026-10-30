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

        return $this->latestFor($header);
    }

    public function resolveByIdentity(string $scheduleDate, string $shift): SchProdHeader
    {
        $header = SchProdHeader::query()
            ->whereDate('schedule_date', $scheduleDate)
            ->whereRaw('LOWER(TRIM(shift)) = ?', [mb_strtolower(trim($shift))])
            ->orderByDesc('revisi')
            ->orderByDesc('id')
            ->first();

        if (! $header) {
            throw ValidationException::withMessages([
                'schedule_code' => 'Schedule Produksi untuk tanggal dan shift ini tidak ditemukan.',
            ]);
        }

        return $this->latestFor($header);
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
