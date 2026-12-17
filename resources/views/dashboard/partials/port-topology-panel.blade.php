{{-- One independently realtime OLT panel --}}
<section class="jn-panel min-w-0" data-network-intelligence data-endpoint="{{ route('api.v1.network.ports') }}" data-olt-id="{{ $selectedMonitorOlt?->id }}" data-frame="{{ $monitorFrame }}">
    @php $selectedOlt = $selectedMonitorOlt; $summary = $monitorScan['summary'] ?? []; @endphp
    @if($monitorError)
        <div class="mt-3 rounded-md border border-red-500/25 bg-red-500/5 px-3 py-2 text-xs text-red-300">{{ $monitorError }}</div>
    @endif
    @if($monitorScan)
        @php $slots = collect($monitorScan['slots']); $activeSlots = $slots->filter(fn ($sl) => count($sl['ports']) > 0); $totalPorts = $activeSlots->sum(fn ($sl) => count($sl['ports'])); @endphp
        @include('dashboard.partials.port-topology-zodiac-explorer')
        @include('dashboard.partials.port-topology-device-summary')
        @include('dashboard.partials.port-topology-slot-directory')
        @include('dashboard.partials.port-topology-port-directory')
    @endif
</section>