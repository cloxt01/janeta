{{-- Port topology widget composition --}}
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

<section class="jn-panel" data-network-intelligence data-endpoint="{{ route('api.v1.network.ports') }}" data-olt-id="{{ $selectedMonitorOlt?->id }}" data-frame="{{ $monitorFrame }}">
    @php
        $selectedOlt = $selectedMonitorOlt;
        $summary = $monitorScan['summary'] ?? [];
    @endphp

    @include('dashboard.partials.port-topology-toolbar')

    @if($monitorError)
        <div class="mt-4 rounded-md border border-red-500/25 bg-red-500/5 px-3 py-2 text-xs text-red-300">
            {{ $monitorError }}
        </div>
    @endif

    {{-- Optional scraper progress widget. Kept isolated from topology display. --}}
    {{-- @include('dashboard.partials.port-topology-progress') --}}

    @if($monitorScan)
        @php
            $slots = collect($monitorScan['slots']);
            $activeSlots = $slots->filter(fn ($sl) => count($sl['ports']) > 0);
            $totalPorts = $activeSlots->sum(fn ($sl) => count($sl['ports']));
        @endphp

        @include('dashboard.partials.port-topology-device-summary')
        @include('dashboard.partials.port-topology-slot-directory')
        @include('dashboard.partials.port-topology-port-directory')
    @endif
</section>