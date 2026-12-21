@php
    $topologyDebugEnabled = request()->boolean('topology_debug');

    // Build one geographic dataset from the selected OLT scope. Snapshot-only; no SSH scan.
    $topologyPanelRows = collect($topologyPanels ?? []);
    $topologyOltSelection = (string) ($topologyOltSelection ?? 'all');
    $topologyScopeLabel = $topologyOltSelection === 'all'
        ? 'SEMUA OLT'
        : (optional(collect($monitorOlts ?? [])->firstWhere('id', (int) $topologyOltSelection))->name ?? 'OLT TERPILIH');
    $topologySlots = $topologyPanelRows
        ->filter(fn ($panel) => ! empty($panel['scan']))
        ->flatMap(fn ($panel) => collect(data_get($panel, 'scan.slots', []))->map(fn ($slotScan) => [
            ...$slotScan,
            'olt_id' => (int) data_get($panel, 'olt.id', data_get($panel, 'scan.olt_id', 0)),
            'olt_name' => data_get($panel, 'olt.name', data_get($panel, 'scan.olt', 'OLT')),
        ]));
    $topologyPorts = $topologySlots
        ->flatMap(fn ($slotScan) => collect($slotScan['ports'] ?? [])->map(fn ($port) => [
            ...$port,
            'slot' => $slotScan['slot'] ?? $port['slot'] ?? null,
            'olt_id' => $slotScan['olt_id'],
            'olt_name' => $slotScan['olt_name'],
        ]))
        ->filter(fn ($port) => isset($port['slot'], $port['port']))
        ->unique(fn ($port) => (int) $port['olt_id'].':'.(int) $port['slot'].'/'.(int) $port['port'])
        ->values();

    $zodiacSplit = fn ($value, $fallback) => collect(explode(',', (string) ($value ?? '')))
        ->map(fn ($item) => trim($item))->filter()->values()->all() ?: [$fallback];

    $zodiacAreaHierarchy = $topologyPorts
        ->flatMap(function ($port) use ($zodiacSplit) {
            return collect($zodiacSplit($port['coverage']['areas'] ?? null, 'Tanpa Area'))
                ->map(fn ($name) => ['name' => $name, 'port' => $port]);
        })
        ->groupBy('name')
        ->map(function ($areaItems, $areaName) use ($zodiacSplit) {
            $areaPorts = $areaItems->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? 0).':'.($port['slot'] ?? '').'/'.($port['port'] ?? ''));
            $kelurahans = $areaPorts->flatMap(function ($port) use ($zodiacSplit) {
                return collect($zodiacSplit($port['coverage']['kelurahans'] ?? null, 'Tanpa Kelurahan'))
                    ->map(fn ($name) => ['name' => $name, 'port' => $port]);
            })->groupBy('name')->map(function ($kelurahanItems, $kelurahanName) use ($zodiacSplit, $areaName) {
                $kelurahanPorts = $kelurahanItems->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? 0).':'.($port['slot'] ?? '').'/'.($port['port'] ?? ''));
                $subAreas = $kelurahanPorts->flatMap(function ($port) use ($zodiacSplit, $areaName) {
                    $allItems = collect($port['coverage']['subAreaItems'] ?? []);
                    $items = $allItems->filter(fn ($subArea) => empty($subArea['areaName']) || mb_strtoupper(trim($subArea['areaName'])) === mb_strtoupper(trim((string) $areaName)));
                    if ($allItems->isNotEmpty()) {
                        return $items->map(fn ($subArea) => [
                            'id' => (int) $subArea['id'],
                            'name' => $subArea['name'],
                            'port' => $port,
                        ]);
                    }

                    // Compatibility while old coverage rows are waiting for a resync.
                    return collect($zodiacSplit($port['coverage']['subAreas'] ?? null, 'Tanpa Sub-area'))
                        ->map(fn ($name) => ['id' => null, 'name' => $name, 'port' => $port]);
                })->groupBy(fn ($item) => $item['id'] ? 'id:'.$item['id'] : 'name:'.mb_strtoupper($item['name']))
                    ->map(fn ($items) => [
                        'id' => $items->first()['id'],
                        'name' => $items->first()['name'],
                        'ports' => $items->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? 0).':'.($port['slot'] ?? '').'/'.($port['port'] ?? ''))->values(),
                    ])->values();

                return ['name' => $kelurahanName, 'ports' => $kelurahanPorts->values(), 'subAreas' => $subAreas];
            })->values();

            return ['name' => $areaName, 'ports' => $areaPorts->values(), 'kelurahans' => $kelurahans];
        })->values();

    $areaCoordinateRows = \Illuminate\Support\Facades\Schema::hasTable('area_coordinates')
        ? \Illuminate\Support\Facades\DB::table('area_coordinates')
            ->select(['cluster_name', 'billing_sub_area_id', 'north_lat', 'south_lat', 'east_lon', 'west_lon', 'polygon_coordinates', 'source'])
            ->orderBy('cluster_name')->get()
        : collect();
    $billingSubAreas = collect();
    try {
        $billingSubAreaIds = $areaCoordinateRows->pluck('billing_sub_area_id')->filter()->unique()->values();
        if ($billingSubAreaIds->isNotEmpty()) {
            $billingSubAreas = \Illuminate\Support\Facades\DB::connection('billing')
                ->table('tbl_area_sub as sa')
                ->leftJoin('tbl_area as a', 'a.id', '=', 'sa.area_id')
                ->whereIn('sa.id', $billingSubAreaIds)
                ->get(['sa.id', 'sa.sub_area_name', 'sa.area_id', 'a.area_name'])
                ->keyBy('id');
        }
    } catch (\Throwable $exception) {
        report($exception);
    }
    // Resolve polygon-to-port membership using the persisted pivot first.
    // Legacy coverage rows without pivot links are matched by Billing sub-area name.
    $clusterPortKeys = collect();
    try {
        $clusterSubAreaIds = $areaCoordinateRows->pluck('billing_sub_area_id')
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();

        // The scan payload is the authoritative scope for the ports rendered below.
        // Prefer it over selector state so polygon coverage cannot be queried for a
        // different OLT/frame than the actual topology data.
        $clusterOltId = $topologyOltSelection === 'all' ? 0 : (int) $topologyOltSelection;
        $clusterFrame = (int) ($monitorFrame ?? 0);

        if ($clusterSubAreaIds->isNotEmpty()) {
            $pivotQuery = \Illuminate\Support\Facades\DB::table('olt_port_coverage_sub_areas as link')
                ->join('olt_port_coverage_snapshots as coverage', 'coverage.id', '=', 'link.olt_port_coverage_snapshot_id')
                ->where('coverage.frame', $clusterFrame)
                ->whereIn('link.billing_sub_area_id', $clusterSubAreaIds);
            if ($clusterOltId > 0) $pivotQuery->where('coverage.olt_id', $clusterOltId);
            $pivotRows = $pivotQuery->get(['link.billing_sub_area_id', 'coverage.olt_id', 'coverage.slot', 'coverage.port']);

            $clusterPortKeys = $pivotRows
                ->groupBy(fn ($row) => (int) $row->billing_sub_area_id)
                ->map(fn ($rows) => $rows->map(fn ($row) => (int) $row->olt_id.':'.(int) $row->slot.'/'.(int) $row->port)->unique()->values()->all());

            // Compatibility for older coverage snapshots without pivot links.
            $coverageTextQuery = \Illuminate\Support\Facades\DB::table('olt_port_coverage_snapshots')
                ->where('frame', $clusterFrame);
            if ($clusterOltId > 0) $coverageTextQuery->where('olt_id', $clusterOltId);
            $coverageTextRows = $coverageTextQuery->get(['olt_id', 'slot', 'port', 'sub_areas', 'areas']);

            $normalizeCoverageName = static fn ($value) => preg_replace('/[^A-Z0-9]/', '', mb_strtoupper(trim((string) $value)));

            foreach ($areaCoordinateRows as $areaRow) {
                $subAreaId = (int) ($areaRow->billing_sub_area_id ?? 0);
                if ($subAreaId <= 0) continue;

                $billingSubArea = $billingSubAreas->get($subAreaId);
                $subAreaName = $billingSubArea?->sub_area_name;
                if (! filled($subAreaName)) continue;

                $wantedSubArea = $normalizeCoverageName($subAreaName);
                $wantedArea = $normalizeCoverageName($billingSubArea?->area_name);

                $textMatches = $coverageTextRows->filter(function ($row) use ($normalizeCoverageName, $wantedSubArea, $wantedArea) {
                    $subAreaNames = collect(explode(',', (string) ($row->sub_areas ?? '')))->map($normalizeCoverageName);
                    if (! $subAreaNames->contains($wantedSubArea)) return false;
                    if ($wantedArea === '') return true;
                    $areaNames = collect(explode(',', (string) ($row->areas ?? '')))->map($normalizeCoverageName);
                    return $areaNames->isEmpty() || $areaNames->contains($wantedArea);
                })->map(fn ($row) => (int) $row->olt_id.':'.(int) $row->slot.'/'.(int) $row->port);

                $clusterPortKeys->put($subAreaId, collect($clusterPortKeys->get($subAreaId, []))
                    ->merge($textMatches)->unique()->values()->all());
            }
        }
    } catch (\Throwable $exception) {
        report($exception);
    }

    $areaCoordinateMap = $areaCoordinateRows->map(function ($area) use ($billingSubAreas, $clusterPortKeys) {
        $subArea = $billingSubAreas->get($area->billing_sub_area_id);
        return [
            'name' => $area->cluster_name,
            'billingSubAreaId' => $area->billing_sub_area_id ? (int) $area->billing_sub_area_id : null,
            'billingSubAreaName' => $subArea?->sub_area_name,
            'billingAreaId' => $subArea?->area_id ? (int) $subArea->area_id : null,
            'billingAreaName' => $subArea?->area_name,
            'portKeys' => $clusterPortKeys->get($area->billing_sub_area_id, []),
            'north' => (float) $area->north_lat, 'south' => (float) $area->south_lat,
            'east' => (float) $area->east_lon, 'west' => (float) $area->west_lon,
            'coordinates' => is_array($area->polygon_coordinates) ? $area->polygon_coordinates : (json_decode($area->polygon_coordinates ?: '[]', true) ?: []),
            'source' => $area->source,
        ];
    })->filter(fn ($area) => count($area['coordinates']) >= 3)->values();

    $topologyDebugPayload = ['selected_olt_id'=>$clusterOltId,'selected_olt_name'=>$topologyScopeLabel,'selected_frame'=>(int)($monitorFrame??0),'coverage_query_olt_id'=>$clusterOltId,'coverage_query_frame'=>$clusterFrame,'scan_olt_ids'=>$topologyPanelRows->pluck('olt.id')->filter()->values()->all(),'slot_count'=>$topologySlots->count(),'scan_port_count'=>$topologyPorts->count(),'polygon_count'=>$areaCoordinateMap->count(),'polygons'=>$areaCoordinateMap->map(fn($area)=>['name'=>$area['name'],'billing_sub_area_id'=>$area['billingSubAreaId'],'billing_sub_area_name'=>$area['billingSubAreaName'],'billing_area_name'=>$area['billingAreaName'],'port_keys'=>$area['portKeys'],'coordinate_points'=>count($area['coordinates'])])->values()->all(),'scan_port_keys'=>$topologyPorts->map(fn($port)=>(int)$port['olt_id'].':'.(int)$port['slot'].'/'.(int)$port['port'])->values()->all()];

    // Branch office locations are read from Billing, not JANETA's mysql connection.
    $branchLocations = collect();
    try {
        $branchLocations = \Illuminate\Support\Facades\DB::connection('billing')
            ->table('hris_branch')
            ->select(['id', 'branch_code', 'branch_name', 'lat', 'lon'])
            ->whereNotNull('lat')->whereNotNull('lon')
            ->where('lat', '<>', '')->where('lon', '<>', '')
            ->get()
            ->filter(fn ($branch) => is_numeric($branch->lat) && is_numeric($branch->lon)
                && (float) $branch->lat >= -90 && (float) $branch->lat <= 90
                && (float) $branch->lon >= -180 && (float) $branch->lon <= 180)
            ->map(fn ($branch) => [
                'id' => (int) $branch->id,
                'branchCode' => (string) $branch->branch_code,
                'name' => (string) $branch->branch_name,
                'latitude' => (float) $branch->lat,
                'longitude' => (float) $branch->lon,
            ])->values();
    } catch (\Throwable $exception) {
        report($exception);
    }

    // OLT map anchors use Billing branch coordinates selected on each OLT device.
    // A single OLT may connect to many sub-area polygons through persisted port coverage.
    $branchLocationMap = $branchLocations->keyBy('id');
    $oltGeoLocations = $topologyPanelRows->map(function ($panel) use ($branchLocationMap, $topologyPorts) {
        $olt = data_get($panel, 'olt');
        $branch = $branchLocationMap->get((int) data_get($olt, 'branch_id', 0));
        if (! $olt || ! $branch) return null;

        $oltPorts = $topologyPorts->filter(fn ($port) => (int) ($port['olt_id'] ?? 0) === (int) $olt->id)->values();
        return [
            'id' => (int) $olt->id,
            'name' => (string) $olt->name,
            'branchId' => (int) $branch['id'],
            'branchName' => (string) $branch['name'],
            'branchCode' => (string) $branch['branchCode'],
            'latitude' => (float) $branch['latitude'],
            'longitude' => (float) $branch['longitude'],
            'ports' => $oltPorts->values(),
        ];
    })->filter()->values();

    $rkLocations = $topologyPorts
        ->filter(fn ($port) => filled($port['rk']['id'] ?? null)
            && is_numeric($port['rk']['latitude'] ?? null)
            && is_numeric($port['rk']['longitude'] ?? null))
        ->groupBy(fn ($port) => (string) $port['rk']['id'])
        ->map(function ($ports) {
            $first = $ports->first();
            return [
                'id' => $first['rk']['id'],
                'name' => $first['rk']['name'],
                'location' => $first['rk']['location'],
                'latitude' => (float) $first['rk']['latitude'],
                'longitude' => (float) $first['rk']['longitude'],
                'ports' => $ports->map(fn ($port) => [
                    'slot' => $port['slot'],
                    'port' => $port['port'],
                    'oltId' => (int) $port['olt_id'],
                    'oltName' => $port['olt_name'],
                    'description' => $port['description'] ?? null,
                    'totalOnt' => (int) ($port['totalOnt'] ?? 0),
                    'online' => (int) ($port['online'] ?? 0),
                    'offline' => (int) ($port['offline'] ?? 0),
                    'los' => (int) ($port['los'] ?? 0),
                    'onts' => $port['onts'] ?? [],
                ])->values(),
            ];
        })->values();

    // RK membership comes directly from Billing, not from shared GPON ports.
    // Include every customer assigned to the RK, regardless of service status.
    $rkCustomers = collect();
    $rkCustomerLoadFailed = false;
    try {
        $rkIds = $rkLocations->pluck('id')->filter()->unique()->values();
        if ($rkIds->isNotEmpty()) {
            $rkCustomers = \Illuminate\Support\Facades\DB::connection('billing')
                ->table('tbl_customers as c')
                ->leftJoin('tbl_area_sub as sa', function ($join): void {
                    $join->on(\Illuminate\Support\Facades\DB::raw('CAST(c.sub_area_id AS UNSIGNED)'), '=', 'sa.id')
                        ->on(\Illuminate\Support\Facades\DB::raw('CAST(c.area_id AS UNSIGNED)'), '=', 'sa.area_id');
                })
                ->whereIn('c.rk_id', $rkIds)
                ->get(['c.rk_id', 'c.customer_id', 'c.fullname', 'c.status_customer',
                    'c.sub_area_id', 'sa.sub_area_name'])
                ->groupBy(fn ($customer) => (int) $customer->rk_id);
        }
    } catch (\Throwable $exception) {
        report($exception);
        $rkCustomerLoadFailed = true;
    }

    // Complete OLT → RK port membership from olt_port_descriptions, not only ports
    // currently present in snapshots. Snapshot stats are merged when available.
    try {
        $topologyOltIds = $topologyPanelRows->pluck('olt.id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
        if ($topologyOltIds->isNotEmpty()) {
            $rkAssignments = \Illuminate\Support\Facades\DB::table('olt_port_descriptions')
                ->whereIn('olt_id', $topologyOltIds)
                ->where('frame', (int) ($monitorFrame ?? 0))
                ->whereNotNull('rk_id')
                ->get(['olt_id', 'frame', 'slot', 'port', 'rk_id', 'description']);
            $assignedRkIds = $rkAssignments->pluck('rk_id')->filter()->unique()->values();
            $assignedRks = $assignedRkIds->isEmpty() ? collect() : \Illuminate\Support\Facades\DB::connection('billing')
                ->table('tbl_rk')->whereIn('id', $assignedRkIds)
                ->get(['id', 'rk_name', 'longitude', 'latitude', 'lokasi'])->keyBy('id');
            $oltNameMap = $topologyPanelRows->mapWithKeys(fn ($panel) => [(int) data_get($panel, 'olt.id') => (string) data_get($panel, 'olt.name', 'OLT')]);
            $snapshotPortMap = $topologyPorts->keyBy(fn ($port) => (int) $port['olt_id'].':'.(int) $port['slot'].'/'.(int) $port['port']);
            $rkLocations = $assignedRks->map(function ($rk) use ($rkAssignments, $oltNameMap, $snapshotPortMap) {
                $ports = $rkAssignments->where('rk_id', $rk->id)->map(function ($assignment) use ($oltNameMap, $snapshotPortMap) {
                    $key = (int) $assignment->olt_id.':'.(int) $assignment->slot.'/'.(int) $assignment->port;
                    $snapshot = $snapshotPortMap->get($key, []);
                    return [
                        'slot' => (int) $assignment->slot,
                        'port' => (int) $assignment->port,
                        'oltId' => (int) $assignment->olt_id,
                        'oltName' => $oltNameMap->get((int) $assignment->olt_id, 'OLT'),
                        'description' => $assignment->description,
                        'totalOnt' => (int) ($snapshot['totalOnt'] ?? 0),
                        'online' => (int) ($snapshot['online'] ?? 0),
                        'offline' => (int) ($snapshot['offline'] ?? 0),
                        'los' => (int) ($snapshot['los'] ?? 0),
                        'onts' => $snapshot['onts'] ?? [],
                    ];
                })->unique(fn ($port) => $port['oltId'].':'.$port['slot'].'/'.$port['port'])->values();
                return [
                    'id' => (int) $rk->id,
                    'name' => (string) $rk->rk_name,
                    'location' => (string) ($rk->lokasi ?? ''),
                    'latitude' => (float) $rk->latitude,
                    'longitude' => (float) $rk->longitude,
                    'ports' => $ports,
                ];
            })->filter(fn ($rk) => is_finite($rk['latitude']) && is_finite($rk['longitude'])
                && $rk['latitude'] >= -90 && $rk['latitude'] <= 90
                && $rk['longitude'] >= -180 && $rk['longitude'] <= 180)->values();
        }
    } catch (\Throwable $exception) {
        report($exception);
    }
    $rkLocations = $rkLocations->map(function ($rk) use ($rkCustomers, $rkCustomerLoadFailed) {
        $customers = $rkCustomers->get((int) $rk['id'], collect());
        $rk['customerLoadFailed'] = $rkCustomerLoadFailed;
        $rk['customerGroups'] = $customers->groupBy(fn ($c) => (string) ($c->sub_area_id ?? ''))
            ->map(function ($items) {
                $first = $items->first();
                return [
                    'subAreaId' => $first->sub_area_id,
                    'name' => $first->sub_area_name ?: 'Tanpa sub-area',
                    'customers' => $items->map(fn ($c) => [
                        'customerId' => (string) $c->customer_id,
                        'customerName' => $c->fullname,
                        'serviceStatus' => $c->status_customer,
                        'subAreaId' => $c->sub_area_id,
                        'subAreaName' => $c->sub_area_name ?: 'Tanpa sub-area',
                    ])->values(),
                ];
            })->sortBy('name')->values();
        $rk['customerCount'] = $customers->count();
        return $rk;
    })->values();
@endphp
<section class="jn-zodiac-explorer" data-zodiac-explorer>
    <header class="jn-zodiac-explorer-head">
        <div>
            <div class="jn-zodiac-kicker">GEOGRAPHIC NETWORK TOPOLOGY · {{ $topologyScopeLabel }}</div>
            <h3 class="jn-zodiac-title">Atlas <span>· Geographic constellation</span></h3>
            <p class="jn-zodiac-subtitle">Peta gabungan cakupan seluruh OLT. Pilih OLT untuk memfilter, atau gunakan Semua OLT untuk melihat jaringan secara menyeluruh.</p>
            <form class="jn-topology-toolbar" method="GET" action="{{ request()->url() }}">
                @foreach(request()->except(['topology_olt']) as $key => $value)
                    @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
                @endforeach
                <label for="topology-olt-select">Tampilkan cakupan</label>
                <select id="topology-olt-select" name="topology_olt" onchange="this.form.submit()">
                    <option value="all" @selected($topologyOltSelection === 'all')>Semua OLT</option>
                    @foreach($monitorOlts as $oltOption)
                        <option value="{{ $oltOption->id }}" @selected($topologyOltSelection === (string) $oltOption->id)>{{ $oltOption->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>
        <div class="jn-zodiac-actions">
            <div class="jn-zodiac-total"><strong>{{ $zodiacAreaHierarchy->count() }}</strong><span>AREA TERPETAKAN</span></div>
            <button type="button" class="jn-zodiac-fullscreen" data-zodiac-fullscreen>⛶ <span>Fullscreen</span></button>
        </div>
    </header>

    <section class="jn-geo-map-section" data-customer-url-template="{{ route('customers.show', ['customerId' => '__CUSTOMER_ID__']) }}">
        <div class="jn-rk-map-heading"><div><div class="jn-zodiac-kicker">GEO NETWORK MAP · CLUSTER + RK</div><h4>Geo Command Center</h4><p>Visualisasi alur OLT → RK → Sub-area. Klik garis untuk melihat daftar port spesifik dan kondisi ONT.</p></div><strong>{{ $areaCoordinateMap->count() }} Cluster · {{ $rkLocations->count() }} RK · {{ $branchLocations->count() }} Branch</strong></div>
        <div class="jn-geo-command-layout">
            <div class="jn-geo-map-stage">
                <div class="jn-geo-map-toolbar">
                    <div class="jn-geo-map-search"><span>⌕</span><input type="search" data-geo-search placeholder="Cari cluster, sub-area, RK, branch, atau pelanggan..."></div>
                    <div class="jn-geo-map-toggles">
                        <button type="button" class="is-active" data-geo-layer="clusters">Cluster</button>
                        <button type="button" class="is-active" data-geo-layer="connections">Link OLT / RK</button>
                        <button type="button" class="is-active" data-geo-layer="olts">OLT</button>
                        <button type="button" class="is-active" data-geo-layer="rks">RK</button>
                        <button type="button" class="is-active" data-geo-layer="branches">Branch</button>
                        <button type="button" data-geo-layer="heatmap">Heatmap</button>
                    </div>
                    <button type="button" class="jn-geo-map-reset" data-geo-reset>Reset view</button>
                </div>
                <div class="jn-geo-map-canvas" data-geo-map aria-label="Peta geospasial jaringan JANETA"></div>
                <div class="jn-geo-map-attribution">GEO COMMAND CENTER <span>·</span> SNAPSHOT DATA <span>·</span> NO SSH SCAN</div>
            </div>
        </div>
        <div class="jn-cluster-map-legend"><span><i class="online"></i> ONT online</span><span><i class="warning"></i> Ada ONT offline</span><span><i class="danger"></i> Ada LOS</span><span><i></i> Belum ada port cocok</span><span>● Marker RK</span><span><i style="background:#3891ff"></i> OLT → RK</span><span><i style="background:#f5b041"></i> RK → Sub-area</span></div>
        <p class="jn-geo-map-note">Link biru menunjukkan seluruh port OLT yang ditetapkan ke RK (olt_port_descriptions). Link amber menunjukkan port spesifik dari RK ke sub-area berdasarkan coverage. Klik garis untuk melihat daftar port dan kondisi ONT.</p>
        @if ($topologyDebugEnabled)
            <details class="jn-topology-debug" open><summary>TOPOLOGY DEBUG · Server payload &amp; browser matching</summary><p>Mode debug melalui <code>?topology_debug=1</code>. Data hanya membaca snapshot; tidak mengubah database.</p><pre data-topology-debug-server>@json($topologyDebugPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)</pre><div data-topology-debug-runtime>Menunggu pencocokan JavaScript…</div></details>
        @endif
        <script type="application/json" data-geo-map-areas>@json($areaCoordinateMap)</script>
        <script type="application/json" data-geo-map-coverage>@json($zodiacAreaHierarchy)</script>
        <script type="application/json" data-geo-map-ports>@json($topologyPorts)</script>
        <script type="application/json" data-geo-map-rks>@json($rkLocations)</script>
        <script type="application/json" data-geo-map-branches>@json($branchLocations)</script>
        <script type="application/json" data-geo-map-olts>@json($oltGeoLocations)</script>
    </section>
</section>
<style>
.jn-geo-map-section{margin:0 0 16px;padding:16px;border:1px solid var(--jn-border);border-radius:12px;background:var(--jn-surface)}.jn-geo-command-layout{display:block}.jn-geo-map-stage{position:relative;min-width:0;overflow:hidden;border:1px solid #263449;border-radius:13px;background:#080d18}.jn-geo-map-canvas{height:760px;min-height:560px;width:100%;z-index:0;background:#080d18}.jn-geo-map-toolbar{position:absolute;z-index:3;top:12px;left:12px;right:54px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;pointer-events:none}.jn-geo-map-toolbar>*{pointer-events:auto}.jn-geo-map-search{display:flex;align-items:center;gap:8px;min-width:220px;max-width:340px;flex:1;padding:0 11px;border:1px solid #34445d;border-radius:9px;background:rgba(8,15,28,.92);backdrop-filter:blur(14px);color:#9fb5d4}.jn-geo-map-search input{width:100%;padding:10px 0;border:0;outline:0;background:transparent;color:#e8f1ff;font-size:11px}.jn-geo-map-toggles{display:flex;gap:4px;padding:4px;border:1px solid #34445d;border-radius:9px;background:rgba(8,15,28,.92);backdrop-filter:blur(14px)}.jn-geo-map-toggles button,.jn-geo-map-reset{padding:7px 10px;border:1px solid transparent;border-radius:6px;background:transparent;color:#a9bbd4;font-size:10px;font-weight:800;cursor:pointer}.jn-geo-map-toggles button.is-active{background:#164194;color:#fff}.jn-geo-map-reset{border-color:#34445d;background:rgba(8,15,28,.92);color:#d8e5f7}.jn-geo-map-attribution{position:absolute;bottom:10px;left:13px;z-index:2;color:#7187a6;font:800 8px ui-monospace,monospace;letter-spacing:1.4px;pointer-events:none}.jn-geo-map-attribution span{padding:0 5px;color:#3b82f6}.jn-geo-inspector[hidden],.jn-geo-inspector [hidden]{display:none!important}.jn-geo-inspector-top{display:flex;justify-content:space-between;align-items:center;color:#83a1c8;font:800 9px ui-monospace,monospace;letter-spacing:1.3px}.jn-geo-inspector-top i{width:7px;height:7px;border-radius:50%;background:#22c55e;box-shadow:0 0 12px #22c55e}.jn-geo-inspector-empty{display:grid;place-items:center;text-align:center;min-height:420px;padding:24px}.jn-geo-inspector-icon{display:grid;place-items:center;width:58px;height:58px;border:1px solid #31527e;border-radius:18px;background:#122a4a;color:#76b5ff;font-size:28px}.jn-geo-inspector-empty strong{margin-top:15px;font-size:14px}.jn-geo-inspector-empty p{max-width:230px;color:#8fa4c1;font-size:11px;line-height:1.7}.jn-geo-detail-head{display:flex;justify-content:space-between;gap:10px;margin:20px 0 12px}.jn-geo-detail-head span,.jn-geo-port-heading{color:#83a1c8;font:800 9px ui-monospace,monospace;letter-spacing:1px}.jn-geo-detail-head h3{margin:7px 0 3px;color:#f1f6ff;font-size:19px;font-weight:850}.jn-geo-detail-head p{margin:0;color:#8fa4c1;font-size:10px}.jn-geo-detail-head button{align-self:flex-start;width:28px;height:28px;border:1px solid #34445d;border-radius:7px;background:#15243a;color:#cbd8e9;font-size:20px;cursor:pointer}.jn-geo-status{display:inline-flex;padding:5px 8px;border-radius:5px;font:800 9px ui-monospace,monospace;letter-spacing:.6px}.jn-geo-status.is-online{background:#123b2d;color:#4ade80}.jn-geo-status.is-offline{background:#493117;color:#fbbf24}.jn-geo-status.is-los{background:#4b2029;color:#fda4af}.jn-geo-kpis{display:grid;grid-template-columns:1fr 1fr;gap:7px;margin:14px 0 20px}.jn-geo-kpis div{padding:11px;border:1px solid #283b55;border-radius:8px;background:#111f33}.jn-geo-kpis b{display:block;color:#f1f6ff;font:800 21px ui-monospace,monospace}.jn-geo-kpis span{display:block;margin-top:4px;color:#8098b9;font-size:8px;font-weight:800;letter-spacing:1px}.jn-geo-port-heading{display:flex;justify-content:space-between;margin-bottom:8px}.jn-geo-port{padding:9px 0;border-top:1px solid #26364c}.jn-geo-port summary{display:flex;justify-content:space-between;gap:8px;color:#dce8f8;font-size:10px;cursor:pointer}.jn-geo-port summary b{color:#91bfff;white-space:nowrap}.jn-geo-port-meta{margin:7px 0;color:#8ea5c4;font-size:9px}.jn-geo-port ul{display:grid;gap:5px;margin:0;padding:0;list-style:none}.jn-geo-port li{display:flex;justify-content:space-between;gap:8px;color:#d4e0f0;font-size:9px}.jn-geo-port li small{color:#8299b8}.jn-geo-no-port{color:#8fa4c1;font-size:11px}.jn-geo-map-section .maplibregl-popup-content{padding:0;border:1px solid #31435d;border-radius:12px;background:#0d1829;color:#e5edf8;box-shadow:0 18px 50px rgba(0,0,0,.42)}.jn-geo-map-section .maplibregl-popup-close-button{z-index:2;right:7px;top:6px;width:26px;height:26px;border:1px solid #34445d;border-radius:7px;color:#dce8f8;font-size:18px}.jn-geo-map-section .maplibregl-popup-tip{border-top-color:#0d1829;border-bottom-color:#0d1829}.jn-geo-popup-card{max-height:470px;overflow:auto;padding:15px}.jn-geo-popup-kicker,.jn-geo-popup-section-head{color:#86a7d3;font:800 9px ui-monospace,monospace;letter-spacing:1px}.jn-geo-popup-title{margin:6px 25px 2px 0;color:#f1f6ff;font-size:16px;font-weight:850}.jn-geo-popup-subtitle,.jn-geo-popup-port-meta{margin:3px 0 9px;color:#9aafca;font-size:10px}.jn-geo-popup-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px;margin:11px 0}.jn-geo-popup-kpis div{padding:8px;border:1px solid #2a3e59;border-radius:7px;background:#14243a}.jn-geo-popup-kpis b{display:block;color:#f3f7ff;font:800 17px ui-monospace,monospace}.jn-geo-popup-kpis span{color:#8ca4c5;font-size:8px;font-weight:800}.jn-geo-popup-actions{display:flex;gap:6px;flex-wrap:wrap;margin:8px 0}.jn-geo-popup-action{display:inline-block;padding:6px 9px;border:1px solid #386db6;border-radius:6px;background:#164194;color:#fff!important;font-size:9px;font-weight:800;text-decoration:none;cursor:pointer}.jn-geo-popup-section-head{display:flex;justify-content:space-between;margin:13px 0 5px}.jn-geo-popup-port{padding:8px 0;border-top:1px solid #293b53}.jn-geo-popup-port summary{display:flex;justify-content:space-between;gap:8px;color:#dce8f8;font-size:10px;font-weight:750;cursor:pointer}.jn-geo-popup-port summary b{color:#9fc5ff;white-space:nowrap}.jn-geo-popup-customers{display:grid;gap:6px;margin:8px 0 0;padding:0;list-style:none}.jn-geo-popup-customers li{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:6px;border-radius:6px;background:#142238}.jn-geo-popup-customers li span{min-width:0}.jn-geo-popup-customers li b,.jn-geo-popup-customers li small{display:block;overflow-wrap:anywhere}.jn-geo-popup-customers li b{color:#e6efff;font-size:9px}.jn-geo-popup-customers li small{margin-top:2px;color:#8da4c4;font-size:8px}.jn-geo-popup-muted{color:#8da4c4;font-size:10px}.jn-geo-map-section .maplibregl-ctrl-group{overflow:hidden;border:1px solid #34445d;background:#101b2c}.jn-geo-map-section .maplibregl-ctrl button{filter:invert(.85)}.jn-geo-map-section .maplibregl-ctrl-attrib{background:rgba(8,13,24,.75);color:#9fb5d4}.jn-geo-map-section .maplibregl-ctrl-attrib a{color:#9fc5ff}.jn-geo-map-section .leaflet-popup-content-wrapper,.jn-geo-map-section .leaflet-popup-tip{background:var(--jn-panel);color:var(--jn-text)}.jn-geo-map-section .leaflet-popup-content{margin:13px 15px;line-height:1.5;max-height:440px;overflow:auto}.jn-cluster-map-legend{display:flex;gap:14px;flex-wrap:wrap;margin-top:11px;font-size:10px;color:var(--jn-text-muted)}.jn-cluster-map-legend span{display:flex;align-items:center;gap:5px}.jn-cluster-map-legend i{display:inline-block;width:9px;height:9px;border-radius:50%;background:#89919d}.jn-cluster-map-legend i.online{background:#16a34a}.jn-cluster-map-legend i.warning{background:#d97706}.jn-cluster-map-legend i.danger{background:#dc2626}.jn-geo-map-note{margin-top:8px;font-size:10px;color:var(--jn-text-muted)}.jn-topology-debug{margin-top:14px;padding:12px;border:1px dashed #d97706;border-radius:9px;background:var(--jn-panel);font:11px ui-monospace,monospace;color:var(--jn-text)}.jn-topology-debug summary{cursor:pointer;font-weight:800;color:#d97706}.jn-topology-debug p{font:10px sans-serif;color:var(--jn-text-muted)}.jn-topology-debug pre{max-height:300px;overflow:auto;white-space:pre-wrap;overflow-wrap:anywhere;font-size:10px}.jn-topology-debug table{width:100%;border-collapse:collapse;font-size:10px}.jn-topology-debug th,.jn-topology-debug td{padding:5px;border-bottom:1px solid var(--jn-border);text-align:left;vertical-align:top}.jn-map-detail-toggle{margin-top:10px;padding:7px 10px;border:1px solid #3976cf;border-radius:7px;background:#164194;color:#fff;font-size:11px;font-weight:750;cursor:pointer}.jn-map-detail{display:none;margin-top:10px;padding-top:9px;border-top:1px solid var(--jn-border)}.jn-map-detail.is-open{display:block}.jn-topology-toolbar{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin-top:12px}.jn-topology-toolbar label{font-size:10px;font-weight:800;color:var(--jn-text-muted)}.jn-topology-toolbar select{min-width:190px;padding:9px 34px 9px 11px;border:1px solid var(--jn-border);border-radius:8px;background:var(--jn-surface);color:var(--jn-text);font-size:11px;font-weight:750}.jn-map-port{padding:8px 0;border-bottom:1px solid var(--jn-border)}.jn-map-port summary{display:flex;justify-content:space-between;gap:10px;cursor:pointer;list-style:none}.jn-map-port summary::-webkit-details-marker{display:none}.jn-map-port summary:after{content:'＋';color:#60a5fa}.jn-map-port[open] summary:after{content:'−'}.jn-map-port summary small{font-size:9px;color:var(--jn-text-muted);font-weight:600;text-align:right}.jn-map-port-title{font-weight:800;font-size:11px;color:var(--jn-text-strong)}.jn-map-port-meta{font-size:10px;color:var(--jn-text-muted)}.jn-map-customer-columns{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:7px}.jn-map-customer-list{padding:7px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-surface)}.jn-map-customer-list strong{display:block;font-size:10px;margin-bottom:4px}.jn-map-customer-list ul{margin:0;padding-left:15px;font-size:10px;max-height:130px;overflow:auto}.jn-map-customer-list li{margin:2px 0;overflow-wrap:anywhere}.jn-map-customer-list.online strong{color:#16a34a}.jn-map-customer-list.offline strong{color:#dc2626}@media(max-width:600px){.jn-geo-map-canvas{height:620px}.jn-geo-map-section{padding:10px}.jn-map-customer-columns{grid-template-columns:1fr}}
.jn-zodiac-explorer{position:relative;margin:18px 0 22px;padding:20px;border:1px solid var(--jn-border);border-radius:16px;overflow:hidden;background:radial-gradient(ellipse at 50% 0%,rgba(22,65,148,.18),transparent 62%),var(--jn-panel)}
.jn-zodiac-explorer-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:14px}.jn-zodiac-kicker,.jn-zodiac-inspector-kicker{font-size:9px;letter-spacing:.16em;font-weight:800;color:var(--jn-text-muted)}.jn-zodiac-title{margin-top:5px;font-size:18px;font-weight:850;color:var(--jn-text-strong)}.jn-zodiac-title span{font-size:12px;font-weight:500;color:var(--jn-text-muted)}.jn-zodiac-subtitle{margin-top:5px;font-size:11px;color:var(--jn-text-muted)}
.jn-zodiac-actions{display:flex;align-items:center;gap:14px}.jn-zodiac-total{display:flex;flex-direction:column;align-items:flex-end}.jn-zodiac-total strong{font:800 23px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-zodiac-total span{font-size:8px;letter-spacing:.12em;color:var(--jn-text-muted)}.jn-zodiac-fullscreen{border:1px solid var(--jn-border);border-radius:8px;padding:8px 11px;background:var(--jn-surface);color:var(--jn-text);font-size:10px;font-weight:750}
.jn-zodiac-explorer:fullscreen{width:100vw;height:100vh;margin:0;padding:24px;border:0;border-radius:0;overflow:auto;background:var(--jn-bg)}.jn-zodiac-explorer:fullscreen .jn-zodiac-map{min-height:calc(100vh - 210px)}.jn-zodiac-explorer:fullscreen .jn-zodiac-map svg{min-height:calc(100vh - 220px)}
.jn-zodiac-breadcrumb{display:flex;align-items:center;flex-wrap:wrap;gap:6px;min-height:32px;margin:4px 0 12px}.jn-zodiac-crumb{border:0;border-radius:6px;padding:6px 9px;background:transparent;color:var(--jn-text-muted);font-size:10px;font-weight:750;cursor:pointer}.jn-zodiac-crumb[aria-current=page],.jn-zodiac-crumb:hover{background:var(--jn-active);color:var(--jn-text-strong)}.jn-zodiac-crumb-sep{color:var(--jn-text-muted);font-size:10px}
.jn-zodiac-map-shell{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:14px;align-items:stretch}.jn-zodiac-map{position:relative;min-width:0;min-height:490px;border:1px solid var(--jn-border);border-radius:13px;overflow:hidden;background:radial-gradient(ellipse at 50% 42%,rgba(37,99,235,.10),transparent 60%),linear-gradient(rgba(100,140,200,.045) 1px,transparent 1px),linear-gradient(90deg,rgba(100,140,200,.045) 1px,transparent 1px),var(--jn-surface);background-size:auto,28px 28px,28px 28px,auto}.jn-zodiac-map:before,.jn-zodiac-map:after{content:"";position:absolute;left:50%;top:47%;border:1px solid rgba(59,130,246,.12);border-radius:50%;transform:translate(-50%,-50%);pointer-events:none}.jn-zodiac-map:before{width:340px;height:340px}.jn-zodiac-map:after{width:500px;height:500px;border-style:dashed}.jn-zodiac-map svg{position:relative;z-index:1;display:block;width:100%;height:100%;min-height:490px;overflow:visible}.jn-zodiac-map .map-links path{fill:none;stroke:#4388e8;stroke-width:1.6;stroke-opacity:.42;stroke-dasharray:5 6;animation:jnZodiacFlow 16s linear infinite}.jn-zodiac-map .map-links path.active{stroke:#60a5fa;stroke-opacity:.9;stroke-width:2.5}.jn-zodiac-map .map-node{cursor:pointer;outline:none}.jn-zodiac-map .map-node rect{fill:var(--jn-panel);stroke:rgba(75,139,230,.55);stroke-width:1.4;filter:drop-shadow(0 7px 12px rgba(0,0,0,.16));transition:stroke .2s,filter .2s,fill .2s}.jn-zodiac-map .map-node:hover rect,.jn-zodiac-map .map-node:focus rect{stroke:#60a5fa;stroke-width:2.5;filter:drop-shadow(0 0 10px rgba(59,130,246,.38))}.jn-zodiac-map .map-node .node-title{fill:var(--jn-text-strong);font-size:14px;font-weight:800}.jn-zodiac-map .map-node .node-meta{fill:var(--jn-text-muted);font-size:10px}.jn-zodiac-map .map-node .node-kicker{fill:#60a5fa;font-size:8px;font-weight:800;letter-spacing:1.5px}.jn-zodiac-map .node-dot{fill:#22c55e;stroke:var(--jn-panel);stroke-width:3}.jn-zodiac-map .node-dot.warn{fill:#eab308}.jn-zodiac-map .node-dot.bad{fill:#ef4444}.jn-zodiac-map .olt-core{fill:#164194;stroke:#75aaff;stroke-width:2;filter:drop-shadow(0 0 18px rgba(37,99,235,.5))}.jn-zodiac-map .olt-ring{fill:none;stroke:#3b82f6;stroke-opacity:.55;stroke-dasharray:4 7;animation:jnZodiacOrbit 22s linear infinite;transform-origin:550px 68px}.jn-zodiac-map .olt-label{fill:white;font-size:15px;font-weight:900}.jn-zodiac-map .olt-name{fill:#dbeafe;font-size:10px;font-weight:700}.jn-zodiac-map .map-node.enter{transform-box:fill-box;transform-origin:center;animation:jnZodiacNodeIn .48s cubic-bezier(.2,.8,.2,1) both}.jn-zodiac-map .map-links.enter{animation:jnZodiacLinkIn .5s ease both}
.jn-zodiac-inspector{padding:15px;border:1px solid var(--jn-border);border-radius:13px;background:var(--jn-surface);min-width:0}.jn-zodiac-inspector-name{display:block;margin-top:8px;font-size:15px;font-weight:850;color:var(--jn-text-strong);overflow-wrap:anywhere}.jn-zodiac-inspector-hint{margin-top:6px;font-size:10px;line-height:1.5;color:var(--jn-text-muted)}.jn-zodiac-inspector-stats{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:16px}.jn-zodiac-stat{padding:10px;border:1px solid var(--jn-border);border-radius:9px;background:var(--jn-panel)}.jn-zodiac-stat strong{display:block;font:800 19px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-zodiac-stat span{display:block;margin-top:3px;font-size:9px;color:var(--jn-text-muted)}
@keyframes jnZodiacFlow{to{stroke-dashoffset:-220}}@keyframes jnZodiacOrbit{to{transform:rotate(360deg)}}@keyframes jnZodiacNodeIn{from{opacity:0;scale:.5}to{opacity:1;scale:1}}@keyframes jnZodiacLinkIn{from{opacity:0;stroke-dashoffset:70}to{opacity:1;stroke-dashoffset:0}}
@media(max-width:850px){.jn-geo-command-layout{display:block}.jn-zodiac-map-shell{grid-template-columns:1fr}.jn-zodiac-inspector-stats{grid-template-columns:repeat(3,1fr)}.jn-zodiac-map{min-height:390px}.jn-zodiac-map svg{min-height:390px}}@media(max-width:600px){.jn-zodiac-explorer{padding:12px}.jn-zodiac-title span{display:block;margin-top:3px}.jn-zodiac-actions{gap:8px}.jn-zodiac-map{overflow-x:auto}.jn-zodiac-map svg{min-width:760px}.jn-zodiac-inspector-stats{grid-template-columns:repeat(2,1fr)}}@media(prefers-reduced-motion:reduce){.jn-zodiac-map *{animation:none!important;transition:none!important}}
</style>
@push('scripts')
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@5.6.2/dist/maplibre-gl.css">
<script src="https://unpkg.com/maplibre-gl@5.6.2/dist/maplibre-gl.js"></script>
<script src="https://unpkg.com/deck.gl@9.1.14/dist.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
 document.querySelectorAll('[data-geo-map]').forEach(element => {
  if(element.dataset.initialized)return;
  element.dataset.initialized='1';
  const parent=element.closest('.jn-geo-map-section');
  const areas=JSON.parse(parent.querySelector('[data-geo-map-areas]')?.textContent||'[]');
  const coverage=JSON.parse(parent.querySelector('[data-geo-map-coverage]')?.textContent||'[]');
  const ports=JSON.parse(parent.querySelector('[data-geo-map-ports]')?.textContent||'[]');
  const rks=JSON.parse(parent.querySelector('[data-geo-map-rks]')?.textContent||'[]');
  const branches=JSON.parse(parent.querySelector('[data-geo-map-branches]')?.textContent||'[]');
  const olts=JSON.parse(parent.querySelector('[data-geo-map-olts]')?.textContent||'[]');
  const debugRuntime=parent.querySelector('[data-topology-debug-runtime]');
  const inspector=parent.querySelector('[data-geo-detail]');
  const empty=parent.querySelector('[data-geo-empty]');
  const search=parent.querySelector('[data-geo-search]');
  const layerState={clusters:true,connections:true,olts:true,rks:true,branches:true,heatmap:false};
  const number=v=>new Intl.NumberFormat('id-ID').format(Number(v||0));
  const norm=v=>String(v||'').toLocaleUpperCase('id-ID').replace(/^CLUSTER\s+/,'').replace(/[^A-Z0-9]/g,'');
  const esc=v=>String(v??'-').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
  const unique=items=>[...new Map((items||[]).map(p=>[String(p.olt_id??p.oltId??'')+':'+p.slot+'/'+p.port,p])).values()];
  const clusterPorts=area=>{
   const key=Number(area.billingSubAreaId||0),name=norm(area.billingSubAreaName||area.name),parentName=norm(area.billingAreaName);
   const linked=Array.isArray(area.portKeys)?area.portKeys.map(String):[];
   if(linked.length){const set=new Set(linked),matches=ports.filter(p=>set.has(String(p.olt_id??p.oltId)+':'+p.slot+'/'+p.port));if(matches.length)return unique(matches);}
   const direct=ports.filter(p=>{
    const meta=p.coverage||{},items=Array.isArray(meta.subAreaItems)?meta.subAreaItems:[];
    const itemMatch=items.some(item=>{const id=Number(item.id??item.billing_sub_area_id??0),n=norm(item.name??item.sub_area_name),a=norm(item.areaName??item.area_name);return (key>0&&id===key)||(n===name&&(!parentName||!a||a===parentName));});
    const names=String(meta.subAreas??meta.sub_areas??'').split(',').map(norm),areasText=String(meta.areas||'').split(',').map(norm);
    return itemMatch||(names.includes(name)&&(!parentName||!areasText.length||areasText.includes(parentName)));
   });
   if(direct.length)return unique(direct);
   const parents=parentName?coverage.filter(a=>norm(a.name)===parentName):coverage;
   const subs=parents.flatMap(a=>(a.kelurahans||[]).flatMap(k=>k.subAreas||[]));
   const byId=key>0?subs.filter(s=>Number(s.id)===key):[];
   const matched=byId.length?byId:subs.filter(s=>norm(s.name)===name);
   return unique(matched.flatMap(s=>s.ports||[]));
  };
  const totals=list=>unique(list).reduce((s,p)=>{s.ont+=Number(p.totalOnt||0);s.online+=Number(p.online||0);s.offline+=Number(p.offline||0);s.los+=Number(p.los||0);return s;},{ont:0,online:0,offline:0,los:0});
  // A cluster may share a GPON port with other sub-areas. Keep the port link,
  // but scope its ONT/customer rows and all counters to this polygon's Billing ID.
  const scopePortsToSubArea=(area,list)=>{
   const subAreaId=Number(area.billingSubAreaId||0);
   if(subAreaId<=0)return [];
   return unique(list).map(port=>{
    const onts=(port.onts||[]).filter(ont=>Number(ont.subAreaId||0)===subAreaId);
    const online=onts.filter(ont=>String(ont.status||'').toLowerCase()==='online').length;
    const offline=onts.length-online;
    const los=onts.filter(ont=>String(ont.status||'').toLowerCase()!=='online'&&/los/i.test(String(ont.lastDownCause||''))).length;
    return {...port,onts,totalOnt:onts.length,online,offline,los,__subAreaScoped:true};
   }).filter(port=>port.totalOnt>0);
  };
  const clusterRows=areas.map(area=>{const linked=scopePortsToSubArea(area,clusterPorts(area)),sum=totals(linked);return {...area,ports:linked,stats:sum,state:sum.los?'los':sum.offline?'offline':linked.length?'online':'unmapped'};});
  const features=clusterRows.filter(a=>(a.coordinates||[]).length>=3).map(a=>({type:'Feature',properties:{name:a.name,subArea:a.billingSubAreaName||'',state:a.state,ont:a.stats.ont,online:a.stats.online,offline:a.stats.offline,los:a.stats.los},geometry:{type:'Polygon',coordinates:[a.coordinates.map(p=>[Number(p[0]),Number(p[1])])]}}));
  const collection={type:'FeatureCollection',features};
  const rkPoints=rks.filter(r=>Number.isFinite(Number(r.latitude))&&Number.isFinite(Number(r.longitude))).map(r=>({...r,position:[Number(r.longitude),Number(r.latitude)]}));
  const branchPoints=branches.filter(b=>Number.isFinite(Number(b.latitude))&&Number.isFinite(Number(b.longitude))).map(b=>({...b,position:[Number(b.longitude),Number(b.latitude)]}));
  const oltPoints=olts.filter(o=>Number.isFinite(Number(o.latitude))&&Number.isFinite(Number(o.longitude))).map(o=>({...o,position:[Number(o.longitude),Number(o.latitude)]}));
  const map=new maplibregl.Map({container:element,style:'https://basemaps.cartocdn.com/gl/dark-matter-gl-style/style.json',center:[106.68,-6.16],zoom:11.5,pitch:48,bearing:-12,antialias:true,attributionControl:true});
  map.addControl(new maplibregl.NavigationControl({visualizePitch:true}),'top-right');
  map.addControl(new maplibregl.FullscreenControl(),'top-right');
  const overlay=new deck.MapboxOverlay({interleaved:true,layers:[]});
  map.addControl(overlay);
  const palette={online:[22,163,74,75],offline:[217,119,6,90],los:[220,38,38,105],unmapped:[120,130,145,45]};
  // Hierarki jaringan: OLT → RK memakai seluruh port snapshot yang memiliki rk_id;
  // RK → Sub-area memakai hanya port yang benar-benar tercatat pada coverage sub-area tersebut.
  const oltRkConnections=rkPoints.flatMap(rk=>{
   const byOlt=new Map();
   (rk.ports||[]).forEach(port=>{const id=Number(port.oltId);if(!byOlt.has(id))byOlt.set(id,[]);byOlt.get(id).push(port);});
   return [...byOlt.entries()].flatMap(([oltId,items])=>{
    const olt=oltPoints.find(point=>Number(point.id)===oltId);
    if(!olt||!items.length)return [];
    const linked=unique(items.map(p=>({...p,olt_id:p.oltId,olt_name:p.oltName,totalOnt:p.totalOnt})));
    return [{id:'olt-rk-'+oltId+'-'+rk.id,type:'OLT → RK',name:olt.name+' → '+rk.name,source:olt.position,target:rk.position,ports:linked,stats:totals(linked)}];
   });
  });
  const rkSubAreaConnections=clusterRows.flatMap(area=>{
   if((area.coordinates||[]).length<3)return [];
   const coords=area.coordinates.map(point=>[Number(point[0]),Number(point[1])]).filter(point=>Number.isFinite(point[0])&&Number.isFinite(point[1]));
   if(coords.length<3)return [];
   const target=[coords.reduce((sum,point)=>sum+point[0],0)/coords.length,coords.reduce((sum,point)=>sum+point[1],0)/coords.length];
   const byRk=new Map();
   unique(area.ports||[]).forEach(port=>{const id=Number(port.rk_id??port.rk?.id??0);if(id>0){if(!byRk.has(id))byRk.set(id,[]);byRk.get(id).push(port);}});
   return [...byRk.entries()].flatMap(([rkId,items])=>{
    const rk=rkPoints.find(point=>Number(point.id)===rkId);
    if(!rk||!items.length)return [];
    const subAreaId=Number(area.billingSubAreaId||0);
    const linked=unique(items).map(port=>{
     const scopedOnts=(port.onts||[]).filter(ont=>Number(ont.subAreaId||0)===subAreaId);
     const online=scopedOnts.filter(ont=>ont.status==='online').length;
     const offline=scopedOnts.length-online;
     const los=scopedOnts.filter(ont=>ont.status!=='online'&&/los/i.test(String(ont.lastDownCause||''))).length;
     return {...port,onts:scopedOnts,totalOnt:scopedOnts.length,online,offline,los};
    }).filter(port=>port.totalOnt>0);
    const stats=linked.reduce((sum,port)=>({ont:sum.ont+port.totalOnt,online:sum.online+port.online,offline:sum.offline+port.offline,los:sum.los+port.los}),{ont:0,online:0,offline:0,los:0});
    return [{id:'rk-sub-'+rkId+'-'+String(area.billingSubAreaId||area.name),type:'RK → Sub-area',name:rk.name+' → '+(area.billingSubAreaName||area.name),source:rk.position,target,ports:linked,stats,areaName:area.billingSubAreaName||area.name,subAreaId}];
   });
  });
  const connectionRows=[...oltRkConnections,...rkSubAreaConnections];
  function renderLayers(){
   const query=norm(search?.value||'');
   const visible=clusterRows.filter(a=>layerState.clusters&&(!query||norm([a.name,a.billingSubAreaName,a.billingAreaName].join(' ')).includes(query)||(a.ports||[]).some(p=>(p.onts||[]).some(o=>norm([o.customerName,o.customerId,o.serialNumber,o.sn].join(' ')).includes(query)))));
   const geo={type:'FeatureCollection',features:visible.filter(a=>(a.coordinates||[]).length>=3).map(a=>({type:'Feature',properties:{name:a.name,billingSubAreaName:a.billingSubAreaName,state:a.state,ont:a.stats.ont,online:a.stats.online,offline:a.stats.offline,los:a.stats.los},geometry:{type:'Polygon',coordinates:[a.coordinates.map(p=>[Number(p[0]),Number(p[1])])]}}))};
   const layers=[];
   if(layerState.heatmap){
    const heatData=rkPoints.map(r=>({position:r.position,weight:totals(r.ports||[]).offline+totals(r.ports||[]).los*2})).filter(d=>d.weight>0);
    layers.push(new deck.HeatmapLayer({id:'janeta-incident-heat',data:heatData,getPosition:d=>d.position,getWeight:d=>d.weight,radiusPixels:65,intensity:1.4,threshold:0.04,visible:true}));
   }
   if(layerState.clusters)layers.push(new deck.GeoJsonLayer({id:'janeta-clusters',data:geo,filled:true,stroked:true,extruded:false,pickable:true,autoHighlight:true,highlightColor:[65,150,255,90],getFillColor:f=>palette[f.properties.state]||palette.unmapped,getLineColor:f=>f.properties.state==='los'?[248,90,90,230]:[92,157,255,220],getLineWidth:2,lineWidthMinPixels:1.5,getPointRadius:5,onClick:info=>{if(info.object){const row=clusterRows.find(a=>a.name===info.object.properties.name);if(row)showDetail(row,'Sub-area',info.coordinate);}}}));
   const queryLinks=connectionRows.filter(link=>!query||norm([link.name,link.type,link.areaName].join(' ')).includes(query));
   if(layerState.connections)layers.push(new deck.LineLayer({id:'janeta-olt-subarea-links',data:queryLinks,pickable:true,autoHighlight:true,getSourcePosition:d=>d.source,getTargetPosition:d=>d.target,getColor:d=>d.type==='OLT → RK'?[56,145,255,225]:[245,176,65,230],getWidth:2,widthMinPixels:2,onClick:info=>{if(info.object)showDetail(info.object,'Connection',info.coordinate);}}));
   const visibleOlts=oltPoints.filter(olt=>!query||norm([olt.name,olt.branchName,olt.branchCode,olt.id].join(' ')).includes(query));
   if(layerState.olts)layers.push(new deck.ScatterplotLayer({id:'janeta-olt-points',data:visibleOlts,pickable:true,autoHighlight:true,getPosition:d=>d.position,getRadius:220,radiusMinPixels:10,radiusMaxPixels:24,getFillColor:[22,65,148,250],getLineColor:[170,205,255,255],lineWidthMinPixels:3,onClick:info=>{if(info.object)showDetail(info.object,'OLT',info.object.position);}}));
   const visibleRks=rkPoints.filter(r=>!query||norm([r.name,r.location,r.id].join(' ')).includes(query)||(r.ports||[]).some(p=>(p.onts||[]).some(o=>norm([o.customerName,o.customerId,o.serialNumber,o.sn].join(' ')).includes(query))));
   if(layerState.rks)layers.push(new deck.ScatterplotLayer({id:'janeta-rk-points',data:visibleRks,pickable:true,autoHighlight:true,getPosition:d=>d.position,getRadius:95,radiusMinPixels:6,radiusMaxPixels:18,getFillColor:[79,170,255,230],getLineColor:[220,240,255,245],lineWidthMinPixels:2,onClick:info=>{if(info.object)showDetail(info.object,'RK',info.object.position);}}));
   const visibleBranches=branchPoints.filter(b=>!query||norm([b.name,b.branchCode,b.id].join(' ')).includes(query));
   if(layerState.branches)layers.push(new deck.ScatterplotLayer({id:'janeta-branch-points',data:visibleBranches,pickable:true,autoHighlight:true,getPosition:d=>d.position,getRadius:150,radiusMinPixels:9,radiusMaxPixels:22,getFillColor:[250,190,70,245],getLineColor:[255,245,210,255],lineWidthMinPixels:2,onClick:info=>{if(info.object)showDetail(info.object,'Branch',info.object.position);}}));
   overlay.setProps({layers});
  }
  const customerUrlTemplate=parent.dataset.customerUrlTemplate||'';
  let activeDetailPopup=null;
  function showDetail(item,type,coordinate){
   const list=type==='Customer'||type==='Branch'?unique(type==='Branch'?oltPoints.filter(o=>Number(o.branchId)===Number(item.id)).flatMap(o=>o.ports||[]):[]):(type==='Port'?[item]:(type==='RK'?unique(item.ports||[]):(item.ports||[])));
   const stats=type==='Branch'||type==='Port'||type==='RK'?totals(list):(item.stats||totals(list));
   const status=type==='Customer'?(item.status||item.runState||'DATA CUSTOMER'):type==='Branch'?'LOKASI TERDAFTAR':stats.los?'LOS':stats.offline?'OFFLINE':stats.ont?'ONLINE':'BELUM TERHUBUNG';
   const statusClass=type==='Customer'?(String(item.status||item.runState||'').toLowerCase()==='online'?'is-online':'is-offline'):type==='Branch'?'is-online':stats.los?'is-los':stats.offline?'is-offline':'is-online';
   const title=type==='Customer'?(item.customerName||item.customerId||'Customer'):item.name||(type==='Port'?'Port '+item.slot+'/'+item.port:type+' '+(item.id||''));
   const subtitle=type==='Customer'?'Customer ID: '+(item.customerId||'-')+' · ONT ID: '+(item.ontId||'-')+' · Sub-area: '+(item.subAreaName||'Belum terpetakan'):type==='Branch'?'Data lokasi Billing HRIS':type==='Port'?(item.oltName||item.olt_name||'OLT')+' · Slot '+item.slot+' / Port '+item.port:(item.location||item.billingSubAreaName||item.billingAreaName||item.type||'Geographic network');
   const customerTargets=[];
   const portHtml=list.map((p,index)=>{
    const customers=(p.onts||[]).map(o=>{
     const id=String(o.customerId||'');
     const customerSubArea=o.subAreaName||'Belum terpetakan';
     const customerIndex=customerTargets.push(o)-1;
     return '<li><span><b>'+esc(o.customerName||id||'Nama belum tersedia')+'</b><small>'+esc(id||'Tanpa ID')+' · '+esc(o.status||'Unknown')+' · ONT '+esc(o.ontId||'-')+'</small><small class="jn-geo-customer-subarea">SUB-AREA: '+esc(customerSubArea)+'</small></span><button type="button" class="jn-geo-popup-action" data-inspect-customer="'+customerIndex+'">Inspect customer</button></li>';
    }).join('')||'<li class="jn-geo-popup-muted">Data customer belum tersedia di snapshot port.</li>';
    const oltId=Number(p.oltId||p.olt_id||0);
    return '<details class="jn-geo-popup-port"><summary><span>'+esc(p.oltName||p.olt_name||'OLT')+' · '+esc(p.slot)+'/'+esc(p.port)+'</span><b>'+number(p.totalOnt)+' ONT</b></summary>'
     +'<div class="jn-geo-popup-port-meta">'+number(p.online)+' online · '+number(p.offline)+' offline · '+number(p.los)+' LOS'+(p.description?' · '+esc(p.description):'')+'</div>'
     +'<div class="jn-geo-popup-actions">'+(type!=='Port'?'<button type="button" class="jn-geo-popup-action" data-inspect-port="'+index+'">Inspect port</button>':'')+(oltId?'<button type="button" class="jn-geo-popup-action" data-inspect-olt="'+oltId+'">Inspect OLT</button>':'')+'</div>'
     +'<ul class="jn-geo-popup-customers">'+customers+'</ul></details>';
   }).join('');
   let actions='';
   if(type==='OLT'&&item.branchId)actions+='<button type="button" class="jn-geo-popup-action" data-inspect-branch="'+Number(item.branchId)+'">Inspect branch</button>';
   if(type==='Branch')oltPoints.filter(o=>Number(o.branchId)===Number(item.id)).forEach(o=>{actions+='<button type="button" class="jn-geo-popup-action" data-inspect-olt="'+Number(o.id)+'">Inspect '+esc(o.name)+'</button>';});
   const lngLat=Array.isArray(coordinate)&&coordinate.length>=2?coordinate:map.getCenter().toArray();
   const rkCustomerHtml=type==='RK'?(item.customerLoadFailed
    ? '<p class="jn-geo-popup-muted">Gagal memuat pelanggan Billing.</p>'
    : '<div class="jn-geo-popup-section-head"><b>PELANGGAN PER SUB-AREA</b><span>'+number(item.customerCount)+' CUSTOMER</span></div>'
      +(item.customerGroups||[]).map(group=>'<details class="jn-geo-popup-port"><summary><span>'+esc(group.name)+'</span><b>'+number((group.customers||[]).length)+' customer</b></summary><ul class="jn-geo-popup-customers">'
       +(group.customers||[]).map(c=>{const idx=customerTargets.push(c)-1;return '<li><span><b>'+esc(c.customerName||c.customerId)+'</b><small>'+esc(c.customerId)+' · '+esc(c.serviceStatus||'-')+'</small></span><button type="button" class="jn-geo-popup-action" data-inspect-customer="'+idx+'">Inspect customer</button></li>';}).join('')
       +'</ul></details>').join('')||''):'';
   const html='<div class="jn-geo-popup-card"><div class="jn-geo-popup-kicker">'+esc(type)+' INTELLIGENCE</div><div class="jn-geo-popup-title">'+esc(title)+'</div><div class="jn-geo-popup-subtitle">'+esc(subtitle)+'</div>'
    +'<span class="jn-geo-status '+statusClass+'">'+status+'</span>'
    +(type==='Customer'?'': '<div class="jn-geo-popup-kpis"><div><b>'+number(stats.ont)+'</b><span>TOTAL ONT</span></div><div><b>'+number(stats.online)+'</b><span>ONLINE</span></div><div><b>'+number(stats.offline)+'</b><span>OFFLINE</span></div><div><b>'+number(stats.los)+'</b><span>LOS</span></div></div>')
    +(type==='Customer'?'<div class="jn-geo-popup-port-meta">Serial number: '+esc(item.serialNumber||item.sn||'-')+'<br>Status ONT: '+esc(item.runState||item.status||'-')+'<br>Customer ID: '+esc(item.customerId||'-')+'<br>Sub-area: '+esc(item.subAreaName||'Belum terpetakan')+'</div>':type==='Branch'?'<div class="jn-geo-popup-port-meta">Kode: '+esc(item.branchCode||'-')+' · ID '+number(item.id)+'<br>Koordinat: '+Number(item.latitude).toFixed(6)+', '+Number(item.longitude).toFixed(6)+'</div>':'')
    +(type==='Customer'&&item.customerId&&customerUrlTemplate?'<div class="jn-geo-popup-actions"><a class="jn-geo-popup-action" href="'+esc(customerUrlTemplate.replace('__CUSTOMER_ID__',encodeURIComponent(String(item.customerId))))+'">Buka Customer Intelligence</a></div>':'')
    +rkCustomerHtml
    +(actions?'<div class="jn-geo-popup-actions">'+actions+'</div>':'')
    +'<div class="jn-geo-popup-section-head"><b>'+(type==='Branch'?'PORT DI BRANCH':'PORT TERHUBUNG')+'</b><span>'+number(list.length)+' PORT</span></div>'
    +(portHtml||'<p class="jn-geo-popup-muted">'+(type==='Branch'?'Pilih OLT untuk melihat port.':'Belum ada port yang cocok dengan elemen ini.')+'</p>')+'</div>';
   if(activeDetailPopup)activeDetailPopup.remove();
   activeDetailPopup=new maplibregl.Popup({closeButton:true,closeOnClick:false,maxWidth:'440px',offset:16})
    .setLngLat(lngLat).setHTML(html).addTo(map);
   const popupElement=activeDetailPopup.getElement();
   popupElement?.querySelectorAll('[data-inspect-customer]').forEach(button=>button.addEventListener('click',()=>{
    const customer=customerTargets[Number(button.dataset.inspectCustomer)];
    if(customer)showDetail(customer,'Customer',lngLat);
   }));
   popupElement?.querySelectorAll('[data-inspect-port]').forEach(button=>button.addEventListener('click',()=>{
    const port=list[Number(button.dataset.inspectPort)];
    if(port)showDetail(port,'Port',lngLat);
   }));
   popupElement?.querySelectorAll('[data-inspect-olt]').forEach(button=>button.addEventListener('click',()=>{
    const olt=oltPoints.find(o=>Number(o.id)===Number(button.dataset.inspectOlt));
    if(olt)showDetail(olt,'OLT',olt.position);
   }));
   popupElement?.querySelectorAll('[data-inspect-branch]').forEach(button=>button.addEventListener('click',()=>{
    const branch=branchPoints.find(b=>Number(b.id)===Number(button.dataset.inspectBranch));
    if(branch)showDetail(branch,'Branch',branch.position);
   }));
  }
  parent.querySelectorAll('[data-geo-layer]').forEach(button=>button.addEventListener('click',()=>{const key=button.dataset.geoLayer;layerState[key]=!layerState[key];button.classList.toggle('is-active',layerState[key]);renderLayers();}));
  search?.addEventListener('input',renderLayers);
  parent.querySelector('[data-geo-reset]')?.addEventListener('click',()=>{search.value='';map.flyTo({center:[106.68,-6.16],zoom:11.5,pitch:48,bearing:-12,duration:900});renderLayers();});
  map.on('load',()=>{
   if(typeof map.setFog==='function'){try{map.setFog({color:'rgb(8, 13, 24)','high-color':'rgb(20, 55, 95)','space-color':'rgb(3, 7, 15)','horizon-blend':0.08});}catch(error){console.warn('[JANETA] Optional map fog disabled:',error);}}
   renderLayers();
   const coords=[...clusterRows.flatMap(a=>a.coordinates||[]).filter(p=>p.length>=2),...rkPoints.map(r=>r.position),...branchPoints.map(b=>b.position),...oltPoints.map(o=>o.position)];
   if(coords.length){const bounds=coords.reduce((b,p)=>b.extend([Number(p[0]),Number(p[1])]),new maplibregl.LngLatBounds());if(!bounds.isEmpty())map.fitBounds(bounds,{padding:{top:75,bottom:75,left:60,right:60},maxZoom:15,duration:900});}
  });
  if(debugRuntime){
   const rows=clusterRows.map(a=>({name:a.name,subAreaId:a.billingSubAreaId,subAreaName:a.billingSubAreaName,portKeys:(a.portKeys||[]).join(', '),matched:a.ports.length,state:a.state}));
   debugRuntime.textContent='MapLibre + deck.gl · '+number(clusterRows.length)+' cluster · '+number(ports.length)+' scan port · '+number(rkPoints.length)+' RK · '+number(branchPoints.length)+' branch. '+JSON.stringify(rows);
  }
  window.addEventListener('resize',()=>map.resize());
 });
});
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
 document.querySelectorAll('[data-geo-map]').forEach(element => {
  if(element.dataset.initialized)return;
  element.dataset.initialized='1';
  if(!window.L){element.textContent='Library peta gagal dimuat. Periksa koneksi CDN.';return;}
  const parent=element.parentElement;
  const areas=JSON.parse(parent.querySelector('[data-geo-map-areas]')?.textContent||'[]');
  const coverage=JSON.parse(parent.querySelector('[data-geo-map-coverage]')?.textContent||'[]');
  const coveragePorts=JSON.parse(parent.querySelector('[data-geo-map-ports]')?.textContent||'[]');
  const rks=JSON.parse(parent.querySelector('[data-geo-map-rks]')?.textContent||'[]');
  const debugRuntime=parent.querySelector('[data-topology-debug-runtime]');
  const debugRows=[];
  const norm=v=>String(v||'').toLocaleUpperCase('id-ID').replace(/^CLUSTER\s+/,'').replace(/[^A-Z0-9]/g,'');
  const esc=v=>String(v??'-').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
  const fmt=v=>new Intl.NumberFormat('id-ID').format(Number(v||0));
  const uniquePorts=ports=>[...new Map((ports||[]).map(p=>[String(p.olt_id??p.oltId??'')+':'+String(p.slot)+'/'+String(p.port),p])).values()];
  const clusterPorts=polygon=>{
   const finish=(ports,strategy,extra={})=>{const unique=uniquePorts(ports);polygon.__topologyDebug={strategy,linkedKeyCount:Array.isArray(polygon.portKeys)?polygon.portKeys.length:0,...extra};return unique;};
   const key=Number(polygon.billingSubAreaId||0);
   const nameKey=norm(polygon.billingSubAreaName||polygon.name);
   const parentKey=norm(polygon.billingAreaName);
   // Match directly against persisted port-to-Billing-sub-area links.
   // The nested area/kelurahan hierarchy is retained only as a fallback.
   const linkedKeys=Array.isArray(polygon.portKeys)?polygon.portKeys.map(String):[];
   if(linkedKeys.length){
    const linkedSet=new Set(linkedKeys);
    const linkedMatches=coveragePorts.filter(port=>linkedSet.has(String(port.olt_id??port.oltId)+':'+String(port.slot)+'/'+String(port.port)));
    if(linkedMatches.length)return finish(linkedMatches,'polygon.portKeys',{linkedMatchedCount:linkedMatches.length});
   }
   const directMatches=coveragePorts.filter(port=>{
    const meta=port.coverage||{};
    const items=Array.isArray(meta.subAreaItems)?meta.subAreaItems:[];
    const itemMatch=items.some(item=>{
     const itemId=Number(item.id??item.billing_sub_area_id??0);
     const itemName=norm(item.name??item.sub_area_name);
     const itemArea=norm(item.areaName??item.area_name);
     return (key>0&&itemId===key)
      ||(itemName===nameKey&&(!parentKey||!itemArea||itemArea===parentKey));
    });
    // Older coverage rows may have the textual sub-area but incomplete/missing
    // pivot metadata. Do not stop matching just because other sub-area items exist.
    const names=String(meta.subAreas??meta.sub_areas??'').split(',').map(norm);
    const areas=String(meta.areas||'').split(',').map(norm);
    const legacyMatch=names.includes(nameKey)&&(!parentKey||!areas.length||areas.includes(parentKey));
    return itemMatch||legacyMatch;
   });
   if(directMatches.length)return finish(directMatches,'coverage.subAreaItems / legacy text',{directMatchedCount:directMatches.length});
   const parentAreas=parentKey?coverage.filter(a=>norm(a.name)===parentKey):coverage;
   const subAreas=parentAreas.flatMap(area=>(area.kelurahans||[]).flatMap(kel=>kel.subAreas||[]));
   const idMatches=key>0?subAreas.filter(sub=>Number(sub.id)===key):[];
   const matches=idMatches.length?idMatches:subAreas.filter(sub=>norm(sub.name)===nameKey);
   return finish(matches.flatMap(sub=>sub.ports||[]),'coverage hierarchy fallback',{hierarchySubAreaMatchCount:matches.length});
  };
  const sum=ports=>uniquePorts(ports).reduce((s,p)=>{s.ont+=Number(p.totalOnt||0);s.online+=Number(p.online||0);s.offline+=Number(p.offline||0);s.los+=Number(p.los||0);return s;},{ont:0,online:0,offline:0,los:0});
  const customerList=(onts,status)=>onts.filter(o=>o.status===status).map(o=>'<li>'+esc((o.customerName||'Nama belum tersedia')+' · '+(o.customerId||'Tanpa ID'))+' <small>ONT '+esc(o.ontId||'-')+'</small></li>').join('')||'<li>- Tidak ada pelanggan</li>';
  const portDetails=ports=>uniquePorts(ports).map(p=>{
   const onts=p.onts||[],on=onts.filter(o=>o.status==='online'),off=onts.filter(o=>o.status!=='online');
   const scoped=Boolean(p.__subAreaScoped);
   const totalOnt=scoped?onts.length:Number(p.totalOnt||0);
   const onlineCount=scoped?on.length:Number(p.online||0);
   const offlineCount=scoped?off.length:Number(p.offline||0);
   const losCount=scoped?onts.filter(o=>String(o.lastDownCause||'').toLowerCase().includes('los')).length:Number(p.los||0);
   return '<details class="jn-map-port"><summary class="jn-map-port-title"><span>'+esc(p.olt_name||p.oltName||'OLT')+' · Slot '+fmt(p.slot)+' / Port '+fmt(p.port)+'</span><small>'+fmt(totalOnt)+' ONT · '+fmt(onlineCount)+' online</small></summary>'
    +'<div class="jn-map-port-meta">'+(p.description?esc(p.description)+' · ':'')+fmt(offlineCount)+' offline · '+fmt(losCount)+' LOS</div>'
    +'<div class="jn-map-customer-columns"><div class="jn-map-customer-list online"><strong>ONLINE ('+fmt(on.length)+')</strong><ul>'+customerList(onts,'online')+'</ul></div>'
    +'<div class="jn-map-customer-list offline"><strong>OFFLINE ('+fmt(off.length)+')</strong><ul>'+customerList(onts,'offline')+'</ul></div></div></details>';
  }).join('')||'<div class="jn-map-port-meta">Tidak ada customer pada sub-area ini.</div>';
  const popupHtml=(title,subtitle,source,ports,subAreaId=undefined)=>{
   // A polygon popup is scoped to its Billing sub-area. Port membership alone is
   // not enough because one GPON port can serve multiple sub-areas.
   const scoped=subAreaId!==undefined;
   const displayPorts=scoped
    ? (Number(subAreaId)>0?uniquePorts(ports).map(p=>({...p,onts:(p.onts||[]).filter(o=>Number(o.subAreaId||0)===Number(subAreaId)),__subAreaScoped:true})).filter(p=>p.onts.length):[])
    : uniquePorts(ports);
   const s=scoped?displayPorts.reduce((total,p)=>{
    const onts=p.onts||[],online=onts.filter(o=>o.status==='online');
    total.ont+=onts.length;total.online+=online.length;total.offline+=onts.length-online.length;
    total.los+=onts.filter(o=>String(o.lastDownCause||'').toLowerCase().includes('los')).length;
    return total;
   },{ont:0,online:0,offline:0,los:0}):sum(displayPorts);
   const id='map-detail-'+Math.random().toString(36).slice(2);
   return '<div><strong>'+esc(title)+'</strong><div style="margin:4px 0;font-size:11px;color:#64748b">'+esc(subtitle)+'</div>'
    +'<div style="font-size:10px;color:#64748b">'+esc(source)+'</div><b>'+fmt(displayPorts.length)+' port terhubung</b>'
    +'<div style="display:grid;grid-template-columns:1fr 1fr;gap:5px;margin-top:8px;font-size:11px">'
    +'<span>Total ONT: <b>'+fmt(s.ont)+'</b></span><span>Online: <b>'+fmt(s.online)+'</b></span>'
    +'<span>Offline: <b>'+fmt(s.offline)+'</b></span><span>LOS: <b>'+fmt(s.los)+'</b></span></div>'
    +'<button type="button" class="jn-map-detail-toggle" data-detail-toggle="'+id+'">Tampilkan port terhubung</button>'
    +'<div class="jn-map-detail" id="'+id+'">'+portDetails(displayPorts)+'</div></div>';
  };
  const map=L.map(element,{scrollWheelZoom:true,doubleClickZoom:true,zoomControl:true,zoomSnap:.25,minZoom:10,maxZoom:19});
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap'}).addTo(map);
  const bounds=[];
  areas.forEach(area=>{
   const points=(area.coordinates||[]).map(p=>[Number(p[1]),Number(p[0])]).filter(p=>Number.isFinite(p[0])&&Number.isFinite(p[1]));
   if(points.length<3)return;
   points.forEach(p=>bounds.push(p));
   const ports=clusterPorts(area),s=sum(ports),color=!ports.length?'#89919d':s.los?'#dc2626':s.offline?'#d97706':'#16a34a';
   const polygon=L.polygon(points,{color,weight:2,opacity:.95,fillColor:color,fillOpacity:ports.length?.28:.10}).addTo(map);
   debugRows.push({name:area.name,subAreaId:area.billingSubAreaId,subAreaName:area.billingSubAreaName,portKeys:(area.portKeys||[]).join(', '),strategy:area.__topologyDebug?.strategy||'unknown',linkedKeys:area.__topologyDebug?.linkedKeyCount||0,matched:ports.length});
   polygon.bindTooltip(esc(area.name),{sticky:true});
   polygon.bindPopup(popupHtml(area.name,area.billingSubAreaName?'Sub-area: '+area.billingSubAreaName+' · Area: '+(area.billingAreaName||'-')+' (ID '+area.billingAreaId+')':'Belum dipetakan ke sub-area Billing',area.source||'Area coordinates',ports,area.billingSubAreaId??null),{maxWidth:480,minWidth:300,autoPan:true});
   polygon.on('mouseover',()=>polygon.setStyle({weight:3,fillOpacity:.4}));
   polygon.on('mouseout',()=>polygon.setStyle({weight:2,fillOpacity:ports.length?.28:.10}));
  });
  rks.forEach(rk=>{
   const pos=[Number(rk.latitude),Number(rk.longitude)];
   if(!Number.isFinite(pos[0])||!Number.isFinite(pos[1]))return;
   bounds.push(pos);
   const ports=uniquePorts(rk.ports||[]);
   const marker=L.circleMarker(pos,{radius:7,color:'#164194',weight:2,fillColor:'#60a5fa',fillOpacity:.95}).addTo(map);
   marker.bindTooltip(esc(rk.name||'RK'));
   marker.bindPopup(popupHtml(rk.name||'RK',rk.location||'Lokasi RK','Radius · RK ID '+rk.id,ports),{maxWidth:480,minWidth:300,autoPan:true});
  });
  map.on('popupopen',event=>{
   const popup=event.popup.getElement();
   popup?.querySelectorAll('[data-detail-toggle]').forEach(button=>button.addEventListener('click',()=>{
    const detail=popup.querySelector('#'+button.dataset.detailToggle);
    const open=detail?.classList.toggle('is-open');
    button.textContent=open?'Sembunyikan rincian port':'Tampilkan port terhubung';
   }));
  });
  if(debugRuntime){const rows=debugRows.map(row=>'<tr><td>'+esc(row.name)+'</td><td>'+esc(row.subAreaName||'-')+' (#'+esc(row.subAreaId||'-')+')</td><td>'+esc(row.portKeys||'-')+'</td><td>'+esc(row.strategy)+'</td><td>'+fmt(row.matched)+' / '+fmt(row.linkedKeys)+' key</td></tr>').join('');debugRuntime.innerHTML='<p>Browser: '+fmt(areas.length)+' polygon · '+fmt(coveragePorts.length)+' scan port · '+fmt(rks.length)+' RK</p><table><thead><tr><th>Polygon</th><th>Billing sub-area</th><th>portKeys</th><th>Strategi</th><th>Matched</th></tr></thead><tbody>'+rows+'</tbody></table>';console.groupCollapsed('[JANETA][Topology Debug] Polygon-to-port matching');console.table(debugRows);console.log({polygonCount:areas.length,coverageHierarchyCount:coverage.length,scanPortCount:coveragePorts.length,rkCount:rks.length});console.groupEnd();}
  if(bounds.length)map.fitBounds(bounds,{padding:[42,42],maxZoom:17});
  else map.setView([-6.2,106.7],12);
  setTimeout(()=>{map.invalidateSize();if(bounds.length&&map.getZoom()<12)map.setZoom(12);},150);
 });
});
</script>

@endpush
