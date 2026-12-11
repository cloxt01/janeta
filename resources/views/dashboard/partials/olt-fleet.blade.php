{{-- resources/views/dashboard/partials/olt-fleet.blade.php --}}
<div class="grid gap-4 xl:grid-cols-3">
    <section class="jn-panel xl:col-span-2">
        <div class="mb-4 flex items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">OLT Fleet Status</h2>
                <p class="mt-1 text-xs text-slate-500">Distribusi ONT dari snapshot terakhir per OLT.</p>
            </div>
            <a href="{{ route('olts.index') }}" class="jn-link text-sm">Kelola OLT <i data-lucide="arrow-up-right"></i></a>
        </div>
        <div class="space-y-4">
            @forelse ($oltIntelligence as $item)
                @php $percentage = $item['ont_count'] > 0 ? round(($item['online_count'] / $item['ont_count']) * 100) : 0; @endphp
                <div class="border-t border-slate-200 pt-4 first:border-0 first:pt-0">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <p class="font-medium">{{ $item['olt']->name }}</p>
                            <p class="mt-0.5 text-xs text-slate-500">{{ $item['olt']->host }} · {{ strtoupper($item['olt']->status ?? 'unknown') }}</p>
                        </div>
                        <div class="text-right">
                            <p class="font-semibold tabular-nums">{{ number_format($item['online_count']) }} <span class="font-normal text-slate-400">/ {{ number_format($item['ont_count']) }}</span></p>
                            <p class="text-xs text-slate-500">{{ $percentage }}% online</p>
                        </div>
                    </div>
                    <div class="mt-3 h-2 overflow-hidden rounded-full bg-red-500/30">
                        <div class="h-full rounded-full bg-emerald-500" style="width: {{ $percentage }}%"></div>
                    </div>
                    <div class="mt-2 flex justify-between text-xs text-slate-500">
                        <span class="text-emerald-500">{{ number_format($item['online_count']) }} online</span>
                        <span class="text-red-500">{{ number_format($item['offline_count']) }} offline</span>
                    </div>
                </div>
            @empty
                <p class="text-sm text-slate-500">Belum ada OLT terdaftar.</p>
            @endforelse
        </div>
    </section>

    <section class="jn-panel">
        <h2 class="font-semibold">Data Monitoring</h2>
        <p class="mt-1 text-xs text-slate-500">Snapshot berkala menggunakan ONT Summary melalui SSH.</p>
        <div class="mt-5 space-y-3 text-sm text-slate-600">
            <div class="flex items-start gap-3">
                <i data-lucide="database" class="mt-0.5 h-4 w-4 text-emerald-600"></i>
                <span>Inventaris, status online/offline, waktu up/down, dan penyebab down disimpan dari hasil scraper.</span>
            </div>
            <div class="flex items-start gap-3">
                <i data-lucide="activity" class="mt-0.5 h-4 w-4 text-emerald-600"></i>
                <span>Port Monitor membaca ringkasan status port yang sudah tersimpan.</span>
            </div>
            <div class="flex items-start gap-3">
                <i data-lucide="zap" class="mt-0.5 h-4 w-4 text-emerald-600"></i>
                <span>Optical RX/TX dan informasi WAN diperiksa langsung saat ONT Lookup, bukan dari snapshot.</span>
            </div>
        </div>
        <a href="{{ route('dashboard.ont') }}" class="jn-link mt-5 inline-flex text-sm">Cari ONT <i data-lucide="arrow-up-right"></i></a>
    </section>
</div>