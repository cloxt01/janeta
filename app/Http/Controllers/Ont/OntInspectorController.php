<?php

namespace App\Http\Controllers\Ont;

use App\Http\Controllers\AuditController;
use App\Http\Controllers\Controller;
use App\Models\Olt;
use App\Models\OltPortDescription;
use App\Models\OntSnapshot;
use App\Support\OntRemotePortalUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/*
 * Route (routes/web.php, di dalam group dashboard/auth):
 *
 *   Route::get('/dashboard/tools/ont-inspector', [OntInspectorController::class, 'index'])
 *       ->name('tools.ont-inspector');
 *
 * Menu sidebar > Tools:
 *   <a href="{{ route('dashboard.ont-inspector') }}">ONT Inspector</a>
 *
 * View: resources/views/dashboard/ont-inspector.blade.php
 * View detail memakai route 'dashboard.ont.show'.
 */
class OntInspectorController extends Controller
{
    private const SORTABLE = [
        'customer_name', 'ont_vendor', 'run_state', 'ont_rx_power_dbm',
        'cpu_percent', 'memory_percent', 'temperature_c', 'last_scraped_at',
    ];

    public function index(Request $request)
    {
        $total = OntSnapshot::count();
        $online = OntSnapshot::whereRaw('LOWER(run_state) = ?', ['online'])->count();
        $rxBad = OntSnapshot::whereNotNull('ont_rx_power_dbm')
            ->where(fn ($q) => $q->where('ont_rx_power_dbm', '<', -27)->orWhere('ont_rx_power_dbm', '>', -8))
            ->count();
        $cpuHigh = OntSnapshot::where('cpu_percent', '>=', 80)->count();
        $memoryHigh = OntSnapshot::where('memory_percent', '>=', 80)->count();
        $lastScrape = OntSnapshot::max('last_scraped_at');

        // Distribusi brand & model
        $vendorStats = OntSnapshot::selectRaw('ont_vendor as k, COUNT(*) as c')
            ->groupBy('ont_vendor')->orderByDesc('c')->get();

        $modelStats = OntSnapshot::selectRaw('ont_vendor as vendor, ont_model as model, COUNT(*) as c')
            ->groupBy('ont_vendor', 'ont_model')->orderByDesc('c')->get();

        // Papan peringkat (5 teratas)
        $with = ['olt:id,name'];
        $topCpu = OntSnapshot::with($with)->whereNotNull('cpu_percent')->orderByDesc('cpu_percent')->limit(10)->get();
        $topMem = OntSnapshot::with($with)->whereNotNull('memory_percent')->orderByDesc('memory_percent')->limit(10)->get();
        $worstRx = OntSnapshot::with($with)->whereNotNull('ont_rx_power_dbm')->orderBy('ont_rx_power_dbm')->limit(10)->get();
        $hottest = OntSnapshot::with($with)->whereNotNull('temperature_c')->orderByDesc('temperature_c')->limit(10)->get();

        // Sebaran nilai (histogram). Batas bucket sejajar dengan ambang warna di view.
        $hist = [
            'rx' => $this->histogram('ont_rx_power_dbm', [-35, -30, -27, -25, -20, -15, -8]),
            'cpu' => $this->histogram('cpu_percent', [20, 40, 60, 70, 80, 90]),
            'mem' => $this->histogram('memory_percent', [20, 40, 60, 70, 80, 90]),
            'temp' => $this->histogram('temperature_c', [30, 40, 50, 60, 65, 80]),
        ];

        $onts = $this->filteredOnts($request, $with);
        $this->attachPortDescriptions($onts);

        return view('dashboard.ont-inspector', [
            'total' => $total, 'online' => $online, 'rxBad' => $rxBad, 'cpuHigh' => $cpuHigh,
            'lastScrape' => $lastScrape,
            'vendorStats' => $vendorStats, 'modelStats' => $modelStats,
            'topCpu' => $topCpu, 'topMem' => $topMem, 'worstRx' => $worstRx, 'hottest' => $hottest,
            'onts' => $onts, 'hist' => $hist,
            'vendorOptions' => $vendorStats->pluck('k')->filter()->values(),
            'oltOptions' => Olt::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $onts = $this->filteredOnts($request, ['olt:id,name']);
        $this->attachPortDescriptions($onts);

        return response()->json([
            'data' => $onts->getCollection()->map(fn (OntSnapshot $ont) => [
                'name' => $ont->customer_name ?: ($ont->serial_text ?: $ont->serial_number),
                'customer_id' => $ont->customer_id ?: $ont->serial_number,
                'wan_ip_address' => $request->user()?->hasPermission('ont.remote') ? $ont->wan_ip_address : null,
                'remote_url' => $request->user()?->hasPermission('ont.remote')
                    && OntRemotePortalUrl::forIp($ont->wan_ip_address)
                    ? route('dashboard.ont.remote', $ont)
                    : null,
                'detail_url' => route('dashboard.ont.show', $ont),
                'olt_name' => $ont->olt?->name ?? '—',
                'frame' => $ont->frame,
                'slot' => $ont->slot,
                'port' => $ont->port,
                'port_description' => $ont->port_description,
                'ont_id' => $ont->ont_id,
                'vendor' => $ont->ont_vendor,
                'model' => $ont->ont_model,
                'run_state' => $ont->run_state,
                'rx' => $ont->ont_rx_power_dbm,
                'cpu' => $ont->cpu_percent,
                'memory' => $ont->memory_percent,
                'temperature' => $ont->temperature_c,
                'updated' => $ont->last_scraped_at?->diffForHumans(),
            ])->values(),
            'meta' => [
                'current_page' => $onts->currentPage(),
                'last_page' => $onts->lastPage(),
                'per_page' => $onts->perPage(),
                'total' => $onts->total(),
                'from' => $onts->firstItem(),
                'to' => $onts->lastItem(),
            ],
        ]);
    }

    private function attachPortDescriptions(LengthAwarePaginator $onts): void
    {
        $rows = $onts->getCollection();
        $descriptions = OltPortDescription::forPositions($rows);

        foreach ($rows as $ont) {
            $ont->setAttribute(
                'port_description',
                $descriptions->get(OltPortDescription::positionKey(
                    $ont->olt_id,
                    $ont->frame,
                    $ont->slot,
                    $ont->port
                ))
            );
        }
    }

    public function remote(Request $request, OntSnapshot $snapshot, AuditController $auditController)
    {
        $portalUrl = OntRemotePortalUrl::forIp($snapshot->wan_ip_address);
        abort_if($portalUrl === null, 404);

        $auditController->audit(
            $request,
            'ont.remote',
            sprintf(
                'Membuka portal remote ONT %s melalui IP WAN %s.',
                $snapshot->customer_name ?: $snapshot->serial_number,
                $snapshot->wan_ip_address
            ),
            $snapshot
        );

        return redirect()->away($portalUrl);
    }

    private function filteredOnts(Request $request, array $with)
    {
        $sort = in_array($request->query('sort'), self::SORTABLE, true) ? $request->query('sort') : 'cpu_percent';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        return OntSnapshot::with($with)
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->query('q').'%';
                $q->where(fn ($w) => $w
                    ->where('customer_name', 'like', $term)
                    ->orWhere('customer_id', 'like', $term)
                    ->orWhere('serial_number', 'like', $term)
                    ->orWhere('serial_text', 'like', $term)
                    ->orWhere('ip_address', 'like', $term));
            })
            ->when($request->filled('vendor'), fn ($q) => $q->where('ont_vendor', $request->query('vendor')))
            ->when($request->filled('model'), fn ($q) => $q->where('ont_model', $request->query('model')))
            ->when($request->filled('olt'), fn ($q) => $q->where('olt_id', $request->query('olt')))
            ->when($request->query('state') === 'online', fn ($q) => $q->whereRaw('LOWER(run_state) = ?', ['online']))
            ->when($request->query('state') === 'offline', fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('run_state')->orWhereRaw('LOWER(run_state) <> ?', ['online'])))
            ->when($request->query('issue') === 'rx', fn ($q) => $q->whereNotNull('ont_rx_power_dbm')
                ->where(fn ($w) => $w->where('ont_rx_power_dbm', '<', -27)->orWhere('ont_rx_power_dbm', '>', -8)))
            ->when($request->query('issue') === 'cpu', fn ($q) => $q->where('cpu_percent', '>=', 80))
            ->orderByRaw("{$sort} IS NULL") // nilai kosong selalu di bawah
            ->orderBy($sort, $dir)
            ->paginate(25)
            ->withQueryString();
    }

    /**
     * Hitung jumlah ONT per rentang nilai dengan satu query.
     * $edges diurutkan naik. Bucket: (<e0), [e0,e1), ..., (>=en).
     */
    private function histogram(string $col, array $edges): array
    {
        $n = count($edges);
        $select = [];
        $meta = [];

        for ($i = 0; $i <= $n; $i++) {
            $lo = $i === 0 ? null : $edges[$i - 1];
            $hi = $i === $n ? null : $edges[$i];

            $cond = match (true) {
                $lo === null => "{$col} < {$hi}",
                $hi === null => "{$col} >= {$lo}",
                default => "{$col} >= {$lo} AND {$col} < {$hi}",
            };
            $select[] = "SUM(CASE WHEN {$cond} THEN 1 ELSE 0 END) AS b{$i}";

            $meta[$i] = [
                'lo' => $lo,
                'hi' => $hi,
                'label' => match (true) {
                    $lo === null => "< {$hi}",
                    $hi === null => "≥ {$lo}",
                    default => "{$lo} – {$hi}",
                },
            ];
        }

        $row = OntSnapshot::whereNotNull($col)->selectRaw(implode(', ', $select))->first();

        return array_map(
            fn ($i) => $meta[$i] + ['count' => (int) ($row->{"b{$i}"} ?? 0)],
            range(0, $n)
        );
    }
}
