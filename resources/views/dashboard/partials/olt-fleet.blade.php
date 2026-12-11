{{-- resources/views/dashboard/partials/olt-fleet.blade.php --}}
<div class="grid gap-4 xl:grid-cols-3">
    <section class="jn-panel min-w-0 p-4 sm:p-5 xl:col-span-2">
        <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-slate-100">OLT Fleet Status</h2>
                <p class="mt-1 text-xs text-slate-500">Distribusi ONT berdasarkan snapshot terakhir per OLT.</p>
            </div>
            <a href="{{ route('olts.index') }}" class="jn-link inline-flex items-center gap-1 text-xs">Kelola OLT <i data-lucide="arrow-up-right" class="h-3.5 w-3.5"></i></a>
        </div>

        <div class="space-y-4">
            @forelse ($oltIntelligence as $item)
                @php
                    $percentage = $item['ont_count'] > 0 ? round(($item['online_count'] / $item['ont_count']) * 100) : 0;
                @endphp
                <article class="border-t border-white/[.07] pt-4 first:border-0 first:pt-0">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-sm font-medium text-slate-200">{{ $item['olt']->name }}</p>
                            <p class="mt-1 truncate text-[11px] text-slate-500">{{ $item['olt']->host }} <span class="px-1 text-slate-700">·</span> {{ strtoupper($item['olt']->status ?? 'unknown') }}</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="font-mono text-sm font-semibold tabular-nums text-slate-200">{{ number_format($item['online_count']) }} <span class="font-normal text-slate-500">/ {{ number_format($item['ont_count']) }}</span></p>
                            <p class="mt-0.5 text-[11px] text-slate-500">{{ $percentage }}% online</p>
                        </div>
                    </div>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-rose-500/20">
                        <div class="h-full rounded-full bg-emerald-500 transition-[width]" style="width: {{ $percentage }}%"></div>
                    </div>
                    <div class="mt-2 flex items-center justify-between text-[11px]">
                        <span class="text-emerald-400">{{ number_format($item['online_count']) }} online</span>
                        <span class="text-rose-400">{{ number_format($item['offline_count']) }} offline</span>
                    </div>
                </article>
            @empty
                <div class="rounded-lg border border-dashed border-white/10 px-4 py-8 text-center">
                    <i data-lucide="server-off" class="mx-auto h-5 w-5 text-slate-600"></i>
                    <p class="mt-2 text-xs text-slate-400">Belum ada data OLT untuk ditampilkan.</p>
                </div>
            @endforelse
        </div>
    </section>

    <section class="jn-panel min-w-0 p-4 sm:p-5">
        <div class="flex items-center gap-2">
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-500/10 text-emerald-400"><i data-lucide="database" class="h-4 w-4"></i></span>
            <h2 class="text-sm font-semibold text-slate-100">Sumber Monitoring</h2>
        </div>
        <p class="mt-3 text-xs leading-5 text-slate-500">Dashboard menggunakan data ONT Summary yang sudah disimpan oleh scraper. Membuka halaman tidak memicu scan SSH ke OLT.</p>
        <ul class="mt-4 space-y-3 text-xs leading-5 text-slate-400">
            <li class="flex items-start gap-2.5"><i data-lucide="list-checks" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400"></i><span>Inventaris, status ONT, waktu down, dan penyebab gangguan berasal dari snapshot.</span></li>
            <li class="flex items-start gap-2.5"><i data-lucide="network" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400"></i><span>Port Monitor membaca ringkasan port yang tersimpan dan menerima pembaruan realtime.</span></li>
            <li class="flex items-start gap-2.5"><i data-lucide="zap" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400"></i><span>Optical dan WAN diperiksa saat ONT Lookup, bukan pada proses bulk scraper.</span></li>
        </ul>
        <a href="{{ route('dashboard.ont') }}" class="jn-link mt-5 inline-flex items-center gap-1 text-xs">Cari ONT <i data-lucide="arrow-up-right" class="h-3.5 w-3.5"></i></a>
    </section>
</div>