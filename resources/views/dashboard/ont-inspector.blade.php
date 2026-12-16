@php
    $detail = fn ($ont) => route('dashboard.ont.show', $ont);
@endphp

<x-layouts.dashboard :title="'ONT Inspector'">
    <style>
        .oi-head{display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:18px}
        .oi-title{margin:0;color:#f2f2f2;font-size:24px;font-weight:650}
        .oi-sub{margin:5px 0 0;color:#888;font-size:12px}
        .oi-kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:10px;margin-bottom:14px}
        .oi-kpi{padding:15px 17px}
        .oi-kpi span{display:block;color:#888;font-size:12px}
        .oi-kpi strong{display:block;margin-top:7px;color:#eee;font-size:24px}
        .oi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px;margin-bottom:14px}
        .oi-pad{padding:14px 17px}
        .oi-list{display:grid;gap:7px}
        .oi-list a{display:flex;justify-content:space-between;gap:12px;color:#ddd;text-decoration:none;font-size:12px}
        .oi-list a:hover{color:var(--jn-green)}
        .oi-muted{color:#858585}
        .oi-filter{display:flex;flex-wrap:wrap;gap:8px;padding:14px 17px;border-bottom:1px solid var(--jn-border)}
        .oi-filter input,.oi-filter select{min-width:130px;padding:8px 10px;border:1px solid var(--jn-border);border-radius:8px;background:#171717;color:#ddd;font-size:12px}
        .oi-filter input[type=search]{flex:1;min-width:200px}
        .oi-btn{padding:8px 13px;border:1px solid var(--jn-border);border-radius:8px;background:#252525;color:#ddd;font-size:12px;text-decoration:none}
        .oi-table-wrap{overflow-x:auto}
        .oi-table{width:100%;border-collapse:collapse;font-size:12px}
        .oi-table th,.oi-table td{padding:12px 15px;border-bottom:1px solid rgba(255,255,255,.06);text-align:left;white-space:nowrap}
        .oi-table th{color:#888;font-weight:500}
        .oi-table td{color:#ddd}
        .oi-table a{color:#eee;text-decoration:none;font-weight:600}
        .oi-table a:hover{color:var(--jn-green)}
        .oi-table small{display:block;margin-top:3px;color:#858585;font-size:11px}
        .oi-optical{font-variant-numeric:tabular-nums;font-weight:600}.oi-optical.rx{color:#55c7ff}.oi-optical.tx{color:#c4a5ff}.oi-optical-na{color:#777;font-weight:400}.oi-state{display:inline-flex;align-items:center;gap:7px}
        .oi-state:before{content:'';width:7px;height:7px;border-radius:50%;background:#e5605c}
        .oi-state.online:before{background:#2fbf71;box-shadow:0 0 0 3px rgba(47,191,113,.13)}
        .oi-pagination{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding:13px 17px;color:#888;font-size:12px}
        .oi-pagination nav{display:flex;gap:5px}
        .oi-pagination a,.oi-pagination span{padding:5px 9px;border:1px solid var(--jn-border);border-radius:6px;color:#ccc;text-decoration:none}
    </style>

    <div class="oi-head">
        <div>
            <h1 class="oi-title">ONT Inspector</h1>
            <p class="oi-sub">Inventaris ONT dari hasil scraper summary ·
                {{ $lastScrape ? 'diperbarui '.\Illuminate\Support\Carbon::parse($lastScrape)->diffForHumans() : 'belum ada data' }}
            </p>
        </div>
        <a href="{{ route('dashboard.ont') }}" class="oi-btn">Cek ONT realtime</a>
    </div>

    <div class="oi-kpis">
        <section class="jn-card oi-kpi"><span>Total ONT</span><strong>{{ number_format($total) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Online</span><strong>{{ number_format($online) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Offline (termasuk LOS &amp; Dying Gasp)</span><strong>{{ number_format($offline) }}</strong></section>
        <section class="jn-card oi-kpi"><span>Dying Gasp</span><strong>{{ number_format($dyingGasp) }}</strong></section>
    </div>

    <div class="oi-grid">
        <section class="jn-card">
            <div class="jn-card-header"><div class="jn-card-title">Distribusi Vendor</div></div>
            <div class="oi-pad oi-list">
                @forelse($vendorStats as $vendor)
                    <a href="{{ request()->fullUrlWithQuery(['vendor' => $vendor->k, 'page' => null]) }}">
                        <span>{{ $vendor->k ?: 'Tidak diketahui' }}</span><strong>{{ number_format($vendor->c) }}</strong>
                    </a>
                @empty
                    <span class="oi-muted">Belum ada data.</span>
                @endforelse
            </div>
        </section>
        <section class="jn-card">
            <div class="jn-card-header"><div class="jn-card-title">Model ONT</div></div>
            <div class="oi-pad oi-list">
                @forelse($modelStats->take(10) as $model)
                    <a href="{{ request()->fullUrlWithQuery(['vendor' => $model->vendor, 'model' => $model->model, 'page' => null]) }}">
                        <span>{{ trim(($model->vendor ?? '').' '.($model->model ?: 'Tanpa model')) }}</span><strong>{{ number_format($model->c) }}</strong>
                    </a>
                @empty
                    <span class="oi-muted">Belum ada data.</span>
                @endforelse
            </div>
        </section>
    </div>

    <section class="jn-card">
        <form class="oi-filter" method="GET">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari SN, ID pelanggan, atau nama...">
            <select name="olt"><option value="">Semua OLT</option>@foreach($oltOptions as $id => $name)<option value="{{ $id }}" @selected((string) request('olt') === (string) $id)>{{ $name }}</option>@endforeach</select>
            <select name="vendor"><option value="">Semua vendor</option>@foreach($vendorOptions as $vendor)<option value="{{ $vendor }}" @selected(request('vendor') === $vendor)>{{ $vendor }}</option>@endforeach</select>
            <select name="state"><option value="">Semua status</option><option value="online" @selected(request('state') === 'online')>Online</option><option value="offline" @selected(request('state') === 'offline')>Offline</option></select>
            <button class="oi-btn" type="submit">Filter</button>
            <a class="oi-btn" href="{{ route('tools.ont-inspector') }}">Reset</a>
        </form>

        <div class="oi-table-wrap">
            <table class="oi-table">
                <thead><tr><th>Customer / SN</th><th>OLT / Posisi</th><th>Vendor / Model</th><th>Status</th><th>Last down cause</th><th>RX Power</th><th>TX Power</th><th>Jarak</th><th>Diperbarui</th></tr></thead>
                <tbody>
                    @forelse($onts as $ont)
                        <tr>
                            <td><a href="{{ $detail($ont) }}">{{ $ont->customer_name ?: $ont->serial_number }}</a><small>{{ $ont->customer_id ?: $ont->serial_number }}</small></td>
                            <td>{{ $ont->olt?->name ?? '—' }}<small>{{ $ont->frame }}/{{ $ont->slot }}/{{ $ont->port }} · ID {{ $ont->ont_id }}{{ $ont->port_description ? ' · '.$ont->port_description : '' }}</small></td>
                            <td>{{ $ont->ont_vendor ?: '—' }}<small>{{ $ont->ont_model ?: '—' }}</small></td>
                            <td><span class="oi-state {{ strtolower((string) $ont->run_state) === 'online' ? 'online' : '' }}">{{ $ont->run_state ?: 'Unknown' }}</span></td>
                            <td>
                                @php $cause = trim((string) $ont->last_down_cause); @endphp
                                @if(strtolower((string) $ont->run_state) === 'offline' && preg_match('/\bdying[\s-]*gasp\b/i', $cause))
                                    <span class="text-orange-300">Dying Gasp</span>
                                @elseif(strtolower((string) $ont->run_state) === 'offline' && preg_match('/\b(?:los|losi|lofi|lob|lobi)\b/i', $cause))
                                    <span class="text-slate-400" title="{{ $cause }}">LOS · log</span>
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
                        <tr><td colspan="9" class="oi-muted">Tidak ada ONT yang cocok.</td></tr>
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
