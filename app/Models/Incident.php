<?php

namespace App\\Models;

use App\\Events\\IncidentUpdated;
use Illuminate\\Database\\Eloquent\\Model;

class Incident extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::created(function (Incident $incident): void {
            IncidentUpdated::dispatch($incident->realtimePayload('created'));
        });

        static::updated(function (Incident $incident): void {
            if ($incident->wasChanged('resolved_at')) {
                IncidentUpdated::dispatch($incident->realtimePayload(
                    $incident->resolved_at ? 'recovered' : 'reopened'
                ));
            }
        });
    }

    public function realtimePayload(string $action): array
    {
        return [
            'id' => $this->id,
            'olt_id' => $this->olt_id,
            'frame' => $this->frame,
            'slot' => $this->slot,
            'port' => $this->port,
            'started_at' => $this->started_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'status' => $this->resolved_at ? 'recovered' : 'ongoing',
            'action' => $action,
        ];
    }

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }
}
