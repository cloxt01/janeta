{{-- Dashboard page heading and actions --}}
<header class="mb-6 flex flex-wrap items-end justify-between gap-4">
            <div class="min-w-0">
                <p class="text-[10px] font-semibold uppercase tracking-[.22em] text-emerald-400">JANETA / NETWORK OPERATIONS</p>
                <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-100 sm:text-3xl">{{ ($atlasOnly ?? false) ? 'Atlas' : 'Network Intelligence' }}</h1>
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