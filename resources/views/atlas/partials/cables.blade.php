<section class="rounded-xl border border-[var(--jn-border)] p-4 space-y-3" id="atlas-cable-panel">
    <div class="flex items-center justify-between gap-2">
        <div><h3 class="font-bold">Cable Connectivity</h3><p class="text-xs">Hubungkan RK, handhole, DP dan subduct secara eksplisit.</p></div>
        <button type="button" data-cable-toggle class="rounded-lg bg-blue-700 px-3 py-2 text-white">+ Kabel</button>
    </div>
    <form data-cable-form hidden class="space-y-3">
        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
            <label>Nama kabel<input name="name" required maxlength="160" class="w-full rounded border p-2"></label>
            <label>Jenis<select name="type" class="w-full rounded border p-2"><option value="backbone">Backbone</option><option value="feeder">Feeder</option><option value="distribution">Distribusi</option><option value="subduct_access">Subduct Access</option></select></label>
            <label>Core<input name="cores" type="number" min="1" max="10000" class="w-full rounded border p-2"></label>
            <label>Asal<select name="source" required class="w-full rounded border p-2"></select></label>
            <label>Tujuan<select name="destination" required class="w-full rounded border p-2"></select></label>
            <label>Status<select name="status" class="w-full rounded border p-2"><option value="active">Active</option><option value="planned">Planned</option><option value="damaged">Damaged</option><option value="retired">Retired</option></select></label>
        </div>
        <label>Titik jalur tambahan (opsional, latitude, longitude per baris)
            <textarea name="waypoints" rows="3" class="w-full rounded border p-2" placeholder="-6.15, 106.60"></textarea>
        </label>
        <label>Catatan<input name="description" maxlength="1000" class="w-full rounded border p-2"></label>
        <button class="rounded-lg bg-blue-700 px-4 py-2 text-white" type="submit">Simpan kabel</button>
    </form>
    <p data-cable-status role="status" class="text-xs"></p>
    <div data-cable-list class="space-y-2"></div>
</section>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const panel = document.getElementById('atlas-cable-panel');
    const form = panel.querySelector('[data-cable-form]');
    const status = panel.querySelector('[data-cable-status]');
    const list = panel.querySelector('[data-cable-list]');
    const api = @json(route('api.v1.atlas.cables.index'));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const pairs = {backbone:[['rk'],['rk']],feeder:[['rk'],['handhole','dp']],distribution:[['rk','handhole'],['dp','closure']],subduct_access:[['subduct'],['dp']]};
    let nodes = [], cables = [], map = null;
    const colors = {backbone:'#f59e0b',feeder:'#ef4444',distribution:'#3b82f6',subduct_access:'#a855f7'};
    const key = n => n.type+':'+n.id;
    const node = value => nodes.find(n=>key(n)===value);
    const fill = () => {
        const pair = pairs[form.elements.type.value];
        ['source','destination'].forEach((side,i)=>{
            const select=form.elements[side]; select.replaceChildren(new Option('Pilih '+side,''));
            nodes.filter(n=>pair[i].includes(n.type)).forEach(n=>select.add(new Option(n.name+' (#'+n.id+')',key(n))));
        });
    };
    const geo = () => ({type:'FeatureCollection',features:cables.filter(c=>c.geometry).map(c=>({type:'Feature',geometry:c.geometry,properties:{id:c.id,name:c.name,type:c.type}}))});
    const renderMap = () => {
        if (!map || !map.isStyleLoaded()) return;
        if (!map.getSource('atlas-cables')) {
            map.addSource('atlas-cables',{type:'geojson',data:geo()});
            map.addLayer({id:'atlas-cables-line',type:'line',source:'atlas-cables',paint:{'line-width':4,'line-opacity':0.85,'line-color':['match',['get','type'],'backbone',colors.backbone,'feeder',colors.feeder,'distribution',colors.distribution,'subduct_access',colors.subduct_access,'#64748b']}});
            map.on('click','atlas-cables-line',e=>{
                const c=cables.find(x=>String(x.id)===String(e.features?.[0]?.properties?.id));
                if(c){status.textContent=c.name+' · '+(c.source?.name||'Missing')+' → '+(c.destination?.name||'Missing');panel.scrollIntoView({block:'nearest'});}
            });
        } else map.getSource('atlas-cables').setData(geo());
    };
    document.addEventListener('atlas:cable-map',e=>{map=e.detail;renderMap();map.on('style.load',renderMap);});
    const render = () => {
        list.replaceChildren();
        cables.forEach(c=>{
            const row=document.createElement('div');row.className='flex items-center justify-between gap-2 rounded border p-2 text-sm';
            const label=document.createElement('span');label.textContent=c.name+' · '+c.type+' · '+(c.source?.name||'Missing')+' → '+(c.destination?.name||'Missing')+' · '+(c.cores||'-')+' core · '+c.status;
            const del=document.createElement('button');del.type='button';del.textContent='Hapus';del.className='text-red-500';
            del.onclick=async()=>{if(!confirm('Hapus kabel '+c.name+'?'))return;try{await request(api+'/'+c.id,{method:'DELETE'});await load();}catch(e){status.textContent=e.message;}};
            row.append(label,del);list.append(row);
        });
        renderMap();
    };
    async function request(url,options={}){
        const res=await fetch(url,{...options,credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf}});
        const data=await res.json();if(!res.ok)throw new Error(Object.values(data.errors||{}).flat().join(' ')||data.message||'Gagal');return data;
    }
    async function load(){const data=await request(api);nodes=data.nodes||[];cables=data.data||[];fill();render();}
    panel.querySelector('[data-cable-toggle]').onclick=()=>{form.hidden=!form.hidden;};
    form.elements.type.onchange=fill;
    form.onsubmit=async e=>{
        e.preventDefault();
        try{
            const a=node(form.elements.source.value),b=node(form.elements.destination.value);
            if(!a?.coordinates||!b?.coordinates)throw new Error('Koordinat endpoint belum tersedia.');
            const points=form.elements.waypoints.value.trim().split(/\n/).filter(x=>x.trim()).map(line=>{
                const p=line.trim().split(',').map(x=>Number(x.trim()));
                if(p.length!==2||!Number.isFinite(p[0])||!Number.isFinite(p[1])||Math.abs(p[0])>90||Math.abs(p[1])>180)throw new Error('Waypoint harus latitude, longitude.');
                return [p[1],p[0]];
            });
            const f=new FormData(form);
            await request(api,{method:'POST',body:JSON.stringify({name:f.get('name'),type:f.get('type'),source_type:a.type,source_id:a.id,destination_type:b.type,destination_id:b.id,cores:f.get('cores')?Number(f.get('cores')):null,status:f.get('status'),description:f.get('description'),geometry:{type:'LineString',coordinates:[a.coordinates,...points,b.coordinates]}})});
            form.reset();await load();status.textContent='Kabel berhasil disimpan.';
        }catch(e){status.textContent=e.message;}
    };
    load().catch(e=>{status.textContent='Gagal memuat kabel: '+e.message;});
});
</script>
@endpush
