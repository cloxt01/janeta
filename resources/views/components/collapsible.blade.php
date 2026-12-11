{{-- resources/views/components/collapsible.blade.php --}}
@props([
    'sectionId',
    'title',
    'description' => null,
    'icon' => null,
    'badge' => null,
    'realtime' => false,
    'open' => true,
])

@once
<style>
    .jn-collapse{display:grid;grid-template-rows:1fr;transition:grid-template-rows .3s ease}
    .jn-collapse[data-collapsed="true"]{grid-template-rows:0fr}
    .jn-collapse-inner{min-height:0;overflow:hidden}
    .jn-collapse[data-collapsed="false"] .jn-collapse-inner{overflow:visible}
    .jn-collapse[data-collapsed="true"] .jn-collapse-inner{visibility:hidden;transition:visibility 0s .3s}
    .jn-chevron{transition:transform .25s ease}

    /* indikator Reverb di bar: atur lewat data-state pada [data-realtime-status] */
    @keyframes janeta-rt-pulse{50%{opacity:.35}}
    .rt-dot{background:#eab308;animation:janeta-rt-pulse 1.2s ease-in-out infinite}
    [data-realtime-status][data-state="connected"] .rt-dot{background:#22c55e;box-shadow:0 0 6px 1px rgb(34 197 94 / 50%);animation:none}
    [data-realtime-status][data-state="disconnected"] .rt-dot,
    [data-realtime-status][data-state="unavailable"] .rt-dot,
    [data-realtime-status][data-state="failed"] .rt-dot,
    [data-realtime-status][data-state="error"] .rt-dot{background:#ef4444;box-shadow:none;animation:none}
    [data-collapse-toggle][aria-expanded="false"] .jn-chevron{transform:rotate(-90deg)}
</style>
@endonce

<div class="mb-5" data-collapsible="{{ $sectionId }}">
    <button type="button" data-collapse-toggle
            aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="collapsible-{{ $sectionId }}"
            class="jn-panel flex w-full items-center gap-3.5 text-left transition-colors hover:border-slate-500/40">
        @if($icon)
            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-slate-500/10 text-slate-400">
                <i data-lucide="{{ $icon }}" class="h-4 w-4"></i>
            </span>
        @endif

        <span class="min-w-0 flex-1">
            <span class="block text-sm font-semibold">{{ $title }}</span>
            @if($description)
                <span class="mt-0.5 block truncate text-xs text-slate-500">{{ $description }}</span>
            @endif
        </span>

        @if($badge)
            <span class="shrink-0 rounded-full border border-slate-500/30 px-2.5 py-1 text-[10px] font-semibold tabular-nums text-slate-400">{{ $badge }}</span>
        @endif

        @if($realtime)
            <span data-realtime-status data-state="initialized" class="flex shrink-0 items-center gap-2 text-[11px] text-slate-500">
                <span class="rt-dot h-1.5 w-1.5 rounded-full"></span>
                <span data-realtime-label class="hidden sm:inline">Reverb…</span>
            </span>
        @endif

        <i data-lucide="chevron-down" class="jn-chevron h-4 w-4 shrink-0 text-slate-400"></i>
    </button>

    <div class="jn-collapse" id="collapsible-{{ $sectionId }}" data-collapse-body data-collapsed="{{ $open ? 'false' : 'true' }}">
        <div class="jn-collapse-inner">
            <div class="pt-5">
                {{ $slot }}
            </div>
        </div>
    </div>
</div>

@once
<script>
(function () {
    const PREFIX = 'janeta.collapsible.';

    function init() {
        const wraps = Array.from(document.querySelectorAll('[data-collapsible]'));

        wraps.forEach(wrap => {
            const key  = wrap.dataset.collapsible;
            const btn  = wrap.querySelector(':scope > [data-collapse-toggle]');
            const body = wrap.querySelector(':scope > [data-collapse-body]');
            if (!btn || !body) return;

            wrap._setCollapsed = function (collapsed, persist) {
                body.dataset.collapsed = collapsed ? 'true' : 'false';
                btn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
                if (persist) {
                    try { localStorage.setItem(PREFIX + key, collapsed ? '1' : '0'); } catch (e) {}
                }
            };

            // state tersimpan menimpa default dari prop `open`
            try {
                const saved = localStorage.getItem(PREFIX + key);
                if (saved !== null) wrap._setCollapsed(saved === '1', false);
            } catch (e) {}

            btn.addEventListener('click', () => {
                wrap._setCollapsed(body.dataset.collapsed !== 'true', true);
            });
        });

        // tombol "Buka semua" / "Tutup semua"
        document.querySelectorAll('[data-collapse-all]').forEach(b => {
            b.addEventListener('click', () => {
                const collapsed = b.dataset.collapseAll === 'close';
                wraps.forEach(w => w._setCollapsed && w._setCollapsed(collapsed, true));
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
</script>
@endonce