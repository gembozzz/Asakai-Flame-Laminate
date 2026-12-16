<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class FabricReceivingNumberGenerator
{
    public function peek(): string
    {
        $now = now('Asia/Jakarta');
        $prefix = 'FA-'.$now->format('ymd');

        return $prefix.str_pad((string) $this->nextSequence($prefix), 3, '0', STR_PAD_LEFT);
    }

    public function next(): string
    {
        $now = now('Asia/Jakarta');
        $date = $now->format('Y-m-d');
        DB::table('fabric_receiving_daily_counters')->insertOrIgnore([
            'receiving_date' => $date,
            'last_number' => 0,
        ]);

        $counter = DB::table('fabric_receiving_daily_counters')
            ->where('receiving_date', $date)
            ->lockForUpdate()
            ->first();

        if ($counter === null) {
            throw new RuntimeException('Unable to allocate Fabric Receiving number.');
        }

        $prefix = 'FA-'.$now->format('ymd');
        $nextNumber = $this->nextSequence($prefix);

        DB::table('fabric_receiving_daily_counters')
            ->where('receiving_date', $date)
            ->update(['last_number' => $nextNumber]);

        return $prefix.str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }

    private function nextSequence(string $prefix): int
    {
        $sequencePosition = strlen($prefix) + 1;
        $lastNumber = DB::table('fabric_receivings')
            ->where('receiving_no', 'like', $prefix.'%')
            ->whereNull('deleted_at')
            ->selectRaw(
                'MAX(CAST(SUBSTRING(receiving_no, ?) AS DECIMAL(20, 0))) AS max_suffix',
                [$sequencePosition],
            )
            ->value('max_suffix');

        return (int) $lastNumber + 1;
    }
}
