<?php

namespace App\Observers;

use App\Models\OltPortSnapshot;
use App\Services\NetworkPortChangePublisher;

final class OltPortSnapshotObserver
{
    private const WATCHED = [
        'total_ont',
        'online',
        'offline',
        'los',
        'dying_gasp',
        'state',
    ];

    public function __construct(
        private NetworkPortChangePublisher $publisher
    ) {}

    /**
     * A newly discovered port is the initial baseline, not a network change.
     */
    public function created(OltPortSnapshot $snapshot): void
    {
        // Intentionally do not broadcast initial inventory.
    }

    public function updated(OltPortSnapshot $snapshot): void
    {
        $changedFields = array_values(array_filter(
            self::WATCHED,
            fn (string $field): bool => $snapshot->wasChanged($field)
        ));

        if ($changedFields === []) {
            return;
        }

        $previous = [];
        $current = [];

        foreach ($changedFields as $field) {
            $previous[$field] = $snapshot->getRawOriginal($field);
            $current[$field] = $snapshot->getAttribute($field);
        }

        $this->publisher->publish($snapshot, $previous, $current, $changedFields);
    }
}
