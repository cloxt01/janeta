(() => {
    const root = document.querySelector('[data-network-intelligence]');
    if (!root || root.dataset.initialized === '1') return;
    root.dataset.initialized = '1';

    const endpoint = root.dataset.endpoint;
    const oltId = Number(root.dataset.oltId);
    const frame = Number(root.dataset.frame);
    const detail = root.querySelector('#dashboardPortDetail');
    const seenEvents = new Set();
    let syncing = false;

    const stateClass = state => ['online', 'offline', 'los'].includes(String(state).toLowerCase()) ? String(state).toLowerCase() : 'offline';
    const key = (slot, port) => Number(slot) + ':' + Number(port);
    const nodes = new Map([...root.querySelectorAll('.sfp')].map(node => [key(node.dataset.slot, node.dataset.port), node]));

    function updateNode(node, data) {
        const state = stateClass(data.state ?? node.dataset.state);
        node.classList.remove('online', 'offline', 'los');
        node.classList.add(state);
        node.dataset.state = state;
        if (data.total_ont !== undefined) node.dataset.ont = data.total_ont;
        if (data.totalOnt !== undefined) node.dataset.ont = data.totalOnt;
        for (const [source, target] of Object.entries({ online: 'online', offline: 'offline', los: 'los', description: 'description', last_down_ont: 'lastDownOnt', last_down_time: 'lastDownTime', last_down_cause: 'lastDownCause' })) {
            if (data[source] !== undefined && data[source] !== null) node.dataset[target] = data[source];
        }
    }

    function applyRows(rows) {
        rows.forEach(data => {
            const node = nodes.get(key(data.slot, data.port));
            if (node) updateNode(node, data);
        });
    }

    async function sync() {
        if (syncing || !oltId) return;
        syncing = true;
        try {
            const url = new URL(endpoint, window.location.origin);
            url.searchParams.set('olt_id', String(oltId));
            url.searchParams.set('frame', String(frame));
            const response = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const payload = await response.json();
            applyRows(Array.isArray(payload.data) ? payload.data : []);
            const label = root.querySelector('[data-port-sync-label]');
            if (label) label.textContent = 'Sinkronisasi ' + new Date(payload.synced_at).toLocaleTimeString('id-ID');
        } catch (error) {
            const label = root.querySelector('[data-port-sync-label]');
            if (label) label.textContent = 'Resync gagal: ' + (error?.message || 'network error');
        } finally { syncing = false; }
    }

    function handleEvent(event) {
        if (!event || Number(event.olt?.id) !== oltId || !Array.isArray(event.changed_ports)) return;
        if (event.event_id && seenEvents.has(event.event_id)) return;
        if (event.event_id) { seenEvents.add(event.event_id); if (seenEvents.size > 200) seenEvents.delete(seenEvents.values().next().value); }
        const rows = [];
        event.changed_ports.forEach(change => {
            if (Number(change.frame) !== frame) return;
            const node = nodes.get(key(change.slot, change.port));
            if (!node) return;
            const current = change.current || {};
            updateNode(node, current);
            rows.push(change);
        });
        const label = root.querySelector('[data-port-sync-label]');
        if (label && rows.length) label.textContent = rows.length + ' port diperbarui · ' + new Date(event.scanned_at).toLocaleTimeString('id-ID');
        if (detail && rows.length && detail.dataset.slot) {
            const selected = nodes.get(key(detail.dataset.slot, detail.dataset.port));
            if (selected) selected.dispatchEvent(new Event('mouseenter'));
        }
    }

    root.querySelectorAll('.sfp').forEach(node => {
        node.addEventListener('mouseenter', () => { if (detail) { detail.dataset.slot = node.dataset.slot; detail.dataset.port = node.dataset.port; } });
        node.addEventListener('focus', () => { if (detail) { detail.dataset.slot = node.dataset.slot; detail.dataset.port = node.dataset.port; } });
    });

    const subscribe = () => window.Echo?.private('network-intelligence').listen('.network.ports.updated', handleEvent);
    if (window.Echo) subscribe();
    window.JanetaRealtime?.subscribe(state => { if (state === 'connected') { subscribe(); sync(); } });
    sync();
})();
