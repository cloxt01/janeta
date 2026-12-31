<x-layouts.dashboard title="Atlas">
    <div class="mx-auto max-w-[1800px] space-y-4">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <p class="text-[10px] font-bold uppercase tracking-[.22em] text-blue-400">JANETA / NETWORK GIS</p>
                <h1 class="mt-1 text-2xl font-extrabold tracking-tight text-[var(--jn-text-strong)]">Atlas</h1>
                <p class="mt-1 text-xs text-[var(--jn-text-muted)]">Geospatial infrastructure and snapshot-based network intelligence.</p>
            </div>
            <a href="{{ route('dashboard') }}" class="inline-flex h-9 items-center rounded-lg border border-[var(--jn-border)] px-3 text-xs font-semibold text-[var(--jn-text)] transition hover:bg-[var(--jn-active)]">Kembali ke Dashboard</a>
        </header>
        @include('atlas.partials.map')
        @include('atlas.partials.cables')
        @include('atlas.partials.dp-connections')
    </div>
</x-layouts.dashboard>
