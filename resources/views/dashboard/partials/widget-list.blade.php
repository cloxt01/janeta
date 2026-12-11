{{-- Render enabled dashboard widgets --}}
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