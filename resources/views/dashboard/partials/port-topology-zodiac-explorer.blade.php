@php
    // The explorer owns its data preparation so it does not depend on the old constellation partial.
    $topologyPorts = collect($monitorPanels)->flatMap(fn ($panel) =>
        collect(data_get($panel['scan'], 'slots', []))->flatMap(fn ($slot) =>
            collect($slot['ports'] ?? [])->map(fn ($port) => array_merge($port, [
                'slot' => $slot['slot'], 'olt_id' => $panel['olt']->id,
                'olt_name' => $panel['olt']->name, 'frame' => $panel['frame'],
            ]))
        )
    )->values();

    $zodiacSplit = fn ($value, $fallback) => collect(explode(',', (string) ($value ?? '')))
        ->map(fn ($item) => trim($item))->filter()->values()->all() ?: [$fallback];

    $zodiacAreaHierarchy = $topologyPorts
        ->flatMap(function ($port) use ($zodiacSplit) {
            return collect($zodiacSplit($port['coverage']['areas'] ?? null, 'Tanpa Area'))
                ->map(fn ($name) => ['name' => $name, 'port' => $port]);
        })
        ->groupBy('name')
        ->map(function ($areaItems, $areaName) use ($zodiacSplit) {
            $areaPorts = $areaItems->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? '').'/'.($port['frame'] ?? '').'/'.($port['slot'] ?? '').'/'.($port['port'] ?? ''));
            $kelurahans = $areaPorts->flatMap(function ($port) use ($zodiacSplit) {
                return collect($zodiacSplit($port['coverage']['kelurahans'] ?? null, 'Tanpa Kelurahan'))
                    ->map(fn ($name) => ['name' => $name, 'port' => $port]);
            })->groupBy('name')->map(function ($kelurahanItems, $kelurahanName) use ($zodiacSplit, $areaName) {
                $kelurahanPorts = $kelurahanItems->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? '').'/'.($port['frame'] ?? '').'/'.($port['slot'] ?? '').'/'.($port['port'] ?? ''));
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
                        'ports' => $items->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? '').'/'.($port['frame'] ?? '').'/'.($port['slot'] ?? '').'/'.($port['port'] ?? ''))->values(),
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


        if ($clusterSubAreaIds->isNotEmpty()) {
            $pivotRows = \Illuminate\Support\Facades\DB::table('olt_port_coverage_sub_areas as link')
                ->join('olt_port_coverage_snapshots as coverage', 'coverage.id', '=', 'link.olt_port_coverage_snapshot_id')
                ->whereIn('link.billing_sub_area_id', $clusterSubAreaIds)
                ->get(['link.billing_sub_area_id', 'coverage.olt_id', 'coverage.frame', 'coverage.slot', 'coverage.port']);

            $clusterPortKeys = $pivotRows
                ->groupBy(fn ($row) => (int) $row->billing_sub_area_id)
                ->map(fn ($rows) => $rows->map(fn ($row) => (int) $row->olt_id.'/'.(int) $row->frame.'/'.(int) $row->slot.'/'.(int) $row->port)->unique()->values()->all());

            // Fallback: older coverage rows may have textual sub_areas but no pivot.
            $coverageTextRows = \Illuminate\Support\Facades\DB::table('olt_port_coverage_snapshots')
                ->get(['olt_id', 'frame', 'slot', 'port', 'sub_areas', 'areas']);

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
                })->map(fn ($row) => (int) $row->slot.'/'.(int) $row->port);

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

