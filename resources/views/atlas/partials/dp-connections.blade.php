<section id="atlas-dp-connections" class="rounded-xl border border-[var(--jn-border)] p-4 space-y-3">
 <div class="flex items-center justify-between gap-2"><div><h3 class="font-bold">DP Connectivity</h3><p class="text-xs">Pilih beberapa DP, lalu tentukan kabel untuk masing-masing DP.</p></div><button type="button" data-toggle class="rounded-lg bg-blue-700 px-3 py-2 text-white">+ Koneksi</button></div>
 <div data-editor hidden class="space-y-4">
  <div class="space-y-2">
   <label class="block text-sm font-semibold">Pilih DP (bisa lebih dari satu)</label>
   <input type="search" data-search placeholder="Cari nama DP..." class="w-full rounded border p-2">
   <div data-dp-options class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3 max-h-52 overflow-y-auto rounded-lg border p-2"></div>
   <div class="flex flex-wrap gap-2">
    <button type="button" data-map-pick class="rounded-lg border border-blue-500 px-3 py-2 text-sm">Pilih DP dari peta</button>
    <button type="button" data-map-pick-done hidden class="rounded-lg bg-blue-700 px-3 py-2 text-sm text-white">Selesai pilih di peta</button>
   </div>
   <p data-map-pick-hint hidden class="text-xs text-blue-400">Mode pilih peta aktif. Klik titik DP/ODP/Closure DP di peta untuk menambahkan beberapa DP.</p>
   <p class="text-xs text-[var(--jn-muted)]" data-selected-count>0 DP dipilih</p>
  </div>
  <div data-dp-configs class="space-y-3"></div>
  <div class="flex flex-wrap items-center justify-between gap-2">
   <p class="text-xs text-[var(--jn-muted)]">Core, splitter, dan port boleh dikosongkan jika belum diketahui.</p>
   <button type="button" data-save class="rounded-lg bg-blue-700 px-4 py-2 text-white">Simpan semua koneksi</button>
  </div>
 </div>
 <p data-status role="status" class="text-xs"></p><div data-list class="space-y-2"></div>
