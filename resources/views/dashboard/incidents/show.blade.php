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
                    <h1 class="incident-title">{{ $incident->olt_name ?? "OLT #{$incident->olt_id}" }}</h1>
                    <p class="incident-description">
                        Port {{ $incident->frame }}/{{ $incident->slot }}/{{ $incident->port }}
                        @if($portDescription)
                            · {{ $portDescription }}
                        @endif
                        @if($incident->olt_host)
                            · {{ $incident->olt_host }}
                        @endif
                    </p>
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
                    <p class="incident-detail-label">Ambang incident</p>
                    <p class="incident-detail-value">{{ number_format($incident->threshold) }} ONT</p>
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
                    <h2 class="text-[13px] font-semibold text-[var(--jn-text-strong)]">ONT terdampak</h2>
                    <p class="mt-1 text-[11px] text-[var(--jn-text-muted)]">Status pemulihan untuk setiap ONT yang tercatat.</p>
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
                            <th>ONT ID</th>
                            <th>ID Pelanggan</th>
                            <th>Terpantau down</th>
                            <th>Pulih</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($customers as $customer)
                            <tr>
                                <td class="tabular-nums incident-primary-text">{{ $customer->ont_id }}</td>
                                <td>{{ $customer->customer_id ?: '—' }}</td>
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
                                <td colspan="5" class="incident-empty">Belum ada data ONT untuk incident ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.dashboard>
