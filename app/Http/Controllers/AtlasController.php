<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\OltPortSnapshot;
use App\Models\OntSnapshot;
use App\Services\AtlasPortTopologyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AtlasController extends Controller
{
    public function index(Request $request, AtlasPortTopologyService $topologyService): View
    {
        $monitorOlts = Olt::query()
            ->where('is_active', true)
            ->where('ssh_enabled', true)
            ->orderBy('name')
            ->get();

        // Resolve OLT -> Billing branch coordinates from radius.hris_branch.
        // hris_branch stores coordinates in lat/lon (varchar) fields, not latitude/longitude.
        $branchLocations = collect();
        $billingBranches = collect();
        $branchIds = $monitorOlts->pluck('branch_id')->filter()->unique()->values();
        if ($branchIds->isNotEmpty()) {
            try {
                $billingBranches = DB::connection('billing')
                    ->table('hris_branch')
                    ->whereIn('id', $branchIds)
                    ->get(['id', 'branch_code', 'branch_name', 'lat', 'lon'])
                    ->keyBy(fn ($branch) => (int) $branch->id);

                $branchLocations = $monitorOlts
                    ->filter(fn ($olt) => filled($olt->branch_id))
                    ->groupBy(fn ($olt) => (int) $olt->branch_id)
                    ->map(function ($olts, $branchId) use ($billingBranches): ?array {
                        $branch = $billingBranches->get((int) $branchId);
                        if (! $branch || ! is_numeric($branch->lat) || ! is_numeric($branch->lon)) {
                            return null;
                        }

                        $latitude = (float) $branch->lat;
                        $longitude = (float) $branch->lon;
                        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                            return null;
                        }

                        return [
                            'id' => (int) $branch->id,
                            'code' => $branch->branch_code,
                            'name' => $branch->branch_name,
                            'latitude' => $latitude,
                            'longitude' => $longitude,
                            'olts' => $olts->pluck('name')->values()->all(),
                        ];
                    })
                    ->filter()
                    ->values();
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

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
            [$scan, $error] = $topologyService->build($olt, $frame);

            $topologyPanels[] = [
                'olt' => $olt,
                'frame' => $frame,
                'scan' => $scan,
                'error' => $error,
            ];

            $branchRecord = filled($olt->branch_id)
                ? ($billingBranches->get((int) $olt->branch_id) ?? null)
                : null;
            $branchInfo = $branchRecord ? [
                'id' => (int) $branchRecord->id,
                'code' => $branchRecord->branch_code,
                'name' => $branchRecord->branch_name,
                'latitude' => is_numeric($branchRecord->lat) ? (float) $branchRecord->lat : null,
                'longitude' => is_numeric($branchRecord->lon) ? (float) $branchRecord->lon : null,
            ] : null;

            if (is_array($scan)) {
                $scan['branch'] = $branchInfo;
            }

            $topologyPanels[count($topologyPanels) - 1]['scan'] = $scan;

            foreach (($scan['slots'] ?? []) as $slotScan) {
                foreach (($slotScan['ports'] ?? []) as $port) {
                    $atlasPorts->push([
                        ...$port,
                        'olt_id' => (int) $olt->id,
                        'olt_name' => (string) $olt->name,
                        'branch' => $branchInfo,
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
            'branchLocations' => $branchLocations,
            'monitorScan' => $monitorScan,
            'atlasPorts' => $atlasPorts->values(),
            'selectedMonitorOlt' => $selectedMonitorOlt,
            'selectedOlt' => $selectedMonitorOlt,
            'monitorFrame' => $monitorFrame,
        ]);
    }
}