</section>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const panel=document.getElementById('atlas-dp-connections');
 if(!panel || panel.dataset.initialized) return;
 panel.dataset.initialized='1';
 const editor=panel.querySelector('[data-editor]'), status=panel.querySelector('[data-status]'), list=panel.querySelector('[data-list]');
 const options=panel.querySelector('[data-dp-options]'), configs=panel.querySelector('[data-dp-configs]'), search=panel.querySelector('[data-search]');
 const count=panel.querySelector('[data-selected-count]'), save=panel.querySelector('[data-save]');
 const mapPick=panel.querySelector('[data-map-pick]'),mapPickDone=panel.querySelector('[data-map-pick-done]'),mapPickHint=panel.querySelector('[data-map-pick-hint]');
 let mapPicking=false;
 const api=@json(route('api.v1.atlas.dp-connections.index')), cableApi=@json(route('api.v1.atlas.cables.index'));
 const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';
 let nodes=[],cables=[],connections=[],selected=new Set();
 async function req(url,options={}){
  const r=await fetch(url,{...options,credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':csrf}});
  const d=await r.json();if(!r.ok)throw new Error(Object.values(d.errors||{}).flat().join(' ')||d.message||'Gagal');return d;
 }
 const dpNodes=()=>nodes.filter(n=>n.type==='dp');
 function renderOptions(){
  const q=search.value.trim().toLowerCase();options.replaceChildren();
  dpNodes().filter(n=>(n.name+' '+n.id).toLowerCase().includes(q)).forEach(n=>{
   const label=document.createElement('label');label.className='flex items-center gap-2 rounded-lg border p-2 text-sm cursor-pointer';
   const cb=document.createElement('input');cb.type='checkbox';cb.value=n.id;cb.checked=selected.has(Number(n.id));cb.onchange=()=>{const id=Number(n.id);if(cb.checked)selected.add(id);else selected.delete(id);renderConfigs();renderOptions();};
   const title=document.createElement('span');title.textContent=n.name+' (#'+n.id+')';label.append(cb,title);options.append(label);
  });
  count.textContent=selected.size+' DP dipilih';
 }
 function cableChoices(dpId,direction,connectionType){
  if(connectionType==='midspan')return cables.filter(c=>c.geometry?.type==='LineString');
  const side=direction==='incoming'?'destination':'source';
  return cables.filter(c=>c[side+'_type']==='dp'&&Number(c[side+'_id'])===dpId);
 }
 function renderConfigs(){
  configs.replaceChildren();
  [...selected].forEach(id=>{
   const dp=dpNodes().find(n=>Number(n.id)===id);if(!dp)return;
   const card=document.createElement('div');card.className='rounded-xl border p-3 space-y-3';card.dataset.dpId=id;
   const head=document.createElement('div');head.className='flex items-center justify-between gap-2';
   const name=document.createElement('strong');name.className='text-sm';name.textContent=dp.name+' (#'+id+')';
   const remove=document.createElement('button');remove.type='button';remove.className='text-xs text-red-500';remove.textContent='Lepas';remove.onclick=()=>{selected.delete(id);renderOptions();renderConfigs();};
   head.append(name,remove);
   const grid=document.createElement('div');grid.className='grid grid-cols-1 gap-3 md:grid-cols-3';
   const connectionType=makeSelect('Jenis sambungan',[['endpoint','Ujung kabel'],['midspan','Tap / tengah jalur']],'endpoint');
   const direction=makeSelect('Arah',[['incoming','Masuk'],['outgoing','Keluar']],'incoming');
   const cable=makeSelect('Kabel',[],'');
   const tapButton=document.createElement('button');tapButton.type='button';tapButton.className='rounded-lg border border-amber-500 px-3 py-2 text-xs';tapButton.textContent='Pilih kabel & titik tap di peta';tapButton.hidden=true;
   const tapInfo=document.createElement('p');tapInfo.className='text-xs text-amber-500';tapInfo.textContent='Belum memilih titik tap.';
   const core=makeInput('Nomor core (opsional)','number','1','10000','Kosongkan jika belum diketahui');
   const splitter=makeInput('Splitter (opsional)','text','','','Contoh 1:8');
   const port=makeInput('Port (opsional)','number','1','10000','');
   function refreshCables(){
    const old=cable.select.value;const choices=cableChoices(id,direction.select.value,connectionType.select.value);
    cable.select.replaceChildren(new Option(choices.length?'Pilih kabel':'Tidak ada kabel yang cocok',''));
    choices.forEach(c=>cable.select.add(new Option(c.name+' · '+(c.cores||'?')+' core',c.id)));
    if(choices.some(c=>String(c.id)===old))cable.select.value=old;
   }
   direction.select.onchange=refreshCables;connectionType.select.onchange=()=>{tapButton.hidden=connectionType.select.value!=='midspan';card.dataset.tapCoordinates='';tapInfo.textContent='Belum memilih titik tap.';refreshCables();};refreshCables();
   tapButton.onclick=()=>{if(connectionType.select.value!=='midspan')return;status.textContent='Klik garis kabel utama di peta untuk menentukan titik tap DP ini.';document.dispatchEvent(new CustomEvent('atlas:dp-cable-pick-mode',{detail:{enabled:true,dpId:id}}));};
   [connectionType.wrap,direction.wrap,cable.wrap,core.wrap,splitter.wrap,port.wrap].forEach(el=>grid.append(el));
   card.append(head,grid,tapButton,tapInfo);configs.append(card);
  });
 }
 function makeSelect(label,items,value){
  const wrap=document.createElement('label');wrap.className='block text-sm';wrap.append(document.createTextNode(label));
  const select=document.createElement('select');select.className='mt-1 w-full rounded border p-2';select.add(new Option('Pilih '+label.toLowerCase(),''));
  items.forEach(([v,t])=>select.add(new Option(t,v)));select.value=value;wrap.append(select);return {wrap,select};
 }
 function makeInput(label,type,min,max,placeholder){
  const wrap=document.createElement('label');wrap.className='block text-sm';wrap.append(document.createTextNode(label));
  const input=document.createElement('input');input.type=type;input.className='mt-1 w-full rounded border p-2';if(min)input.min=min;if(max)input.max=max;if(placeholder)input.placeholder=placeholder;if(type==='text')input.maxLength=30;wrap.append(input);return {wrap,input};
 }
 function render(){
  list.replaceChildren();
  connections.forEach(c=>{
   const dp=dpNodes().find(n=>Number(n.id)===Number(c.dp_feature_id)),cable=cables.find(x=>Number(x.id)===Number(c.cable_id));
   const row=document.createElement('div');row.className='flex items-center justify-between gap-2 rounded border p-2 text-sm';
   const label=document.createElement('span');label.textContent=(dp?.name||'DP #'+c.dp_feature_id)+' · '+(c.direction==='incoming'?'Masuk':'Keluar')+' · '+(cable?.name||'Kabel #'+c.cable_id)+(c.core_number?' · Core '+c.core_number:' · Core belum ditentukan')+(c.splitter?' · Splitter '+c.splitter:'')+(c.port_number?' · Port '+c.port_number:'')+(c.notes?' · '+c.notes:'');
   const del=document.createElement('button');del.type='button';del.className='text-red-500';del.textContent='Hapus';
   del.onclick=async()=>{if(!confirm('Hapus koneksi ini?'))return;try{await req(api+'/'+c.id,{method:'DELETE'});await load();}catch(e){status.textContent=e.message;}};
   row.append(label,del);list.append(row);
  });
 }
 async function load(){
  const [a,b]=await Promise.all([req(cableApi),req(api)]);nodes=a.nodes||[];cables=a.data||[];connections=b.data||[];
  selected=new Set([...selected].filter(id=>dpNodes().some(n=>Number(n.id)===id)));
  renderOptions();renderConfigs();render();
 }
 panel.querySelector('[data-toggle]').onclick=()=>{editor.hidden=!editor.hidden;};
 function setMapPicking(enabled){
  mapPicking=enabled;
  mapPickDone.hidden=!enabled;mapPickHint.hidden=!enabled;
  mapPick.textContent=enabled?'Pilih DP di peta aktif':'Pilih DP dari peta';
  mapPick.classList.toggle('bg-blue-700',enabled);mapPick.classList.toggle('text-white',enabled);
  document.dispatchEvent(new CustomEvent('atlas:dp-pick-mode',{detail:{enabled}}));
 }
 mapPick.onclick=()=>setMapPicking(!mapPicking);
 mapPickDone.onclick=()=>setMapPicking(false);
 document.addEventListener('atlas:dp-cable-picked',event=>{
  const card=configs.querySelector('[data-dp-id="'+Number(event.detail?.dpId)+'"]');if(!card)return;
  const cableSelect=card.querySelectorAll('select')[2];if(cableSelect)cableSelect.value=String(event.detail.cableId);
  card.dataset.tapCoordinates=JSON.stringify(event.detail.coordinates||[]);
  const info=card.querySelector('p');if(info)info.textContent='Tap dipilih · '+Number(event.detail.coordinates?.[1]).toFixed(6)+', '+Number(event.detail.coordinates?.[0]).toFixed(6);
  status.textContent='Lokasi tap tersimpan untuk DP ini.';
 });
 document.addEventListener('atlas:cable-map',async event=>{
  const map=event.detail;if(!map)return;
  try{
   const result=await req(cableApi);
   const features=(result.data||[]).filter(c=>c.geometry?.type==='LineString').map(c=>({type:'Feature',geometry:c.geometry,properties:{id:Number(c.id),name:c.name||('Kabel #'+c.id)}}));
   if(!map.getSource('atlas-dp-cable-pick'))map.addSource('atlas-dp-cable-pick',{type:'geojson',data:{type:'FeatureCollection',features}});
   if(!map.getLayer('atlas-dp-cable-pick-lines'))map.addLayer({id:'atlas-dp-cable-pick-lines',type:'line',source:'atlas-dp-cable-pick',layout:{'visibility':'none','line-cap':'round','line-join':'round'},paint:{'line-color':'#f59e0b','line-width':7,'line-opacity':0.9}});
   let activeDpId=null;
   document.addEventListener('atlas:dp-cable-pick-mode',e=>{
    activeDpId=e.detail?.enabled?Number(e.detail.dpId):null;
    if(map.getLayer('atlas-dp-cable-pick-lines'))map.setLayoutProperty('atlas-dp-cable-pick-lines','visibility',activeDpId?'visible':'none');
    map.getCanvas().style.cursor=activeDpId?'crosshair':'';
   });
   map.on('click','atlas-dp-cable-pick-lines',e=>{
    if(!activeDpId)return;const feature=e.features?.[0];if(!feature)return;
    document.dispatchEvent(new CustomEvent('atlas:dp-cable-picked',{detail:{dpId:activeDpId,cableId:Number(feature.properties.id),coordinates:[Number(e.lngLat.lng),Number(e.lngLat.lat)]}}));
    activeDpId=null;map.setLayoutProperty('atlas-dp-cable-pick-lines','visibility','none');map.getCanvas().style.cursor='';
   });
  }catch(e){console.warn('Atlas DP midspan map picker failed',e);}
 });

 document.addEventListener('atlas:dp-picked',event=>{
  const id=Number(event.detail?.id);if(!id)return;
  selected.add(id);renderOptions();renderConfigs();
  status.textContent=(event.detail?.name||'DP #'+id)+' ditambahkan dari peta.';
 });
 document.addEventListener('keydown',event=>{if(event.key==='Escape'&&mapPicking)setMapPicking(false);});

 search.oninput=renderOptions;
 save.onclick=async()=>{
  const cards=[...configs.querySelectorAll('[data-dp-id]')];
  if(!cards.length){status.textContent='Pilih minimal satu DP.';return;}
  const payload=[];
  for(const card of cards){
   const id=Number(card.dataset.dpId),selects=card.querySelectorAll('select');
   const connectionType=selects[0]?.value||'endpoint',direction=selects[1]?.value||'incoming',cableId=Number(selects[2]?.value);
   const inputs=card.querySelectorAll('input');
   if(!cableId){status.textContent='Pilih kabel untuk '+(dpNodes().find(n=>Number(n.id)===id)?.name||'DP #'+id)+'.';return;}
   const tapCoordinates=card.dataset.tapCoordinates?JSON.parse(card.dataset.tapCoordinates):null;
   if(connectionType==='midspan'&&(!tapCoordinates||tapCoordinates.length!==2)){status.textContent='Pilih titik tap pada garis kabel untuk DP ini.';return;}
   payload.push({dp_feature_id:id,cable_id:cableId,connection_type:connectionType,tap_coordinates:tapCoordinates,direction,core_number:inputs[0]?.value?Number(inputs[0].value):null,splitter:inputs[1]?.value||null,port_number:inputs[2]?.value?Number(inputs[2].value):null,notes:null});
  }
  save.disabled=true;save.textContent='Menyimpan...';let done=0,errors=[];
  try{
   for(const item of payload){try{await req(api,{method:'POST',body:JSON.stringify(item)});done++;}catch(e){errors.push('DP #'+item.dp_feature_id+': '+e.message);}}
   await load();
   status.textContent=done+' dari '+payload.length+' koneksi tersimpan.'+(errors.length?' '+errors.join(' | '):'');
   if(!errors.length){selected.clear();renderOptions();renderConfigs();}
  }catch(e){status.textContent=e.message;}
  finally{save.disabled=false;save.textContent='Simpan semua koneksi';}
 };
 load().catch(e=>status.textContent='Gagal memuat koneksi DP: '+e.message);
});
</script>
@endpush
