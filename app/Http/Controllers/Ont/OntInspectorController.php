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
use Illuminate\Support\Facades\DB;

class OntInspectorController extends Controller
{
    private const BILLING_STATUSES = [
        'Active',
        'Dismantle',
        'Registered',
        'Not registered in any plan',
        'Expired',
        'Terminated',
    ];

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
        $los = OntSnapshot::query()
            ->whereRaw('LOWER(run_state) = ?', ['offline'])
            ->whereRaw("LOWER(COALESCE(last_down_cause, '')) REGEXP ?", ['(^|[^a-z])(los|losi|lofi|lob|lobi)([^a-z]|$)'])
            ->count();
        $unknown = OntSnapshot::query()
            ->where(fn ($q) => $q->whereNull('run_state')->orWhere('run_state', ''))
            ->count();
        $normalOffline = max(0, $offline - $dyingGasp - $los - $unknown);
        $statusStats = collect([
            (object) ['k' => 'Online', 'state' => 'online', 'c' => $online],
            (object) ['k' => 'Offline', 'state' => 'offline', 'c' => $normalOffline],
            (object) ['k' => 'LOS', 'state' => 'los', 'c' => $los],
            (object) ['k' => 'Dying Gasp', 'state' => 'dying_gasp', 'c' => $dyingGasp],
            (object) ['k' => 'Unknown', 'state' => 'unknown', 'c' => $unknown],
        ]);
        $lastScrape = OntSnapshot::max('last_scraped_at');

        $vendorStats = OntSnapshot::selectRaw('ont_vendor as k, COUNT(*) as c')
            ->groupBy('ont_vendor')->orderByDesc('c')->get();

        $modelStats = OntSnapshot::selectRaw('ont_vendor as vendor, ont_model as model, COUNT(*) as c')
            ->groupBy('ont_vendor', 'ont_model')->orderByDesc('c')->get();

        // RX average is calculated from online ONTs with a valid optical reading only.
        $vendorRxStats = OntSnapshot::query()
            ->whereRaw('LOWER(run_state) = ?', ['online'])
            ->whereNotNull('ont_rx_power_dbm')
            ->selectRaw('ont_vendor as vendor, COUNT(*) as samples, AVG(ont_rx_power_dbm) as avg_rx, MIN(ont_rx_power_dbm) as min_rx, MAX(ont_rx_power_dbm) as max_rx')
            ->groupBy('ont_vendor')->orderByRaw('AVG(ont_rx_power_dbm) ASC')->get();

        $modelRxStats = OntSnapshot::query()
            ->whereRaw('LOWER(run_state) = ?', ['online'])
            ->whereNotNull('ont_rx_power_dbm')
            ->selectRaw('ont_vendor as vendor, ont_model as model, COUNT(*) as samples, AVG(ont_rx_power_dbm) as avg_rx, MIN(ont_rx_power_dbm) as min_rx, MAX(ont_rx_power_dbm) as max_rx')
            ->groupBy('ont_vendor', 'ont_model')->orderByRaw('AVG(ont_rx_power_dbm) ASC')->get();

        $billingStats = $this->billingStats();
        $onts = $this->filteredOnts($request, ['olt:id,name']);
        $this->attachBillingCustomers($onts);
        $this->attachPortDescriptions($onts);

