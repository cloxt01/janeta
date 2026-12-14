<?php

namespace App\Events;

use App\Models\OltProvisionRequest;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AutoProvisionStatusUpdated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public OltProvisionRequest $request,
        public ?string $message = null,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('auto-provision')];
    }

    public function broadcastAs(): string
    {
        return 'AutoProvisionStatusUpdated';
    }

    public function broadcastWith(): array
    {
        $request = $this->request->fresh(['package:id,name', 'olt:id,name']);

        return [
            'id' => $request->id,
            'serial_number' => $request->serial_number,
            'description' => $request->description,
            'status' => $request->status,
            'package' => $request->package?->name,
            'olt' => $request->olt?->name,
            'ont_id' => $request->ont_id,
            'last_error' => $request->last_error,
            'message' => $this->message,
            'created_at' => $request->created_at?->toIso8601String(),
            'updated_at' => $request->updated_at?->toIso8601String(),
        ];
    }
}
