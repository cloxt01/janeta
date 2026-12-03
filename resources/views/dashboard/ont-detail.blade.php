@php
    $rx = $ont->ont_rx_power_dbm;
    $rxClass = is_null($rx) ? '' : (($rx < -27 || $rx > -8) ? 'bad' : ($rx < -25 ? 'warn' : 'ok'));
    $rxLabel = ['ok' => 'Normal', 'warn' => 'Mendekati batas', 'bad' => 'Di luar batas', '' => 'Tidak ada data'][$rxClass];
    $online = strtolower((string) $ont->run_state) === 'online';
    $v = fn ($val, $suffix = '') => filled($val) ? $val.$suffix : '—';

    // ---------- helper visual ----------
    // Donut: $pct 0-100, $cls ok|warn|bad
    $donut = function ($val, string $label, string $unit = '%') {
        if (is_null($val)) { $pct = 0; $cls = 'na'; $txt = '—'; }
        else {
            $pct = max(0, min(100, (float) $val));
            $cls = $pct >= 90 ? 'bad' : ($pct >= 70 ? 'warn' : 'ok');
            $txt = rtrim(rtrim(number_format((float) $val, 1), '0'), '.').$unit;
        }
        $c = 2 * M_PI * 38;
        $dash = round($c * $pct / 100, 2);
        return '<div class="od-donut '.$cls.'"><svg viewBox="0 0 100 100" role="img" aria-label="'.e($label).' '.e($txt).'">'
            .'<circle class="trk" cx="50" cy="50" r="38"/>'
            .'<circle class="val" cx="50" cy="50" r="38" stroke-dasharray="'.$dash.' '.round($c, 2).'" transform="rotate(-90 50 50)"/>'
            .'<text x="50" y="55" text-anchor="middle">'.e($txt).'</text></svg><span>'.e($label).'</span></div>';
    };

    // Range bar: zones = [[from,to,class],...]
    $range = function ($val, $min, $max, array $zones, string $label, string $unit) {
        $p = fn ($x) => max(0, min(100, ($x - $min) / ($max - $min) * 100));
        $seg = '';
        foreach ($zones as [$a, $b, $cls]) {
            $seg .= '<i class="'.$cls.'" style="left:'.round($p($a), 2).'%;width:'.round($p($b) - $p($a), 2).'%"></i>';
        }
        $marker = is_null($val) ? '' : '<b style="left:'.round($p((float) $val), 2).'%"></b>';
        $txt = is_null($val) ? '—' : $val.' '.$unit;
        return '<div class="od-range"><div class="od-range-top"><span>'.e($label).'</span><strong>'.e($txt).'</strong></div>'
            .'<div class="od-range-bar">'.$seg.$marker.'</div>'
            .'<div class="od-range-scale"><span>'.$min.'</span><span>'.$max.'</span></div></div>';
    };

    $groups = [
        'Pelanggan' => [
            'ID Pelanggan' => $v($ont->customer_id),
            'Nama'         => $v($ont->customer_name),
            'Deskripsi'    => $v($ont->description),
        ],
        'Perangkat ONT' => [
            'Serial Number' => $v($ont->serial_number),
            'Serial Text'   => $v($ont->serial_text),
            'Vendor'        => $v($ont->ont_vendor),
            'Model'         => $v($ont->ont_model),
            'Versi SW'      => $v($ont->ont_sw_version),
            'Dual Band'     => is_null($ont->ont_dual_band) ? '—' : ($ont->ont_dual_band ? 'Ya' : 'Tidak'),
            'IP Address'    => $v($ont->ip_address),
        ],
        'Lokasi di OLT' => [
            'OLT'             => $v($ont->olt?->name),
            'Posisi'          => "{$ont->frame}/{$ont->slot}/{$ont->port} · ONT ID {$ont->ont_id}",
            'Jarak'           => $v($ont->distance_m, ' m'),
            'Line Profile'    => $v($ont->line_profile),
            'Service Profile' => $v($ont->service_profile),
        ],
        'Status' => [
            'Run State'       => $v($ont->run_state),
            'Config State'    => $v($ont->config_state),
            'Match State'     => $v($ont->match_state),
            'Control Flag'    => $v($ont->control_flag),
            'Online Duration' => $v($ont->online_duration),
            'Last Up'         => $v($ont->last_up_time),
            'Last Down'       => $v($ont->last_down_time),
            'Down Cause'      => $v($ont->last_down_cause),
        ],
    ];

    $dist = $ont->distance_m;
    $history = collect($history ?? []);
    $historyGroups = [
        [
            'key' => 'resources',
            'title' => 'Resource perangkat',
            'note' => 'CPU, memori, dan suhu ONT',
            'metrics' => [
                ['field' => 'cpu_percent', 'label' => 'CPU', 'unit' => '%', 'min' => 0, 'max' => 100, 'color' => '#6ee7b7'],
                ['field' => 'memory_percent', 'label' => 'Memori', 'unit' => '%', 'min' => 0, 'max' => 100, 'color' => '#a78bfa'],
                ['field' => 'temperature_c', 'label' => 'Suhu', 'unit' => '°C', 'min' => 0, 'max' => 100, 'color' => '#fb923c'],
            ],
        ],
        [
            'key' => 'optical',
            'title' => 'Optical & electrical',
            'note' => 'Metrik tersedia: ONT Rx/Tx dan OLT Rx',
            'metrics' => [
                ['field' => 'ont_rx_power_dbm', 'label' => 'ONT Rx', 'unit' => 'dBm', 'min' => -35, 'max' => 0, 'color' => '#60a5fa'],
                ['field' => 'olt_rx_power_dbm', 'label' => 'OLT Rx', 'unit' => 'dBm', 'min' => -35, 'max' => 0, 'color' => '#f472b6'],
                ['field' => 'ont_tx_power_dbm', 'label' => 'ONT Tx', 'unit' => 'dBm', 'min' => -5, 'max' => 8, 'color' => '#facc15'],
                ['field' => 'voltage_v', 'label' => 'Voltage', 'unit' => 'V', 'min' => 2.8, 'max' => 3.8, 'color' => '#38bdf8'],
                ['field' => 'bias_ma', 'label' => 'Bias current', 'unit' => 'mA', 'min' => 0, 'max' => 60, 'color' => '#c084fc'],
            ],
        ],
    ];
    $historyFields = collect($historyGroups)->flatMap(fn ($group) => collect($group['metrics'])->pluck('field'))->all();
    $historyPayload = $history->map(fn ($sample) => [
        'at' => $sample->captured_at?->format('d M Y H:i') ?? 'Waktu tidak diketahui',
    ] + collect($historyFields)->mapWithKeys(fn ($field) => [
        $field => is_numeric($sample->{$field}) ? (float) $sample->{$field} : null,
    ])->all())->values();
