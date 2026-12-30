<x-layouts.dashboard title="Mapping Polygon Area">
    @php
        $unmappedCount = $coordinates->count() - $mappedCount;
        $mapData = $coordinates->map(fn ($item) => [
            'name' => $item->cluster_name,
            'subArea' => $item->billing_sub_area_name,
            'area' => $item->billing_area_name,
            'mapped' => (bool) ($item->billing_sub_area_id || $item->billing_area_id),
            'type' => $item->polygon_type,
            'coordinates' => $item->coordinates,
        ])->values();
    @endphp
    <div class="am-page">
        <style>
            .am-page{color:var(--jn-text);display:grid;gap:16px}.am-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap}.am-title{font-size:22px;font-weight:850;color:var(--jn-text-strong)}.am-sub{font-size:12px;color:var(--jn-text-muted);margin-top:5px;max-width:780px}.am-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.am-stat,.am-panel{border:1px solid var(--jn-border);border-radius:12px;background:var(--jn-surface)}.am-stat{padding:14px 16px}.am-stat small{display:block;color:var(--jn-text-muted);font-size:10px}.am-stat strong{display:block;margin-top:5px;color:var(--jn-text-strong);font:800 23px ui-monospace,monospace}.am-panel{padding:15px}.am-panel h2{font-size:14px;font-weight:800;color:var(--jn-text-strong)}.am-panel p{font-size:11px;color:var(--jn-text-muted);margin-top:4px}.am-map{height:380px;margin-top:12px;border:1px solid var(--jn-border);border-radius:10px;z-index:0}.am-table-wrap{overflow-x:auto;margin-top:12px}.am-table{width:100%;border-collapse:separate;border-spacing:0;min-width:900px}.am-table th{text-align:left;padding:10px 12px;color:var(--jn-text-muted);font-size:10px;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid var(--jn-border)}.am-table td{padding:12px;border-bottom:1px solid var(--jn-border);vertical-align:middle;font-size:12px}.am-table tr:last-child td{border-bottom:0}.am-name{font-weight:800;color:var(--jn-text-strong)}.am-meta{font-size:10px;color:var(--jn-text-muted);margin-top:4px}.am-select{width:100%;min-width:290px;padding:9px 10px;border:1px solid var(--jn-border);border-radius:8px;background:var(--jn-panel);color:var(--jn-text);font-size:12px}.am-btn{padding:9px 13px;border-radius:8px;background:#164194;color:#fff;font-size:11px;font-weight:800;white-space:nowrap}.am-status{display:inline-flex;padding:5px 8px;border-radius:20px;font-size:10px;font-weight:800}.am-status.ok{background:rgba(22,163,74,.12);color:#16a34a}.am-status.pending{background:rgba(217,119,6,.12);color:#d97706}.am-note{padding:11px 13px;border-radius:9px;background:var(--jn-active);font-size:11px;color:var(--jn-text-muted)}@media(max-width:650px){.am-stats{grid-template-columns:1fr 1fr}.am-map{height:300px}.am-table td{padding:10px 8px}}
        </style>
        <header class="am-head">
            <div>
                <div class="text-[10px] font-bold tracking-[.16em]" style="color:var(--jn-text-muted)">GEOGRAPHIC DATA MANAGEMENT</div>
                <h1 class="am-title">Mapping Polygon ↔ Area / Sub-area Billing</h1>
                <p class="am-sub">Pilih kategori polygon dan target mapping: Area Billing atau Sub-area Billing. Untuk sub-area, area induk mengikuti master Billing secara otomatis.</p>
            </div>
        </header>
        <div class="am-stats">
            <div class="am-stat"><small>Total polygon</small><strong>{{ number_format($coordinates->count()) }}</strong></div>
            <div class="am-stat"><small>Sudah dipetakan</small><strong>{{ number_format($mappedCount) }}</strong></div>
            <div class="am-stat"><small>Belum dipetakan</small><strong>{{ number_format($unmappedCount) }}</strong></div>
        </div>
        @if(session('success'))<div class="am-note" style="border:1px solid rgba(22,163,74,.25);color:#16a34a">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="am-note" style="border:1px solid rgba(220,38,38,.25);color:#dc2626">{{ $errors->first() }}</div>@endif
        <section class="am-panel">
            <h2>Preview batas polygon</h2>
            <p>Hijau = sudah terhubung ke area atau sub-area Billing. Abu-abu = belum dipetakan. Klik polygon untuk melihat sub-area dan area induknya.</p>
            <div class="am-map" data-area-mapping-map></div>
            <script type="application/json" data-area-mapping-data>@json($mapData)</script>
        </section>
        <section class="am-panel">
            <h2>Daftar polygon dan relasi Billing</h2>
            <p>Pilih kategori polygon dan target mapping. Nama sub-area yang sama dibedakan berdasarkan area induk.</p>
            
            <div style="margin-top:12px"><button class="am-btn" type="button" data-auto-map>Petakan sub-area nama unik</button> <span class="am-meta" data-auto-map-status></span></div>
            <div class="am-table-wrap">
                <table class="am-table">
                    <thead><tr><th>Polygon KML</th><th>Kategori &amp; Mapping Billing</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    @forelse($coordinates as $polygon)
                        <tr data-polygon-name="{{ $polygon->cluster_name }}">
                            <td><div class="am-name">{{ $polygon->cluster_name }}</div><div class="am-meta">{{ count($polygon->coordinates) }} titik koordinat · {{ $polygon->source ?: 'Sumber tidak tersedia' }}</div></td>
                            <td>
                                <form id="area-map-{{ $polygon->id }}" method="POST" action="{{ route('area-mapping.update', $polygon->id) }}">
                                    @csrf
                                    @method('PUT')
                                    <label>Kategori polygon</label>
                                    <select class="am-select" name="polygon_type" required>
                                        @foreach(['kawasan' => 'Kawasan', 'cluster' => 'Cluster', 'taman' => 'Taman', 'perumahan' => 'Perumahan'] as $value => $label)
                                            <option value="{{ $value }}" @selected($polygon->polygon_type === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    <label>Target mapping</label>
                                    <select class="am-select" name="mapping_target" data-mapping-target>
                                        <option value="none" @selected($polygon->mapping_target === '')>Belum dipetakan</option>
                                        <option value="area" @selected($polygon->mapping_target === 'area')>Area Billing</option>
                                        <option value="sub_area" @selected($polygon->mapping_target === 'sub_area')>Sub-area Billing</option>
                                    </select>
                                    <div data-target="area" @if($polygon->mapping_target !== 'area') hidden @endif>
                                        <select class="am-select" name="billing_area_id" @disabled($polygon->mapping_target !== 'area')>
                                            <option value="">— Pilih area —</option>
                                            @foreach($areas as $area)
                                                <option value="{{ $area->id }}" @selected((string) $polygon->billing_area_id === (string) $area->id)>{{ $area->area_name }} · ID {{ $area->id }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div data-target="sub_area" @if($polygon->mapping_target !== 'sub_area') hidden @endif>
                                        <select class="am-select" name="billing_sub_area_id" @disabled($polygon->mapping_target !== 'sub_area')>
                                            <option value="">— Pilih sub-area —</option>
                                            @foreach($subAreas as $subArea)
                                                <option value="{{ $subArea->id }}" @selected((string) $polygon->billing_sub_area_id === (string) $subArea->id)>{{ $subArea->area_name ?: 'Tanpa area induk' }} · {{ $subArea->sub_area_name }} · ID {{ $subArea->id }} · {{ number_format((int) $subArea->total_homepass) }} HP</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </form>
                            </td>
                            <td>
                                @if($polygon->billing_sub_area_id || $polygon->billing_area_id)
                                    <span class="am-status ok">Terpetakan</span>
                                    <div class="am-meta">{{ $polygon->billing_area_name ?: '-' }}{{ $polygon->billing_sub_area_id ? ' · '.$polygon->billing_sub_area_name : '' }}</div>
                                @else
                                    <span class="am-status pending">Perlu mapping</span>
                                @endif
                            </td>
                            <td><button class="am-btn" type="submit" form="area-map-{{ $polygon->id }}">Simpan</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="4">Belum ada polygon. Jalankan seeder AreaCoordinatesSeeder terlebih dahulu.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <div class="am-note">Mapping area menyimpan ID area saja. Mapping sub-area menyimpan ID sub-area dan area induknya. Polygon KML merupakan estimasi, bukan batas administrasi resmi.</div>
    </div>
    @push('scripts')
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css">
        <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
        <script>
        document.addEventListener('DOMContentLoaded',()=>{
            document.querySelectorAll('[data-mapping-target]').forEach(select=>{
                const form=select.closest('form');
                const sync=()=>{
                    form.querySelectorAll('[data-target]').forEach(group=>{
                        const active=group.dataset.target===select.value;
                        group.hidden=!active;
                        group.querySelector('select').disabled=!active;
                        group.querySelector('select').required=active;
                    });
                };
                select.addEventListener('change',sync);
                sync();
            });
            const autoButton=document.querySelector('[data-auto-map]');
            autoButton?.addEventListener('click',async()=>{
                const normalize=value=>String(value??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toUpperCase().replace(/^CLUSTER[\s_-]*/,'').replace(/[^A-Z0-9]/g,'');
                let saved=0,skipped=0,failed=0;
                autoButton.disabled=true;
                for(const row of document.querySelectorAll('.am-table tbody tr[data-polygon-name]')){
                    const form=row.querySelector('form');
                    const target=form?.querySelector('[data-mapping-target]');
                    const sub=form?.querySelector('[name="billing_sub_area_id"]');
                    if(!target||target.value!=='none'||!sub){skipped++;continue;}
                    const name=normalize(row.dataset.polygonName);
                    const matches=[...sub.options].filter(o=>o.value&&normalize(o.dataset.subAreaName)===name);
                    if(!name||matches.length!==1){skipped++;continue;}
                    target.value='sub_area';
                    target.dispatchEvent(new Event('change'));
                    sub.value=matches[0].value;
                    try{
                        const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{'X-Requested-With':'XMLHttpRequest','Accept':'application/json'}});
                        if(!response.ok){failed++;continue;}
                        saved++;
                    }catch(error){failed++;}
                }
                const status=document.querySelector('[data-auto-map-status]');
                if(status)status.textContent='Tersimpan: '+saved+' · Dilewati: '+skipped+' · Gagal: '+failed;
                if(saved>0)window.location.reload();else autoButton.disabled=false;
            });
            const el=document.querySelector('[data-area-mapping-map]');if(!el||el.dataset.ready)return;el.dataset.ready='1';
            if(!window.L){el.textContent='Library peta gagal dimuat.';return;}
            const rows=JSON.parse(document.querySelector('[data-area-mapping-data]')?.textContent||'[]');
            const map=L.map(el,{scrollWheelZoom:false});
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap'}).addTo(map);
            const bounds=[];
            const esc=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
            rows.forEach(row=>{
                const pts=(row.coordinates||[]).map(p=>[Number(p[1]),Number(p[0])]).filter(p=>Number.isFinite(p[0])&&Number.isFinite(p[1]));
                if(pts.length<3)return;pts.forEach(p=>bounds.push(p));
                const color=row.mapped?'#16a34a':'#89919d';
                L.polygon(pts,{color,weight:2,fillColor:color,fillOpacity:.18}).addTo(map)
                    .bindPopup('<b>'+esc(row.name)+'</b><br>Sub-area: '+esc(row.subArea||'Belum dipetakan')+'<br>Area: '+esc(row.area||'-'));
            });
            if(bounds.length)map.fitBounds(bounds,{padding:[20,20]});else map.setView([-6.2,106.7],10);
            setTimeout(()=>map.invalidateSize(),100);
        });
        </script>
    @endpush
</x-layouts.dashboard>
