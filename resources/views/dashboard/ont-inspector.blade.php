@php
    // ---------- helper ----------
    $palette = ['#164194', '#4380d8', '#2f8f9d', '#7a68bd', '#c48642', '#528b69', '#ad6d91', '#75849a'];
    $nz = fn ($x, $fallback = 'Tidak diketahui') => filled($x) ? $x : $fallback;
    $pct = fn ($n, $d) => $d > 0 ? round($n / $d * 100, 1) : 0;
    $level = fn ($val, $warn = 70, $bad = 90) => is_null($val) ? 'na' : ($val >= $bad ? 'bad' : ($val >= $warn ? 'warn' : 'ok'));
    $rxCls = fn ($rx) => is_null($rx) ? 'na' : (($rx < -27 || $rx > -8) ? 'bad' : ($rx < -25 ? 'warn' : 'ok'));
    $sortUrl = fn ($col) => request()->fullUrlWithQuery([
        'sort' => $col,
        'dir'  => (request('sort') === $col && request('dir', 'desc') === 'desc') ? 'asc' : 'desc',
        'page' => null,
    ]).'#daftar';
    $sortMark = fn ($col) => request('sort') === $col ? (request('dir', 'desc') === 'desc' ? '▾' : '▴') : '';
    $detail = fn ($o) => route('dashboard.ont.show', $o); // sesuaikan nama route detail
    $canRemote = auth()->user()?->hasPermission('ont.remote') ?? false;
    $remoteUrl = fn ($o) => $canRemote && \App\Support\OntRemotePortalUrl::forIp($o->wan_ip_address)
        ? route('dashboard.ont.remote', $o)
        : null;
    $kpiUrl = fn (array $q) => request()->fullUrlWithQuery($q + ['page' => null]).'#daftar';

    // Brand: 7 teratas + "Lainnya"
    $vendorRows = collect($vendorStats)->map(fn ($r) => ['label' => $nz($r->k), 'count' => (int) $r->c])->values();
    if ($vendorRows->count() > 7) {
        $vendorRows = $vendorRows->take(7)->push(['label' => 'Lainnya', 'count' => $vendorRows->slice(7)->sum('count')]);
    }
    $vendorPayload = $vendorRows->map(fn ($it, $i) => [
        'label' => $it['label'], 'count' => $it['count'], 'color' => $palette[min($i, 7)],
        'filter' => in_array($it['label'], ['Lainnya', 'Tidak diketahui'], true) ? null : $it['label'],
    ])->values();

    $modelPayload = collect($modelStats)->take(15)->map(fn ($r) => [
        'label' => trim(($r->vendor ?? '').' '.($r->model ?: 'Tanpa model')),
        'count' => (int) $r->c, 'vendor' => $r->vendor, 'model' => $r->model,
    ])->values();

    $boardDefs = [
        'cpu'  => [$topCpu,  'cpu_percent',      '%',    fn ($o) => $level($o->cpu_percent),    fn ($o) => min(100, (float) $o->cpu_percent)],
        'mem'  => [$topMem,  'memory_percent',   '%',    fn ($o) => $level($o->memory_percent), fn ($o) => min(100, (float) $o->memory_percent)],
        'rx'   => [$worstRx, 'ont_rx_power_dbm', ' dBm', fn ($o) => $rxCls($o->ont_rx_power_dbm), fn ($o) => max(0, min(100, ((float) $o->ont_rx_power_dbm + 35) / 35 * 100))],
        'temp' => [$hottest, 'temperature_c',    ' °C',  fn ($o) => $level($o->temperature_c, 65, 80), fn ($o) => min(100, (float) $o->temperature_c)],
    ];
    $boardPayload = collect($boardDefs)->map(fn ($b) => $b[0]->map(fn ($o) => [
        'name' => $o->customer_name ?: ($o->serial_text ?: $o->serial_number),
        'sub'  => ($o->olt?->name ?? '—').' · '.$o->frame.'/'.$o->slot.'/'.$o->port,
        'val'  => $o->{$b[1]}.$b[2],
        'pct'  => round($b[4]($o), 1),
        'lvl'  => $b[3]($o),
        'url'  => $detail($o),
    ])->values())->all();

    $payload = [
        'total' => $total, 'vendors' => $vendorPayload, 'models' => $modelPayload,
        'hist' => $hist, 'boards' => $boardPayload,
    ];

    $offline = max(0, $total - $online);
    $columns = ['olt' => 'OLT / Posisi', 'brand' => 'Brand / Model', 'state' => 'Status', 'rx' => 'Rx',
                'cpu' => 'CPU', 'mem' => 'Memory', 'temp' => 'Suhu', 'upd' => 'Diperbarui'];

    // Item "Perlu tindakan": hanya yang jumlahnya > 0
    $actions = collect([
        ['bad',  $rxBad,   'ONT dengan Rx di luar batas',   'Buka ONT dengan sinyal di bawah -27 atau di atas -8 dBm.', $kpiUrl(['issue' => 'rx', 'state' => null])],
        ['warn', $cpuHigh, 'ONT dengan CPU 80% ke atas',    'Periksa ONT yang beban CPU-nya tinggi.',                  $kpiUrl(['issue' => 'cpu', 'state' => null])],
        ['bad',  $offline, 'ONT tidak online',              'Lihat ONT yang tidak berstatus online.',                  $kpiUrl(['state' => 'offline', 'issue' => null])],
    ])->filter(fn ($a) => $a[1] > 0)->values();
@endphp

