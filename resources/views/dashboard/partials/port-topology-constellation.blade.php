{{-- Zodiac-inspired OLT constellation. Every node is backed by a persisted port snapshot. --}}
@php
    $topologyPorts = $activeSlots->flatMap(fn ($slotScan) => collect($slotScan['ports'])->map(fn ($port) => [
        ...$port,
        'slot' => $slotScan['slot'],
    ]))->values();
    $topologyCount = max(1, $topologyPorts->count());

    // Build real Port -> Area relationships from the persisted coverage snapshot.
    // A port may link to multiple areas, and an area may be linked by multiple ports.
    $topologyAreaNodes = $topologyPorts
        ->flatMap(function ($port) {
            return collect(explode(',', (string) ($port['coverage']['areas'] ?? '')))
                ->map(fn ($area) => trim($area))
                ->filter()
                ->map(fn ($area) => ['name' => $area, 'port_key' => $port['slot'].'/'.$port['port']]);
        })
        ->groupBy('name')
        ->map(fn ($items, $name) => [
            'name' => $name,
            'ports' => $items->pluck('port_key')->unique()->values(),
        ])
        ->values();
    $topologySvgHeight = max(476, 100 + ($topologyAreaNodes->count() * 76));
    $topologyCx = 245;
    $topologyCy = $topologySvgHeight / 2;
    $topologyRadius = 142;
    $topologyAreaX = 625;
