<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WhitelistEntry;
use App\Models\Olt;
use App\Models\OntSnapshot;
use App\Models\Incident;
use App\Models\OltPortSnapshot;
use App\Models\OltPortDescription;
use App\Services\PortMonitorSnapshotBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    protected AuditController $auditController;

    public function __construct(AuditController $auditController)
    {
        $this->auditController = $auditController;
    }

    /*
    |--------------------------------------------------------------------------
    | LOGIN
    |--------------------------------------------------------------------------
    */

    public function login(): View|RedirectResponse
    {
        return Auth::check()
            ? redirect()->route('dashboard')
            : view('auth.login');
    }

    /*
    |--------------------------------------------------------------------------
    | AUTHENTICATE
    |--------------------------------------------------------------------------
    */

    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt(
            $credentials,
            $request->boolean('remember')
        )) {
            $this->auditController->audit(
                $request,
                'auth.login_failed',
                'Percobaan login gagal untuk '.$credentials['email'].'.'
            );

            return back()
                ->withErrors([
                    'email' => 'Email atau password tidak valid.',
                ])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        $request->user()->update([
            'last_login_at' => now(),
        ]);

        $this->auditController->audit(
            $request,
            'auth.login',
            'User berhasil login.'
        );

        return redirect()->intended(route('dashboard'));
    }

    /*
    |--------------------------------------------------------------------------
    | LOGOUT
    |--------------------------------------------------------------------------
    */

    public function logout(Request $request): RedirectResponse
    {
        $this->auditController->audit(
            $request,
            'auth.logout',
            'User berhasil logout.'
        );

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /*
    |--------------------------------------------------------------------------
    | DASHBOARD INDEX
    |--------------------------------------------------------------------------
    */

    public function index(Request $request, PortMonitorSnapshotBuilder $snapshotBuilder): View
    {
        $request->validate([
            'olt' => ['nullable', 'exists:olts,name'],
            'frame' => ['nullable', 'regex:/^\\d+$/'],
        ]);
        $olts = Olt::latest()->get();
        $snapshots = OntSnapshot::query();

        $ontTotal = (clone $snapshots)->count();
        $ontOnline = (clone $snapshots)->whereRaw('LOWER(run_state) = ?', ['online'])->count();
        $ontOffline = max(0, $ontTotal - $ontOnline);
        $latestScrapedAt = (clone $snapshots)->max('last_scraped_at');

        $perOlt = (clone $snapshots)
            ->select('olt_id', DB::raw('COUNT(*) as ont_count'))
            ->selectRaw("SUM(CASE WHEN LOWER(run_state) = 'online' THEN 1 ELSE 0 END) as online_count")
            ->groupBy('olt_id')
            ->get()
            ->keyBy('olt_id');

        $oltIntelligence = $olts->map(function ($olt) use ($perOlt): array {
            $counts = $perOlt->get($olt->id);
            $total = (int) ($counts->ont_count ?? 0);
            $online = (int) ($counts->online_count ?? 0);

            return [
                'olt' => $olt,
                'ont_count' => $total,
                'online_count' => $online,
                'offline_count' => max(0, $total - $online),
            ];
        });

        $recentDownOnts = (clone $snapshots)
            ->whereRaw('LOWER(run_state) = ?', ['offline'])
            ->orderByDesc('last_scraped_at')
            ->limit(10)
            ->get([
                'olt_id', 'frame', 'slot', 'port', 'ont_id', 'serial_number',
                'description', 'last_down_time', 'last_down_cause', 'last_scraped_at',
            ]);

        $oltNames = $olts->keyBy('id');
        $monitorOlts = Olt::query()
            ->where('is_active', true)
            ->where('ssh_enabled', true)
            ->orderBy('name')
            ->get();
        $monitorOltName = $request->query('olt', $monitorOlts->first()?->name);
        $monitorFrame = (int) $request->query('frame', 0);
        $monitorError = null;
        $monitorScan = null;
        $ontHealthByPort = collect();
        $selectedMonitorOlt = $monitorOlts->firstWhere('name', $monitorOltName);

        if (! $selectedMonitorOlt) {
            $monitorError = 'Belum ada OLT aktif dengan SSH yang diaktifkan.';
        } else {
            $portSnapshots = OltPortSnapshot::query()
                ->where('olt_id', $selectedMonitorOlt->id)
                ->where('frame', $monitorFrame)
                ->orderBy('slot')
                ->orderBy('port')
                ->get();

            if ($portSnapshots->isEmpty()) {
                $monitorError = 'Belum ada snapshot port untuk OLT dan frame ini. Jalankan scheduler scraper terlebih dahulu.';
            } else {
                $monitorScan = $snapshotBuilder->build($selectedMonitorOlt->name, $monitorFrame, $portSnapshots);
                $monitorScan['scanned_at'] = $portSnapshots->max('scanned_at');

                $ontHealthByPort = OntSnapshot::query()
                    ->where('olt_id', $selectedMonitorOlt->id)
                    ->where('frame', $monitorFrame)
                    ->get(['slot', 'port', 'ont_id', 'run_state', 'last_down_time', 'last_down_cause'])
                    ->groupBy(fn ($ont) => $ont->slot.':'.$ont->port)
                    ->map(function ($onts): array {
                        $latestDown = $onts->filter(fn ($ont) => strtolower((string) $ont->run_state) === 'offline')
                            ->sortByDesc(function ($ont): int {
                                try {
                                    return $ont->last_down_time
                                        ? (\\Carbon\\Carbon::createFromFormat('d-m-Y H:i:s', $ont->last_down_time)?->timestamp ?? 0)
                                        : 0;
                                } catch (\\Throwable) {
                                    return 0;
                                }
                            })->first();
                        return [
                            'last_down_ont' => $latestDown?->ont_id,
                            'last_down_time' => $latestDown?->last_down_time,
                            'last_down_cause' => $latestDown?->last_down_cause,
                        ];
                    });

                $positions = collect($monitorScan['slots'])->flatMap(fn (array $slotScan) =>
                    collect($slotScan['ports'])->map(fn (array $port) => [
                        'olt_id' => $selectedMonitorOlt->id,
                        'frame' => $monitorFrame,
                        'slot' => $slotScan['slot'],
                        'port' => $port['port'],
                    ])
                );
                $descriptions = OltPortDescription::forPositions($positions);
                foreach ($monitorScan['slots'] as &$slotScan) {
                    foreach ($slotScan['ports'] as &$port) {
                        $port['description'] = $descriptions->get(OltPortDescription::positionKey(
                            $selectedMonitorOlt->id, $monitorFrame, $slotScan['slot'], $port['port']
                        ));
                    }
                    unset($port);
                }
                unset($slotScan);
            }
        }


        return view('dashboard.index', [
            'olts' => $olts,
            'whitelistCount' => WhitelistEntry::count(),
            'adminCount' => User::whereHas('roles', function ($query) {
                $query->whereIn('name', ['admin', 'super-admin']);
            })->count(),
            'userCount' => User::count(),
            'recentWhitelist' => WhitelistEntry::latest()->limit(5)->get(),
            'networkMetrics' => [
                'ont_total' => $ontTotal,
                'ont_online' => $ontOnline,
                'ont_offline' => $ontOffline,
                'last_scraped_at' => $latestScrapedAt,
                'active_incidents' => Incident::query()->whereNull('resolved_at')->count(),
            ],
            'oltIntelligence' => $oltIntelligence,
            'recentDownOnts' => $recentDownOnts,
            'oltNames' => $oltNames,
            'monitorOlts' => $monitorOlts,
            'monitorOltName' => $monitorOltName,
            'monitorFrame' => $monitorFrame,
            'monitorScan' => $monitorScan,
            'monitorError' => $monitorError,
            'selectedMonitorOlt' => $selectedMonitorOlt,
            'ontHealthByPort' => $ontHealthByPort,
        ]);
    }

    /**
     * Return the latest persisted port snapshots for initial load and Reverb resync.
     */
    public function networkPorts(): JsonResponse
    {
        $olts = Olt::query()->pluck('name', 'id');
        $ports = OltPortSnapshot::query()
            ->orderByDesc('scanned_at')
            ->limit(60)
            ->get([
                'olt_id', 'frame', 'slot', 'port', 'total_ont',
                'online', 'offline', 'los', 'dying_gasp', 'state', 'scanned_at',
            ])
            ->map(function (OltPortSnapshot $snapshot) use ($olts): array {
                return [
                    'olt_id' => (int) $snapshot->olt_id,
                    'olt_name' => $olts->get($snapshot->olt_id, 'OLT #'.$snapshot->olt_id),
                    'frame' => (int) $snapshot->frame,
                    'slot' => (int) $snapshot->slot,
                    'port' => (int) $snapshot->port,
                    'position' => "{$snapshot->frame}/{$snapshot->slot}/{$snapshot->port}",
                    'total_ont' => (int) $snapshot->total_ont,
                    'online' => (int) $snapshot->online,
                    'offline' => (int) $snapshot->offline,
                    'los' => (int) $snapshot->los,
                    'dying_gasp' => (int) $snapshot->dying_gasp,
                    'state' => (string) $snapshot->state,
                    'scanned_at' => $snapshot->scanned_at?->toIso8601String(),
                ];
            });

        return response()->json([
            'data' => $ports,
            'synced_at' => now()->toIso8601String(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ONT LOOKUP PAGE
    |--------------------------------------------------------------------------
    */

    public function ontLookup(): View
    {
        return view('dashboard.ont-lookup', [
            'id' => null,
            'result' => null,
            'error' => null,
        ]);
    }


}
