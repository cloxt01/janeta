<x-layouts.dashboard title="Network Intelligence">
    <div class="mb-7 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[.22em] text-sky-500">JANETA / NETWORK OPERATIONS</p>
            <h1 class="mt-2 text-3xl font-bold tracking-tight">Network Intelligence</h1>
            <p class="mt-1 text-sm text-slate-500">Kondisi jaringan dari hasil ONT summary scraper, bukan scan SSH saat halaman dibuka.</p>
        </div>
        <div class="text-xs text-slate-500">
            Snapshot terakhir:
            <span class="font-medium text-slate-700">{{ $networkMetrics['last_scraped_at'] ? \Illuminate\Support\Carbon::parse($networkMetrics['last_scraped_at'])->diffForHumans() : 'Belum tersedia' }}</span>
        </div>
    </div>


    @include('dashboard.partials.port-topology')

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ([
            ['Total ONT', $networkMetrics['ont_total'], 'database', 'Inventaris snapshot'],
            ['Online', $networkMetrics['ont_online'], 'activity', 'Run state online'],
            ['Offline', $networkMetrics['ont_offline'], 'wifi-off', 'Run state offline'],
            ['Incident aktif', $networkMetrics['active_incidents'], 'alert-triangle', 'Gangguan berjalan'],
        ] as [$label, $value, $icon, $hint])
            <article class="jn-stat-card">
                <div class="flex items-center justify-between">
                    <p class="text-sm text-slate-500">{{ $label }}</p>
                    <i data-lucide="{{ $icon }}" class="h-4 w-4 text-slate-400"></i>
                </div>
                <p class="mt-3 text-3xl font-bold tracking-tight text-slate-900">{{ number_format((int) $value) }}</p>
                <p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>
            </article>
        @endforeach
    </div>

    <div class="mt-5 grid gap-4 xl:grid-cols-3">
        <section class="jn-panel xl:col-span-2">
            <div class="mb-4 flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold">OLT Fleet Status</h2>
                    <p class="mt-1 text-xs text-slate-500">Distribusi ONT dari snapshot terakhir per OLT.</p>
                </div>
                <a href="{{ route('olts.index') }}" class="jn-link text-sm">Kelola OLT <i data-lucide="arrow-up-right"></i></a>
            </div>
            <div class="space-y-4">
                @forelse ($oltIntelligence as $item)
                    @php $percentage = $item['ont_count'] > 0 ? round(($item['online_count'] / $item['ont_count']) * 100) : 0; @endphp
                    <div class="border-t border-slate-200 pt-4 first:border-0 first:pt-0">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="font-medium">{{ $item['olt']->name }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">{{ $item['olt']->host }} · {{ strtoupper($item['olt']->status ?? 'unknown') }}</p>
                            </div>
                            <div class="text-right">
                                <p class="font-semibold tabular-nums">{{ number_format($item['online_count']) }} <span class="font-normal text-slate-400">/ {{ number_format($item['ont_count']) }}</span></p>
                                <p class="text-xs text-slate-500">{{ $percentage }}% online</p>
                            </div>
                        </div>
                        <div class="mt-3 h-2 overflow-hidden rounded-full bg-slate-200">
                            <div class="h-full rounded-full bg-sky-500" style="width: {{ $percentage }}%"></div>
                        </div>
                        <div class="mt-2 flex justify-between text-xs text-slate-500">
                            <span>{{ number_format($item['online_count']) }} online</span>
                            <span>{{ number_format($item['offline_count']) }} offline</span>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Belum ada OLT terdaftar.</p>
                @endforelse
            </div>
        </section>

        <section class="jn-panel">
            <h2 class="font-semibold">Data Monitoring</h2>
            <p class="mt-1 text-xs text-slate-500">Snapshot berkala menggunakan ONT Summary melalui SSH.</p>
            <div class="mt-5 space-y-3 text-sm text-slate-600">
                <div class="flex items-start gap-3">
                    <i data-lucide="database" class="mt-0.5 h-4 w-4 text-emerald-600"></i>
                    <span>Inventaris, status online/offline, waktu up/down, dan penyebab down disimpan dari hasil scraper.</span>
                </div>
                <div class="flex items-start gap-3">
                    <i data-lucide="activity" class="mt-0.5 h-4 w-4 text-emerald-600"></i>
                    <span>Port Monitor membaca ringkasan status port yang sudah tersimpan.</span>
                </div>
                <div class="flex items-start gap-3">
                    <i data-lucide="zap" class="mt-0.5 h-4 w-4 text-emerald-600"></i>
                    <span>Optical RX/TX dan informasi WAN diperiksa langsung saat ONT Lookup, bukan dari snapshot.</span>
                </div>
            </div>
            <a href="{{ route('dashboard.ont') }}" class="jn-link mt-5 inline-flex text-sm">Cari ONT <i data-lucide="arrow-up-right"></i></a>
        </section>
    </div>

    <section class="jn-panel mt-5">
        <div class="mb-4 flex items-center justify-between">
            <div>
                <h2 class="font-semibold">ONT Offline Terbaru</h2>
                <p class="mt-1 text-xs text-slate-500">Last down time dan cause dari snapshot ONT Summary.</p>
            </div>
            <a href="{{ route('dashboard.ont') }}" class="jn-link text-sm">Cari ONT <i data-lucide="arrow-up-right"></i></a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[850px] text-left text-sm">
                <thead class="text-xs uppercase tracking-wide text-slate-500">
                    <tr class="border-b border-slate-200">
                        <th class="pb-3 pr-4 font-medium">ONT / Serial</th>
                        <th class="pb-3 pr-4 font-medium">Posisi</th>
                        <th class="pb-3 pr-4 font-medium">Deskripsi</th>
                        <th class="pb-3 pr-4 font-medium">Last Down</th>
                        <th class="pb-3 pr-4 font-medium">Cause</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentDownOnts as $ont)
                        <tr class="border-b border-slate-100 last:border-0">
                            <td class="py-3 pr-4">
                                <p class="font-medium">{{ $ont->serial_number ?: 'SN tidak tersedia' }}</p>
                                <p class="mt-0.5 text-xs text-slate-500">ONT ID {{ $ont->ont_id }}</p>
                            </td>
                            <td class="py-3 pr-4 text-slate-600">{{ $oltNames->get($ont->olt_id)?->name ?? 'OLT #'.$ont->olt_id }} · {{ $ont->frame }}/{{ $ont->slot }}/{{ $ont->port }}</td>
                            <td class="py-3 pr-4 text-slate-600">{{ $ont->description ?: '—' }}</td>
                            <td class="py-3 pr-4 text-slate-600">{{ $ont->last_down_time ?: '—' }}</td>
                            <td class="py-3 pr-4 text-slate-600">{{ $ont->last_down_cause ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-6 text-center text-sm text-slate-500">Tidak ada ONT offline pada snapshot tersimpan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="mt-5 grid gap-4 md:grid-cols-2">
        <section class="jn-panel">
            <h2 class="font-semibold">Akses & Pengguna</h2>
            <div class="mt-4 grid grid-cols-2 gap-4">
                <div><p class="text-xs text-slate-500">Total User</p><p class="mt-1 text-2xl font-bold">{{ number_format($userCount) }}</p></div>
                <div><p class="text-xs text-slate-500">Admin</p><p class="mt-1 text-2xl font-bold">{{ number_format($adminCount) }}</p></div>
            </div>
        </section>
        <section class="jn-panel">
            <h2 class="font-semibold">Telegram Whitelist</h2>
            <p class="mt-2 text-2xl font-bold">{{ number_format($whitelistCount) }}</p>
            <p class="mt-1 text-xs text-slate-500">Entri whitelist terdaftar.</p>
            <div class="mt-4 space-y-2">
                @forelse ($recentWhitelist as $entry)
                    <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-2 text-sm">
                        <span class="truncate">{{ $entry->name ?: 'Tanpa nama' }}</span>
                        <span class="shrink-0 text-xs text-slate-500">{{ $entry->chat_id }}</span>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">Belum ada data.</p>
                @endforelse
            </div>
        </section>
    </div>
</x-layouts.dashboard>
