{{-- Dashboard page composition: markup is maintained in focused partials. --}}
<x-layouts.dashboard :title="($atlasOnly ?? false) ? 'Atlas' : 'Network Intelligence'">
    @php
            $sections = [
                [
                    'key' => 'port-topology',
                    'title' => ($atlasOnly ?? false) ? 'Atlas' : 'PON Port Topology',
                    'description' => 'Status port, statistik ONT, dan pembaruan snapshot realtime.',
                    'icon' => 'map',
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
                    'description' => 'Customer ID dan nama dari Billing, beserta waktu dan penyebab down.',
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
            $showMetrics = !($atlasOnly ?? false) && in_array('network-metrics', $dashboardWidgets ?? ['network-metrics'], true);
        @endphp

    <div class="mx-auto max-w-[1600px]">
        @include('dashboard.partials.page-header')
        @include('dashboard.partials.flash-messages')
        @include('dashboard.partials.network-summary-section')
        @include('dashboard.partials.widget-list')
        @include('dashboard.partials.page-footer')
    </div>
</x-layouts.dashboard>