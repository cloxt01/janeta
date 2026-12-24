<x-layouts.dashboard title="Detail Customer Health">
    <div style="display:grid;gap:16px;color:var(--jn-text)">
        <a href="{{ route('customers.show', $customerId) }}">← Detail pelanggan</a>
        <h1 style="font-size:24px;font-weight:700">Detail Customer Health</h1>
        <p>{{ $customerId }} · Riwayat 30 hari</p>
        <section class="cs-card">
            <div class="cs-card-head">
                <div><div class="cs-card-title">Customer Health Score</div><div class="cs-card-sub">Riwayat 30 hari · {{ $healthScore->score_date ?? 'Belum dihitung' }}</div></div>
                <a href="{{ route('customers.health') }}">Prioritas cek →</a>
            </div>
            <div class="cs-body">
                @if($healthScore)
                    @php
                        $hs = $healthScore->score;
                        $hf = json_decode($healthScore->factors, true) ?: [];
                        $hc = $hs < 50 ? '#dc2626' : ($hs < 75 ? '#d97706' : ($hs < 90 ? '#ca8a04' : '#16a34a'));
                        $hl = $hs < 50 ? 'Kritis' : ($hs < 75 ? 'Prioritas cek' : ($hs < 90 ? 'Perlu dipantau' : 'Sehat'));
                    @endphp
                    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap">
                        <strong style="font-size:28px;color:{{ $hc }}">{{ $hs }}/100</strong>
                        <span class="cs-pill" style="color:{{ $hc }}">{{ $hl }}</span>
                    </div>
                    <p style="font-size:12px;margin-top:8px">Downtime {{ $hf['downtime_count'] ?? 0 }} kali · {{ round(($hf['downtime_seconds'] ?? 0)/60, 1) }} menit · {{ $hf['incident_count'] ?? 0 }} incident</p>
                    <p style="font-size:11px;color:var(--jn-text-muted)">ONT offline: {{ !empty($hf['ont_offline']) ? 'Ya' : 'Tidak' }} · Downtime berjalan: {{ $hf['ongoing_downtimes'] ?? 0 }}</p>
                    <div style="display:flex;align-items:end;gap:3px;height:64px;margin-top:12px" aria-label="Tren skor harian">
                        @foreach($healthTrend as $day)
                            <div title="{{ $day->score_date }}: {{ $day->score }}/100" style="flex:1;min-width:3px;height:{{ max(3, $day->score) }}%;background:{{ $day->score < 50 ? '#dc2626' : ($day->score < 75 ? '#d97706' : ($day->score < 90 ? '#ca8a04' : '#16a34a')) }};border-radius:3px"></div>
                        @endforeach
                    </div>
                    <small style="color:var(--jn-text-muted)">Tren skor harian (maks. 30 hari)</small>
                @else
                    <p>Belum ada skor. Jalankan perhitungan Customer Health Score terlebih dahulu.</p>
                @endif
            </div>
        </section>


    </div>
</x-layouts.dashboard>
