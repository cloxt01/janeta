{{-- Port-level directory and pagination --}}
<div id="port-directory" class="mt-4 border-t border-slate-500/20 pt-4">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-400">Port directory</h3>
                    <p class="mt-1 text-[11px] text-slate-500">{{ $totalPorts }} port terdaftar</p>
                </div>
                <label class="flex h-8 items-center gap-2 rounded-md border border-white/10 px-2.5 text-[11px] text-slate-500">
                    Slot
                    <select data-slot-filter class="bg-transparent text-xs text-slate-300 outline-none [&>option]:bg-[#222] [&>option]:text-slate-200">
                        <option value="all" selected>Semua slot</option>
                        @foreach($activeSlots as $slotOption)
                            <option value="{{ $slotOption['slot'] }}">Slot {{ $slotOption['slot'] }}</option>
                        @endforeach
                    </select>
                </label>
                <span class="text-[10px] tabular-nums text-slate-500" data-slot-filter-info>{{ $totalPorts }} port ditampilkan</span>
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
                            <tr class="transition-colors hover:bg-slate-500/[0.06]" data-port-row data-frame="{{ $monitorFrame }}" data-slot="{{ $slotScan['slot'] }}" data-port="{{ $port['port'] }}" data-state="{{ $port['state'] }}" data-total-ont="{{ $port['totalOnt'] ?? 0 }}" data-online="{{ $port['online'] }}" data-offline="{{ $port['offline'] }}" data-los="{{ $port['los'] }}" data-dying-gasp="{{ $port['dyingGasp'] }}" data-branch-name="{{ $port['branch']['name'] ?? '' }}" data-branch-code="{{ $port['branch']['code'] ?? '' }}" data-branch-latitude="{{ $port['branch']['latitude'] ?? '' }}" data-branch-longitude="{{ $port['branch']['longitude'] ?? '' }}" data-coverage-branches="{{ $port['coverage']['branches'] ?? '' }}" data-coverage-cities="{{ $port['coverage']['cities'] ?? '' }}" data-coverage-kelurahans="{{ $port['coverage']['kelurahans'] ?? '' }}" data-coverage-areas="{{ $port['coverage']['areas'] ?? '' }}" data-coverage-sub-areas="{{ $port['coverage']['subAreas'] ?? '' }}" data-total-customer="{{ $port['coverage']['totalCustomer'] ?? 0 }}">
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