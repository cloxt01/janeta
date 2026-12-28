@php
    // The explorer owns its data preparation so it does not depend on the old constellation partial.
    $topologySlots = collect(data_get($monitorScan ?? [], 'slots', $activeSlots ?? []));
    $topologyPorts = $topologySlots
        ->flatMap(fn ($slotScan) => collect($slotScan['ports'] ?? [])->map(fn ($port) => [
            ...$port,
            'slot' => $slotScan['slot'] ?? $port['slot'] ?? null,
        ]))
        ->filter(fn ($port) => isset($port['slot'], $port['port']))
        ->unique(fn ($port) => (int) $port['slot'].'/'.(int) $port['port'])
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
            $areaPorts = $areaItems->pluck('port')->unique(fn ($port) => ($port['slot'] ?? '').'/'.($port['port'] ?? ''));
            $kelurahans = $areaPorts->flatMap(function ($port) use ($zodiacSplit) {
                return collect($zodiacSplit($port['coverage']['kelurahans'] ?? null, 'Tanpa Kelurahan'))
                    ->map(fn ($name) => ['name' => $name, 'port' => $port]);
            })->groupBy('name')->map(function ($kelurahanItems, $kelurahanName) use ($zodiacSplit, $areaName) {
                $kelurahanPorts = $kelurahanItems->pluck('port')->unique(fn ($port) => ($port['slot'] ?? '').'/'.($port['port'] ?? ''));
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
                        'ports' => $items->pluck('port')->unique(fn ($port) => ($port['slot'] ?? '').'/'.($port['port'] ?? ''))->values(),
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

        $clusterOltId = (int) ($selectedMonitorOlt?->id ?? data_get($monitorScan ?? [], 'olt_id', 0));
        $clusterFrame = (int) ($monitorFrame ?? data_get($monitorScan ?? [], 'frame', 0));

        if ($clusterSubAreaIds->isNotEmpty() && $clusterOltId > 0) {
            $pivotRows = \Illuminate\Support\Facades\DB::table('olt_port_coverage_sub_areas as link')
                ->join('olt_port_coverage_snapshots as coverage', 'coverage.id', '=', 'link.olt_port_coverage_snapshot_id')
                ->where('coverage.olt_id', $clusterOltId)
                ->where('coverage.frame', $clusterFrame)
                ->whereIn('link.billing_sub_area_id', $clusterSubAreaIds)
                ->get(['link.billing_sub_area_id', 'coverage.slot', 'coverage.port']);

            $clusterPortKeys = $pivotRows
                ->groupBy(fn ($row) => (int) $row->billing_sub_area_id)
                ->map(fn ($rows) => $rows->map(fn ($row) => (int) $row->slot.'/'.(int) $row->port)->unique()->values()->all());

            // Fallback: older coverage rows may have textual sub_areas but no pivot.
            $coverageTextRows = \Illuminate\Support\Facades\DB::table('olt_port_coverage_snapshots')
                ->where('olt_id', $clusterOltId)
                ->where('frame', $clusterFrame)
                ->get(['slot', 'port', 'sub_areas', 'areas']);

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
                    'description' => $port['description'] ?? null,
                    'totalOnt' => (int) ($port['totalOnt'] ?? 0),
                    'online' => (int) ($port['online'] ?? 0),
                    'offline' => (int) ($port['offline'] ?? 0),
                    'los' => (int) ($port['los'] ?? 0),
                    'onts' => $port['onts'] ?? [],
                ])->values(),
            ];
        })->values();
