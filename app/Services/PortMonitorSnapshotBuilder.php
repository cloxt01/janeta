<?php

namespace App\Services;

use App\Models\OltPortSnapshot;

final class PortMonitorSnapshotBuilder
{
    public function build(string $olt, int $frame, iterable $portSnapshots): array
    {
        $portsBySlot = [];
        foreach ($portSnapshots as $snapshot) {
            if (! ($snapshot instanceof OltPortSnapshot) || (int) $snapshot->frame !== $frame) {
                continue;
            }

            $slot = (int) $snapshot->slot;
            $port = (int) $snapshot->port;
            $portsBySlot[$slot][$port] = [
                'port' => $port,
                'online' => (int) $snapshot->online,
                // Recalculate from inventory so legacy LOS/Dying Gasp rows are included.
                'offline' => max(0, (int) $snapshot->total_ont - (int) $snapshot->online),
                'los' => (int) $snapshot->los,
                'dyingGasp' => (int) $snapshot->dying_gasp,
                'totalOnt' => (int) $snapshot->total_ont,
                'state' => (int) $snapshot->online > 0 ? 'online' : ((int) $snapshot->total_ont > 0 ? 'offline' : 'inactive'),
            ];
        }

        ksort($portsBySlot);
        $slots = [];
        foreach ($portsBySlot as $slot => $ports) {
            ksort($ports);
            $portRows = array_values($ports);
            $slots[] = [
                'slot' => (int) $slot,
                'ports' => $portRows,
                'summary' => $this->summarizePorts($portRows),
            ];
        }

        return [
            'olt' => $olt,
            'frame' => $frame,
            'slots' => $slots,
            'summary' => $this->summarizeSlots($slots),
        ];
    }

    private function summarizePorts(array $ports): array
    {
        return [
            'totalOnt' => array_sum(array_column($ports, 'totalOnt')),
            'online' => array_sum(array_column($ports, 'online')),
            'offline' => array_sum(array_column($ports, 'offline')),
            'los' => array_sum(array_column($ports, 'los')),
            'dyingGasp' => array_sum(array_column($ports, 'dyingGasp')),
            'ports' => count($ports),
        ];
    }

    private function summarizeSlots(array $slots): array
    {
        $summary = [
            'totalOnt' => 0,
            'online' => 0,
            'offline' => 0,
            'los' => 0,
            'dyingGasp' => 0,
            'ports' => 0,
            'slots' => count($slots),
        ];

        foreach ($slots as $slot) {
            foreach (['totalOnt', 'online', 'offline', 'los', 'dyingGasp', 'ports'] as $key) {
                $summary[$key] += $slot['summary'][$key];
            }
        }

        return $summary;
    }
}
