{{-- Port topology filters --}}
<form method="get" action="{{ route('dashboard') }}" class="flex flex-wrap items-center gap-2">
        <select name="olt" onchange="this.form.submit()"
                class="h-9 w-auto min-w-[240px] max-w-[320px] rounded-md border border-slate-500/25 bg-transparent !py-0 pl-3 !pr-8 text-xs !leading-normal outline-none transition-colors hover:border-slate-500/40 focus:border-slate-500/60 [&>option]:bg-white [&>option]:text-slate-900">
            @foreach($monitorOlts as $olt)
                <option value="{{ $olt->name }}" @selected($monitorOltName === $olt->name)>{{ $olt->name }} · {{ $olt->host }}</option>
            @endforeach
        </select>

        <select name="olt2" onchange="this.form.submit()"
                aria-label="Bandingkan dengan OLT"
                class="h-9 w-auto min-w-[240px] max-w-[320px] rounded-md border border-slate-500/25 bg-transparent !py-0 pl-3 !pr-8 text-xs !leading-normal outline-none transition-colors hover:border-slate-500/40 focus:border-slate-500/60 [&>option]:bg-white [&>option]:text-slate-900">
            <option value="" @selected(empty($monitorOlt2Name))>Tanpa pembanding</option>
            @foreach($monitorOlts as $olt)
                <option value="{{ $olt->name }}" @selected(($monitorOlt2Name ?? null) === $olt->name)>{{ $olt->name }} · {{ $olt->host }}</option>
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