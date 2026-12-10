<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\OltPortDescription;
use App\Models\OltPortSnapshot;
use App\Models\OntSnapshot;
use App\Services\PortMonitorSnapshotBuilder;
use App\Services\Requests\OltManagementService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ToolsController extends Controller
{
    protected AuditController $auditController;

    protected OltManagementService $oltManagementService;

    public function __construct(
        AuditController $auditController,
        OltManagementService $oltManagementService
    ) {
        $this->auditController = $auditController;
        $this->oltManagementService = $oltManagementService;
    }

    public function portMonitor(Request $request, PortMonitorSnapshotBuilder $snapshotBuilder): View
    {
        $request->validate([
            'olt' => ['nullable', 'exists:olts,name'],
            'frame' => ['nullable', 'regex:/^\d+$/'],
            'slot' => ['nullable', 'integer', 'between:0,11'],
        ]);

        $olts = Olt::where('is_active', true)
            ->where('ssh_enabled', true)
            ->orderBy('name')
            ->get();

        $oltName = $request->query('olt', $olts->first()?->name);
        $frame = $request->query('frame', '0');
        $slot = (int) $request->query('slot', 2);

        $scan = null;
        $error = null;
        $ontHealthByPort = collect();

        if (! $oltName) {
            $error = 'Belum ada OLT aktif dengan SSH yang diaktifkan.';
        } else {
            $device = $olts->firstWhere('name', $oltName);

            if (! $device) {
                $error = 'OLT tidak aktif atau SSH belum diaktifkan.';
            } else {
                $this->auditController->audit(
                    $request,
                    'olt.port_monitor',
                    'Port Monitor dijalankan untuk '.$oltName.' frame '.$frame.'.',
                    $device
                );

                $portSnapshots = OltPortSnapshot::query()
                    ->where('olt_id', $device->id)
                    ->where('frame', $frame)
                    ->orderBy('slot')
                    ->orderBy('port')
                    ->get();

                if ($portSnapshots->isEmpty()) {
                    $error = 'Belum ada data port dari SSH scraper. Jalankan scheduler atau php artisan scraper:scrape --all --smart.';
                } else {
                    $scan = $snapshotBuilder->build($device->name, (int) $frame, $portSnapshots);
                    $scan['scanned_at'] = $portSnapshots->max('scanned_at');
                }
            }

            if ($scan && $device) {
                $ontHealthByPort = OntSnapshot::query()
                    ->where('olt_id', $device->id)
                    ->where('frame', $frame)
                    ->get([
                        'slot', 'port', 'ont_id', 'run_state',
                        'ont_rx_power_dbm', 'last_down_time',
                        'last_down_cause', 'last_scraped_at',
                    ])
                    ->groupBy(fn ($ont) => $ont->slot.':'.$ont->port)
                    ->map(function ($onts): array {
                        $rxValues = $onts->pluck('ont_rx_power_dbm')
                            ->filter(fn ($value) => $value !== null)
                            ->map(fn ($value) => (float) $value);
                        $offlineOnts = $onts
                            ->filter(fn ($ont) => strtolower((string) $ont->run_state) === 'offline')
                            ->sortByDesc(function ($ont): int {
                                try {
                                    return $ont->last_down_time
                                        ? (\Carbon\Carbon::createFromFormat('d-m-Y H:i:s', $ont->last_down_time)?->timestamp ?? 0)
                                        : 0;
                                } catch (\Throwable) {
                                    return 0;
                                }
                            });
                        $latestDown = $offlineOnts->first();

                        return [
                            'average_rx' => $rxValues->isNotEmpty() ? round($rxValues->avg(), 2) : null,
                            'worst_rx' => $rxValues->isNotEmpty() ? round($rxValues->min(), 2) : null,
                            'weak_signal_count' => $rxValues->filter(fn ($value) => $value <= -27)->count(),
                            'last_down_ont' => $latestDown?->ont_id,
                            'last_down_time' => $latestDown?->last_down_time,
                            'last_down_cause' => $latestDown?->last_down_cause,
                        ];
                    });

                $positions = collect($scan['slots'] ?? [])->flatMap(
                    fn (array $slotScan) => collect($slotScan['ports'] ?? [])->map(
                        fn (array $port) => [
                            'olt_id' => $device->id,
                            'frame' => $scan['frame'] ?? $frame,
                            'slot' => $slotScan['slot'],
                            'port' => $port['port'],
                        ]
                    )
                );
                $descriptions = OltPortDescription::forPositions($positions);

                $slots = $scan['slots'] ?? [];
                foreach ($slots as &$slotScan) {
                    foreach ($slotScan['ports'] as &$port) {
                        $port['description'] = $descriptions->get(
                            OltPortDescription::positionKey(
                                $device->id,
                                $scan['frame'] ?? $frame,
                                $slotScan['slot'],
                                $port['port']
                            )
                        );
                    }
                    unset($port);
                }
                unset($slotScan);
                $scan['slots'] = $slots;
            }
        }

        return view('dashboard.tools.port-monitor', compact(
            'olts',
            'oltName',
            'frame',
            'slot',
            'scan',
            'error',
            'ontHealthByPort'
        ));
    }
}