        return view('dashboard.ont-inspector', [
            'total' => $total,
            'online' => $online,
            'offline' => $offline,
            'dyingGasp' => $dyingGasp,
            'statusStats' => $statusStats,
            'lastScrape' => $lastScrape,
            'vendorStats' => $vendorStats,
            'modelStats' => $modelStats,
            'vendorRxStats' => $vendorRxStats,
            'modelRxStats' => $modelRxStats,
            'billingStats' => $billingStats,
            'billingStatuses' => self::BILLING_STATUSES,
            'onts' => $onts,
            'vendorOptions' => $vendorStats->pluck('k')->filter()->values(),
            'oltOptions' => Olt::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $onts = $this->filteredOnts($request, ['olt:id,name']);
        $this->attachBillingCustomers($onts);
        $this->attachPortDescriptions($onts);

        return response()->json([
            'data' => $onts->getCollection()->map(fn (OntSnapshot $ont) => [
                'name' => $ont->billing_fullname ?: $ont->customer_name ?: $ont->serial_number,
                'customer_id' => $ont->customer_id ?: $ont->serial_number,
                'billing_status' => $ont->billing_status,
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

    private function billingStats()
    {
        try {
            return DB::connection('billing')
                ->table('tbl_customers')
                ->selectRaw('status_customer as status, COUNT(*) as total')
                ->groupBy('status_customer')
                ->pluck('total', 'status');
        } catch (\Throwable $e) {
            report($e);

            return collect();
        }
    }

    private function billingCustomerIds(?string $status = null, ?string $search = null): array
    {
        $query = DB::connection('billing')->table('tbl_customers')
            ->whereNotNull('customer_id')
            ->where('customer_id', '<>', '');

        if ($status !== null && $status !== '') {
            $query->where('status_customer', $status);
        }

        if ($search !== null && $search !== '') {
            $query->where('fullname', 'like', '%'.$search.'%');
        }

        return $query->pluck('customer_id')->map(fn ($id) => (string) $id)->all();
    }

    private function attachBillingCustomers(LengthAwarePaginator $onts): void
    {
        $customerIds = $onts->getCollection()->pluck('customer_id')->filter()->unique()->values();

        if ($customerIds->isEmpty()) {
            return;
        }

        try {
            $customers = DB::connection('billing')
                ->table('tbl_customers')
                ->select(['customer_id', 'fullname', 'status_customer'])
                ->whereIn('customer_id', $customerIds)
                ->get()
                ->keyBy(fn ($customer) => (string) $customer->customer_id);

            foreach ($onts->getCollection() as $ont) {
                $customer = $customers->get((string) $ont->customer_id);
                $ont->setAttribute('billing_fullname', $customer?->fullname);
                $ont->setAttribute('billing_status', $customer?->status_customer);
            }
        } catch (\Throwable $e) {
            report($e);

            foreach ($onts->getCollection() as $ont) {
                $ont->setAttribute('billing_fullname', null);
                $ont->setAttribute('billing_status', null);
            }
        }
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
        $billing = $request->query('billing');
        $search = trim((string) $request->query('q', ''));

        $query = OntSnapshot::with($with)
            ->when($search !== '', function ($q) use ($search) {
                $term = '%'.$search.'%';
                $q->where(function ($w) use ($term, $search) {
                    $w->where('customer_name', 'like', $term)
                        ->orWhere('customer_id', 'like', $term)
                        ->orWhere('serial_number', 'like', $term)
                        ->orWhere('description', 'like', $term);

                    try {
                        $billingIds = $this->billingCustomerIds(null, $search);
                        if ($billingIds !== []) {
                            $w->orWhereIn('customer_id', $billingIds);
                        }
                    } catch (\Throwable $e) {
                        report($e);
                    }
                });
            })
            ->when($request->filled('vendor'), fn ($q) => $q->where('ont_vendor', $request->query('vendor')))
            ->when($request->filled('model'), fn ($q) => $q->where('ont_model', $request->query('model')))
            ->when($request->filled('olt'), fn ($q) => $q->where('olt_id', $request->query('olt')));

        if (in_array($billing, self::BILLING_STATUSES, true)) {
            $ids = $this->billingCustomerIds($billing);
            $query->whereIn('customer_id', $ids);
        } elseif ($billing === 'unmatched') {
            $ids = $this->billingCustomerIds();
            if ($ids !== []) {
                $query->where(function ($q) use ($ids) {
                    $q->whereNull('customer_id')->orWhereNotIn('customer_id', $ids);
                });
            }
        }

        $state = $request->query('state');
        if ($state === 'online') {
            $query->whereRaw('LOWER(run_state) = ?', ['online']);
        } elseif ($state === 'offline') {
            $query->whereRaw('LOWER(COALESCE(run_state, \'\')) = ?', ['offline']);
        } elseif ($state === 'unknown') {
            $query->where(fn ($q) => $q->whereNull('run_state')->orWhere('run_state', ''));
        } elseif ($state === 'dying_gasp') {
            $query->whereRaw('LOWER(run_state) = ?', ['offline'])
                ->whereRaw("LOWER(COALESCE(last_down_cause, '')) REGEXP ?", ['dying[[:space:]-]*gasp']);
        } elseif ($state === 'los') {
            $query->whereRaw('LOWER(run_state) = ?', ['offline'])
                ->whereRaw("LOWER(COALESCE(last_down_cause, '')) REGEXP ?", ['\\b(los|losi|lofi|lob|lobi)\\b']);
        }

        return $query
            ->orderByRaw("{$sort} IS NULL")
            ->orderBy($sort, $dir)
            ->paginate(25)
            ->withQueryString();
    }
}
