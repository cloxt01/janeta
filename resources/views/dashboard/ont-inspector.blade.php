@php
    $detail = fn ($ont) => route('dashboard.ont.show', $ont);
@endphp

<x-layouts.dashboard :title="'ONT Inspector'">
    @php
        $statusTotal = max(1, (int) $statusStats->sum('c'));
        $vendorTotal = max(1, (int) $vendorStats->sum('c'));
        $modelChart = $modelStats->take(6)->values();
        $modelTotal = max(1, (int) $modelChart->sum('c'));
        $donutCircumference = 251.327;
        $chartColors = ['#35c98b', '#5b9cf6', '#f2b84b', '#a78bfa', '#ef7185', '#45c4d2', '#8b9aaa'];
        $makeDonut = function ($items, $total) use ($chartColors) {
            $offset = 0;
            $stops = [];
            foreach ($items as $i => $item) {
                $value = max(0, (int) $item->c);
                $next = $offset + ($value / $total * 100);
                $stops[] = $chartColors[$i % count($chartColors)].' '.$offset.'% '.$next.'%';
                $offset = $next;
            }
            return $stops ? 'conic-gradient('.implode(', ', $stops).')' : 'conic-gradient(#30343b 0% 100%)';
        };
        $statusDonut = $makeDonut($statusStats, $statusTotal);
        $vendorDonut = $makeDonut($vendorStats, $vendorTotal);
        $modelDonut = $makeDonut($modelChart, $modelTotal);
    @endphp
    <style>
        .oi-head{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:18px}
        .oi-title{margin:0;color:#f2f2f2;font-size:24px;font-weight:650}
        .oi-sub{margin:5px 0 0;color:#888;font-size:12px}
        .oi-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(145px,1fr));gap:10px;margin-bottom:14px}
        .oi-kpi{padding:15px 17px;min-width:0}
        .oi-kpi span{display:block;color:#888;font-size:12px}
        .oi-kpi strong{display:block;margin-top:7px;color:#eee;font-size:23px}
        .oi-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-bottom:14px;align-items:stretch}
        .oi-pad{padding:14px 17px}
        .oi-list{display:grid;gap:7px}
        .oi-list a{display:flex;justify-content:space-between;gap:12px;color:#ddd;text-decoration:none;font-size:12px}
        .oi-list a:hover{color:var(--jn-green)}
        .oi-muted{color:#858585}
        .oi-filter{display:grid;grid-template-columns:minmax(220px,2fr) repeat(4,minmax(135px,1fr)) auto auto;gap:8px;padding:14px 17px;border-bottom:1px solid var(--jn-border)}
        .oi-filter input,.oi-filter select{width:100%;min-width:0;padding:9px 10px;border:1px solid var(--jn-border);border-radius:8px;background:#171717;color:#ddd;font-size:12px}
        .oi-btn{display:inline-flex;align-items:center;justify-content:center;padding:8px 13px;border:1px solid var(--jn-border);border-radius:8px;background:#252525;color:#ddd;font-size:12px;text-decoration:none;cursor:pointer}
        .oi-btn:hover{border-color:#555;color:#fff}
        .oi-table-wrap{overflow-x:auto}
        .oi-table{width:100%;border-collapse:collapse;font-size:12px}
        .oi-table th,.oi-table td{padding:12px 14px;border-bottom:1px solid rgba(255,255,255,.06);text-align:left;white-space:nowrap}
        .oi-table th{color:#888;font-weight:500}
        .oi-table td{color:#ddd}
        .oi-table a{color:#eee;text-decoration:none;font-weight:600}
        .oi-table a:hover{color:var(--jn-green)}
        .oi-table small{display:block;margin-top:3px;color:#858585;font-size:11px}
        .oi-optical{font-weight:600}.oi-optical.rx{color:#55d895}.oi-optical.tx{color:#7db7ff}.oi-optical-na{color:#777}
        .oi-chart-card{padding:17px 18px;min-width:0;display:flex;flex-direction:column;min-height:260px}
        .oi-chart-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:16px}
        .oi-chart-title{color:#eee;font-size:13px;font-weight:650}
        .oi-chart-total{color:#858b96;font-size:11px;white-space:nowrap}
        .oi-chart-body{display:grid;grid-template-columns: minmax(112px,136px) minmax(0,1fr);align-items:center;justify-content:center;gap:16px;flex:1;min-width:0}
        .oi-donut-wrap{width:136px;height:136px;position:relative;display:grid;place-items:center;margin:auto}
        .oi-donut-svg{width:136px;height:136px;overflow:visible;transform:rotate(-90deg)}
        .oi-donut-track{fill:none;stroke:#29313b;stroke-width:13}
        .oi-donut-segment{fill:none;stroke-width:13;stroke-linecap:butt;cursor:pointer;transition:opacity .16s ease,stroke-width .16s ease}
        .oi-donut-segment:hover,.oi-donut-segment:focus{stroke-width:17;opacity:.9;outline:none}
        .oi-donut-center{position:absolute;inset:0;display:flex;flex-direction:column;align-items:center;justify-content:center;pointer-events:none;text-align:center;gap:3px}
        .oi-donut-center strong{font-size:21px;line-height:1;color:#f5f7fa;font-variant-numeric:tabular-nums}
        .oi-donut-center span{font-size:9px;letter-spacing:.09em;color:#89919d;text-transform:uppercase}
        .oi-legend{display:grid;gap:8px;min-width:0;align-content:center}
        .oi-legend-item{display:grid;grid-template-columns:8px minmax(0,1fr) auto;align-items:center;gap:8px;color:#b8c0ca;font-size:11px;text-decoration:none;min-width:0;padding:3px 0;border-radius:5px}
        .oi-legend-item:hover{color:#fff;background:rgba(255,255,255,.035)}
        .oi-legend-dot{width:8px;height:8px;border-radius:50%}
        .oi-legend-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .oi-legend-value{color:#eef1f5;font-weight:650;font-variant-numeric:tabular-nums}
        .oi-model-note{color:#747d89;font-size:10px;margin-top:12px;line-height:1.5}
        .oi-rx-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px;margin-bottom:14px}
        .oi-rx-card{padding:16px 18px;min-width:0}
        .oi-rx-table{width:100%;border-collapse:collapse;font-size:11px}
        .oi-rx-table th,.oi-rx-table td{padding:10px 8px;border-bottom:1px solid rgba(255,255,255,.06);text-align:left;white-space:nowrap}
        .oi-rx-table th{color:#89919d;font-weight:500}
        .oi-rx-table td{color:#d9dee7}
        .oi-rx-table tr:last-child td{border-bottom:0}
        .oi-rx-value{font-weight:700;font-variant-numeric:tabular-nums}
        .oi-rx-good{color:#55d895!important}.oi-rx-warn{color:#f0bd70!important}.oi-rx-bad{color:#ef7185!important}.oi-rx-na{color:#858b96!important}
        .oi-rx-meta{color:#858b96;font-size:10px;margin-top:10px;line-height:1.5}
        @media(max-width:760px){.oi-rx-grid{grid-template-columns:1fr}}
        @media(max-width:1150px){.oi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:760px){.oi-grid{grid-template-columns:1fr}.oi-chart-body{grid-template-columns:minmax(112px,136px) minmax(0,1fr)}}

        .oi-state{display:inline-flex;align-items:center;gap:7px}
        .oi-state:before{content:'';width:7px;height:7px;border-radius:50%;background:#e5605c}
        .oi-state.online:before{background:#2fbf71;box-shadow:0 0 0 3px rgba(47,191,113,.13)}
        .oi-pill{display:inline-flex;padding:4px 8px;border:1px solid rgba(255,255,255,.1);border-radius:99px;color:#bbb;font-size:11px}
        .oi-pill.active{color:#55d895;border-color:rgba(47,191,113,.25);background:rgba(47,191,113,.08)}
        .oi-pill.warn{color:#f0bd70;border-color:rgba(240,189,112,.2);background:rgba(240,189,112,.07)}
        .oi-pagination{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding:13px 17px;color:#888;font-size:12px}
        .oi-section-title{padding:13px 17px 0;color:#eee;font-size:13px;font-weight:600}
        .oi-stat{display:flex;justify-content:space-between;gap:10px;padding:7px 0;color:#aaa;font-size:12px;border-bottom:1px solid rgba(255,255,255,.05);text-decoration:none}
        .oi-stat:last-child{border:0}
        @media(max-width:1100px){.oi-filter{grid-template-columns:repeat(2,minmax(0,1fr))}.oi-filter input[type=search]{grid-column:1/-1}}
        @media(max-width:560px){.oi-filter{grid-template-columns:1fr}.oi-filter input[type=search]{grid-column:auto}}
    </style>

    <div class="oi-head">
        <div>
            <h1 class="oi-title">ONT Inspector</h1>
            <p class="oi-sub">Rekonsiliasi inventaris OLT dan data pelanggan Billing ·
                {{ $lastScrape ? 'snapshot '.\Illuminate\Support\Carbon::parse($lastScrape)->diffForHumans() : 'belum ada snapshot' }}
            </p>
        </div>
        <a href="{{ route('dashboard.ont') }}" class="oi-btn">Cek ONT realtime</a>
    </div>

    <div class="oi-kpis">
        <section class="jn-card oi-kpi"><span>Total ONT</span><strong>{{ number_format($total) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Online</span><strong>{{ number_format($online) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Offline</span><strong>{{ number_format($offline) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Dying Gasp</span><strong>{{ number_format($dyingGasp) }}</strong></section>
    </div>

    @php
        $chartSets = [
            ['items' => $statusStats, 'total' => $statusTotal, 'label' => 'ONT', 'filter' => 'state'],
            ['items' => $vendorStats, 'total' => $vendorTotal, 'label' => 'ONT', 'filter' => 'vendor'],
            ['items' => $modelChart, 'total' => $modelTotal, 'label' => 'ONT', 'filter' => 'model'],
        ];
    @endphp
    <section class="jn-card" style="margin-bottom:14px">
        <div class="jn-card-header"><div class="jn-card-title">Status Pelanggan Billing</div></div>
        <div class="oi-pad" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:0 18px">
            @foreach($billingStatuses as $status)
                <a class="oi-stat" href="{{ request()->fullUrlWithQuery(['billing' => $status, 'page' => null]) }}">
                    <span>{{ $status }}</span><strong>{{ number_format((int) ($billingStats[$status] ?? 0)) }}</strong>
                </a>
            @endforeach
            <a class="oi-stat" href="{{ request()->fullUrlWithQuery(['billing' => 'unmatched', 'page' => null]) }}"><span>Tanpa pasangan Billing</span><strong>Filter</strong></a>
        </div>
    </section>
    <div class="oi-grid">
        @foreach($chartSets as $chartIndex => $chart)
            @php
                $items = $chart['items'];
                $chartTotal = max(1, (int) $chart['total']);
                $offset = 0.0;
                $chartColorsForItems = $chartColors;
            @endphp
            <section class="jn-card oi-chart-card">
                <div class="oi-chart-head">
                    <span class="oi-chart-title">{{ ['Status ONT', 'Distribusi Vendor', 'Distribusi Model ONT'][$chartIndex] }}</span>
                    <span class="oi-chart-total">{{ number_format($items->sum('c')) }} ONT</span>
                </div>
                <div class="oi-chart-body">
                    <div class="oi-donut-wrap" role="img" aria-label="Diagram distribusi {{ strtolower(['status ONT', 'vendor ONT', 'model ONT'][$chartIndex]) }}">
                        <svg class="oi-donut-svg" viewBox="0 0 100 100" aria-hidden="false">
                            <circle class="oi-donut-track" cx="50" cy="50" r="40"></circle>
                            @foreach($items as $i => $item)
                                @php
                                    $value = max(0, (int) $item->c);
                                    $length = $value / $chartTotal * $donutCircumference;
                                    $dashOffset = -$offset;
                                    $offset += $length;
                                    $filterUrl = $chart['filter'] === 'state'
                                        ? request()->fullUrlWithQuery(['state' => $item->state, 'page' => null])
                                        : ($chart['filter'] === 'vendor'
                                            ? request()->fullUrlWithQuery(['vendor' => $item->k, 'page' => null])
                                            : request()->fullUrlWithQuery(['vendor' => $item->vendor, 'model' => $item->model, 'page' => null]));
                                @endphp
                                @if($value > 0)
                                    <a href="{{ $filterUrl }}" aria-label="Filter {{ $item->k ?? $item->model }}: {{ number_format($value) }} ONT">
                                        <circle class="oi-donut-segment" cx="50" cy="50" r="40"
                                            stroke="{{ $chartColorsForItems[$i % count($chartColorsForItems)] }}"
                                            stroke-dasharray="{{ $length }} {{ $donutCircumference - $length }}"
                                            stroke-dashoffset="{{ $dashOffset }}">
                                            <title>{{ $item->k ?? $item->model }}: {{ number_format($value) }} ONT</title>
                                        </circle>
                                    </a>
                                @endif
                            @endforeach
                        </svg>
                        <div class="oi-donut-center">
                            <strong>{{ number_format($items->sum('c')) }}</strong>
                            <span>{{ $chartIndex === 2 ? "TOP 6 MODEL" : "TOTAL ONT" }}</span>
                        </div>
                    </div>
                    <div class="oi-legend">
                        @forelse($items as $i => $item)
                            @php
                                $filterUrl = $chart['filter'] === 'state'
                                    ? request()->fullUrlWithQuery(['state' => $item->state, 'page' => null])
                                    : ($chart['filter'] === 'vendor'
                                        ? request()->fullUrlWithQuery(['vendor' => $item->k, 'page' => null])
                                        : request()->fullUrlWithQuery(['vendor' => $item->vendor, 'model' => $item->model, 'page' => null]));
                                $legendName = $item->k ?? $item->model;
                            @endphp
                            <a class="oi-legend-item" href="{{ $filterUrl }}" title="Klik untuk filter {{ $legendName }}">
                                <span class="oi-legend-dot" style="background:{{ $chartColorsForItems[$i % count($chartColorsForItems)] }}"></span>
                                <span class="oi-legend-name">{{ $legendName ?: 'Tidak diketahui' }}</span>
                                <span class="oi-legend-value">{{ number_format($item->c) }}</span>
                            </a>
                        @empty
                            <span class="oi-muted">Belum ada data.</span>
                        @endforelse
                    </div>
                </div>
                @if($chartIndex === 2)
                    <p class="oi-model-note">Model mengikuti kode yang dilaporkan OLT. Klik irisan atau label untuk melihat perangkat terkait.</p>
                @elseif($chartIndex === 0)
                    <p class="oi-model-note">Klik irisan atau label status untuk memfilter tabel inventaris di bawah.</p>
                @else
                    <p class="oi-model-note">Klik irisan atau label vendor untuk memfilter tabel inventaris di bawah.</p>
                @endif
            </section>
        @endforeach
    </div>

    <section class="oi-rx-grid">
        <div class="jn-card oi-rx-card">
            <div class="oi-chart-head">
                <span class="oi-chart-title">Rata-rata RX per Vendor</span>
                <span class="oi-chart-total">Online · RX valid</span>
            </div>
            <div class="oi-table-wrap">
                <table class="oi-rx-table">
                    <thead><tr><th>Vendor</th><th>Rata-rata RX</th><th>Terendah</th><th>Tertinggi</th><th>Sampel</th></tr></thead>
                    <tbody>
                        @forelse($vendorRxStats as $row)
                            @php $rx = (float) $row->avg_rx; $rxClass = $rx <= -28 ? 'oi-rx-bad' : ($rx < -25 ? 'oi-rx-warn' : 'oi-rx-good'); @endphp
                            <tr>
                                <td>{{ $row->vendor ?: 'Tidak diketahui' }}</td>
                                <td class="oi-rx-value {{ $rxClass }}">{{ number_format($rx, 2) }} dBm</td>
                                <td>{{ number_format((float) $row->min_rx, 2) }}</td>
                                <td>{{ number_format((float) $row->max_rx, 2) }}</td>
                                <td>{{ number_format($row->samples) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="oi-muted">Belum ada data RX online.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="oi-rx-meta">Rata-rata daya optik terima ONT (RX), bukan redaman jalur absolut. Nilai makin negatif berarti sinyal makin lemah.</p>
        </div>
        <div class="jn-card oi-rx-card">
            <div class="oi-chart-head">
                <span class="oi-chart-title">Rata-rata RX per Model</span>
                <span class="oi-chart-total">{{ number_format($modelRxStats->count()) }} model</span>
            </div>
            <div class="oi-table-wrap">
                <table class="oi-rx-table">
                    <thead><tr><th>Vendor / Model</th><th>Rata-rata RX</th><th>Terendah</th><th>Tertinggi</th><th>Sampel</th></tr></thead>
                    <tbody>
                        @forelse($modelRxStats as $row)
                            @php $rx = (float) $row->avg_rx; $rxClass = $rx <= -28 ? 'oi-rx-bad' : ($rx < -25 ? 'oi-rx-warn' : 'oi-rx-good'); @endphp
                            <tr>
                                <td>{{ $row->vendor ?: '—' }}<small>{{ $row->model ?: 'Model tidak diketahui' }}</small></td>
                                <td class="oi-rx-value {{ $rxClass }}">{{ number_format($rx, 2) }} dBm</td>
                                <td>{{ number_format((float) $row->min_rx, 2) }}</td>
                                <td>{{ number_format((float) $row->max_rx, 2) }}</td>
                                <td>{{ number_format($row->samples) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="oi-muted">Belum ada data RX online.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="oi-rx-meta">Hanya ONT berstatus Online dengan RX Power terisi yang dihitung. Warna: baik di atas -25 dBm, perhatian -25 s/d -28 dBm, kritis ≤ -28 dBm.</p>
        </div>
    </section>

    <section class="jn-card">
        <form class="oi-filter" method="GET">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama, ID pelanggan, atau SN...">
            <select name="billing">
                <option value="">Semua status Billing</option>
                @foreach($billingStatuses as $status)
                    <option value="{{ $status }}" @selected(request('billing') === $status)>{{ $status }}</option>
                @endforeach
                <option value="unmatched" @selected(request('billing') === 'unmatched')>Tanpa pasangan Billing</option>
            </select>
            <select name="state">
                <option value="">Semua status ONT</option>
                <option value="online" @selected(request('state') === 'online')>Online</option>
                <option value="offline" @selected(request('state') === 'offline')>Offline</option>
                <option value="dying_gasp" @selected(request('state') === 'dying_gasp')>Dying Gasp</option>
                <option value="los" @selected(request('state') === 'los')>LOS</option>
                <option value="unknown" @selected(request('state') === 'unknown')>Unknown</option>
            </select>
            <select name="olt"><option value="">Semua OLT</option>@foreach($oltOptions as $id => $name)<option value="{{ $id }}" @selected((string) request('olt') === (string) $id)>{{ $name }}</option>@endforeach</select>
            <select name="vendor"><option value="">Semua vendor</option>@foreach($vendorOptions as $vendor)<option value="{{ $vendor }}" @selected(request('vendor') === $vendor)>{{ $vendor }}</option>@endforeach</select>
            <button class="oi-btn" type="submit">Terapkan</button>
            <a class="oi-btn" href="{{ route('tools.ont-inspector') }}">Reset</a>
        </form>

        <div class="oi-table-wrap">
            <table class="oi-table">
                <thead><tr><th>Pelanggan / Customer ID</th><th>Billing</th><th>SN</th><th>OLT / Posisi</th><th>Vendor / Model</th><th>Status ONT</th><th>Down Cause</th><th>RX Power</th><th>TX Power</th><th>Jarak</th><th>Update</th></tr></thead>
                <tbody>
                    @forelse($onts as $ont)
                        @php
                            $cause = trim((string) $ont->last_down_cause);
                            $state = strtolower((string) $ont->run_state);
                            $isDying = $state === 'offline' && preg_match('/\bdying[\s-]*gasp\b/i', $cause);
                            $isLos = $state === 'offline' && preg_match('/\b(?:los|losi|lofi|lob|lobi)\b/i', $cause);
                        @endphp
                        <tr>
                            <td><a href="{{ $detail($ont) }}">{{ $ont->billing_fullname ?: $ont->customer_name ?: 'Tanpa nama' }}</a><small>{{ $ont->customer_id ?: 'Customer ID kosong' }}</small></td>
                            <td>
                                @if($ont->billing_status)
                                    <span class="oi-pill {{ $ont->billing_status === 'Active' ? 'active' : ($ont->billing_status === 'Dismantle' ? 'warn' : '') }}">{{ $ont->billing_status }}</span>
                                @else
                                    <span class="oi-pill">Tidak ditemukan</span>
                                @endif
                            </td>
                            <td>{{ $ont->serial_number ?: '—' }}</td>
                            <td>{{ $ont->olt?->name ?? '—' }}<small>{{ $ont->frame }}/{{ $ont->slot }}/{{ $ont->port }} · ID {{ $ont->ont_id }}{{ $ont->port_description ? ' · '.$ont->port_description : '' }}</small></td>
                            <td>{{ $ont->ont_vendor ?: '—' }}<small>{{ $ont->ont_model ?: '—' }}</small></td>
                            <td><span class="oi-state {{ $state === 'online' ? 'online' : '' }}">{{ $ont->run_state ?: 'Unknown' }}</span></td>
                            <td>
                                @if($isDying)
                                    <span class="text-orange-300">Dying Gasp</span>
                                @elseif($isLos)
                                    <span class="oi-muted" title="{{ $cause }}">LOS</span>
                                @else
                                    <span class="oi-muted">{{ $cause !== '' ? $cause : '—' }}</span>
                                @endif
                            </td>
                            <td>@if(!is_null($ont->ont_rx_power_dbm))<span class="oi-optical rx">{{ number_format((float) $ont->ont_rx_power_dbm, 2) }} dBm</span>@else<span class="oi-optical-na">—</span>@endif</td>
                            <td>@if(!is_null($ont->ont_tx_power_dbm))<span class="oi-optical tx">{{ number_format((float) $ont->ont_tx_power_dbm, 2) }} dBm</span>@else<span class="oi-optical-na">—</span>@endif</td>
                            <td>{{ is_null($ont->distance_m) ? '—' : number_format((float) $ont->distance_m).' m' }}</td>
                            <td>{{ $ont->last_scraped_at?->diffForHumans() ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="11" class="oi-muted">Tidak ada ONT yang cocok dengan filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="oi-pagination">
            <span>Menampilkan {{ $onts->firstItem() ?? 0 }}–{{ $onts->lastItem() ?? 0 }} dari {{ number_format($onts->total()) }} ONT</span>
            {{ $onts->links() }}
        </div>
    </section>
</x-layouts.dashboard>