@endphp
<section class="jn-zodiac-explorer" data-zodiac-explorer>
    <header class="jn-zodiac-explorer-head">
        <div>
            <div class="jn-zodiac-kicker">PON PORT TOPOLOGY · ALL OLT</div>
            <h3 class="jn-zodiac-title">Topologi Geografis <span>· Network Map</span></h3>
            <p class="jn-zodiac-subtitle">Peta cakupan OLT, cluster, RK dan infrastruktur jaringan.</p>
        </div>
        <div class="jn-zodiac-actions">
            <div class="jn-zodiac-total"><strong>{{ $zodiacAreaHierarchy->count() }}</strong><span>AREA CAKUPAN</span></div>
            <button type="button" class="jn-zodiac-fullscreen" data-zodiac-fullscreen>⛶ <span>Fullscreen</span></button>
        </div>
    </header>

    @once
    <section class="jn-geo-map-section">
        <div class="jn-rk-map-heading"><div><div class="jn-zodiac-kicker">GEO NETWORK MAP · CLUSTER + RK</div><h4>Peta Area &amp; RK</h4><p>Layer OLT, RK, area dan infrastruktur dapat ditampilkan atau disembunyikan. Klik objek untuk melihat detail.</p></div><strong>{{ $areaCoordinateMap->count() }} Cluster · {{ $rkLocations->count() }} RK</strong></div>
        <div class="jn-infra-controls" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:12px 0">
            <label>Infrastruktur
                <select data-infra-kind style="padding:7px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-panel);color:var(--jn-text)">
                    <option value="">Semua jenis</option>
                </select>
            </label>
            <input data-infra-search placeholder="Cari kode / nama / cluster" aria-label="Cari infrastruktur" style="padding:7px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-panel);color:var(--jn-text)">
            <span data-infra-count style="font-size:11px;color:var(--jn-text-muted)"></span>
        </div>
        @if(auth()->user()?->hasPermission('access.manage'))
        <div data-bulk-panel style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:10px 0;padding:10px;border:1px solid var(--jn-border);border-radius:8px">
            <button type="button" class="jn-map-detail-toggle" data-bulk-start="rectangle">▧ Blok persegi</button>
            <button type="button" class="jn-map-detail-toggle" data-bulk-start="polygon">⬡ Gambar polygon</button>
            <button type="button" class="jn-map-detail-toggle" data-bulk-finish hidden>Selesai polygon</button>
            <button type="button" class="jn-map-detail-toggle" data-bulk-clear>Batal / reset</button>
            <span data-bulk-count>0 titik dipilih</span>
            <select data-bulk-kind aria-label="Tipe baru" style="padding:7px;background:var(--jn-panel);color:var(--jn-text);border:1px solid var(--jn-border);border-radius:7px">
                <option value="">Pilih tipe baru</option>
                @foreach(\App\Http\Controllers\MapInfrastructureTypeController::TYPES as $type)
                <option value="{{ $type }}">{{ strtoupper($type) }}</option>
                @endforeach
            </select>
            <button type="button" class="jn-map-detail-toggle" data-bulk-save disabled>Update terpilih</button>
            <small data-bulk-status role="status" style="flex-basis:100%;color:var(--jn-text-muted)">Pilih metode blok untuk menyeleksi titik infrastruktur.</small>
        </div>
        @endif
        <div class="jn-geo-map-canvas" data-geo-map></div>
        <div class="jn-cluster-map-legend"><span><i class="online"></i> ONT online</span><span><i class="warning"></i> Ada ONT offline</span><span><i class="danger"></i> Ada LOS</span><span><i></i> Belum ada port cocok</span><span>● Marker RK</span></div>
        <p class="jn-geo-map-note">Polygon merupakan area estimasi dari sumber KML, bukan batas administrasi resmi. Gunakan tombol “Tampilkan port terhubung” pada popup untuk membuka rincian port dan pelanggan.</p>
        <script type="application/json" data-geo-map-areas>@json($areaCoordinateMap)</script>
        <script type="application/json" data-geo-map-coverage>@json($zodiacAreaHierarchy)</script>
        <script type="application/json" data-geo-map-ports>@json($topologyPorts)</script>
        <script type="application/json" data-geo-map-infrastructure>@json($infrastructurePoints ?? [])</script>
        <script type="application/json" data-geo-map-olts>@json($mapOlts ?? [])</script>
        <script type="application/json" data-geo-map-rks>@json($rkLocations)</script>
    </section>
    @endonce
