<?php

namespace App\\Http\\Controllers;

use App\\Models\\Olt;
use App\\Models\\OltPortSnapshot;
use App\\Models\\OntSnapshot;
use App\\Services\\PortMonitorSnapshotBuilder;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Collection;
use Illuminate\\View\\View;

class AtlasController extends DashboardController
{
    public function index(Request $request, PortMonitorSnapshotBuilder $snapshotBuilder): View
    {
        $monitorOlts = Olt::query()
            ->where('is_active', true)
            ->where('ssh_enabled', true)
            ->orderBy('name')
            ->get();

        $positions = OltPortSnapshot::query()
            ->whereIn('olt_id', $monitorOlts->pluck('id'))
            ->select(['olt_id', 'frame'])
            ->distinct()
            ->get()
            ->concat(
                OntSnapshot::query()
                    ->whereIn('olt_id', $monitorOlts->pluck('id'))
                    ->select(['olt_id', 'frame'])
                    ->distinct()
                    ->get()
            )
            ->unique(fn ($row) => (int) $row->olt_id.':'.(int) $row->frame)
            ->values();

        $topologyPanels = [];
        $atlasPorts = collect();

        foreach ($positions as $position) {
            $olt = $monitorOlts->firstWhere('id', (int) $position->olt_id);
            if (! $olt) {
                continue;
            }

            $frame = (int) $position->frame;
            [$scan, $error] = $this->buildPortMonitorScan($olt, $frame, $snapshotBuilder);

            $topologyPanels[] = [
                'olt' => $olt,
                'frame' => $frame,
                'scan' => $scan,
                'error' => $error,
            ];

            foreach (($scan['slots'] ?? []) as $slotScan) {
                foreach (($slotScan['ports'] ?? []) as $port) {
                    $atlasPorts->push([
                        ...$port,
                        'olt_id' => (int) $olt->id,
                        'olt_name' => (string) $olt->name,
                        'frame' => $frame,
                        'slot' => (int) ($slotScan['slot'] ?? $port['slot'] ?? 0),
                    ]);
                }
            }
        }

        $firstPanel = collect($topologyPanels)->first();
        $selectedMonitorOlt = $firstPanel['olt'] ?? null;
        $monitorScan = $firstPanel['scan'] ?? null;
        $monitorFrame = (int) ($firstPanel['frame'] ?? 0);

        return view('atlas.index', [
            'monitorOlts' => $monitorOlts,
            'topologyPanels' => $topologyPanels,
            'monitorScan' => $monitorScan,
            'atlasPorts' => $atlasPorts->values(),
            'selectedMonitorOlt' => $selectedMonitorOlt,
            'selectedOlt' => $selectedMonitorOlt,
            'monitorFrame' => $monitorFrame,
        ]);
    }
}
