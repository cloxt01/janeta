@php
    // The explorer owns its data preparation so it does not depend on the old constellation partial.
    $topologySlots = collect(data_get($monitorScan ?? [], 'slots', $activeSlots ?? []));
    $topologyPorts = $topologySlots
        ->flatMap(fn ($slotScan) => collect($slotScan['ports'] ?? [])->map(fn ($port) => [
            ...$port,
            'slot' => $slotScan['slot'] ?? $port['slot'] ?? null,
        ]))
        ->filter(fn ($port) => isset($port['slot'], $port['port']))
        ->unique(fn ($port) => (int) ($port['olt_id'] ?? 0).'/'.(int) ($port['frame'] ?? 0).'/'.(int) $port['slot'].'/'.(int) $port['port'])
        ->values();

    // Atlas renders a network-wide view; prefer all OLT/frame positions prepared by AtlasController.
    $allAtlasPorts = collect($atlasPorts ?? []);
    if ($allAtlasPorts->isNotEmpty()) {
        $topologyPorts = $allAtlasPorts
            ->filter(fn ($port) => isset($port['slot'], $port['port']))
            ->unique(fn ($port) => (int) ($port['olt_id'] ?? 0).'/'.(int) ($port['frame'] ?? 0).'/'.(int) $port['slot'].'/'.(int) $port['port'])
            ->values();
    }

    $zodiacSplit = fn ($value, $fallback) => collect(explode(',', (string) ($value ?? '')))
        ->map(fn ($item) => trim($item))->filter()->values()->all() ?: [$fallback];

    $zodiacAreaHierarchy = $topologyPorts
        ->flatMap(function ($port) use ($zodiacSplit) {
            return collect($zodiacSplit($port['coverage']['areas'] ?? null, 'Tanpa Area'))
                ->map(fn ($name) => ['name' => $name, 'port' => $port]);
        })
        ->groupBy('name')
        ->map(function ($areaItems, $areaName) use ($zodiacSplit) {
            $areaPorts = $areaItems->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? 0).'/'.($port['frame'] ?? 0).'/'.($port['slot'] ?? '').'/'.($port['port'] ?? ''));
            $kelurahans = $areaPorts->flatMap(function ($port) use ($zodiacSplit) {
                return collect($zodiacSplit($port['coverage']['kelurahans'] ?? null, 'Tanpa Kelurahan'))
                    ->map(fn ($name) => ['name' => $name, 'port' => $port]);
            })->groupBy('name')->map(function ($kelurahanItems, $kelurahanName) use ($zodiacSplit, $areaName) {
                $kelurahanPorts = $kelurahanItems->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? 0).'/'.($port['frame'] ?? 0).'/'.($port['slot'] ?? '').'/'.($port['port'] ?? ''));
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
                        'ports' => $items->pluck('port')->unique(fn ($port) => ($port['olt_id'] ?? 0).'/'.($port['frame'] ?? 0).'/'.($port['slot'] ?? '').'/'.($port['port'] ?? ''))->values(),
                    ])->values();

                return ['name' => $kelurahanName, 'ports' => $kelurahanPorts->values(), 'subAreas' => $subAreas];
            })->values();

            return ['name' => $areaName, 'ports' => $areaPorts->values(), 'kelurahans' => $kelurahans];
        })->values();

    $areaCoordinateRows = \Illuminate\Support\Facades\Schema::hasTable('area_coordinates')
        ? \Illuminate\Support\Facades\DB::table('area_coordinates')
            ->select(['name', 'polygon_type', 'billing_area_id', 'billing_sub_area_id', 'north_lat', 'south_lat', 'east_lon', 'west_lon', 'polygon_coordinates', 'source'])
            ->orderBy('name')->get()
        : collect();
    $billingSubAreas = collect();
    $billingAreas = collect();
    $areaSubAreaIds = collect();
    try {
        $billingAreas = DB::connection('billing')->table('tbl_area')->get(['id', 'area_name'])->keyBy('id');
        $areaSubAreaIds = DB::connection('billing')->table('tbl_area_sub')
            ->whereIn('area_id', $areaCoordinateRows->pluck('billing_area_id')->filter()->unique()->values())
            ->get(['id', 'area_id'])->groupBy('area_id')->map(fn ($rows) => $rows->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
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
    // Use network-wide, fully qualified port identities. Never conflate equal
    // slot/port numbers on different OLTs or frames.
    $atlasPorts = collect($atlasPorts ?? $topologyPorts)->values();
    $clusterPortKeys = collect();
    foreach ($atlasPorts as $port) {
        $portKey = implode('/', [(int) ($port['olt_id'] ?? $selectedMonitorOlt?->id ?? 0),
            (int) ($port['frame'] ?? $monitorFrame ?? 0), (int) $port['slot'], (int) $port['port']]);
        $ids = collect($port['coverage']['subAreaItems'] ?? [])->pluck('id')
            ->merge(collect($port['onts'] ?? [])->pluck('billingSubAreaId'))->filter()->unique();
        foreach ($ids as $id) {
            $clusterPortKeys->put((int) $id, collect($clusterPortKeys->get((int) $id, []))->push($portKey)->unique()->values()->all());
        }
    }

    $areaCoordinateMap = $areaCoordinateRows->map(function ($area) use ($billingSubAreas, $billingAreas, $areaSubAreaIds, $clusterPortKeys) {
        $subArea = $billingSubAreas->get($area->billing_sub_area_id);
        return [
            'name' => $area->name,
            'billingSubAreaId' => $area->billing_sub_area_id ? (int) $area->billing_sub_area_id : null,
            'billingSubAreaName' => $subArea?->sub_area_name,
            'polygonType' => $area->polygon_type ?? 'cluster',
            'billingAreaId' => ($area->billing_area_id ?? $subArea?->area_id) ? (int) ($area->billing_area_id ?? $subArea?->area_id) : null,
            'billingAreaName' => $billingAreas->get($area->billing_area_id ?? $subArea?->area_id)?->area_name,
            'areaSubAreaIds' => $areaSubAreaIds->get($area->billing_area_id, []),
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
                    'branch' => $port['branch'] ?? null,
                    'onts' => $port['onts'] ?? [],
                ])->values(),
            ];
        })->values();

    $branchById = collect($branchLocations ?? [])->keyBy(fn ($branch) => (int) ($branch['id'] ?? 0));
    $oltLocations = collect($monitorOlts ?? [])->map(function ($olt) use ($branchById) {
        $branch = $branchById->get((int) ($olt->branch_id ?? 0));
        if (! $branch) return null;
        return [
            'id' => (int) $olt->id, 'name' => (string) $olt->name,
            'branchId' => (int) $branch['id'], 'branchName' => (string) $branch['name'],
            'latitude' => (float) $branch['latitude'], 'longitude' => (float) $branch['longitude'],
        ];
    })->filter()->values();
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
            <div class="jn-atlas-map-counts"><span><b>{{ $areaCoordinateMap->count() }}</b> CLUSTER</span><span><b>{{ $rkLocations->count() }}</b> RK</span><span><b>{{ collect($branchLocations ?? [])->count() }}</b> BRANCH</span></div>
        </div>
        <div class="jn-atlas-map-toolbar">
            <div class="jn-atlas-map-tools">
                <span class="jn-atlas-tool-label">BASEMAP</span>
                <button type="button" class="is-active" data-atlas-basemap="street">Jalan (OSM)</button>
                <button type="button" data-atlas-basemap="satellite">Satelit</button>
                <button type="button" data-atlas-basemap="terrain">Topografi</button>
            </div>
            <div class="jn-atlas-map-tools">
                <button type="button" data-atlas-fit>Fit Network</button>
                <button type="button" data-atlas-fullscreen><span aria-hidden="true">⛶</span> Fullscreen</button>
            </div>
        </div>
        <div class="jn-atlas-editor" data-atlas-editor>
            <div class="jn-atlas-editor-head"><div><b>Tambah Infrastruktur</b><span>Pin · Line · Polygon · Input koordinat massal</span></div><button type="button" data-atlas-editor-toggle>+ Tambah objek</button></div>
            <div class="jn-atlas-editor-body" data-atlas-editor-body hidden>
                <div class="jn-atlas-editor-grid">
                    <label>Nama objek<input type="text" data-feature-name maxlength="160" placeholder="Contoh: HH-JLN-001"></label>
                    <label>Tipe infrastruktur<select data-feature-type>
                        <option value="handhole">Handhole</option><option value="closure">Closure</option><option value="closure_dp">Closure DP</option>
                        <option value="dp">DP</option><option value="odp">ODP</option><option value="odc">ODC</option><option value="pole">Tiang</option>
                        <option value="cable_adss">Kabel ADSS</option><option value="cable_aerial">Kabel Udara / Aerial</option><option value="cable_underground">Kabel Tanam / Underground</option><option value="cable_feeder">Kabel Feeder</option><option value="cable_distribution">Kabel Distribusi</option><option value="cable_backbone">Kabel Backbone</option><option value="dropcore">Dropcore</option><option value="subduct_access">Subduct Access</option><option value="other">Area / Lainnya</option>
                    </select></label>
                    <label>Geometri<select data-feature-geometry><option value="Point">Pin / Point</option><option value="LineString">Line / Jalur</option><option value="Polygon">Polygon / Area</option></select></label>
                    <label>Kode / ID<input type="text" data-feature-code maxlength="100" placeholder="Opsional"></label>
                </div>
                <div class="jn-atlas-import-box"><label>Import GeoJSON sebagai DP<input type="file" accept=".geojson,.json,application/geo+json,application/json" data-feature-geojson></label><button type="button" data-feature-import>Import titik DP</button><span>Point dipakai langsung; LineString menjadi titik tengah jalur; Polygon / MultiPolygon dikonversi ke centroid. Semua hasil disimpan sebagai DP Point.</span></div>
                <label class="jn-atlas-coord-label">Koordinat (satu titik per baris: latitude, longitude)
                    <textarea data-feature-coordinates rows="5" placeholder="-6.173866, 106.587500&#10;-6.173519, 106.587494&#10;-6.173521, 106.587441"></textarea>
                </label>
                <label class="jn-atlas-coord-label">Keterangan<input type="text" data-feature-description maxlength="1000" placeholder="Opsional"></label>
                <div class="jn-atlas-editor-actions"><button type="button" data-feature-preview>Preview koordinat</button><button type="button" data-feature-draw>Gambar di peta</button><button type="button" data-feature-save>Save objek</button><button type="button" data-feature-reset>Reset</button><span data-feature-status role="status"></span></div>
                <p class="jn-atlas-editor-help">Paste koordinat langsung. Untuk Polygon, titik otomatis ditutup. Untuk Line, minimal 2 titik. Tanpa input koordinat, gunakan Gambar di peta lalu klik beberapa titik.</p>
            </div>
        </div>
        <div class="jn-atlas-map-stage"><div class="jn-geo-map-canvas" data-geo-map></div><aside class="jn-atlas-layer-tree" data-atlas-layer-tree aria-label="Map layers"><div class="jn-atlas-layer-tree-head"><div><b>MAP LAYERS</b><small>Kontrol tampilan peta</small></div><button type="button" data-layer-tree-toggle aria-expanded="true" title="Minimize layer panel">−</button></div><div class="jn-atlas-layer-tree-body" data-layer-tree-body><div class="jn-atlas-layer-tree-content" data-layer-tree-content><small>Memuat layer…</small></div></div></aside></div>
        <div class="jn-cluster-map-legend"><span><i class="online"></i> Normal / Online</span><span><i class="warning"></i> Ada Offline</span><span><i class="danger"></i> LOS / Critical</span><span><i></i> Belum ada data port</span><span><i class="rk"></i> RK Node</span></div>
        <p class="jn-geo-map-note">Batas cluster mengikuti polygon estimasi dari sumber KML, bukan batas administrasi resmi. Detail port dan pelanggan tersedia melalui popup objek.</p>
        <script type="application/json" data-geo-map-areas>@json($areaCoordinateMap)</script>
        <script type="application/json" data-geo-map-coverage>@json($zodiacAreaHierarchy)</script>
        <script type="application/json" data-geo-map-ports>@json($atlasPorts)</script>
        <script type="application/json" data-geo-map-rks>@json($rkLocations)</script>
        <script type="application/json" data-geo-map-branches>@json($branchLocations ?? [])</script>
        <script type="application/json" data-geo-map-olts>@json($oltLocations)</script>
    </section>
