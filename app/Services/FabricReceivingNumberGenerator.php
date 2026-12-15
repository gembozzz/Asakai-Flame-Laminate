<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class FabricReceivingNumberGenerator
{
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
        $sequencePosition = strlen($prefix) + 1;
        $lastReceivingNumber = DB::table('fabric_receivings')
            ->where('receiving_no', 'like', $prefix.'%')
            ->whereNull('deleted_at')
            ->selectRaw(
                'MAX(CAST(SUBSTRING(receiving_no, ?) AS DECIMAL(20, 0))) AS max_suffix',
                [$sequencePosition],
            )
            ->value('max_suffix');
        $lastBatchNumber = DB::table('fabric_receiving_batches')
            ->where('receiving_no', 'like', $prefix.'%')
            ->where(function ($query): void {
                $query->where('status', 'open')
                    ->orWhere(function ($query): void {
                        $query->where('status', 'cancelled')
                            ->whereExists(function ($receivings): void {
                                $receivings->selectRaw('1')
                                    ->from('fabric_receivings')
                                    ->whereColumn(
                                        'fabric_receivings.receiving_batch_id',
                                        'fabric_receiving_batches.id',
                                    );
                            });
                    });
            })
            ->selectRaw(
                'MAX(CAST(SUBSTRING(receiving_no, ?) AS DECIMAL(20, 0))) AS max_suffix',
                [$sequencePosition],
            )
            ->value('max_suffix');
        $lastNumber = max((int) $lastReceivingNumber, (int) $lastBatchNumber);
        $nextNumber = $lastNumber + 1;

        DB::table('fabric_receiving_daily_counters')
            ->where('receiving_date', $date)
            ->update(['last_number' => $nextNumber]);

        return $prefix.str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
    }
}
