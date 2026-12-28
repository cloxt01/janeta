import './bootstrap';
import './network-intelligence';
import './incident-realtime';

import 'flowbite';

import { createIcons, icons } from 'lucide';
import Alpine from 'alpinejs';
import Swal from 'sweetalert2';

import 'sweetalert2/dist/sweetalert2.min.css';

createIcons({ icons });

// Shared bridge for Blade scripts that replace Lucide placeholders after page load.
window.lucide = {
    createIcons: () => createIcons({ icons }),
};

// Global UI
window.Swal = Swal;
window.Alpine = Alpine;

Alpine.start();

document.addEventListener('submit', async (event) => {
    if (event.defaultPrevented) return;

    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    const action = new URL(form.action, window.location.href);
    if (!action.pathname.startsWith('/api/v1/')) return;

    event.preventDefault();
    const submitter = event.submitter;
    const formData = new FormData(form);
    if (submitter?.name && !formData.has(submitter.name)) {
        formData.append(submitter.name, submitter.value);
    }

    let message = form.querySelector('[data-api-form-error]');
    if (!message) {
        message = document.createElement('div');
        message.dataset.apiFormError = '';
        message.className = 'mb-2 rounded-xl border border-rose-900/60 bg-rose-950/40 px-4 py-3 text-xs leading-relaxed text-rose-200 whitespace-pre-line break-words';
        message.style.gridColumn = '1 / -1';
        message.style.width = '100%';
        message.style.minWidth = '0';
        message.style.boxSizing = 'border-box';
        message.setAttribute('role', 'alert');
        message.setAttribute('aria-live', 'polite');
        form.prepend(message);
    }
    message.hidden = true;

    const submitButtons = [...form.querySelectorAll('button[type="submit"], button:not([type])')];
    submitButtons.forEach((button) => { button.disabled = true; });

    try {
        const response = await fetch(action, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const payload = await response.json();

        if (!response.ok) {
            const details = payload.error?.details || payload.errors || {};
            const fieldLabels = {
                name: 'Nama perangkat',
                host: 'IP / Hostname',
                port: 'Port',
                username: 'Username',
                password: 'Password',
                api_port: 'API port',
                ssh_port: 'SSH port',
                snmp_port: 'SNMP port',
            };

            const errors = Object.entries(details).flatMap(([field, messages]) => {
                const items = Array.isArray(messages) ? messages : [messages];
                return items.filter(Boolean).map((item) => {
                    if (field === 'name' && /already been taken|already taken/i.test(String(item))) {
                        const submittedName = String(formData.get('name') || '').trim();
                        return `Nama perangkat "${submittedName}" sudah digunakan. Silakan gunakan nama lain.`;
                    }

                    return `${fieldLabels[field] || field}: ${item}`;
                });
            });

            const errorMessage = errors.join('\\n')
                || payload.error?.message
                || payload.message
                || `Request gagal (HTTP ${response.status}).`;

            throw new Error(errorMessage);
        }

        if (payload.redirect) {
            window.location.assign(payload.redirect);
            return;
        }

        if (payload.success === true) {
            window.location.reload();
            return;
        }

        throw new Error(payload.message || 'Respons API tidak memiliki tindakan lanjutan.');
    } catch (error) {
        message.textContent = error instanceof Error ? error.message : 'Request API gagal.';
        message.hidden = false;
        submitButtons.forEach((button) => { button.disabled = false; });
    }
});


// Global JANETA error reporting. Loaded from the shared Vite application bundle.
(() => {
    if (window.JanetaErrorReport) return;
    const state = { last: null, panel: null, sending: false };
    const uuid = () => crypto.randomUUID?.() || ('jn-' + Date.now() + '-' + Math.random().toString(16).slice(2));
    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
    const report = d => ({
        request_id: d.request_id || uuid(), type: d.type || 'client_error',
        message: String(d.message || 'Terjadi kesalahan.').slice(0, 5000),
        url: location.pathname, method: d.method || 'GET', http_status: d.http_status || null,
        context: { component: d.component || 'global', stack: String(d.stack || '').slice(0, 10000) }
    });
    const panel = () => {
        if (state.panel) return state.panel;
        const style = document.createElement('style');
        style.textContent = `
        #jn-error{position:fixed;inset:0;z-index:99999;background:#0009;display:grid;place-items:center;padding:18px}
        #jn-error[hidden]{display:none}.jn-err-card{width:min(560px,100%);max-height:90vh;overflow:auto;background:var(--jn-panel,#202226);color:var(--jn-text,#eee);border:1px solid var(--jn-border,#444);border-radius:15px;padding:20px;box-shadow:0 24px 80px #0008}
        .jn-err-head{display:flex;gap:12px;align-items:center}.jn-err-head div{flex:1}.jn-err-head small,.jn-err-feedback{display:block;color:var(--jn-muted,#999);font-size:12px;margin-top:4px}
        .jn-err-mark{background:#5a242b;color:#ff9ca3;border-radius:9px;padding:9px 13px;font-weight:bold}.jn-err-card button{padding:9px 12px;border:1px solid var(--jn-border,#555);border-radius:8px;background:transparent;color:inherit;cursor:pointer;font-size:12px}
        .jn-err-card button.primary{background:#087c45;border-color:#087c45;color:white}.jn-err-card p{font-size:13px;line-height:1.6}.jn-err-meta,.jn-err-card pre{background:#1113;padding:10px;border-radius:8px;overflow-wrap:anywhere}.jn-err-meta small{display:block;color:#999;font-size:10px;margin-bottom:5px}.jn-err-card code,.jn-err-card pre{font:11px ui-monospace,monospace;white-space:pre-wrap}.jn-err-card details{font-size:12px;margin-top:12px}.jn-err-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:15px}`;
        document.head.append(style);
        const el = document.createElement('section'); el.id='jn-error'; el.hidden=true; el.setAttribute('role','alertdialog'); el.setAttribute('aria-live','assertive');
        el.innerHTML='<div class="jn-err-card"><div class="jn-err-head"><span class="jn-err-mark">!</span><div><b>Terjadi masalah</b><small>JANETA menemukan kendala pada halaman ini.</small></div><button data-close aria-label="Tutup">×</button></div><p data-message></p><div class="jn-err-meta"><small>REQUEST ID</small><code data-id></code></div><details><summary>Detail teknis</summary><pre data-detail></pre></details><div class="jn-err-actions"><button data-copy>Salin informasi</button><button class="primary" data-send>Kirim ke administrator</button></div><small class="jn-err-feedback" data-feedback></small></div>';
        document.body.append(el);
        el.querySelector('[data-close]').onclick=()=>el.hidden=true;
        el.querySelector('[data-copy]').onclick=async()=>{try{await navigator.clipboard.writeText(JSON.stringify(state.last,null,2));el.querySelector('[data-feedback]').textContent='Informasi error disalin.'}catch(_){el.querySelector('[data-feedback]').textContent='Clipboard tidak tersedia.'}};
        el.querySelector('[data-send]').onclick=send;
        state.panel=el; return el;
    };
    const show = d => {
        state.last=report(d); const p=panel();
        p.querySelector('[data-message]').textContent=state.last.message;
        p.querySelector('[data-id]').textContent=state.last.request_id;
        p.querySelector('[data-detail]').textContent=['URL: '+state.last.url,'Method: '+state.last.method,'HTTP: '+(state.last.http_status||'-'),'Type: '+state.last.type,state.last.context.stack].filter(Boolean).join('\n');
        p.querySelector('[data-feedback]').textContent=''; p.querySelector('[data-send]').disabled=false; p.querySelector('[data-send]').hidden=!!(state.last.http_status>=500); p.hidden=false;
    };
    async function send(){
        if(!state.last||state.sending)return; state.sending=true;
        const p=panel(), b=p.querySelector('[data-send]'), f=p.querySelector('[data-feedback]'); b.disabled=true; f.textContent='Mengirim laporan...';
        try{
            const res=await fetch('/error-reports',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf(),'X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(state.last)});
            const data=await res.json().catch(()=>({})); if(!res.ok)throw new Error(data.message||('HTTP '+res.status));
            f.textContent=data.message||'Laporan terkirim ke administrator.';
        }catch(e){f.textContent=e.message||'Gagal mengirim. Salin informasi dan hubungi administrator.';b.disabled=false}
        finally{state.sending=false}
    }
    window.JanetaErrorReport={show,reportCurrent:show,copyCurrent:async(data)=>{if(data)state.last=report(data);else if(!state.last)show({type:'page_error',message:'Halaman tidak dapat diproses.'});try{await navigator.clipboard.writeText(JSON.stringify(state.last,null,2))}catch(_){}}};
    addEventListener('error',e=>show({type:e.target&&e.target!==window?'asset_load_error':'javascript_error',message:e.message||('Gagal memuat '+(e.target?.src||e.target?.href||e.target?.tagName)),stack:e.error?.stack,component:'window.error'}));
    addEventListener('unhandledrejection',e=>show({type:'unhandled_promise',message:e.reason?.message||String(e.reason),stack:e.reason?.stack,component:'unhandledrejection'}));
    const nativeFetch=window.fetch.bind(window);
    window.fetch=async(...args)=>{
        const url=typeof args[0]==='string'?args[0]:args[0]?.url||'';
        try{
            const res=await nativeFetch(...args);
            if(res.status>=500&&!url.includes('/error-reports')){
                const body=await res.clone().json().catch(()=>({}));
                show({type:'http_error',message:body.error?.message||body.message||('Server error HTTP '+res.status),http_status:res.status,request_id:body.request_id||res.headers.get('X-Request-ID'),component:'fetch'});
            }
            return res;
        }catch(e){if(!url.includes('/error-reports')&&e.name!=='AbortError')show({type:'network_error',message:e.message,stack:e.stack,component:'fetch'});throw e}
    };
    window.axios?.interceptors?.response?.use(x=>x,e=>{
        if(e.response?.status>=500)show({type:'http_error',message:e.response.data?.error?.message||e.message,http_status:e.response.status,request_id:e.response.headers?.['x-request-id'],component:'axios'});
        else if(!e.response&&e.code!=='ERR_CANCELED')show({type:'network_error',message:e.message,stack:e.stack,component:'axios'});
        return Promise.reject(e);
    });
})();


// Universal Chakra Interaction Engine — only active for the Naruto theme.
(() => {
    if (window.JanetaChakraEngine) return;
    const root = document.documentElement;
    const isNaruto = () => root.dataset.uiTheme === 'naruto';
    const finePointer = window.matchMedia?.('(pointer: fine)').matches;
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (!finePointer || reducedMotion) return;

    const surfaceSelector = '.jn-main .jn-card, .jn-main .jn-section, .jn-main [class*="stat-card"], .jn-main [class*="metric-card"], .jn-main [data-chakra-surface]';
    let cursor, lastMove = 0, hideTimer;
    const ensureCursor = () => {
        if (cursor?.isConnected) return cursor;
        cursor = document.createElement('span');
        cursor.id = 'jn-chakra-cursor';
        cursor.setAttribute('aria-hidden', 'true');
        document.body.append(cursor);
        return cursor;
    };
    const move = (event) => {
        if (!isNaruto()) { cursor?.classList.remove('is-visible'); return; }
        const now = performance.now();
        if (now - lastMove < 24) return;
        lastMove = now;
        const target = event.target instanceof Element ? event.target.closest(surfaceSelector) : null;
        if (target) {
            const rect = target.getBoundingClientRect();
            target.style.setProperty('--jn-pointer-x', ((event.clientX - rect.left) / rect.width * 100) + '%');
            target.style.setProperty('--jn-pointer-y', ((event.clientY - rect.top) / rect.height * 100) + '%');
        }
        const el = ensureCursor();
        el.style.transform = `translate3d(${event.clientX}px,${event.clientY}px,0) translate(-50%,-50%)`;
        el.classList.add('is-visible');
        clearTimeout(hideTimer);
        hideTimer = setTimeout(() => el.classList.remove('is-visible'), 900);
    };
    document.addEventListener('pointermove', move, { passive: true });
    document.addEventListener('pointerdown', (event) => {
        if (!isNaruto() || event.button !== 0) return;
        cursor?.classList.add('is-pressed');
        const target = event.target instanceof Element ? event.target.closest('button:not(:disabled),a,[role="button"],.jn-nav-item') : null;
        if (!target || target.closest('[data-no-chakra-ripple]')) return;
        const rect = target.getBoundingClientRect();
        const ripple = document.createElement('span');
        ripple.className = 'jn-chakra-ripple';
        ripple.setAttribute('aria-hidden', 'true');
        ripple.style.setProperty('--ripple-x', (event.clientX - rect.left) + 'px');
        ripple.style.setProperty('--ripple-y', (event.clientY - rect.top) + 'px');
        if (getComputedStyle(target).position === 'static') target.style.position = 'relative';
        target.style.overflow = 'hidden';
        target.append(ripple);
        ripple.addEventListener('animationend', () => ripple.remove(), { once: true });
    }, { passive: true });
    const release = () => cursor?.classList.remove('is-pressed');
    document.addEventListener('pointerup', release, { passive: true });
    document.addEventListener('pointercancel', release, { passive: true });
    document.addEventListener('pointerleave', () => cursor?.classList.remove('is-visible'), { passive: true });
    const observer = new MutationObserver(() => {
        if (!isNaruto()) cursor?.classList.remove('is-visible', 'is-pressed');
    });
    observer.observe(root, { attributes: true, attributeFilter: ['data-ui-theme'] });
    window.JanetaChakraEngine = { enabled: true };
})();
