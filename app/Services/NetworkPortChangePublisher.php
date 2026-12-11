<?php

namespace App\Services;

use App\Events\NetworkPortsUpdated;
use App\Models\Olt;
use App\Models\OltPortSnapshot;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class NetworkPortChangePublisher
{
    private const BATCH_SIZE = 8;

    private const MAX_BATCH_AGE_SECONDS = 1.5;

    /**
     * In-memory batches are scoped to an OLT scrape run. Scraping is synchronous,
     * so this keeps the implementation independent from queue workers and timers.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $buffers = [];

    public function publish(
        OltPortSnapshot $snapshot,
        array $previous,
        array $current,
        array $changedFields
    ): void {
        $runUuid = (string) $snapshot->scrape_run_uuid;
        if ($runUuid === '') {
            return;
        }

        $key = $snapshot->olt_id.':'.$runUuid;

        if (! isset($this->buffers[$key])) {
            $this->buffers[$key] = [
                'started_at' => microtime(true),
                'run_uuid' => $runUuid,
                'olt_id' => (int) $snapshot->olt_id,
                'olt_name' => Olt::query()->whereKey($snapshot->olt_id)->value('name') ?? 'OLT',
                'ports' => [],
            ];
        }

        $this->buffers[$key]['ports'][] = [
            'frame' => (int) $snapshot->frame,
            'slot' => (int) $snapshot->slot,
            'port' => (int) $snapshot->port,
            'position' => "{$snapshot->frame}/{$snapshot->slot}/{$snapshot->port}",
            'changed_fields' => $changedFields,
            'previous' => $previous,
            'current' => $current,
        ];

        $buffer = $this->buffers[$key];

        if (
            count($buffer['ports']) >= self::BATCH_SIZE
            || (microtime(true) - $buffer['started_at']) >= self::MAX_BATCH_AGE_SECONDS
        ) {
            $this->flushKey($key);
        }
    }

    public function flush(string $runUuid): void
    {
        foreach ($this->buffers as $key => $buffer) {
            if ($buffer['run_uuid'] === $runUuid) {
                $this->flushKey($key);
            }
        }
    }

    private function flushKey(string $key): void
    {
        if (! isset($this->buffers[$key])) {
            return;
        }

        $buffer = $this->buffers[$key];
        unset($this->buffers[$key]);

        if ($buffer['ports'] === []) {
            return;
        }

        try {
            event(new NetworkPortsUpdated([
                'event_id' => (string) Str::uuid(),
                'run_uuid' => $buffer['run_uuid'],
                'olt' => [
                    'id' => $buffer['olt_id'],
                    'name' => $buffer['olt_name'],
                ],
                'scanned_at' => now()->toIso8601String(),
                'changed_ports' => $buffer['ports'],
            ]));
        } catch (Throwable $exception) {
            // Reverb failure must never fail or interrupt the OLT scraper.
            Log::warning('Unable to broadcast network port changes.', [
                'olt_id' => $buffer['olt_id'],
                'run_uuid' => $buffer['run_uuid'],
                'changed_ports' => count($buffer['ports']),
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
