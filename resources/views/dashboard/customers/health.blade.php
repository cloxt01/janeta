<x-layouts.dashboard title="Prioritas cek pelanggan">
    <div style="display:grid;gap:16px">
        <div>
            <h1 style="font-size:24px;font-weight:700">Prioritas cek pelanggan</h1>
            <p style="color:var(--jn-text-muted)">Skor terendah ditampilkan lebih dahulu. Perhitungan terakhir: {{ $date ?: 'Belum tersedia' }}.</p>
            <a href="{{ route('customers.index') }}">← Customer Intelligence</a>
        </div>
        <div style="overflow-x:auto;border:1px solid var(--jn-border);border-radius:12px;background:var(--jn-panel)">
            <table style="width:100%;text-align:left;border-collapse:collapse">
                <thead><tr><th>Pelanggan</th><th>Skor</th><th>Downtime</th><th>Durasi</th><th>Incident</th><th>Detail</th></tr></thead>
                <tbody>
                @forelse($scores as $row)
                    @php
                        $f = json_decode($row->factors, true) ?: [];
                        $color = $row->score < 50 ? '#dc2626' : ($row->score < 75 ? '#d97706' : '#ca8a04');
                    @endphp
                    <tr style="border-top:1px solid var(--jn-border)">
                        <td><strong>{{ $names[$row->customer_id] ?? $row->customer_id }}</strong><br><small>{{ $row->customer_id }}</small></td>
                        <td><strong style="color:{{ $color }}">{{ $row->score }}/100</strong></td>
                        <td>{{ $f['downtime_count'] ?? 0 }} kali</td>
                        <td>{{ round(($f['downtime_seconds'] ?? 0)/60, 1) }} menit</td>
                        <td>{{ $f['incident_count'] ?? 0 }}</td>
                        <td><a href="{{ route('customers.show', $row->customer_id) }}">Buka →</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6">Belum ada pelanggan dengan skor di bawah 90.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $scores->links() }}
    </div>
    <style>
        th,td{padding:12px} 
    </style>
</x-layouts.dashboard>