@endphp

<x-layouts.dashboard :title="'Detail ONT'">
    <style>
        :root { --od-ok:#65d995; --od-warn:#f5c451; --od-bad:#ff8a8a; --od-trk:#2e2e2e; }
        .od-head { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:12px; margin-bottom:18px; }
        .od-title { font-size:18px; font-weight:650; color:#eee; display:flex; align-items:center; gap:10px; flex-wrap:wrap; }
        .od-meta { margin-top:4px; color:#888; font-size:12px; }
        .od-badge { display:inline-block; padding:2px 9px; border-radius:99px; font-size:11px; font-weight:600; background:rgba(255,70,70,.12); color:var(--od-bad); }
        .od-badge.ok { background:var(--jn-green-soft); color:var(--od-ok); }
        .od-btn { display:inline-flex; align-items:center; gap:7px; padding:8px 13px; border:1px solid var(--jn-border); border-radius:8px; background:#252525; color:#ddd; font-size:12.5px; }
        .od-btn:hover { background:#303030; }
        .od-btn.primary { background:var(--jn-green); border-color:var(--jn-green); color:#fff; }

        /* ringkasan atas */
        .od-top { display:grid; grid-template-columns:minmax(280px,1.1fr) minmax(300px,1.6fr); gap:14px; margin-bottom:14px; }
        @media (max-width:820px){ .od-top { grid-template-columns:1fr; } }
        .od-pad { padding:16px 18px 18px; }

        /* gauge Rx */
        .od-gauge { display:flex; flex-direction:column; align-items:center; }
        .od-gauge svg { width:100%; max-width:260px; }
        .od-gauge .trk { fill:none; stroke:var(--od-trk); stroke-width:12; stroke-linecap:round; }
        .od-gauge .val { fill:none; stroke-width:12; stroke-linecap:round; }
        .od-gauge.ok .val { stroke:var(--od-ok); } .od-gauge.warn .val { stroke:var(--od-warn); } .od-gauge.bad .val { stroke:var(--od-bad); }
        .od-gauge .num { fill:#f0f0f0; font-size:26px; font-weight:650; }
        .od-gauge .sub { fill:#888; font-size:9px; }
        .od-gauge-cap { margin-top:-6px; font-size:12.5px; color:#aaa; text-align:center; }
        .od-gauge.ok .od-gauge-cap b { color:var(--od-ok); } .od-gauge.warn .od-gauge-cap b { color:var(--od-warn); } .od-gauge.bad .od-gauge-cap b { color:var(--od-bad); }

        /* donut */
        .od-donuts { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; }
        .od-donut { display:flex; flex-direction:column; align-items:center; gap:6px; font-size:12px; color:#999; }
        .od-donut svg { width:100%; max-width:104px; }
        .od-donut .trk { fill:none; stroke:var(--od-trk); stroke-width:10; }
        .od-donut .val { fill:none; stroke-width:10; stroke-linecap:round; }
        .od-donut.ok .val { stroke:var(--od-ok); } .od-donut.warn .val { stroke:var(--od-warn); } .od-donut.bad .val { stroke:var(--od-bad); } .od-donut.na .val { stroke:none; }
        .od-donut text { fill:#eee; font-size:17px; font-weight:600; }
        .od-sub-title { font-size:12.5px; color:#888; margin:0 0 10px; }

        /* range bar */
        .od-ranges { display:grid; gap:16px; }
        .od-range-top { display:flex; justify-content:space-between; font-size:12.5px; color:#999; margin-bottom:6px; }
        .od-range-top strong { color:#eee; font-weight:600; }
        .od-range-bar { position:relative; height:8px; border-radius:99px; background:var(--od-trk); overflow:hidden; }
        .od-range-bar i { position:absolute; top:0; bottom:0; opacity:.55; }
        .od-range-bar i.ok { background:var(--od-ok); } .od-range-bar i.warn { background:var(--od-warn); } .od-range-bar i.bad { background:var(--od-bad); }
        .od-range-bar b { position:absolute; top:-2px; bottom:-2px; width:3px; margin-left:-1.5px; background:#fff; border-radius:2px; box-shadow:0 0 0 2px rgba(0,0,0,.45); }
        .od-range-scale { display:flex; justify-content:space-between; font-size:10.5px; color:#666; margin-top:4px; }

        /* tren */
        .od-trend svg { width:100%; height:110px; display:block; }
        .od-trend .line { fill:none; stroke:var(--jn-green); stroke-width:2; stroke-linejoin:round; vector-effect:non-scaling-stroke; }
        .od-trend .th { stroke-width:1; stroke-dasharray:4 4; vector-effect:non-scaling-stroke; }
        .od-trend .th.bad { stroke:var(--od-bad); } .od-trend .th.warn { stroke:var(--od-warn); }
        .od-stats { display:flex; gap:22px; margin-top:10px; font-size:12px; color:#888; flex-wrap:wrap; }
        .od-stats b { color:#e5e5e5; font-weight:600; margin-left:4px; }
        .od-empty { padding:26px 10px; text-align:center; color:#777; font-size:12.5px; }

        /* histori perangkat */
        .od-history { margin-bottom:14px; }
        .od-history-head { display:flex; align-items:flex-end; justify-content:space-between; gap:14px; padding:17px 19px 14px; }
        .od-history-kicker { color:var(--jn-green); font-size:10px; font-weight:750; letter-spacing:.12em; text-transform:uppercase; }
        .od-history-title { margin:4px 0 0; color:#f1f5f3; font-size:17px; font-weight:650; }
        .od-history-note { margin:5px 0 0; color:#858b88; font-size:12px; }
        .od-history-count { flex:none; padding:6px 10px; border:1px solid rgba(110,231,183,.2); border-radius:99px; background:rgba(16,185,129,.08); color:#8ce5bd; font-size:11px; }
        .od-history-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; padding:0 14px 14px; }
        .od-history-card { min-width:0; overflow:hidden; border:1px solid rgba(255,255,255,.065); border-radius:10px; background:linear-gradient(145deg,rgba(255,255,255,.035),rgba(255,255,255,.012)); }
        .od-history-card-head { display:flex; justify-content:space-between; align-items:flex-start; gap:10px; padding:15px 16px 0; }
        .od-history-label { color:#f0f3f1; font-size:13px; font-weight:600; }
        .od-history-note { color:#777f7b; font-size:11px; }
        .od-history-controls { display:flex; flex-wrap:wrap; gap:6px; padding:12px 16px 0; }
        .od-history-controls button { display:inline-flex; align-items:center; gap:6px; padding:6px 9px; border:1px solid #343a36; border-radius:7px; background:#202321; color:#9ba39e; font:inherit; font-size:11px; cursor:pointer; transition:background .15s,border-color .15s,color .15s; }
        .od-history-controls button::before { width:7px; height:7px; border-radius:50%; background:var(--metric-color); content:''; opacity:.55; }
        .od-history-controls button:hover { border-color:#4a514c; color:#eee; }
        .od-history-controls button[aria-pressed=true] { border-color:var(--metric-color); background:#292d2b; color:#f2f4f3; }
        .od-history-controls button[aria-pressed=true]::before { opacity:1; box-shadow:0 0 8px var(--metric-color); }
        .od-history-controls button:focus-visible { outline:2px solid var(--metric-color); outline-offset:2px; }
        .od-history-reading { display:flex; align-items:flex-end; justify-content:space-between; gap:8px; padding:15px 17px 0; }
        .od-history-reading-label { display:block; color:#858e88; font-size:11px; }
        .od-history-current { display:block; margin-top:3px; color:var(--od-chart-color); font-size:22px; font-weight:700; letter-spacing:-.03em; line-height:1.2; }
        .od-history-sample-count { color:#737c76; font-size:10px; text-align:right; }
        .od-history-chart { display:block; width:100%; height:188px; margin-top:4px; overflow:visible; }
        .od-history-chart[hidden] { display:none; }
        .od-history-gridline { stroke:rgba(255,255,255,.07); stroke-width:1; }
        .od-history-area { fill:var(--od-chart-color); opacity:.12; }
        .od-history-line { fill:none; stroke:var(--od-chart-color); stroke-width:2.5; stroke-linecap:round; stroke-linejoin:round; vector-effect:non-scaling-stroke; }
        .od-history-point { fill:#202523; stroke:var(--od-chart-color); stroke-width:2; }
        .od-history-axis { fill:#727b76; font-size:10px; }
        .od-history-stats { display:grid; grid-template-columns:repeat(3,1fr); gap:8px; padding:3px 17px 0; }
        .od-history-stat { color:#777f7b; font-size:10px; }
        .od-history-stat b { display:block; margin-top:3px; color:#d5dbd8; font-size:11px; font-weight:600; }
        .od-history-time { padding:11px 17px 14px; color:#69716d; font-size:10px; }
        .od-history-no-data { padding:30px 12px; color:#858e88; text-align:center; font-size:12px; }
        .od-history-empty { margin:0 14px 14px; padding:30px 18px; border:1px dashed rgba(255,255,255,.13); border-radius:10px; color:#929a95; text-align:center; }
        .od-history-empty strong { display:block; margin-bottom:5px; color:#d7dfda; font-size:13px; }
        @media (max-width:560px) {
            .od-history-head { align-items:flex-start; flex-direction:column; }
            .od-history-grid { grid-template-columns:1fr; padding:0 10px 10px; }
        }

        /* jarak */
        .od-dist { display:flex; align-items:baseline; gap:6px; }
        .od-dist strong { font-size:28px; color:#eee; font-weight:650; }
        .od-dist span { color:#888; font-size:13px; }

        .od-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(340px,1fr)); gap:14px; }
        .od-body { padding:14px 17px 17px; }
        .od-row { display:flex; justify-content:space-between; gap:16px; padding:8px 0; border-bottom:1px solid var(--jn-border-soft); font-size:13px; }
        .od-row:last-child { border-bottom:0; }
        .od-row dt { color:#888; flex-shrink:0; }
        .od-row dd { margin:0; color:#e5e5e5; text-align:right; word-break:break-word; }
        .od-raw { margin-top:14px; }
        .od-raw summary { cursor:pointer; padding:14px 17px; color:#aaa; font-size:13px; }
        .od-raw pre { margin:0; padding:0 17px 17px; overflow-x:auto; color:#bbb; font-size:12px; }
    </style>

    <div class="od-head">
        <div>
            <div class="od-title">
                {{ $ont->customer_name ?: ($ont->serial_text ?: $ont->serial_number) }}
                <span class="od-badge {{ $online ? 'ok' : '' }}">{{ $ont->run_state ?? '-' }}</span>
            </div>
            <div class="od-meta">
                Data snapshot, bukan realtime ·
                diperbarui {{ $ont->last_scraped_at?->diffForHumans() ?? 'tidak diketahui' }}
                @if($ont->last_scraped_at) ({{ $ont->last_scraped_at->format('d M Y H:i') }}) @endif
            </div>
        </div>

        <div style="display:flex; gap:8px;">
            <a href="{{ url()->previous() }}" class="od-btn">Kembali</a>
            @can('ont.lookup') {{-- ganti sesuai cara cek permission kamu --}}
            <a href="{{ route('dashboard.ont') }}" class="od-btn primary">Cek realtime ke OLT</a>
            @endcan
        </div>
    </div>

    {{-- ===== Ringkasan visual ===== --}}
    <div class="od-top">
        {{-- Gauge ONT Rx: skala -35 s/d 0 dBm --}}
        <section class="jn-card">
            <div class="jn-card-header"><div class="jn-card-title">Kualitas sinyal</div></div>
            <div class="od-pad od-gauge {{ $rxClass }}">
                @php
                    $gp = is_null($rx) ? 0 : max(0, min(1, ((float) $rx + 35) / 35));
                    $arc = M_PI * 80; // setengah lingkaran r=80
                @endphp
                <svg viewBox="0 0 200 118" role="img" aria-label="ONT Rx Power {{ $v($rx, ' dBm') }}">
                    <path class="trk" d="M20 100 A80 80 0 0 1 180 100"/>
                    <path class="val" d="M20 100 A80 80 0 0 1 180 100" stroke-dasharray="{{ round($arc * $gp, 2) }} {{ round($arc, 2) }}"/>
                    <text class="num" x="100" y="88" text-anchor="middle">{{ is_null($rx) ? '—' : $rx }}</text>
                    <text class="sub" x="100" y="102" text-anchor="middle">dBm · ONT Rx</text>
                    <text class="sub" x="20" y="114" text-anchor="middle">-35</text>
                    <text class="sub" x="180" y="114" text-anchor="middle">0</text>
                </svg>
                <div class="od-gauge-cap"><b>{{ $rxLabel }}</b><br>Batas aman -25 s/d -8 dBm</div>
            </div>
        </section>

        {{-- Donut resource + jarak --}}
        <section class="jn-card">
            <div class="jn-card-header"><div class="jn-card-title">Resource perangkat</div></div>
            <div class="od-pad">
                <div class="od-donuts">
                    {!! $donut($ont->cpu_percent, 'CPU') !!}
                    {!! $donut($ont->memory_percent, 'Memory') !!}
                    {!! $donut(is_null($ont->temperature_c) ? null : min(100, (float) $ont->temperature_c), 'Suhu °C', '°') !!}
                </div>
                <div style="margin-top:16px;">
                    <p class="od-sub-title">Jarak ke OLT</p>
                    <div class="od-dist"><strong>{{ filled($dist) ? number_format((float) $dist) : '—' }}</strong><span>{{ filled($dist) ? 'meter' : '' }}</span></div>
                    @if(filled($dist))
                        @php $dp = max(0, min(100, (float) $dist / 20000 * 100)); @endphp
                        <div class="od-range-bar" style="margin-top:8px;"><i class="ok" style="left:0;width:{{ round($dp, 1) }}%"></i></div>
                        <div class="od-range-scale"><span>0</span><span>20 km</span></div>
                    @endif
                </div>
            </div>
        </section>
    </div>

    <section class="jn-card od-history">
        <div class="od-history-head">
            <div>
                <div class="od-history-kicker">Monitoring historis</div>
                <h2 class="od-history-title">Performa & kondisi ONT</h2>
                <p class="od-history-note">Pilih metrik di tiap grafik untuk melihat tren dari maksimal 48 snapshot terakhir.</p>
            </div>
            <span class="od-history-count">{{ $history->count() }} sampel tersimpan</span>
        </div>

        @if($history->isEmpty())
            <div class="od-history-empty">
                <strong>Belum ada data histori</strong>
                Grafik akan muncul setelah ONT ini tercatat pada proses scrape berikutnya.
            </div>
        @else
            <div class="od-history-grid">
                @foreach($historyGroups as $group)
                    @php
                        $activeMetric = collect($group['metrics'])->first(
                            fn ($metric) => $history->contains(fn ($sample) => is_numeric($sample->{$metric['field']}))
                        ) ?? $group['metrics'][0];
                    @endphp
                    <article
                        class="od-history-card"
                        data-history-panel
                        data-default-field="{{ $activeMetric['field'] }}"
                        style="--od-chart-color:{{ $activeMetric['color'] }}"
                    >
                        <div class="od-history-card-head">
                            <div>
                                <div class="od-history-label">{{ $group['title'] }}</div>
                                <div class="od-history-note">{{ $group['note'] }}</div>
                            </div>
                        </div>

                        <div class="od-history-controls" role="group" aria-label="Pilih metrik {{ $group['title'] }}">
                            @foreach($group['metrics'] as $metric)
                                <button
                                    type="button"
                                    data-history-metric
                                    data-field="{{ $metric['field'] }}"
                                    data-label="{{ $metric['label'] }}"
                                    data-unit="{{ $metric['unit'] }}"
                                    data-min="{{ $metric['min'] }}"
                                    data-max="{{ $metric['max'] }}"
                                    data-color="{{ $metric['color'] }}"
                                    style="--metric-color:{{ $metric['color'] }}"
                                    aria-pressed="{{ $metric['field'] === $activeMetric['field'] ? 'true' : 'false' }}"
                                >{{ $metric['label'] }}</button>
                            @endforeach
                        </div>

                        <div class="od-history-reading">
                            <div>
                                <span class="od-history-reading-label" data-current-label></span>
                                <strong class="od-history-current" data-current></strong>
                            </div>
                            <span class="od-history-sample-count" data-sample-count></span>
                        </div>

                        <svg class="od-history-chart" viewBox="0 0 560 210" role="img" aria-label="Grafik histori {{ $activeMetric['label'] }}">
                            <line class="od-history-gridline" x1="48" x2="536" y1="26" y2="26"/>
                            <line class="od-history-gridline" x1="48" x2="536" y1="91" y2="91"/>
                            <line class="od-history-gridline" x1="48" x2="536" y1="156" y2="156"/>
                            <text class="od-history-axis" x="42" y="29" text-anchor="end" data-axis-top></text>
                            <text class="od-history-axis" x="42" y="94" text-anchor="end" data-axis-middle></text>
                            <text class="od-history-axis" x="42" y="159" text-anchor="end" data-axis-bottom></text>
                            <polygon class="od-history-area" data-series-area points=""/>
                            <polyline class="od-history-line" data-series-line points=""/>
                            <g data-series-points></g>
                            <text class="od-history-axis" x="48" y="188" data-time-start></text>
                            <text class="od-history-axis" x="536" y="188" text-anchor="end" data-time-end></text>
                        </svg>

                        <div class="od-history-no-data" data-no-data hidden>Belum ada sampel untuk metrik ini.</div>
                        <div class="od-history-stats">
                            <div class="od-history-stat">Rata-rata<b data-stat-average>—</b></div>
                            <div class="od-history-stat">Terendah<b data-stat-minimum>—</b></div>
                            <div class="od-history-stat">Tertinggi<b data-stat-maximum>—</b></div>
                        </div>
                        <div class="od-history-time" data-history-range></div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>

    {{-- ===== Optical: range bar + tren ===== --}}
    <div class="od-grid" style="margin-bottom:14px;grid-template-columns:1fr;">
        <section class="jn-card">
            <div class="jn-card-header"><div class="jn-card-title">Optical power</div></div>
            <div class="od-pad od-ranges">
                {!! $range($ont->ont_rx_power_dbm, -35, 0, [[-35,-27,'bad'],[-27,-25,'warn'],[-25,-8,'ok'],[-8,0,'bad']], 'ONT Rx Power', 'dBm') !!}
                {!! $range($ont->olt_rx_power_dbm, -35, 0, [[-35,-28,'bad'],[-28,-26,'warn'],[-26,-8,'ok'],[-8,0,'bad']], 'OLT Rx Power', 'dBm') !!}
                {!! $range($ont->ont_tx_power_dbm, -5, 8, [[-5,0,'bad'],[0,0.5,'warn'],[0.5,5,'ok'],[5,8,'warn']], 'ONT Tx Power', 'dBm') !!}
                {!! $range($ont->temperature_c, 0, 100, [[0,65,'ok'],[65,80,'warn'],[80,100,'bad']], 'Suhu', '°C') !!}
                {!! $range($ont->voltage_v, 2.8, 3.8, [[2.8,3.0,'bad'],[3.0,3.6,'ok'],[3.6,3.8,'bad']], 'Voltage', 'V') !!}
                {!! $range($ont->bias_ma, 0, 60, [[0,45,'ok'],[45,55,'warn'],[55,60,'bad']], 'Bias', 'mA') !!}
                <div class="od-meta" style="margin-top:0;">Optical diambil: {{ $ont->last_optical_at?->format('d M Y H:i') ?? '—' }}</div>
            </div>
        </section>

    </div>

    {{-- ===== Detail ===== --}}
    <div class="od-grid">
        @foreach($groups as $title => $rows)
            <section class="jn-card">
                <div class="jn-card-header"><div class="jn-card-title">{{ $title }}</div></div>
                <dl class="od-body" style="margin:0;">
                    @foreach($rows as $label => $value)
                        <div class="od-row">
                            <dt>{{ $label }}</dt>
                            <dd>{{ $value }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>

    @if($ont->raw)
        <details class="jn-card od-raw">
            <summary>Raw data</summary>
            <pre>{{ json_encode($ont->raw, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</pre>
        </details>
    @endif

    @push('scripts')
    <script>
        (() => {
            const samples = {{ Illuminate\Support\Js::from($historyPayload) }};
            const svgNamespace = 'http://www.w3.org/2000/svg';

            const format = value => Number(value).toFixed(1).replace(/\.0$/, '');
            const setMetricValue = (panel, selector, value, unit) => {
                panel.querySelector(selector).textContent = `${format(value)} ${unit}`;
            };

            document.querySelectorAll('[data-history-panel]').forEach(panel => {
                const buttons = [...panel.querySelectorAll('[data-history-metric]')];
                const svg = panel.querySelector('.od-history-chart');
                const line = panel.querySelector('[data-series-line]');
                const area = panel.querySelector('[data-series-area]');
                const pointGroup = panel.querySelector('[data-series-points]');
                const noData = panel.querySelector('[data-no-data]');

                const render = button => {
                    buttons.forEach(option => option.setAttribute('aria-pressed', option === button ? 'true' : 'false'));
                    panel.style.setProperty('--od-chart-color', button.dataset.color);
                    panel.querySelector('[data-current-label]').textContent = button.dataset.label;

                    const values = samples
                        .map(sample => ({ at: sample.at, value: sample[button.dataset.field] }))
                        .filter(sample => sample.value !== null && Number.isFinite(sample.value));

                    if (values.length === 0) {
                        svg.hidden = true;
                        noData.hidden = false;
                        panel.querySelector('[data-current]').textContent = '—';
                        panel.querySelector('[data-sample-count]').textContent = '0 sampel';
                        panel.querySelector('[data-history-range]').textContent = 'Belum ada data untuk metrik ini.';
                        panel.querySelector('[data-stat-average]').textContent = '—';
                        panel.querySelector('[data-stat-minimum]').textContent = '—';
                        panel.querySelector('[data-stat-maximum]').textContent = '—';

                        return;
                    }

                    svg.hidden = false;
                    noData.hidden = true;
                    const min = Number(button.dataset.min);
                    const max = Number(button.dataset.max);
                    const points = values.map((sample, index) => {
                        const ratio = Math.max(0, Math.min(1, (sample.value - min) / (max - min)));

                        return {
                            x: values.length === 1 ? 292 : 48 + (index / (values.length - 1) * 488),
                            y: 156 - (ratio * 130),
                            ...sample,
                        };
                    });
                    const linePoints = points.map(point => `${point.x},${point.y}`).join(' ');
                    line.setAttribute('points', linePoints);
                    area.setAttribute('points', `${linePoints} 536,156 48,156`);
                    pointGroup.replaceChildren();

                    points.forEach((point, index) => {
                        const circle = document.createElementNS(svgNamespace, 'circle');
                        circle.setAttribute('class', 'od-history-point');
                        circle.setAttribute('cx', point.x);
                        circle.setAttribute('cy', point.y);
                        circle.setAttribute('r', index === points.length - 1 ? '4' : '2.5');

                        const title = document.createElementNS(svgNamespace, 'title');
                        title.textContent = `${point.at} · ${format(point.value)} ${button.dataset.unit}`;
                        circle.appendChild(title);
                        pointGroup.appendChild(circle);
                    });

                    const unit = button.dataset.unit;
                    const average = values.reduce((sum, sample) => sum + sample.value, 0) / values.length;
                    const metricMin = Math.min(...values.map(sample => sample.value));
                    const metricMax = Math.max(...values.map(sample => sample.value));
                    panel.querySelector('[data-current]').textContent = `${format(values[values.length - 1].value)} ${unit}`;
                    panel.querySelector('[data-sample-count]').textContent = `${values.length} sampel`;
                    setMetricValue(panel, '[data-stat-average]', average, unit);
                    setMetricValue(panel, '[data-stat-minimum]', metricMin, unit);
                    setMetricValue(panel, '[data-stat-maximum]', metricMax, unit);
                    panel.querySelector('[data-history-range]').textContent =
                        `Rentang ${values[0].at} – ${values[values.length - 1].at}`;
                    panel.querySelector('[data-axis-top]').textContent = format(max);
                    panel.querySelector('[data-axis-middle]').textContent = format((min + max) / 2);
                    panel.querySelector('[data-axis-bottom]').textContent = format(min);
                    panel.querySelector('[data-time-start]').textContent = values[0].at;
                    panel.querySelector('[data-time-end]').textContent = values[values.length - 1].at;
                    svg.setAttribute('aria-label', `Grafik histori ${button.dataset.label}`);
                };

                buttons.forEach(button => button.addEventListener('click', () => render(button)));
                render(buttons.find(button => button.dataset.field === panel.dataset.defaultField) || buttons[0]);
            });
        })();
    </script>
    @endpush
</x-layouts.dashboard>
