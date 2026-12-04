<x-layouts.dashboard title="Detail Incident #{{ $incident->id }}">
    <div class="mx-auto max-w-7xl space-y-5">
        <a href="{{ route('incidents.index', ['status' => $incident->resolved_at ? 'resolved' : 'active']) }}"
           class="inline-flex items-center gap-2 text-[12.5px] text-[#858585] transition hover:text-white">
            <i data-lucide="arrow-left" class="h-4 w-4"></i>
            Kembali ke daftar incident
        </a>

        <section class="overflow-hidden rounded-xl border border-[#2a2a2a] bg-[#1c1c1c]">
            <div class="flex flex-wrap items-start justify-between gap-4 px-5 py-5 sm:px-6">
                <div>
                    <p class="text-xs text-[#7d7d7d]">Monitoring / Incident #{{ $incident->id }}</p>
                    <h1 class="mt-1 text-2xl font-semibold tracking-tight text-[#f2f2f2]">{{ $incident->olt_name }}</h1>
                    <p class="mt-1 text-[12.5px] text-[#858585]">
                        Port {{ $incident->frame }}/{{ $incident->slot }}/{{ $incident->port }}
                        @if($portDescription)
                            <span class="text-[#555]">·</span> {{ $portDescription }}
                        @endif
                        @if($incident->olt_host)
                            <span class="text-[#555]">·</span> {{ $incident->olt_host }}
                        @endif
                    </p>
                </div>
                <span class="inline-flex items-center gap-2 pt-1 text-xs text-[#bcbcbc]">
                    <span @class([
                        'h-1.5 w-1.5 rounded-full',
                        'bg-[#00b050]' => ! $incident->resolved_at,
                        'bg-[#666]' => $incident->resolved_at,
                    ])></span>
                    {{ $incident->resolved_at ? 'Selesai' : 'Aktif' }}
                </span>
            </div>

            <div class="grid border-t border-[#262626] sm:grid-cols-2 lg:grid-cols-4">
                <div class="border-b border-[#262626] px-5 py-4 lg:border-r lg:border-[#262626] lg:border-b-0">
                    <p class="text-xs text-[#777]">Mulai</p>
                    <p class="mt-1.5 text-[13px] text-[#ddd]">{{ $incident->started_at?->format('d M Y H:i:s') ?? '—' }}</p>
                </div>
                <div class="border-b border-[#262626] px-5 py-4 lg:border-r lg:border-[#262626] lg:border-b-0">
                    <p class="text-xs text-[#777]">Selesai</p>
                    <p class="mt-1.5 text-[13px] text-[#ddd]">{{ $incident->resolved_at?->format('d M Y H:i:s') ?? 'Belum pulih' }}</p>
                </div>
                <div class="border-b border-[#262626] px-5 py-4 sm:border-r sm:border-[#262626] lg:border-b-0">
                    <p class="text-xs text-[#777]">Ambang incident</p>
                    <p class="mt-1.5 text-[13px] text-[#ddd]">{{ number_format($incident->threshold) }} ONT</p>
                </div>
                <div class="px-5 py-4">
                    <p class="text-xs text-[#777]">Durasi</p>
                    <p class="mt-1.5 text-[13px] text-[#ddd]">{{ $durationLabel }}</p>
                </div>
            </div>
            @if($incident->resolved_at && $downCount > 0)
                <p class="border-t border-[#262626] px-5 py-3 text-xs text-[#999] sm:px-6">
                    Incident selesai dengan {{ number_format($downCount) }} ONT down, di bawah threshold {{ number_format($incident->threshold) }}. ONT tersebut belum dihitung pulih.
                </p>
            @endif
        </section>

        <section class="overflow-hidden rounded-xl border border-[#2a2a2a] bg-[#1c1c1c]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#262626] px-5 py-4">
                <div>
                    <h2 class="text-[13.5px] font-semibold text-[#e6e6e6]">ONT terdampak</h2>
                    <p class="mt-1 text-xs text-[#777]">Status pemulihan untuk setiap ONT yang tercatat.</p>
                </div>
                <div class="flex gap-4 text-xs tabular-nums">
                    <span class="text-[#999]">Down <b class="ml-1 font-medium text-[#ddd]">{{ number_format($downCount) }}</b></span>
                    <span class="text-[#999]">Pulih <b class="ml-1 font-medium text-[#ddd]">{{ number_format($recoveredCount) }}</b></span>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[650px] border-collapse text-left text-[12.5px]">
                    <thead>
                    <tr class="border-b border-[#262626]">
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">ONT ID</th>
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">ID Pelanggan</th>
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">Terpantau down</th>
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">Pulih</th>
                        <th class="px-5 py-3 text-xs font-medium text-[#7d7d7d]">Status</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse($customers as $customer)
                        <tr class="border-b border-[#262626] transition hover:bg-[#202020] last:border-0">
                            <td class="px-5 py-3.5 tabular-nums font-medium text-[#e6e6e6]">{{ $customer->ont_id }}</td>
                            <td class="px-5 py-3.5 text-[#bcbcbc]">{{ $customer->customer_id ?: '—' }}</td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-[#999]">{{ $customer->down_at->format('d M Y H:i:s') }}</td>
                            <td class="whitespace-nowrap px-5 py-3.5 text-[#999]">{{ $customer->up_at?->format('d M Y H:i:s') ?? '—' }}</td>
                            <td class="px-5 py-3.5">
                                <span class="inline-flex items-center gap-2 text-[#bcbcbc]">
                                    <span @class([
                                        'h-1.5 w-1.5 rounded-full',
                                        'bg-[#00b050]' => $customer->up_at,
                                        'bg-[#666]' => ! $customer->up_at,
                                    ])></span>
                                    {{ $customer->up_at ? 'Pulih' : 'Down' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-[12.5px] text-[#777]">Belum ada data ONT untuk incident ini.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</x-layouts.dashboard>
