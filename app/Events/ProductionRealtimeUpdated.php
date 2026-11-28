<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class ProductionRealtimeUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public string $date,
        public string $source,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('production-realtime.'.$this->date)];
    }

    public function broadcastAs(): string
    {
        return 'production.realtime.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'date' => $this->date,
            'source' => $this->source,
        ];
    }
}
