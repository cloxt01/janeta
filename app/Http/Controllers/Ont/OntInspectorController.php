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

class OntInspectorController extends Controller
{
    private const SORTABLE = [
        'customer_name', 'customer_id', 'serial_number', 'ont_vendor',
        'ont_model', 'run_state', 'distance_m', 'ont_rx_power_dbm', 'ont_tx_power_dbm', 'last_scraped_at',
    ];

    public function index(Request $request)
    {
        $total = OntSnapshot::count();
        $online = OntSnapshot::whereRaw('LOWER(run_state) = ?', ['online'])->count();
        $offline = OntSnapshot::whereRaw("LOWER(COALESCE(run_state, '')) <> ?", ['online'])->count();
        $dyingGasp = OntSnapshot::query()
            ->whereRaw('LOWER(run_state) = ?', ['offline'])
            ->whereRaw("LOWER(COALESCE(last_down_cause, '')) REGEXP ?", ['dying[[:space:]-]*gasp'])
            ->count();
        $lastScrape = OntSnapshot::max('last_scraped_at');

        $vendorStats = OntSnapshot::selectRaw('ont_vendor as k, COUNT(*) as c')
            ->groupBy('ont_vendor')->orderByDesc('c')->get();

        $modelStats = OntSnapshot::selectRaw('ont_vendor as vendor, ont_model as model, COUNT(*) as c')
            ->groupBy('ont_vendor', 'ont_model')->orderByDesc('c')->get();

        $with = ['olt:id,name'];
        $onts = $this->filteredOnts($request, $with);
        $this->attachPortDescriptions($onts);

        return view('dashboard.ont-inspector', [
            'total' => $total,
            'online' => $online,
            'offline' => $offline,
            'dyingGasp' => $dyingGasp,
            'lastScrape' => $lastScrape,
            'vendorStats' => $vendorStats,
            'modelStats' => $modelStats,
            'onts' => $onts,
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
                'name' => $ont->customer_name ?: $ont->serial_number,
                'customer_id' => $ont->customer_id ?: $ont->serial_number,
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
                'last_down_cause' => $ont->last_down_cause,
                'distance_m' => $ont->distance_m,
                'ont_rx_power_dbm' => $ont->ont_rx_power_dbm,
                'ont_tx_power_dbm' => $ont->ont_tx_power_dbm,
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

    public function remoteFromLookup(Request $request, AuditController $auditController)
    {
        $data = $request->validate([
            'ip' => ['required', 'ip', 'ipv4'],
            'serial_number' => ['nullable', 'string', 'max:32'],
            'customer_id' => ['nullable', 'string', 'max:100'],
        ]);

        $portalUrl = OntRemotePortalUrl::forIp($data['ip']);
        abort_if($portalUrl === null, 404);

        $auditController->audit(
            $request,
            'ont.remote',
            sprintf(
                'Membuka portal remote ONT %s melalui IP WAN %s.',
                $data['customer_id'] ?: ($data['serial_number'] ?: 'hasil ONT Lookup'),
                $data['ip']
            )
        );

        return redirect()->away($portalUrl);
    }

    private function filteredOnts(Request $request, array $with)
    {
        $sort = in_array($request->query('sort'), self::SORTABLE, true)
            ? $request->query('sort')
            : 'last_scraped_at';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        return OntSnapshot::with($with)
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.$request->query('q').'%';
                $q->where(fn ($w) => $w
                    ->where('customer_name', 'like', $term)
                    ->orWhere('customer_id', 'like', $term)
                    ->orWhere('serial_number', 'like', $term)
                    ->orWhere('description', 'like', $term));
            })
            ->when($request->filled('vendor'), fn ($q) => $q->where('ont_vendor', $request->query('vendor')))
            ->when($request->filled('model'), fn ($q) => $q->where('ont_model', $request->query('model')))
            ->when($request->filled('olt'), fn ($q) => $q->where('olt_id', $request->query('olt')))
            ->when($request->query('state') === 'online', fn ($q) => $q->whereRaw('LOWER(run_state) = ?', ['online']))
            ->when($request->query('state') === 'offline', fn ($q) => $q->where(fn ($w) => $w
                ->whereNull('run_state')->orWhereRaw('LOWER(run_state) <> ?', ['online'])))
            ->orderByRaw("{$sort} IS NULL")
            ->orderBy($sort, $dir)
            ->paginate(25)
            ->withQueryString();
    }
}
