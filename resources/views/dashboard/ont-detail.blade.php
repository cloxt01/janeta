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

    // Sparkline dari riwayat optical (opsional, lihat catatan di bawah file)
    $series = collect($history ?? [])->filter(fn ($h) => !is_null($h->ont_rx_power_dbm))->values();
    $spark = null;
    if ($series->count() > 1) {
        $vals = $series->pluck('ont_rx_power_dbm')->map(fn ($x) => (float) $x);
        $lo = min($vals->min(), -27) - 1; $hi = max($vals->max(), -8) + 1;
        $n = $vals->count();
        $pts = $vals->map(fn ($x, $i) => round($i / ($n - 1) * 300, 1).','.round(80 - ($x - $lo) / ($hi - $lo) * 80, 1))->implode(' ');
        $yOf = fn ($x) => round(80 - ($x - $lo) / ($hi - $lo) * 80, 1);
        $spark = ['pts' => $pts, 'y8' => $yOf(-8), 'y25' => $yOf(-25), 'y27' => $yOf(-27),
                  'min' => $vals->min(), 'max' => $vals->max(), 'avg' => round($vals->avg(), 2), 'n' => $n];
    }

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

    {{-- ===== Optical: range bar + tren ===== --}}
    <div class="od-grid" style="margin-bottom:14px;">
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

{{--        <section class="jn-card od-trend">--}}
{{--            <div class="jn-card-header"><div class="jn-card-title">Tren ONT Rx Power</div></div>--}}
{{--            <div class="od-pad">--}}
{{--                @if($spark)--}}
{{--                    <svg viewBox="0 0 300 80" preserveAspectRatio="none" role="img" aria-label="Tren ONT Rx Power">--}}
{{--                        <line class="th bad" x1="0" x2="300" y1="{{ $spark['y27'] }}" y2="{{ $spark['y27'] }}"/>--}}
{{--                        <line class="th warn" x1="0" x2="300" y1="{{ $spark['y25'] }}" y2="{{ $spark['y25'] }}"/>--}}
{{--                        <polyline class="line" points="{{ $spark['pts'] }}"/>--}}
{{--                    </svg>--}}
{{--                    <div class="od-stats">--}}
{{--                        <span>Min<b>{{ $spark['min'] }} dBm</b></span>--}}
{{--                        <span>Rata-rata<b>{{ $spark['avg'] }} dBm</b></span>--}}
{{--                        <span>Maks<b>{{ $spark['max'] }} dBm</b></span>--}}
{{--                        <span>Sampel<b>{{ $spark['n'] }}</b></span>--}}
{{--                    </div>--}}
{{--                @else--}}
{{--                    <div class="od-empty">Belum ada riwayat optical.<br>Tren muncul setelah ada beberapa pengambilan data.</div>--}}
{{--                @endif--}}
{{--            </div>--}}
{{--        </section>--}}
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
</x-layouts.dashboard>

{{--
    CATATAN: grafik tren memakai variabel opsional $history (collection/array object
    dengan kolom ont_rx_power_dbm, urut dari lama ke baru). Contoh di controller:

    $history = OntOpticalLog::where('ont_id', $ont->id)
        ->latest('created_at')->limit(48)->get()->reverse()->values();
    return view('dashboard.ont-detail', compact('ont', 'history'));

    Tanpa $history, kartu tren menampilkan pesan kosong (tidak error).
--}}
