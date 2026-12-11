{{-- resources/views/dashboard/network-intelligence.blade.php --}}
<x-layouts.dashboard title="Network Intelligence">

    {{-- DAFTAR PARTIAL: urutan, judul, dan hide & seek diatur di sini --}}
    @php
        $sections = [
            [
                'key'         => 'port-topology',
                'title'       => 'PON Port',
                'description' => 'Status port, statistik ONT, dan progres scraper realtime',
                'icon'        => 'network',
                'view'        => 'dashboard.partials.port-topology',
                'realtime'    => true,
                'open'        => true,
            ],
            [
                'key'         => 'olt-fleet',
                'title'       => 'OLT Fleet Status',
                'description' => 'Distribusi ONT dari snapshot terakhir per OLT',
                'icon'        => 'server',
                'badge'       => count($oltIntelligence) . ' OLT',
                'view'        => 'dashboard.partials.olt-fleet',
                'open'        => true,
            ],
            [
                'key'         => 'recent-down-onts',
                'title'       => 'ONT Offline Terbaru',
                'description' => 'Last down time dan cause dari snapshot ONT Summary',
                'icon'        => 'wifi-off',
                'badge'       => count($recentDownOnts) . ' ONT',
                'view'        => 'dashboard.partials.recent-down-onts',
                'open'        => true,
            ]
        ];
    @endphp

    {{-- PAGE HEADER --}}
    <div class="mb-7 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[.22em] text-sky-500">JANETA / NETWORK OPERATIONS</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">Network Intelligence</h1>
            <p class="mt-1 text-sm text-slate-500">Kondisi jaringan dari hasil ONT summary scraper, bukan scan SSH saat halaman dibuka.</p>
        </div>

        <div class="flex flex-col items-end gap-2.5">
            <div class="text-xs text-slate-500">
                Snapshot terakhir:
                <span class="font-medium text-slate-700">{{ $networkMetrics['last_scraped_at'] ? \Illuminate\Support\Carbon::parse($networkMetrics['last_scraped_at'])->diffForHumans() : 'Belum tersedia' }}</span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" data-collapse-all="open"
                        class="rounded-full border border-slate-500/30 px-3 py-1.5 text-[11px] font-medium text-slate-500 transition-colors hover:border-slate-500/50">
                    Buka semua
                </button>
                <button type="button" data-collapse-all="close"
                        class="rounded-full border border-slate-500/30 px-3 py-1.5 text-[11px] font-medium text-slate-500 transition-colors hover:border-slate-500/50">
                    Tutup semua
                </button>
            </div>
        </div>
    </div>

    {{-- RINGKASAN (selalu tampil, tanpa collapse) --}}
    @include('dashboard.partials.network-metrics')

    {{-- SECTION COLLAPSIBLE --}}
    @foreach ($sections as $section)
        <x-collapsible
            :section-id="$section['key']"
            :title="$section['title']"
            :description="$section['description'] ?? null"
            :icon="$section['icon'] ?? null"
            :badge="$section['badge'] ?? null"
            :realtime="$section['realtime'] ?? false"
            :open="$section['open'] ?? true">
            @include($section['view'])
        </x-collapsible>
    @endforeach

</x-layouts.dashboard>