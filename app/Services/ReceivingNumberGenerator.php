<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class ReceivingNumberGenerator
{
    public function peekFoam(): string
    {
        return $this->peek('foam_receiving', 'FO');
    }

    public function peekScrim(): string
    {
        return $this->peek('scrim_receivings', 'SC');
    }

    public function nextFoam(): string
    {
        return $this->next('foam_receiving', 'foam_receiving_daily_counters', 'FO');
    }

    public function nextScrim(): string
    {
        return $this->next('scrim_receivings', 'scrim_receiving_daily_counters', 'SC');
    }

    private function peek(string $table, string $prefix): string
    {
        $now = now('Asia/Jakarta');
        $receivingPrefix = $prefix.'-'.$now->format('ymd');

        return $receivingPrefix.str_pad((string) $this->nextSequence($table, $receivingPrefix), 3, '0', STR_PAD_LEFT);
    }

    private function next(string $table, string $counterTable, string $prefix): string
    {
        $now = now('Asia/Jakarta');
        $date = $now->format('Y-m-d');
        DB::table($counterTable)->insertOrIgnore([
            'receiving_date' => $date,
            'last_number' => 0,
        ]);

        $counter = DB::table($counterTable)->where('receiving_date', $date)->lockForUpdate()->first();
        if ($counter === null) {
            throw new RuntimeException('Unable to allocate Receiving number.');
        }

        $receivingPrefix = $prefix.'-'.$now->format('ymd');
        $nextNumber = max((int) $counter->last_number, $this->nextSequence($table, $receivingPrefix) - 1) + 1;
        DB::table($counterTable)->where('receiving_date', $date)->update(['last_number' => $nextNumber]);

        return $receivingPrefix.str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }

    private function nextSequence(string $table, string $prefix): int
    {
        $lastNumber = DB::table($table)
            ->where('receiving_no', 'like', $prefix.'%')
            ->pluck('receiving_no')
            ->map(fn (mixed $number): int => (int) substr((string) $number, strlen($prefix)))
            ->max();

        return (int) $lastNumber + 1;
    }
}
