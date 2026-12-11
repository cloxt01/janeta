<?php

namespace App\Services;

use App\Models\Olt;
use App\Models\OltPortSnapshot;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

final class PortSnapshotRecorder
{
    public function recordPort(Olt $olt, string $runUuid, string $position, array $onts): void
    {
        if (! preg_match('#^(\d+)/(\d+)/(\d+)$#', $position, $matches)) {
            throw new \InvalidArgumentException("Invalid scanned port position: {$position}");
        }

        $ports = $this->buildRows(
            $olt->id,
            $runUuid,
            [[(int) $matches[1], (int) $matches[2], (int) $matches[3]]],
            $onts,
            now()
        );

        if ($ports === []) {
            return;
        }

        $row = $ports[0];
        $identity = [
            'olt_id' => $row['olt_id'],
            'frame' => $row['frame'],
            'slot' => $row['slot'],
            'port' => $row['port'],
        ];

        // updateOrCreate uses Eloquent save(), so created/updated observers run.
        // Query Builder upsert() bypasses all model lifecycle events.
        OltPortSnapshot::query()->updateOrCreate($identity, [
            'total_ont' => $row['total_ont'],
            'online' => $row['online'],
            'offline' => $row['offline'],
            'los' => $row['los'],
            'dying_gasp' => $row['dying_gasp'],
            'state' => $row['state'],
            'scrape_run_uuid' => $row['scrape_run_uuid'],
            'scanned_at' => $row['scanned_at'],
        ]);
    }

    public function recordScan(
        Olt $olt,
        string $runUuid,
        array $scannedPorts,
        array $onts,
        bool $replaceInventory = false
    ): void {
        $rows = $this->buildRows($olt->id, $runUuid, $scannedPorts, $onts, now());
        if ($rows === []) {
            return;
        }

        DB::transaction(function () use ($olt, $rows, $replaceInventory): void {
            if ($replaceInventory) {
                $knownPositions = array_fill_keys(
                    array_map(fn (array $row) => $this->positionKey($row['frame'], $row['slot'], $row['port']), $rows),
                    true
                );
                $staleIds = OltPortSnapshot::query()
                    ->where('olt_id', $olt->id)
                    ->get(['id', 'frame', 'slot', 'port'])
                    ->reject(fn (OltPortSnapshot $snapshot) => isset(
                        $knownPositions[$this->positionKey($snapshot->frame, $snapshot->slot, $snapshot->port)]
                    ))
                    ->pluck('id');

                if ($staleIds->isNotEmpty()) {
                    OltPortSnapshot::query()->whereIn('id', $staleIds)->delete();
                }
            }

            // The per-port checkpoint has already persisted each scanned port through
            // Eloquent (and fired observers). Keep this final bulk upsert for inventory
            // reconciliation and as a safety net for scraper implementations without checkpoints.
            OltPortSnapshot::query()->upsert(
                $rows,
                ['olt_id', 'frame', 'slot', 'port'],
                ['total_ont', 'online', 'offline', 'los', 'dying_gasp', 'state', 'scrape_run_uuid', 'scanned_at']
            );
        });
    }

    public function buildRows(
        int $oltId,
        string $runUuid,
        array $scannedPorts,
        array $onts,
        DateTimeInterface $scannedAt
    ): array {
        $ports = [];
        foreach ($scannedPorts as $position) {
            if (! is_array($position) || count($position) !== 3) {
                continue;
            }

            [$frame, $slot, $port] = array_map('intval', $position);
            $key = $this->positionKey($frame, $slot, $port);
            $ports[$key] = [
                'olt_id' => $oltId,
                'frame' => $frame,
                'slot' => $slot,
                'port' => $port,
                'total_ont' => 0,
                'online' => 0,
                'offline' => 0,
                'los' => 0,
                'dying_gasp' => 0,
                'state' => 'inactive',
                'scrape_run_uuid' => $runUuid,
                'scanned_at' => $scannedAt,
            ];
        }

        foreach ($onts as $ont) {
            if (! is_array($ont) || ! isset($ont['frame'], $ont['slot'], $ont['port'])) {
                continue;
            }

            $key = $this->positionKey($ont['frame'], $ont['slot'], $ont['port']);
            if (! isset($ports[$key])) {
                continue;
            }

            $ports[$key]['total_ont']++;
            $runState = strtolower((string) ($ont['run_state'] ?? ''));
            if ($runState === 'online') {
                $ports[$key]['online']++;

                continue;
            }

            // Every non-online ONT is offline. Cause counters are breakdowns,
            // not mutually exclusive alternatives to the offline total.
            $ports[$key]['offline']++;

            $cause = strtolower((string) ($ont['last_down_cause'] ?? ''));
            if (preg_match('/\b(?:los|losi|lofi|lob|lobi)\b/i', $cause)) {
                $ports[$key]['los']++;
            } elseif (preg_match('/\bdying[\s-]*gasp\b/i', $cause)) {
                $ports[$key]['dying_gasp']++;
            }
        }

        foreach ($ports as &$port) {
            $port['state'] = $port['online'] > 0
                ? 'online'
                : ($port['total_ont'] > 0 ? 'offline' : 'inactive');
        }
        unset($port);

        return array_values($ports);
    }

    private function positionKey(int|string $frame, int|string $slot, int|string $port): string
    {
        return implode(':', [(int) $frame, (int) $slot, (int) $port]);
    }
}
