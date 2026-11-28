<?php

namespace App\Support;

use App\Events\ProductionRealtimeUpdated;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class ProductionRealtimeNotifier
{
    public static function dispatchAfterCommit(string $date, string $source): void
    {
        DB::afterCommit(function () use ($date, $source): void {
            try {
                ProductionRealtimeUpdated::dispatch($date, $source);
            } catch (Throwable $exception) {
                Log::warning('Production realtime update broadcast failed.', [
                    'date' => $date,
                    'source' => $source,
                    'exception_class' => $exception::class,
                    'message' => $exception->getMessage(),
                ]);
            }
        });
    }
}
