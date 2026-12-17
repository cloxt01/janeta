<x-layouts.dashboard title="Detail Incident #{{ $incident->id }}">
    <div class="incident-page">
        <a href="{{ route('incidents.index', ['status' => $incident->resolved_at ? 'resolved' : 'active']) }}" class="incident-back">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            Kembali ke daftar incident
        </a>

        <section class="incident-card">
            <div class="flex flex-wrap items-start justify-between gap-4 px-5 py-5 sm:px-6">
                <div class="min-w-0">
                    <p class="incident-eyebrow">Monitoring / Incident #{{ $incident->id }}</p>
                    <h1 class="incident-title">{{ $incident->title ?: 'Incident #'.$incident->id }}</h1>
                    <p class="incident-description">{{ $incident->event_type ?? 'LOS' }} · {{ $ports->count() }} port terdampak · {{ $customers->count() }} ONT tercatat</p>
                    @if($incident->comment)
                        <p class="mt-2 text-[12px] text-[var(--jn-text-muted)]">{{ $incident->comment }}</p>
                    @endif
                </div>
                <span @class([
                    'incident-detail-status',
                    'is-active' => ! $incident->resolved_at,
                    'is-resolved' => (bool) $incident->resolved_at,
                ])>
                    {{ $incident->resolved_at ? 'Incident selesai' : 'Incident aktif' }}
                </span>
            </div>

            <div class="incident-detail-grid">
                <div class="incident-detail-metric">
                    <p class="incident-detail-label">Mulai</p>
                    <p class="incident-detail-value">{{ $incident->started_at?->format('d M Y H:i:s') ?? '—' }}</p>
                </div>
                <div class="incident-detail-metric">
                    <p class="incident-detail-label">Selesai</p>
                    <p class="incident-detail-value">{{ $incident->resolved_at?->format('d M Y H:i:s') ?? 'Belum pulih' }}</p>
                </div>
                <div class="incident-detail-metric">
                    <p class="incident-detail-label">Port terdampak</p>
                    <p class="incident-detail-value">{{ number_format($ports->count()) }} port</p>
                </div>
                <div class="incident-detail-metric">
                    <p class="incident-detail-label">Durasi</p>
                    <p class="incident-detail-value">{{ $durationLabel }}</p>
                </div>
            </div>

            @if($incident->resolved_at && $downCount > 0)
                <p class="border-t border-[var(--jn-border)] px-5 py-3 text-[11px] leading-relaxed text-[var(--jn-text-muted)] sm:px-6">
                    Incident selesai dengan {{ number_format($downCount) }} ONT down, di bawah threshold {{ number_format($incident->threshold) }}. ONT tersebut belum dihitung pulih.
                </p>
            @endif
        </section>

        <section class="incident-card">
            <div class="incident-section-head">
                <div>
                    <h2 class="text-[13px] font-semibold text-[var(--jn-text-strong)]">Port terdampak</h2>
                    <p class="mt-1 text-[11px] text-[var(--jn-text-muted)]">Setiap port memiliki threshold dan waktu pemulihan sendiri.</p>
                </div>
                <span class="incident-muted-text">{{ $ports->count() }} port</span>
            </div>
            <div class="incident-table-wrap">
                <table class="incident-table">
                    <thead><tr><th>OLT</th><th>Frame / Slot / Port</th><th>Deskripsi</th><th>Threshold</th><th>ONT down</th><th>Mulai</th><th>Pulih</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($ports as $port)
                            <tr>
                                <td class="incident-primary-text">{{ $port->olt_name }}</td>
                                <td>{{ $port->frame }}/{{ $port->slot }}/{{ $port->port }}</td>
                                <td>{{ $port->description ?: '—' }}</td>
                                <td>{{ $port->threshold }} ONT</td>
                                <td>{{ $port->down_count }}</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($port->started_at)->format('d M Y H:i:s') }}</td>
                                <td>{{ $port->resolved_at ? \Illuminate\Support\Carbon::parse($port->resolved_at)->format('d M Y H:i:s') : '—' }}</td>
                                <td><span @class(['incident-status', 'is-resolved' => (bool) $port->resolved_at, 'is-active' => ! $port->resolved_at])>{{ $port->resolved_at ? 'Pulih' : 'Down' }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="incident-empty">Belum ada port pada incident ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="incident-card">
            <div class="incident-section-head">
                <div>
                    <h2 class="text-[13px] font-semibold text-[var(--jn-text-strong)]">Area terdampak</h2>
                    <p class="mt-1 text-[11px] text-[var(--jn-text-muted)]">Pemetaan pelanggan dari database Billing saat incident tercatat.</p>
                </div>
                <span class="incident-muted-text">{{ $areaImpacts->count() }} kelompok area</span>
            </div>
            <div class="incident-table-wrap">
                <table class="incident-table">
                    <thead>
                        <tr>
                            <th>Area</th>
                            <th>Sub-area / Cluster</th>
                            <th>Branch</th>
                            <th>Pelanggan</th>
                            <th>Down</th>
                            <th>Pulih</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($areaImpacts as $area)
                            <tr>
                                <td class="incident-primary-text">{{ $area->area_name }}</td>
                                <td>{{ $area->sub_area_name }}</td>
                                <td>{{ $area->branch_id ?: '—' }}</td>
                                <td class="tabular-nums">{{ number_format($area->total) }}</td>
                                <td class="tabular-nums">{{ number_format($area->down) }}</td>
                                <td class="tabular-nums">{{ number_format($area->recovered) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="incident-empty">Belum ada data area Billing untuk pelanggan pada incident ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="incident-card">
            <div class="incident-section-head">
                <div>
                    <h2 class="text-[13px] font-semibold text-[var(--jn-text-strong)]">ONT terdampak</h2>
                    <p class="mt-1 text-[11px] text-[var(--jn-text-muted)]">Status pemulihan ONT dari seluruh port yang tergabung dalam insiden.</p>
                </div>
                <div class="flex flex-wrap gap-4 text-[11px] tabular-nums">
                    <span class="incident-muted-text">Down <b class="ml-1 font-semibold text-[var(--jn-text-strong)]">{{ number_format($downCount) }}</b></span>
                    <span class="incident-muted-text">Pulih <b class="ml-1 font-semibold text-[var(--jn-ok)]">{{ number_format($recoveredCount) }}</b></span>
                </div>
            </div>

            <div class="incident-table-wrap">
                <table class="incident-table incident-table--detail">
                    <thead>
                        <tr>
                            <th>Port</th>
                            <th>ONT ID</th>
                            <th>ID Pelanggan</th>
                            <th>Nama Pelanggan</th>
                            <th>Area / Cluster</th>
                            <th>Terpantau down</th>
                            <th>Pulih</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($customers as $customer)
                            <tr>
                                <td>{{ $customer->frame }}/{{ $customer->slot }}/{{ $customer->port }}</td>
                                <td class="tabular-nums incident-primary-text">{{ $customer->ont_id }}</td>
                                <td>{{ $customer->customer_id ?: '—' }}</td>
                                <td>{{ $customer->billing_fullname ?: '—' }}</td>
                                <td>{{ $customer->billing_area_name ?: '—' }}{{ $customer->billing_sub_area_name ? ' / ' . $customer->billing_sub_area_name : '' }}</td>
                                <td class="whitespace-nowrap incident-muted-text">{{ $customer->down_at->format('d M Y H:i:s') }}</td>
                                <td class="whitespace-nowrap incident-muted-text">{{ $customer->up_at?->format('d M Y H:i:s') ?? '—' }}</td>
                                <td>
                                    <span @class([
                                        'incident-status',
                                        'is-resolved' => (bool) $customer->up_at,
                                        'is-active' => ! $customer->up_at,
                                    ])>
                                        {{ $customer->up_at ? 'Pulih' : 'Down' }}
                                    </span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="incident-empty">Belum ada data ONT untuk incident ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.dashboard>
