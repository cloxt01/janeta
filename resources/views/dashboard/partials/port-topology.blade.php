{{-- Port topology: shared selectors and independent OLT panels --}}
<style>
    /* ---------- Port state ---------- */
    .port-dot{display:inline-block;width:6px;height:6px;border-radius:50%;background:#ef4444;box-shadow:0 0 5px 1px rgb(239 68 68 / 35%)}
    .port-dot.online{background:#22c55e;box-shadow:0 0 5px 1px rgb(34 197 94 / 45%)}
    .port-dot.los{background:#fb923c;box-shadow:0 0 5px 1px rgb(251 146 60 / 40%)}
    [data-port-status].is-updating{color:#eab308}
    [data-port-row].is-updating{background:rgb(234 179 8 / 5%)}

    /* ---------- Scraper progress (state driven via data-state) ---------- */
    @keyframes janeta-scrape-pulse{50%{opacity:.35}}
    .scrape-dot{background:#44474d}
    [data-scrape-progress-status][data-state="running"] .scrape-dot{background:#eab308;box-shadow:0 0 7px 1px rgb(234 179 8 / 55%);animation:janeta-scrape-pulse 1s ease-in-out infinite}
    [data-scrape-progress-status][data-state="completed"] .scrape-dot{background:#22c55e;box-shadow:0 0 6px 1px rgb(34 197 94 / 45%)}
    [data-scrape-progress-status][data-state="failed"] .scrape-dot{background:#ef4444;box-shadow:0 0 6px 1px rgb(239 68 68 / 45%)}
    [data-scrape-progress][data-state="failed"] [data-scrape-progress-bar]{background:#ef4444}
</style>
<div class="space-y-4">
    @include('dashboard.partials.port-topology-toolbar')
    <div @class([
        'grid grid-cols-1 gap-4 items-start',
        '2xl:grid-cols-2' => count($monitorPanels) > 1,
    ])>
        @foreach($monitorPanels as $panel)
            @php $selectedMonitorOlt = $panel['olt']; $monitorScan = $panel['scan']; $monitorError = $panel['error']; @endphp
            @include('dashboard.partials.port-topology-panel')
        @endforeach
    </div>
</div>