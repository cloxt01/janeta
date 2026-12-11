{{-- Dashboard widget registry and user preference resolution --}}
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

    {{-- Registry variables are shared with the including dashboard view. --}}