@endphp
<style>
.jn-constellation{margin:18px 0 22px;padding:18px;border:1px solid var(--jn-border);border-radius:14px;background:radial-gradient(ellipse at 50% 45%,rgba(22,65,148,.10),transparent 65%),var(--jn-panel)}
.jn-constellation-head{display:flex;align-items:flex-start;justify-content:space-between;gap:16px;margin-bottom:10px}.jn-constellation-kicker,.jn-constellation-detail-kicker{font-size:9px;letter-spacing:.16em;font-weight:700;color:var(--jn-text-muted)}.jn-constellation-title{margin-top:4px;font-size:17px;font-weight:700;color:var(--jn-text-strong)}.jn-constellation-title span{font-weight:400;color:var(--jn-text-muted)}.jn-constellation-subtitle{margin-top:4px;font-size:11px;color:var(--jn-text-muted)}.jn-constellation-count{display:flex;flex-direction:column;align-items:flex-end}.jn-constellation-count strong{font:700 22px ui-monospace,monospace}.jn-constellation-count span{font-size:8px;letter-spacing:.12em;color:var(--jn-text-muted)}
.jn-constellation-layout{display:grid;grid-template-columns:minmax(0,1fr) 205px;gap:18px;align-items:center}.jn-constellation-canvas{min-width:0}.jn-constellation-canvas svg{display:block;width:100%;max-height:460px;overflow:visible}.jn-constellation-link{stroke:var(--jn-text-muted);stroke-opacity:.25;stroke-width:1.4}
.jn-constellation-area-link{fill:none;stroke:#3978d4;stroke-opacity:.55;stroke-width:1.8;stroke-dasharray:5 4}
.jn-constellation-area-box{fill:var(--jn-surface);stroke:#3978d4;stroke-opacity:.75;stroke-width:1.2}
.jn-constellation-area-node{cursor:pointer;outline:none}
.jn-constellation-area-node:focus .jn-constellation-area-box,.jn-constellation-area-node.selected .jn-constellation-area-box{stroke:var(--jn-accent);stroke-width:2.5}
.jn-constellation-area-title{fill:var(--jn-text-strong);font-size:9px;font-weight:700;pointer-events:none}
.jn-constellation-area-meta{fill:var(--jn-text-muted);font-size:7px;pointer-events:none}.jn-constellation-node{cursor:pointer;outline:none}.jn-constellation-hit{fill:transparent;stroke:transparent;stroke-width:2}.jn-constellation-dot{stroke:var(--jn-panel);stroke-width:2;transition:r .15s,filter .15s}.jn-constellation-node.online .jn-constellation-dot{fill:#22c55e}.jn-constellation-node.offline .jn-constellation-dot{fill:#eab308}.jn-constellation-node.los .jn-constellation-dot{fill:#ef4444}.jn-constellation-node.inactive .jn-constellation-dot{fill:#89919d}.jn-constellation-node.selected .jn-constellation-hit,.jn-constellation-node:focus .jn-constellation-hit{stroke:var(--jn-accent);stroke-opacity:.9}.jn-constellation-node.selected .jn-constellation-dot{r:7;filter:drop-shadow(0 0 5px currentColor)}.jn-constellation-label{fill:var(--jn-text-muted);font-size:8px;pointer-events:none}.jn-constellation-core{fill:#164194;stroke:#6ea4ff;stroke-width:1.5}.jn-constellation-core-ring{fill:none;stroke:#3b82f6;stroke-opacity:.35;stroke-dasharray:3 5}.jn-constellation-core-title{fill:white;font-size:14px;font-weight:800}.jn-constellation-core-name{fill:#dbeafe;font-size:10px}.jn-constellation-legend{display:flex;flex-wrap:wrap;justify-content:center;gap:14px;font-size:10px;color:var(--jn-text-muted)}.jn-constellation-legend span{display:inline-flex;align-items:center;gap:6px}.jn-constellation-legend i{width:7px;height:7px;border-radius:50%;background:#89919d}.jn-constellation-legend i.online{background:#22c55e}.jn-constellation-legend i.offline{background:#eab308}.jn-constellation-legend i.los{background:#ef4444}
.jn-constellation-detail{min-height:190px;padding:14px;border:1px solid var(--jn-border);border-radius:11px;background:var(--jn-surface)}.jn-constellation-empty{min-height:150px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;text-align:center;color:var(--jn-text-muted)}.jn-constellation-empty>span{font-size:30px;color:var(--jn-accent)}.jn-constellation-empty strong{font-size:12px;color:var(--jn-text)}.jn-constellation-empty small{font-size:10px}.jn-constellation-port-title{margin-top:12px;font-size:11px;color:var(--jn-text-muted)}.jn-constellation-port-title strong{font:700 17px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-constellation-status{display:inline-flex;margin-top:7px;padding:4px 8px;border-radius:5px;background:var(--jn-active);font-size:9px;font-weight:800;letter-spacing:.08em}.jn-constellation-status.online{color:#22c55e}.jn-constellation-status.offline{color:#eab308}.jn-constellation-status.los{color:#ef4444}.jn-constellation-status.inactive{color:var(--jn-text-muted)}.jn-constellation-stats{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-top:15px}.jn-constellation-stats div{display:flex;flex-direction:column;gap:2px}.jn-constellation-stats strong{font:700 16px ui-monospace,monospace;color:var(--jn-text)}.jn-constellation-stats span{font-size:9px;color:var(--jn-text-muted)}.jn-constellation-open-directory{display:flex;justify-content:space-between;align-items:center;margin-top:15px;padding-top:10px;border-top:1px solid var(--jn-border);font-size:10px;color:var(--jn-text);text-decoration:none}.jn-constellation-open-directory:hover{color:var(--jn-accent-hover)}.jn-constellation-coverage{margin-top:14px;padding-top:11px;border-top:1px solid var(--jn-border)}.jn-constellation-coverage-list{display:grid;gap:8px;margin-top:9px}.jn-constellation-coverage-list>div{display:grid;grid-template-columns:68px minmax(0,1fr);gap:8px;align-items:start}.jn-constellation-coverage-list span{font-size:9px;color:var(--jn-text-muted)}.jn-constellation-coverage-list strong{font-size:10px;line-height:1.5;font-weight:600;color:var(--jn-text);overflow-wrap:anywhere}.jn-constellation-coverage-empty{display:block;margin-top:8px;font-size:9px;color:var(--jn-text-muted)}[data-port-row].is-topology-focused{outline:2px solid var(--jn-accent);outline-offset:-2px;background:var(--jn-accent-soft)}
@media(max-width:760px){.jn-constellation{padding:12px}.jn-constellation-layout{grid-template-columns:1fr}.jn-constellation-detail{min-height:0}.jn-constellation-canvas svg{max-height:360px}.jn-constellation-label{font-size:7px}}

.jn-zodiac-coverage{margin:18px 0 6px;padding:16px;border:1px solid var(--jn-border);border-radius:13px;background:var(--jn-surface)}
.jn-zodiac-coverage-head{display:flex;justify-content:space-between;align-items:end;gap:12px;margin-bottom:13px}.jn-zodiac-coverage-title{font-size:13px;font-weight:750;color:var(--jn-text-strong)}.jn-zodiac-coverage-sub{margin-top:4px;font-size:10px;color:var(--jn-text-muted)}
.jn-zodiac-area-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:11px}
.jn-zodiac-area{border:1px solid var(--jn-border);border-radius:11px;padding:13px;background:var(--jn-panel);min-width:0}
.jn-zodiac-area-name{font-size:12px;font-weight:750;color:var(--jn-text-strong);overflow-wrap:anywhere}
.jn-zodiac-area-meta{margin-top:4px;font-size:9px;color:var(--jn-text-muted)}
.jn-zodiac-subarea{margin-top:10px;padding:9px;border-radius:8px;background:var(--jn-surface);border:1px solid var(--jn-border)}
.jn-zodiac-subarea-name{font-size:10px;font-weight:700;color:var(--jn-text)}
.jn-zodiac-kelurahan{margin-top:7px;padding-left:10px;border-left:2px solid var(--jn-accent);font-size:9px;color:var(--jn-text-muted);line-height:1.55;overflow-wrap:anywhere}
.jn-zodiac-empty{padding:22px;text-align:center;color:var(--jn-text-muted);font-size:11px}
.jn-panel:fullscreen{width:100vw!important;height:100vh!important;max-width:none!important;margin:0!important;padding:18px!important;overflow:auto!important;border-radius:0!important;background:var(--jn-bg)!important}
.jn-constellation:fullscreen{width:100vw!important;height:100vh!important;margin:0!important;padding:22px!important;overflow:auto!important;border:0!important;border-radius:0!important;background:var(--jn-bg)!important}
.jn-constellation:fullscreen .jn-constellation-canvas svg{max-height:none;height:calc(100vh - 170px);min-height:520px}
.jn-panel:fullscreen .jn-constellation{margin-top:0}
@media(max-width:700px){.jn-zodiac-area-grid{grid-template-columns:1fr}}

</style>
<div class="jn-constellation" data-constellation data-frame="{{ $monitorFrame }}">
    <div class="jn-constellation-head">
        <div>
            <div class="jn-constellation-kicker">LIVE NETWORK MAP · FRAME {{ $monitorFrame }}</div>
            <h3 class="jn-constellation-title">{{ $selectedOlt?->name ?? $monitorScan['olt'] }} <span>Constellation</span></h3>
            <p class="jn-constellation-subtitle">Pilih titik port untuk melihat kondisi ONT dan cakupan wilayah.</p>
        </div>
        <div class="flex items-center gap-3">
            <div class="jn-constellation-count"><strong>{{ $topologyPorts->count() }}</strong><span>PORTS MAPPED</span></div>
            <button type="button" data-topology-fullscreen class="inline-flex h-9 items-center gap-2 rounded-lg border border-slate-500/25 px-3 text-xs font-semibold text-slate-300 transition hover:border-blue-400/50 hover:bg-blue-500/10 hover:text-white">
                <i data-lucide="maximize" class="h-4 w-4"></i><span>Fullscreen</span>
            </button>
        </div>
    </div>
    <div class="jn-constellation-layout">
        <div class="jn-constellation-canvas">
            <svg viewBox="0 0 760 {{ $topologySvgHeight }}" role="img" aria-label="Topologi OLT, port, dan area cakupan {{ $selectedOlt?->name }}">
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
                    <g class="jn-constellation-node {{ $nodeState }}" data-topology-node data-slot="{{ $port['slot'] }}" data-port="{{ $port['port'] }}" data-state="{{ $nodeState }}" data-total-ont="{{ $port['totalOnt'] ?? 0 }}" data-online="{{ $port['online'] ?? 0 }}" data-offline="{{ $port['offline'] ?? 0 }}" data-los="{{ $port['los'] ?? 0 }}" data-dying-gasp="{{ $port['dyingGasp'] ?? 0 }}" data-branch-name="{{ $port['branch']['name'] ?? '' }}" data-branch-code="{{ $port['branch']['code'] ?? '' }}" data-branch-latitude="{{ $port['branch']['latitude'] ?? '' }}" data-branch-longitude="{{ $port['branch']['longitude'] ?? '' }}" data-coverage-branches="{{ $port['coverage']['branches'] ?? '' }}" data-coverage-cities="{{ $port['coverage']['cities'] ?? '' }}" data-coverage-kelurahans="{{ $port['coverage']['kelurahans'] ?? '' }}" data-coverage-areas="{{ $port['coverage']['areas'] ?? '' }}" data-coverage-sub-areas="{{ $port['coverage']['subAreas'] ?? '' }}" data-total-customer="{{ $port['coverage']['totalCustomer'] ?? 0 }}" tabindex="0" role="button" aria-label="Slot {{ $port['slot'] }} Port {{ $port['port'] }} {{ $nodeState }}">
                        <line x1="{{ $topologyCx }}" y1="{{ $topologyCy }}" x2="{{ round($x, 2) }}" y2="{{ round($y, 2) }}" class="jn-constellation-link"/>
                        <circle cx="{{ round($x, 2) }}" cy="{{ round($y, 2) }}" r="10" class="jn-constellation-hit"/>
                        <circle cx="{{ round($x, 2) }}" cy="{{ round($y, 2) }}" r="5" class="jn-constellation-dot"/>
                        <text x="{{ round($x, 2) }}" y="{{ round($y + 19, 2) }}" text-anchor="middle" class="jn-constellation-label">{{ $port['slot'] }}/{{ $port['port'] }}</text>
                    </g>
                @endforeach

                {{-- Port -> Area links. These are drawn only from persisted snapshot relationships. --}}
                @foreach($topologyAreaNodes as $areaIndex => $areaNode)
                    @php $areaY = 50 + ($areaIndex * 76); @endphp
                    @foreach($topologyPorts as $portIndex => $port)
                        @if($areaNode['ports']->contains($port['slot'].'/'.$port['port']))
                            @php
                                $portAngle = (-90 + (360 * $portIndex / $topologyCount)) * pi() / 180;
                                $portX = $topologyCx + $topologyRadius * cos($portAngle);
                                $portY = $topologyCy + $topologyRadius * sin($portAngle);
                            @endphp
                            <path d="M {{ round($portX, 2) }} {{ round($portY, 2) }} C {{ round($portX + 70, 2) }} {{ round($portY, 2) }}, {{ $topologyAreaX - 90 }} {{ $areaY + 18 }}, {{ $topologyAreaX - 52 }} {{ $areaY + 18 }}"
                                class="jn-constellation-area-link"/>
                        @endif
                    @endforeach
                @endforeach
                @foreach($topologyAreaNodes as $areaIndex => $areaNode)
                    @php $areaY = 50 + ($areaIndex * 76); @endphp
                    <g class="jn-constellation-area-node" data-area-node data-area-name="{{ $areaNode['name'] }}"
                       data-area-ports="{{ $areaNode['ports']->implode(', ') }}" tabindex="0" role="button"
                       aria-label="Area {{ $areaNode['name'] }}, {{ $areaNode['ports']->count() }} port terhubung">
                        <rect x="{{ $topologyAreaX - 52 }}" y="{{ $areaY }}" width="120" height="38" rx="9" class="jn-constellation-area-box"/>
                        <text x="{{ $topologyAreaX + 8 }}" y="{{ $areaY + 16 }}" text-anchor="middle" class="jn-constellation-area-title">{{ \Illuminate\Support\Str::limit($areaNode['name'], 18) }}</text>
                        <text x="{{ $topologyAreaX + 8 }}" y="{{ $areaY + 29 }}" text-anchor="middle" class="jn-constellation-area-meta">{{ $areaNode['ports']->count() }} PORT LINK</text>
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


@php
    $zodiacCoverageBlocks = $topologyPorts
        ->filter(fn ($port) => filled($port['coverage']['areas'] ?? null)
            || filled($port['coverage']['subAreas'] ?? null)
            || filled($port['coverage']['kelurahans'] ?? null))
        ->groupBy(fn ($port) => trim((string) ($port['coverage']['areas'] ?? 'Tanpa Area')))
        ->map(function ($areaPorts) {
            return $areaPorts->groupBy(fn ($port) => trim((string) ($port['coverage']['subAreas'] ?? 'Tanpa Sub-area')))
                ->map(function ($subAreaPorts) {
                    return $subAreaPorts->groupBy(fn ($port) => trim((string) ($port['coverage']['kelurahans'] ?? 'Tanpa Kelurahan')));
                });
        });
@endphp
<section class="jn-zodiac-coverage" data-zodiac-coverage>
    <div class="jn-zodiac-coverage-head">
        <div>
            <div class="jn-constellation-kicker">GEOGRAPHIC COVERAGE · PORT SNAPSHOT</div>
            <h3 class="jn-zodiac-coverage-title">Blok Cakupan Wilayah</h3>
            <p class="jn-zodiac-coverage-sub">Hierarki wilayah berdasarkan data tersimpan di olt_port_coverage_snapshots.</p>
        </div>
        <div class="jn-constellation-count"><strong>{{ $zodiacCoverageBlocks->count() }}</strong><span>AREA BLOCKS</span></div>
    </div>
    @if($zodiacCoverageBlocks->isEmpty())
        <div class="jn-zodiac-empty">Belum ada data Area, Sub-area, atau Kelurahan untuk port pada OLT dan frame ini.</div>
    @else
        <div class="jn-zodiac-area-grid">
            @foreach($zodiacCoverageBlocks as $areaName => $subAreas)
                @php
                    $areaPorts = $subAreas->flatten(2);
                    $areaCustomers = $areaPorts->sum(fn ($port) => (int) ($port['coverage']['totalCustomer'] ?? 0));
                @endphp
                <article class="jn-zodiac-area">
                    <div class="jn-zodiac-area-name">{{ $areaName }}</div>
                    <div class="jn-zodiac-area-meta">{{ $areaPorts->count() }} port · {{ number_format($areaCustomers, 0, ',', '.') }} customer tercakup</div>
                    @foreach($subAreas as $subAreaName => $kelurahans)
                        @php $subAreaPorts = $kelurahans->flatten(1); @endphp
                        <div class="jn-zodiac-subarea">
                            <div class="jn-zodiac-subarea-name">{{ $subAreaName }}</div>
                            @foreach($kelurahans as $kelurahanName => $portsInKelurahan)
                                <div class="jn-zodiac-kelurahan">
                                    <strong>{{ $kelurahanName }}</strong>
                                    <span> · {{ $portsInKelurahan->count() }} port / {{ number_format($portsInKelurahan->sum(fn ($port) => (int) ($port['coverage']['totalCustomer'] ?? 0)), 0, ',', '.') }} customer</span>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </article>
            @endforeach
        </div>
    @endif
</section>


@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-topology-fullscreen]').forEach(button => {
        const panel = button.closest('[data-constellation]');
        if (!panel) return;
        const update = () => {
            const active = document.fullscreenElement === panel;
            button.innerHTML = active
                ? '<i data-lucide="minimize" class="h-4 w-4"></i><span>Keluar Fullscreen</span>'
                : '<i data-lucide="maximize" class="h-4 w-4"></i><span>Fullscreen</span>';
            window.lucide?.createIcons();
        };
        button.addEventListener('click', async () => {
            try {
                if (document.fullscreenElement === panel) await document.exitFullscreen();
                else await panel.requestFullscreen();
            } catch (error) {
                console.error('Topology fullscreen failed:', error);
            }
        });
        document.addEventListener('fullscreenchange', update);
        update();
    });
});
</script>
@endpush
