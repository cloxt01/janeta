{{-- resources/views/dashboard/partials/recent-down-onts.blade.php --}}
<section class="jn-panel">
    <div class="mb-4 flex items-center justify-between">
        <div>
            <h2 class="font-semibold">ONT Offline Terbaru</h2>
            <p class="mt-1 text-xs text-slate-500">Last down time dan cause dari snapshot ONT Summary.</p>
        </div>
        <a href="{{ route('dashboard.ont') }}" class="jn-link text-sm">Cari ONT <i data-lucide="arrow-up-right"></i></a>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[850px] text-left text-sm">
            <thead class="text-xs uppercase tracking-wide text-slate-500">
                <tr class="border-b border-slate-200">
                    <th class="pb-3 pr-4 font-medium">ONT / Serial</th>
                    <th class="pb-3 pr-4 font-medium">Posisi</th>
                    <th class="pb-3 pr-4 font-medium">Deskripsi</th>
                    <th class="pb-3 pr-4 font-medium">Last Down</th>
                    <th class="pb-3 pr-4 font-medium">Cause</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentDownOnts as $ont)
                    <tr class="border-b border-slate-100 last:border-0">
                        <td class="py-3 pr-4">
                            <p class="font-medium">{{ $ont->serial_number ?: 'SN tidak tersedia' }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">ONT ID {{ $ont->ont_id }}</p>
                        </td>
                        <td class="py-3 pr-4 text-slate-600">{{ $oltNames->get($ont->olt_id)?->name ?? 'OLT #'.$ont->olt_id }} · {{ $ont->frame }}/{{ $ont->slot }}/{{ $ont->port }}</td>
                        <td class="py-3 pr-4 text-slate-600">{{ $ont->description ?: '—' }}</td>
                        <td class="py-3 pr-4 text-slate-600">{{ $ont->last_down_time ?: '—' }}</td>
                        <td class="py-3 pr-4 text-slate-600">{{ $ont->last_down_cause ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-6 text-center text-sm text-slate-500">Tidak ada ONT offline pada snapshot tersimpan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>