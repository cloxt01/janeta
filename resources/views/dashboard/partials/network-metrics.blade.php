{{-- resources/views/dashboard/partials/network-metrics.blade.php --}}
<div class="grid grid-cols-2 gap-3 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ([
        ['Total ONT', $networkMetrics['ont_total'], 'database', 'Inventaris snapshot', 'text-slate-100', 'text-slate-400', ''],
        ['Online', $networkMetrics['ont_online'], 'activity', 'Run state online', 'text-emerald-400', 'text-emerald-400', 'border-emerald-500/20'],
        ['Offline', $networkMetrics['ont_offline'], 'wifi-off', 'Run state offline', 'text-rose-400', 'text-rose-400', 'border-rose-500/20'],
        ['Incident aktif', $networkMetrics['active_incidents'], 'alert-triangle', 'Gangguan berjalan', 'text-amber-400', 'text-amber-400', 'border-amber-500/20'],
    ] as [$label, $value, $icon, $hint, $valueClass, $iconClass, $borderClass])
        <article class="jn-panel min-w-0 border {{ $borderClass }} p-4 sm:p-5">
            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-xs font-medium text-slate-400 sm:text-sm">{{ $label }}</p>
                <i data-lucide="{{ $icon }}" class="h-4 w-4 shrink-0 {{ $iconClass }}"></i>
            </div>
            <p class="mt-3 font-mono text-2xl font-semibold tracking-tight tabular-nums sm:text-3xl {{ $valueClass }}">{{ number_format((int) $value) }}</p>
            <p class="mt-1 text-[11px] text-slate-500 sm:text-xs">{{ $hint }}</p>
        </article>
    @endforeach
</div>