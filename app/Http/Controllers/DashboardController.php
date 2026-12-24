<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\WhitelistEntry;
use App\Models\Olt;
use App\Models\OntSnapshot;
use App\Models\Incident;
use App\Models\OltPortSnapshot;
use App\Models\OltPortCoverageSnapshot;
use App\Models\OltPortDescription;
use App\Services\PortMonitorSnapshotBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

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
            'olt' => [
                'nullable',
                'string',
                'max:100',
                Rule::exists('olts', 'name')->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->where('ssh_enabled', true)),
            ],
            'olt2' => ['nullable', 'string', 'max:100', Rule::exists('olts', 'name')->where(fn ($query) => $query->where('is_active', true)->where('ssh_enabled', true))],
            'frame' => ['sometimes', 'required', 'integer', 'min:0', 'max:15'],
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
            ->whereNotNull('last_down_time')
            ->where('last_down_time', '<>', '')
            // Huawei stores the summary timestamp as d-m-Y H:i:s text.
            // Parse it before sorting; last_scraped_at is only collection time.
            ->orderByRaw("STR_TO_DATE(last_down_time, '%d-%m-%Y %H:%i:%s') DESC")
            ->orderByDesc('last_scraped_at')
            ->limit(10)
            ->get([
                'olt_id', 'frame', 'slot', 'port', 'ont_id', 'serial_number',
                'customer_id', 'last_down_time', 'last_down_cause', 'last_scraped_at',
            ]);

        // Resolve customer names in one batch from the Billing database.
        $billingCustomers = collect();
        $customerIds = $recentDownOnts->pluck('customer_id')
            ->filter(fn ($id) => filled($id))
            ->unique()
            ->values();

        if ($customerIds->isNotEmpty()) {
            try {
                $billingCustomers = DB::connection('billing')
                    ->table('tbl_customers')
                    ->whereIn('customer_id', $customerIds)
                    ->get(['customer_id', 'fullname'])
                    ->keyBy('customer_id');
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $recentDownOnts->each(function ($ont) use ($billingCustomers): void {
            $customer = $billingCustomers->get((string) $ont->customer_id);
            $ont->customer_id = $customer?->customer_id ?? $ont->customer_id;
            $ont->customer_name = $customer?->fullname;
        });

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
                $monitorScan['olt_id'] = (int) $selectedMonitorOlt->id;
                $monitorScan['frame'] = $monitorFrame;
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
                                        ? (\Carbon\Carbon::createFromFormat('d-m-Y H:i:s', $ont->last_down_time)?->timestamp ?? 0)
                                        : 0;
                                } catch (\Throwable) {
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

                $monitorScan = $this->attachPortCoverage($monitorScan, $selectedMonitorOlt->id, $monitorFrame);
                $monitorScan = $this->attachPortRkLocations($monitorScan, $selectedMonitorOlt->id, $monitorFrame);
                $monitorScan = $this->attachPortOntDetails($monitorScan, $selectedMonitorOlt->id, $monitorFrame);
            }
        }


        $monitorOlt2Name = $request->query('olt2');
        $selectedMonitorOlt2 = $monitorOlts->firstWhere('name', $monitorOlt2Name);
        if ($selectedMonitorOlt2 && $selectedMonitorOlt2->id === $selectedMonitorOlt?->id) {
            $selectedMonitorOlt2 = null;
        }
        $monitorScan2 = null;
        $monitorError2 = null;
        if ($selectedMonitorOlt2) {
            [$monitorScan2, $monitorError2] = $this->buildPortMonitorScan($selectedMonitorOlt2, $monitorFrame, $snapshotBuilder);
        }

        $monitorPanels = [[
            'olt' => $selectedMonitorOlt,
            'scan' => $monitorScan,
            'error' => $monitorError,
        ]];
        if ($selectedMonitorOlt2) {
            $monitorPanels[] = [
                'olt' => $selectedMonitorOlt2,
                'scan' => $monitorScan2,
                'error' => $monitorError2,
            ];
        }

        $dashboardPreference = DB::table('user_dashboard_preferences')
            ->where('user_id', $request->user()->id)
            ->first();

        $roleIds = $request->user()->roles()->pluck('roles.id');
        $roleWidgetSettings = DB::table('dashboard_role_widgets')
            ->whereIn('role_id', $roleIds)
            ->get();

        $allowedDashboardWidgets = $roleWidgetSettings
            ->where('allowed', true)
            ->pluck('widget_key')
            ->unique()
            ->values()
            ->all();
        $requiredDashboardWidgets = $roleWidgetSettings
            ->where('required', true)
            ->pluck('widget_key')
            ->unique()
            ->values()
            ->all();

        $savedDashboardWidgets = $dashboardPreference
            ? (json_decode($dashboardPreference->widgets ?? '[]', true) ?: $allowedDashboardWidgets)
            : $allowedDashboardWidgets;

        // A saved preference can never expose a widget denied by the user's role.
        $dashboardWidgets = array_values(array_unique(array_merge(
            array_intersect($savedDashboardWidgets, $allowedDashboardWidgets),
            $requiredDashboardWidgets
        )));

        // Map geometry for the selected OLT panel; keep Billing IDs as the join key.
        $areaCoordinateMap = collect();
        $rkLocations = collect();
        if (in_array('port-topology', $dashboardWidgets, true)) {
            try {
                $subAreas = DB::connection('billing')->table('tbl_area_sub as sa')
                    ->leftJoin('tbl_area as a', 'a.id', '=', 'sa.area_id')
                    ->get(['sa.id', 'sa.sub_area_name', 'sa.area_id', 'a.area_name'])->keyBy('id');
                $areaCoordinateMap = DB::table('area_coordinates')->get()->map(function ($row) use ($subAreas) {
                    $sub = $subAreas->get($row->billing_sub_area_id);
                    return [
                        'name' => $row->cluster_name,
                        'billingSubAreaId' => $sub?->id,
                        'billingSubAreaName' => $sub?->sub_area_name,
                        'billingAreaId' => $sub?->area_id,
                        'billingAreaName' => $sub?->area_name,
                        'coordinates' => json_decode($row->polygon_coordinates ?: '[]', true) ?: [],
                        'source' => 'Area coordinates',
                    ];
                })->values();
            } catch (\Throwable $exception) {
                report($exception);
            }
            foreach (data_get($monitorScan, 'slots', []) as $slotScan) {
                foreach ($slotScan['ports'] ?? [] as $port) {
                    $rk = $port['rk'] ?? null;
                    if (! $rk || ! isset($rk['latitude'], $rk['longitude'])) {
                        continue;
                    }
                    $key = (string) $rk['id'];
                    if (! $rkLocations->has($key)) {
                        $rk['ports'] = [];
                        $rkLocations->put($key, $rk);
                    }
                    $entry = $rkLocations->get($key);
                    $entry['ports'][] = array_merge($port, ['slot' => $slotScan['slot']]);
                    $rkLocations->put($key, $entry);
                }
            }
            // Display every geocoded Billing RK, including those without mapped ports.
            try {
                $allRks = DB::connection('billing')->table('tbl_rk')
                    ->get(['id', 'rk_name', 'longitude', 'latitude', 'lokasi']);
                foreach ($allRks as $rk) {
                    if (! is_numeric($rk->latitude) || ! is_numeric($rk->longitude)) continue;
                    $lat = (float) $rk->latitude;
                    $lng = (float) $rk->longitude;
                    if (abs($lat) > 90 || abs($lng) > 180 || ($lat == 0 && $lng == 0)) continue;
                    if (! $rkLocations->has((string) $rk->id)) {
                        $rkLocations->put((string) $rk->id, [
                            'id' => (int) $rk->id, 'name' => $rk->rk_name,
                            'location' => $rk->lokasi, 'latitude' => $lat,
                            'longitude' => $lng, 'ports' => [],
                        ]);
                    }
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
            $rkLocations = $rkLocations->values();
        }

        // Infrastructure points are stored in the JANETA database. Do not infer
        // physical connectivity from coordinates or missing OLT/PON fields.
        $infrastructurePoints = collect();
        if (in_array('port-topology', $dashboardWidgets, true)) {
            try {
                $infrastructurePoints = DB::connection('mysql')->table('odps')
                    ->whereNotNull('latitude')->whereNotNull('longitude')
                    ->whereBetween('latitude', [-90, 90])
                    ->whereBetween('longitude', [-180, 180])
                    ->get(['id', 'kind', 'name', 'code', 'branch', 'rk', 'out_port',
                        'cluster', 'area_code', 'splitter', 'latitude', 'longitude',
                        'olt_name', 'pon_port']);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        // Geographic OLT locations come from the billing branch, never from device hosts.
        $mapOlts = collect();
        if (in_array('port-topology', $dashboardWidgets, true)) {
            try {
                $billing = DB::connection('billing');
                $schema = $billing->getSchemaBuilder();
                if ($schema->hasTable('tbl_branch') && $schema->hasColumns('tbl_branch', ['id', 'latitude', 'longitude'])) {
                    $branches = $billing->table('tbl_branch')
                        ->whereIn('id', $olts->pluck('branch_id')->filter()->unique())
                        ->get()->keyBy('id');
                    $mapOlts = $olts->map(function ($olt) use ($branches) {
                        $branch = $branches->get($olt->branch_id);
                        if (! $branch || ! is_numeric($branch->latitude) || ! is_numeric($branch->longitude)) return null;
                        $lat = (float) $branch->latitude;
                        $lng = (float) $branch->longitude;
                        if (abs($lat) > 90 || abs($lng) > 180 || ($lat == 0 && $lng == 0)) return null;
                        return ['id' => $olt->id, 'name' => $olt->name, 'branch_id' => $olt->branch_id,
                            'latitude' => $lat, 'longitude' => $lng];
                    })->filter()->values();
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        return view('dashboard.index', [
            'dashboardWidgets' => $dashboardWidgets,
            'infrastructurePoints' => $infrastructurePoints,
            'mapOlts' => $mapOlts,
            'areaCoordinateMap' => $areaCoordinateMap,
            'rkLocations' => $rkLocations,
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
            'monitorOlt2Name' => $selectedMonitorOlt2?->name,
            'monitorPanels' => $monitorPanels,
            'ontHealthByPort' => $ontHealthByPort,
        ]);
    }

    /**
     * Build a second OLT panel from persisted port snapshots.
     */
    private function buildPortMonitorScan(Olt $olt, int $frame, PortMonitorSnapshotBuilder $snapshotBuilder): array
    {
        $snapshots = OltPortSnapshot::query()
            ->where('olt_id', $olt->id)
            ->where('frame', $frame)
            ->orderBy('slot')->orderBy('port')->get();

        if ($snapshots->isEmpty()) {
            return [null, 'Belum ada snapshot port untuk OLT dan frame ini. Jalankan scheduler scraper terlebih dahulu.'];
        }

        $scan = $snapshotBuilder->build($olt->name, $frame, $snapshots);
        $scan['olt_id'] = (int) $olt->id;
        $scan['frame'] = $frame;
        $scan['scanned_at'] = $snapshots->max('scanned_at');
        $positions = collect($scan['slots'])->flatMap(fn (array $slotScan) =>
            collect($slotScan['ports'])->map(fn (array $port) => [
                'olt_id' => $olt->id, 'frame' => $frame,
                'slot' => $slotScan['slot'], 'port' => $port['port'],
            ])
        );
        $descriptions = OltPortDescription::forPositions($positions);
        foreach ($scan['slots'] as &$slotScan) {
            foreach ($slotScan['ports'] as &$port) {
                $port['description'] = $descriptions->get(OltPortDescription::positionKey(
                    $olt->id, $frame, $slotScan['slot'], $port['port']
                ));
            }
            unset($port);
        }
        unset($slotScan);

        $scan = $this->attachPortCoverage($scan, $olt->id, $frame);
        $scan = $this->attachPortRkLocations($scan, $olt->id, $frame);
        $scan = $this->attachPortOntDetails($scan, $olt->id, $frame);

        return [$scan, null];
    }

    /**
     * Attach the persisted unique geographic coverage to each port in a topology scan.
     */
    private function attachPortCoverage(array $scan, int $oltId, int $frame): array
    {
        $coverage = OltPortCoverageSnapshot::query()
            ->where('olt_id', $oltId)
            ->where('frame', $frame)
            ->get()
            ->keyBy(fn (OltPortCoverageSnapshot $item): string => $item->slot.':'.$item->port);

        $subAreaLinks = DB::table('olt_port_coverage_sub_areas as link')
            ->join('olt_port_coverage_snapshots as snapshot', 'snapshot.id', '=', 'link.olt_port_coverage_snapshot_id')
            ->where('snapshot.olt_id', $oltId)
            ->where('snapshot.frame', $frame)
            ->get(['snapshot.slot', 'snapshot.port', 'link.billing_sub_area_id'])
            ->groupBy(fn ($row) => $row->slot.':'.$row->port);

        $subAreaIds = $subAreaLinks->flatten(1)->pluck('billing_sub_area_id')->unique()->values();
        $billingSubAreas = $subAreaIds->isEmpty()
            ? collect()
            : DB::connection('billing')->table('tbl_area_sub as sa')
                ->leftJoin('tbl_area as a', 'a.id', '=', 'sa.area_id')
                ->whereIn('sa.id', $subAreaIds)
                ->get(['sa.id', 'sa.sub_area_name', 'sa.area_id', 'a.area_name'])
                ->keyBy(fn ($subArea) => (int) $subArea->id);

        foreach ($scan['slots'] as &$slotScan) {
            foreach ($slotScan['ports'] as &$port) {
                $item = $coverage->get($slotScan['slot'].':'.$port['port']);
                $port['coverage'] = [
                    'totalCustomer' => (int) ($item?->total_customer ?? 0),
                    'branches' => $item?->branches,
                    'cities' => $item?->cities,
                    'kelurahans' => $item?->kelurahans,
                    'areas' => $item?->areas,
                    'subAreas' => $item?->sub_areas,
                    'subAreaItems' => ($subAreaLinks->get($slotScan['slot'].':'.$port['port'], collect()))
                        ->map(fn ($link) => $billingSubAreas->get($link->billing_sub_area_id))
                        ->filter()
                        ->map(fn ($subArea) => [
                            'id' => (int) $subArea->id,
                            'name' => $subArea->sub_area_name,
                            'areaId' => (int) $subArea->area_id,
                            'areaName' => $subArea->area_name,
                        ])->values()->all(),
                ];
            }
            unset($port);
        }
        unset($slotScan);

        return $scan;
    }


    /**
     * Attach RK coordinates from the external radius schema to each OLT port.
     * The radius database is queried through Laravel's existing billing connection.
     */
    private function attachPortRkLocations(array $scan, int $oltId, int $frame): array
    {
        try {
            $portRks = DB::table('olt_port_descriptions')
                ->where('olt_id', $oltId)
                ->where('frame', $frame)
                ->whereNotNull('rk_id')
                ->get(['slot', 'port', 'rk_id'])
                ->keyBy(fn ($item): string => $item->slot.':'.$item->port);

            $rkIds = $portRks->pluck('rk_id')->filter()->unique()->values();
            $rks = $rkIds->isEmpty()
                ? collect()
                : DB::connection('billing')->table('tbl_rk')
                    ->whereIn('id', $rkIds)
                    ->get(['id', 'rk_name', 'longitude', 'latitude', 'lokasi'])
                    ->keyBy('id');

            foreach ($scan['slots'] as &$slotScan) {
                foreach ($slotScan['ports'] as &$port) {
                    $mapping = $portRks->get($slotScan['slot'].':'.$port['port']);
                    $rk = $mapping ? $rks->get($mapping->rk_id) : null;

                    $port['rk_id'] = $mapping ? (int) $mapping->rk_id : null;
                    $port['rk'] = $rk ? [
                        'id' => (int) $rk->id,
                        'name' => $rk->rk_name,
                        'location' => $rk->lokasi,
                        'longitude' => (float) $rk->longitude,
                        'latitude' => (float) $rk->latitude,
                    ] : null;
                }
                unset($port);
            }
            unset($slotScan);
        } catch (\Throwable $exception) {
            report($exception);
            foreach ($scan['slots'] as &$slotScan) {
                foreach ($slotScan['ports'] as &$port) {
                    $port['rk_id'] = null;
                    $port['rk'] = null;
                }
                unset($port);
            }
            unset($slotScan);
        }

        return $scan;
    }

    /**
     * Attach ONT/customer details for the combined geographic map popups.
     * Customer names are resolved from the existing Billing connection in one batch.
     */
    private function attachPortOntDetails(array $scan, int $oltId, int $frame): array
    {
        $onts = OntSnapshot::query()
            ->where('olt_id', $oltId)
            ->where('frame', $frame)
            ->get(['slot', 'port', 'ont_id', 'serial_number', 'customer_id', 'run_state', 'last_down_time', 'last_down_cause']);

        $customerIds = $onts->pluck('customer_id')->filter()->unique()->values();
        $customers = collect();

        if ($customerIds->isNotEmpty()) {
            try {
                $customers = DB::connection('billing')
                    ->table('tbl_customers as c')
                    ->leftJoin('tbl_area_sub as sa', function ($join): void {
                        $join->on(DB::raw('CAST(c.sub_area_id AS UNSIGNED)'), '=', 'sa.id')
                            ->on(DB::raw('CAST(c.area_id AS UNSIGNED)'), '=', 'sa.area_id');
                    })
                    ->whereIn('c.customer_id', $customerIds)
                    ->get([
                        'c.customer_id',
                        'c.fullname',
                        'sa.id as billing_sub_area_id',
                        'sa.sub_area_name as billing_sub_area_name',
                    ])
                    ->keyBy(fn ($customer) => (string) $customer->customer_id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $ontsByPort = $onts->groupBy(fn ($ont) => $ont->slot.':'.$ont->port);

        foreach ($scan['slots'] as &$slotScan) {
            foreach ($slotScan['ports'] as &$port) {
                $portOnts = $ontsByPort->get($slotScan['slot'].':'.$port['port'], collect());
                $port['onts'] = $portOnts->map(function ($ont) use ($customers): array {
                    $customer = $customers->get((string) $ont->customer_id);
                    return [
                        'ontId' => $ont->ont_id,
                        'serialNumber' => $ont->serial_number,
                        'customerId' => $ont->customer_id,
                        'customerName' => $customer?->fullname,
                        'billingSubAreaId' => $customer?->billing_sub_area_id ? (int) $customer->billing_sub_area_id : null,
                        'billingSubAreaName' => $customer?->billing_sub_area_name,
                        'status' => strtolower((string) $ont->run_state) === 'online' ? 'online' : 'offline',
                        'lastDownTime' => $ont->last_down_time,
                        'lastDownCause' => $ont->last_down_cause,
                    ];
                })->values()->all();
            }
            unset($port);
        }
        unset($slotScan);

        return $scan;
    }

    /**
     * Return the latest persisted port snapshots for initial load and Reverb resync.
     */
    public function networkPorts(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'olt_id' => [
                'required',
                'integer',
                Rule::exists('olts', 'id')->where(fn ($query) => $query
                    ->where('is_active', true)
                    ->where('ssh_enabled', true)),
            ],
            'frame' => ['required', 'integer', 'min:0', 'max:15'],
        ]);

        $oltId = (int) $filters['olt_id'];
        $frame = (int) $filters['frame'];
        $snapshots = OltPortSnapshot::query()
            ->where('olt_id', $oltId)
            ->where('frame', $frame)
            ->orderBy('slot')
            ->orderBy('port')
            ->get(['olt_id', 'frame', 'slot', 'port', 'total_ont', 'online', 'offline', 'los', 'dying_gasp', 'state', 'scanned_at']);

        $positions = $snapshots->map(fn ($port) => [
            'olt_id' => $oltId, 'frame' => $frame, 'slot' => $port->slot, 'port' => $port->port,
        ]);
        $descriptions = OltPortDescription::forPositions($positions);
        $coverage = OltPortCoverageSnapshot::query()
            ->where('olt_id', $oltId)
            ->where('frame', $frame)
            ->get()
            ->keyBy(fn (OltPortCoverageSnapshot $item): string => $item->slot.':'.$item->port);
        $coverageSubAreaLinks = DB::table('olt_port_coverage_sub_areas as link')
            ->join('olt_port_coverage_snapshots as snapshot', 'snapshot.id', '=', 'link.olt_port_coverage_snapshot_id')
            ->where('snapshot.olt_id', $oltId)
            ->where('snapshot.frame', $frame)
            ->get(['snapshot.slot', 'snapshot.port', 'link.billing_sub_area_id'])
            ->groupBy(fn ($row) => $row->slot.':'.$row->port);
        $coverageSubAreaIds = $coverageSubAreaLinks->flatten(1)->pluck('billing_sub_area_id')->unique()->values();
        $coverageSubAreas = $coverageSubAreaIds->isEmpty()
            ? collect()
            : DB::connection('billing')->table('tbl_area_sub as sa')
                ->leftJoin('tbl_area as a', 'a.id', '=', 'sa.area_id')
                ->whereIn('sa.id', $coverageSubAreaIds)
                ->get(['sa.id', 'sa.sub_area_name', 'sa.area_id', 'a.area_name'])
                ->keyBy('id');
        $health = OntSnapshot::query()
            ->where('olt_id', $oltId)->where('frame', $frame)
            ->get(['slot', 'port', 'ont_id', 'run_state', 'last_down_time', 'last_down_cause'])
            ->groupBy(fn ($ont) => $ont->slot.':'.$ont->port);

        $data = $snapshots->map(function (OltPortSnapshot $port) use ($oltId, $frame, $descriptions, $health, $coverage, $coverageSubAreaLinks, $coverageSubAreas): array {
            $coverageRow = $coverage->get($port->slot.':'.$port->port);
            $latestDown = $health->get($port->slot.':'.$port->port, collect())
                ->filter(fn ($ont) => strtolower((string) $ont->run_state) === 'offline')
                ->sortByDesc(function ($ont): int {
                    try {
                        return $ont->last_down_time
                            ? (\Carbon\Carbon::createFromFormat('d-m-Y H:i:s', $ont->last_down_time)?->timestamp ?? 0)
                            : 0;
                    } catch (\Throwable) {
                        return 0;
                    }
                })->first();
            return [
                'olt_id' => $oltId, 'frame' => $frame, 'slot' => (int) $port->slot, 'port' => (int) $port->port,
                'total_ont' => (int) $port->total_ont, 'online' => (int) $port->online,
                'offline' => max(0, (int) $port->total_ont - (int) $port->online), 'los' => (int) $port->los,
                'dying_gasp' => (int) $port->dying_gasp,
                'state' => (int) $port->online > 0 ? 'online' : ((int) $port->total_ont > 0 ? 'offline' : 'inactive'),
                'scanned_at' => $port->scanned_at?->toIso8601String(),
                'description' => $descriptions->get(OltPortDescription::positionKey($oltId, $frame, $port->slot, $port->port)),
                'total_customer' => (int) ($coverageRow?->total_customer ?? 0),
                'branches' => $coverageRow?->branches,
                'cities' => $coverageRow?->cities,
                'kelurahans' => $coverageRow?->kelurahans,
                'areas' => $coverageRow?->areas,
                'sub_areas' => $coverageRow?->sub_areas,
                'sub_area_ids' => ($coverageSubAreaLinks->get($port->slot.':'.$port->port, collect()))
                    ->pluck('billing_sub_area_id')->map(fn ($id) => (int) $id)->values()->all(),
                'sub_area_items' => ($coverageSubAreaLinks->get($port->slot.':'.$port->port, collect()))
                    ->map(fn ($link) => $coverageSubAreas->get($link->billing_sub_area_id))
                    ->filter()
                    ->map(fn ($subArea) => [
                        'id' => (int) $subArea->id,
                        'name' => $subArea->sub_area_name,
                        'area_id' => (int) $subArea->area_id,
                        'area_name' => $subArea->area_name,
                    ])->values()->all(),
                'last_down_ont' => $latestDown?->ont_id,
                'last_down_time' => $latestDown?->last_down_time,
                'last_down_cause' => $latestDown?->last_down_cause,
            ];
        });

        return response()->json(['data' => $data, 'synced_at' => now()->toIso8601String()]);
    }

    /*
    |--------------------------------------------------------------------------
    | ONT LOOKUP PAGE
    |--------------------------------------------------------------------------
    */

    public function ontLookup(): View
    {
        return view('dashboard.ont-lookup', [
            'olts' => \App\Models\Olt::where('is_active', true)->orderBy('name')->get(['name']),
            'id' => null,
            'result' => null,
            'error' => null,
        ]);
    }


}
