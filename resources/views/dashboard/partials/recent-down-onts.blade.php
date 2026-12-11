{{-- resources/views/dashboard/partials/recent-down-onts.blade.php --}}
<section class="jn-panel min-w-0 p-4 sm:p-5">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-100">ONT Offline Terbaru</h2>
            <p class="mt-1 text-xs text-slate-500">Waktu dan penyebab down berdasarkan ONT Summary.</p>
        </div>
        <a href="{{ route('dashboard.ont') }}" class="jn-link inline-flex items-center gap-1 text-xs">Cari ONT <i data-lucide="arrow-up-right" class="h-3.5 w-3.5"></i></a>
    </div>

    <div class="overflow-x-auto">
        <table class="w-full min-w-[780px] text-left text-xs">
            <thead class="text-[10px] uppercase tracking-[.12em] text-slate-500">
                <tr class="border-b border-white/10">
                    <th class="px-3 py-3 pl-0 font-medium">ONT / Serial</th>
                    <th class="px-3 py-3 font-medium">Posisi</th>
                    <th class="px-3 py-3 font-medium">Deskripsi</th>
                    <th class="px-3 py-3 font-medium">Last Down</th>
                    <th class="px-3 py-3 pr-0 font-medium">Cause</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-white/[.06]">
                @forelse ($recentDownOnts as $ont)
                    <tr class="transition-colors hover:bg-white/[.025]">
                        <td class="px-3 py-3 pl-0">
                            <p class="font-medium text-slate-200">{{ $ont->serial_number ?: 'SN tidak tersedia' }}</p>
                            <p class="mt-1 font-mono text-[10px] text-slate-500">ONT ID {{ $ont->ont_id }}</p>
                        </td>
                        <td class="whitespace-nowrap px-3 py-3 text-slate-400">{{ $oltNames->get($ont->olt_id)?->name ?? 'OLT #'.$ont->olt_id }} <span class="text-slate-600">·</span> <span class="font-mono">{{ $ont->frame }}/{{ $ont->slot }}/{{ $ont->port }}</span></td>
                        <td class="max-w-[220px] truncate px-3 py-3 text-slate-400">{{ $ont->description ?: '—' }}</td>
                        <td class="whitespace-nowrap px-3 py-3 font-mono text-slate-400">{{ $ont->last_down_time ?: '—' }}</td>
                        <td class="px-3 py-3 pr-0 text-slate-400">{{ $ont->last_down_cause ?: '—' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-3 py-10 text-center">
                            <i data-lucide="check-circle-2" class="mx-auto h-5 w-5 text-emerald-500/70"></i>
                            <p class="mt-2 text-xs text-slate-400">Tidak ada ONT offline pada snapshot tersimpan.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>