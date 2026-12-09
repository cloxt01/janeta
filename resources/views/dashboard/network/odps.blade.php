<x-layouts.dashboard title="Peta ODP">
    <style>
        #odpMap{height:390px;background:#202020}
        .odp-map .leaflet-control-attribution{background:rgb(24 24 24 / 85%);color:#aaa}
        .odp-map .leaflet-control-attribution a{color:#8ac7a2}
        .odp-map .leaflet-bar a{background:#242424;color:#eee;border-color:#444}
        .odp-map .leaflet-popup-content-wrapper,.odp-map .leaflet-popup-tip{background:#202020;color:#eee}
        .odp-map .leaflet-popup-content{margin:12px 14px}
    </style>

    <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
        <div>
            <div class="mb-3 text-[10px] font-semibold uppercase tracking-[0.12em] text-[#8a8a8a]">
                Network · KMZ / ODP
            </div>
            <h1 class="text-[26px] font-semibold leading-none tracking-tight text-[#f2f2f2]">
                Peta <span class="text-[#8a8a8a]">ODP.</span>
            </h1>
            <p class="mt-2.5 text-xs text-[#a0a0a0]">
                Lihat titik hasil impor KMZ/KML dan telusuri data berdasarkan cabang, jenis, atau nama.
            </p>
        </div>

        @if(auth()->user()->hasPermission('network.odps.import'))
            <form method="post" action="{{ route('network.odps.import') }}" enctype="multipart/form-data"
                  class="flex flex-wrap items-center gap-2 rounded-2xl border border-[#363636] bg-[#222] p-3">
                @csrf
                <input type="file" name="file" accept=".kmz,.kml"
                       class="max-w-[230px] text-xs text-[#aaa] file:mr-3 file:rounded-full file:border-0 file:bg-[#303030] file:px-3 file:py-2 file:text-xs file:font-semibold file:text-[#ddd] hover:file:bg-[#3a3a3a]"
                       required>
                <button type="submit"
                        class="h-9 rounded-full bg-[#0b8a3e] px-5 text-xs font-semibold text-white transition-colors hover:bg-[#0da048]">
                    Impor KMZ / KML
                </button>
                <span class="basis-full px-1 text-[10px] text-[#777]">Maksimal 64 MB · titik akan diperbarui tanpa menghapus pemetaan OLT/port.</span>
            </form>
        @endif
    </div>

    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
        @foreach([
            ['label' => 'Titik ditemukan', 'value' => $summary['total'], 'color' => '#f2f2f2', 'icon' => 'map-pin'],
            ['label' => 'Bernama', 'value' => $summary['named'], 'color' => '#4cd286', 'icon' => 'badge-check'],
            ['label' => 'Belum bernama', 'value' => $summary['unnamed'], 'color' => '#e0b155', 'icon' => 'circle-help'],
        ] as $stat)
            <div class="flex items-center gap-4 rounded-2xl border border-[#2e2e2e] bg-[#1c1c1c] px-5 py-4">
                <span class="grid h-10 w-10 place-items-center rounded-xl bg-[#292929] text-[#999]">
                    <i data-lucide="{{ $stat['icon'] }}" class="h-4 w-4"></i>
                </span>
                <div>
                    <div class="text-[11px] text-[#8a8a8a]">{{ $stat['label'] }}</div>
                    <div class="mt-1 text-xl font-semibold tabular-nums" style="color:{{ $stat['color'] }}">{{ number_format($stat['value']) }}</div>
                </div>
            </div>
        @endforeach
    </div>

    <form method="get" action="{{ route('network.odps.index') }}"
          class="mb-5 flex flex-wrap items-end gap-2 rounded-2xl border border-[#2e2e2e] bg-[#1c1c1c] p-4">
        <label class="min-w-[220px] flex-1 text-[11px] text-[#8a8a8a]">
            Cari ODP / cluster / RK
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Nama, cluster, RK, folder..."
                   class="mt-1.5 h-10 w-full rounded-xl border border-[#3a3a3a] bg-[#242424] px-3 text-xs text-[#e5e5e5] outline-none focus:border-[#666]">
        </label>
        <label class="w-full text-[11px] text-[#8a8a8a] sm:w-40">
            Cabang
            <select name="branch" class="mt-1.5 h-10 w-full rounded-xl border border-[#3a3a3a] bg-[#242424] px-3 text-xs text-[#e5e5e5] outline-none focus:border-[#666]">
                <option value="">Semua cabang</option>
                @foreach($branches as $branch)
                    <option value="{{ $branch }}" @selected(($filters['branch'] ?? '') === $branch)>{{ $branch }}</option>
                @endforeach
            </select>
        </label>
        <label class="w-full text-[11px] text-[#8a8a8a] sm:w-36">
            Jenis titik
            <select name="kind" class="mt-1.5 h-10 w-full rounded-xl border border-[#3a3a3a] bg-[#242424] px-3 text-xs text-[#e5e5e5] outline-none focus:border-[#666]">
                <option value="">Semua jenis</option>
                <option value="odp" @selected(($filters['kind'] ?? '') === 'odp')>ODP</option>
                <option value="dp" @selected(($filters['kind'] ?? '') === 'dp')>DP</option>
                <option value="tube" @selected(($filters['kind'] ?? '') === 'tube')>Tube</option>
            </select>
        </label>
        <label class="w-full text-[11px] text-[#8a8a8a] sm:w-40">
            Penamaan
            <select name="status" class="mt-1.5 h-10 w-full rounded-xl border border-[#3a3a3a] bg-[#242424] px-3 text-xs text-[#e5e5e5] outline-none focus:border-[#666]">
                <option value="">Semua titik</option>
                <option value="named" @selected(($filters['status'] ?? '') === 'named')>Bernama</option>
                <option value="unnamed" @selected(($filters['status'] ?? '') === 'unnamed')>Belum bernama</option>
            </select>
        </label>
        <button type="submit" class="h-10 rounded-full bg-[#303030] px-5 text-xs font-semibold text-[#eee] hover:bg-[#3b3b3b]">Terapkan</button>
        <a href="{{ route('network.odps.index') }}" class="inline-flex h-10 items-center rounded-full px-4 text-xs text-[#999] hover:text-white">Reset</a>
    </form>

    <section class="mb-5 overflow-hidden rounded-2xl border border-[#2e2e2e] bg-[#1c1c1c]">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#2e2e2e] px-5 py-4">
            <div>
                <h2 class="text-sm font-semibold text-[#f2f2f2]">Peta sebaran</h2>
                <p class="mt-1 text-[11px] text-[#888]">Peta menampilkan titik di halaman ini (maksimal 50 titik).</p>
            </div>
            <span class="text-[11px] text-[#999]">{{ $odps->count() }} titik pada halaman ini</span>
        </div>
        <div class="odp-map relative">
            <div id="odpMap" role="application" aria-label="Peta titik ODP"></div>
            <div id="odpMapError" hidden class="absolute inset-0 grid place-items-center px-5 text-center text-xs text-[#aaa]">
                Peta tidak dapat dimuat. Gunakan tautan koordinat pada tabel untuk membuka titik.
            </div>
        </div>
    </section>

    <section class="overflow-hidden rounded-2xl border border-[#2e2e2e] bg-[#1c1c1c]">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#2e2e2e] px-5 py-4">
            <div>
                <h2 class="text-sm font-semibold text-[#f2f2f2]">Daftar titik</h2>
                <p class="mt-1 text-[11px] text-[#888]">Ditemukan {{ number_format($odps->total()) }} titik sesuai filter.</p>
            </div>
            <span class="rounded-full border border-[#3a3a3a] bg-[#242424] px-3 py-1 text-[10px] text-[#aaa]">50 per halaman</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px] text-left">
                <thead class="border-b border-[#2e2e2e] text-[10px] font-semibold uppercase tracking-[0.1em] text-[#8a8a8a]">
                <tr>
                    <th class="px-5 py-3.5">Titik</th>
                    <th class="px-5 py-3.5">Cabang / RK</th>
                    <th class="px-5 py-3.5">Cluster</th>
                    <th class="px-5 py-3.5">Splitter</th>
                    <th class="px-5 py-3.5 text-right">Koordinat</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-[#272727]">
                @forelse($odps as $odp)
                    <tr class="transition-colors hover:bg-[#232323]">
                        <td class="px-5 py-3.5">
                            <div class="flex items-center gap-2">
                                <span class="h-2 w-2 rounded-full {{ $odp->is_named ? 'bg-[#4cd286]' : 'bg-[#e0b155]' }}"></span>
                                <span class="text-[13px] font-semibold text-[#eee]">{{ $odp->name ?: 'Belum bernama' }}</span>
                            </div>
                            <div class="mt-1 ml-4 text-[10px] uppercase text-[#777]">{{ $odp->kind }}{{ $odp->out_port ? ' · '.$odp->out_port : '' }}</div>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-[#c4c4c4]">
                            {{ $odp->branch ?: '—' }}
                            <div class="mt-1 text-[10px] text-[#777]">{{ $odp->rk ?: 'RK —' }}</div>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-[#c4c4c4]">{{ $odp->cluster ?: '—' }}</td>
                        <td class="px-5 py-3.5 text-xs text-[#c4c4c4]">{{ $odp->splitter ?: '—' }}</td>
                        <td class="px-5 py-3.5 text-right">
                            <a class="text-xs text-[#4cd286] hover:underline"
                               href="https://www.google.com/maps?q={{ $odp->latitude }},{{ $odp->longitude }}"
                               target="_blank" rel="noopener noreferrer">
                                {{ number_format($odp->latitude, 6) }}, {{ number_format($odp->longitude, 6) }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-5 py-12 text-center">
                            <div class="text-sm font-medium text-[#ddd]">Belum ada titik yang cocok.</div>
                            <p class="mt-1 text-xs text-[#888]">Ubah filter atau impor file KMZ/KML untuk menambahkan titik.</p>
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if($odps->hasPages())
            <div class="jn-pagination border-t border-[#2e2e2e] px-5 py-4">
                {{ $odps->onEachSide(1)->links('pagination::tailwind') }}
            </div>
        @endif
    </section>

    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"
          integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"
            integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <script>
        (function () {
            var points = {{ Illuminate\Support\Js::from($mapPoints) }};
            var mapElement = document.getElementById('odpMap');
            if (!window.L) {
                document.getElementById('odpMapError').hidden = false;
                return;
            }

            var map = L.map(mapElement, {scrollWheelZoom: false});
            var mapTheme = document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
            var tileUrl = function (theme) {
                return theme === 'light'
                    ? 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png'
                    : 'https://{s}.basemaps.cartocdn.com/dark_all/{z}/{x}/{y}{r}.png';
            };
            var mapTiles = L.tileLayer(tileUrl(mapTheme), {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap contributors &copy; CARTO'
            }).addTo(map);

            window.addEventListener('janeta:themechange', function (event) {
                var nextTheme = event.detail && event.detail.theme === 'light' ? 'light' : 'dark';
                if (nextTheme === mapTheme) return;
                mapTheme = nextTheme;
                mapTiles.setUrl(tileUrl(mapTheme));
            });

            var bounds = [];
            points.forEach(function (point) {
                var lat = Number(point.latitude);
                var lon = Number(point.longitude);
                if (!Number.isFinite(lat) || !Number.isFinite(lon)) return;

                var marker = L.circleMarker([lat, lon], {
                    radius: 7,
                    color: point.kind === 'tube' ? '#e0b155' : '#4cd286',
                    fillColor: point.kind === 'tube' ? '#e0b155' : '#4cd286',
                    fillOpacity: 0.85,
                    weight: 1
                }).addTo(map);

                var popup = document.createElement('div');
                var title = document.createElement('strong');
                title.textContent = point.name || 'Belum bernama';
                popup.appendChild(title);
                [point.kind.toUpperCase(), point.branch, point.cluster, point.rk, point.splitter]
                    .filter(Boolean)
                    .forEach(function (value) {
                        var line = document.createElement('div');
                        line.textContent = value;
                        popup.appendChild(line);
                    });
                marker.bindPopup(popup);
                bounds.push([lat, lon]);
            });

            if (bounds.length > 1) {
                map.fitBounds(bounds, {padding: [28, 28], maxZoom: 16});
            } else if (bounds.length === 1) {
                map.setView(bounds[0], 15);
            } else {
                map.setView([-2.5, 118], 4);
            }
        })();
    </script>
</x-layouts.dashboard>
