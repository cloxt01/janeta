@php
    $online = strtolower((string) $ont->run_state) === 'online';
    $value = fn ($val, $suffix = '') => filled($val) ? $val.$suffix : '—';
    $groups = [
        'Pelanggan' => [
            'ID Pelanggan' => $value($ont->customer_id),
            'Nama' => $value($ont->customer_name),
            'Deskripsi' => $value($ont->description),
        ],
        'Perangkat ONT' => [
            'Serial Number' => $value($ont->serial_number),
            'Vendor' => $value($ont->ont_vendor),
            'Model' => $value($ont->ont_model),
            'Dual Band' => is_null($ont->ont_dual_band) ? '—' : ($ont->ont_dual_band ? 'Ya' : 'Tidak'),
        ],
        'Lokasi di OLT' => [
            'OLT' => $value($ont->olt?->name),
            'Posisi' => "{$ont->frame}/{$ont->slot}/{$ont->port} · ONT ID {$ont->ont_id}",
            'Jarak' => $value($ont->distance_m, ' m'),
        ],
        'Status' => [
            'Run State' => $value($ont->run_state),
            'Control Flag' => $value($ont->control_flag),
            'Last Up' => $value($ont->last_up_time),
            'Last Down' => $value($ont->last_down_time),
            'Down Cause' => $value($ont->last_down_cause),
        ],
    ];
@endphp

<x-layouts.dashboard :title="'Detail ONT'">
    <style>
        .od-head{display:flex;align-items:flex-start;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:18px}
        .od-title{font-size:20px;font-weight:650;color:#eee}
        .od-meta{margin-top:5px;color:#888;font-size:12px}
        .od-badge{display:inline-block;margin-left:8px;padding:3px 9px;border-radius:99px;font-size:11px;background:rgba(255,90,90,.12);color:#ff9292}
        .od-badge.ok{background:rgba(80,210,140,.12);color:#65d995}
        .od-actions{display:flex;gap:8px;flex-wrap:wrap}
        .od-btn{display:inline-flex;align-items:center;padding:8px 13px;border:1px solid var(--jn-border);border-radius:8px;background:#252525;color:#ddd;font-size:12px;text-decoration:none}
        .od-btn.primary{background:var(--jn-green);border-color:var(--jn-green);color:#fff}
        .od-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:14px}
        .od-body{padding:8px 17px 16px;margin:0}
        .od-row{display:flex;justify-content:space-between;gap:16px;padding:10px 0;border-bottom:1px solid rgba(255,255,255,.06);font-size:12.5px}
        .od-row:last-child{border-bottom:0}
        .od-row dt{color:#888}.od-row dd{margin:0;color:#eee;text-align:right;overflow-wrap:anywhere}
        .od-distance{margin-bottom:14px;padding:16px 18px}
        .od-distance small{display:block;color:#888;font-size:11px}
        .od-distance strong{display:block;margin-top:4px;color:#eee;font-size:24px}
    </style>

    <div class="od-head">
        <div>
            <div class="od-title">
                {{ $ont->customer_name ?: $ont->serial_number }}
                <span class="od-badge {{ $online ? 'ok' : '' }}">{{ $ont->run_state ?? 'Unknown' }}</span>
            </div>
            <div class="od-meta">
                {{ $ont->serial_number }} · {{ $ont->olt?->name ?? 'OLT' }} · {{ $ont->frame }}/{{ $ont->slot }}/{{ $ont->port }} · ONT ID {{ $ont->ont_id }}
                @if($ont->last_scraped_at) · diperbarui {{ $ont->last_scraped_at->format('d M Y H:i:s') }} @endif
            </div>
        </div>
        <div class="od-actions">
            <a href="{{ url()->previous() }}" class="od-btn">Kembali</a>
            @can('ont.lookup')
                <a href="{{ route('dashboard.ont') }}" class="od-btn primary">Cek realtime ke OLT</a>
            @endcan
        </div>
    </div>

    <section class="jn-card od-distance">
        <small>Jarak ONT ke OLT</small>
        <strong>{{ filled($ont->distance_m) ? number_format((float) $ont->distance_m).' meter' : '—' }}</strong>
    </section>

    <div class="od-grid">
        @foreach($groups as $title => $rows)
            <section class="jn-card">
                <div class="jn-card-header"><div class="jn-card-title">{{ $title }}</div></div>
                <dl class="od-body">
                    @foreach($rows as $label => $val)
                        <div class="od-row"><dt>{{ $label }}</dt><dd>{{ $val }}</dd></div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>
</x-layouts.dashboard>
