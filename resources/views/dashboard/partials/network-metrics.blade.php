{{-- resources/views/dashboard/partials/network-metrics.blade.php --}}
<div class="mb-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ([
        // [label, nilai, ikon, keterangan, warna angka, warna ikon, ring kartu]
        ['Total ONT',      $networkMetrics['ont_total'],        'database',       'Inventaris snapshot', 'text-slate-900',   'text-slate-400',   ''],
        ['Online',         $networkMetrics['ont_online'],       'activity',       'Run state online',    'text-emerald-500', 'text-emerald-500', 'ring-1 ring-emerald-500/20'],
        ['Offline',        $networkMetrics['ont_offline'],      'wifi-off',       'Run state offline',   'text-red-500',     'text-red-500',     'ring-1 ring-red-500/30'],
        ['Incident aktif', $networkMetrics['active_incidents'], 'alert-triangle', 'Gangguan berjalan',   'text-orange-500',  'text-orange-500',  'ring-1 ring-orange-500/25'],
    ] as [$label, $value, $icon, $hint, $valueClass, $iconClass, $ringClass])
        <article class="jn-stat-card {{ $ringClass }}">
            <div class="flex items-center justify-between">
                <p class="text-sm text-slate-500">{{ $label }}</p>
                <i data-lucide="{{ $icon }}" class="h-4 w-4 {{ $iconClass }}"></i>
            </div>
            <p class="mt-3 text-3xl font-bold tracking-tight {{ $valueClass }}">{{ number_format((int) $value) }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
        </article>
    @endforeach
</div>