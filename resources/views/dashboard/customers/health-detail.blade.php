<x-layouts.dashboard title="Detail Customer Health">
    <style>
        .hh-page{display:grid;gap:18px;max-width:1300px;margin:auto;color:var(--jn-text)}
        .hh-card{background:var(--jn-panel);border:1px solid var(--jn-border);border-radius:16px;padding:20px;min-width:0}
        .hh-muted{color:var(--jn-text-muted);font-size:12px}
        .hh-title{font-size:16px;font-weight:700;color:var(--jn-text-strong)}
        .hh-top{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}
        .hh-metrics{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px}
        .hh-metric{border:1px solid var(--jn-border);background:var(--jn-panel);border-radius:12px;padding:15px}
        .hh-value{font-size:25px;font-weight:700;margin-top:5px;font-variant-numeric:tabular-nums}
        .hh-chart{width:100%;height:auto;display:block;margin-top:16px;overflow:visible}
        @media(max-width:700px){.hh-metrics{grid-template-columns:repeat(2,minmax(0,1fr))}.hh-card{padding:14px}}
    </style>
    <div class="hh-page">
        <a class="hh-muted" href="{{ route('customers.show', $customerId) }}">← Kembali ke detail pelanggan</a>
        <header class="hh-top">
            <div><div class="hh-muted">Customer Intelligence / Health</div><h1 style="font-size:26px;font-weight:700">Customer Health</h1><div class="hh-muted">{{ $customerId }} · Periode 30 hari</div></div>
            <a href="{{ route('customers.health') }}" class="hh-muted">Prioritas cek →</a>
        </header>
        @if($healthScore)
            @php
                $hs = $healthScore->score;
                $hf = json_decode($healthScore->factors, true) ?: [];
                $hc = $hs < 50 ? '#dc2626' : ($hs < 75 ? '#d97706' : ($hs < 90 ? '#ca8a04' : '#16a34a'));
                $hl = $hs < 50 ? 'Kritis' : ($hs < 75 ? 'Prioritas cek' : ($hs < 90 ? 'Perlu dipantau' : 'Sehat'));
                $days = $healthTrend->values();
                $n = $days->count();
                $points = [];
                foreach ($days as $i => $day) {
                    $x = $n === 1 ? 420 : 48 + 744 * $i / max(1, $n - 1);
                    $y = 180 - 1.5 * max(0, min(100, $day->score));
                    $points[] = ['x' => $x, 'y' => $y, 'day' => $day];
                }
                $line = implode(' ', array_map(fn($p) => $p['x'].','.$p['y'], $points));
            @endphp
            <section class="hh-card hh-top">
                <div><div class="hh-muted">Health Score · {{ $healthScore->score_date }}</div><div style="font-size:42px;font-weight:750;color:{{ $hc }}">{{ $hs }}<span style="font-size:18px"> / 100</span></div><strong style="color:{{ $hc }}">{{ $hl }}</strong></div>
                <div style="flex:1;min-width:150px;max-width:340px"><div style="height:9px;border-radius:9px;background:var(--jn-surface-2);overflow:hidden"><div style="height:100%;width:{{ max(0,min(100,$hs)) }}%;background:{{ $hc }};border-radius:9px"></div></div><div class="hh-muted" style="margin-top:6px">Skor lebih tinggi = kondisi lebih baik</div></div>
            </section>
            <div class="hh-metrics">
                <div class="hh-metric"><div class="hh-muted">Downtime</div><div class="hh-value">{{ $hf['downtime_count'] ?? 0 }}×</div></div>
                <div class="hh-metric"><div class="hh-muted">Durasi downtime</div><div class="hh-value">{{ round(($hf['downtime_seconds'] ?? 0)/60, 1) }} <small style="font-size:12px">menit</small></div></div>
                <div class="hh-metric"><div class="hh-muted">Incident</div><div class="hh-value">{{ $hf['incident_count'] ?? 0 }}</div></div>
                <div class="hh-metric"><div class="hh-muted">ONT offline</div><div class="hh-value" style="color:{{ !empty($hf['ont_offline']) ? '#dc2626' : 'var(--jn-text-strong)' }}">{{ !empty($hf['ont_offline']) ? 'Ya' : 'Tidak' }}</div><div class="hh-muted">{{ $hf['ongoing_downtimes'] ?? 0 }} downtime berjalan</div></div>
            </div>
            <section class="hh-card">
                <div class="hh-title">Timeline Health Score</div>
                <div class="hh-muted">Perubahan skor harian berdasarkan snapshot perhitungan</div>
                @if($n)
                <svg class="hh-chart" viewBox="0 0 820 220" role="img" aria-label="Grafik tren skor harian 0 sampai 100">
                    @foreach([0,25,50,75,100] as $tick)
                        <line x1="48" x2="792" y1="{{ 180-1.5*$tick }}" y2="{{ 180-1.5*$tick }}" stroke="currentColor" opacity=".12" stroke-dasharray="4 4"/>
                        <text x="36" y="{{ 184-1.5*$tick }}" text-anchor="end" font-size="11" fill="currentColor" opacity=".65">{{ $tick }}</text>
                    @endforeach
                    @if($n > 1)
                    <polygon points="{{ $points[0]['x'] }},180 {{ $line }} {{ $points[$n-1]['x'] }},180" fill="{{ $hc }}" opacity=".09"/>
                    <polyline points="{{ $line }}" fill="none" stroke="{{ $hc }}" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>
                    @endif
                    @foreach($points as $i => $p)
                        <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="4" fill="{{ $hc }}"><title>{{ $p['day']->score_date }}: {{ $p['day']->score }}/100</title></circle>
                        @if($i === 0 || $i === $n-1 || ($n > 5 && $i % max(1, (int) ceil($n/5)) === 0 && $i < $n-2))
                        <text x="{{ $p['x'] }}" y="204" text-anchor="middle" font-size="10" fill="currentColor" opacity=".7">{{ \Illuminate\Support\Carbon::parse($p['day']->score_date)->format('d M') }}</text>
                        @endif
                    @endforeach
                </svg>
                @else
                <p class="hh-muted">Belum ada riwayat skor harian.</p>
                @endif
            </section>
        @else
            <section class="hh-card">Belum ada skor. Jalankan perhitungan Customer Health Score terlebih dahulu.</section>
        @endif
    </div>
</x-layouts.dashboard>