</section>
<style>
.jn-bulk-drawing .leaflet-marker-pane,.jn-bulk-drawing .leaflet-overlay-pane,.jn-bulk-drawing .leaflet-shadow-pane,.jn-bulk-drawing .leaflet-tooltip-pane{pointer-events:none!important}
.jn-infra-pin{display:grid;place-items:center;width:22px;height:22px;border:2px solid white;border-radius:6px;background:var(--pin-color);color:white;box-shadow:0 2px 6px #0006;font:800 10px system-ui}.jn-olt-marker span,.jn-rk-marker span{display:grid;place-items:center;width:100%;height:100%;border:2px solid #fff;box-shadow:0 2px 8px #0006;font:800 10px system-ui;color:white;background:#164194;border-radius:7px}.jn-rk-marker span{background:#2563eb;border-radius:50%;font-size:9px}.jn-geo-map-section .leaflet-control-layers{background:var(--jn-panel);color:var(--jn-text);border:1px solid var(--jn-border);border-radius:10px;font:600 12px system-ui;box-shadow:0 3px 12px #0003}.jn-geo-map-section .leaflet-control-layers label{padding:3px 0}.jn-geo-map-section{margin:0 0 16px;padding:16px;border:1px solid var(--jn-border);border-radius:12px;background:var(--jn-surface)}.jn-geo-map-canvas{height:680px;border:1px solid var(--jn-border);border-radius:10px;z-index:0;background:var(--jn-panel)}.jn-geo-map-section .leaflet-popup-content-wrapper,.jn-geo-map-section .leaflet-popup-tip{background:var(--jn-panel);color:var(--jn-text)}.jn-geo-map-section .leaflet-popup-content{margin:13px 15px;line-height:1.5;max-height:440px;overflow:auto}.jn-cluster-map-legend{display:flex;gap:14px;flex-wrap:wrap;margin-top:11px;font-size:10px;color:var(--jn-text-muted)}.jn-cluster-map-legend span{display:flex;align-items:center;gap:5px}.jn-cluster-map-legend i{display:inline-block;width:9px;height:9px;border-radius:50%;background:#89919d}.jn-cluster-map-legend i.online{background:#16a34a}.jn-cluster-map-legend i.warning{background:#d97706}.jn-cluster-map-legend i.danger{background:#dc2626}.jn-geo-map-note{margin-top:8px;font-size:10px;color:var(--jn-text-muted)}.jn-map-detail-toggle{margin-top:10px;padding:7px 10px;border:1px solid #3976cf;border-radius:7px;background:#164194;color:#fff;font-size:11px;font-weight:750;cursor:pointer}.jn-map-detail{display:none;margin-top:10px;padding-top:9px;border-top:1px solid var(--jn-border)}.jn-map-detail.is-open{display:block}.jn-map-port{padding:8px 0;border-bottom:1px solid var(--jn-border)}.jn-map-port-title{font-weight:800;font-size:11px;color:var(--jn-text-strong)}.jn-map-port-meta{font-size:10px;color:var(--jn-text-muted)}.jn-map-customer-columns{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:7px}.jn-map-customer-list{padding:7px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-surface)}.jn-map-customer-list strong{display:block;font-size:10px;margin-bottom:4px}.jn-map-customer-list ul{margin:0;padding-left:15px;font-size:10px;max-height:130px;overflow:auto}.jn-map-customer-list li{margin:2px 0;overflow-wrap:anywhere}.jn-map-customer-list.online strong{color:#16a34a}.jn-map-customer-list.offline strong{color:#dc2626}@media(max-width:600px){.jn-geo-map-canvas{height:560px}.jn-geo-map-section{padding:10px}.jn-map-customer-columns{grid-template-columns:1fr}}
.jn-zodiac-explorer{position:relative;margin:18px 0 22px;padding:20px;border:1px solid var(--jn-border);border-radius:16px;overflow:hidden;background:radial-gradient(ellipse at 50% 0%,rgba(22,65,148,.18),transparent 62%),var(--jn-panel)}
.jn-zodiac-explorer-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:14px}.jn-zodiac-kicker,.jn-zodiac-inspector-kicker{font-size:9px;letter-spacing:.16em;font-weight:800;color:var(--jn-text-muted)}.jn-zodiac-title{margin-top:5px;font-size:18px;font-weight:850;color:var(--jn-text-strong)}.jn-zodiac-title span{font-size:12px;font-weight:500;color:var(--jn-text-muted)}.jn-zodiac-subtitle{margin-top:5px;font-size:11px;color:var(--jn-text-muted)}
.jn-zodiac-actions{display:flex;align-items:center;gap:14px}.jn-zodiac-total{display:flex;flex-direction:column;align-items:flex-end}.jn-zodiac-total strong{font:800 23px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-zodiac-total span{font-size:8px;letter-spacing:.12em;color:var(--jn-text-muted)}.jn-zodiac-fullscreen{border:1px solid var(--jn-border);border-radius:8px;padding:8px 11px;background:var(--jn-surface);color:var(--jn-text);font-size:10px;font-weight:750}
.jn-zodiac-explorer:fullscreen{width:100vw;height:100vh;margin:0;padding:24px;border:0;border-radius:0;overflow:auto;background:var(--jn-bg)}.jn-zodiac-explorer:fullscreen .jn-zodiac-map{min-height:calc(100vh - 210px)}.jn-zodiac-explorer:fullscreen .jn-zodiac-map svg{min-height:calc(100vh - 220px)}
.jn-zodiac-breadcrumb{display:flex;align-items:center;flex-wrap:wrap;gap:6px;min-height:32px;margin:4px 0 12px}.jn-zodiac-crumb{border:0;border-radius:6px;padding:6px 9px;background:transparent;color:var(--jn-text-muted);font-size:10px;font-weight:750;cursor:pointer}.jn-zodiac-crumb[aria-current=page],.jn-zodiac-crumb:hover{background:var(--jn-active);color:var(--jn-text-strong)}.jn-zodiac-crumb-sep{color:var(--jn-text-muted);font-size:10px}
.jn-zodiac-map-shell{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:14px;align-items:stretch}.jn-zodiac-map{position:relative;min-width:0;min-height:490px;border:1px solid var(--jn-border);border-radius:13px;overflow:hidden;background:radial-gradient(ellipse at 50% 42%,rgba(37,99,235,.10),transparent 60%),linear-gradient(rgba(100,140,200,.045) 1px,transparent 1px),linear-gradient(90deg,rgba(100,140,200,.045) 1px,transparent 1px),var(--jn-surface);background-size:auto,28px 28px,28px 28px,auto}.jn-zodiac-map:before,.jn-zodiac-map:after{content:"";position:absolute;left:50%;top:47%;border:1px solid rgba(59,130,246,.12);border-radius:50%;transform:translate(-50%,-50%);pointer-events:none}.jn-zodiac-map:before{width:340px;height:340px}.jn-zodiac-map:after{width:500px;height:500px;border-style:dashed}.jn-zodiac-map svg{position:relative;z-index:1;display:block;width:100%;height:100%;min-height:490px;overflow:visible}.jn-zodiac-map .map-links path{fill:none;stroke:#4388e8;stroke-width:1.6;stroke-opacity:.42;stroke-dasharray:5 6;animation:jnZodiacFlow 16s linear infinite}.jn-zodiac-map .map-links path.active{stroke:#60a5fa;stroke-opacity:.9;stroke-width:2.5}.jn-zodiac-map .map-node{cursor:pointer;outline:none}.jn-zodiac-map .map-node rect{fill:var(--jn-panel);stroke:rgba(75,139,230,.55);stroke-width:1.4;filter:drop-shadow(0 7px 12px rgba(0,0,0,.16));transition:stroke .2s,filter .2s,fill .2s}.jn-zodiac-map .map-node:hover rect,.jn-zodiac-map .map-node:focus rect{stroke:#60a5fa;stroke-width:2.5;filter:drop-shadow(0 0 10px rgba(59,130,246,.38))}.jn-zodiac-map .map-node .node-title{fill:var(--jn-text-strong);font-size:14px;font-weight:800}.jn-zodiac-map .map-node .node-meta{fill:var(--jn-text-muted);font-size:10px}.jn-zodiac-map .map-node .node-kicker{fill:#60a5fa;font-size:8px;font-weight:800;letter-spacing:1.5px}.jn-zodiac-map .node-dot{fill:#22c55e;stroke:var(--jn-panel);stroke-width:3}.jn-zodiac-map .node-dot.warn{fill:#eab308}.jn-zodiac-map .node-dot.bad{fill:#ef4444}.jn-zodiac-map .olt-core{fill:#164194;stroke:#75aaff;stroke-width:2;filter:drop-shadow(0 0 18px rgba(37,99,235,.5))}.jn-zodiac-map .olt-ring{fill:none;stroke:#3b82f6;stroke-opacity:.55;stroke-dasharray:4 7;animation:jnZodiacOrbit 22s linear infinite;transform-origin:550px 68px}.jn-zodiac-map .olt-label{fill:white;font-size:15px;font-weight:900}.jn-zodiac-map .olt-name{fill:#dbeafe;font-size:10px;font-weight:700}.jn-zodiac-map .map-node.enter{transform-box:fill-box;transform-origin:center;animation:jnZodiacNodeIn .48s cubic-bezier(.2,.8,.2,1) both}.jn-zodiac-map .map-links.enter{animation:jnZodiacLinkIn .5s ease both}
.jn-zodiac-inspector{padding:15px;border:1px solid var(--jn-border);border-radius:13px;background:var(--jn-surface);min-width:0}.jn-zodiac-inspector-name{display:block;margin-top:8px;font-size:15px;font-weight:850;color:var(--jn-text-strong);overflow-wrap:anywhere}.jn-zodiac-inspector-hint{margin-top:6px;font-size:10px;line-height:1.5;color:var(--jn-text-muted)}.jn-zodiac-inspector-stats{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:16px}.jn-zodiac-stat{padding:10px;border:1px solid var(--jn-border);border-radius:9px;background:var(--jn-panel)}.jn-zodiac-stat strong{display:block;font:800 19px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-zodiac-stat span{display:block;margin-top:3px;font-size:9px;color:var(--jn-text-muted)}
@keyframes jnZodiacFlow{to{stroke-dashoffset:-220}}@keyframes jnZodiacOrbit{to{transform:rotate(360deg)}}@keyframes jnZodiacNodeIn{from{opacity:0;scale:.5}to{opacity:1;scale:1}}@keyframes jnZodiacLinkIn{from{opacity:0;stroke-dashoffset:70}to{opacity:1;stroke-dashoffset:0}}
@media(max-width:850px){.jn-zodiac-map-shell{grid-template-columns:1fr}.jn-zodiac-inspector-stats{grid-template-columns:repeat(3,1fr)}.jn-zodiac-map{min-height:390px}.jn-zodiac-map svg{min-height:390px}}@media(max-width:600px){.jn-zodiac-explorer{padding:12px}.jn-zodiac-title span{display:block;margin-top:3px}.jn-zodiac-actions{gap:8px}.jn-zodiac-map{overflow-x:auto}.jn-zodiac-map svg{min-width:760px}.jn-zodiac-inspector-stats{grid-template-columns:repeat(2,1fr)}}@media(prefers-reduced-motion:reduce){.jn-zodiac-map *{animation:none!important;transition:none!important}}
</style>
@push('scripts')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/MarkerCluster.Default.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.markercluster/1.5.3/leaflet.markercluster.js"></script>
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
  const norm=v=>String(v||'').toLocaleUpperCase('id-ID').replace(/^CLUSTER\s+/,'').replace(/[^A-Z0-9]/g,'');
  const esc=v=>String(v??'-').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
  const fmt=v=>new Intl.NumberFormat('id-ID').format(Number(v||0));
  const uniquePorts=ports=>[...new Map((ports||[]).map(p=>[String(p.olt_id??'')+'/'+String(p.frame??'')+'/'+String(p.slot)+'/'+String(p.port),p])).values()];
  const clusterPorts=polygon=>{
   const key=Number(polygon.billingSubAreaId||0);
   const nameKey=norm(polygon.billingSubAreaName||polygon.name);
   const parentKey=norm(polygon.billingAreaName);
   // Match directly against persisted port-to-Billing-sub-area links.
   // The nested area/kelurahan hierarchy is retained only as a fallback.
   const linkedKeys=Array.isArray(polygon.portKeys)?polygon.portKeys.map(String):[];
   if(linkedKeys.length){
    const linkedSet=new Set(linkedKeys);
    const linkedMatches=coveragePorts.filter(p=>linkedSet.has([p.olt_id,p.frame,p.slot,p.port].join('/')));
    if(linkedMatches.length)return uniquePorts(linkedMatches);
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
   if(directMatches.length)return uniquePorts(directMatches);
   const parentAreas=parentKey?coverage.filter(a=>norm(a.name)===parentKey):coverage;
   const subAreas=parentAreas.flatMap(area=>(area.kelurahans||[]).flatMap(kel=>kel.subAreas||[]));
   const idMatches=key>0?subAreas.filter(sub=>Number(sub.id)===key):[];
   const matches=idMatches.length?idMatches:subAreas.filter(sub=>norm(sub.name)===nameKey);
   return uniquePorts(matches.flatMap(sub=>sub.ports||[]));
  };
  const sum=ports=>uniquePorts(ports).reduce((s,p)=>{s.ont+=Number(p.totalOnt||0);s.online+=Number(p.online||0);s.offline+=Number(p.offline||0);s.los+=Number(p.los||0);return s;},{ont:0,online:0,offline:0,los:0});
  const customerList=(onts,status)=>onts.filter(o=>o.status===status).map(o=>'<li>'+esc((o.customerName||'Nama belum tersedia')+' · '+(o.customerId||'Tanpa ID'))+' <small>ONT '+esc(o.ontId||'-')+'</small></li>').join('')||'<li>- Tidak ada pelanggan</li>';
  const portDetails=(ports,subAreaId=null)=>uniquePorts(ports).map(p=>{
   const onts=(p.onts||[]).filter(o=>subAreaId===null||Number(o.billingSubAreaId||0)===Number(subAreaId)),on=onts.filter(o=>o.status==='online'),off=onts.filter(o=>o.status!=='online');
   if(!onts.length)return '';
   return '<div class="jn-map-port"><div class="jn-map-port-title">Slot '+fmt(p.slot)+' / Port '+fmt(p.port)+(p.description?' · '+esc(p.description):'')+'</div>'
    +'<div class="jn-map-port-meta">'+fmt(onts.length)+' ONT · '+fmt(on.length)+' online · '+fmt(off.length)+' offline · '+fmt(onts.filter(o=>String(o.lastDownCause||'').toLowerCase().includes('los')).length)+' LOS</div>'
    +'<div class="jn-map-customer-columns"><div class="jn-map-customer-list online"><strong>ONLINE ('+fmt(on.length)+')</strong><ul>'+customerList(onts,'online')+'</ul></div>'
    +'<div class="jn-map-customer-list offline"><strong>OFFLINE ('+fmt(off.length)+')</strong><ul>'+customerList(onts,'offline')+'</ul></div></div></div>';
  }).join('')||'<div class="jn-map-port-meta">Belum ada port terhubung.</div>';
  const popupHtml=(title,subtitle,source,ports,subAreaId=null)=>{
   const scopedPorts=uniquePorts(ports).map(p=>({...p,onts:(p.onts||[]).filter(o=>subAreaId===null||Number(o.billingSubAreaId||0)===Number(subAreaId))}));
   const scopedOnts=scopedPorts.flatMap(p=>p.onts||[]);
   const s={ont:scopedOnts.length,online:scopedOnts.filter(o=>o.status==='online').length,offline:scopedOnts.filter(o=>o.status!=='online').length,los:scopedOnts.filter(o=>String(o.lastDownCause||'').toLowerCase().includes('los')).length};
   const id='map-detail-'+Math.random().toString(36).slice(2);
   return '<div><strong>'+esc(title)+'</strong><div style="margin:4px 0;font-size:11px;color:#64748b">'+esc(subtitle)+'</div>'
    +'<div style="font-size:10px;color:#64748b">'+esc(source)+'</div><b>'+fmt(ports.length)+' port terhubung</b>'+(subAreaId!==null?'<div style="font-size:10px;color:#64748b">Customer difilter berdasarkan Billing sub-area ID '+fmt(subAreaId)+'</div>':'')
    +'<div style="display:grid;grid-template-columns:1fr 1fr;gap:5px;margin-top:8px;font-size:11px">'
    +'<span>Total ONT: <b>'+fmt(s.ont)+'</b></span><span>Online: <b>'+fmt(s.online)+'</b></span>'
    +'<span>Offline: <b>'+fmt(s.offline)+'</b></span><span>LOS: <b>'+fmt(s.los)+'</b></span></div>'
    +'<button type="button" class="jn-map-detail-toggle" data-detail-toggle="'+id+'">Tampilkan port terhubung</button>'
    +'<div class="jn-map-detail" id="'+id+'">'+portDetails(scopedPorts,subAreaId)+'</div></div>';
  };
  const map=L.map(element,{scrollWheelZoom:true,doubleClickZoom:true,zoomControl:true,zoomSnap:.25,minZoom:10,maxZoom:19});
  const street=L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap contributors'}).addTo(map);
  const satellite=L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',{maxZoom:19,attribution:'Tiles &copy; Esri'});
  const terrain=L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',{maxZoom:17,attribution:'&copy; OpenStreetMap contributors, SRTM | OpenTopoMap'});

  const bounds=[];
  const areaLayer=L.layerGroup().addTo(map);
  const rkLayer=L.layerGroup().addTo(map);
  const infrastructure=JSON.parse(parent.querySelector('[data-geo-map-infrastructure]')?.textContent||'[]');
  const infraLayer=L.layerGroup().addTo(map);
  const kindSelect=parent.querySelector('[data-infra-kind]');
  const searchInput=parent.querySelector('[data-infra-search]');
  const countLabel=parent.querySelector('[data-infra-count]');
  const oltLayer=L.layerGroup().addTo(map);
  const infraLayers={odp:L.markerClusterGroup({chunkedLoading:true,maxClusterRadius:40,disableClusteringAtZoom:18}).addTo(map),closure:L.layerGroup().addTo(map),handhole:L.layerGroup().addTo(map)};
  const colors={odp:'#0d9488',closure:'#d97706',handhole:'#8b5cf6'};
  const kinds=[...new Set(infrastructure.map(p=>String(p.kind||'odp').toLowerCase()))].sort();
  kinds.forEach(kind=>{const option=document.createElement('option');option.value=kind;option.textContent=kind.toUpperCase();kindSelect?.appendChild(option);});
  const infraMarkers=infrastructure.map(p=>{
   const lat=Number(p.latitude),lng=Number(p.longitude),kind=String(p.kind||'odp').toLowerCase();
   if(p.latitude===null||p.longitude===null||!Number.isFinite(lat)||!Number.isFinite(lng))return null;
   const color=colors[kind]||'#64748b';
   const marker=L.marker([lat,lng],{icon:L.divIcon({className:'jn-infra-marker',html:'<span class="jn-infra-pin" style="--pin-color:'+color+'">'+(kind==='odp'?'D':kind==='closure'?'C':kind==='handhole'?'H':'•')+'</span>',iconSize:[22,22],iconAnchor:[11,11]})});
   marker.bindTooltip(esc(p.name||p.code||kind));
   const fields=[['Jenis',kind.toUpperCase()],['Kode',p.code],['Branch',p.branch],['RK',p.rk],['Cluster',p.cluster],['Area',p.area_code],['Out port',p.out_port],['Splitter',p.splitter],['OLT',p.olt_name],['PON',p.pon_port]];
   const editType=@json(\App\Http\Controllers\MapInfrastructureTypeController::TYPES);
   const canEditType=@json(auth()->user()?->hasPermission('access.manage') ?? false);
   const editForm=canEditType?'<form data-edit-infra-type="'+esc(p.id)+'" style="margin-top:10px;display:grid;gap:6px"><label>Ubah tipe infrastruktur<select name="kind" style="display:block;width:100%;padding:6px">'+editType.map(k=>'<option value="'+esc(k)+'"'+(k===kind?' selected':'')+'>'+esc(k.toUpperCase())+'</option>').join('')+'</select></label><button type="submit" class="jn-map-detail-toggle">Simpan tipe</button><small data-edit-status></small></form>':'';
   marker.bindPopup('<strong>'+esc(p.name||p.code||kind)+'</strong><div style="font-size:11px;margin-top:6px">'+fields.filter(f=>f[1]!==null&&f[1]!==undefined&&f[1]!=='').map(f=>'<div>'+esc(f[0])+': '+esc(f[1])+'</div>').join('')+'</div>'+editForm);
   return {p,kind,marker,pos:[lat,lng]};
  }).filter(Boolean);
  const renderInfra=()=>{
   const kind=kindSelect?.value||'',term=(searchInput?.value||'').trim().toLowerCase();
   infraLayer.clearLayers();
   Object.values(infraLayers).forEach(layer=>layer.clearLayers());
   let count=0;
   infraMarkers.forEach(item=>{
    if(kind&&item.kind!==kind)return;
    if(term&&!['name','code','branch','rk','cluster','area_code','olt_name','pon_port'].some(k=>String(item.p[k]??'').toLowerCase().includes(term)))return;
    item.marker.addTo(infraLayers[item.kind] || infraLayer);count++;
   });
   if(countLabel)countLabel.textContent=fmt(count)+' titik infrastruktur';
  };
  kindSelect?.addEventListener('change',renderInfra);
  searchInput?.addEventListener('input',renderInfra);
  renderInfra();
  const bulk=parent.querySelector('[data-bulk-panel]');
  if(bulk){
   const count=bulk.querySelector('[data-bulk-count]'),status=bulk.querySelector('[data-bulk-status]'),kind=bulk.querySelector('[data-bulk-kind]'),save=bulk.querySelector('[data-bulk-save]'),finish=bulk.querySelector('[data-bulk-finish]');
   const overlay=L.layerGroup().addTo(map), highlights=L.layerGroup().addTo(map);
   let mode=null,points=[],selected=[],drawing=false,shape=null;
   const update=()=>{
    count.textContent=fmt(selected.length)+' titik dipilih';
    save.disabled=!selected.length||!kind.value||!!mode;
   };
   const visibleItems=()=>infraMarkers.filter(item=>map.hasLayer(infraLayers[item.kind]||infraLayer) && (infraLayers[item.kind]||infraLayer).hasLayer(item.marker));
   const inside=(p,ring)=>{
    let hit=false;
    for(let i=0,j=ring.length-1;i<ring.length;j=i++){
     const a=ring[i],b=ring[j];
     if(((a.lat>p.lat)!==(b.lat>p.lat))&&(p.lng<(b.lng-a.lng)*(p.lat-a.lat)/(b.lat-a.lat)+a.lng))hit=!hit;
    }
    return hit;
   };
   const select=predicate=>{
    selected=visibleItems().filter(item=>predicate(L.latLng(item.pos)));
    highlights.clearLayers();
    selected.forEach(item=>L.circleMarker(item.pos,{radius:15,color:'#2563eb',weight:3,fill:false,interactive:false}).addTo(highlights));
    mode=null;map.getContainer().classList.remove('jn-bulk-drawing');drawing=false;finish.hidden=true;map.dragging.enable();map.doubleClickZoom.enable();update();
    status.textContent=selected.length?'Periksa pilihan dan tentukan tipe baru sebelum menyimpan.':'Tidak ada titik pada blok ini.';
   };
   const reset=()=>{
    mode=null;map.getContainer().classList.remove('jn-bulk-drawing');points=[];selected=[];drawing=false;shape=null;overlay.clearLayers();highlights.clearLayers();finish.hidden=true;map.dragging.enable();map.doubleClickZoom.enable();update();
    status.textContent='Pilih metode blok untuk menyeleksi titik infrastruktur.';
   };
   const style={color:'#2563eb',weight:2,fillOpacity:.12,interactive:false};
   bulk.querySelectorAll('[data-bulk-start]').forEach(button=>button.addEventListener('click',()=>{
    reset();mode=button.dataset.bulkStart;map.getContainer().classList.add('jn-bulk-drawing');map.doubleClickZoom.disable();
    if(mode==='rectangle'){map.dragging.disable();status.textContent='Klik dan tarik pada peta untuk membuat blok persegi.';}
    else{finish.hidden=false;status.textContent='Klik minimal 3 titik batas polygon, lalu tekan Selesai polygon.';}
    update();
   }));
   bulk.querySelector('[data-bulk-clear]').addEventListener('click',reset);
   map.on('mousedown',e=>{
    if(mode!=='rectangle')return;
    drawing=true;points=[e.latlng];overlay.clearLayers();shape=L.rectangle([e.latlng,e.latlng],style).addTo(overlay);
   });
   map.on('mousemove',e=>{if(mode==='rectangle'&&drawing)shape?.setBounds(L.latLngBounds(points[0],e.latlng));});
   map.on('mouseup',e=>{
    if(mode!=='rectangle'||!drawing)return;
    const bounds=L.latLngBounds(points[0],e.latlng);shape?.setBounds(bounds);select(p=>bounds.contains(p));
   });
   map.on('click',e=>{
    if(mode!=='polygon')return;
    points.push(e.latlng);overlay.clearLayers();
    if(points.length>1)shape=L.polygon(points,style).addTo(overlay);
    points.forEach(p=>L.circleMarker(p,{radius:4,color:'#2563eb',interactive:false}).addTo(overlay));
   });
   finish.addEventListener('click',()=>{
    if(points.length<3){status.textContent='Polygon membutuhkan minimal 3 titik.';return;}
    select(p=>inside(p,points));
   });
   kind.addEventListener('change',update);
   save.addEventListener('click',async()=>{
    if(!selected.length||!kind.value||mode)return;
    if(!window.confirm('Ubah '+selected.length+' titik menjadi '+kind.value.toUpperCase()+'?'))return;
    save.disabled=true;status.textContent='Menyimpan perubahan...';
    try{
     const response=await fetch(@json(url('/dashboard/map/infrastructure/bulk-type')),{method:'PUT',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({ids:selected.map(item=>item.p.id),kind:kind.value})});
     if(!response.ok)throw new Error('Gagal update ('+response.status+').');
     const result=await response.json();status.textContent='Berhasil memperbarui '+result.updated+' titik. Memuat ulang...';window.location.reload();
    }catch(error){status.textContent=error.message;update();}
   });
  }
  areas.forEach(area=>{
   const points=(area.coordinates||[]).map(p=>[Number(p[1]),Number(p[0])]).filter(p=>Number.isFinite(p[0])&&Number.isFinite(p[1]));
   if(points.length<3)return;
   points.forEach(p=>bounds.push(p));
   const ports=clusterPorts(area),s=sum(ports),color=!ports.length?'#89919d':s.los?'#dc2626':s.offline?'#d97706':'#16a34a';
   const polygon=L.polygon(points,{color,weight:2,opacity:.95,fillColor:color,fillOpacity:ports.length?.28:.10}).addTo(areaLayer);
   polygon.bindTooltip(esc(area.name),{sticky:true});
   polygon.bindPopup(popupHtml(area.name,area.billingSubAreaName?'Sub-area: '+area.billingSubAreaName+' · Area: '+(area.billingAreaName||'-')+' (ID '+area.billingAreaId+')':'Belum dipetakan ke sub-area Billing',area.source||'Area coordinates',ports,area.billingSubAreaId||null),{maxWidth:480,minWidth:300,autoPan:true});
   polygon.on('mouseover',()=>polygon.setStyle({weight:3,fillOpacity:.4}));
   polygon.on('mouseout',()=>polygon.setStyle({weight:2,fillOpacity:ports.length?.28:.10}));
  });
  rks.forEach(rk=>{
   const pos=[Number(rk.latitude),Number(rk.longitude)];
   if(!Number.isFinite(pos[0])||!Number.isFinite(pos[1]))return;
   bounds.push(pos);
   const ports=uniquePorts(rk.ports||[]);
   const marker=L.marker(pos,{icon:L.divIcon({className:'jn-rk-marker',html:'<span>RK</span>',iconSize:[27,23],iconAnchor:[13,11]})}).addTo(rkLayer);
   marker.bindTooltip(esc(rk.name||'RK'));
   marker.bindPopup(popupHtml(rk.name||'RK',rk.location||'Lokasi RK','Radius · RK ID '+rk.id,ports),{maxWidth:480,minWidth:300,autoPan:true});
  });
  const olts=JSON.parse(parent.querySelector('[data-geo-map-olts]')?.textContent||'[]');
  olts.forEach(olt=>{
   const pos=[Number(olt.latitude),Number(olt.longitude)];
   if(!pos.every(Number.isFinite))return;
   const marker=L.marker(pos,{icon:L.divIcon({className:'jn-olt-marker',html:'<span>OLT</span>',iconSize:[42,26],iconAnchor:[21,13]})}).addTo(oltLayer);
   marker.bindTooltip(esc(olt.name));
   marker.bindPopup('<strong>OLT '+esc(olt.name)+'</strong><br>Lokasi branch · ID '+esc(olt.branch_id));
   bounds.push(pos);
  });
  const layerControl=L.control.layers({'Jalan':street,'Satelit':satellite,'Topografi':terrain}, {'OLT · Branch':oltLayer,'RK':rkLayer,'Cluster / Area':areaLayer,'ODP':infraLayers.odp,'Closure':infraLayers.closure,'Handhole':infraLayers.handhole,'Jenis lainnya':infraLayer}, {collapsed:false,position:'topright'}).addTo(map);
  map.on('popupopen',event=>{
   const popup=event.popup.getElement();
   popup?.querySelectorAll('[data-edit-infra-type]').forEach(form=>form.addEventListener('submit',async e=>{
    e.preventDefault();
    const button=form.querySelector('button'),status=form.querySelector('[data-edit-status]');
    button.disabled=true;status.textContent='Menyimpan...';
    try{
     const url=@json(url('/dashboard/map/infrastructure'))+'/'+encodeURIComponent(form.dataset.editInfraType)+'/type';
     const response=await fetch(url,{method:'PUT',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':@json(csrf_token())},body:JSON.stringify({kind:form.elements.kind.value})});
     if(!response.ok)throw new Error('Gagal menyimpan tipe ('+response.status+').');
     status.textContent='Tersimpan. Memuat ulang...';window.location.reload();
    }catch(error){status.textContent=error.message;button.disabled=false;}
   }));
   popup?.querySelectorAll('[data-detail-toggle]').forEach(button=>button.addEventListener('click',()=>{
    const detail=popup.querySelector('#'+button.dataset.detailToggle);
    const open=detail?.classList.toggle('is-open');
    button.textContent=open?'Sembunyikan rincian port':'Tampilkan port terhubung';
   }));
  });
  if(!bounds.length)infraMarkers.forEach(item=>bounds.push(item.pos));
  if(bounds.length)map.fitBounds(bounds,{padding:[42,42],maxZoom:17});
  else map.setView([-6.2,106.7],12);
  setTimeout(()=>{map.invalidateSize();if(bounds.length&&map.getZoom()<12)map.setZoom(12);},150);
 });
});
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
 document.querySelectorAll('[data-zodiac-fullscreen]').forEach(button => {
  const root=button.closest('[data-zodiac-explorer]');
  button.addEventListener('click', async () => {
   try { if(document.fullscreenElement===root) await document.exitFullscreen(); else await root.requestFullscreen(); } catch(e) { console.error(e); }
  });
  document.addEventListener('fullscreenchange',()=>{const label=button.querySelector('span');if(label)label.textContent=document.fullscreenElement===root?'Keluar Fullscreen':'Fullscreen';});
 });
});
</script>
@endpush
