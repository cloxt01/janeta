(() => {
    const root = document.querySelector('[data-network-intelligence]');
    if (!root || root.dataset.initialized === '1') return;
    root.dataset.initialized = '1';

    const endpoint = root.dataset.endpoint;
    const rows = root.querySelector('[data-network-port-rows]');
    const connection = root.querySelector('[data-network-connection]');
    const connectionLabel = root.querySelector('[data-network-connection-label]');
    const connectionDot = root.querySelector('[data-network-connection-dot]');
    const syncLabel = root.querySelector('[data-network-sync-label]');
    const resyncButton = root.querySelector('[data-network-resync]');
    const stateLabels = {
        online: 'Online',
        offline: 'Offline',
        los: 'LOS',
        inactive: 'Inactive',
    };
    let ports = [];
    let revision = 0;
    let syncing = false;
    let subscribed = false;
    const seenEvents = new Set();

    const escapeText = value => String(value ?? '—');
    const formatTime = value => {
        if (!value) return '—';
        const date = new Date(value);
        return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString('id-ID');
    };

    function setConnection(state) {
        const labels = {
            initialized: 'Menyiapkan koneksi…',
            connecting: 'Menghubungkan Reverb…',
            connected: 'Realtime terhubung',
            disconnected: 'Realtime terputus',
            unavailable: 'Reverb tidak tersedia',
            failed: 'Koneksi Reverb gagal',
            error: 'Gangguan koneksi Reverb',
        };
        const colors = {
            connected: 'bg-emerald-500',
            connecting: 'bg-amber-400',
            initialized: 'bg-amber-400',
            disconnected: 'bg-rose-500',
            unavailable: 'bg-rose-500',
            failed: 'bg-rose-500',
            error: 'bg-rose-500',
        };
        connection.dataset.state = state;
        connectionLabel.textContent = labels[state] || labels.unavailable;
        connectionDot.className = 'h-2 w-2 rounded-full ' + (colors[state] || colors.unavailable);
    }

    function render() {
        if (!ports.length) {
            rows.innerHTML = '<tr><td colspan="7" class="py-6 text-center text-sm text-slate-500">Belum ada snapshot port tersimpan.</td></tr>';
            return;
        }

        rows.replaceChildren(...ports.slice(0, 60).map(port => {
            const tr = document.createElement('tr');
            tr.className = 'border-b border-slate-100 last:border-0';
            const state = String(port.state || 'inactive').toLowerCase();
            const values = [
                (port.olt_name || ('OLT #' + port.olt_id)) + ' · ' + (port.position || [port.frame, port.slot, port.port].join('/')),
                stateLabels[state] || state,
                port.total_ont,
                port.online,
                port.offline,
                port.los,
                formatTime(port.scanned_at),
            ];
            values.forEach((value, index) => {
                const td = document.createElement('td');
                td.className = 'py-3 pr-4 text-slate-600' + (index === 0 ? ' font-medium text-slate-900' : '');
                td.textContent = escapeText(value);
                tr.append(td);
            });
            return tr;
        }));
    }

    function normalizePort(port, olt) {
        return {
            ...port,
            olt_id: Number(port.olt_id ?? olt?.id),
            olt_name: port.olt_name || olt?.name || 'OLT',
            position: port.position || [port.frame, port.slot, port.port].join('/'),
        };
    }

    function mergePorts(incoming) {
        const map = new Map(ports.map(port => [port.olt_id + ':' + port.position, port]));
        incoming.forEach(raw => {
            const port = normalizePort(raw);
            map.set(port.olt_id + ':' + port.position, port);
        });
        ports = [...map.values()]
            .sort((a, b) => new Date(b.scanned_at || 0) - new Date(a.scanned_at || 0))
            .slice(0, 60);
        render();
    }

    async function syncSnapshots() {
        if (syncing) return;
        syncing = true;
        const requestRevision = revision;
        resyncButton.disabled = true;
        resyncButton.textContent = 'Menyinkronkan…';
        try {
            const response = await fetch(endpoint, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const payload = await response.json();
            if (requestRevision === revision) {
                ports = Array.isArray(payload.data) ? payload.data : [];
                render();
            }
            syncLabel.textContent = 'Snapshot tersinkronisasi ' + formatTime(payload.synced_at);
        } catch (error) {
            syncLabel.textContent = 'Gagal sinkronisasi snapshot. ' + (error?.message || '');
        } finally {
            syncing = false;
            resyncButton.disabled = false;
            resyncButton.textContent = 'Sinkronkan ulang';
        }
    }

    function handlePortEvent(event) {
        if (!event || !Array.isArray(event.changed_ports)) return;
        if (event.event_id && seenEvents.has(event.event_id)) return;
        if (event.event_id) {
            seenEvents.add(event.event_id);
            if (seenEvents.size > 200) seenEvents.delete(seenEvents.values().next().value);
        }
        revision++;

        const changed = event.changed_ports.map(port => normalizePort({
            ...port,
            ...(port.current || {}),
            scanned_at: event.scanned_at,
        }, event.olt));
        mergePorts(changed);
        syncLabel.textContent = 'Update realtime ' + formatTime(event.scanned_at) +
            ' · ' + changed.length + ' port berubah';
    }

    function subscribe() {
        if (subscribed || !window.Echo) return;
        subscribed = true;
        window.Echo.private('network-intelligence')
            .listen('.network.ports.updated', handlePortEvent);
    }

    resyncButton.addEventListener('click', syncSnapshots);
    window.JanetaRealtime?.subscribe(state => {
        setConnection(state);
        if (state === 'connected') {
            subscribe();
            syncSnapshots();
        }
    });

    // Echo may be initialized before this page module; subscribe immediately as well.
    subscribe();
    syncSnapshots();
    setConnection(window.JanetaRealtime?.getState?.() || 'initialized');
})();
