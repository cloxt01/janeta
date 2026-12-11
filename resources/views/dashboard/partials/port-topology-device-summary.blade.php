{{-- OLT device identity and aggregate counters --}}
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