<x-layouts.dashboard title="Customer Inspector">
    <style>
        .ci-page{display:grid;gap:16px;max-width:1500px;margin:0 auto;color:var(--jn-text)}
        .ci-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap}
        .ci-kicker{font-size:10px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:var(--jn-text-muted)}
        .ci-title{margin-top:5px;font-size:25px;font-weight:700;letter-spacing:-.035em;color:var(--jn-text-strong)}
        .ci-subtitle{margin-top:6px;color:var(--jn-text-muted);font-size:12px}
        .ci-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
        .ci-stat,.ci-card{min-width:0;border:1px solid var(--jn-border);border-radius:13px;background:var(--jn-panel)}
        .ci-stat{padding:15px 16px}
        .ci-stat-label{font-size:11px;color:var(--jn-text-muted)}
        .ci-stat-value{margin-top:7px;font-size:23px;font-weight:700;color:var(--jn-text-strong);font-variant-numeric:tabular-nums}
        .ci-toolbar{display:flex;gap:9px;flex-wrap:wrap;padding:14px;border-bottom:1px solid var(--jn-border)}
        .ci-input{height:40px;min-width:220px;flex:1;padding:0 12px;border:1px solid var(--jn-border);border-radius:9px;background:var(--jn-surface-2);color:var(--jn-text-strong);font:inherit;font-size:12px;outline:none}
        .ci-input:focus{border-color:var(--jn-primary);box-shadow:0 0 0 3px var(--jn-primary-soft)}
        .ci-button{height:40px;padding:0 16px;border:1px solid var(--jn-primary);border-radius:9px;background:var(--jn-primary);color:#fff;font-size:12px;font-weight:650;cursor:pointer}
        .ci-button:hover{background:var(--jn-primary-hover)}
        .ci-table-wrap{overflow-x:auto}
        .ci-table{width:100%;min-width:760px;border-collapse:collapse;text-align:left}
        .ci-table th{padding:12px 15px;border-bottom:1px solid var(--jn-border);background:var(--jn-surface-2);color:var(--jn-text-muted);font-size:10px;text-transform:uppercase;letter-spacing:.06em}
        .ci-table td{padding:13px 15px;border-bottom:1px solid var(--jn-line-soft);font-size:11px;color:var(--jn-text);vertical-align:middle}
        .ci-table tr:last-child td{border-bottom:0}
        .ci-table tbody tr:hover{background:var(--jn-panel-hover)}
        .ci-name{font-weight:650;color:var(--jn-text-strong)}
        .ci-muted{display:block;margin-top:4px;color:var(--jn-text-muted);font-size:10px}
        .ci-status{display:inline-flex;padding:4px 8px;border-radius:999px;background:var(--jn-surface-2);border:1px solid var(--jn-border);font-size:10px;font-weight:650}
        .ci-status.active{color:var(--jn-ok)}
        .ci-status.dismantle{color:var(--jn-warn)}
        .ci-open{display:inline-flex;align-items:center;justify-content:center;gap:6px;min-height:34px;padding:7px 11px;border:1px solid var(--jn-border);border-radius:9px;background:var(--jn-surface-2);color:var(--jn-text-strong);font-size:11px;font-weight:700;text-decoration:none;white-space:nowrap;transition:background .16s ease,border-color .16s ease,box-shadow .16s ease}
        .ci-open:hover{background:var(--jn-panel-hover);border-color:var(--jn-primary);color:var(--jn-text-strong);box-shadow:0 0 0 2px var(--jn-primary-soft)}
        .ci-open:focus-visible{outline:3px solid var(--jn-focus);outline-offset:2px}
        .ci-empty{padding:38px 18px;text-align:center;color:var(--jn-text-muted);font-size:12px}
        .ci-pagination{padding:14px;border-top:1px solid var(--jn-border)}
        @media(max-width:800px){.ci-stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
    </style>
    <div class="ci-page">
        <header class="ci-head">
            <div>
                <div class="ci-kicker">Customer operations · Billing + Network</div>
                <h1 class="ci-title">Customer Inspector</h1>
                <p class="ci-subtitle">Satu tempat untuk menelusuri identitas pelanggan, perangkat ONT, dan riwayat layanan.</p>
            </div>
            <a class="ci-button" href="{{ route('customers.health') }}">Prioritas cek pelanggan →</a>
        </header>

        <section class="ci-stats">
            <div class="ci-stat"><div class="ci-stat-label">Total pelanggan</div><div class="ci-stat-value">{{ number_format($statusCounts->sum()) }}</div></div>
            <div class="ci-stat"><div class="ci-stat-label">Active</div><div class="ci-stat-value">{{ number_format((int) ($statusCounts['Active'] ?? 0)) }}</div></div>
            <div class="ci-stat"><div class="ci-stat-label">Dismantle</div><div class="ci-stat-value">{{ number_format((int) ($statusCounts['Dismantle'] ?? 0)) }}</div></div>
            <div class="ci-stat"><div class="ci-stat-label">Status lainnya</div><div class="ci-stat-value">{{ number_format(max(0, $statusCounts->sum() - (int) ($statusCounts['Active'] ?? 0) - (int) ($statusCounts['Dismantle'] ?? 0))) }}</div></div>
        </section>

        <section class="ci-card">
            <form method="GET" action="{{ route('customers.index') }}" class="ci-toolbar">
                <input class="ci-input" type="search" name="q" value="{{ $search }}" placeholder="Cari Customer ID, nama, telepon, username, atau Serial Number ONT...">
                <button class="ci-button" type="submit"><i data-lucide="search" class="inline-block w-4 h-4 mr-1"></i> Cari pelanggan</button>
                @if($search !== '')<a class="ci-button" href="{{ route('customers.index') }}" style="display:inline-flex;align-items:center;background:transparent;color:var(--jn-text);border-color:var(--jn-border)">Reset</a>@endif
            </form>
            <div class="ci-table-wrap">
                <table class="ci-table">
                    <thead><tr><th>Pelanggan</th><th>Status Billing</th><th>Telepon</th><th>Wilayah</th><th></th></tr></thead>
                    <tbody>
                    @forelse($customers as $item)
                        <tr>
                            <td><a class="ci-name" href="{{ route('customers.show', $item->customer_id) }}">{{ $item->fullname ?: 'Tanpa nama' }}</a><span class="ci-muted">{{ $item->customer_id }} · {{ $item->username ?: 'Username belum tersedia' }}</span></td>
                            <td><span class="ci-status {{ strtolower($item->status_customer ?? '') }}">{{ $item->status_customer ?: 'Unknown' }}</span></td>
                            <td>{{ $item->phonenumber ?: '—' }}</td>
                            <td>{{ $item->branch_name ?: '—' }}<span class="ci-muted">{{ $item->area_name ?: 'Area —' }} · {{ $item->sub_area_name ?: 'Sub Area —' }}</span><span class="ci-muted">{{ $item->city_name ?: 'Kota —' }} · {{ $item->kelurahan_name ?: 'Kelurahan —' }}</span></td>
                            <td><a class="ci-open" href="{{ route('customers.show', $item->customer_id) }}">Buka detail →</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="ci-empty">{{ $search !== '' ? 'Tidak ada pelanggan yang cocok dengan pencarian.' : 'Belum ada data pelanggan.' }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="ci-pagination">{{ $customers->links() }}</div>
        </section>
    </div>
</x-layouts.dashboard>
