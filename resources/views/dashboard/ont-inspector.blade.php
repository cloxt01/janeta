@php
    $detail = fn ($ont) => route('dashboard.ont.show', $ont);
@endphp

<x-layouts.dashboard :title="'ONT Inspector'">
    @php
        $vendorTotal = max(1, (int) $vendorStats->sum('c'));
        $modelChart = $modelStats->take(6)->values();
        $modelTotal = max(1, (int) $modelChart->sum('c'));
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
        .oi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:14px}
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
        .oi-chart-card{padding:16px 18px;min-width:0}
        .oi-chart-head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:14px}
        .oi-chart-title{color:#eee;font-size:13px;font-weight:650}
        .oi-chart-total{color:#858b96;font-size:11px}
        .oi-chart-body{display:grid;grid-template-columns:150px minmax(0,1fr);align-items:center;gap:18px}
        .oi-donut{width:142px;height:142px;border-radius:50%;display:grid;place-items:center;position:relative;flex:none}
        .oi-donut:after{content:'';position:absolute;inset:19px;border-radius:50%;background:#11151b;border:1px solid rgba(255,255,255,.06)}
        .oi-donut-center{z-index:1;text-align:center;display:grid;gap:3px}
        .oi-donut-center strong{font-size:22px;line-height:1;color:#f5f7fa}
        .oi-donut-center span{font-size:10px;color:#89919d}
        .oi-legend{display:grid;gap:9px;min-width:0}
        .oi-legend-item{display:grid;grid-template-columns:9px minmax(0,1fr) auto;align-items:center;gap:8px;color:#b8c0ca;font-size:11px;text-decoration:none;min-width:0}
        .oi-legend-item:hover{color:#fff}
        .oi-legend-dot{width:8px;height:8px;border-radius:3px}
        .oi-legend-name{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        .oi-legend-value{color:#eef1f5;font-weight:650;font-variant-numeric:tabular-nums}
        .oi-model-note{color:#747d89;font-size:10px;margin-top:10px;line-height:1.5}
        @media(max-width:760px){.oi-chart-body{grid-template-columns:1fr;justify-items:center}.oi-legend{width:100%}}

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
        <section class="jn-card oi-kpi"><span>Total ONT Snapshot</span><strong>{{ number_format($total) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Online</span><strong>{{ number_format($online) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Offline</span><strong>{{ number_format($offline) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Dying Gasp</span><strong>{{ number_format($dyingGasp) }}</strong></section>
    </div>

    <div class="oi-grid">
        <section class="jn-card">
            <div class="jn-card-header"><div class="jn-card-title">Status Pelanggan Billing</div></div>
            <div class="oi-pad">
                @foreach($billingStatuses as $status)
                    <a class="oi-stat" href="{{ request()->fullUrlWithQuery(['billing' => $status, 'page' => null]) }}">
                        <span>{{ $status }}</span><strong>{{ number_format((int) ($billingStats[$status] ?? 0)) }}</strong>
                    </a>
                @endforeach
                <a class="oi-stat" href="{{ request()->fullUrlWithQuery(['billing' => 'unmatched', 'page' => null]) }}"><span>Tanpa pasangan Billing</span><strong>Filter</strong></a>
            </div>
        </section>
        <section class="jn-card oi-chart-card">
            <div class="oi-chart-head"><span class="oi-chart-title">Distribusi Vendor</span><span class="oi-chart-total">{{ number_format($vendorStats->sum('c')) }} ONT</span></div>
            <div class="oi-chart-body">
                <div class="oi-donut" style="background:{{ $vendorDonut }}">
                    <div class="oi-donut-center"><strong>{{ number_format($vendorStats->count()) }}</strong><span>VENDOR</span></div>
                </div>
                <div class="oi-legend">
                    @forelse($vendorStats as $i => $vendor)
                        <a class="oi-legend-item" href="{{ request()->fullUrlWithQuery(['vendor' => $vendor->k, 'page' => null]) }}">
                            <span class="oi-legend-dot" style="background:{{ $chartColors[$i % count($chartColors)] }}"></span>
                            <span class="oi-legend-name">{{ $vendor->k ?: 'Tidak diketahui' }}</span>
                            <span class="oi-legend-value">{{ number_format($vendor->c) }}</span>
                        </a>
                    @empty
                        <span class="oi-muted">Belum ada data.</span>
                    @endforelse
                </div>
            </div>
        </section>
        <section class="jn-card oi-chart-card">
            <div class="oi-chart-head"><span class="oi-chart-title">Distribusi Model ONT</span><span class="oi-chart-total">Top {{ $modelChart->count() }} model</span></div>
            <div class="oi-chart-body">
                <div class="oi-donut" style="background:{{ $modelDonut }}">
                    <div class="oi-donut-center"><strong>{{ number_format($modelChart->sum('c')) }}</strong><span>ONT</span></div>
                </div>
                <div class="oi-legend">
                    @forelse($modelChart as $i => $model)
                        <a class="oi-legend-item" href="{{ request()->fullUrlWithQuery(['vendor' => $model->vendor, 'model' => $model->model, 'page' => null]) }}">
                            <span class="oi-legend-dot" style="background:{{ $chartColors[$i % count($chartColors)] }}"></span>
                            <span class="oi-legend-name" title="{{ $model->model }}">{{ $model->model ?: 'Model tidak diketahui' }}</span>
                            <span class="oi-legend-value">{{ number_format($model->c) }}</span>
                        </a>
                    @empty
                        <span class="oi-muted">Belum ada data model.</span>
                    @endforelse
                </div>
            </div>
            <p class="oi-model-note">Label model mengikuti identitas/model code yang dilaporkan OLT. Nama pemasaran tidak ditebak jika belum ada mapping perangkat.</p>
        </section>
    </div>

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