@endphp
<section class="jn-zodiac-explorer" data-zodiac-explorer>
    <header class="jn-zodiac-explorer-head">
        <div>
            <div class="jn-zodiac-kicker">GEOGRAPHIC NETWORK TOPOLOGY · {{ $selectedOlt?->name ?? data_get($monitorScan ?? [], 'olt', 'OLT') }}</div>
            <h3 class="jn-zodiac-title">Atlas <span>· Geographic network intelligence</span></h3>
            <p class="jn-zodiac-subtitle">Peta hubungan OLT dengan area, kelurahan, dan sub-area. Pilih node untuk memperdalam wilayah.</p>
        </div>
        <div class="jn-zodiac-actions">
            <div class="jn-zodiac-total"><strong>{{ $zodiacAreaHierarchy->count() }}</strong><span>AREA TERPETAKAN</span></div>
            <button type="button" class="jn-zodiac-fullscreen" data-zodiac-fullscreen>⛶ <span>Fullscreen</span></button>
        </div>
    </header>

    <section class="jn-geo-map-section">
        <div class="jn-atlas-map-head">
            <div><div class="jn-zodiac-kicker">ATLAS · GEOSPATIAL COMMAND</div><h4>Network Infrastructure Map</h4><p>Wilayah coverage dan titik RK dalam satu kanvas geografis. Pilih objek untuk membuka detail jaringan.</p></div>
            <div class="jn-atlas-map-counts"><span><b>{{ $areaCoordinateMap->count() }}</b> CLUSTER</span><span><b>{{ $rkLocations->count() }}</b> RK</span></div>
        </div>
        <div class="jn-atlas-map-toolbar">
            <div class="jn-atlas-map-tools">
                <span class="jn-atlas-tool-label">BASEMAP</span>
                <button type="button" class="is-active" data-atlas-basemap="street">Jalan</button>
                <button type="button" data-atlas-basemap="satellite">Satelit</button>
                <button type="button" data-atlas-basemap="terrain">Topografi</button>
            </div>
            <div class="jn-atlas-map-tools">
                <span class="jn-atlas-tool-label">LAYER</span>
                <button type="button" class="is-active" data-atlas-layer="areas" aria-pressed="true">Coverage</button>
                <button type="button" class="is-active" data-atlas-layer="rks" aria-pressed="true">RK</button>
                <button type="button" data-atlas-fit>Fit Network</button>
                <button type="button" data-atlas-fullscreen><span aria-hidden="true">⛶</span> Fullscreen</button>
            </div>
        </div>
        <div class="jn-geo-map-canvas" data-geo-map></div>
        <div class="jn-cluster-map-legend"><span><i class="online"></i> Normal / Online</span><span><i class="warning"></i> Ada Offline</span><span><i class="danger"></i> LOS / Critical</span><span><i></i> Belum ada data port</span><span><i class="rk"></i> RK Node</span></div>
        <p class="jn-geo-map-note">Batas cluster mengikuti polygon estimasi dari sumber KML, bukan batas administrasi resmi. Detail port dan pelanggan tersedia melalui popup objek.</p>
        <script type="application/json" data-geo-map-areas>@json($areaCoordinateMap)</script>
        <script type="application/json" data-geo-map-coverage>@json($zodiacAreaHierarchy)</script>
        <script type="application/json" data-geo-map-ports>@json($topologyPorts)</script>
        <script type="application/json" data-geo-map-rks>@json($rkLocations)</script>
    </section>
    <nav class="jn-zodiac-breadcrumb" data-zodiac-breadcrumb aria-label="Navigasi wilayah"></nav>
    <div class="jn-zodiac-map-shell">
        <div class="jn-zodiac-map" data-zodiac-map>
            <svg data-zodiac-svg viewBox="0 0 1100 560" role="img" aria-label="Topologi geografis OLT"></svg>
        </div>
        <aside class="jn-zodiac-inspector" data-zodiac-inspector>
            <div class="jn-zodiac-inspector-kicker">NETWORK INSPECTOR</div>
            <strong class="jn-zodiac-inspector-name" data-zodiac-inspector-name>{{ $selectedOlt?->name ?? data_get($monitorScan ?? [], 'olt', 'OLT') }}</strong>
            <p class="jn-zodiac-inspector-hint" data-zodiac-inspector-hint>Pilih node pada peta untuk melihat ringkasan wilayah.</p>
            <div class="jn-zodiac-inspector-stats" data-zodiac-inspector-stats></div>
        </aside>
    </div>
    <script type="application/json" data-zodiac-data>@json($zodiacAreaHierarchy)</script>
