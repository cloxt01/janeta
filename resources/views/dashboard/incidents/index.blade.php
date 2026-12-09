<x-layouts.dashboard title="Incident">
    <div class="incident-page">
        <header class="incident-header">
            <p class="incident-eyebrow">Monitoring · OLT</p>
            <h1 class="incident-title">Incident</h1>
            <p class="incident-description">Riwayat gangguan massal ONT yang terdeteksi dari pemantauan OLT.</p>
        </header>

        <section class="incident-stats" aria-label="Ringkasan incident">
            <div class="incident-stat">
                <div class="incident-stat-label">
                    <span class="incident-stat-dot is-active"></span>
                    Incident aktif
                </div>
                <p class="incident-stat-value is-active">{{ number_format($activeCount) }}</p>
            </div>
            <div class="incident-stat">
                <div class="incident-stat-label">
                    <span class="incident-stat-dot is-resolved"></span>
                    Incident selesai
                </div>
                <p class="incident-stat-value is-resolved">{{ number_format($resolvedCount) }}</p>
            </div>
        </section>

        <section class="incident-card">
            <div class="incident-toolbar">
                <nav class="incident-tabs" aria-label="Filter status incident">
                    @foreach(['active' => 'Aktif', 'resolved' => 'Selesai', 'all' => 'Semua'] as $value => $label)
                        <a href="{{ route('incidents.index', ['status' => $value, 'q' => $search ?: null]) }}"
                           @class(['incident-tab', 'active' => $status === $value])>
                            {{ $label }}
                            @if($value === 'active')
                                <span class="incident-tab-count">{{ number_format($activeCount) }}</span>
                            @elseif($value === 'resolved')
                                <span class="incident-tab-count">{{ number_format($resolvedCount) }}</span>
                            @endif
                        </a>
                    @endforeach
                </nav>

                <form method="GET" action="{{ route('incidents.index') }}" class="incident-search">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <label class="sr-only" for="incident-search">Cari incident</label>
                    <input id="incident-search" name="q" value="{{ $search }}"
                           placeholder="Cari OLT, port, ID, pelanggan" autocomplete="off">
                    <button type="submit">Cari</button>
                </form>
            </div>

            <div class="incident-table-wrap">
                <table class="incident-table">
                    <thead>
                        <tr>
                            <th>Incident / Port</th>
                            <th>Mulai</th>
                            <th>ONT terdampak</th>
                            <th>Durasi</th>
                            <th>Status</th>
                            <th class="text-right">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($incidents as $incident)
                            <tr>
                                <td>
                                    <p class="incident-primary-text">{{ $incident->olt_name ?? "OLT #{$incident->olt_id}" }}</p>
                                    <span class="incident-subtext">
                                        Port {{ $incident->frame }}/{{ $incident->slot }}/{{ $incident->port }}
                                        @if($incident->port_description)
                                            · {{ $incident->port_description }}
                                        @endif
                                        · #{{ $incident->id }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap incident-muted-text">
                                    {{ $incident->started_at?->format('d M Y H:i') ?? '—' }}
                                </td>
                                <td class="tabular-nums incident-primary-text">
                                    {{ number_format($incident->affected_count) }}
                                </td>
                                <td class="whitespace-nowrap incident-muted-text">{{ $incident->duration_label }}</td>
                                <td>
                                    <span @class([
                                        'incident-status',
                                        'is-active' => ! $incident->resolved_at,
                                        'is-resolved' => (bool) $incident->resolved_at,
                                    ])>
                                        {{ $incident->resolved_at ? 'Selesai' : 'Aktif' }}
                                    </span>
                                </td>
                                <td class="text-right">
                                    <a href="{{ route('incidents.show', $incident) }}" class="incident-link">
                                        Lihat detail <span aria-hidden="true">→</span>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="incident-empty">
                                    <div class="incident-empty-icon">
                                        <i data-lucide="bell-off" class="h-4 w-4"></i>
                                    </div>
                                    <p class="text-[12px] font-semibold text-[var(--jn-text-strong)]">Tidak ada incident</p>
                                    <p class="mt-1 text-[11px]">
                                        {{ $search !== '' ? 'Coba ubah kata kunci pencarian.' : 'Incident dengan status ini belum tercatat.' }}
                                    </p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($incidents->hasPages())
                <div class="incident-footer">
                    <p class="incident-muted-text text-[11px]">
                        {{ $incidents->firstItem() }}–{{ $incidents->lastItem() }} dari {{ number_format($incidents->total()) }} incident
                    </p>
                    <div class="jn-pagination">{{ $incidents->onEachSide(1)->links('pagination::tailwind') }}</div>
                </div>
            @endif
        </section>
    </div>
</x-layouts.dashboard>
