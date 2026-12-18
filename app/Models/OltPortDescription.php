<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class OltPortDescription extends Model
{
    protected $fillable = [
        'olt_id',
        'frame',
        'slot',
        'port',
        'rk_id',
        'description',
    ];

    public static function forPositions(iterable $positions): Collection
    {
        $positions = collect($positions);
        $oltIds = $positions->pluck('olt_id')->filter()->unique()->values();
        $frames = $positions->pluck('frame')
            ->filter(fn ($frame) => $frame !== null && $frame !== '')
            ->unique()
            ->values();

        if ($oltIds->isEmpty() || $frames->isEmpty()) {
            return collect();
        }

        return static::query()
            ->whereIn('olt_id', $oltIds)
            ->whereIn('frame', $frames)
            ->get(['olt_id', 'frame', 'slot', 'port', 'description'])
            ->mapWithKeys(fn (self $position) => [
                self::positionKey(
                    $position->olt_id,
                    $position->frame,
                    $position->slot,
                    $position->port
                ) => $position->description,
            ]);
    }

    public static function positionKey(mixed $oltId, mixed $frame, mixed $slot, mixed $port): string
    {
        return implode(':', [$oltId, $frame, $slot, $port]);
    }
}
