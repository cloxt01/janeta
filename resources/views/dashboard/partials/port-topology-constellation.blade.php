{{-- Zodiac-inspired OLT constellation. Every node is backed by a persisted port snapshot. --}}
@php
    $topologyPorts = $activeSlots->flatMap(fn ($slotScan) => collect($slotScan['ports'])->map(fn ($port) => [
        ...$port,
        'slot' => $slotScan['slot'],
    ]))->values();
    $topologyCount = max(1, $topologyPorts->count());
    $topologyCx = 360;
    $topologyCy = 238;
    $topologyRadius = 184;
@endphp
<div class="jn-constellation" data-constellation>
    <div class="jn-constellation-head">
        <div>
            <div class="jn-constellation-kicker">LIVE NETWORK MAP · FRAME {{ $monitorFrame }}</div>
            <h3 class="jn-constellation-title">{{ $selectedOlt?->name ?? $monitorScan['olt'] }} <span>Constellation</span></h3>
            <p class="jn-constellation-subtitle">Pilih titik port untuk melihat kondisi ONT pada jalur tersebut.</p>
        </div>
        <div class="jn-constellation-count"><strong>{{ $topologyPorts->count() }}</strong><span>PORTS MAPPED</span></div>
    </div>
    <div class="jn-constellation-layout">
        <div class="jn-constellation-canvas">
            <svg viewBox="0 0 720 476" role="img" aria-label="Peta topologi port OLT {{ $selectedOlt?->name }}">
                <defs>
                    <radialGradient id="jn-olt-halo-{{ $selectedOlt?->id }}">
                        <stop offset="0%" stop-color="#164194" stop-opacity=".3"/>
                        <stop offset="100%" stop-color="#164194" stop-opacity="0"/>
                    </radialGradient>
                </defs>
                <circle cx="{{ $topologyCx }}" cy="{{ $topologyCy }}" r="224" fill="none" stroke="currentColor" stroke-opacity=".06" stroke-dasharray="2 8"/>
                <circle cx="{{ $topologyCx }}" cy="{{ $topologyCy }}" r="184" fill="none" stroke="currentColor" stroke-opacity=".1" stroke-dasharray="3 7"/>
                <circle cx="{{ $topologyCx }}" cy="{{ $topologyCy }}" r="105" fill="none" stroke="currentColor" stroke-opacity=".08"/>
                <circle cx="{{ $topologyCx }}" cy="{{ $topologyCy }}" r="84" fill="url(#jn-olt-halo-{{ $selectedOlt?->id }})"/>
                @foreach($topologyPorts as $index => $port)
                    @php
                        $angle = (-90 + (360 * $index / $topologyCount)) * pi() / 180;
                        $x = $topologyCx + $topologyRadius * cos($angle);
                        $y = $topologyCy + $topologyRadius * sin($angle);
                        $nodeState = ($port['online'] ?? 0) > 0 ? 'online' : (($port['los'] ?? 0) > 0 ? 'los' : (($port['totalOnt'] ?? 0) > 0 ? 'offline' : 'inactive'));
                    @endphp
                    <g class="jn-constellation-node {{ $nodeState }}" data-topology-node data-slot="{{ $port['slot'] }}" data-port="{{ $port['port'] }}" data-state="{{ $nodeState }}" data-total-ont="{{ $port['totalOnt'] ?? 0 }}" data-online="{{ $port['online'] ?? 0 }}" data-offline="{{ $port['offline'] ?? 0 }}" data-los="{{ $port['los'] ?? 0 }}" data-dying-gasp="{{ $port['dyingGasp'] ?? 0 }}" tabindex="0" role="button" aria-label="Slot {{ $port['slot'] }} Port {{ $port['port'] }} {{ $nodeState }}">
                        <line x1="{{ $topologyCx }}" y1="{{ $topologyCy }}" x2="{{ round($x, 2) }}" y2="{{ round($y, 2) }}" class="jn-constellation-link"/>
                        <circle cx="{{ round($x, 2) }}" cy="{{ round($y, 2) }}" r="10" class="jn-constellation-hit"/>
                        <circle cx="{{ round($x, 2) }}" cy="{{ round($y, 2) }}" r="5" class="jn-constellation-dot"/>
                        <text x="{{ round($x, 2) }}" y="{{ round($y + 19, 2) }}" text-anchor="middle" class="jn-constellation-label">{{ $port['slot'] }}/{{ $port['port'] }}</text>
                    </g>
                @endforeach
                <circle cx="{{ $topologyCx }}" cy="{{ $topologyCy }}" r="47" class="jn-constellation-core"/>
                <circle cx="{{ $topologyCx }}" cy="{{ $topologyCy }}" r="53" class="jn-constellation-core-ring"/>
                <text x="{{ $topologyCx }}" y="{{ $topologyCy - 4 }}" text-anchor="middle" class="jn-constellation-core-title">OLT</text>
                <text x="{{ $topologyCx }}" y="{{ $topologyCy + 15 }}" text-anchor="middle" class="jn-constellation-core-name">{{ $selectedOlt?->name ?? $monitorScan['olt'] }}</text>
            </svg>
            <div class="jn-constellation-legend">
                <span><i class="online"></i>Online</span><span><i class="offline"></i>Offline</span><span><i class="los"></i>LOS</span><span><i class="inactive"></i>No data</span>
            </div>
        </div>
        <aside class="jn-constellation-detail" data-topology-detail aria-live="polite">
            <div class="jn-constellation-detail-kicker">PORT INSPECTOR</div>
            <div class="jn-constellation-empty" data-topology-empty><span>◎</span><strong>Pilih titik port</strong><small>Informasi port akan tampil di sini.</small></div>
            <div data-topology-content hidden>
                <div class="jn-constellation-port-title">PON <strong data-detail-position>—</strong></div>
                <div class="jn-constellation-status" data-detail-status>—</div>
                <div class="jn-constellation-stats">
                    <div><strong data-detail-stat="totalOnt">0</strong><span>Total ONT</span></div>
                    <div><strong data-detail-stat="online">0</strong><span>Online</span></div>
                    <div><strong data-detail-stat="offline">0</strong><span>Offline</span></div>
                    <div><strong data-detail-stat="los">0</strong><span>LOS</span></div>
                    <div><strong data-detail-stat="dyingGasp">0</strong><span>Dying Gasp</span></div>
                </div>
                <a class="jn-constellation-open-directory" href="#port-directory">Lihat di Port Directory <span>→</span></a>
            </div>
        </aside>
    </div>
</div>
