import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https';
const isSecure = scheme === 'https';

const config = {
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST,
    wsPort: Number(import.meta.env.VITE_REVERB_PORT ?? 80),
    wssPort: Number(import.meta.env.VITE_REVERB_PORT ?? 443),
    forceTLS: isSecure,
    enabledTransports: ['ws', 'wss'],
    disableStats: true,
};

console.log('[JANETA] Reverb configuration:', {
    host: config.wsHost,
    port: isSecure ? config.wssPort : config.wsPort,
    scheme,
    keyConfigured: Boolean(config.key),
});

window.Echo = new Echo(config);

const connection = window.Echo.connector?.pusher?.connection;
const labels = {
    initialized: 'Menyiapkan Reverb…',
    connecting: 'Menghubungkan Reverb…',
    connected: 'Reverb terhubung',
    disconnected: 'Reverb terputus',
    unavailable: 'Reverb tidak tersedia',
    failed: 'Koneksi Reverb gagal',
    error: 'Gangguan koneksi Reverb',
};

let currentState = connection?.state || 'initialized';

function normalizeState(state) {
    return Object.hasOwn(labels, state) ? state : 'unavailable';
}

function renderRealtimeIndicators(root = document) {
    const elements = [];

    if (root?.matches?.('[data-realtime-status]')) elements.push(root);
    root?.querySelectorAll?.('[data-realtime-status]')?.forEach(element => elements.push(element));

    const state = normalizeState(currentState);
    const label = labels[state];

    elements.forEach((element) => {
        const text = element.querySelector('[data-realtime-label]');

        if (element.dataset.state !== state) element.dataset.state = state;
        if (text && text.textContent !== label) text.textContent = label;
        if (element.getAttribute('aria-label') !== label) {
            element.setAttribute('aria-label', label);
        }
        if (element.title !== label) element.title = label;
    });
}

function setRealtimeState(nextState) {
    const state = normalizeState(nextState);
    if (state === currentState) {
        renderRealtimeIndicators();
        return;
    }

    currentState = state;
    renderRealtimeIndicators();

    // Keep the existing string detail contract for older listeners.
    window.dispatchEvent(new CustomEvent('reverb:state', { detail: currentState }));
}

window.reverbState = () => currentState;
window.JanetaRealtime = {
    getState: () => currentState,
    isConnected: () => currentState === 'connected',
    subscribe(callback) {
        if (typeof callback !== 'function') return () => {};
        callback(currentState);

        const handler = (event) => callback(event.detail);
        window.addEventListener('reverb:state', handler);

        return () => window.removeEventListener('reverb:state', handler);
    },
};

if (connection) {
    connection.bind('state_change', (change) => {
        setRealtimeState(change?.current || connection.state);
        console.log('[JANETA] Reverb state:', change?.previous, '->', change?.current);
    });

    connection.bind('connected', () => {
        setRealtimeState('connected');
        console.log('[JANETA] Reverb connected');
    });
    connection.bind('connecting', () => {
        setRealtimeState('connecting');
        console.log('[JANETA] Connecting to Reverb…');
    });
    connection.bind('disconnected', () => {
        setRealtimeState('disconnected');
        console.warn('[JANETA] Reverb disconnected');
    });
    connection.bind('unavailable', () => {
        setRealtimeState('unavailable');
        console.warn('[JANETA] Reverb unavailable');
    });
    connection.bind('failed', () => {
        setRealtimeState('failed');
        console.warn('[JANETA] Reverb failed');
    });
    connection.bind('error', (error) => {
        setRealtimeState('error');
        console.error('[JANETA] Reverb connection error:', error);
    });
} else {
    setRealtimeState('unavailable');
}

renderRealtimeIndicators();

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', renderRealtimeIndicators, { once: true });
}

if (typeof MutationObserver !== 'undefined') {
    const observer = new MutationObserver((records) => {
        records.forEach(record => {
            record.addedNodes.forEach(node => {
                if (node.nodeType === Node.ELEMENT_NODE) {
                    renderRealtimeIndicators(node);
                }
            });
        });
    });
    observer.observe(document.documentElement, { childList: true, subtree: true });
}
