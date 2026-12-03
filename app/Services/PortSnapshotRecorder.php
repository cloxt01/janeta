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

        OltPortSnapshot::query()->upsert(
            $ports,
            ['olt_id', 'frame', 'slot', 'port'],
            ['total_ont', 'online', 'offline', 'los', 'dying_gasp', 'state', 'scrape_run_uuid', 'scanned_at']
        );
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

        DB::connection('billing')->transaction(function () use ($olt, $rows, $replaceInventory): void {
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

            $cause = $runState.' '.strtolower((string) ($ont['last_down_cause'] ?? ''));
            if (preg_match('/\blos\b|\blob\b/', $cause)) {
                $ports[$key]['los']++;
            } elseif (preg_match('/dying[-\s]?gasp/', $cause)) {
                $ports[$key]['dying_gasp']++;
            } else {
                $ports[$key]['offline']++;
            }
        }

        foreach ($ports as &$port) {
            $port['state'] = $port['los'] > 0
                ? 'los'
                : ($port['online'] > 0
                    ? 'online'
                    : (($port['offline'] + $port['dying_gasp']) > 0 ? 'offline' : 'inactive'));
        }
        unset($port);

        return array_values($ports);
    }

    private function positionKey(int|string $frame, int|string $slot, int|string $port): string
    {
        return implode(':', [(int) $frame, (int) $slot, (int) $port]);
    }
}
