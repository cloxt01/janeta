<x-layouts.dashboard title="Monitoring Wall">
<div class="monitoring-wall" data-monitoring-wall data-endpoint="{{ route('api.v1.monitoring-wall') }}">
<style>
body:has([data-monitoring-wall]){background:#080b12}
body:has([data-monitoring-wall]) .jn-sidebar,body:has([data-monitoring-wall]) .jn-topbar{display:none!important}
body:has([data-monitoring-wall]) .jn-workspace{margin-left:0!important}
body:has([data-monitoring-wall]) .jn-main{max-width:none;min-height:100vh;padding:18px clamp(14px,2vw,32px) 26px}
.monitoring-wall{--line:rgba(148,163,184,.15);color:#e5edf8;min-height:calc(100vh - 36px);font-family:Inter,system-ui,sans-serif}
.mw-header{display:flex;align-items:center;justify-content:space-between;gap:18px;margin-bottom:20px}
.mw-brand{display:flex;align-items:center;gap:13px}.mw-mark{width:42px;height:42px;border-radius:12px;display:grid;place-items:center;background:#164194;color:#fff;font-weight:800;font-size:20px;box-shadow:0 8px 26px #16419455}
.mw-eyebrow{color:#8da4c5;font-size:10px;font-weight:800;letter-spacing:.18em;text-transform:uppercase}.mw-title{margin-top:3px;font-size:clamp(17px,2vw,25px);font-weight:750;letter-spacing:-.04em}
.mw-actions{display:flex;align-items:center;gap:9px}.mw-clock{color:#a9bad2;font-variant-numeric:tabular-nums;font-size:13px;white-space:nowrap}
.mw-btn{display:inline-flex;align-items:center;gap:8px;border:1px solid var(--line);border-radius:9px;padding:9px 12px;background:#121d30;color:#dce8f8;font-size:12px;font-weight:650;cursor:pointer}.mw-btn:hover{background:#1b2b45;border-color:#31578d}
.mw-live{display:inline-flex;align-items:center;gap:7px;border:1px solid #22c55e40;background:#22c55e12;color:#6ee7a1;padding:7px 10px;border-radius:99px;font-size:10px;font-weight:800;letter-spacing:.1em}.mw-live:before{content:'';width:7px;height:7px;border-radius:50%;background:#22c55e;box-shadow:0 0 12px #22c55e}
.mw-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px;margin-bottom:18px}.mw-card{background:linear-gradient(145deg,#141e2e,#0f1725);border:1px solid var(--line);border-radius:14px;padding:16px;min-width:0}
.mw-metric-label{color:#91a4bf;font-size:10px;font-weight:750;letter-spacing:.12em;text-transform:uppercase}.mw-metric-value{margin-top:9px;font-size:clamp(24px,3vw,36px);line-height:1;font-weight:780;letter-spacing:-.05em;font-variant-numeric:tabular-nums}.mw-metric-foot{margin-top:8px;color:#71849f;font-size:11px}
.mw-section-head{display:flex;align-items:end;justify-content:space-between;gap:12px;margin:22px 0 12px}.mw-section-title{font-size:14px;font-weight:750}.mw-section-sub{margin-top:4px;color:#788ba6;font-size:11px}
.mw-olt-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.mw-olt{border:1px solid var(--line);border-radius:15px;background:linear-gradient(145deg,#121d2e,#0d1522);padding:17px;min-width:0}
.mw-olt-top{display:flex;align-items:center;justify-content:space-between;gap:12px}.mw-olt-name{font-size:17px;font-weight:800}.mw-olt-meta{margin-top:5px;color:#8294ad;font-size:11px}
.mw-status{display:inline-flex;align-items:center;padding:5px 8px;border-radius:99px;background:#94a3b81a;color:#b7c5d8;font-size:9px;font-weight:800;letter-spacing:.08em;text-transform:uppercase}.mw-status.online{color:#69e69a;background:#22c55e1a}
.mw-olt-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px;margin-top:18px}.mw-mini{background:#94a3b80e;border:1px solid #94a3b814;border-radius:9px;padding:10px;min-width:0}.mw-mini strong{display:block;font-size:19px;font-weight:750;font-variant-numeric:tabular-nums}.mw-mini span{display:block;margin-top:4px;color:#8395ad;font-size:9px;text-transform:uppercase;letter-spacing:.08em}
.mw-bottom{display:grid;grid-template-columns:1.3fr 1fr;gap:14px;margin-top:14px}.mw-panel{border:1px solid var(--line);border-radius:14px;background:#111827;padding:16px;min-width:0}.mw-alarm-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;margin-top:12px}.mw-alarm{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:13px;border-radius:10px;background:#94a3b80d}.mw-alarm span{color:#9aabc1;font-size:11px}.mw-alarm strong{font-size:23px;font-variant-numeric:tabular-nums}
.mw-footer{display:flex;justify-content:space-between;gap:12px;margin-top:18px;color:#60738e;font-size:10px;letter-spacing:.08em;text-transform:uppercase}
@media(max-width:1050px){.mw-grid{grid-template-columns:repeat(3,minmax(0,1fr))}.mw-olt-grid{grid-template-columns:1fr}}
@media(max-width:650px){.mw-header{align-items:flex-start;flex-direction:column}.mw-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.mw-olt-stats{grid-template-columns:repeat(2,minmax(0,1fr))}.mw-bottom{grid-template-columns:1fr}.mw-actions{width:100%;justify-content:space-between}}
</style>
<header class="mw-header">
<div class="mw-brand"><div class="mw-mark">J</div><div><div class="mw-eyebrow">JangkauNet · Network Operations Center</div><div class="mw-title">Network Monitoring Wall</div></div></div>
<div class="mw-actions"><span class="mw-live" data-mw-live>LIVE MONITORING</span><span class="mw-clock" data-mw-clock>--:--:--</span><button type="button" class="mw-btn" data-mw-refresh><i data-lucide="refresh-cw"></i> Refresh</button><button type="button" class="mw-btn" data-mw-fullscreen><i data-lucide="maximize"></i> Fullscreen</button></div>
</header>
<section class="mw-grid" aria-label="Ringkasan jaringan">
<article class="mw-card"><div class="mw-metric-label">OLT Aktif</div><div class="mw-metric-value" data-mw-total="olts">{{ number_format($monitoring['totals']['olts'],0,',','.') }}</div><div class="mw-metric-foot">Perangkat terdaftar aktif</div></article>
<article class="mw-card"><div class="mw-metric-label">Total ONT</div><div class="mw-metric-value" data-mw-total="total_ont">{{ number_format($monitoring['totals']['total_ont'],0,',','.') }}</div><div class="mw-metric-foot">Snapshot ONT saat ini</div></article>
<article class="mw-card"><div class="mw-metric-label">ONT Online</div><div class="mw-metric-value" style="color:#4ade80" data-mw-total="online_ont">{{ number_format($monitoring['totals']['online_ont'],0,',','.') }}</div><div class="mw-metric-foot">Run state online</div></article>
<article class="mw-card"><div class="mw-metric-label">ONT Offline</div><div class="mw-metric-value" style="color:#fb8585" data-mw-total="offline_ont">{{ number_format($monitoring['totals']['offline_ont'],0,',','.') }}</div><div class="mw-metric-foot">Run state offline</div></article>
<article class="mw-card"><div class="mw-metric-label">Incident Aktif</div><div class="mw-metric-value" style="color:#fbbf24" data-mw-total="active_incidents">{{ number_format($monitoring['totals']['active_incidents'],0,',','.') }}</div><div class="mw-metric-foot">Belum resolved</div></article>
</section>
<div class="mw-section-head"><div><div class="mw-section-title">OLT Fleet Status</div><div class="mw-section-sub">Ringkasan ONT dan port dari snapshot scraper</div></div><div class="mw-section-sub" data-mw-updated>Menyiapkan data...</div></div>
<section class="mw-olt-grid" data-mw-olts>
@forelse($monitoring['olts'] as $olt)
<article class="mw-olt" data-mw-olt="{{ $olt['id'] }}"><div class="mw-olt-top"><div><div class="mw-olt-name">{{ $olt['name'] }}</div><div class="mw-olt-meta">OLT ID {{ $olt['id'] }} · {{ $olt['total_ports'] }} port tersnapshot</div></div><span class="mw-status {{ in_array(strtolower($olt['ssh_status']), ['connected','online'], true) ? 'online' : '' }}">{{ strtoupper($olt['ssh_status']) }}</span></div>
<div class="mw-olt-stats"><div class="mw-mini"><strong data-field="total_ont">{{ number_format($olt['total_ont'],0,',','.') }}</strong><span>Total ONT</span></div><div class="mw-mini"><strong data-field="online_ont" style="color:#4ade80">{{ number_format($olt['online_ont'],0,',','.') }}</strong><span>Online</span></div><div class="mw-mini"><strong data-field="offline_ont" style="color:#fb8585">{{ number_format($olt['offline_ont'],0,',','.') }}</strong><span>Offline</span></div><div class="mw-mini"><strong data-field="online_ports">{{ $olt['online_ports'] }}/{{ $olt['total_ports'] }}</strong><span>Port online</span></div></div></article>
@empty<div class="mw-panel">Belum ada OLT aktif yang terdaftar.</div>@endforelse
</section>
<section class="mw-bottom">
<article class="mw-panel"><div class="mw-section-title">Alarm & Network Events</div><div class="mw-section-sub">Indikator alarm dari snapshot port</div><div class="mw-alarm-grid"><div class="mw-alarm"><span>LOS ONT</span><strong style="color:#fb8585" data-mw-total="total_los">{{ number_format($monitoring['totals']['total_los'],0,',','.') }}</strong></div><div class="mw-alarm"><span>Dying Gasp</span><strong style="color:#fbbf24" data-mw-total="total_dying_gasp">{{ number_format($monitoring['totals']['total_dying_gasp'],0,',','.') }}</strong></div></div></article>
<article class="mw-panel"><div class="mw-section-title">Monitoring Status</div><div class="mw-section-sub">Pembaruan otomatis setiap 20 detik</div><div style="display:flex;justify-content:space-between;margin-top:16px;gap:10px"><span class="mw-section-sub">Data terakhir diterima</span><strong data-mw-updated>—</strong></div><div style="display:flex;justify-content:space-between;margin-top:12px;gap:10px"><span class="mw-section-sub">Interval refresh</span><strong>20 detik</strong></div><div style="display:flex;justify-content:space-between;margin-top:12px;gap:10px"><span class="mw-section-sub">Sumber data</span><strong>JANETA snapshots</strong></div></article>
</section>
<footer class="mw-footer"><span>JANETA NETWORK INTELLIGENCE</span><span>Monitoring Wall · <span data-mw-footer-time>—</span></span></footer>
</div>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
const root=document.querySelector('[data-monitoring-wall]');if(!root)return;
const fmt=v=>Number(v||0).toLocaleString('id-ID'),clock=root.querySelector('[data-mw-clock]');
const tick=()=>{const n=new Date();clock.textContent=n.toLocaleTimeString('id-ID',{hour12:false});root.querySelector('[data-mw-footer-time]').textContent=n.toLocaleDateString('id-ID')};tick();setInterval(tick,1000);
const render=p=>{
Object.entries(p.totals||{}).forEach(([k,v])=>{const e=root.querySelector('[data-mw-total="'+k+'"]');if(e)e.textContent=fmt(v)});
const grid=root.querySelector('[data-mw-olts]');
if(!p.olts?.length){grid.innerHTML='<div class="mw-panel">Belum ada OLT aktif yang terdaftar.</div>'}
else p.olts.forEach(o=>{
let c=grid.querySelector('[data-mw-olt="'+o.id+'"]');
if(!c){c=document.createElement('article');c.className='mw-olt';c.dataset.mwOlt=o.id;c.innerHTML='<div class="mw-olt-top"><div><div class="mw-olt-name"></div><div class="mw-olt-meta"></div></div><span class="mw-status"></span></div><div class="mw-olt-stats"><div class="mw-mini"><strong data-field="total_ont"></strong><span>Total ONT</span></div><div class="mw-mini"><strong data-field="online_ont"></strong><span>Online</span></div><div class="mw-mini"><strong data-field="offline_ont"></strong><span>Offline</span></div><div class="mw-mini"><strong data-field="online_ports"></strong><span>Port online</span></div></div>';grid.append(c)}
c.querySelector('.mw-olt-name').textContent=o.name;c.querySelector('.mw-olt-meta').textContent='OLT ID '+o.id+' · '+fmt(o.total_ports)+' port tersnapshot';
const s=c.querySelector('.mw-status');s.textContent=String(o.ssh_status||'unknown').toUpperCase();s.className='mw-status'+(['connected','online'].includes(String(o.ssh_status).toLowerCase())?' online':'');
['total_ont','online_ont','offline_ont'].forEach(k=>c.querySelector('[data-field="'+k+'"]').textContent=fmt(o[k]));c.querySelector('[data-field="online_ports"]').textContent=fmt(o.online_ports)+'/'+fmt(o.total_ports);
});
[...grid.querySelectorAll('[data-mw-olt]')].forEach(c=>{if(!p.olts.some(o=>String(o.id)===c.dataset.mwOlt))c.remove()});
const stamp=p.updated_at?new Date(p.updated_at).toLocaleTimeString('id-ID'):'—';root.querySelectorAll('[data-mw-updated]').forEach(e=>e.textContent='Data diperbarui '+stamp);root.querySelector('[data-mw-live]').textContent='LIVE MONITORING';
};
const refresh=async()=>{try{const r=await fetch(root.dataset.endpoint,{credentials:'same-origin',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}});if(!r.ok)throw Error('HTTP '+r.status);render(await r.json())}catch(e){root.querySelector('[data-mw-live]').textContent='CONNECTION ISSUE'}};
root.querySelector('[data-mw-refresh]').addEventListener('click',refresh);
const fs=root.querySelector('[data-mw-fullscreen]'),fsLabel=()=>{fs.innerHTML=document.fullscreenElement?'<i data-lucide="minimize"></i> Exit Fullscreen':'<i data-lucide="maximize"></i> Fullscreen';window.lucide?.createIcons()};
fs.addEventListener('click',async()=>{try{document.fullscreenElement?await document.exitFullscreen():await document.documentElement.requestFullscreen()}catch(e){}});
document.addEventListener('fullscreenchange',fsLabel);refresh();setInterval(refresh,20000);
});
</script>
@endpush
</x-layouts.dashboard>