</section>
<style>
.jn-atlas-editor{margin:0 0 10px;border:1px solid var(--jn-border);border-radius:10px;background:var(--jn-panel);overflow:hidden}.jn-atlas-editor-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px}.jn-atlas-editor-head div{display:flex;flex-direction:column;gap:3px}.jn-atlas-editor-head b{font-size:11px;color:var(--jn-text-strong)}.jn-atlas-editor-head span,.jn-atlas-editor-help{font-size:9px;color:var(--jn-text-muted)}.jn-atlas-editor button{border:1px solid var(--jn-border);border-radius:7px;padding:7px 10px;background:var(--jn-surface);color:var(--jn-text);font-size:10px;font-weight:750;cursor:pointer}.jn-atlas-editor button[data-feature-save]{background:#164194;border-color:#164194;color:#fff}.jn-atlas-editor-body{padding:12px;border-top:1px solid var(--jn-border)}.jn-atlas-import-box{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:10px 0;padding:10px;border:1px dashed var(--jn-border);border-radius:8px;background:var(--jn-surface)}.jn-atlas-import-box label{min-width:220px}.jn-atlas-import-box input{font-size:10px}.jn-atlas-import-box span{font-size:9px;color:var(--jn-text-muted);flex:1 1 260px}.jn-atlas-import-box button{background:#164194;border-color:#164194;color:#fff}.jn-atlas-editor-grid{display:grid;grid-template-columns:2fr 1.3fr 1fr 1.3fr;gap:8px}.jn-atlas-editor label{display:flex;flex-direction:column;gap:5px;font-size:9px;font-weight:750;color:var(--jn-text-muted)}.jn-atlas-editor input,.jn-atlas-editor select,.jn-atlas-editor textarea{width:100%;min-width:0;border:1px solid var(--jn-border);border-radius:7px;padding:8px;background:var(--jn-surface);color:var(--jn-text-strong);font:11px ui-monospace,monospace}.jn-atlas-coord-label{margin-top:9px}.jn-atlas-editor textarea{resize:vertical;line-height:1.55}.jn-atlas-editor-actions{display:flex;align-items:center;gap:7px;flex-wrap:wrap;margin-top:9px}.jn-atlas-editor-actions [role=status]{font-size:10px;color:var(--jn-text-muted)}.jn-atlas-editor-help{margin-top:8px}@media(max-width:760px){.jn-atlas-editor-grid{grid-template-columns:1fr 1fr}}@media(max-width:480px){.jn-atlas-editor-grid{grid-template-columns:1fr}}\n.jn-atlas-map-head{display:flex;align-items:flex-end;justify-content:space-between;gap:18px;margin-bottom:14px}.jn-atlas-map-head h4{margin-top:4px;font-size:16px;font-weight:850;color:var(--jn-text-strong)}.jn-atlas-map-head p{margin-top:5px;font-size:10px;color:var(--jn-text-muted)}.jn-atlas-map-counts{display:flex;gap:8px;flex-wrap:wrap}.jn-atlas-map-counts span{padding:7px 10px;border:1px solid var(--jn-border);border-radius:8px;background:var(--jn-panel);font-size:8px;letter-spacing:.1em;color:var(--jn-text-muted)}.jn-atlas-map-counts b{margin-right:4px;font:800 15px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-atlas-map-toolbar{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:10px;padding:8px;border:1px solid var(--jn-border);border-radius:10px;background:var(--jn-panel)}.jn-atlas-map-tools{display:flex;align-items:center;gap:5px;flex-wrap:wrap}.jn-atlas-tool-label{padding:0 7px;font-size:8px;font-weight:850;letter-spacing:.14em;color:var(--jn-text-muted)}.jn-atlas-map-tools button{border:1px solid transparent;border-radius:7px;padding:7px 10px;background:transparent;color:var(--jn-text-muted);font-size:10px;font-weight:750;transition:all .18s}.jn-atlas-map-tools button:hover{border-color:rgba(232,93,36,.35);color:var(--jn-text-strong);background:rgba(232,93,36,.07)}.jn-atlas-map-tools button.is-active{border-color:rgba(232,93,36,.5);background:rgba(232,93,36,.12);color:#f39a64;box-shadow:inset 0 0 0 1px rgba(232,93,36,.08)}.jn-atlas-map-stage{position:relative}.jn-atlas-layer-tree{position:absolute;z-index:8;top:14px;right:14px;width:270px;max-height:min(68vh,560px);display:flex;flex-direction:column;border:1px solid rgba(91,111,140,.55);border-radius:12px;background:rgba(8,13,23,.94);color:#e5edf8;box-shadow:0 16px 42px rgba(0,0,0,.38);backdrop-filter:blur(14px);overflow:hidden}.jn-atlas-layer-tree-head{display:flex;align-items:center;justify-content:space-between;padding:11px 12px;border-bottom:1px solid rgba(148,163,184,.18)}.jn-atlas-layer-tree-head div{display:flex;flex-direction:column;gap:3px}.jn-atlas-layer-tree-head b{font-size:10px;letter-spacing:.14em;color:#f3f6fb}.jn-atlas-layer-tree-head small,.jn-layer-tree-empty{font-size:9px;color:#8795aa}.jn-atlas-layer-tree-head button{width:25px;height:25px;border:1px solid rgba(148,163,184,.25);border-radius:7px;background:#172235;color:#e5edf8;font-size:16px;cursor:pointer}.jn-atlas-layer-tree-body{overflow:auto;max-height:calc(min(68vh,560px) - 48px)}.jn-atlas-layer-tree.is-collapsed{width:170px}.jn-atlas-layer-tree.is-collapsed .jn-atlas-layer-tree-body{display:none}.jn-atlas-layer-tree-content{padding:9px 10px 12px}.jn-layer-tree-section+.jn-layer-tree-section{margin-top:12px;padding-top:10px;border-top:1px solid rgba(148,163,184,.16)}.jn-layer-tree-section-title{display:flex;justify-content:space-between;margin:0 2px 7px;font-size:8px;font-weight:850;letter-spacing:.13em;color:#8fa0b8}.jn-layer-tree-row{display:flex;align-items:center;gap:8px;min-height:30px;padding:4px 6px;border-radius:6px;cursor:pointer}.jn-layer-tree-row:hover{background:rgba(148,163,184,.09)}.jn-layer-tree-row input{width:13px;height:13px;margin:0;accent-color:#e87942;flex:0 0 auto}.jn-layer-tree-name{font-size:10px;color:#d9e2ef;flex:1}.jn-layer-tree-row>small{font-size:9px;color:#8291a7;font-variant-numeric:tabular-nums}.jn-layer-tree-group{margin:4px 0 2px 7px;padding-left:9px;border-left:1px solid rgba(148,163,184,.2)}.jn-layer-tree-group summary{display:flex;align-items:center;justify-content:space-between;padding:6px 4px;font-size:9px;font-weight:800;color:#c4d0e0;cursor:pointer;list-style:none}.jn-layer-tree-group summary::-webkit-details-marker{display:none}.jn-layer-tree-group summary:before{content:"▸";margin-right:6px;color:#e87942}.jn-layer-tree-group[open] summary:before{content:"▾"}.jn-layer-tree-group summary span{flex:1}.jn-layer-tree-group summary small{color:#8291a7}.jn-layer-tree-feature{min-height:27px}.jn-layer-tree-swatch{width:14px;height:5px;border-radius:3px;background:#94a3b8;flex:0 0 auto}.jn-layer-tree-swatch[data-geometry="Point"]{width:9px;height:9px;border-radius:50%;background:#e87942;box-shadow:0 0 0 2px rgba(232,121,66,.2)}.jn-layer-tree-swatch[data-type="cable_adss"]{background:#38bdf8}.jn-layer-tree-swatch[data-type="cable_aerial"]{background:#f59e0b}.jn-layer-tree-swatch[data-type="cable_underground"]{background:#a78bfa}.jn-layer-tree-swatch[data-type="cable_feeder"]{background:#ef4444}.jn-layer-tree-swatch[data-type="cable_distribution"]{background:#22c55e}.jn-layer-tree-swatch[data-type="cable_backbone"]{background:#ec4899}.jn-layer-tree-swatch[data-type="subduct_access"]{background:#06b6d4}.jn-layer-tree-swatch[data-type="dp"]{background:#164194}.jn-layer-tree-swatch[data-type="odp"]{background:#22c55e}.jn-layer-tree-swatch[data-type="odc"]{background:#06b6d4}@media(max-width:640px){.jn-atlas-layer-tree{top:9px;right:9px;width:218px;max-height:55vh}.jn-atlas-layer-tree-body{max-height:calc(55vh - 48px)}}
.jn-geo-map-canvas{height:min(72vh,760px);min-height:520px;border:1px solid var(--jn-border);border-radius:11px;z-index:0;background:#101722;overflow:hidden}.jn-geo-map-canvas:fullscreen{width:100vw;height:100vh;min-height:100vh;border:0;border-radius:0}.jn-cluster-map-legend i.rk{background:#60a5fa;box-shadow:0 0 0 2px rgba(96,165,250,.2)}.jn-geo-map-section .leaflet-container{font:inherit;background:#101722}.jn-geo-map-section .leaflet-control-zoom a,.jn-geo-map-section .leaflet-control-layers{background:#111a27;color:#e5e7eb;border-color:#344155}.jn-geo-map-section .leaflet-control-attribution{background:rgba(8,12,20,.78);color:#aab4c4}.jn-geo-map-section .leaflet-control-attribution a{color:#f39a64}.jn-geo-map-section .leaflet-popup-content-wrapper,.jn-geo-map-section .leaflet-popup-tip{background:#111a27;color:#e5e7eb;border:1px solid #344155}.jn-geo-map-section .leaflet-popup-content{color:#e5e7eb}.jn-geo-map-section .leaflet-tooltip{background:#111a27;color:#f3f4f6;border:1px solid #3c4b61;box-shadow:0 8px 24px #0008}.jn-geo-map-section .leaflet-tooltip:before{border-top-color:#3c4b61}.jn-geo-map-section:fullscreen{position:fixed;inset:0;z-index:9999;margin:0;padding:18px;border:0;border-radius:0;background:var(--jn-bg);overflow:auto}.jn-geo-map-section:fullscreen .jn-geo-map-canvas{height:calc(100vh - 180px);min-height:400px}@media(max-width:640px){.jn-atlas-map-head{align-items:flex-start;flex-direction:column}.jn-atlas-map-toolbar{align-items:flex-start}.jn-atlas-map-tools{width:100%}.jn-atlas-tool-label{min-width:48px}.jn-geo-map-canvas{height:62vh;min-height:440px}}.jn-geo-map-section{margin:0 0 16px;padding:16px;border:1px solid var(--jn-border);border-radius:12px;background:var(--jn-surface)}.jn-geo-map-canvas{height:680px;border:1px solid var(--jn-border);border-radius:10px;z-index:0;background:var(--jn-panel)}.jn-geo-map-section .leaflet-popup-content-wrapper,.jn-geo-map-section .leaflet-popup-tip{background:var(--jn-panel);color:var(--jn-text)}.jn-geo-map-section .leaflet-popup-content{margin:13px 15px;line-height:1.5;max-height:440px;overflow:auto}.jn-cluster-map-legend{display:flex;gap:14px;flex-wrap:wrap;margin-top:11px;font-size:10px;color:var(--jn-text-muted)}.jn-cluster-map-legend span{display:flex;align-items:center;gap:5px}.jn-cluster-map-legend i{display:inline-block;width:9px;height:9px;border-radius:50%;background:#89919d}.jn-cluster-map-legend i.online{background:#16a34a}.jn-cluster-map-legend i.warning{background:#d97706}.jn-cluster-map-legend i.danger{background:#dc2626}.jn-geo-map-note{margin-top:8px;font-size:10px;color:var(--jn-text-muted)}.jn-map-detail-toggle{margin-top:10px;padding:7px 10px;border:1px solid #3976cf;border-radius:7px;background:#164194;color:#fff;font-size:11px;font-weight:750;cursor:pointer}.jn-map-detail{display:none;margin-top:10px;padding-top:9px;border-top:1px solid var(--jn-border)}.jn-map-detail.is-open{display:block}.jn-map-port{padding:8px 0;border-bottom:1px solid var(--jn-border)}.jn-map-port-title{font-weight:800;font-size:11px;color:var(--jn-text-strong)}.jn-map-port-meta{font-size:10px;color:var(--jn-text-muted)}.jn-map-customer-columns{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:7px}.jn-map-customer-list{padding:7px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-surface)}.jn-map-customer-list strong{display:block;font-size:10px;margin-bottom:4px}.jn-map-customer-list ul{margin:0;padding-left:15px;font-size:10px;max-height:130px;overflow:auto}.jn-map-customer-list li{margin:2px 0;overflow-wrap:anywhere}.jn-map-customer-list.online strong{color:#16a34a}.jn-map-customer-list.offline strong{color:#dc2626}@media(max-width:600px){.jn-geo-map-canvas{height:560px}.jn-geo-map-section{padding:10px}.jn-map-customer-columns{grid-template-columns:1fr}}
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
<link rel="stylesheet" href="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css">
<script src="https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js"></script>
<style>
.jn-geo-map-section .maplibregl-popup-content{background:#111a27;color:#e5e7eb;border:1px solid #344155;border-radius:12px;max-height:60vh;overflow:auto}
.jn-geo-map-section .maplibregl-popup-tip{border-top-color:#111a27;border-bottom-color:#111a27}
.jn-geo-map-section .maplibregl-popup-close-button{color:#fff;font-size:20px}
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
 document.querySelectorAll('[data-geo-map]').forEach(element => {
  if(element.dataset.initialized)return;
  element.dataset.initialized='1';
  // Payload nodes are siblings of the map stage, inside the explorer root.
  const parent=element.closest('[data-zodiac-explorer]')||element.parentElement;
  const areas=JSON.parse(parent.querySelector('[data-geo-map-areas]')?.textContent||'[]');
  const coverage=JSON.parse(parent.querySelector('[data-geo-map-coverage]')?.textContent||'[]');
  const coveragePorts=JSON.parse(parent.querySelector('[data-geo-map-ports]')?.textContent||'[]');
  const rks=JSON.parse(parent.querySelector('[data-geo-map-rks]')?.textContent||'[]');
  const branches=JSON.parse(parent.querySelector('[data-geo-map-branches]')?.textContent||'[]');
  const olts=JSON.parse(parent.querySelector('[data-geo-map-olts]')?.textContent||'[]');
  const norm=v=>String(v||'').toLocaleUpperCase('id-ID').replace(/^CLUSTER\s+/,'').replace(/[^A-Z0-9]/g,'');
  const esc=v=>String(v??'-').replace(/[&<>"']/g,ch=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
  const fmt=v=>new Intl.NumberFormat('id-ID').format(Number(v||0));
  const portKey=p=>[p.olt_id??0,p.frame??0,p.slot,p.port].join('/');
  const uniquePorts=ports=>[...new Map((ports||[]).map(p=>[portKey(p),p])).values()];
  const clusterPorts=polygon=>{
   const key=Number(polygon.billingSubAreaId||0);
   const areaId=Number(polygon.billingAreaId||0);
   if(!key && areaId){
    const ids=new Set((polygon.areaSubAreaIds||[]).map(Number));
    return uniquePorts(coveragePorts.filter(p=>
     (p.coverage?.subAreaItems||[]).some(item=>Number(item.areaId??item.area_id)===areaId)
     ||(p.onts||[]).some(o=>ids.has(Number(o.billingSubAreaId)))));
   }
   if(!key)return [];
   const nameKey=norm(polygon.billingSubAreaName||polygon.name);
   const parentKey=norm(polygon.billingAreaName);
   // Match directly against persisted port-to-Billing-sub-area links.
   // The nested area/kelurahan hierarchy is retained only as a fallback.
   const linkedKeys=Array.isArray(polygon.portKeys)?polygon.portKeys.map(String):[];
   if(linkedKeys.length){
    const linkedSet=new Set(linkedKeys);
    const linkedMatches=coveragePorts.filter(port=>linkedSet.has(portKey(port)));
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
    // Last-resort authoritative match: inspect the actual ONTs attached to each
    // current-frame port. This covers stale/missing coverage pivot snapshots.
    const ontMatch=key>0&&(port.onts||[]).some(ont=>Number(ont.billingSubAreaId||0)===key);
    return itemMatch||legacyMatch||ontMatch;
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
   const branch=p.branch||{};
   const branchCoordinates=Number.isFinite(Number(branch.latitude))&&Number.isFinite(Number(branch.longitude))
    ? Number(branch.latitude).toFixed(7)+' · '+Number(branch.longitude).toFixed(7)
    : 'Koordinat belum tersedia di Billing';
   return '<div class="jn-map-port"><div class="jn-map-port-title">'+esc(p.olt_name||('OLT '+(p.olt_id??'-')))+' · Frame '+fmt(p.frame)+' / Slot '+fmt(p.slot)+' / Port '+fmt(p.port)+(p.description?' · '+esc(p.description):'')+'</div>'
    +'<div class="jn-map-port-meta">Branch / Area: <b>'+esc(branch.name||'Belum terhubung')+'</b> · '+esc(branch.code||'-')+' · '+esc(branchCoordinates)+'</div>'
    +'<div class="jn-map-port-meta">'+fmt(onts.length)+' ONT · '+fmt(on.length)+' online · '+fmt(off.length)+' offline · '+fmt(onts.filter(o=>String(o.lastDownCause||'').toLowerCase().includes('los')).length)+' LOS</div>'
    +'<div class="jn-map-customer-columns"><div class="jn-map-customer-list online"><strong>ONLINE ('+fmt(on.length)+')</strong><ul>'+customerList(onts,'online')+'</ul></div>'
    +'<div class="jn-map-customer-list offline"><strong>OFFLINE ('+fmt(off.length)+')</strong><ul>'+customerList(onts,'offline')+'</ul></div></div></div>';
  }).join('')||'<div class="jn-map-port-meta">Belum ada port terhubung.</div>';
  const popupHtml=(title,subtitle,source,ports,subAreaId=null,areaSubAreaIds=null)=>{
   const scopedPorts=uniquePorts(ports).map(p=>({...p,onts:(p.onts||[]).filter(o=>(subAreaId===null||Number(o.billingSubAreaId||0)===Number(subAreaId))&&(areaSubAreaIds===null||areaSubAreaIds.includes(Number(o.billingSubAreaId))))}));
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

  const ml=window.maplibregl;
  if(!ml){element.textContent='MapLibre gagal dimuat. Periksa koneksi CDN.';return;}
  const tiles={
   street:{tiles:['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],attribution:'© OpenStreetMap contributors',maxzoom:19},
   satellite:{tiles:['https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}'],attribution:'Tiles © Esri',maxzoom:19},
   terrain:{tiles:['https://tile.opentopomap.org/{z}/{x}/{y}.png'],attribution:'© OpenStreetMap contributors, SRTM | © OpenTopoMap',maxzoom:17}
  };
  const empty={type:'FeatureCollection',features:[]};
  const feature=(geometry,properties)=>({type:'Feature',geometry,properties});
  const valid=(x,y)=>Number.isFinite(x)&&Number.isFinite(y)&&Math.abs(x)<=180&&Math.abs(y)<=90;
  const areaFeatures=[],rkFeatures=[],branchFeatures=[],oltFeatures=[],bounds=new ml.LngLatBounds();
  const extend=(x,y)=>{const lng=Number(x),lat=Number(y);if(valid(lng,lat))bounds.extend(new ml.LngLat(lng,lat));};
  const areaDetails=[];
  areas.forEach(area=>{
   const ring=(area.coordinates||[]).map(p=>[Number(p[0]),Number(p[1])]).filter(p=>valid(...p));
   if(ring.length<3)return;
   if(ring[0][0]!==ring.at(-1)[0]||ring[0][1]!==ring.at(-1)[1])ring.push(ring[0]);
   ring.forEach(p=>extend(...p));
   const ports=clusterPorts(area),s=sum(ports),color=!ports.length?'#89919d':s.los?'#dc2626':s.offline?'#d97706':'#16a34a';
   const id=areaDetails.length;
   areaDetails.push(popupHtml(area.name,area.billingSubAreaId?'Sub-area: '+(area.billingSubAreaName||'-')+' · Area: '+(area.billingAreaName||'-'):area.billingAreaId?'Area: '+(area.billingAreaName||'-'):'Belum dipetakan ke Billing',('Tipe: '+(area.polygonType||'cluster')+' · '+(area.source||'Area coordinates')),ports,area.billingSubAreaId||null,(!area.billingSubAreaId&&area.billingAreaId)?area.areaSubAreaIds:null));
   areaFeatures.push(feature({type:'Polygon',coordinates:[ring]},{id,color,name:area.name}));
  });
  rks.forEach(rk=>{
   const x=Number(rk.longitude),y=Number(rk.latitude);
   if(rk.longitude==null||rk.latitude==null||!valid(x,y))return;
   extend(x,y);const id=areaDetails.length;
   areaDetails.push(popupHtml(rk.name||'RK',rk.location||'Lokasi RK','Radius · RK ID '+rk.id,rk.ports||[]));
   rkFeatures.push(feature({type:'Point',coordinates:[x,y]},{id,name:rk.name||'RK'}));
  });
  branches.forEach(branch=>{
   const x=Number(branch.longitude),y=Number(branch.latitude);
   if(branch.longitude==null||branch.latitude==null||!valid(x,y))return;
   extend(x,y);const id=areaDetails.length;
   areaDetails.push('<strong>'+esc(branch.name||'Branch')+'</strong><p>Branch ID '+esc(branch.id)+' · '+esc(branch.code)+'</p><p>OLT: '+esc((branch.olts||[]).join(', '))+'</p><p>'+esc(y.toFixed(7)+', '+x.toFixed(7))+'</p>');
   branchFeatures.push(feature({type:'Point',coordinates:[x,y]},{id,name:branch.name||'Branch'}));
  });
  olts.forEach(olt=>{
   const x=Number(olt.longitude),y=Number(olt.latitude);
   if(olt.longitude==null||olt.latitude==null||!valid(x,y))return;
   extend(x,y);const id=areaDetails.length;
   areaDetails.push('<strong>'+esc(olt.name||'OLT')+'</strong><p>OLT ID '+esc(olt.id)+'</p><p>Branch: '+esc(olt.branchName||'-')+' · ID '+esc(olt.branchId)+'</p><p>'+esc(y.toFixed(7)+', '+x.toFixed(7))+'</p>');
   oltFeatures.push(feature({type:'Point',coordinates:[x,y]},{id,name:olt.name||'OLT'}));
  });
  const fc=features=>({type:'FeatureCollection',features});
  const map=new ml.Map({container:element,style:{version:8,glyphs:'https://demotiles.maplibre.org/font/{fontstack}/{range}.pbf',sources:{base:{type:'raster',...tiles.street}},layers:[{id:'base',type:'raster',source:'base'}]},center:{lng:106.7,lat:-6.2},zoom:11,maxZoom:20});
  map.addControl(new ml.NavigationControl(),'top-right');
  map.addControl(new ml.ScaleControl({unit:'metric'}),'bottom-left');
  const fitNetwork=()=>{if(!bounds.isEmpty())map.fitBounds(bounds,{padding:45,maxZoom:16,duration:600});};
  const editor=parent.querySelector('[data-atlas-editor]'),editorBody=parent.querySelector('[data-atlas-editor-body]');
  const field=sel=>editor?.querySelector(sel);
  const coordInput=field('[data-feature-coordinates]'),geomInput=field('[data-feature-geometry]');
  let userFeatures=[],drawing=false,draftPositions=[];
  const featureCollection=()=>({type:'FeatureCollection',features:userFeatures});
  const setFeatureData=()=>{if(ready&&map.getSource('user-features'))map.getSource('user-features').setData(featureCollection());};
  const parseCoordinates=()=>{
   const lines=(coordInput?.value||'').split(/\r?\n/).map(v=>v.trim()).filter(Boolean),points=[];
   for(let i=0;i<lines.length;i++){
    const pair=lines[i].split(/[;,\s]+/).filter(Boolean);
    if(pair.length!==2||!pair.every(v=>Number.isFinite(Number(v))))throw new Error('Baris '+(i+1)+' harus berisi latitude, longitude.');
    const lat=Number(pair[0]),lon=Number(pair[1]);if(Math.abs(lat)>90||Math.abs(lon)>180)throw new Error('Koordinat di luar rentang pada baris '+(i+1)+'.');
    points.push([lon,lat]);
   }
   const kind=geomInput.value;
   if(kind==='Point'&&points.length!==1)throw new Error('Point harus tepat 1 baris koordinat.');
   if(kind==='LineString'&&points.length<2)throw new Error('Line membutuhkan minimal 2 baris koordinat.');
   if(kind==='Polygon'&&points.length<3)throw new Error('Polygon membutuhkan minimal 3 baris koordinat.');
   if(kind==='Polygon'&&(points[0][0]!==points.at(-1)[0]||points[0][1]!==points.at(-1)[1]))points.push(points[0]);
   return {type:kind,coordinates:kind==='Point'?points[0]:kind==='Polygon'?[points]:points};
  };
  const draftFeature=geometry=>({type:'Feature',properties:{draft:true},geometry});
  const previewGeometry=geometry=>{
   if(!ready)return;
   const source=map.getSource('feature-draft');
   if(source)source.setData({type:'FeatureCollection',features:[draftFeature(geometry)]});
   const raw=geometry.type==='Point'?[geometry.coordinates]:(geometry.type==='Polygon'?geometry.coordinates[0]:geometry.coordinates);
   const flat=(raw||[]).map(p=>Array.isArray(p)?[Number(p[0]),Number(p[1])]:[]).filter(p=>p.length===2&&valid(p[0],p[1]));
   if(flat.length){const previewBounds=new ml.LngLatBounds();flat.forEach(([lng,lat])=>previewBounds.extend(new ml.LngLat(lng,lat)));map.fitBounds(previewBounds,{padding:70,maxZoom:18});}
  };
  field('[data-atlas-editor-toggle]')?.addEventListener('click',()=>{editorBody.hidden=!editorBody.hidden;});
  field('[data-feature-preview]')?.addEventListener('click',()=>{try{const g=parseCoordinates();previewGeometry(g);field('[data-feature-status]').textContent='Preview siap · '+(g.type==='Point'?1:g.type==='Polygon'?g.coordinates[0].length-1:g.coordinates.length)+' titik';}catch(e){field('[data-feature-status]').textContent=e.message;}});
  field('[data-feature-reset]')?.addEventListener('click',()=>{['[data-feature-name]','[data-feature-code]','[data-feature-description]','[data-feature-coordinates]'].forEach(s=>{if(field(s))field(s).value='';});draftPositions=[];drawing=false;field('[data-feature-status]').textContent='';map.getSource('feature-draft')?.setData(empty);});
  field('[data-feature-draw]')?.addEventListener('click',()=>{drawing=true;draftPositions=[];map.getCanvas().style.cursor='crosshair';field('[data-feature-status]').textContent='Klik peta untuk menambahkan titik. Klik Selesai gambar untuk mengakhiri.';});
  const finishDraw=()=>{
   drawing=false;map.getCanvas().style.cursor='';
   const kind=geomInput.value,points=[...draftPositions];
   if(kind==='Polygon'&&points.length>=3)points.push(points[0]);
   const min=kind==='Point'?1:kind==='LineString'?2:4;
   if(points.length<min){field('[data-feature-status]').textContent='Titik belum cukup untuk geometri ini.';return;}
   const geometry={type:kind,coordinates:kind==='Point'?points[0]:kind==='Polygon'?[points]:points};
   coordInput.value=points.slice(0,kind==='Polygon'?-1:undefined).map(p=>p[1].toFixed(7)+', '+p[0].toFixed(7)).join('\n');
   previewGeometry(geometry);field('[data-feature-status]').textContent='Gambar siap · '+draftPositions.length+' titik. Klik Save objek.';
  };
  const finishButton=document.createElement('button');finishButton.type='button';finishButton.textContent='Selesai gambar';finishButton.addEventListener('click',finishDraw);field('.jn-atlas-editor-actions')?.append(finishButton);
  map.on('click',e=>{if(!drawing)return;draftPositions.push([e.lngLat.lng,e.lngLat.lat]);field('[data-feature-status]').textContent='Titik terkumpul: '+draftPositions.length;});
  field('[data-feature-import]')?.addEventListener('click',async()=>{
   const file=field('[data-feature-geojson]')?.files?.[0];
   if(!file){field('[data-feature-status]').textContent='Pilih file GeoJSON terlebih dahulu.';return;}
   const formData=new FormData();formData.append('geojson',file);
   field('[data-feature-import]').disabled=true;field('[data-feature-status]').textContent='Memproses GeoJSON…';
   try{
    const response=await fetch('/api/v1/atlas/features/import-geojson',{method:'POST',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content||''},body:formData});
    const result=await response.json();if(!response.ok)throw new Error(result.message||Object.values(result.errors||{}).flat().join(' ')||'Import GeoJSON gagal.');
    await loadUserFeatures();const stats=result.data||{};field('[data-feature-status]').textContent='Import selesai · '+(stats.created||0)+' baru · '+(stats.updated||0)+' diperbarui · '+(stats.skipped||0)+' dilewati.';
   }catch(e){field('[data-feature-status]').textContent=e.message;}
   finally{field('[data-feature-import]').disabled=false;}
  });
  field('[data-feature-save]')?.addEventListener('click',async()=>{
   try{
    const geometry=parseCoordinates(),name=field('[data-feature-name]').value.trim();if(!name)throw new Error('Nama objek wajib diisi.');
    const response=await fetch('/api/v1/atlas/features',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content||''},body:JSON.stringify({name,type:field('[data-feature-type]').value,code:field('[data-feature-code]').value,description:field('[data-feature-description]').value,geometry})});
    const result=await response.json();if(!response.ok)throw new Error(result.message||Object.values(result.errors||{}).flat().join(' ')||'Gagal menyimpan objek.');
    await loadUserFeatures();field('[data-feature-status]').textContent='Tersimpan: '+name;map.getSource('feature-draft')?.setData(empty);
   }catch(e){field('[data-feature-status]').textContent=e.message;}
  });
  const loadUserFeatures=async()=>{
   try{const response=await fetch('/api/v1/atlas/features',{credentials:'same-origin',headers:{Accept:'application/json'}});if(!response.ok)return;const result=await response.json();userFeatures=(result.data||[]).map(row=>({type:'Feature',id:row.id,geometry:(()=>{let value=row.geometry;if(typeof value==='string'){try{value=JSON.parse(value);}catch(_){return null;}}return value;})(),properties:{id:row.id,name:row.name,type:row.type||'other',code:row.code||'',description:row.description||'',sourceGeometryType:row.properties?.source_geometry_type||'',icon:({handhole:'⬡',closure:'▣',closure_dp:'▣',dp:'●',odp:'◉',odc:'◎',pole:'┃',cable_adss:'━',cable_aerial:'⌁',cable_underground:'━',cable_feeder:'➜',cable_distribution:'╌',cable_backbone:'═',dropcore:'╴',subduct_access:'┄',other:'◆'})[row.type]||'◆'}})).filter(feature=>feature.geometry&&['Point','LineString','Polygon'].includes(feature.geometry.type)&&Array.isArray(feature.geometry.coordinates));activeFeatureTypes.clear();featureTypes().forEach(type=>activeFeatureTypes.add(type));userFeatures.forEach(feature=>{const visit=coords=>{if(Array.isArray(coords)&&coords.length>=2&&Number.isFinite(Number(coords[0]))&&Number.isFinite(Number(coords[1])))extend(coords[0],coords[1]);else if(Array.isArray(coords))coords.forEach(visit);};visit(feature.geometry.coordinates);});setFeatureData();renderLayerTree();applyFeatureTypeFilter();fitNetwork();}
   catch(e){console.warn('Atlas feature load failed',e);}
  };

  const layers={areas:['area-fill','area-line'],rks:['rk-points'],branches:['branch-points'],olts:['olt-points']};
  const layerTree=parent.querySelector('[data-atlas-layer-tree]'),layerTreeContent=parent.querySelector('[data-layer-tree-content]');
  const activeFeatureTypes=new Set();
  const typeLabel=type=>String(type||'other').split('_').map(word=>word.charAt(0).toUpperCase()+word.slice(1)).join(' ');
  const escapeHtml=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
  const featureTypes=()=>[...new Set(userFeatures.map(feature=>String(feature.properties?.type||'other')))].sort();
  const renderLayerTree=()=>{
   if(!layerTreeContent)return;
   const base=[['areas','Coverage / Area'],['olts','OLT'],['rks','RK'],['branches','Branch']].map(([key,label])=>'<label class="jn-layer-tree-row"><input type="checkbox" data-base-layer="'+key+'" checked><span class="jn-layer-tree-name">'+label+'</span></label>').join('');
   const groups=[['Point','Titik'],['LineString','Jalur / Kabel'],['Polygon','Area / Polygon']];
   const featureMarkup=groups.map(([geometry,label])=>{
    const entries=featureTypes().filter(type=>userFeatures.some(feature=>feature.geometry?.type===geometry&&String(feature.properties?.type||'other')===type));
    if(!entries.length)return '';
    const count=entries.reduce((n,type)=>n+userFeatures.filter(f=>f.geometry?.type===geometry&&String(f.properties?.type||'other')===type).length,0);
    return '<details class="jn-layer-tree-group" open><summary><span>'+label+'</span><small>'+count+'</small></summary>'+entries.map(type=>{
     const n=userFeatures.filter(f=>f.geometry?.type===geometry&&String(f.properties?.type||'other')===type).length;
     return '<label class="jn-layer-tree-row jn-layer-tree-feature"><input type="checkbox" data-feature-type-toggle="'+escapeHtml(type)+'" checked><span class="jn-layer-tree-swatch" data-geometry="'+geometry+'" data-type="'+escapeHtml(type)+'"></span><span class="jn-layer-tree-name">'+escapeHtml(typeLabel(type))+'</span><small>'+n+'</small></label>';
    }).join('')+'</details>';
   }).join('');
   layerTreeContent.innerHTML='<div class="jn-layer-tree-section"><div class="jn-layer-tree-section-title">NETWORK</div>'+base+'</div><div class="jn-layer-tree-section"><div class="jn-layer-tree-section-title">CUSTOM MAP FEATURES <span>'+userFeatures.length+'</span></div>'+(featureMarkup||'<small class="jn-layer-tree-empty">Belum ada objek custom tersimpan.</small>')+'</div>';
   layerTreeContent.querySelectorAll('[data-base-layer]').forEach(input=>{const key=input.dataset.baseLayer;input.checked=map.getLayoutProperty(layers[key][0],'visibility')!=='none';input.addEventListener('change',()=>layers[key].forEach(id=>map.setLayoutProperty(id,'visibility',input.checked?'visible':'none')));});
   layerTreeContent.querySelectorAll('[data-feature-type-toggle]').forEach(input=>{const type=input.dataset.featureTypeToggle;input.checked=activeFeatureTypes.has(type);input.addEventListener('change',()=>{input.checked?activeFeatureTypes.add(type):activeFeatureTypes.delete(type);applyFeatureTypeFilter();});});
  };
  const applyFeatureTypeFilter=()=>{
   if(!ready)return;
   const enabled=[...activeFeatureTypes];
   [['user-feature-lines','LineString'],['user-feature-polygons','Polygon'],['user-feature-points','Point'],['user-feature-point-icons','Point']].forEach(([id,geometry])=>{
    if(!map.getLayer(id))return;
    const typeFilter=enabled.length?['match',['get','type'],...enabled.flatMap(type=>[type,true]),false]:['==',1,0];
    map.setFilter(id,['all',['==',['geometry-type'],geometry],typeFilter]);
   });
  };
  let activeBasemap='street',ready=false;
  layerTree?.querySelector('[data-layer-tree-toggle]')?.addEventListener('click',event=>{const collapsed=layerTree.classList.toggle('is-collapsed');event.currentTarget.setAttribute('aria-expanded',String(!collapsed));event.currentTarget.textContent=collapsed?'+':'−';});
  parent.querySelectorAll('[data-atlas-basemap]').forEach(button=>button.addEventListener('click',()=>{
   const key=button.dataset.atlasBasemap;if(!ready||!tiles[key]||key===activeBasemap)return;
   map.removeLayer('base');map.removeSource('base');map.addSource('base',{type:'raster',...tiles[key]});map.addLayer({id:'base',type:'raster',source:'base'},'area-fill');activeBasemap=key;
   parent.querySelectorAll('[data-atlas-basemap]').forEach(b=>b.classList.toggle('is-active',b===button));
  }));
  parent.querySelector('[data-atlas-fit]')?.addEventListener('click',fitNetwork);
  parent.querySelector('[data-atlas-fullscreen]')?.addEventListener('click',async()=>{try{if(!document.fullscreenElement)await parent.requestFullscreen();else await document.exitFullscreen();}catch(e){console.warn(e);}});
  document.addEventListener('fullscreenchange',()=>map.resize());
  map.on('load',()=>{
   document.dispatchEvent(new CustomEvent('atlas:cable-map',{detail:map}));
   map.addSource('areas',{type:'geojson',data:fc(areaFeatures)});
   map.addSource('rks',{type:'geojson',data:fc(rkFeatures)});
   map.addSource('branches',{type:'geojson',data:fc(branchFeatures)});
   map.addSource('olts',{type:'geojson',data:fc(oltFeatures)});
   map.addSource('user-features',{type:'geojson',data:empty});
   map.addSource('feature-draft',{type:'geojson',data:empty});
   map.addLayer({id:'user-feature-lines',type:'line',source:'user-features',filter:['==',['geometry-type'],'LineString'],layout:{'line-cap':'round','line-join':'round'},paint:{'line-color':['match',['get','type'],'cable_adss','#38bdf8','cable_aerial','#f59e0b','cable_underground','#a78bfa','cable_feeder','#ef4444','cable_distribution','#22c55e','cable_backbone','#ec4899','dropcore','#eab308','subduct_access','#06b6d4','#94a3b8'],'line-width':['match',['get','type'],'cable_backbone',5,'cable_feeder',4,3],'line-opacity':0.95}});
   map.addLayer({id:'user-feature-polygons',type:'fill',source:'user-features',filter:['==',['geometry-type'],'Polygon'],paint:{'fill-color':'#38bdf8','fill-opacity':0.18}});
   map.addLayer({id:'user-feature-points',type:'circle',source:'user-features',filter:['==',['geometry-type'],'Point'],paint:{'circle-radius':7,'circle-color':['match',['get','type'],'handhole','#a78bfa','closure','#f97316','closure_dp','#fb923c','dp','#164194','odp','#22c55e','odc','#06b6d4','pole','#eab308','#94a3b8'],'circle-stroke-color':'#fff','circle-stroke-width':1.8}});
   map.addLayer({id:'user-feature-point-icons',type:'symbol',source:'user-features',filter:['==',['geometry-type'],'Point'],layout:{'text-field':['match',['get','type'],'handhole','⬡','closure','▣','closure_dp','▣','dp','●','odp','◉','odc','◎','pole','┃','◆'],'text-size':13,'text-allow-overlap':true,'text-ignore-placement':true,'text-offset':[0,0]},paint:{'text-color':'#ffffff','text-halo-color':'#0b1220','text-halo-width':1.2}});
   map.addLayer({id:'feature-draft-line',type:'line',source:'feature-draft',filter:['==',['geometry-type'],'LineString'],paint:{'line-color':'#f59e0b','line-width':3,'line-dasharray':[2,2]}});
   map.addLayer({id:'feature-draft-polygon',type:'fill',source:'feature-draft',filter:['==',['geometry-type'],'Polygon'],paint:{'fill-color':'#f59e0b','fill-opacity':0.25}});
   map.addLayer({id:'feature-draft-point',type:'circle',source:'feature-draft',filter:['==',['geometry-type'],'Point'],paint:{'circle-radius':8,'circle-color':'#f59e0b','circle-stroke-color':'#fff','circle-stroke-width':2}});
   ready=true;loadUserFeatures();
   map.addLayer({id:'area-fill',type:'fill',source:'areas',paint:{'fill-color':['get','color'],'fill-opacity':0.23}});
   map.addLayer({id:'area-line',type:'line',source:'areas',paint:{'line-color':['get','color'],'line-width':2}});
   map.addLayer({id:'rk-points',type:'circle',source:'rks',paint:{'circle-radius':6,'circle-color':'#60a5fa','circle-stroke-color':'#164194','circle-stroke-width':2}});
   map.addLayer({id:'branch-points',type:'circle',source:'branches',paint:{'circle-radius':9,'circle-color':'#164194','circle-stroke-color':'#fff','circle-stroke-width':2}});
   map.addLayer({id:'olt-points',type:'circle',source:'olts',paint:{'circle-radius':11,'circle-color':'#f97316','circle-stroke-color':'#fff','circle-stroke-width':2.5}});
   ['user-feature-lines','user-feature-polygons','user-feature-points','user-feature-point-icons','feature-draft-line','feature-draft-polygon','feature-draft-point'].forEach(id=>{if(map.getLayer(id))map.moveLayer(id);});
   ['area-fill','rk-points','branch-points','olt-points'].forEach(layer=>{
    map.on('mouseenter',layer,()=>{map.getCanvas().style.cursor='pointer';});
    map.on('mouseleave',layer,()=>{map.getCanvas().style.cursor='';});
    map.on('click',layer,e=>{
     if(element.dataset.drawing==='1')return;
     const f=e.features?.[0];if(!f)return;
     if(layer==='area-fill'&&map.queryRenderedFeatures(e.point,{layers:['rk-points','branch-points']}).length)return;
     const popup=new ml.Popup({maxWidth:'480px'}).setLngLat({lng:Number(e.lngLat.lng),lat:Number(e.lngLat.lat)}).setHTML(areaDetails[Number(f.properties.id)]||'').addTo(map);
     popup.getElement().querySelectorAll('[data-detail-toggle]').forEach(button=>button.addEventListener('click',()=>{
      const detail=popup.getElement().querySelector('#'+button.dataset.detailToggle);
      const open=detail?.classList.toggle('is-open');button.textContent=open?'Sembunyikan rincian port':'Tampilkan port terhubung';
     }));
    });
   });
   let atlasDpPickMode=false;
  document.addEventListener('atlas:dp-pick-mode',event=>{
   atlasDpPickMode=Boolean(event.detail?.enabled);
   map.getCanvas().style.cursor=atlasDpPickMode?'crosshair':'';
  });
  ['user-feature-lines','user-feature-polygons','user-feature-points'].forEach(layer=>{
    map.on('mouseenter',layer,()=>{map.getCanvas().style.cursor=atlasDpPickMode?'crosshair':'pointer';});
    map.on('mouseleave',layer,()=>{if(!drawing)map.getCanvas().style.cursor='';});
    map.on('click',layer,e=>{
     const props=e.features?.[0]?.properties||{},id=Number(props.id||0);
     if(atlasDpPickMode){
      if(layer==='user-feature-points'&&['dp','odp','closure_dp'].includes(String(props.type||''))&&id){
       document.dispatchEvent(new CustomEvent('atlas:dp-picked',{detail:{id,name:String(props.name||('DP #'+id)),type:String(props.type)}}));
      }
      return;
     }
     const html='<div style="min-width:190px"><b>'+esc(props.name||'Infrastruktur')+'</b><div style="margin:5px 0;font-size:11px;color:#94a3b8">'+esc(String(props.type||'').replaceAll('_',' ').toUpperCase())+'</div><div style="font-size:10px;color:#94a3b8">'+esc(props.code||'')+'</div><div style="margin-top:7px;font-size:11px;color:#cbd5e1;white-space:normal">'+esc(props.description||'')+'</div><button type="button" data-feature-delete="'+id+'" style="margin-top:9px;padding:6px 9px;border:1px solid #b91c1c;border-radius:6px;background:#7f1d1d;color:white">Hapus objek</button></div>';
     const popup=new ml.Popup({maxWidth:'300px'}).setLngLat(e.lngLat).setHTML(html).addTo(map);
     popup.getElement().querySelector('[data-feature-delete]')?.addEventListener('click',async()=>{
      if(!id||!confirm('Hapus objek '+(props.name||'ini')+'?'))return;
      const response=await fetch('/api/v1/atlas/features/'+id,{method:'DELETE',credentials:'same-origin',headers:{Accept:'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content||''}});
      if(!response.ok){field('[data-feature-status]').textContent='Gagal menghapus objek.';return;}
      await loadUserFeatures();popup.remove();field('[data-feature-status]').textContent='Objek dihapus.';
     });
    });
   });
   ready=true;fitNetwork();
  });
  new ResizeObserver(()=>map.resize()).observe(element);
  // Terra Draw is loaded on demand; drawing is a local preview, not a database update.
  const drawButton=parent.querySelector('[data-atlas-draw]'),clearButton=parent.querySelector('[data-atlas-draw-clear]'),status=parent.querySelector('[data-atlas-draw-status]');
  let draw=null,loading=false;
  drawButton?.addEventListener('click',async()=>{
   if(!ready||loading)return;
   if(element.dataset.drawing==='1'){draw?.setMode('static');element.dataset.drawing='0';drawButton.textContent='Gambar polygon';return;}
   loading=true;status.textContent='Memuat alat gambar…';
   try{
    if(!draw){
     const [td,adapter]=await Promise.all([import('https://esm.sh/terra-draw@1'),import('https://esm.sh/terra-draw-maplibre-gl-adapter@1')]);
     draw=new td.TerraDraw({adapter:new adapter.TerraDrawMapLibreGLAdapter({map}),modes:[new td.TerraDrawPolygonMode(),new td.TerraDrawSelectMode()]});
     draw.start();
     draw.on('finish',()=>{element.dataset.drawing='0';draw.setMode('static');drawButton.textContent='Gambar polygon';status.textContent='Polygon selesai (pratinjau lokal).';});
    }
    draw.setMode('polygon');element.dataset.drawing='1';drawButton.textContent='Batal gambar';status.textContent='Klik peta untuk titik polygon; klik dua kali untuk selesai.';
   }catch(e){console.error(e);status.textContent='Alat gambar gagal dimuat.';}finally{loading=false;}
  });
  clearButton?.addEventListener('click',()=>{if(draw){draw.clear();draw.setMode('static');}element.dataset.drawing='0';if(drawButton)drawButton.textContent='Gambar polygon';if(status)status.textContent='';});
 });
});
</script>
@endpush
