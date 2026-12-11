{{-- resources/views/dashboard/index.blade.php --}}
<x-layouts.dashboard title="Network Intelligence">
    @php
        $sections = [
            [
                'key' => 'port-topology',
                'title' => 'PON Port Topology',
                'description' => 'Status port, statistik ONT, dan pembaruan snapshot realtime.',
                'icon' => 'network',
                'view' => 'dashboard.partials.port-topology',
                'realtime' => true,
                'open' => true,
            ],
            [
                'key' => 'olt-fleet',
                'title' => 'OLT Fleet Status',
                'description' => 'Distribusi ONT dari snapshot terakhir per OLT.',
                'icon' => 'server',
                'badge' => count($oltIntelligence) . ' OLT',
                'view' => 'dashboard.partials.olt-fleet',
                'open' => true,
            ],
            [
                'key' => 'recent-down-onts',
                'title' => 'ONT Offline Terbaru',
                'description' => 'Waktu down dan penyebab terakhir dari ONT Summary.',
                'icon' => 'wifi-off',
                'badge' => count($recentDownOnts) . ' ONT',
                'view' => 'dashboard.partials.recent-down-onts',
                'open' => true,
            ],
        ];
        $sectionMap = collect($sections)->keyBy('key');
        $visibleSections = collect($dashboardWidgets ?? [])
            ->filter(fn ($key) => $sectionMap->has($key))
            ->map(fn ($key) => $sectionMap->get($key))
            ->values();
        $showMetrics = in_array('network-metrics', $dashboardWidgets ?? ['network-metrics'], true);
    @endphp

    <div class="mx-auto max-w-[1600px]">
        <header class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div class="min-w-0">
                <p class="text-[10px] font-semibold uppercase tracking-[.22em] text-emerald-400">JANETA / NETWORK OPERATIONS</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-100 sm:text-3xl">Network Intelligence</h1>
                <p class="mt-1 max-w-2xl text-xs leading-5 text-slate-500 sm:text-sm">Monitoring kondisi jaringan dari data ONT Summary yang tersimpan. Dashboard tidak menjalankan scan SSH saat halaman dibuka.</p>
            </div>

            <div class="flex w-full flex-wrap items-center gap-2 sm:w-auto sm:justify-end">
                <div class="mr-auto rounded-lg border border-white/[.07] bg-white/[.02] px-3 py-2 sm:mr-1">
                    <p class="text-[9px] font-semibold uppercase tracking-wider text-slate-500">Snapshot terakhir</p>
                    <p class="mt-0.5 text-xs font-medium text-slate-300">{{ $networkMetrics['last_scraped_at'] ? \Illuminate\Support\Carbon::parse($networkMetrics['last_scraped_at'])->diffForHumans() : 'Belum tersedia' }}</p>
                </div>
                @if(auth()->user()->hasPermission('incident.view'))
                    <a href="{{ route('incidents.index') }}" class="inline-flex h-9 items-center gap-2 rounded-lg border border-amber-500/20 px-3 text-xs font-medium text-amber-300 transition hover:bg-amber-500/[.06]"><i data-lucide="activity" class="h-3.5 w-3.5"></i> Incident Intelligence <span class="rounded-full bg-amber-500/10 px-1.5 py-0.5 font-mono text-[10px]">{{ number_format($networkMetrics['active_incidents']) }}</span></a>
                @endif
                <a href="{{ route('dashboard.customize') }}" class="inline-flex h-9 items-center gap-2 rounded-lg border border-white/10 px-3 text-xs font-medium text-slate-300 transition hover:border-white/20 hover:bg-white/[.03]"><i data-lucide="sliders-horizontal" class="h-3.5 w-3.5"></i> Customize</a>
                @if(auth()->user()->hasPermission('access.manage'))
                    <a href="{{ route('dashboard-management.index') }}" class="inline-flex h-9 items-center gap-2 rounded-lg border border-white/10 px-3 text-xs font-medium text-slate-400 transition hover:border-white/20 hover:text-slate-200"><i data-lucide="settings-2" class="h-3.5 w-3.5"></i> Manage</a>
                @endif
            </div>
        </header>

        @if(session('success'))
            <div class="mb-4 rounded-lg border border-emerald-500/20 bg-emerald-500/[.06] px-4 py-3 text-xs text-emerald-300">{{ session('success') }}</div>
        @endif

        @if($showMetrics)
            <section class="mb-5" aria-label="Network summary">
                @include('dashboard.partials.network-metrics')
            </section>
        @endif

        <div class="space-y-4">
            @forelse($visibleSections as $section)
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
            @empty
                @if(! $showMetrics)
                    <section class="jn-panel px-5 py-12 text-center">
                        <i data-lucide="layout-dashboard" class="mx-auto h-6 w-6 text-slate-600"></i>
                        <h2 class="mt-3 text-sm font-semibold text-slate-200">Dashboard belum memiliki widget</h2>
                        <p class="mt-1 text-xs text-slate-500">Pilih widget yang tersedia melalui Customize Dashboard.</p>
                        <a href="{{ route('dashboard.customize') }}" class="mt-4 inline-flex h-9 items-center rounded-lg bg-emerald-600 px-4 text-xs font-semibold text-white hover:bg-emerald-500">Atur dashboard</a>
                    </section>
                @endif
            @endforelse
        </div>

        <div class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-white/[.06] pt-3 text-[10px] text-slate-600">
            <span>JANETA · Network Operations</span>
            <div class="flex items-center gap-2"><span class="h-1.5 w-1.5 rounded-full bg-emerald-500"></span> Snapshot-based monitoring</div>
        </div>
    </div>
</x-layouts.dashboard>