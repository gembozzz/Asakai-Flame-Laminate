<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class MaketoryScanned implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param array{schedule: float, actual: float, achievement: float|string, production_date: string, unit: string, scan_count: int} $stats
     * @param array{id: int, fabric_id: string, lot: string, qty: float, unit: string|null} $lastScan
     */
    public function __construct(
        public array $stats,
        public array $lastScan,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('maketory')];
    }

    public function broadcastAs(): string
    {
        return 'maketory.scanned';
    }

    public function broadcastWith(): array
    {
        return [
            ...$this->stats,
            'last_scan' => $this->lastScan,
        ];
    }
}
