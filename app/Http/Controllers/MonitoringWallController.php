<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\Olt;
use App\Models\OltPortSnapshot;
use App\Models\OntSnapshot;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class MonitoringWallController extends Controller
{
    public function index(): View
    {
        return view('dashboard.monitoring-wall', ['monitoring' => $this->snapshot()]);
    }

    public function data(): JsonResponse
    {
        return response()->json($this->snapshot());
    }

    private function snapshot(): array
    {
        $olts = Olt::query()->where('is_active', true)->orderBy('name')
            ->get(['id', 'name', 'ssh_status']);

        $ontStats = OntSnapshot::query()->select('olt_id')
            ->selectRaw('COUNT(*) AS total_ont')
            ->selectRaw("SUM(CASE WHEN LOWER(run_state) = 'online' THEN 1 ELSE 0 END) AS online_ont")
            ->selectRaw("SUM(CASE WHEN LOWER(run_state) = 'offline' THEN 1 ELSE 0 END) AS offline_ont")
            ->groupBy('olt_id')->get()->keyBy('olt_id');

        $portStats = OltPortSnapshot::query()->select('olt_id')
            ->selectRaw('COUNT(*) AS total_ports')
            ->selectRaw("SUM(CASE WHEN LOWER(state) = 'online' THEN 1 ELSE 0 END) AS online_ports")
            ->selectRaw('SUM(COALESCE(los, 0)) AS total_los')
            ->selectRaw('SUM(COALESCE(dying_gasp, 0)) AS total_dying_gasp')
            ->selectRaw('MAX(scanned_at) AS last_scanned_at')
            ->groupBy('olt_id')->get()->keyBy('olt_id');

        $oltRows = $olts->map(function (Olt $olt) use ($ontStats, $portStats): array {
            $ont = $ontStats->get($olt->id);
            $ports = $portStats->get($olt->id);

            return [
                'id' => (int) $olt->id,
                'name' => $olt->name,
                'ssh_status' => $olt->ssh_status ?: 'unknown',
                'total_ont' => (int) ($ont->total_ont ?? 0),
                'online_ont' => (int) ($ont->online_ont ?? 0),
                'offline_ont' => (int) ($ont->offline_ont ?? 0),
                'total_ports' => (int) ($ports->total_ports ?? 0),
                'online_ports' => (int) ($ports->online_ports ?? 0),
                'total_los' => (int) ($ports->total_los ?? 0),
                'total_dying_gasp' => (int) ($ports->total_dying_gasp ?? 0),
                'last_scanned_at' => $ports->last_scanned_at,
            ];
        })->values();

        return [
            'totals' => [
                'olts' => $olts->count(),
                'total_ont' => (int) $oltRows->sum('total_ont'),
                'online_ont' => (int) $oltRows->sum('online_ont'),
                'offline_ont' => (int) $oltRows->sum('offline_ont'),
                'active_incidents' => Incident::query()->whereNull('resolved_at')->count(),
                'total_los' => (int) $oltRows->sum('total_los'),
                'total_dying_gasp' => (int) $oltRows->sum('total_dying_gasp'),
            ],
            'olts' => $oltRows,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