<x-layouts.dashboard :title="'ONT Inspector'">
    <style>
        .oi { --g:#00b050; --oi-ok:#2fbf71; --oi-warn:#e0b341; --oi-bad:#e5605c; --oi-trk:#2a2a2a; --oi-line:#262626; --oi-mute:#7d7d7d; font-variant-numeric:tabular-nums; }
        .oi button { font-family:inherit; }
        .oi :focus-visible { outline:2px solid var(--g); outline-offset:2px; border-radius:6px; }
        .oi .oi-card { background:#1c1c1c; border:1px solid #2a2a2a; border-radius:12px; box-shadow:none; }

        /* header halaman */
        .oi-head { display:flex; flex-wrap:wrap; align-items:flex-end; justify-content:space-between; gap:14px; margin-bottom:22px; }
        .oi-crumb { font-size:12px; color:var(--oi-mute); }
        .oi-title { margin:4px 0 0; font-size:24px; font-weight:650; color:#f2f2f2; letter-spacing:-.01em; }
        .oi-sub { margin:5px 0 0; font-size:12.5px; color:var(--oi-mute); }
        .oi-btn { display:inline-flex; align-items:center; padding:8px 13px; border:1px solid #333; border-radius:8px; background:#222; color:#ddd; font-size:12.5px; cursor:pointer; text-decoration:none; list-style:none; }
        .oi-btn:hover { background:#2c2c2c; }
        .oi-btn.primary { background:var(--g); border-color:var(--g); color:#fff; }
        .oi-btn.primary:hover { filter:brightness(1.08); }

        /* KPI strip */
        .oi-strip { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); padding:6px; margin-bottom:14px; }
        .oi-k { display:block; padding:14px 18px; border-radius:9px; color:inherit; text-decoration:none; transition:background .15s; }
        .oi-k:hover { background:#222; }
        .oi-k span { display:flex; align-items:center; font-size:12px; color:var(--oi-mute); }
        .oi-k.active span::before { content:''; width:6px; height:6px; border-radius:50%; background:var(--g); margin-right:7px; }
        .oi-k strong { display:block; margin:6px 0 4px; font-size:24px; font-weight:650; color:#f2f2f2; letter-spacing:-.01em; }
        .oi-k small { font-size:12px; color:var(--oi-mute); }
        .oi-k small em { font-style:normal; font-weight:550; }
        .oi-k em.ok { color:var(--oi-ok); } .oi-k em.warn { color:var(--oi-warn); } .oi-k em.bad { color:var(--oi-bad); }

        /* grid kartu */
        .oi-r1 { display:grid; grid-template-columns:minmax(0,2fr) minmax(280px,1fr); gap:14px; margin-bottom:14px; }
        .oi-r2 { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:14px; margin-bottom:14px; }
        @media (max-width:900px) { .oi-r1 { grid-template-columns:1fr; } }
        .oi-ch { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; padding:18px 20px 0; }
        .oi-ch h3 { margin:0; font-size:13.5px; font-weight:600; color:#f0f0f0; }
        .oi-ch p { margin:3px 0 0; font-size:11.5px; color:var(--oi-mute); }
        .oi-tag { font-size:11.5px; color:var(--g); white-space:nowrap; }
        .oi-pad { padding:16px 20px 20px; }

        /* kontrol */
        .oi-seg { display:inline-flex; gap:2px; flex-wrap:wrap; }
        .oi-seg button { background:transparent; border:0; color:var(--oi-mute); padding:4px 9px; border-radius:7px; font-size:12px; cursor:pointer; }
        .oi-seg button:hover { color:#ddd; }
        .oi-seg button[aria-selected=true] { background:#2a2a2a; color:#fff; }
        .oi-tgl { background:transparent; border:1px solid #333; color:var(--oi-mute); border-radius:7px; padding:3px 9px; font-size:12px; cursor:pointer; }
        .oi-tgl[aria-pressed=true] { background:#2a2a2a; color:#fff; }
        .oi-ctl { display:flex; align-items:center; gap:6px; flex-wrap:wrap; justify-content:flex-end; }
        .oi-link { background:none; border:0; color:var(--g); font-size:12px; cursor:pointer; padding:6px 8px; text-align:left; }
        .oi-chips { display:flex; flex-wrap:wrap; gap:6px; margin-top:12px; }
        .oi-chip { display:inline-flex; gap:6px; align-items:center; padding:3px 9px; border-radius:99px; background:#242424; border:1px solid #333; color:#aaa; font-size:11.5px; cursor:pointer; text-decoration:none; }
        .oi-chip:hover { background:#2d2d2d; color:#fff; }

        /* bar horizontal (dipakai model & peringkat) */
        .oi-bar { height:5px; border-radius:99px; background:var(--oi-trk); overflow:hidden; }
        .oi-bar i { display:block; height:100%; width:0; border-radius:99px; background:linear-gradient(90deg,#0a8f46,var(--g)); transition:width .8s cubic-bezier(.2,.8,.2,1); }
        .oi-bar i.ok { background:linear-gradient(90deg,#1f8f55,var(--oi-ok)); } .oi-bar i.warn { background:linear-gradient(90deg,#a98826,var(--oi-warn)); } .oi-bar i.bad { background:linear-gradient(90deg,#b0403d,var(--oi-bad)); } .oi-bar i.na { background:#555; }

        /* sebaran (histogram) */
        #oi-hist { display:flex; align-items:flex-end; gap:10px; height:220px; padding-top:8px; }
        .oi-col { flex:1; min-width:0; display:flex; flex-direction:column; justify-content:flex-end; height:100%; gap:9px; border-radius:6px; }
        .oi-col .bar { flex:1; display:flex; align-items:flex-end; }
        .oi-col .bar i { display:block; width:100%; height:0; border-radius:4px 4px 1px 1px; transition:height .8s cubic-bezier(.2,.8,.2,1), filter .15s, opacity .15s; }
        .oi-col .bar i.ok { background:linear-gradient(to top,rgba(47,191,113,.38),var(--oi-ok)); }
        .oi-col .bar i.warn { background:linear-gradient(to top,rgba(224,179,65,.38),var(--oi-warn)); }
        .oi-col .bar i.bad { background:linear-gradient(to top,rgba(229,96,92,.38),var(--oi-bad)); }
        .oi-col:hover .bar i, .oi-col:focus-visible .bar i { filter:brightness(1.25); }
        #oi-hist:hover .oi-col:not(:hover) .bar i { opacity:.4; }
        .oi-col span { font-size:10.5px; color:var(--oi-mute); text-align:center; white-space:nowrap; }
        .oi-hsum { margin:14px 0 0; font-size:12px; color:var(--oi-mute); }

        /* donut brand */
        #oi-donut { width:150px; margin:2px auto 14px; }
        #oi-donut svg { width:100%; display:block; overflow:visible; }
        #oi-donut .trk { fill:none; stroke:var(--oi-trk); stroke-width:9; }
        #oi-donut .arc { fill:none; stroke-width:9; cursor:pointer; transition:stroke-dasharray .8s cubic-bezier(.2,.8,.2,1), stroke-dashoffset .8s cubic-bezier(.2,.8,.2,1), stroke-width .15s, opacity .2s; }
        #oi-donut.has-hl .arc { opacity:.25; }
        #oi-donut .arc.hl { opacity:1; stroke-width:11; }
        #oi-donut text { pointer-events:none; }
        #oi-donut .big { fill:#f2f2f2; font-size:15px; font-weight:650; } #oi-donut .sm { fill:#7d7d7d; font-size:6.2px; }
        .oi-legend { display:grid; gap:1px; }
        .oi-leg { display:flex; align-items:center; gap:9px; width:100%; background:transparent; border:0; border-radius:7px; padding:6px 8px; color:#cfcfcf; font-size:12.5px; cursor:pointer; text-align:left; transition:background .12s, opacity .15s; }
        .oi-leg:hover, .oi-leg.hl { background:#232323; }
        .oi-leg i { width:8px; height:8px; border-radius:50%; flex-shrink:0; }
        .oi-leg span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .oi-leg em { margin-left:auto; font-style:normal; color:var(--oi-mute); font-size:12px; }
        .oi-leg b { color:#eee; font-weight:550; min-width:46px; text-align:right; font-size:12px; }
        .oi-leg.off { opacity:.4; } .oi-leg.off span { text-decoration:line-through; }

        /* tipe ONT */
        #oi-models { display:grid; gap:2px; margin-top:8px; }
        .oi-mrow { display:flex; align-items:center; gap:2px; }
        .oi-mmain { flex:1; min-width:0; display:grid; grid-template-columns:minmax(90px,40%) 1fr 46px; align-items:center; gap:14px; background:transparent; border:0; border-radius:8px; padding:9px 8px; color:inherit; cursor:pointer; text-align:left; transition:background .12s; }
        .oi-mmain:hover { background:#232323; }
        .oi-mmain .l { font-size:12.5px; color:#d6d6d6; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .oi-mmain b { font-size:11.5px; font-weight:500; color:var(--oi-mute); text-align:right; }
        .oi-x { background:transparent; border:0; color:#555; font-size:15px; line-height:1; width:22px; height:22px; border-radius:6px; cursor:pointer; opacity:0; transition:opacity .12s; }
        .oi-mrow:hover .oi-x, .oi-x:focus-visible { opacity:1; }
        .oi-x:hover { background:#2d2d2d; color:#ddd; }

        /* peringkat */
        .oi-lb { display:grid; gap:2px; margin-top:6px; }
        .oi-lbrow { display:block; padding:10px 8px; border-radius:8px; color:inherit; text-decoration:none; transition:background .12s; }
        .oi-lbrow:hover { background:#232323; }
        .oi-lbrow .top { display:flex; justify-content:space-between; align-items:baseline; gap:12px; margin-bottom:8px; }
        .oi-lbrow .t { min-width:0; }
        .oi-lbrow .t b { display:block; font-size:13px; font-weight:550; color:#e6e6e6; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        .oi-lbrow .t span { display:block; margin-top:2px; font-size:11.5px; color:var(--oi-mute); }
        .oi-lbrow em { font-style:normal; font-size:12.5px; font-weight:600; white-space:nowrap; }
        .oi-lbrow em.ok { color:var(--oi-ok); } .oi-lbrow em.warn { color:var(--oi-warn); } .oi-lbrow em.bad { color:var(--oi-bad); } .oi-lbrow em.na { color:var(--oi-mute); }
        .oi-lbrow .oi-bar { height:3px; }
        .oi-empty { padding:24px 8px; text-align:center; color:#6f6f6f; font-size:12.5px; }

        /* perlu tindakan */
        .oi-acts { display:grid; gap:4px; margin-top:6px; }
        .oi-act { display:flex; gap:12px; padding:11px 8px; border-radius:8px; color:inherit; text-decoration:none; transition:background .12s; }
        .oi-act:hover { background:#232323; }
        .oi-act i { flex-shrink:0; width:24px; height:24px; border-radius:50%; display:grid; place-items:center; font-style:normal; font-size:12px; font-weight:700; }
        .oi-act i.bad { background:rgba(229,96,92,.16); color:var(--oi-bad); } .oi-act i.warn { background:rgba(224,179,65,.16); color:var(--oi-warn); }
        .oi-act b { display:block; font-size:13px; font-weight:550; color:#e6e6e6; }
        .oi-act span { display:block; margin-top:3px; font-size:11.5px; color:var(--oi-mute); line-height:1.45; }

        /* filter + tabel */
        .oi-filter { display:flex; flex-wrap:wrap; gap:8px; align-items:center; padding:14px 20px; border-bottom:1px solid var(--oi-line); }
        .oi-filter input, .oi-filter select { background:#171717; border:1px solid #2f2f2f; color:#ddd; border-radius:8px; padding:8px 10px; font-size:12.5px; min-width:0; }
        .oi-filter input[type=search] { flex:1; min-width:200px; }
        .oi-cols { position:relative; }
        .oi-cols summary { cursor:pointer; }
        .oi-cols summary::-webkit-details-marker { display:none; }
        .oi-pop { position:absolute; right:0; top:calc(100% + 6px); z-index:20; background:#1b1b1b; border:1px solid #333; border-radius:10px; padding:8px; min-width:170px; display:grid; gap:2px; box-shadow:0 8px 24px rgba(0,0,0,.5); }
        .oi-pop label { display:flex; align-items:center; gap:8px; padding:6px 8px; border-radius:6px; font-size:12.5px; color:#ccc; cursor:pointer; }
        .oi-pop label:hover { background:#262626; }
        .oi-scroll { overflow-x:auto; }
        .oi-table { width:100%; border-collapse:collapse; font-size:12.5px; }
        .oi-table th { text-align:left; padding:11px 20px; color:var(--oi-mute); font-weight:500; font-size:12px; white-space:nowrap; border-bottom:1px solid var(--oi-line); }
        .oi-table th a { color:inherit; text-decoration:none; } .oi-table th a:hover { color:#ddd; }
        .oi-table td { padding:12px 20px; color:#d6d6d6; border-bottom:1px solid var(--oi-line); vertical-align:middle; }
        .oi-table tr:last-child td { border-bottom:0; }
        .oi-table tbody tr { transition:background .12s; }
        .oi-table tbody tr:hover { background:#202020; }
        .oi-table .sub { display:block; margin-top:2px; font-size:11px; color:var(--oi-mute); }
        .oi-table a.name { color:#f0f0f0; text-decoration:none; font-weight:550; } .oi-table a.name:hover { color:var(--g); }
        .oi-remote-form { display:inline-flex; margin-top:5px; }
        .oi-remote-form button { padding:0; border:0; background:none; color:#79d9a2; font-size:11px; cursor:pointer; }
        .oi-remote-form button:hover { color:#b3f0cb; text-decoration:underline; }
        .oi-st { display:inline-flex; align-items:center; gap:7px; color:#cfcfcf; }
        .oi-st i { width:7px; height:7px; border-radius:50%; background:var(--oi-bad); }
        .oi-st.ok i { background:var(--oi-ok); box-shadow:0 0 0 3px rgba(47,191,113,.15); }
        .oi-cell { display:flex; align-items:center; gap:10px; min-width:100px; }
        .oi-cell .oi-bar { flex:1; height:4px; min-width:38px; }
        .oi-cell .oi-bar i { width:var(--w); transition:none; }
        .oi-cell span { min-width:34px; text-align:right; color:#bbb; }
        .oi-rx.ok { color:var(--oi-ok); } .oi-rx.warn { color:var(--oi-warn); } .oi-rx.bad { color:var(--oi-bad); }
        .oi-foot { padding:13px 20px; display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; color:var(--oi-mute); font-size:12px; border-top:1px solid var(--oi-line); }

        /* tooltip */
        .oi-tip { position:fixed; left:0; top:0; z-index:60; pointer-events:none; opacity:0; transition:opacity .12s; background:#111; border:1px solid #3a3a3a; border-radius:8px; padding:7px 10px; font-size:12px; color:#ddd; max-width:260px; line-height:1.5; box-shadow:0 6px 20px rgba(0,0,0,.5); }
        .oi-tip.on { opacity:1; } .oi-tip b { color:#fff; } .oi-tip small { color:#888; }

        @media (prefers-reduced-motion: reduce) { .oi *, .oi-tip { transition:none !important; } }
    </style>

    <div class="oi" id="oi" data-api-url="{{ route('api.v1.ont-inspector.data') }}">
        <div class="oi-head">
            <div>
                <div class="oi-crumb">Tools</div>
                <h1 class="oi-title">ONT Inspector</h1>
                <p class="oi-sub">
                    Ringkasan seluruh ONT dari data terakhir, bukan realtime ·
                    {{ $lastScrape ? 'diperbarui '.\Illuminate\Support\Carbon::parse($lastScrape)->diffForHumans() : 'belum ada data' }}
                </p>
            </div>
            <a href="{{ route('dashboard.ont') }}" class="oi-btn primary">Cek ONT realtime</a>
        </div>

        {{-- ===== KPI strip (klik untuk memfilter tabel) ===== --}}
        <div class="oi-card oi-strip">
            <a class="oi-k {{ !request()->hasAny(['state','issue','vendor','model','q','olt']) ? 'active' : '' }}" href="{{ url()->current() }}#daftar">
                <span>Total ONT</span>
                <strong>{{ number_format($total) }}</strong>
                <small>{{ number_format($vendorStats->count()) }} brand · {{ number_format($modelStats->count()) }} model</small>
            </a>
            <a class="oi-k {{ request('state') === 'online' ? 'active' : '' }}" href="{{ $kpiUrl(['state' => 'online', 'issue' => null]) }}">
                <span>Online</span>
                <strong>{{ number_format($online) }}</strong>
                <small><em class="ok">{{ $pct($online, $total) }}%</em> dari total</small>
            </a>
            <a class="oi-k {{ request('issue') === 'rx' ? 'active' : '' }}" href="{{ $kpiUrl(['issue' => 'rx', 'state' => null]) }}">
                <span>Rx di luar batas</span>
                <strong>{{ number_format($rxBad) }}</strong>
                <small><em class="{{ $rxBad > 0 ? 'bad' : 'ok' }}">{{ $pct($rxBad, $total) }}%</em> dari total</small>
            </a>
            <a class="oi-k {{ request('issue') === 'cpu' ? 'active' : '' }}" href="{{ $kpiUrl(['issue' => 'cpu', 'state' => null]) }}">
                <span>CPU 80% ke atas</span>
                <strong>{{ number_format($cpuHigh) }}</strong>
                <small><em class="{{ $cpuHigh > 0 ? 'warn' : 'ok' }}">{{ $pct($cpuHigh, $total) }}%</em> dari total</small>
            </a>
        </div>

        {{-- ===== Sebaran + brand ===== --}}
        <div class="oi-r1">
            <section class="oi-card">
                <div class="oi-ch">
                    <div><h3>Sebaran nilai</h3><p>Jumlah ONT per rentang, warna mengikuti zona</p></div>
                    <div class="oi-ctl">
                        <div class="oi-seg" id="oi-htabs" role="tablist" aria-label="Metrik"></div>
                        <button type="button" class="oi-tgl" id="oi-log" aria-pressed="false" title="Skala log memperjelas batang yang kecil">Log</button>
                    </div>
                </div>
                <div class="oi-pad">
                    <div id="oi-hist"></div>
                    <p class="oi-hsum" id="oi-hsum"></p>
                </div>
            </section>

            <section class="oi-card">
                <div class="oi-ch"><div><h3>Brand ONT</h3><p>Klik legenda untuk sembunyikan, klik irisan untuk filter</p></div></div>
                <div class="oi-pad">
                    <div id="oi-donut"></div>
                    <div class="oi-legend" id="oi-legend"></div>
                </div>
            </section>
        </div>

        {{-- ===== Tipe, peringkat, tindakan ===== --}}
        <div class="oi-r2">
            <section class="oi-card">
                <div class="oi-ch">
                    <div><h3>Tipe ONT</h3><p>Paling banyak dipakai</p></div>
                    <div class="oi-seg" id="oi-mtop" role="tablist" aria-label="Jumlah tipe"></div>
                </div>
                <div class="oi-pad">
                    <div id="oi-models"></div>
                    <div class="oi-chips" id="oi-mchips"></div>
                </div>
            </section>

            <section class="oi-card">
                <div class="oi-ch">
                    <div><h3>Peringkat ONT</h3><p>Klik untuk membuka detail</p></div>
                    <div class="oi-seg" id="oi-bn" role="tablist" aria-label="Jumlah"></div>
                </div>
                <div class="oi-pad">
                    <div class="oi-seg" id="oi-btabs" role="tablist" aria-label="Peringkat"></div>
                    <div class="oi-lb" id="oi-board"></div>
                </div>
            </section>

            <section class="oi-card">
                <div class="oi-ch">
                    <div><h3>Perlu tindakan</h3><p>Hal yang perlu diperiksa</p></div>
                    <span class="oi-tag">Action</span>
                </div>
                <div class="oi-pad">
                    <div class="oi-acts">
                        @forelse($actions as [$cls, $count, $title, $desc, $url])
                            <a class="oi-act" href="{{ $url }}">
                                <i class="{{ $cls }}">!</i>
                                <div><b>{{ number_format($count) }} {{ $title }}</b><span>{{ $desc }}</span></div>
                            </a>
                        @empty
                            <div class="oi-empty">Semua ONT dalam kondisi baik. Tidak ada yang perlu ditindak.</div>
                        @endforelse
                    </div>
                </div>
            </section>
        </div>

        {{-- ===== Daftar ONT ===== --}}
        <section class="oi-card" id="daftar">
            <div class="oi-ch"><div><h3>Daftar ONT</h3><p>Urutkan lewat judul kolom, atau atur kolom yang tampil</p></div></div>
            <p id="oi-error" role="alert" hidden style="padding:0 20px;color:#e5605c"></p>

            <form method="GET" class="oi-filter" style="margin-top:14px;">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama, ID pelanggan, serial, atau IP" aria-label="Cari ONT">
                <select name="vendor" aria-label="Brand">
                    <option value="">Semua brand</option>
                    @foreach($vendorOptions as $opt)
                        <option value="{{ $opt }}" @selected(request('vendor') === $opt)>{{ $opt }}</option>
                    @endforeach
                </select>
                <select name="olt" aria-label="OLT">
                    <option value="">Semua OLT</option>
                    @foreach($oltOptions as $id => $name)
                        <option value="{{ $id }}" @selected((string) request('olt') === (string) $id)>{{ $name }}</option>
                    @endforeach
                </select>
                <select name="state" aria-label="Status">
                    <option value="">Semua status</option>
                    <option value="online" @selected(request('state') === 'online')>Online</option>
                    <option value="offline" @selected(request('state') === 'offline')>Tidak online</option>
                </select>
                <select name="issue" aria-label="Kondisi">
                    <option value="">Semua kondisi</option>
                    <option value="rx" @selected(request('issue') === 'rx')>Rx di luar batas</option>
                    <option value="cpu" @selected(request('issue') === 'cpu')>CPU 80% ke atas</option>
                </select>
                <input type="hidden" name="model" value="{{ request('model') }}">
                @if(request()->filled('model'))
                    <a class="oi-chip" href="{{ request()->fullUrlWithQuery(['model' => null, 'page' => null]) }}#daftar" title="Hapus filter model">Model: {{ request('model') }} ✕</a>
                @endif
                <button class="oi-btn primary" type="submit">Terapkan</button>
                @if(request()->hasAny(['q','vendor','olt','state','issue','model']))
                    <a class="oi-btn" href="{{ url()->current() }}#daftar">Reset</a>
                @endif

                <details class="oi-cols" style="margin-left:auto;">
                    <summary class="oi-btn">Kolom</summary>
                    <div class="oi-pop">
                        @foreach($columns as $key => $label)
                            <label><input type="checkbox" data-colchk="{{ $key }}" checked> {{ $label }}</label>
                        @endforeach
                    </div>
                </details>
            </form>

            <div class="oi-scroll">
                <table class="oi-table" id="oi-table">
                    <thead>
                    <tr>
                        <th><a data-sort="customer_name" href="{{ $sortUrl('customer_name') }}">Pelanggan <span class="oi-sort-mark">{{ $sortMark('customer_name') }}</span></a></th>
                        <th data-col="olt">OLT / Posisi</th>
                        <th data-col="brand"><a data-sort="ont_vendor" href="{{ $sortUrl('ont_vendor') }}">Brand / Model <span class="oi-sort-mark">{{ $sortMark('ont_vendor') }}</span></a></th>
                        <th data-col="state"><a data-sort="run_state" href="{{ $sortUrl('run_state') }}">Status <span class="oi-sort-mark">{{ $sortMark('run_state') }}</span></a></th>
                        <th data-col="rx"><a data-sort="ont_rx_power_dbm" href="{{ $sortUrl('ont_rx_power_dbm') }}">Rx <span class="oi-sort-mark">{{ $sortMark('ont_rx_power_dbm') }}</span></a></th>
                        <th data-col="cpu"><a data-sort="cpu_percent" href="{{ $sortUrl('cpu_percent') }}">CPU <span class="oi-sort-mark">{{ $sortMark('cpu_percent') }}</span></a></th>
                        <th data-col="mem"><a data-sort="memory_percent" href="{{ $sortUrl('memory_percent') }}">Memory <span class="oi-sort-mark">{{ $sortMark('memory_percent') }}</span></a></th>
                        <th data-col="temp"><a data-sort="temperature_c" href="{{ $sortUrl('temperature_c') }}">Suhu <span class="oi-sort-mark">{{ $sortMark('temperature_c') }}</span></a></th>
                        <th data-col="upd"><a data-sort="last_scraped_at" href="{{ $sortUrl('last_scraped_at') }}">Diperbarui <span class="oi-sort-mark">{{ $sortMark('last_scraped_at') }}</span></a></th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($onts as $o)
                        @php $isOn = strtolower((string) $o->run_state) === 'online'; @endphp
                        <tr>
                            <td>
                                <a class="name" href="{{ $detail($o) }}">{{ $o->customer_name ?: ($o->serial_text ?: $o->serial_number) }}</a>
                                <span class="sub">{{ $nz($o->customer_id, $o->serial_number) }}</span>
                                @if($canRemote && filled($o->wan_ip_address))
                                    <span class="sub">WAN: {{ $o->wan_ip_address }}</span>
                                    @if($remote = $remoteUrl($o))
                                        <form class="oi-remote-form" action="{{ $remote }}" method="POST" target="_blank" rel="noopener">
                                            @csrf
                                            <button type="submit">Remote ↗</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                            <td data-col="olt">
                                {{ $o->olt?->name ?? '—' }}
                                <span class="sub">{{ $o->frame }}/{{ $o->slot }}/{{ $o->port }} · ID {{ $o->ont_id }}</span>
                                @if(filled($o->port_description))
                                    <span class="sub">Port: {{ $o->port_description }}</span>
                                @endif
                            </td>
                            <td data-col="brand">{{ $nz($o->ont_vendor, '—') }}<span class="sub">{{ $nz($o->ont_model, '—') }}</span></td>
                            <td data-col="state"><span class="oi-st {{ $isOn ? 'ok' : '' }}"><i></i>{{ $o->run_state ?? '-' }}</span></td>
                            <td data-col="rx"><span class="oi-rx {{ $rxCls($o->ont_rx_power_dbm) }}">{{ filled($o->ont_rx_power_dbm) ? $o->ont_rx_power_dbm.' dBm' : '—' }}</span></td>
                            <td data-col="cpu">
                                @if(is_null($o->cpu_percent)) — @else
                                    <div class="oi-cell"><div class="oi-bar"><i class="{{ $level($o->cpu_percent) }}" style="--w:{{ min(100, (float) $o->cpu_percent) }}%"></i></div><span>{{ $o->cpu_percent }}%</span></div>
                                @endif
                            </td>
                            <td data-col="mem">
                                @if(is_null($o->memory_percent)) — @else
                                    <div class="oi-cell"><div class="oi-bar"><i class="{{ $level($o->memory_percent) }}" style="--w:{{ min(100, (float) $o->memory_percent) }}%"></i></div><span>{{ $o->memory_percent }}%</span></div>
                                @endif
                            </td>
                            <td data-col="temp">{{ filled($o->temperature_c) ? $o->temperature_c.' °C' : '—' }}</td>
                            <td data-col="upd">{{ $o->last_scraped_at?->diffForHumans() ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><div class="oi-empty">Tidak ada ONT yang cocok dengan filter ini. Ubah atau reset filter.</div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="oi-foot">
                <span>Menampilkan {{ $onts->firstItem() ?? 0 }}–{{ $onts->lastItem() ?? 0 }} dari {{ number_format($onts->total()) }} ONT</span>
                <div>{{ $onts->onEachSide(1)->links() }}</div>
            </div>
        </section>
    </div>

    <div class="oi-tip" id="oi-tip" role="tooltip"></div>

    <script>
        window.OI = @json($payload);
        (function () {
            const D = window.OI, root = document.getElementById('oi'), tip = document.getElementById('oi-tip');
            const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const $ = (s, r) => (r || root).querySelector(s);
            const esc = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
            const fmt = n => Number(n).toLocaleString('id-ID');
            const pc = (n, d) => d > 0 ? (Math.round(n / d * 1000) / 10).toLocaleString('id-ID') + '%' : '0%';
            const store = {
                get(k, d) { try { const v = localStorage.getItem('oi.' + k); return v === null ? d : JSON.parse(v); } catch (e) { return d; } },
                set(k, v) { try { localStorage.setItem('oi.' + k, JSON.stringify(v)); } catch (e) {} }
            };
            const later = fn => reduce ? fn() : requestAnimationFrame(() => requestAnimationFrame(fn));

            // ---- tooltip ----
            function moveTip(e) {
                const w = tip.offsetWidth, h = tip.offsetHeight;
                let x = e.clientX + 14, y = e.clientY + 14;
                if (x + w > innerWidth - 8) x = e.clientX - w - 14;
                if (y + h > innerHeight - 8) y = e.clientY - h - 14;
                tip.style.transform = 'translate(' + Math.max(8, x) + 'px,' + Math.max(8, y) + 'px)';
            }
            function showTip(html, e) { tip.innerHTML = html; tip.classList.add('on'); moveTip(e); }
            function hideTip() { tip.classList.remove('on'); }
            function bindTip(el, htmlFn) {
                el.addEventListener('mouseenter', e => showTip(htmlFn(), e));
                el.addEventListener('mousemove', moveTip);
                el.addEventListener('mouseleave', hideTip);
                el.addEventListener('focus', () => { const r = el.getBoundingClientRect(); showTip(htmlFn(), {clientX: r.left + r.width / 2, clientY: r.top}); });
                el.addEventListener('blur', hideTip);
            }

            // ---- komponen kecil ----
            function seg(el, opts, cur, cb) {
                el.innerHTML = opts.map(o => '<button type="button" role="tab" data-k="' + o.k + '" aria-selected="' + (String(o.k) === String(cur)) + '">' + o.l + '</button>').join('');
                el.onclick = e => {
                    const b = e.target.closest('button'); if (!b) return;
                    el.querySelectorAll('button').forEach(x => x.setAttribute('aria-selected', x === b));
                    cb(b.dataset.k);
                };
            }
            function go(params) {
                const u = new URL(location.href);
                Object.keys(params).forEach(k => params[k] == null ? u.searchParams.delete(k) : u.searchParams.set(k, params[k]));
                u.searchParams.delete('page'); u.hash = 'daftar'; loadList(u);
            }

            // ================= DONUT BRAND =================
            const NS = 'http://www.w3.org/2000/svg', C = 2 * Math.PI * 38, GAP = 1.8;
            const dn = $('#oi-donut'), lg = $('#oi-legend');
            let hiddenV = new Set(store.get('hv', [])), hov = null;
            dn.innerHTML = '<svg viewBox="0 0 100 100" role="img" aria-label="Distribusi brand ONT"><circle class="trk" cx="50" cy="50" r="38"/><g transform="rotate(-90 50 50)"></g><text class="big" x="50" y="49" text-anchor="middle"></text><text class="sm" x="50" y="60" text-anchor="middle"></text></svg>';
            const g = $('g', dn), tBig = $('.big', dn), tSm = $('.sm', dn);
            const visTotal = () => D.vendors.reduce((s, i) => hiddenV.has(i.label) ? s : s + i.count, 0);
            const arcs = D.vendors.map((it, i) => {
                const c = document.createElementNS(NS, 'circle');
                ['cx', 'cy'].forEach(a => c.setAttribute(a, 50)); c.setAttribute('r', 38);
                c.setAttribute('class', 'arc'); c.setAttribute('stroke', it.color); c.setAttribute('tabindex', 0);
                c.setAttribute('aria-label', it.label); c.style.strokeDasharray = '0 ' + C; c.style.strokeDashoffset = 0;
                g.appendChild(c);
                const tipHtml = () => '<b>' + esc(it.label) + '</b><br>' + fmt(it.count) + ' ONT · ' + pc(it.count, visTotal()) + (it.filter ? '<br><small>Klik untuk filter tabel</small>' : '');
                c.addEventListener('mouseenter', e => { hl(i); showTip(tipHtml(), e); });
                c.addEventListener('mousemove', moveTip);
                c.addEventListener('mouseleave', () => { hl(null); hideTip(); });
                c.addEventListener('focus', () => hl(i)); c.addEventListener('blur', () => hl(null));
                const act = () => it.filter && go({vendor: it.filter, model: null});
                c.addEventListener('click', act);
                c.addEventListener('keydown', e => { if (e.key === 'Enter') act(); });
                return c;
            });
            function center() {
                const t = visTotal();
                if (hov !== null && !hiddenV.has(D.vendors[hov].label)) {
                    const it = D.vendors[hov];
                    tBig.textContent = pc(it.count, t);
                    tSm.textContent = it.label.length > 16 ? it.label.slice(0, 15) + '…' : it.label;
                } else { tBig.textContent = fmt(t); tSm.textContent = 'ONT'; }
            }
            function hl(i) {
                hov = i;
                arcs.forEach((c, k) => c.classList.toggle('hl', k === i));
                dn.classList.toggle('has-hl', i !== null);
                lg.querySelectorAll('.oi-leg').forEach((b, k) => b.classList.toggle('hl', k === i));
                center();
            }
            function legend() {
                const t = visTotal();
                lg.innerHTML = D.vendors.map((it, i) => {
                    const h = hiddenV.has(it.label);
                    return '<button type="button" class="oi-leg' + (h ? ' off' : '') + '" data-i="' + i + '" aria-pressed="' + (!h) + '"><i style="background:' + it.color + '"></i><span>' + esc(it.label) + '</span><em>' + fmt(it.count) + '</em><b>' + (h ? '—' : pc(it.count, t)) + '</b></button>';
                }).join('') + (hiddenV.size ? '<button type="button" class="oi-link" data-reset>Tampilkan semua</button>' : '');
            }
            function paintDonut() {
                const t = visTotal(), many = D.vendors.filter(i => !hiddenV.has(i.label)).length > 1; let acc = 0;
                D.vendors.forEach((it, i) => {
                    const hid = hiddenV.has(it.label), full = (hid || !t) ? 0 : C * it.count / t;
                    const len = Math.max(0, full - (many ? GAP : 0));
                    arcs[i].style.strokeDasharray = len + ' ' + (C - len);
                    arcs[i].style.strokeDashoffset = -acc; acc += full;
                    arcs[i].style.pointerEvents = hid ? 'none' : 'auto';
                });
                legend(); center();
            }
            lg.addEventListener('click', e => {
                if (e.target.closest('[data-reset]')) hiddenV.clear();
                else {
                    const b = e.target.closest('.oi-leg'); if (!b) return;
                    const l = D.vendors[+b.dataset.i].label;
                    hiddenV.has(l) ? hiddenV.delete(l) : hiddenV.add(l);
                }
                store.set('hv', [...hiddenV]); hov = null; dn.classList.remove('has-hl'); paintDonut();
            });
            lg.addEventListener('mouseover', e => { const b = e.target.closest('.oi-leg'); if (b && !b.classList.contains('off')) hl(+b.dataset.i); });
            lg.addEventListener('mouseleave', () => hl(null));
            legend(); center(); later(paintDonut);

            // ================= TIPE ONT =================
            const mb = $('#oi-models'), mc = $('#oi-mchips');
            let hiddenM = new Set(store.get('hm', [])), mTop = +store.get('mtop', 5);
            function paintModels() {
                const list = D.models.filter(m => !hiddenM.has(m.label)).slice(0, mTop);
                const max = Math.max(1, ...list.map(m => m.count));
                mb.innerHTML = list.length ? list.map(m => '<div class="oi-mrow" data-i="' + D.models.indexOf(m) + '"><button type="button" class="oi-mmain"><span class="l">' + esc(m.label) + '</span><span class="oi-bar"><i></i></span><b>' + pc(m.count, D.total) + '</b></button><button type="button" class="oi-x" title="Sembunyikan" aria-label="Sembunyikan ' + esc(m.label) + '">×</button></div>').join('') : '<div class="oi-empty">Belum ada data.</div>';
                mb.querySelectorAll('.oi-mrow').forEach((row, k) => {
                    const m = list[k];
                    bindTip($('.oi-mmain', row), () => '<b>' + esc(m.label) + '</b><br>' + fmt(m.count) + ' ONT · ' + pc(m.count, D.total) + '<br><small>Klik untuk filter tabel</small>');
                });
                mc.innerHTML = [...hiddenM].map(l => '<button type="button" class="oi-chip" data-l="' + esc(l) + '" title="Tampilkan lagi">' + esc(l) + ' ✕</button>').join('');
                later(() => mb.querySelectorAll('.oi-bar i').forEach((el, k) => el.style.width = (list[k].count / max * 100) + '%'));
            }
            mb.addEventListener('click', e => {
                const row = e.target.closest('.oi-mrow'); if (!row) return;
                const m = D.models[+row.dataset.i];
                if (e.target.closest('.oi-x')) { hiddenM.add(m.label); store.set('hm', [...hiddenM]); hideTip(); paintModels(); }
                else if (m.vendor || m.model) go({vendor: m.vendor || null, model: m.model || null});
            });
            mc.addEventListener('click', e => {
                const b = e.target.closest('.oi-chip'); if (!b) return;
                hiddenM.delete(b.dataset.l); store.set('hm', [...hiddenM]); paintModels();
            });
            seg($('#oi-mtop'), [{k: 5, l: '5'}, {k: 8, l: '8'}, {k: 15, l: '15'}], mTop, k => { mTop = +k; store.set('mtop', mTop); paintModels(); });
            paintModels();

            // ================= SEBARAN (HISTOGRAM) =================
            const lv = v => v >= 90 ? 'bad' : (v >= 70 ? 'warn' : 'ok');
            const META = {
                rx:   {l: 'Rx', t: 'ONT Rx Power (dBm)', lvl: v => (v < -27 || v > -8) ? 'bad' : (v < -25 ? 'warn' : 'ok')},
                cpu:  {l: 'CPU', t: 'CPU (%)', lvl: lv},
                mem:  {l: 'Memory', t: 'Memory (%)', lvl: lv},
                temp: {l: 'Suhu', t: 'Suhu (°C)', lvl: v => v >= 80 ? 'bad' : (v >= 65 ? 'warn' : 'ok')}
            };
            const rep = b => b.lo === null ? b.hi - 1 : (b.hi === null ? b.lo + 0.1 : b.lo);
            const hb = $('#oi-hist'), hs = $('#oi-hsum'), logBtn = $('#oi-log');
            let hk = store.get('hk', 'rx'), logS = !!store.get('log', false);
            if (!META[hk]) hk = 'rx';
            function paintHist() {
                const rows = D.hist[hk] || [], f = logS ? (n => Math.log10(n + 1)) : (n => n);
                const tot = rows.reduce((s, b) => s + b.count, 0), max = Math.max(1, ...rows.map(b => f(b.count)));
                const cls = rows.map(b => META[hk].lvl(rep(b)));
                hb.innerHTML = rows.map((b, i) => '<div class="oi-col" tabindex="0" data-i="' + i + '"><div class="bar"><i class="' + cls[i] + '"></i></div><span>' + esc(b.label) + '</span></div>').join('');
                const bad = rows.reduce((s, b, i) => cls[i] === 'bad' ? s + b.count : s, 0);
                hs.textContent = tot ? META[hk].t + ': ' + fmt(tot) + ' ONT terukur, ' + fmt(bad) + ' (' + pc(bad, tot) + ') di zona bahaya.' : 'Belum ada data ' + META[hk].t + '.';
                hb.querySelectorAll('.oi-col').forEach((col, i) => {
                    const b = rows[i];
                    bindTip(col, () => '<b>' + esc(b.label) + '</b><br>' + fmt(b.count) + ' ONT · ' + pc(b.count, tot));
                });
                later(() => hb.querySelectorAll('.bar i').forEach((el, i) => {
                    el.style.height = (f(rows[i].count) / max * 100) + '%';
                    el.style.minHeight = rows[i].count ? '3px' : '0';
                }));
            }
            seg($('#oi-htabs'), Object.keys(META).map(k => ({k: k, l: META[k].l})), hk, k => { hk = k; store.set('hk', k); paintHist(); });
            logBtn.setAttribute('aria-pressed', logS);
            logBtn.addEventListener('click', () => { logS = !logS; logBtn.setAttribute('aria-pressed', logS); store.set('log', logS); paintHist(); });
            paintHist();

            // ================= PERINGKAT =================
            const bd = $('#oi-board');
            let bk = store.get('bk', 'cpu'), bn = +store.get('bn', 5);
            if (!D.boards[bk]) bk = 'cpu';
            function paintBoard() {
                const rows = (D.boards[bk] || []).slice(0, bn);
                bd.innerHTML = rows.length ? rows.map(r => '<a class="oi-lbrow" href="' + esc(r.url) + '"><div class="top"><div class="t"><b>' + esc(r.name) + '</b><span>' + esc(r.sub) + '</span></div><em class="' + r.lvl + '">' + esc(r.val) + '</em></div><div class="oi-bar"><i class="' + r.lvl + '"></i></div></a>').join('') : '<div class="oi-empty">Belum ada data.</div>';
                later(() => bd.querySelectorAll('.oi-bar i').forEach((el, i) => el.style.width = rows[i].pct + '%'));
            }
            seg($('#oi-btabs'), [{k: 'cpu', l: 'CPU'}, {k: 'mem', l: 'Memory'}, {k: 'rx', l: 'Rx lemah'}, {k: 'temp', l: 'Suhu'}], bk, k => { bk = k; store.set('bk', k); paintBoard(); });
            seg($('#oi-bn'), [{k: 5, l: '5'}, {k: 10, l: '10'}], bn, k => { bn = +k; store.set('bn', bn); paintBoard(); });
            paintBoard();

            // ================= KOLOM TABEL =================
            const tbl = $('#oi-table'), cols = store.get('cols', {});
            const form = $('.oi-filter'), body = $('tbody', tbl), foot = $('.oi-foot');
            const error = $('#oi-error');
            let listRequest = 0;

            function updateUrl(url, push = true) {
                url.hash = 'daftar';
                if (push) history.pushState({}, '', url);
                else history.replaceState({}, '', url);
            }

            function cell(text, col) {
                const td = document.createElement('td');
                if (col) td.dataset.col = col;
                td.textContent = text == null || text === '' ? '—' : text;
                return td;
            }

            function meterCell(value, col) {
                const td = document.createElement('td');
                td.dataset.col = col;
                if (value == null) {
                    td.textContent = '—';
                    return td;
                }
                const amount = Number(value);
                const level = amount >= 90 ? 'bad' : (amount >= 70 ? 'warn' : 'ok');
                const wrapper = document.createElement('div');
                wrapper.className = 'oi-cell';
                const bar = document.createElement('div');
                bar.className = 'oi-bar';
                const fill = document.createElement('i');
                fill.className = level;
                fill.style.setProperty('--w', Math.min(100, amount) + '%');
                bar.appendChild(fill);
                const label = document.createElement('span');
                label.textContent = amount + '%';
                wrapper.append(bar, label);
                td.appendChild(wrapper);
                return td;
            }

            function renderRows(rows) {
                body.replaceChildren();
                if (!rows.length) {
                    const tr = document.createElement('tr');
                    const td = document.createElement('td');
                    td.colSpan = 9;
                    td.innerHTML = '<div class="oi-empty">Tidak ada ONT yang cocok dengan filter ini. Ubah atau reset filter.</div>';
                    tr.appendChild(td);
                    body.appendChild(tr);
                    return;
                }

                rows.forEach(row => {
                    const tr = document.createElement('tr');
                    const nameCell = document.createElement('td');
                    const link = document.createElement('a');
                    link.className = 'name';
                    link.href = row.detail_url;
                    link.textContent = row.name || '—';
                    const customer = document.createElement('span');
                    customer.className = 'sub';
                    customer.textContent = row.customer_id || '—';
                    nameCell.append(link, customer);
                    if (row.wan_ip_address) {
                        const wan = document.createElement('span');
                        wan.className = 'sub';
                        wan.textContent = 'WAN: ' + row.wan_ip_address;
                        nameCell.appendChild(wan);
                    }
                    if (row.remote_url) {
                        const form = document.createElement('form');
                        form.className = 'oi-remote-form';
                        form.action = row.remote_url;
                        form.method = 'POST';
                        form.target = '_blank';
                        form.rel = 'noopener';
                        const token = document.querySelector('meta[name="csrf-token"]')?.content;
                        if (token) {
                            const csrf = document.createElement('input');
                            csrf.type = 'hidden';
                            csrf.name = '_token';
                            csrf.value = token;
                            form.appendChild(csrf);
                        }
                        const remote = document.createElement('button');
                        remote.type = 'submit';
                        remote.textContent = 'Remote ↗';
                        form.appendChild(remote);
                        nameCell.appendChild(form);
                    }
                    tr.appendChild(nameCell);

                    const oltCell = cell(row.olt_name, 'olt');
                    const position = document.createElement('span');
                    position.className = 'sub';
                    position.textContent = [row.frame, row.slot, row.port].join('/') + ' · ID ' + (row.ont_id ?? '—');
                    oltCell.appendChild(position);
                    if (row.port_description) {
                        const description = document.createElement('span');
                        description.className = 'sub';
                        description.textContent = 'Port: ' + row.port_description;
                        oltCell.appendChild(description);
                    }
                    tr.appendChild(oltCell);

                    const brandCell = cell(row.vendor, 'brand');
                    const model = document.createElement('span');
                    model.className = 'sub';
                    model.textContent = row.model || '—';
                    brandCell.appendChild(model);
                    tr.appendChild(brandCell);

                    const stateCell = document.createElement('td');
                    stateCell.dataset.col = 'state';
                    const state = document.createElement('span');
                    state.className = 'oi-st' + (String(row.run_state || '').toLowerCase() === 'online' ? ' ok' : '');
                    const dot = document.createElement('i');
                    state.append(dot, document.createTextNode(row.run_state || '-'));
                    stateCell.appendChild(state);
                    tr.appendChild(stateCell);

                    const rxCell = document.createElement('td');
                    rxCell.dataset.col = 'rx';
                    const rxText = document.createElement('span');
                    const rx = row.rx == null ? null : Number(row.rx);
                    const rxClass = rx === null ? 'na' : ((rx < -27 || rx > -8) ? 'bad' : (rx < -25 ? 'warn' : 'ok'));
                    rxText.className = 'oi-rx ' + rxClass;
                    rxText.textContent = rx === null ? '—' : rx + ' dBm';
                    rxCell.appendChild(rxText);
                    tr.appendChild(rxCell);
                    tr.append(meterCell(row.cpu, 'cpu'), meterCell(row.memory, 'mem'));
                    tr.appendChild(cell(row.temperature == null ? null : row.temperature + ' °C', 'temp'));
                    tr.appendChild(cell(row.updated, 'upd'));
                    body.appendChild(tr);
                });
            }

            function makePageLink(label, page, current, disabled) {
                const a = document.createElement('a');
                const url = new URL(location.href);
                url.searchParams.set('page', page);
                url.hash = 'daftar';
                a.href = url.toString();
                a.textContent = label;
                a.setAttribute('aria-label', label);
                if (disabled) a.setAttribute('aria-disabled', 'true');
                if (page === current) a.setAttribute('aria-current', 'page');
                return a;
            }

            function renderPagination(meta) {
                const count = document.createElement('span');
                count.textContent = 'Menampilkan ' + (meta.from || 0) + '–' + (meta.to || 0) + ' dari ' + fmt(meta.total) + ' ONT';
                const nav = document.createElement('nav');
                nav.setAttribute('aria-label', 'Pagination');
                nav.appendChild(makePageLink('‹', Math.max(1, meta.current_page - 1), meta.current_page, meta.current_page <= 1));
                const pages = new Set([1, meta.last_page]);
                for (let page = Math.max(1, meta.current_page - 1); page <= Math.min(meta.last_page, meta.current_page + 1); page++) pages.add(page);
                let previous = 0;
                [...pages].sort((a, b) => a - b).forEach(page => {
                    if (previous && page - previous > 1) nav.appendChild(document.createTextNode(' … '));
                    nav.appendChild(makePageLink(String(page), page, meta.current_page, false));
                    previous = page;
                });
                nav.appendChild(makePageLink('›', Math.min(meta.last_page, meta.current_page + 1), meta.current_page, meta.current_page >= meta.last_page));
                foot.replaceChildren(count, nav);
            }

            function updateSortLinks(url) {
                const sort = url.searchParams.get('sort') || 'cpu_percent';
                const dir = url.searchParams.get('dir') || 'desc';
                root.querySelectorAll('a[data-sort]').forEach(link => {
                    const next = new URL(url);
                    const column = link.dataset.sort;
                    next.searchParams.set('sort', column);
                    next.searchParams.set('dir', sort === column && dir === 'desc' ? 'asc' : 'desc');
                    next.searchParams.delete('page');
                    next.hash = 'daftar';
                    link.href = next.toString();
                    link.querySelector('.oi-sort-mark').textContent = sort === column ? (dir === 'desc' ? '▾' : '▴') : '';
                });
            }

            function syncForm(url) {
                form.querySelectorAll('[name]').forEach(input => {
                    if (input.type === 'hidden' && input.name === 'model') {
                        input.value = url.searchParams.get('model') || '';
                    } else if (input.name !== 'model') {
                        input.value = url.searchParams.get(input.name) || '';
                    }
                });
            }

            async function loadList(url, push = true) {
                updateUrl(new URL(url), push);
                syncForm(url);
                updateSortLinks(url);
                const requestId = ++listRequest;
                error.hidden = true;
                const endpoint = new URL(root.dataset.apiUrl);
                endpoint.search = url.search;
                try {
                    const response = await fetch(endpoint, {headers: {'Accept': 'application/json'}});
                    if (!response.ok) throw new Error('HTTP ' + response.status);
                    const result = await response.json();
                    if (requestId !== listRequest) return;
                    renderRows(result.data);
                    renderPagination(result.meta);
                } catch (e) {
                    if (requestId !== listRequest) return;
                    error.textContent = 'Gagal memuat daftar ONT. Silakan coba lagi.';
                    error.hidden = false;
                    console.error('ONT Inspector API request failed:', e);
                }
            }

            form.addEventListener('submit', event => {
                event.preventDefault();
                const url = new URL(location.href);
                url.search = new URLSearchParams(new FormData(form)).toString();
                url.searchParams.delete('page');
                loadList(url);
            });
            tbl.querySelector('thead').addEventListener('click', event => {
                const link = event.target.closest('a[data-sort]');
                if (!link) return;
                event.preventDefault();
                loadList(new URL(link.href));
            });
            foot.addEventListener('click', event => {
                const link = event.target.closest('a[href]');
                if (!link || link.getAttribute('aria-disabled') === 'true') {
                    if (link) event.preventDefault();
                    return;
                }
                event.preventDefault();
                loadList(new URL(link.href));
            });
            window.addEventListener('popstate', () => loadList(new URL(location.href), false));

            function applyCol(k, on) { tbl.querySelectorAll('[data-col="' + k + '"]').forEach(c => c.style.display = on ? '' : 'none'); }
            root.querySelectorAll('[data-colchk]').forEach(cb => {
                const k = cb.dataset.colchk; cb.checked = cols[k] !== false; applyCol(k, cb.checked);
                cb.addEventListener('change', () => { cols[k] = cb.checked; store.set('cols', cols); applyCol(k, cb.checked); });
            });
            document.addEventListener('click', e => { const d = $('.oi-cols'); if (d && d.open && !d.contains(e.target)) d.open = false; });
        })();
    </script>
</x-layouts.dashboard>
