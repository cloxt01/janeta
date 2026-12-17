<?php

namespace App\Models;

use App\Events\IncidentUpdated;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Incident extends Model
{
    protected $guarded = [];

    public function ports(): HasMany
    {
        return $this->hasMany(IncidentPort::class);
    }

    protected static function booted(): void
    {
        static::created(function (Incident $incident): void {
            IncidentUpdated::dispatch($incident->realtimePayload('created'));
        });

        static::updated(function (Incident $incident): void {
            if ($incident->wasChanged(['resolved_at', 'comment', 'title', 'workflow_status', 'mark', 'assigned_to', 'reviewed_at'])) {
                IncidentUpdated::dispatch($incident->realtimePayload(
                    $incident->resolved_at ? 'recovered' : 'updated'
                ));
            }
        });
    }

    public function realtimePayload(string $action): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'event_type' => $this->event_type,
            'comment' => $this->comment,
            'ports_count' => $this->ports()->count(),
            'started_at' => $this->started_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'status' => $this->resolved_at ? 'recovered' : 'ongoing',
            'workflow_status' => $this->workflow_status ?? 'open',
            'mark' => $this->mark,
            'action' => $action,
        ];
    }

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'resolved_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }
}
