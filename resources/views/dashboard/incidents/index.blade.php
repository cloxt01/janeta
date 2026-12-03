<x-layouts.dashboard title="Incident">
    <div class="mx-auto max-w-7xl space-y-5">
        <div>
            <p class="text-xs text-[#7d7d7d]">Monitoring</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight text-[#f2f2f2]">Incident</h1>
            <p class="mt-1 text-[13px] text-[#858585]">Riwayat gangguan massal ONT dari pemantauan OLT.</p>
        </div>

        <div class="grid overflow-hidden rounded-xl border border-[#2a2a2a] bg-[#1c1c1c] sm:grid-cols-2">
            <div class="px-5 py-4 sm:border-r sm:border-[#2a2a2a]">
                <div class="flex items-center gap-2 text-xs text-[#858585]">
                    <span class="h-1.5 w-1.5 rounded-full bg-[#00b050]"></span>
                    Incident aktif
                </div>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-[#f2f2f2]">{{ number_format($activeCount) }}</p>
            </div>
            <div class="px-5 py-4">
                <div class="flex items-center gap-2 text-xs text-[#858585]">
                    <span class="h-1.5 w-1.5 rounded-full bg-[#666]"></span>
                    Incident selesai
                </div>
                <p class="mt-2 text-2xl font-semibold tabular-nums text-[#f2f2f2]">{{ number_format($resolvedCount) }}</p>
            </div>
        </div>

        <section class="overflow-hidden rounded-xl border border-[#2a2a2a] bg-[#1c1c1c]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#262626] px-4 py-3.5">
                <div class="inline-flex flex-wrap gap-0.5 rounded-lg border border-[#2f2f2f] bg-[#171717] p-1">
                    @foreach(['active' => 'Aktif', 'resolved' => 'Selesai', 'all' => 'Semua'] as $value => $label)
                        <a href="{{ route('incidents.index', ['status' => $value, 'q' => $search ?: null]) }}"
                           @class([
                               'rounded-md px-3 py-1.5 text-xs transition',
                               'bg-[#2a2a2a] text-white' => $status === $value,
                               'text-[#858585] hover:text-[#ddd]' => $status !== $value,
                           ])>
                            {{ $label }}
                            @if($value === 'active')
                                <span class="ml-1 tabular-nums text-[#aaa]">{{ $activeCount }}</span>
                            @elseif($value === 'resolved')
                                <span class="ml-1 tabular-nums text-[#777]">{{ $resolvedCount }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>

                <form method="GET" action="{{ route('incidents.index') }}" class="flex w-full gap-2 sm:w-auto">
                    <input type="hidden" name="status" value="{{ $status }}">
                    <label class="sr-only" for="incident-search">Cari incident</label>
                    <input id="incident-search" name="q" value="{{ $search }}"
                           placeholder="Cari OLT, port, ID, pelanggan"
                           class="min-w-0 flex-1 rounded-lg border border-[#2f2f2f] bg-[#171717] px-3 py-2 text-[12.5px] text-[#ddd] placeholder:text-[#666] focus:border-[#555] focus:outline-none sm:w-64">
                    <button class="rounded-lg border border-[#333] bg-[#222] px-3.5 py-2 text-[12.5px] text-[#ccc] transition hover:bg-[#2c2c2c] hover:text-white">
                        Cari
                    </button>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[790px] border-collapse text-left text-[12.5px]">
                    <thead>
                    <tr class="border-b border-[#262626]">
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">Incident / Port</th>
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">Mulai</th>
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">ONT terdampak</th>
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">Durasi</th>
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">Status</th>
                        <th class="px-5 py-3 text-right text-xs font-medium text-[#7d7d7d]">Detail</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($incidents as $incident)
                        <tr class="border-b border-[#262626] transition hover:bg-[#202020] last:border-0">
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-[#e6e6e6]">{{ $incident->olt_name ?? "OLT #{$incident->olt_id}" }}</p>
                                <span class="mt-1 block text-[11px] text-[#7d7d7d]">
                                    Port {{ $incident->frame }}/{{ $incident->slot }}/{{ $incident->port }}
                                    @if($incident->port_description)
                                        <span class="text-[#555]">·</span> {{ $incident->port_description }}
                                    @endif
                                    <span class="text-[#555]">· #{{ $incident->id }}</span>
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-[#b8b8b8]">
                                {{ $incident->started_at?->format('d M Y H:i') ?? '—' }}
                            </td>
                            <td class="px-5 py-3.5 tabular-nums text-[#d6d6d6]">{{ number_format($incident->affected_count) }}</td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-[#999]">{{ $incident->duration_label }}</td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center gap-2 text-[#bcbcbc]">
                                    <span @class([
                                        'h-1.5 w-1.5 rounded-full',
                                        'bg-[#00b050]' => ! $incident->resolved_at,
                                        'bg-[#666]' => $incident->resolved_at,
                                    ])></span>
                                    {{ $incident->resolved_at ? 'Selesai' : 'Aktif' }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <a href="{{ route('incidents.show', $incident) }}"
                                   class="text-xs text-[#aaa] transition hover:text-white">
                                    Lihat detail <span aria-hidden="true">→</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-14 text-center">
                                <div class="mx-auto grid h-10 w-10 place-items-center rounded-full border border-[#303030] bg-[#202020] text-[#777]">
                                    <i data-lucide="bell-off" class="h-4 w-4"></i>
                                </div>
                                <p class="mt-3 text-[13px] font-medium text-[#ccc]">Tidak ada incident</p>
                                <p class="mt-1 text-xs text-[#777]">
                                    {{ $search !== '' ? 'Coba ubah kata kunci pencarian.' : 'Incident dengan status ini belum tercatat.' }}
                                </p>
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            @if($incidents->hasPages())
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-[#262626] px-5 py-3.5">
                    <p class="text-xs text-[#777]">
                        {{ $incidents->firstItem() }}–{{ $incidents->lastItem() }} dari {{ number_format($incidents->total()) }} incident
                    </p>
                    <div class="jn-pagination">{{ $incidents->onEachSide(1)->links('pagination::tailwind') }}</div>
                </div>
            @endif
        </section>
    </div>
</x-layouts.dashboard>
