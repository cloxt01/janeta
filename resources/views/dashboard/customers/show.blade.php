<x-layouts.dashboard title="Customer 360°">
    <style>
        .cs-page{display:grid;gap:15px;max-width:1500px;margin:0 auto;color:var(--jn-text)}
        .cs-back{display:inline-flex;align-items:center;gap:7px;color:var(--jn-text-muted);font-size:11px;font-weight:600}
        .cs-back:hover{color:var(--jn-primary)}
        .cs-hero{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:20px;border:1px solid var(--jn-border);border-radius:14px;background:var(--jn-panel)}
        .cs-kicker{font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:var(--jn-text-muted);font-weight:700}
        .cs-name{margin-top:5px;font-size:25px;line-height:1.2;font-weight:700;letter-spacing:-.035em;color:var(--jn-text-strong)}
        .cs-id{margin-top:6px;font:12px ui-monospace,monospace;color:var(--jn-text-muted)}
        .cs-status{display:inline-flex;padding:6px 10px;border:1px solid var(--jn-border);border-radius:999px;background:var(--jn-surface-2);font-size:11px;font-weight:700}
        .cs-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
        .cs-metric,.cs-card{min-width:0;border:1px solid var(--jn-border);border-radius:12px;background:var(--jn-panel)}
        .cs-metric{padding:14px 15px}
        .cs-metric-label{font-size:10px;color:var(--jn-text-muted)}
        .cs-metric-value{margin-top:7px;font-size:22px;font-weight:700;color:var(--jn-text-strong);font-variant-numeric:tabular-nums}
        .cs-card{overflow:hidden}
        .cs-card-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 16px;border-bottom:1px solid var(--jn-border)}
        .cs-card-title{font-size:13px;font-weight:700;color:var(--jn-text-strong)}
        .cs-card-sub{margin-top:3px;font-size:10px;color:var(--jn-text-muted)}
        .cs-body{padding:15px 16px}
        .cs-info{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
        .cs-field{min-width:0}.cs-label{font-size:10px;color:var(--jn-text-muted)}.cs-value{margin-top:4px;font-size:12px;font-weight:600;color:var(--jn-text-strong);overflow-wrap:anywhere}
        .cs-table-wrap{overflow-x:auto}.cs-table{width:100%;min-width:700px;border-collapse:collapse;text-align:left}
        .cs-table th{padding:11px 14px;background:var(--jn-surface-2);border-bottom:1px solid var(--jn-border);font-size:10px;color:var(--jn-text-muted);text-transform:uppercase;letter-spacing:.05em}
        .cs-table td{padding:12px 14px;border-bottom:1px solid var(--jn-line-soft);font-size:11px;vertical-align:top}
        .cs-table tr:last-child td{border-bottom:0}
        .cs-primary{font-weight:650;color:var(--jn-text-strong)}.cs-muted{display:block;margin-top:4px;color:var(--jn-text-muted);font-size:10px}
        .cs-pill{display:inline-flex;padding:4px 7px;border:1px solid var(--jn-border);border-radius:999px;background:var(--jn-surface-2);font-size:10px;font-weight:650}
        .cs-pill.online,.cs-pill.recovered,.cs-pill.success{color:var(--jn-ok)}
        .cs-pill.offline,.cs-pill.ongoing,.cs-pill.failed{color:var(--jn-danger)}
        .cs-empty{padding:24px;text-align:center;color:var(--jn-text-muted);font-size:11px}
        .cs-log{white-space:pre-wrap;overflow-wrap:anywhere;max-width:520px;max-height:140px;overflow:auto;font:10px/1.5 ui-monospace,monospace;color:var(--jn-text-muted)}
        @media(max-width:950px){.cs-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.cs-info{grid-template-columns:repeat(2,minmax(0,1fr))}}
        @media(max-width:560px){.cs-info{grid-template-columns:1fr}.cs-name{font-size:22px}}
    </style>
    <div class="cs-page">
        <a class="cs-back" href="{{ route('customers.index') }}"><i data-lucide="arrow-left" class="w-4 h-4"></i> Kembali ke Customer Intelligence</a>

        <section class="cs-hero">
            <div>
                <div class="cs-kicker">Customer 360° · Billing + JANETA</div>
                <h1 class="cs-name">{{ $customer->fullname ?: 'Pelanggan tanpa nama' }}</h1>
                <div class="cs-id">{{ $customer->customer_id }}</div>
            </div>
            <span class="cs-status">{{ $customer->status_customer ?: 'Status tidak diketahui' }}</span>
        </section>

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

        @if($operationalInsight)
            <section style="display:flex;gap:10px;align-items:flex-start;padding:13px 15px;border:1px solid color-mix(in srgb,var(--jn-warn) 35%,var(--jn-border));border-radius:11px;background:var(--jn-warn-bg);color:var(--jn-text);font-size:12px;line-height:1.6">
                <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0" style="color:var(--jn-warn)"></i>
                <span>{{ $operationalInsight }}</span>
            </section>
        @endif

        <section class="cs-grid">
            <div class="cs-metric"><div class="cs-metric-label">Total ONT unik</div><div class="cs-metric-value">{{ number_format($lifecycle->count()) }}</div></div>
            <div class="cs-metric"><div class="cs-metric-label">ONT aktif</div><div class="cs-metric-value">{{ number_format($currentOnts->count()) }}</div></div>
            <div class="cs-metric"><div class="cs-metric-label">Downtime tercatat</div><div class="cs-metric-value">{{ number_format($downtimes->count()) }}</div></div>
            <div class="cs-metric"><div class="cs-metric-label">Downtime total tercatat</div><div class="cs-metric-value">{{ intdiv($totalDowntimeSeconds, 86400) }}d {{ gmdate('H:i:s', $totalDowntimeSeconds) }}</div></div>
        </section>

        <section class="cs-card">
            <div class="cs-card-head"><div><div class="cs-card-title">Informasi pelanggan</div><div class="cs-card-sub">Data langsung dari Billing · password dan kredensial tidak ditampilkan</div></div></div>
            <div class="cs-body cs-info">
                <div class="cs-field"><div class="cs-label">Nomor telepon</div><div class="cs-value">{{ $customer->phonenumber ?: '—' }}</div></div>
                <div class="cs-field"><div class="cs-label">Customer Category</div><div class="cs-value">{{ $customer->customer_category_name ?: '—' }}</div></div>
                <div class="cs-field"><div class="cs-label">Branch</div><div class="cs-value">{{ $customer->branch_name ?: ($customer->branch_id ?: '—') }}</div></div>
                <div class="cs-field"><div class="cs-label">Area</div><div class="cs-value">{{ $customer->area_name ?: ($customer->area_id ?: '—') }}</div></div>
                <div class="cs-field"><div class="cs-label">Sub Area</div><div class="cs-value">{{ $customer->sub_area_name ?: ($customer->sub_area_id ?: '—') }}</div></div>
                <div class="cs-field"><div class="cs-label">Kota</div><div class="cs-value">{{ $customer->city_name ?: '—' }}</div></div>
                <div class="cs-field"><div class="cs-label">Kelurahan</div><div class="cs-value">{{ $customer->kelurahan_name ?: ($customer->kelurahan_id ?: '—') }}</div></div>
                <div class="cs-field"><div class="cs-label">Alamat</div><div class="cs-value">{{ $customer->address ?: '—' }}</div></div>
                <div class="cs-field"><div class="cs-label">Terdaftar sejak</div><div class="cs-value">{{ $customer->created_at ?: '—' }}</div></div>
            </div>
        </section>

        @if($canViewPppoeCredentials)
        <section class="cs-card">
            <div class="cs-card-head">
                <div>
                    <div class="cs-card-title">Akun PPPoE</div>
                    <div class="cs-card-sub">Kredensial dari Billing · hanya dapat dibuka oleh user dengan permission khusus</div>
                </div>
                <button type="button" class="ci-button" id="pppoe-reveal-button" style="height:34px;padding:0 12px;font-size:11px" data-url="{{ route('customers.pppoe-credentials', $customer->customer_id) }}">
                        <i data-lucide="eye" class="inline-block w-3.5 h-3.5 mr-1"></i> Lihat Username &amp; Password
                </button>
            </div>
            <div class="cs-body">
                    <div id="pppoe-credentials-result" class="cs-info" aria-live="polite">
                        <div class="cs-field"><div class="cs-label">Username</div><div class="cs-value" id="pppoe-username">Belum ditampilkan</div></div>
                        <div class="cs-field"><div class="cs-label">Password</div><div class="cs-value" id="pppoe-password">Belum ditampilkan</div></div>
                        <div class="cs-field"><div class="cs-label">Status</div><div class="cs-value" id="pppoe-status">—</div></div>
                        <div class="cs-field"><div class="cs-label">Registration Date</div><div class="cs-value" id="pppoe-registration">—</div></div>
                        <div class="cs-field"><div class="cs-label">Expiration</div><div class="cs-value" id="pppoe-expiration">—</div></div>
                    </div>
                    <p id="pppoe-error" class="cs-muted" role="alert"></p>
            </div>
        </section>
            <script>
                (() => {
                    const button = document.getElementById('pppoe-reveal-button');
                    if (!button) return;
                    button.addEventListener('click', async () => {
                        const error = document.getElementById('pppoe-error');
                        error.textContent = '';
                        button.disabled = true;
                        button.textContent = 'Memuat kredensial...';
                        try {
                            const response = await fetch(button.dataset.url, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                },
                                credentials: 'same-origin',
                            });
                            const payload = await response.json();
                            if (!response.ok) throw new Error(payload.message || 'Gagal mengambil kredensial PPPoE.');
                            document.getElementById('pppoe-username').textContent = payload.username || '—';
                            document.getElementById('pppoe-password').textContent = payload.password || '—';
                            document.getElementById('pppoe-status').textContent = payload.status || '—';
                            document.getElementById('pppoe-registration').textContent = payload.registration_date || '—';
                            document.getElementById('pppoe-expiration').textContent = payload.expiration || '—';
                            button.textContent = 'Muat ulang kredensial';
                        } catch (e) {
                            error.textContent = e.message;
                            button.textContent = 'Coba lagi';
                        } finally {
                            button.disabled = false;
                        }
                    });
                })();
            </script>
        @endif

        <section class="cs-card">
            <div class="cs-card-head">
                <div><div class="cs-card-title">Riwayat ONT</div><div class="cs-card-sub">Satu baris per serial number · status perangkat saat ini atau arsip terakhir · waktu terakhir terlihat di OLT</div></div>
                <span class="cs-pill">{{ $lifecycle->count() }} ONT unik</span>
            </div>
            <div class="cs-table-wrap"><table class="cs-table"><thead><tr><th>Serial Number</th><th>Vendor / Model</th><th>Lokasi terakhir</th><th>Status perangkat</th><th>Status OLT terakhir</th><th>RX / TX (dBm)</th><th>Terakhir terlihat</th><th>Diarsipkan</th></tr></thead><tbody>
            @forelse($lifecycle as $item)
                <tr>
                    <td class="cs-primary">{{ $item->serial_number }}</td>
                    <td>{{ $item->vendor ?: '—' }} / {{ $item->model ?: '—' }}</td>
                    <td>{{ $item->olt_name ?: '—' }}<span class="cs-muted">F{{ $item->frame ?? '—' }}/S{{ $item->slot ?? '—' }}/P{{ $item->port ?? '—' }} · ONT {{ $item->ont_id ?? '—' }}</span></td>
                    <td><span class="cs-pill {{ $item->type === 'current' ? 'online' : '' }}">{{ $item->status_label }}</span></td>
                    <td>{{ $item->run_state ?: '—' }}@if($item->type === 'archived' && $item->reason)<span class="cs-muted">{{ $item->reason }}</span>@endif</td>
                    <td>{{ $item->rx_power ?? '—' }} / {{ $item->tx_power ?? '—' }}</td>
                    <td>{{ $item->last_seen_at ?: '—' }}</td>
                    <td>{{ $item->archived_at ?: '—' }}</td>
                </tr>
            @empty<tr><td colspan="8" class="cs-empty">Belum ada data ONT dari snapshot aktif maupun arsip.</td></tr>@endforelse
            </tbody></table></div>
        </section>

        <section class="cs-card">
            <div class="cs-card-head"><div><div class="cs-card-title">Mapping ONT Billing</div><div class="cs-card-sub">Data ONT dari database Billing untuk pembanding identitas perangkat</div></div></div>
            <div class="cs-table-wrap"><table class="cs-table"><thead><tr><th>Serial Number</th><th>Brand / Tipe</th><th>Posisi</th><th>Fetched</th><th>Catatan</th></tr></thead><tbody>
            @forelse($billingOnts as $ont)
                <tr><td class="cs-primary">{{ $ont->serial_number ?: '—' }}</td><td>{{ $ont->brand ?: '—' }} / {{ $ont->tipe ?: '—' }}</td><td>{{ $ont->frame ?? '—' }}/{{ $ont->slot ?? '—' }}/{{ $ont->port ?? '—' }}</td><td>{{ $ont->fetched_at ?: '—' }}</td><td>{{ $ont->note ?: '—' }}</td></tr>
            @empty<tr><td colspan="5" class="cs-empty">Tidak ada mapping ONT pada Billing.</td></tr>@endforelse
            </tbody></table></div>
        </section>

        <section class="cs-card">
            <div class="cs-card-head"><div><div class="cs-card-title">Riwayat konektivitas / downtime</div><div class="cs-card-sub">Durasi yang tersedia mengikuti pencatatan customer downtime</div></div>@if($ongoingDowntimes)<span class="cs-pill ongoing">{{ $ongoingDowntimes }} ongoing</span>@endif</div>
            <div class="cs-table-wrap"><table class="cs-table"><thead><tr><th>Down At</th><th>Up At</th><th>Durasi</th><th>SN</th><th>Penyebab</th><th>Status</th></tr></thead><tbody>
            @forelse($downtimes as $row)
                <tr><td>{{ $row->down_at }}</td><td>{{ $row->up_at ?: 'Belum pulih' }}</td><td>{{ $row->duration_seconds !== null ? gmdate('H:i:s', (int) $row->duration_seconds) : '—' }}</td><td>{{ $row->serial_number ?: '—' }}</td><td>{{ $row->down_cause ?: '—' }}</td><td><span class="cs-pill {{ strtolower($row->status ?? '') }}">{{ $row->status ?: 'Unknown' }}</span></td></tr>
            @empty<tr><td colspan="6" class="cs-empty">Belum ada catatan downtime.</td></tr>@endforelse
            </tbody></table></div>
        </section>

        <section class="cs-card">
            <div class="cs-card-head"><div><div class="cs-card-title">Incident yang berdampak ke pelanggan</div><div class="cs-card-sub">Insiden port PON yang mencatat customer_id pelanggan ini</div></div></div>
            <div class="cs-table-wrap"><table class="cs-table"><thead><tr><th>Incident</th><th>OLT / Port</th><th>Down At</th><th>Up At</th><th>Status</th></tr></thead><tbody>
            @forelse($incidents as $row)
                <tr><td><a class="cs-primary" href="{{ route('incidents.show', $row->incident_id) }}">#{{ $row->incident_id }}</a></td><td>{{ $row->olt_name ?: 'OLT #'.$row->olt_id }}<span class="cs-muted">F{{ $row->frame }}/S{{ $row->slot }}/P{{ $row->port }} · ONT {{ $row->ont_id }}</span></td><td>{{ $row->down_at }}</td><td>{{ $row->up_at ?: '—' }}</td><td><span class="cs-pill {{ $row->up_at ? 'recovered' : 'ongoing' }}">{{ $row->up_at ? 'Recovered' : 'Ongoing' }}</span></td></tr>
            @empty<tr><td colspan="5" class="cs-empty">Belum ada incident yang tercatat untuk pelanggan ini.</td></tr>@endforelse
            </tbody></table></div>
        </section>

        <section class="cs-card">
            <div class="cs-card-head"><div><div class="cs-card-title">Riwayat provisioning OLT</div><div class="cs-card-sub">Tahapan dan hasil konfigurasi yang tersimpan di olt_provision_logs</div></div></div>
            <div class="cs-table-wrap"><table class="cs-table"><thead><tr><th>Waktu</th><th>Serial Number</th><th>OLT</th><th>Step</th><th>Hasil</th><th>Command / Output</th></tr></thead><tbody>
            @forelse($provisionLogs as $log)
                <tr><td>{{ $log->created_at }}</td><td>{{ $log->serial_number ?: '—' }}</td><td>{{ $log->olt_name ?: 'OLT #'.$log->olt_id }}</td><td>{{ $log->step ?: '—' }}</td><td><span class="cs-pill {{ $log->success ? 'success' : 'failed' }}">{{ $log->success ? 'Success' : 'Failed' }}</span></td><td><details><summary style="cursor:pointer;color:var(--jn-primary)">Lihat detail</summary><pre class="cs-log">{{ trim(($log->command ?? '')."\n".($log->output ?? '')) ?: 'Tidak ada detail' }}</pre></details></td></tr>
            @empty<tr><td colspan="6" class="cs-empty">Belum ada log provisioning.</td></tr>@endforelse
            </tbody></table></div>
        </section>
    </div>
</x-layouts.dashboard>
