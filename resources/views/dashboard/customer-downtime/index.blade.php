<x-layouts.dashboard title="Customer Downtime History">
    <style>
        .cd-page{display:grid;gap:16px;max-width:1500px;margin:auto;color:var(--jn-text)}
        .cd-head{display:flex;justify-content:space-between;align-items:flex-start;gap:14px;flex-wrap:wrap}
        .cd-kicker{font-size:10px;letter-spacing:.1em;text-transform:uppercase;color:var(--jn-text-muted)}
        .cd-title{font-size:23px;font-weight:700;color:var(--jn-text-strong);margin-top:4px}
        .cd-sub{font-size:12px;color:var(--jn-text-muted);margin-top:5px}
        .cd-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
        .cd-stat,.cd-panel{background:var(--jn-panel);border:1px solid var(--jn-border);border-radius:11px;min-width:0}
        .cd-stat{padding:14px 16px}.cd-label{font-size:11px;color:var(--jn-text-muted)}
        .cd-value{font-size:24px;font-weight:700;margin-top:8px;color:var(--jn-text-strong);font-variant-numeric:tabular-nums}
        .cd-filters{display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:13px}
        .cd-filters input,.cd-filters select{height:36px;min-width:130px;padding:0 10px;border:1px solid var(--jn-border);border-radius:7px;background:var(--jn-bg);color:var(--jn-text);font-size:11px}
        .cd-filters input{flex:1;min-width:190px}.cd-filters button{height:36px;padding:0 14px;border:0;border-radius:7px;background:#164194;color:#fff;font-size:11px;font-weight:650;cursor:pointer}
        .cd-table-wrap{overflow-x:auto}.cd-table{width:100%;min-width:900px;border-collapse:collapse}
        .cd-table th{padding:11px 13px;text-align:left;color:var(--jn-text-muted);font-size:10px;font-weight:600;border-block:1px solid var(--jn-border);white-space:nowrap}
        .cd-table td{padding:12px 13px;border-bottom:1px solid var(--jn-border-soft);font-size:11px;vertical-align:middle}
        .cd-primary{font-weight:650;color:var(--jn-text-strong)}.cd-muted{color:var(--jn-text-muted)}
        .cd-pill{display:inline-flex;padding:4px 8px;border-radius:20px;font-size:10px;font-weight:650}
        .cd-open{background:rgba(239,98,108,.13);color:#ff858d}.cd-done{background:rgba(34,197,139,.13);color:#22c58b}
        .cd-footer{display:flex;justify-content:space-between;align-items:center;padding:12px 15px;gap:12px;flex-wrap:wrap}
        @media(max-width:760px){.cd-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.cd-title{font-size:20px}}
    </style>
    <div class="cd-page">
        <header class="cd-head">
            <div><div class="cd-kicker">Customer Operations · Network Availability</div><h1 class="cd-title">Customer Downtime History</h1><p class="cd-sub">Riwayat down dan recovery ONT berdasarkan hasil scraper summary OLT.</p></div>
        </header>
        <section class="cd-stats">
            <div class="cd-stat"><div class="cd-label">Total outage</div><div class="cd-value">{{ number_format($stats['total']) }}</div></div>
            <div class="cd-stat"><div class="cd-label">Sedang down</div><div class="cd-value" style="color:#ff858d">{{ number_format($stats['ongoing']) }}</div></div>
            <div class="cd-stat"><div class="cd-label">Recovered</div><div class="cd-value" style="color:#22c58b">{{ number_format($stats['recovered']) }}</div></div>
            <div class="cd-stat"><div class="cd-label">Akumulasi downtime</div><div class="cd-value" style="font-size:19px">@php $totalDays=intdiv($stats['downtime'],86400); $totalHours=intdiv($stats['downtime']%86400,3600); $totalMinutes=intdiv($stats['downtime']%3600,60); @endphp {{ $totalDays }} hari {{ $totalHours }} jam {{ $totalMinutes }} menit</div></div>
        </section>
        <section class="cd-panel">
            <form class="cd-filters" method="GET">
                <input name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Cari customer ID, serial number, OLT, cause...">
                <select name="period">@foreach(['24h'=>'24 jam','7d'=>'7 hari','30d'=>'30 hari','90d'=>'90 hari','all'=>'Semua waktu'] as $value=>$label)<option value="{{ $value }}" @selected($period===$value)>{{ $label }}</option>@endforeach</select>
                <select name="status">@foreach(['all'=>'Semua status','ONGOING'=>'Ongoing','RECOVERED'=>'Recovered'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['status'] ?? 'all')===$value)>{{ $label }}</option>@endforeach</select>
                <select name="olt"><option value="">Semua OLT</option>@foreach($olts as $olt)<option value="{{ $olt->id }}" @selected((string)($filters['olt'] ?? '')===(string)$olt->id)>{{ $olt->name }}</option>@endforeach</select>
                <button type="submit">Terapkan filter</button>
            </form>
            <div class="cd-table-wrap"><table class="cd-table">
                <thead><tr><th>Customer</th><th>Serial Number</th><th>OLT / Position</th><th>Down time</th><th>Up time</th><th>Durasi</th><th>Penyebab</th><th>Status</th></tr></thead>
                <tbody>
                @forelse($histories as $item)
                    @php
                        $seconds = (int) ($item->duration_seconds ?? now()->diffInSeconds($item->down_at));
                        $days = intdiv($seconds, 86400);
                        $hours = intdiv($seconds % 86400, 3600);
                        $minutes = intdiv($seconds % 3600, 60);
                        $remainingSeconds = $seconds % 60;
                    @endphp
                    <tr>
                        <td><div class="cd-primary">{{ $item->customer_name ?: ($item->customer_id ?: 'Belum terpetakan') }}</div><div class="cd-muted">{{ $item->customer_id ?: '—' }}</div></td>
                        <td class="cd-muted">{{ $item->serial_number }}</td>
                        <td><div class="cd-primary">{{ $item->olt?->name ?? 'OLT #'.$item->olt_id }}</div><div class="cd-muted">{{ $item->frame }}/{{ $item->slot }}/{{ $item->port }} · ONT {{ $item->ont_id }}</div></td>
                        <td class="cd-muted">{{ $item->down_at?->format('d M Y H:i:s') }}</td>
                        <td class="cd-muted">{{ $item->up_at?->format('d M Y H:i:s') ?? '—' }}</td>
                        <td class="cd-primary">{{ $days }} hari {{ $hours }} jam {{ $minutes }} menit{{ $days === 0 && $hours === 0 && $minutes === 0 ? ' '.$remainingSeconds.' detik' : '' }}</td>
                        <td class="cd-muted">{{ $item->down_cause ?: 'Unknown' }}</td>
                        <td><span class="cd-pill {{ $item->status==='ONGOING'?'cd-open':'cd-done' }}">{{ $item->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="text-align:center;padding:35px;color:var(--jn-text-muted)">Belum ada riwayat downtime untuk filter ini.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            @if($histories->hasPages())<div class="cd-footer"><span class="cd-muted">{{ $histories->firstItem() }}–{{ $histories->lastItem() }} dari {{ number_format($histories->total()) }}</span><div class="jn-pagination">{{ $histories->links('pagination::tailwind') }}</div></div>@endif
        </section>
    </div>
</x-layouts.dashboard>