</section>
<style>
.jn-atlas-map-head{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin-bottom:14px}.jn-atlas-map-head h4{margin-top:4px;font-size:16px;font-weight:850;color:var(--jn-text-strong)}.jn-atlas-map-head p{margin-top:5px;font-size:10px;color:var(--jn-text-muted)}.jn-atlas-map-counts{display:flex;gap:8px;flex-wrap:wrap}.jn-atlas-map-counts span{padding:7px 10px;border:1px solid var(--jn-border);border-radius:8px;background:var(--jn-panel);font-size:8px;letter-spacing:.1em;color:var(--jn-text-muted)}.jn-atlas-map-counts b{margin-right:4px;font:800 15px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-atlas-map-toolbar{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;padding:8px;border:1px solid var(--jn-border);border-radius:10px;background:var(--jn-panel)}.jn-atlas-map-tools{display:flex;align-items:center;gap:5px;flex-wrap:wrap}.jn-atlas-tool-label{padding:0 7px;font-size:8px;font-weight:850;letter-spacing:.14em;color:var(--jn-text-muted)}.jn-atlas-map-tools button{border:1px solid transparent;border-radius:7px;padding:7px 10px;background:transparent;color:var(--jn-text-muted);font-size:10px;font-weight:750;transition:all .18s}.jn-atlas-map-tools button:hover{border-color:rgba(232,93,36,.35);color:var(--jn-text-strong);background:rgba(232,93,36,.07)}.jn-atlas-map-tools button.is-active{border-color:rgba(232,93,36,.5);background:rgba(232,93,36,.12);color:#f39a64;box-shadow:inset 0 0 0 1px rgba(232,93,36,.08)}.jn-geo-map-canvas{height:min(72vh,760px);min-height:520px;border:1px solid var(--jn-border);border-radius:11px;z-index:0;background:#101722;overflow:hidden}.jn-geo-map-canvas:fullscreen{width:100vw;height:100vh;min-height:100vh;border:0;border-radius:0}.jn-cluster-map-legend i.rk{background:#60a5fa;box-shadow:0 0 0 2px rgba(96,165,250,.2)}.jn-geo-map-section .leaflet-container{font:inherit;background:#101722}.jn-geo-map-section .leaflet-control-zoom a,.jn-geo-map-section .leaflet-control-layers{background:#111a27;color:#e5e7eb;border-color:#344155}.jn-geo-map-section .leaflet-control-attribution{background:rgba(8,12,20,.78);color:#aab4c4}.jn-geo-map-section .leaflet-control-attribution a{color:#f39a64}.jn-geo-map-section .leaflet-popup-content-wrapper,.jn-geo-map-section .leaflet-popup-tip{background:#111a27;color:#e5e7eb;border:1px solid #344155}.jn-geo-map-section .leaflet-popup-content{color:#e5e7eb}.jn-geo-map-section .leaflet-tooltip{background:#111a27;color:#f3f4f6;border:1px solid #3c4b61;box-shadow:0 8px 24px #0008}.jn-geo-map-section .leaflet-tooltip:before{border-top-color:#3c4b61}.jn-geo-map-section:fullscreen{position:fixed;inset:0;z-index:9999;margin:0;padding:18px;border:0;border-radius:0;background:var(--jn-bg);overflow:auto}.jn-geo-map-section:fullscreen .jn-geo-map-canvas{height:calc(100vh - 180px);min-height:400px}@media(max-width:640px){.jn-atlas-map-head{align-items:flex-start;flex-direction:column}.jn-atlas-map-toolbar{align-items:flex-start}.jn-atlas-map-tools{width:100%}.jn-atlas-tool-label{min-width:48px}.jn-geo-map-canvas{height:62vh;min-height:440px}}.jn-geo-map-section{margin:0 0 16px;padding:16px;border:1px solid var(--jn-border);border-radius:12px;background:var(--jn-surface)}.jn-geo-map-canvas{height:680px;border:1px solid var(--jn-border);border-radius:10px;z-index:0;background:var(--jn-panel)}.jn-geo-map-section .leaflet-popup-content-wrapper,.jn-geo-map-section .leaflet-popup-tip{background:var(--jn-panel);color:var(--jn-text)}.jn-geo-map-section .leaflet-popup-content{margin:13px 15px;line-height:1.5;max-height:440px;overflow:auto}.jn-cluster-map-legend{display:flex;gap:14px;flex-wrap:wrap;margin-top:11px;font-size:10px;color:var(--jn-text-muted)}.jn-cluster-map-legend span{display:flex;align-items:center;gap:5px}.jn-cluster-map-legend i{display:inline-block;width:9px;height:9px;border-radius:50%;background:#89919d}.jn-cluster-map-legend i.online{background:#16a34a}.jn-cluster-map-legend i.warning{background:#d97706}.jn-cluster-map-legend i.danger{background:#dc2626}.jn-geo-map-note{margin-top:8px;font-size:10px;color:var(--jn-text-muted)}.jn-map-detail-toggle{margin-top:10px;padding:7px 10px;border:1px solid #3976cf;border-radius:7px;background:#164194;color:#fff;font-size:11px;font-weight:750;cursor:pointer}.jn-map-detail{display:none;margin-top:10px;padding-top:9px;border-top:1px solid var(--jn-border)}.jn-map-detail.is-open{display:block}.jn-map-port{padding:8px 0;border-bottom:1px solid var(--jn-border)}.jn-map-port-title{font-weight:800;font-size:11px;color:var(--jn-text-strong)}.jn-map-port-meta{font-size:10px;color:var(--jn-text-muted)}.jn-map-customer-columns{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:7px}.jn-map-customer-list{padding:7px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-surface)}.jn-map-customer-list strong{display:block;font-size:10px;margin-bottom:4px}.jn-map-customer-list ul{margin:0;padding-left:15px;font-size:10px;max-height:130px;overflow:auto}.jn-map-customer-list li{margin:2px 0;overflow-wrap:anywhere}.jn-map-customer-list.online strong{color:#16a34a}.jn-map-customer-list.offline strong{color:#dc2626}@media(max-width:600px){.jn-geo-map-canvas{height:560px}.jn-geo-map-section{padding:10px}.jn-map-customer-columns{grid-template-columns:1fr}}
.jn-zodiac-explorer{position:relative;margin:18px 0 22px;padding:20px;border:1px solid var(--jn-border);border-radius:16px;overflow:hidden;background:radial-gradient(ellipse at 50% 0%,rgba(22,65,148,.18),transparent 62%),var(--jn-panel)}
.jn-zodiac-explorer-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:14px}.jn-zodiac-kicker,.jn-zodiac-inspector-kicker{font-size:9px;letter-spacing:.16em;font-weight:800;color:var(--jn-text-muted)}.jn-zodiac-title{margin-top:5px;font-size:18px;font-weight:850;color:var(--jn-text-strong)}.jn-zodiac-title span{font-size:12px;font-weight:500;color:var(--jn-text-muted)}.jn-zodiac-subtitle{margin-top:5px;font-size:11px;color:var(--jn-text-muted)}
.jn-zodiac-actions{display:flex;align-items:center;gap:14px}.jn-zodiac-total{display:flex;flex-direction:column;align-items:flex-end}.jn-zodiac-total strong{font:800 23px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-zodiac-total span{font-size:8px;letter-spacing:.12em;color:var(--jn-text-muted)}.jn-zodiac-fullscreen{border:1px solid var(--jn-border);border-radius:8px;padding:8px 11px;background:var(--jn-surface);color:var(--jn-text);font-size:10px;font-weight:750}
.jn-zodiac-explorer:fullscreen{width:100vw;height:100vh;margin:0;padding:24px;border:0;border-radius:0;overflow:auto;background:var(--jn-bg)}.jn-zodiac-explorer:fullscreen .jn-zodiac-map{min-height:calc(100vh - 210px)}.jn-zodiac-explorer:fullscreen .jn-zodiac-map svg{min-height:calc(100vh - 220px)}
.jn-zodiac-breadcrumb{display:flex;align-items:center;flex-wrap:wrap;gap:6px;min-height:32px;margin:4px 0 12px}.jn-zodiac-crumb{border:0;border-radius:6px;padding:6px 9px;background:transparent;color:var(--jn-text-muted);font-size:10px;font-weight:750;cursor:pointer}.jn-zodiac-crumb[aria-current=page],.jn-zodiac-crumb:hover{background:var(--jn-active);color:var(--jn-text-strong)}.jn-zodiac-crumb-sep{color:var(--jn-text-muted);font-size:10px}
.jn-zodiac-map-shell{display:grid;grid-template-columns:minmax(0,1fr) 220px;gap:14px;align-items:stretch}.jn-zodiac-map{position:relative;min-width:0;min-height:490px;border:1px solid var(--jn-border);border-radius:13px;overflow:hidden;background:radial-gradient(ellipse at 50% 42%,rgba(37,99,235,.10),transparent 60%),linear-gradient(rgba(100,140,200,.045) 1px,transparent 1px),linear-gradient(90deg,rgba(100,140,200,.045) 1px,transparent 1px),var(--jn-surface);background-size:auto,28px 28px,28px 28px,auto}.jn-zodiac-map:before,.jn-zodiac-map:after{content:"";position:absolute;left:50%;top:47%;border:1px solid rgba(59,130,246,.12);border-radius:50%;transform:translate(-50%,-50%);pointer-events:none}.jn-zodiac-map:before{width:340px;height:340px}.jn-zodiac-map:after{width:500px;height:500px;border-style:dashed}.jn-zodiac-map svg{position:relative;z-index:1;display:block;width:100%;height:100%;min-height:490px;overflow:visible}.jn-zodiac-map .map-links path{fill:none;stroke:#4388e8;stroke-width:1.6;stroke-opacity:.42;stroke-dasharray:5 6;animation:jnZodiacFlow 16s linear infinite}.jn-zodiac-map .map-links path.active{stroke:#60a5fa;stroke-opacity:.9;stroke-width:2.5}.jn-zodiac-map .map-node{cursor:pointer;outline:none}.jn-zodiac-map .map-node rect{fill:var(--jn-panel);stroke:rgba(75,139,230,.55);stroke-width:1.4;filter:drop-shadow(0 7px 12px rgba(0,0,0,.16));transition:stroke .2s,filter .2s,fill .2s}.jn-zodiac-map .map-node:hover rect,.jn-zodiac-map .map-node:focus rect{stroke:#60a5fa;stroke-width:2.5;filter:drop-shadow(0 0 10px rgba(59,130,246,.38))}.jn-zodiac-map .map-node .node-title{fill:var(--jn-text-strong);font-size:14px;font-weight:800}.jn-zodiac-map .map-node .node-meta{fill:var(--jn-text-muted);font-size:10px}.jn-zodiac-map .map-node .node-kicker{fill:#60a5fa;font-size:8px;font-weight:800;letter-spacing:1.5px}.jn-zodiac-map .node-dot{fill:#22c55e;stroke:var(--jn-panel);stroke-width:3}.jn-zodiac-map .node-dot.warn{fill:#eab308}.jn-zodiac-map .node-dot.bad{fill:#ef4444}.jn-zodiac-map .olt-core{fill:#164194;stroke:#75aaff;stroke-width:2;filter:drop-shadow(0 0 18px rgba(37,99,235,.5))}.jn-zodiac-map .olt-ring{fill:none;stroke:#3b82f6;stroke-opacity:.55;stroke-dasharray:4 7;animation:jnZodiacOrbit 22s linear infinite;transform-origin:550px 68px}.jn-zodiac-map .olt-label{fill:white;font-size:15px;font-weight:900}.jn-zodiac-map .olt-name{fill:#dbeafe;font-size:10px;font-weight:700}.jn-zodiac-map .map-node.enter{transform-box:fill-box;transform-origin:center;animation:jnZodiacNodeIn .48s cubic-bezier(.2,.8,.2,1) both}.jn-zodiac-map .map-links.enter{animation:jnZodiacLinkIn .5s ease both}
.jn-zodiac-inspector{padding:15px;border:1px solid var(--jn-border);border-radius:13px;background:var(--jn-surface);min-width:0}.jn-zodiac-inspector-name{display:block;margin-top:8px;font-size:15px;font-weight:850;color:var(--jn-text-strong);overflow-wrap:anywhere}.jn-zodiac-inspector-hint{margin-top:6px;font-size:10px;line-height:1.5;color:var(--jn-text-muted)}.jn-zodiac-inspector-stats{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:16px}.jn-zodiac-stat{padding:10px;border:1px solid var(--jn-border);border-radius:9px;background:var(--jn-panel)}.jn-zodiac-stat strong{display:block;font:800 19px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-zodiac-stat span{display:block;margin-top:3px;font-size:9px;color:var(--jn-text-muted)}
@keyframes jnZodiacFlow{to{stroke-dashoffset:-220}}@keyframes jnZodiacOrbit{to{transform:rotate(360deg)}}@keyframes jnZodiacNodeIn{from{opacity:0;scale:.5}to{opacity:1;scale:1}}@keyframes jnZodiacLinkIn{from{opacity:0;stroke-dashoffset:70}to{opacity:1;stroke-dashoffset:0}}
@media(max-width:850px){.jn-zodiac-map-shell{grid-template-columns:1fr}.jn-zodiac-inspector-stats{grid-template-columns:repeat(3,1fr)}.jn-zodiac-map{min-height:390px}.jn-zodiac-map svg{min-height:390px}}@media(max-width:600px){.jn-zodiac-explorer{padding:12px}.jn-zodiac-title span{display:block;margin-top:3px}.jn-zodiac-actions{gap:8px}.jn-zodiac-map{overflow-x:auto}.jn-zodiac-map svg{min-width:760px}.jn-zodiac-inspector-stats{grid-template-columns:repeat(2,1fr)}}@media(prefers-reduced-motion:reduce){.jn-zodiac-map *{animation:none!important;transition:none!important}}
/* Atlas tactical map final theme overrides */
.jn-geo-map-canvas{height:min(72vh,760px)!important;min-height:520px!important;overflow:hidden!important}
.jn-geo-map-section .leaflet-popup-content-wrapper,.jn-geo-map-section .leaflet-popup-tip{background:#111a27!important;color:#e5e7eb!important;border-color:#344155!important}
.jn-geo-map-section .leaflet-popup-content{color:#e5e7eb!important}
.jn-geo-map-section .leaflet-control-zoom a,.jn-geo-map-section .leaflet-control-layers{background:#111a27!important;color:#e5e7eb!important;border-color:#344155!important}
.jn-geo-map-section .leaflet-control-attribution{background:rgba(8,12,20,.78)!important;color:#aab4c4!important}
.jn-geo-map-section .leaflet-control-attribution a{color:#f39a64!important}
.jn-geo-map-section:fullscreen .jn-geo-map-canvas{height:calc(100vh - 180px)!important;min-height:400px!important}
@media(max-width:640px){.jn-geo-map-canvas{height:62vh!important;min-height:440px!important}}
</style>
@push('scripts')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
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
  const uniquePorts=ports=>[...new Map((ports||[]).map(p=>[String(p.slot)+'/'+String(p.port),p])).values()];
  const clusterPorts=polygon=>{
   const key=Number(polygon.billingSubAreaId||0);
   const nameKey=norm(polygon.billingSubAreaName||polygon.name);
   const parentKey=norm(polygon.billingAreaName);
   // Match directly against persisted port-to-Billing-sub-area links.
   // The nested area/kelurahan hierarchy is retained only as a fallback.
   const linkedKeys=Array.isArray(polygon.portKeys)?polygon.portKeys.map(String):[];
   if(linkedKeys.length){
    const linkedSet=new Set(linkedKeys);
    const linkedMatches=coveragePorts.filter(port=>linkedSet.has(String(port.slot)+'/'+String(port.port)));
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
   const onts=(p.onts||[]).filter(o=>subAreaId!==null&&Number(o.billingSubAreaId||0)===Number(subAreaId)),on=onts.filter(o=>o.status==='online'),off=onts.filter(o=>o.status!=='online');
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
  const map=L.map(element,{scrollWheelZoom:true,doubleClickZoom:true,zoomControl:true,zoomSnap:.25,minZoom:5,maxZoom:20,preferCanvas:true});
  const tileSources={
   street:L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap'}),
   satellite:L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',{maxZoom:19,attribution:'Tiles &copy; Esri'}),
   terrain:L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',{maxZoom:17,attribution:'Map data &copy; OpenStreetMap contributors, SRTM | Map style &copy; OpenTopoMap'})
  };
  let activeBasemap='street';tileSources.street.addTo(map);
  const areaLayer=L.featureGroup().addTo(map),rkLayer=L.featureGroup().addTo(map);
  const fitNetwork=()=>{const points=[];[areaLayer,rkLayer].forEach(layer=>layer.eachLayer(item=>{if(item.getBounds){const b=item.getBounds();if(b.isValid())points.push(b);}else if(item.getLatLng)points.push(L.latLngBounds(item.getLatLng(),item.getLatLng()));}));if(points.length){const all=L.latLngBounds(points.flatMap(b=>[b.getSouthWest(),b.getNorthEast()]));map.fitBounds(all,{padding:[36,36],maxZoom:16});}};
  parent.querySelectorAll('[data-atlas-basemap]').forEach(button=>button.addEventListener('click',()=>{const key=button.dataset.atlasBasemap;if(!tileSources[key]||key===activeBasemap)return;map.removeLayer(tileSources[activeBasemap]);tileSources[key].addTo(map);activeBasemap=key;parent.querySelectorAll('[data-atlas-basemap]').forEach(b=>b.classList.toggle('is-active',b===button));}));
  parent.querySelectorAll('[data-atlas-layer]').forEach(button=>button.addEventListener('click',()=>{const layer=button.dataset.atlasLayer==='areas'?areaLayer:rkLayer;const visible=map.hasLayer(layer);if(visible)map.removeLayer(layer);else layer.addTo(map);button.classList.toggle('is-active',!visible);button.setAttribute('aria-pressed',String(!visible));}));
  parent.querySelector('[data-atlas-fit]')?.addEventListener('click',fitNetwork);
  parent.querySelector('[data-atlas-fullscreen]')?.addEventListener('click',async()=>{try{if(!document.fullscreenElement)await parent.requestFullscreen();else await document.exitFullscreen();setTimeout(()=>map.invalidateSize(),180);}catch(error){console.warn('Atlas fullscreen unavailable',error);}});
  document.addEventListener('fullscreenchange',()=>setTimeout(()=>map.invalidateSize(),180));
  const bounds=[];
  areas.forEach(area=>{
   const points=(area.coordinates||[]).map(p=>[Number(p[1]),Number(p[0])]).filter(p=>Number.isFinite(p[0])&&Number.isFinite(p[1]));
   if(points.length<3)return;
   points.forEach(p=>bounds.push(p));
   const ports=clusterPorts(area),s=sum(ports),color=!ports.length?'#89919d':s.los?'#dc2626':s.offline?'#d97706':'#16a34a';
   const polygon=L.polygon(points,{color,weight:2,opacity:.95,fillColor:color,fillOpacity:ports.length?.28:.10}).addTo(areaLayer);
   polygon.bindTooltip(esc(area.name),{sticky:true});
   polygon.bindPopup(popupHtml(area.name,area.billingSubAreaName?'Sub-area: '+area.billingSubAreaName+' · Area: '+(area.billingAreaName||'-')+' (ID '+area.billingAreaId+')':'Belum dipetakan ke sub-area Billing',area.source||'Area coordinates',ports,area.billingSubAreaId||null),{maxWidth:480,minWidth:300,autoPan:true});
   polygon.on('click',()=>map.fitBounds(polygon.getBounds(),{padding:[56,56],maxZoom:17}));
   polygon.on('mouseover',()=>polygon.setStyle({weight:3,fillOpacity:.4}));
   polygon.on('mouseout',()=>polygon.setStyle({weight:2,fillOpacity:ports.length?.28:.10}));
  });
  rks.forEach(rk=>{
   const pos=[Number(rk.latitude),Number(rk.longitude)];
   if(!Number.isFinite(pos[0])||!Number.isFinite(pos[1]))return;
   bounds.push(pos);
   const ports=uniquePorts(rk.ports||[]);
   const marker=L.circleMarker(pos,{radius:7,color:'#164194',weight:2,fillColor:'#60a5fa',fillOpacity:.95}).addTo(rkLayer);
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
  if(bounds.length)map.fitBounds(bounds,{padding:[42,42],maxZoom:16});
  else map.setView([-6.2,106.7],11);
  L.control.scale({imperial:false,metric:true,position:'bottomleft'}).addTo(map);
  setTimeout(()=>map.invalidateSize(),180);
 });
});
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-zodiac-explorer]').forEach(root => {
        if(root.dataset.initialized)return;root.dataset.initialized='1';
        const svg=root.querySelector('[data-zodiac-svg]'),crumbs=root.querySelector('[data-zodiac-breadcrumb]');
        const inspectorName=root.querySelector('[data-zodiac-inspector-name]'),inspectorHint=root.querySelector('[data-zodiac-inspector-hint]'),inspectorStats=root.querySelector('[data-zodiac-inspector-stats]');
        const data=JSON.parse(root.querySelector('[data-zodiac-data]')?.textContent||'[]'),path=[];
        const NS='http://www.w3.org/2000/svg',fmt=n=>new Intl.NumberFormat('id-ID').format(n||0);
        const portsOf=n=>n?.ports||[];
        const uniq=ports=>[...new Map(ports.map(p=>[String(p.slot)+'/'+String(p.port),p])).values()];
        const descendants=nodes=>uniq(nodes.flatMap(n=>portsOf(n)));
        const stats=ports=>ports.reduce((s,p)=>{s.ont+=Number(p.totalOnt||0);s.online+=Number(p.online||0);s.offline+=Number(p.offline||0);s.los+=Number(p.los||0);s.customers+=Number(p.coverage?.totalCustomer||0);return s;},{ont:0,online:0,offline:0,los:0,customers:0});
        const el=(tag,attrs={},txt)=>{const n=document.createElementNS(NS,tag);Object.entries(attrs).forEach(([k,v])=>n.setAttribute(k,v));if(txt!==undefined)n.textContent=txt;return n;};
        const html=(tag,cls,txt)=>{const n=document.createElement(tag);n.className=cls;if(txt!==undefined)n.textContent=txt;return n;};
        const statBox=(label,value)=>{const n=html('div','jn-zodiac-stat');n.append(html('strong','',fmt(value)),html('span','',label));return n;};
        function updateInspector(node,label,ports){
            const s=stats(ports);inspectorName.textContent=node?.name||'{{ addslashes($selectedOlt?->name ?? data_get($monitorScan ?? [], 'olt', 'OLT')) }}';
            inspectorHint.textContent=node?'Ringkasan cakupan '+label.toLowerCase()+'. Klik node berikutnya untuk memperdalam topologi.':'Pilih node pada peta untuk melihat ringkasan wilayah.';
            inspectorStats.replaceChildren(statBox('Pelanggan',s.customers),statBox('Total ONT',s.ont),statBox('Online',s.online),statBox('Offline',s.offline),statBox('LOS',s.los),statBox('Port',ports.length));
        }
        function renderCrumbs(){
            crumbs.replaceChildren();
            [{name:'Semua Area',index:-1},...path.map((n,i)=>({name:n.name,index:i}))].forEach((item,i,arr)=>{
                if(i)crumbs.append(html('span','jn-zodiac-crumb-sep','/'));
                const b=html('button','jn-zodiac-crumb',item.name);b.type='button';if(i===arr.length-1)b.setAttribute('aria-current','page');
                b.addEventListener('click',()=>{if(item.index<0)path.splice(0);else path.splice(item.index+1);render(true);});crumbs.append(b);
            });
        }
        function render(animate=false){
            renderCrumbs();svg.replaceChildren();
            const depth=path.length,oltName='{{ addslashes($selectedOlt?->name ?? data_get($monitorScan ?? [], 'olt', 'OLT')) }}';
            const bg=el('g',{'class':'map-links'+(animate?' enter':'')});svg.append(bg);
            const core=el('g');core.append(el('circle',{cx:550,cy:68,r:43,'class':'olt-ring'}),el('circle',{cx:550,cy:68,r:30,'class':'olt-core'}),el('text',{x:550,y:64,'text-anchor':'middle','class':'olt-label'},'OLT'),el('text',{x:550,y:82,'text-anchor':'middle','class':'olt-name'},oltName));svg.append(core);
            let nodes=data,label='AREA',parentName=oltName;
            if(depth===1){nodes=path[0].kelurahans||[];label='KELURAHAN';parentName=path[0].name;}
            if(depth===2){nodes=path[1].subAreas||[];label='SUB-AREA';parentName=path[1].name;}
            const parentX=550,parentY=depth===0?112:92;
            if(depth>0){
                const parent=path[depth-1],parentPorts=uniq(portsOf(parent));
                const group=el('g');group.append(el('rect',{x:410,y:parentY-35,width:280,height:70,rx:13,'class':'map-node-parent',fill:'var(--jn-panel)',stroke:'#4388e8','stroke-width':1.7}),el('text',{x:550,y:parentY-5,'text-anchor':'middle',fill:'var(--jn-text-strong)','font-size':14,'font-weight':800},parent.name),el('text',{x:550,y:parentY+16,'text-anchor':'middle',fill:'var(--jn-text-muted)','font-size':10},label+' TERPILIH · '+fmt(parentPorts.length)+' PORT'));svg.append(group);
            }
            if(depth>=3){updateInspector(path[2],'Sub-area',uniq(portsOf(path[2])));return;}
            if(!nodes.length){
                svg.append(el('text',{x:550,y:280,'text-anchor':'middle',fill:'var(--jn-text-muted)','font-size':14},'Belum ada data wilayah pada tingkat ini.'));
                updateInspector(path[depth-1],label,uniq(portsOf(path[depth-1])));return;
            }
            const cols=Math.min(4,Math.max(1,nodes.length)),cardW=220,cardH=104,gap=28,totalW=cols*cardW+(cols-1)*gap,startX=(1100-totalW)/2;
            const rows=Math.ceil(nodes.length/cols),mapHeight=Math.max(560,350+rows*145);
            svg.setAttribute('viewBox','0 0 1100 '+mapHeight);svg.style.height=mapHeight+'px';
            nodes.forEach((node,index)=>{
                const row=Math.floor(index/cols),col=index%cols,x=startX+col*(cardW+gap),y=(depth===0?220:205)+row*145;
                const nodePorts=uniq(portsOf(node)),s=stats(depth<2?descendants(depth===0?(node.kelurahans||[]):(node.subAreas||[])):nodePorts);
                const cx=x+cardW/2,cy=y;
                const fromY=depth===0?110:parentY+35;
                bg.append(el('path',{d:'M 550 '+fromY+' C 550 '+(fromY+55)+', '+cx+' '+(y-55)+', '+cx+' '+y}));
                const g=el('g',{'class':'map-node'+(animate?' enter':''),tabindex:0,role:'button','aria-label':label+' '+node.name});
                g.append(el('rect',{x,y:y+10,width:cardW,height:cardH,rx:13}));
                g.append(el('circle',{cx:x+cardW-18,cy:y+29,r:5,'class':'node-dot'+(s.los?' bad':s.offline?' warn':'')}));
                g.append(el('text',{x:x+17,y:y+32,'class':'node-kicker'},label+' · '+String(index+1).padStart(2,'0')));
                g.append(el('text',{x:x+17,y:y+59,'class':'node-title'},node.name.length>23?node.name.slice(0,21)+'…':node.name));
                g.append(el('text',{x:x+17,y:y+84,'class':'node-meta'},fmt(s.customers)+' pelanggan  ·  '+fmt(s.ont)+' ONT'));
                g.append(el('text',{x:x+17,y:y+101,'class':'node-meta'},fmt(nodePorts.length)+' port  ·  '+fmt(s.online)+' online'));
                const go=()=>{path.push(node);render(true);updateInspector(node,label,nodePorts);};
                g.addEventListener('click',go);g.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();go();}});
                svg.append(g);
            });
            const current=depth?path[depth-1]:null;updateInspector(current,depth===0?'Area':depth===1?'Kelurahan':'Sub-area',depth===0?descendants(data):uniq(portsOf(current)));
        }
        root.querySelector('[data-zodiac-fullscreen]')?.addEventListener('click',async()=>{try{if(document.fullscreenElement===root)await document.exitFullscreen();else await root.requestFullscreen();}catch(e){console.error('Zodiac fullscreen failed',e);}});
        document.addEventListener('fullscreenchange',()=>{const span=root.querySelector('[data-zodiac-fullscreen] span');if(span)span.textContent=document.fullscreenElement===root?'Keluar Fullscreen':'Fullscreen';});
        render();
    });
});
</script>
@endpush
