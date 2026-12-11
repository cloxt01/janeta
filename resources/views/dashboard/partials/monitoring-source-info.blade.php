{{-- Monitoring data source explanation --}}
<section class="jn-panel min-w-0 p-4 sm:p-5">
        <div class="flex items-center gap-2">
            <span class="grid h-8 w-8 place-items-center rounded-lg bg-emerald-500/10 text-emerald-400"><i data-lucide="database" class="h-4 w-4"></i></span>
            <h2 class="text-sm font-semibold text-slate-100">Sumber Monitoring</h2>
        </div>
        <p class="mt-3 text-xs leading-5 text-slate-500">Dashboard menggunakan data ONT Summary yang sudah disimpan oleh scraper. Membuka halaman tidak memicu scan SSH ke OLT.</p>
        <ul class="mt-4 space-y-3 text-xs leading-5 text-slate-400">
            <li class="flex items-start gap-2.5"><i data-lucide="list-checks" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400"></i><span>Inventaris, status ONT, waktu down, dan penyebab gangguan berasal dari snapshot.</span></li>
            <li class="flex items-start gap-2.5"><i data-lucide="network" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400"></i><span>Port Monitor membaca ringkasan port yang tersimpan dan menerima pembaruan realtime.</span></li>
            <li class="flex items-start gap-2.5"><i data-lucide="zap" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-400"></i><span>Optical dan WAN diperiksa saat ONT Lookup, bukan pada proses bulk scraper.</span></li>
        </ul>
        <a href="{{ route('dashboard.ont') }}" class="jn-link mt-5 inline-flex items-center gap-1 text-xs">Cari ONT <i data-lucide="arrow-up-right" class="h-3.5 w-3.5"></i></a>
    </section>