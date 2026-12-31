<section id="atlas-dp-connections" class="rounded-xl border border-[var(--jn-border)] p-4 space-y-3">
 <div class="flex items-center justify-between gap-2"><div><h3 class="font-bold">DP Connectivity</h3><p class="text-xs">Kabel dan core yang terhubung ke DP.</p></div><button type="button" data-toggle class="rounded-lg bg-blue-700 px-3 py-2 text-white">+ Koneksi</button></div>
 <form hidden class="space-y-3">
 <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
 <label>DP<select name="dp" required class="w-full rounded border p-2"></select></label>
 <label>Arah<select name="direction" class="w-full rounded border p-2"><option value="incoming">Masuk</option><option value="outgoing">Keluar</option></select></label>
 <label>Kabel<select name="cable" required class="w-full rounded border p-2"></select></label>
 <label>Nomor core (opsional)<input name="core" type="number" min="1" max="10000" placeholder="Kosongkan jika belum diketahui" class="w-full rounded border p-2"></label>
 <label>Splitter (opsional)<input name="splitter" maxlength="30" placeholder="1:8" class="w-full rounded border p-2"></label>
 <label>Port (opsional)<input name="port" type="number" min="1" max="10000" class="w-full rounded border p-2"></label>
 </div><label>Catatan<input name="notes" maxlength="1000" class="w-full rounded border p-2"></label>
 <button type="submit" class="rounded-lg bg-blue-700 px-3 py-2 text-white">Simpan koneksi</button></form>
 <p data-status role="status" class="text-xs"></p><div data-list class="space-y-2"></div>
</section>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const panel=document.getElementById('atlas-dp-connections'), f=panel.querySelector('form'), status=panel.querySelector('[data-status]'), list=panel.querySelector('[data-list]');
 const api=@json(route('api.v1.atlas.dp-connections.index')), cableApi=@json(route('api.v1.atlas.cables.index'));
 const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';
 let nodes=[],cables=[],connections=[];
 async function req(url,options={}) {
  const r=await fetch(url,{...options,credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf}});
  const d=await r.json(); if(!r.ok) throw new Error(Object.values(d.errors||{}).flat().join(' ')||d.message||'Gagal'); return d;
 }
 function fill(){
  const side=f.elements.direction.value==='incoming'?'destination':'source', dp=Number(f.elements.dp.value), s=f.elements.cable;
  s.replaceChildren(new Option('Pilih kabel',''));
  cables.filter(c=>c[side+'_type']==='dp'&&Number(c[side+'_id'])===dp).forEach(c=>s.add(new Option(c.name+' · '+(c.cores||'?')+' core',c.id)));
 }
 function render(){
  list.replaceChildren();
  connections.forEach(c=>{
   const dp=nodes.find(n=>n.type==='dp'&&Number(n.id)===Number(c.dp_feature_id)), cable=cables.find(x=>Number(x.id)===Number(c.cable_id));
   const row=document.createElement('div');row.className='flex items-center justify-between gap-2 rounded border p-2 text-sm';
   const label=document.createElement('span');label.textContent=(dp?.name||'DP #'+c.dp_feature_id)+' · '+(c.direction==='incoming'?'Masuk':'Keluar')+' · '+(cable?.name||'Kabel #'+c.cable_id)+(c.core_number?' · Core '+c.core_number:' · Core belum ditentukan')+(c.splitter?' · Splitter '+c.splitter:'')+(c.port_number?' · Port '+c.port_number:'')+(c.notes?' · '+c.notes:'');
   const del=document.createElement('button');del.type='button';del.className='text-red-500';del.textContent='Hapus';
   del.onclick=async()=>{if(!confirm('Hapus koneksi ini?'))return;try{await req(api+'/'+c.id,{method:'DELETE'});await load();}catch(e){status.textContent=e.message;}};
   row.append(label,del);list.append(row);
  });
 }
 async function load(){
  const [a,b]=await Promise.all([req(cableApi),req(api)]);nodes=a.nodes||[];cables=a.data||[];connections=b.data||[];
  const selected=f.elements.dp.value;f.elements.dp.replaceChildren(new Option('Pilih DP',''));
  nodes.filter(n=>n.type==='dp').forEach(n=>f.elements.dp.add(new Option(n.name+' (#'+n.id+')',n.id)));
  f.elements.dp.value=selected;fill();render();
 }
 f.elements.dp.onchange=fill;f.elements.direction.onchange=fill;
 panel.querySelector('[data-toggle]').onclick=()=>{f.hidden=!f.hidden;};
 f.onsubmit=async e=>{e.preventDefault();const d=new FormData(f);
  try{await req(api,{method:'POST',body:JSON.stringify({dp_feature_id:Number(d.get('dp')),cable_id:Number(d.get('cable')),direction:d.get('direction'),core_number:d.get('core')?Number(d.get('core')):null,splitter:d.get('splitter')||null,port_number:d.get('port')?Number(d.get('port')):null,notes:d.get('notes')||null})});f.reset();await load();status.textContent='Koneksi tersimpan.';}catch(e){status.textContent=e.message;}
 };
 load().catch(e=>status.textContent='Gagal memuat koneksi DP: '+e.message);
});
</script>
@endpush
