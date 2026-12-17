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
<style>
.jn-constellation{margin:18px 0 22px;padding:18px;border:1px solid var(--jn-border);border-radius:14px;background:radial-gradient(ellipse at 50% 45%,rgba(22,65,148,.10),transparent 65%),var(--jn-panel)}
.jn-constellation-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:10px}.jn-constellation-kicker,.jn-constellation-detail-kicker{font-size:9px;letter-spacing:.16em;font-weight:700;color:var(--jn-text-muted)}.jn-constellation-title{margin-top:4px;font-size:17px;font-weight:700;color:var(--jn-text-strong)}.jn-constellation-title span{font-weight:400;color:var(--jn-text-muted)}.jn-constellation-subtitle{margin-top:4px;font-size:11px;color:var(--jn-text-muted)}.jn-constellation-count{display:flex;flex-direction:column;align-items:flex-end}.jn-constellation-count strong{font:700 22px ui-monospace,monospace}.jn-constellation-count span{font-size:8px;letter-spacing:.12em;color:var(--jn-text-muted)}
.jn-constellation-layout{display:grid;grid-template-columns:minmax(0,1fr) 205px;gap:18px;align-items:center}.jn-constellation-canvas{min-width:0}.jn-constellation-canvas svg{display:block;width:100%;max-height:460px;overflow:visible}.jn-constellation-link{stroke:var(--jn-text-muted);stroke-opacity:.18;stroke-width:1}.jn-constellation-node{cursor:pointer;outline:none}.jn-constellation-hit{fill:transparent;stroke:transparent;stroke-width:2}.jn-constellation-dot{stroke:var(--jn-panel);stroke-width:2;transition:r .15s,filter .15s}.jn-constellation-node.online .jn-constellation-dot{fill:#22c55e}.jn-constellation-node.offline .jn-constellation-dot{fill:#eab308}.jn-constellation-node.los .jn-constellation-dot{fill:#ef4444}.jn-constellation-node.inactive .jn-constellation-dot{fill:#89919d}.jn-constellation-node.selected .jn-constellation-hit,.jn-constellation-node:focus .jn-constellation-hit{stroke:var(--jn-accent);stroke-opacity:.9}.jn-constellation-node.selected .jn-constellation-dot{r:7;filter:drop-shadow(0 0 5px currentColor)}.jn-constellation-label{fill:var(--jn-text-muted);font-size:8px;pointer-events:none}.jn-constellation-core{fill:#164194;stroke:#6ea4ff;stroke-width:1.5}.jn-constellation-core-ring{fill:none;stroke:#3b82f6;stroke-opacity:.35;stroke-dasharray:3 5}.jn-constellation-core-title{fill:white;font-size:14px;font-weight:800}.jn-constellation-core-name{fill:#dbeafe;font-size:10px}.jn-constellation-legend{display:flex;flex-wrap:wrap;justify-content:center;gap:14px;font-size:10px;color:var(--jn-text-muted)}.jn-constellation-legend span{display:inline-flex;align-items:center;gap:6px}.jn-constellation-legend i{width:7px;height:7px;border-radius:50%;background:#89919d}.jn-constellation-legend i.online{background:#22c55e}.jn-constellation-legend i.offline{background:#eab308}.jn-constellation-legend i.los{background:#ef4444}
.jn-constellation-detail{min-height:190px;padding:14px;border:1px solid var(--jn-border);border-radius:11px;background:var(--jn-surface)}.jn-constellation-empty{min-height:150px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;text-align:center;color:var(--jn-text-muted)}.jn-constellation-empty>span{font-size:30px;color:var(--jn-accent)}.jn-constellation-empty strong{font-size:12px;color:var(--jn-text)}.jn-constellation-empty small{font-size:10px}.jn-constellation-port-title{margin-top:12px;font-size:11px;color:var(--jn-text-muted)}.jn-constellation-port-title strong{font:700 17px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-constellation-status{display:inline-flex;margin-top:7px;padding:4px 8px;border-radius:5px;background:var(--jn-active);font-size:9px;font-weight:800;letter-spacing:.08em}.jn-constellation-status.online{color:#22c55e}.jn-constellation-status.offline{color:#eab308}.jn-constellation-status.los{color:#ef4444}.jn-constellation-status.inactive{color:var(--jn-text-muted)}.jn-constellation-stats{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:15px}.jn-constellation-stats div{display:flex;flex-direction:column;gap:2px}.jn-constellation-stats strong{font:700 16px ui-monospace,monospace;color:var(--jn-text)}.jn-constellation-stats span{font-size:9px;color:var(--jn-text-muted)}.jn-constellation-open-directory{display:flex;justify-content:space-between;align-items:center;margin-top:15px;padding-top:10px;border-top:1px solid var(--jn-border);font-size:10px;color:var(--jn-text);text-decoration:none}.jn-constellation-open-directory:hover{color:var(--jn-accent-hover)}.jn-constellation-coverage{margin-top:14px;padding-top:11px;border-top:1px solid var(--jn-border)}.jn-constellation-coverage-list{display:grid;gap:8px;margin-top:9px}.jn-constellation-coverage-list>div{display:grid;grid-template-columns:68px minmax(0,1fr);gap:8px;align-items:start}.jn-constellation-coverage-list span{font-size:9px;color:var(--jn-text-muted)}.jn-constellation-coverage-list strong{font-size:10px;line-height:1.5;font-weight:600;color:var(--jn-text);overflow-wrap:anywhere}.jn-constellation-coverage-empty{display:block;margin-top:8px;font-size:9px;color:var(--jn-text-muted)}[data-port-row].is-topology-focused{outline:2px solid var(--jn-accent);outline-offset:-2px;background:var(--jn-accent-soft)}
@media(max-width:760px){.jn-constellation{padding:12px}.jn-constellation-layout{grid-template-columns:1fr}.jn-constellation-detail{min-height:0}.jn-constellation-canvas svg{max-height:360px}.jn-constellation-label{font-size:7px}}
</style>
<div class="jn-constellation" data-constellation data-frame="{{ $monitorFrame }}">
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
                    <g class="jn-constellation-node {{ $nodeState }}" data-topology-node data-slot="{{ $port['slot'] }}" data-port="{{ $port['port'] }}" data-state="{{ $nodeState }}" data-total-ont="{{ $port['totalOnt'] ?? 0 }}" data-online="{{ $port['online'] ?? 0 }}" data-offline="{{ $port['offline'] ?? 0 }}" data-los="{{ $port['los'] ?? 0 }}" data-dying-gasp="{{ $port['dyingGasp'] ?? 0 }}" data-coverage-branches="{{ $port['coverage']['branches'] ?? '' }}" data-coverage-cities="{{ $port['coverage']['cities'] ?? '' }}" data-coverage-kelurahans="{{ $port['coverage']['kelurahans'] ?? '' }}" data-coverage-areas="{{ $port['coverage']['areas'] ?? '' }}" data-coverage-sub-areas="{{ $port['coverage']['subAreas'] ?? '' }}" data-total-customer="{{ $port['coverage']['totalCustomer'] ?? 0 }}" tabindex="0" role="button" aria-label="Slot {{ $port['slot'] }} Port {{ $port['port'] }} {{ $nodeState }}">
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
                <div class="jn-constellation-coverage">
                    <div class="jn-constellation-detail-kicker">CAKUPAN WILAYAH <span data-detail-customer-count></span></div>
                    <div class="jn-constellation-coverage-list">
                        <div data-detail-coverage-row="branches"><span>Branch</span><strong data-detail-coverage="branches">—</strong></div>
                        <div data-detail-coverage-row="cities"><span>City</span><strong data-detail-coverage="cities">—</strong></div>
                        <div data-detail-coverage-row="kelurahans"><span>Kelurahan</span><strong data-detail-coverage="kelurahans">—</strong></div>
                        <div data-detail-coverage-row="areas"><span>Area</span><strong data-detail-coverage="areas">—</strong></div>
                        <div data-detail-coverage-row="sub-areas"><span>Sub-area</span><strong data-detail-coverage="sub-areas">—</strong></div>
                    </div>
                    <small class="jn-constellation-coverage-empty" data-detail-coverage-empty hidden>Belum ada data wilayah terdaftar untuk port ini.</small>
                </div>
                <a class="jn-constellation-open-directory" href="#port-directory">Lihat di Port Directory <span>→</span></a>
            </div>
        </aside>
    </div>
</div>
