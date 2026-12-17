@php
    // Rebuild the flattened port list locally. The previous constellation partial
    // defined this variable, but the geographic explorer no longer includes it.
    $topologyPorts = collect($activeSlots ?? [])
        ->flatMap(fn ($slotScan) => collect($slotScan['ports'] ?? [])->map(fn ($port) => [
            ...$port,
            'slot' => $slotScan['slot'] ?? null,
        ]))
        ->values();
@endphp

@php
    $zodiacAreaHierarchy = $topologyPorts
        ->filter(fn ($port) => filled($port['coverage']['areas'] ?? null))
        ->groupBy(fn ($port) => trim((string) $port['coverage']['areas']))
        ->map(function ($areaPorts, $areaName) {
            return [
                'name' => $areaName,
                'ports' => $areaPorts->values(),
                'kelurahans' => $areaPorts
                    ->groupBy(fn ($port) => trim((string) ($port['coverage']['kelurahans'] ?? 'Tanpa Kelurahan')))
                    ->map(function ($kelurahanPorts, $kelurahanName) {
                        return [
                            'name' => $kelurahanName,
                            'ports' => $kelurahanPorts->values(),
                            'subAreas' => $kelurahanPorts
                                ->groupBy(fn ($port) => trim((string) ($port['coverage']['subAreas'] ?? 'Tanpa Sub-area')))
                                ->map(fn ($subAreaPorts, $subAreaName) => [
                                    'name' => $subAreaName,
                                    'ports' => $subAreaPorts->values(),
                                ])->values(),
                        ];
                    })->values(),
            ];
        })->values();
@endphp
<section class="jn-zodiac-explorer" data-zodiac-explorer>
    <header class="jn-zodiac-explorer-head">
        <div>
            <div class="jn-constellation-kicker">GEOGRAPHIC NETWORK INTELLIGENCE · {{ $selectedOlt?->name ?? $monitorScan['olt'] }}</div>
            <h3 class="jn-zodiac-explorer-title">Topology Zodiac <span>· Peta Cakupan Wilayah</span></h3>
            <p class="jn-zodiac-explorer-subtitle">Jelajahi jaringan berdasarkan area, kelurahan, dan sub-area.</p>
        </div>
        <div class="jn-zodiac-head-actions">
            <div class="jn-zodiac-explorer-total"><strong>{{ $zodiacAreaHierarchy->count() }}</strong><span>AREA</span></div>
            <button type="button" class="jn-zodiac-fullscreen" data-zodiac-fullscreen>⛶ <span>Fullscreen</span></button>
        </div>
    </header>
    <nav class="jn-zodiac-breadcrumb" data-zodiac-breadcrumb aria-label="Navigasi wilayah"></nav>
    <div class="jn-zodiac-stage" data-zodiac-stage aria-live="polite"></div>
    <script type="application/json" data-zodiac-data>@json($zodiacAreaHierarchy)</script>
