{{-- Port topology: shared selectors and independent OLT panels --}}
<style>
    /* ---------- Port state ---------- */
    .port-dot{display:inline-block;width:6px;height:6px;border-radius:50%;background:var(--jn-red);box-shadow:0 0 0 2px var(--jn-red-soft)}
    .port-dot.online{background:var(--jn-green);box-shadow:0 0 0 2px var(--jn-green-soft)}
    .port-dot.los{background:var(--jn-amber);box-shadow:0 0 0 2px var(--jn-amber-soft)}
    [data-port-status].is-updating{color:var(--jn-amber)}
    [data-port-row].is-updating{background:var(--jn-amber-soft)}

    /* ---------- Scraper progress (state driven via data-state) ---------- */
    @keyframes janeta-scrape-pulse{50%{opacity:.45}}
    .scrape-dot{background:var(--jn-subtle)}
    [data-scrape-progress-status][data-state="running"] .scrape-dot{background:var(--jn-amber);box-shadow:0 0 0 3px var(--jn-amber-soft);animation:janeta-scrape-pulse 1.2s ease-in-out infinite}
    [data-scrape-progress-status][data-state="completed"] .scrape-dot{background:var(--jn-green);box-shadow:0 0 0 3px var(--jn-green-soft)}
    [data-scrape-progress-status][data-state="failed"] .scrape-dot{background:var(--jn-red);box-shadow:0 0 0 3px var(--jn-red-soft)}
    [data-scrape-progress][data-state="failed"] [data-scrape-progress-bar]{background:var(--jn-red)}
</style>
<div id="port-topology" class="space-y-4">
    @include('dashboard.partials.port-topology-toolbar')
    @if(count($monitorPanels))
        @include('dashboard.partials.port-topology-zodiac-explorer')
    @endif
    <div @class([
        'grid grid-cols-1 gap-4 items-start',
        '2xl:grid-cols-2' => count($monitorPanels) > 1,
    ])>
        @foreach($monitorPanels as $panel)
            @php $monitorFrame = $panel['frame']; $selectedMonitorOlt = $panel['olt']; $monitorScan = $panel['scan']; $monitorError = $panel['error']; @endphp
            @include('dashboard.partials.port-topology-panel')
        @endforeach
    </div>
</div>