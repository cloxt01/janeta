<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WhitelistEntry;
use App\Models\Olt;
use App\Models\OntSnapshot;
use App\Models\Incident;
use Illuminate\Http\RedirectResponse;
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

    public function index(): View
    {
        $olts = Olt::latest()->get();
        $snapshots = OntSnapshot::query();

        $ontTotal = (clone $snapshots)->count();
        $ontOnline = (clone $snapshots)->whereRaw('LOWER(run_state) = ?', ['online'])->count();
        $ontOffline = max(0, $ontTotal - $ontOnline);
        $opticalCount = (clone $snapshots)->whereNotNull('ont_rx_power_dbm')->count();
        $averageRx = (clone $snapshots)->whereNotNull('ont_rx_power_dbm')->avg('ont_rx_power_dbm');
        $weakSignalCount = (clone $snapshots)
            ->whereNotNull('ont_rx_power_dbm')
            ->where('ont_rx_power_dbm', '<=', -27)
            ->count();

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
                'description', 'last_down_time', 'last_down_cause',
                'ont_rx_power_dbm', 'last_scraped_at',
            ]);

        $oltNames = $olts->keyBy('id');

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
                'weak_signal' => $weakSignalCount,
                'optical_coverage' => $ontTotal > 0 ? round(($opticalCount / $ontTotal) * 100) : 0,
                'average_rx' => $averageRx !== null ? round((float) $averageRx, 2) : null,
                'last_scraped_at' => $latestScrapedAt,
                'active_incidents' => Incident::query()->whereNull('resolved_at')->count(),
            ],
            'oltIntelligence' => $oltIntelligence,
            'recentDownOnts' => $recentDownOnts,
            'oltNames' => $oltNames,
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
