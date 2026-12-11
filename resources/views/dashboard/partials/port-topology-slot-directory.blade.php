{{-- Slot-level aggregate table --}}
<div class="mt-4 border-t border-slate-500/20 pt-4">
            <h3 class="mb-2 text-[10px] font-semibold uppercase tracking-[0.12em] text-slate-500">Slot</h3>
            <div class="h-[300px] overflow-auto">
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