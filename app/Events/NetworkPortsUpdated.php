<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

final class NetworkPortsUpdated implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public array $payload
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('network-intelligence')];
    }

    public function broadcastAs(): string
    {
        return 'network.ports.updated';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