</section>
<style>
.jn-zodiac-explorer{position:relative;margin:18px 0 22px;padding:20px;border:1px solid var(--jn-border);border-radius:15px;overflow:hidden;background:radial-gradient(ellipse at 50% 0%,rgba(22,65,148,.14),transparent 58%),var(--jn-panel)}
.jn-zodiac-explorer-head{display:flex;justify-content:space-between;align-items:flex-start;gap:16px;margin-bottom:18px}
.jn-zodiac-explorer-title{margin-top:5px;font-size:18px;font-weight:800;color:var(--jn-text-strong)}.jn-zodiac-explorer-title span{font-size:12px;font-weight:500;color:var(--jn-text-muted)}.jn-zodiac-explorer-subtitle{margin-top:5px;font-size:11px;color:var(--jn-text-muted)}
.jn-zodiac-head-actions{display:flex;align-items:center;gap:14px}.jn-zodiac-explorer-total{display:flex;flex-direction:column;align-items:flex-end}.jn-zodiac-explorer-total strong{font:800 24px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-zodiac-explorer-total span{font-size:9px;letter-spacing:.13em;color:var(--jn-text-muted)}
.jn-zodiac-fullscreen{border:1px solid var(--jn-border);border-radius:8px;padding:8px 11px;background:var(--jn-surface);color:var(--jn-text);font-size:10px;font-weight:700}.jn-zodiac-fullscreen:hover{border-color:var(--jn-accent);color:var(--jn-accent)}
.jn-zodiac-explorer:fullscreen{width:100vw;height:100vh;margin:0;padding:24px;overflow:auto;border:0;border-radius:0;background:var(--jn-bg)}.jn-zodiac-explorer:fullscreen .jn-zodiac-stage{min-height:calc(100vh - 170px)}
.jn-zodiac-breadcrumb{display:flex;align-items:center;flex-wrap:wrap;gap:7px;min-height:34px;margin-bottom:14px}.jn-zodiac-crumb{border:0;background:transparent;padding:5px 8px;border-radius:6px;color:var(--jn-text-muted);font-size:10px;font-weight:700;cursor:pointer}.jn-zodiac-crumb:hover,.jn-zodiac-crumb[aria-current=page]{background:var(--jn-active);color:var(--jn-text-strong)}.jn-zodiac-crumb-sep{font-size:10px;color:var(--jn-text-muted)}
.jn-zodiac-stage{min-height:230px;transform-origin:center center}.jn-zodiac-stage.is-entering{animation:jnZodiacZoomIn .48s cubic-bezier(.2,.8,.2,1) both}.jn-zodiac-stage.is-leaving{animation:jnZodiacZoomOut .22s ease both}
@keyframes jnZodiacZoomIn{from{opacity:0;transform:scale(.78);filter:blur(5px)}to{opacity:1;transform:scale(1);filter:blur(0)}}@keyframes jnZodiacZoomOut{to{opacity:0;transform:scale(1.08);filter:blur(3px)}}
.jn-zodiac-node-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:13px}.jn-zodiac-node{position:relative;min-height:142px;text-align:left;padding:16px;border:1px solid var(--jn-border);border-radius:12px;background:linear-gradient(145deg,rgba(22,65,148,.09),transparent 70%),var(--jn-surface);color:var(--jn-text);cursor:pointer;overflow:hidden;transition:transform .2s,border-color .2s,box-shadow .2s}.jn-zodiac-node:hover{transform:translateY(-3px);border-color:var(--jn-accent);box-shadow:0 12px 28px rgba(22,65,148,.13)}.jn-zodiac-node:focus-visible{outline:2px solid var(--jn-accent);outline-offset:3px}.jn-zodiac-node::after{content:"";position:absolute;width:110px;height:110px;right:-38px;bottom:-48px;border:1px solid rgba(59,130,246,.2);border-radius:50%;box-shadow:0 0 0 12px rgba(59,130,246,.035),0 0 0 25px rgba(59,130,246,.025)}
.jn-zodiac-node-kicker{font-size:9px;letter-spacing:.12em;font-weight:800;color:var(--jn-accent)}.jn-zodiac-node-name{display:block;margin-top:9px;font-size:14px;font-weight:800;line-height:1.35;color:var(--jn-text-strong);overflow-wrap:anywhere}.jn-zodiac-node-meta{display:flex;gap:12px;flex-wrap:wrap;margin-top:12px;font-size:10px;color:var(--jn-text-muted)}.jn-zodiac-node-meta strong{color:var(--jn-text-strong);font-weight:800}.jn-zodiac-node-action{display:block;margin-top:12px;font-size:10px;font-weight:700;color:var(--jn-accent)}
.jn-zodiac-detail{padding:17px;border:1px solid var(--jn-border);border-radius:12px;background:var(--jn-surface)}.jn-zodiac-detail-title{font-size:15px;font-weight:800;color:var(--jn-text-strong)}.jn-zodiac-detail-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(125px,1fr));gap:10px;margin-top:15px}.jn-zodiac-detail-stat{padding:12px;border:1px solid var(--jn-border);border-radius:9px;background:var(--jn-panel)}.jn-zodiac-detail-stat strong{display:block;font:800 20px ui-monospace,monospace;color:var(--jn-text-strong)}.jn-zodiac-detail-stat span{display:block;margin-top:4px;font-size:9px;color:var(--jn-text-muted)}.jn-zodiac-empty{padding:32px 14px;text-align:center;border:1px dashed var(--jn-border);border-radius:10px;color:var(--jn-text-muted);font-size:11px}
@media(max-width:700px){.jn-zodiac-explorer{padding:13px}.jn-zodiac-node-grid{grid-template-columns:1fr}.jn-zodiac-explorer-title span{display:block;margin-top:3px}.jn-zodiac-head-actions{gap:8px}}@media(prefers-reduced-motion:reduce){.jn-zodiac-stage.is-entering,.jn-zodiac-stage.is-leaving{animation:none}.jn-zodiac-node{transition:none}}
</style>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-zodiac-explorer]').forEach(root => {
        if (root.dataset.initialized) return;
        root.dataset.initialized = '1';
        const stage = root.querySelector('[data-zodiac-stage]');
        const breadcrumb = root.querySelector('[data-zodiac-breadcrumb]');
        const data = JSON.parse(root.querySelector('[data-zodiac-data]').textContent || '[]');
        const path = [];
        const number = value => new Intl.NumberFormat('id-ID').format(value || 0);
        const portsOf = node => node?.ports || [];
        const statsOf = ports => ports.reduce((sum, port) => {
            sum.ont += Number(port.totalOnt || 0); sum.online += Number(port.online || 0);
            sum.offline += Number(port.offline || 0); sum.los += Number(port.los || 0);
            sum.customers += Number(port.coverage?.totalCustomer || 0); return sum;
        }, {ont:0,online:0,offline:0,los:0,customers:0});
        const uniquePorts = ports => [...new Map(ports.map(p => [String(p.slot)+'/'+String(p.port),p])).values()];
        const allPorts = nodes => uniquePorts(nodes.flatMap(portsOf));
        const make = (tag, cls, value) => { const el=document.createElement(tag); if(cls)el.className=cls; if(value!==undefined)el.textContent=value; return el; };
        const animateTo = render => {
            stage.classList.remove('is-entering'); stage.classList.add('is-leaving');
            window.setTimeout(() => { render(); stage.classList.remove('is-leaving'); stage.classList.add('is-entering'); },170);
        };
        root.querySelector('[data-zodiac-fullscreen]')?.addEventListener('click', async () => {
            try { if(document.fullscreenElement===root) await document.exitFullscreen(); else await root.requestFullscreen(); }
            catch(error) { console.error('Zodiac fullscreen failed:',error); }
        });
        document.addEventListener('fullscreenchange', () => {
            const button=root.querySelector('[data-zodiac-fullscreen]'); if(!button)return;
            button.querySelector('span').textContent=document.fullscreenElement===root?'Keluar Fullscreen':'Fullscreen';
        });
        const renderCrumbs = () => {
            breadcrumb.replaceChildren();
            [{name:'Semua Area',index:-1},...path.map((node,index)=>({name:node.name,index}))].forEach((item,index,levels) => {
                if(index)breadcrumb.append(make('span','jn-zodiac-crumb-sep','/'));
                const button=make('button','jn-zodiac-crumb',item.name); button.type='button';
                if(index===levels.length-1)button.setAttribute('aria-current','page');
                button.addEventListener('click',()=>{if(item.index===-1)path.splice(0);else path.splice(item.index+1);animateTo(render);});
                breadcrumb.append(button);
            });
        };
        const card = (node,level,portCount,stats,onClick) => {
            const button=make('button','jn-zodiac-node');button.type='button';
            button.append(make('span','jn-zodiac-node-kicker',level),make('span','jn-zodiac-node-name',node.name));
            const meta=make('span','jn-zodiac-node-meta');
            [[number(stats.customers),'Pelanggan'],[number(stats.ont),'ONT'],[number(portCount),'Port']].forEach(([v,label])=>{
                const item=make('span');item.append(make('strong','',v),document.createTextNode(' '+label));meta.append(item);
            });
            button.append(meta,make('span','jn-zodiac-node-action','Perdalam wilayah  →'));button.addEventListener('click',onClick);return button;
        };
        const detail = (node,ports) => {
            const stats=statsOf(ports),box=make('div','jn-zodiac-detail');
            box.append(make('div','jn-zodiac-node-kicker','RINGKASAN SUB-AREA'),make('div','jn-zodiac-detail-title',node.name));
            const grid=make('div','jn-zodiac-detail-grid');
            [['Pelanggan',stats.customers],['Total ONT',stats.ont],['Online',stats.online],['Offline',stats.offline],['LOS',stats.los],['Port terhubung',ports.length]].forEach(([label,value])=>{
                const item=make('div','jn-zodiac-detail-stat');item.append(make('strong','',number(value)),make('span','',label));grid.append(item);
            });
            box.append(grid);return box;
        };
        function render(){
            renderCrumbs();stage.replaceChildren();
            const depth=path.length;
            let nodes=data;if(depth===1)nodes=path[0].kelurahans||[];if(depth===2)nodes=path[1].subAreas||[];
            if(depth>=3){stage.append(detail(path[2],uniquePorts(portsOf(path[2]))));return;}
            if(!nodes.length){stage.append(make('div','jn-zodiac-empty','Belum ada data cakupan pada tingkat wilayah ini.'));return;}
            const grid=make('div','jn-zodiac-node-grid');
            nodes.forEach(node=>{
                const ports=uniquePorts(portsOf(node));
                const children=depth===0?(node.kelurahans||[]):depth===1?(node.subAreas||[]):[];
                const childPorts=depth<2?allPorts(children):ports;
                const stats=statsOf(depth===2?ports:childPorts);
                grid.append(card(node,depth===0?'AREA':depth===1?'KELURAHAN':'SUB-AREA',ports.length,stats,()=>{path.push(node);animateTo(render);}));
            });
            stage.append(grid);
        }
        render();
    });
});
</script>
@endpush
