<?php

namespace App\Http\Controllers;

use App\Models\Olt;
use App\Models\OntSnapshot;
use App\Models\OntSnapshotHistory;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class CustomerIntelligenceController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $customerIds = collect();

        if ($search !== '') {
            $billing = DB::connection('billing')->table('tbl_customers')
                ->where(function ($query) use ($search): void {
                    $term = '%'.$search.'%';
                    $query->where('customer_id', 'like', $term)
                        ->orWhere('fullname', 'like', $term)
                        ->orWhere('phonenumber', 'like', $term)
                        ->orWhere('username', 'like', $term);
                })
                ->limit(500)
                ->pluck('customer_id');

            $customerIds = $customerIds->merge($billing);

            $customerIds = $customerIds->merge(
                DB::connection('billing')->table('ont')
                    ->where('serial_number', 'like', '%'.$search.'%')
                    ->pluck('customer_id')
            );

            $customerIds = $customerIds->merge(
                OntSnapshot::query()->where('serial_number', 'like', '%'.$search.'%')
                    ->whereNotNull('customer_id')->pluck('customer_id')
            );

            $customerIds = $customerIds->merge(
                OntSnapshotHistory::query()->where('serial_number', 'like', '%'.$search.'%')
                    ->whereNotNull('customer_id')->pluck('customer_id')
            );

            $customerIds = $customerIds->merge(
                DB::table('customer_downtime_histories')
                    ->where('serial_number', 'like', '%'.$search.'%')
                    ->whereNotNull('customer_id')->pluck('customer_id')
            );

            $customerIds = $customerIds->filter()->map(fn ($id) => (string) $id)->unique()->values();
        }

        $customersQuery = DB::connection('billing')->table('tbl_customers as c')
            ->leftJoin('tbl_customer_category as category', 'category.id', '=', 'c.customer_category_id')
            ->leftJoin('tbl_area as area', 'area.id', '=', 'c.area_id')
            ->leftJoin('hris_branch as branch', DB::raw('branch.id'), '=', DB::raw('COALESCE(NULLIF(c.branch_id, 0), NULLIF(area.id_branch, 0))'))
            ->leftJoin('tbl_area_sub as sub_area', 'sub_area.id', '=', 'c.sub_area_id')
            ->leftJoin('tbl_city as city', 'city.id', '=', 'area.id_city')
            ->leftJoin('tbl_kelurahan as kelurahan', DB::raw('kelurahan.id'), '=', DB::raw('COALESCE(NULLIF(c.kelurahan_id, 0), NULLIF(area.id_kelurahan, 0))'))
            ->select([
                'c.customer_id', 'c.fullname', 'c.status_customer', 'c.phonenumber',
                'c.address', 'c.username', 'c.area_id', 'c.sub_area_id', 'c.branch_id',
                'c.kelurahan_id',
                'area.area_name', 'branch.branch_name', 'sub_area.sub_area_name',
                'city.city_name', 'kelurahan.kelurahan_name',
            ])
            ->when($search !== '', function ($query) use ($search, $customerIds): void {
                $term = '%'.$search.'%';
                $query->where(function ($nested) use ($term, $customerIds): void {
                    $nested->where('customer_id', 'like', $term)
                        ->orWhere('fullname', 'like', $term)
                        ->orWhere('phonenumber', 'like', $term)
                        ->orWhere('username', 'like', $term);

                    if ($customerIds->isNotEmpty()) {
                        $nested->orWhereIn('customer_id', $customerIds);
                    }
                });
            });

        $customers = $customersQuery
            ->orderBy('fullname')
            ->paginate(20)
            ->withQueryString();

        $statusCounts = DB::connection('billing')->table('tbl_customers')
            ->selectRaw('status_customer, COUNT(*) as total')
            ->groupBy('status_customer')
            ->pluck('total', 'status_customer');

        return view('dashboard.customers.index', [
            'customers' => $customers,
            'search' => $search,
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * Lightweight network health summary from stored snapshots (no live OLT scan).
     */
    public function health(?string $customerId = null)
    {
        $customerId = $customerId ?? request()->query('customer_id');

        if ($customerId !== null) {
            abort_unless(is_string($customerId) && $customerId !== '', 422);
            $exists = DB::connection('billing')->table('tbl_customers')
                ->where('customer_id', $customerId)->exists();
            abort_unless($exists, 404);
        }

        $query = OntSnapshot::query();
        if ($customerId !== null) {
            $query->where('customer_id', $customerId);
        }

        $states = $query->selectRaw('LOWER(run_state) as state, COUNT(*) as total')
            ->groupByRaw('LOWER(run_state)')->pluck('total', 'state');

        return response()->json([
            'customer_id' => $customerId,
            'total' => (int) $states->sum(),
            'online' => (int) ($states['online'] ?? 0),
            'offline' => (int) ($states['offline'] ?? 0),
            'states' => $states->map(fn ($count) => (int) $count),
        ]);
    }

    public function revealPppoeCredentials(string $customerId)
    {
        $customer = DB::connection('billing')->table('tbl_customers')
            ->where('customer_id', $customerId)
            ->first(['customer_id']);

        abort_unless($customer, 404);

        $account = DB::connection('billing')->table('tbl_prepaid_users')
            ->where('customer_id', $customerId)
            ->whereRaw('UPPER(type) = ?', ['PPPOE'])
            ->orderByDesc('id')
            ->first(['username', 'password', 'status', 'registration_date', 'expiration']);

        abort_unless($account, 404, 'Akun PPPoE tidak ditemukan.');

        // Catat akses tanpa pernah menulis kredensial ke log.
        Log::notice('PPPoE credentials revealed from Customer Intelligence', [
            'actor_id' => request()->user()?->id,
            'customer_id' => $customerId,
        ]);

        return response()->json([
            'username' => $account->username,
            'password' => $account->password,
            'status' => $account->status,
            'registration_date' => $account->registration_date,
            'expiration' => $account->expiration,
        ]);
    }

    public function show(string $customerId): View
    {
        $customer = DB::connection('billing')->table('tbl_customers as c')
            ->leftJoin('tbl_customer_category as category', 'category.id', '=', 'c.customer_category_id')
            ->leftJoin('tbl_area as area', 'area.id', '=', 'c.area_id')
            ->leftJoin('hris_branch as branch', DB::raw('branch.id'), '=', DB::raw('COALESCE(NULLIF(c.branch_id, 0), NULLIF(area.id_branch, 0))'))
            ->leftJoin('tbl_area_sub as sub_area', 'sub_area.id', '=', 'c.sub_area_id')
            ->leftJoin('tbl_city as city', 'city.id', '=', 'area.id_city')
            ->leftJoin('tbl_kelurahan as kelurahan', DB::raw('kelurahan.id'), '=', DB::raw('COALESCE(NULLIF(c.kelurahan_id, 0), NULLIF(area.id_kelurahan, 0))'))
            ->where('c.customer_id', $customerId)
            ->first([
                'c.customer_id', 'c.fullname', 'c.status_customer', 'c.address',
                'c.phonenumber', 'c.area_id', 'c.kelurahan_id',
                'c.sub_area_id', 'c.branch_id',
                'c.grouping_id', 'c.addon_id', 'c.created_at',
                'category.category_name as customer_category_name',
                'area.area_name', 'branch.branch_name', 'sub_area.sub_area_name',
                'city.city_name', 'kelurahan.kelurahan_name',
            ]);

        abort_unless($customer, 404);

        $billingOnts = DB::connection('billing')->table('ont')
            ->where('customer_id', $customerId)
            ->orderByDesc('fetched_at')
            ->get();

        $currentOnts = OntSnapshot::query()
            ->with('olt:id,name')
            ->where('customer_id', $customerId)
            ->orderByDesc('last_scraped_at')
            ->get();

        $ontHistories = OntSnapshotHistory::query()
            ->with('olt:id,name')
            ->where(function ($query) use ($customerId): void {
                $query->where('customer_id', $customerId)
                    ->orWhereRaw(
                        "JSON_UNQUOTE(JSON_EXTRACT(snapshot_data, '$.customer_id')) = ?",
                        [$customerId]
                    );
            })
            ->orderByDesc('removed_at')
            ->get();

        $downtimes = DB::table('customer_downtime_histories')
            ->where('customer_id', $customerId)
            ->orderByDesc('down_at')
            ->limit(100)
            ->get();

        $incidents = DB::table('incident_customers')
            ->join('incidents', 'incidents.id', '=', 'incident_customers.incident_id')
            ->leftJoin('olts', 'olts.id', '=', 'incident_customers.olt_id')
            ->where('incident_customers.customer_id', $customerId)
            ->orderByDesc('incident_customers.down_at')
            ->limit(100)
            ->get([
                'incident_customers.*',
                'incidents.started_at as incident_started_at',
                'incidents.resolved_at as incident_resolved_at',
                'olts.name as olt_name',
            ]);

        $provisionLogs = DB::table('olt_provision_logs')
            ->leftJoin('olts', 'olts.id', '=', 'olt_provision_logs.olt_id')
            ->where('olt_provision_logs.customer_id', $customerId)
            ->orderByDesc('olt_provision_logs.created_at')
            ->limit(100)
            ->get([
                'olt_provision_logs.*',
                'olts.name as olt_name',
            ]);

        $knownSerials = collect()
            ->merge($billingOnts->pluck('serial_number'))
            ->merge($currentOnts->pluck('serial_number'))
            ->merge($ontHistories->pluck('serial_number'))
            ->filter()->unique()->values();

        $totalDowntimeSeconds = (int) $downtimes->sum(fn ($row) => (int) ($row->duration_seconds ?? 0));
        $ongoingDowntimes = $downtimes->where('status', 'ONGOING')->count();

        $hasOnlineOnt = $currentOnts->contains(
            fn (OntSnapshot $ont): bool => strtolower((string) $ont->run_state) === 'online'
        );
        $operationalInsight = null;
        if (strcasecmp((string) $customer->status_customer, 'Dismantle') === 0 && $hasOnlineOnt) {
            $operationalInsight = 'Status Billing Dismantle, tetapi ONT masih online. Verifikasi apakah modem sudah benar-benar ditarik.';
        } elseif (strcasecmp((string) $customer->status_customer, 'Dismantle') === 0 && $currentOnts->isEmpty() && $ontHistories->isNotEmpty()) {
            $operationalInsight = 'Pelanggan Dismantle dan ONT sudah tidak ditemukan pada snapshot aktif. Verifikasi proses penarikan perangkat dan pembaruan data OLT.';
        } elseif (strcasecmp((string) $customer->status_customer, 'Active') === 0 && $currentOnts->isEmpty() && $ontHistories->isNotEmpty()) {
            $operationalInsight = 'Status Billing masih Active, tetapi ONT tidak ditemukan pada snapshot aktif. Periksa kondisi OLT, port, dan status layanan.';
        } elseif ($ongoingDowntimes > 0) {
            $operationalInsight = 'Masih terdapat downtime yang berstatus ONGOING dan belum tercatat pulih.';
        }

        // Satu baris per serial number: snapshot aktif selalu menang atas arsip lama.
        $lifecycleBySerial = collect();

        foreach ($ontHistories->sortByDesc('removed_at') as $history) {
            $serial = strtoupper(trim((string) $history->serial_number));
            if ($serial === '' || $lifecycleBySerial->has($serial)) {
                continue;
            }

            $data = $history->snapshot_data ?? [];
            $lifecycleBySerial->put($serial, (object) [
                'type' => 'archived',
                'status_label' => 'Diarsipkan',
                'serial_number' => $history->serial_number,
                'model' => $data['ont_model'] ?? null,
                'vendor' => $data['ont_vendor'] ?? null,
                'run_state' => $history->run_state ?? ($data['run_state'] ?? null),
                'olt_name' => $history->olt?->name,
                'frame' => $history->frame,
                'slot' => $history->slot,
                'port' => $history->port,
                'ont_id' => $history->ont_id,
                'last_seen_at' => $history->last_seen_at ?? ($data['last_scraped_at'] ?? $history->removed_at),
                'archived_at' => $history->removed_at,
                'reason' => $history->reason,
                'rx_power' => $data['ont_rx_power_dbm'] ?? null,
                'tx_power' => $data['ont_tx_power_dbm'] ?? null,
            ]);
        }

        foreach ($currentOnts as $ont) {
            $serial = strtoupper(trim((string) $ont->serial_number));
            if ($serial === '') {
                continue;
            }

            $lifecycleBySerial->put($serial, (object) [
                'type' => 'current',
                'status_label' => 'Aktif di OLT',
                'serial_number' => $ont->serial_number,
                'model' => $ont->ont_model,
                'vendor' => $ont->ont_vendor,
                'run_state' => $ont->run_state,
                'olt_name' => $ont->olt?->name,
                'frame' => $ont->frame,
                'slot' => $ont->slot,
                'port' => $ont->port,
                'ont_id' => $ont->ont_id,
                'last_seen_at' => $ont->last_scraped_at,
                'archived_at' => null,
                'reason' => null,
                'rx_power' => $ont->ont_rx_power_dbm,
                'tx_power' => $ont->ont_tx_power_dbm,
            ]);
        }

        $lifecycle = $lifecycleBySerial->values()->sortByDesc('last_seen_at')->values();

        $healthScore = DB::connection('mysql')->table('customer_health_scores')
            ->where('customer_id', $customerId)->orderByDesc('score_date')->first();
        $healthTrend = DB::connection('mysql')->table('customer_health_scores')
            ->where('customer_id', $customerId)->orderByDesc('score_date')->limit(30)->get()->reverse()->values();

        return view('dashboard.customers.show', [
            'healthScore' => $healthScore, 'healthTrend' => $healthTrend,
            'customer' => $customer,
            'billingOnts' => $billingOnts,
            'currentOnts' => $currentOnts,
            'ontHistories' => $ontHistories,
            'downtimes' => $downtimes,
            'incidents' => $incidents,
            'provisionLogs' => $provisionLogs,
            'knownSerials' => $knownSerials,
            'lifecycle' => $lifecycle,
            'totalDowntimeSeconds' => $totalDowntimeSeconds,
            'ongoingDowntimes' => $ongoingDowntimes,
            'operationalInsight' => $operationalInsight,
            'canViewPppoeCredentials' => request()->user()?->hasPermission('customer-360.pppoe-credentials.view') ?? false,
        ]);
    }
}
