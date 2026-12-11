<?php

namespace App\\Events;

use Illuminate\\Broadcasting\\PrivateChannel;
use Illuminate\\Contracts\\Broadcasting\\ShouldBroadcastNow;
use Illuminate\\Contracts\\Events\\ShouldDispatchAfterCommit;
use Illuminate\\Foundation\\Events\\Dispatchable;
use Illuminate\\Queue\\SerializesModels;

class IncidentUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public array $incident)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('network-intelligence')];
    }

    public function broadcastAs(): string
    {
        return 'incident.updated';
    }

    public function broadcastWith(): array
    {
        return ['incident' => $this->incident];
    }
}
