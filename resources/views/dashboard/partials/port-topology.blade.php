{{-- resources/views/dashboard/partials/port-topology.blade.php --}}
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

    {{-- TOOLBAR --}}
    <form method="get" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-2">
        <select name="olt" onchange="this.form.submit()"
                class="h-9 w-auto min-w-[240px] max-w-[320px] rounded-md border border-slate-500/25 bg-transparent !py-0 pl-3 !pr-8 text-xs !leading-normal outline-none transition-colors hover:border-slate-500/40 focus:border-slate-500/60 [&>option]:bg-white [&>option]:text-slate-900">
            @foreach($monitorOlts as $olt)
                <option value="{{ $olt->name }}" @selected($monitorOltName === $olt->name)>{{ $olt->name }} · {{ $olt->host }}</option>
            @endforeach
        </select>

        <label class="flex h-9 items-center gap-2 rounded-md border border-slate-500/25 pl-3 pr-1 text-xs text-slate-500 transition-colors focus-within:border-slate-500/60 hover:border-slate-500/40">
            Frame
            <input name="frame" value="{{ $monitorFrame }}" inputmode="numeric"
                   class="h-7 w-10 rounded bg-transparent text-center font-mono text-xs outline-none">
        </label>

        <button type="submit"
                class="h-9 rounded-md border border-slate-500/25 px-3.5 text-xs font-medium transition-colors hover:border-slate-500/40 hover:bg-slate-500/10">
            Muat ulang
        </button>

        <span class="ml-auto text-[11px] text-slate-500" data-port-sync-label>Memuat snapshot port…</span>
    </form>

    @if($monitorError)
        <div class="mt-4 rounded-md border border-red-500/25 bg-red-500/5 px-3 py-2 text-xs text-red-300">
            {{ $monitorError }}
        </div>
    @endif

    {{-- SCRAPER PROGRESS --}}
    <!-- <div class="mt-4 border-t border-slate-500/20 pt-4" data-scrape-progress data-state="idle">
        <div class="flex items-center gap-4 text-xs">
            <span class="flex w-24 shrink-0 items-center gap-2 text-[10px] font-semibold uppercase tracking-[0.1em] text-slate-400"
                  data-scrape-progress-status data-state="idle">
                <span class="scrape-dot h-1.5 w-1.5 rounded-full"></span>
                <span data-scrape-progress-status-label>Idle</span>
            </span>
            <span class="min-w-0 flex-1 truncate" data-scrape-current-port>Menunggu snapshot…</span>
            <span class="shrink-0 font-mono tabular-nums text-slate-500" data-scrape-progress-count>— / — port</span>
            <span class="w-10 shrink-0 text-right font-mono tabular-nums" data-scrape-progress-percent>0%</span>
        </div>
        <div class="mt-2.5 h-[3px] overflow-hidden rounded-full bg-slate-500/20">
            <div class="h-full rounded-full bg-[#16a34a] transition-[width] duration-300" style="width:0%" data-scrape-progress-bar></div>
        </div>
        <div class="mt-1.5 text-[10px] text-slate-500" data-scrape-updated-at>Last updated —</div>
    </div> -->

    @if($monitorScan)
        @php
            $slots = collect($monitorScan['slots']);
            $activeSlots = $slots->filter(fn ($sl) => count($sl['ports']) > 0);
            $totalPorts = $activeSlots->sum(fn ($sl) => count($sl['ports']));
        @endphp

        {{-- DEVICE + SUMMARY --}}
        <div class="mt-4 flex flex-wrap items-center justify-between gap-x-8 gap-y-3 border-t border-slate-500/20 pt-4">
            <div class="flex min-w-0 items-center gap-3">
                <i data-lucide="server" class="h-4 w-4 shrink-0 text-slate-500"></i>
                <div class="min-w-0">
                    <div class="flex items-baseline gap-2">
                        <span class="text-sm font-semibold">{{ $selectedOlt?->name ?? $monitorScan['olt'] }}</span>
                        <span class="font-mono text-[11px] text-slate-500">{{ $selectedOlt?->host ?? 'OLT device' }} · Frame {{ $monitorScan['frame'] }}</span>
                    </div>
                    <div class="mt-0.5 text-[11px] text-slate-500">Snapshot {{ $monitorScan['scanned_at']->format('d M Y, H:i:s') }}</div>
                </div>
            </div>

            <dl class="flex items-center divide-x divide-slate-500/20">
                <div class="px-5 first:pl-0">
                    <dt class="text-[10px] uppercase tracking-[0.1em] text-slate-500">Total ONT</dt>
                    <dd class="mt-0.5 font-mono text-lg font-semibold tabular-nums" data-port-stat="total_ont">{{ $summary['totalOnt'] ?? 0 }}</dd>
                </div>
                <div class="px-5">
                    <dt class="text-[10px] uppercase tracking-[0.1em] text-slate-500">Online</dt>
                    <dd class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#4cd286]" data-port-stat="online">{{ $summary['online'] ?? 0 }}</dd>
                </div>
                <div class="px-5">
                    <dt class="text-[10px] uppercase tracking-[0.1em] text-slate-500">Offline</dt>
                    <dd class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#f87171]" data-port-stat="offline">{{ $summary['offline'] ?? 0 }}</dd>
                </div>
                <div class="px-5 last:pr-0">
                    <dt class="text-[10px] uppercase tracking-[0.1em] text-slate-500">Dying Gasp</dt>
                    <dd class="mt-0.5 font-mono text-lg font-semibold tabular-nums text-[#fb923c]" data-port-stat="dyingGasp">{{ $summary['dyingGasp'] ?? 0 }}</dd>
                </div>
            </dl>
        </div>

        {{-- SLOT TABLE --}}
        <div class="mt-4 border-t border-slate-500/20 pt-4">
            <h3 class="mb-2 text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-500">Slot</h3>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[600px] text-left text-xs">
                    <thead class="text-[10px] uppercase tracking-[0.1em] text-slate-500">
                    <tr class="border-b border-slate-500/20">
                        <th class="py-2 pr-4 font-medium">Slot</th>
                        <th class="px-4 py-2 text-right font-medium">Port up</th>
                        <th class="px-4 py-2 text-right font-medium">Total ONT</th>
                        <th class="px-4 py-2 text-right font-medium">Online</th>
                        <th class="px-4 py-2 text-right font-medium">Offline</th>
                        <th class="py-2 pl-4 text-right font-medium">Dying Gasp</th>
                    </tr>
                    </thead>

                    <tbody class="divide-y divide-slate-500/15 font-mono tabular-nums">
                    @foreach($slots as $slotScan)
                        @php $ps = collect($slotScan['ports']); $ss = $slotScan['summary'] ?? []; @endphp
                        <tr class="transition-colors hover:bg-slate-500/[0.06]" data-slot-row="{{ $slotScan['slot'] }}">
                            <td class="py-2 pr-4 font-sans font-medium">Slot {{ $slotScan['slot'] }}</td>
                            <td class="px-4 py-2 text-right text-slate-400"><span data-slot-stat="up">{{ $ps->where('state', 'online')->count() }}</span> / {{ $ps->count() }}</td>
                            <td class="px-4 py-2 text-right"><span data-slot-stat="total_ont">{{ $ss['totalOnt'] ?? 0 }}</span></td>
                            <td class="px-4 py-2 text-right text-[#4cd286]"><span data-slot-stat="online">{{ $ss['online'] ?? 0 }}</span></td>
                            <td class="px-4 py-2 text-right text-[#f87171]"><span data-slot-stat="offline">{{ $ss['offline'] ?? 0 }}</span></td>
                            <td class="py-2 pl-4 text-right text-[#fb923c]"><span data-slot-stat="dyingGasp">{{ $ss['dyingGasp'] ?? 0 }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>

                    <tfoot class="font-mono tabular-nums">
                    <tr class="border-t border-slate-500/35 font-semibold">
                        <td class="py-2 pr-4 font-sans">Total</td>
                        <td class="px-4 py-2 text-right">
                            {{ $slots->sum(fn ($sl) => collect($sl['ports'])->where('state', 'online')->count()) }} / {{ $totalPorts }}
                        </td>
                        <td class="px-4 py-2 text-right">{{ $summary['totalOnt'] ?? 0 }}</td>
                        <td class="px-4 py-2 text-right text-[#4cd286]">{{ $summary['online'] ?? 0 }}</td>
                        <td class="px-4 py-2 text-right text-[#f87171]">{{ $summary['offline'] ?? 0 }}</td>
                        <td class="py-2 pl-4 text-right text-[#fb923c]">{{ $summary['dyingGasp'] ?? 0 }}</td>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- PORT DIRECTORY --}}
        <div class="mt-4 border-t border-slate-500/20 pt-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-400">Port directory</h3>
                    <p class="mt-1 text-[11px] text-slate-500">{{ $totalPorts }} port terdaftar</p>
                </div>
                <div class="flex flex-wrap items-center gap-2" data-port-pagination>
                    <label class="flex h-8 items-center gap-2 rounded-md border border-white/10 px-2.5 text-[11px] text-slate-500">
                        Baris
                        <select data-port-page-size class="bg-transparent text-xs text-slate-300 outline-none [&>option]:bg-[#222] [&>option]:text-slate-200">
                            <option value="10" selected>10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </select>
                    </label>
                    <span class="min-w-[105px] text-right text-[10px] tabular-nums text-slate-500" data-port-page-info>Menampilkan 0–0 dari {{ $totalPorts }}</span>
                    <button type="button" data-port-prev disabled class="h-8 rounded-md border border-white/10 px-2.5 text-[11px] text-slate-400 transition hover:bg-white/[.04] disabled:cursor-not-allowed disabled:opacity-30">Prev</button>
                    <button type="button" data-port-next class="h-8 rounded-md border border-white/10 px-2.5 text-[11px] text-slate-400 transition hover:bg-white/[.04] disabled:cursor-not-allowed disabled:opacity-30">Next</button>
                </div>
            </div>
            <div class="max-h-[480px] overflow-auto">
                <table class="w-full min-w-[760px] text-left text-xs">
                    <thead class="text-[10px] uppercase tracking-[0.1em] text-slate-500">
                    <tr class="border-b border-slate-500/20">
                        <th class="py-2 pr-4 font-medium">Port</th>
                        <th class="px-4 py-2 font-medium">Nama port</th>
                        <th class="px-4 py-2 font-medium">Status</th>
                        <th class="px-4 py-2 text-right font-medium">Total</th>
                        <th class="px-4 py-2 text-right font-medium">Online</th>
                        <th class="px-4 py-2 text-right font-medium">Offline</th>
                        <th class="py-2 pl-4 text-right font-medium">Dying Gasp</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-500/15" data-port-directory-body>
                    @foreach($activeSlots as $slotScan)
                        @foreach($slotScan['ports'] as $port)
                            <tr class="transition-colors hover:bg-slate-500/[0.06]" data-port-row data-frame="{{ $monitorFrame }}" data-slot="{{ $slotScan['slot'] }}" data-port="{{ $port['port'] }}" data-state="{{ $port['state'] }}" data-total-ont="{{ $port['totalOnt'] ?? 0 }}" data-online="{{ $port['online'] }}" data-offline="{{ $port['offline'] }}" data-los="{{ $port['los'] }}" data-dying-gasp="{{ $port['dyingGasp'] }}">
                                <td class="whitespace-nowrap py-2 pr-4 font-mono font-medium">{{ $monitorFrame }}/{{ $slotScan['slot'] }}/{{ $port['port'] }}</td>
                                <td class="px-4 py-2">{{ $port['description'] ?: 'Belum ada nama port' }}</td>
                                <td class="px-4 py-2">
                                    <span class="inline-flex items-center gap-2" data-port-status-wrap>
                                        <i class="port-dot {{ $port['state'] }}" data-port-status-dot></i>
                                        <span data-port-status class="text-[11px] font-semibold uppercase tracking-wide {{ $port['state'] === 'online' ? 'text-[#4cd286]' : ($port['state'] === 'los' ? 'text-[#fb923c]' : 'text-[#f87171]') }}">{{ strtoupper($port['state']) }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-2 text-right font-mono tabular-nums">{{ number_format((int) ($port['totalOnt'] ?? 0)) }}</td>
                                <td class="px-4 py-2 text-right font-mono tabular-nums text-[#4cd286]">{{ number_format((int) $port['online']) }}</td>
                                <td class="px-4 py-2 text-right font-mono tabular-nums text-[#f87171]">{{ number_format((int) $port['offline']) }}</td>
                                <td class="py-2 pl-4 text-right font-mono tabular-nums text-[#fb923c]">{{ number_format((int) $port['dyingGasp']) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                    </tbody>
                </table>
            </div>

            {{-- LEGEND --}}
            <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1.5 border-t border-slate-500/20 pt-3 text-[11px] text-slate-500">
                <span class="inline-flex items-center gap-1.5"><i class="port-dot online"></i>Online · min. 1 ONT aktif</span>
                <span class="inline-flex items-center gap-1.5"><i class="port-dot"></i>Offline</span>
                <span class="inline-flex items-center gap-1.5 text-[#fb923c]">Dying Gasp · bagian dari Offline</span>
                <span class="inline-flex items-center gap-1.5 text-[#eab308]">Kuning = sedang di-scrape</span>
            </div>
        </div>
    @endif

</section>