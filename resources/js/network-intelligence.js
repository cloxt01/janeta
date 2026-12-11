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
    let subscribed = false;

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

    function refreshMetrics() {
        const totals = { total_ont: 0, online: 0, offline: 0, los: 0 };
        const slots = new Map();
        nodes.forEach(node => {
            const state = node.dataset.state || 'offline';
            const row = slots.get(Number(node.dataset.slot)) || { up: 0, total_ont: 0, online: 0, offline: 0, los: 0 };
            row.total_ont += Number(node.dataset.ont || 0);
            row.online += Number(node.dataset.online || 0);
            row.offline += Number(node.dataset.offline || 0);
            row.los += Number(node.dataset.los || 0);
            if (state === 'online') row.up++;
            slots.set(Number(node.dataset.slot), row);
            totals.total_ont += Number(node.dataset.ont || 0);
            totals.online += Number(node.dataset.online || 0);
            totals.offline += Number(node.dataset.offline || 0);
            totals.los += Number(node.dataset.los || 0);
        });
        Object.entries(totals).forEach(([name, value]) => {
            const target = root.querySelector('[data-port-stat="' + name + '"]');
            if (target) target.textContent = value.toLocaleString('id-ID');
        });
        slots.forEach((stats, slot) => {
            const row = root.querySelector('[data-slot-row="' + slot + '"]');
            if (!row) return;
            Object.entries(stats).forEach(([name, value]) => {
                const target = row.querySelector('[data-slot-stat="' + name + '"]');
                if (target) target.textContent = value.toLocaleString('id-ID');
            });
        });
    }

    function applyRows(rows) {
        rows.forEach(data => {
            const node = nodes.get(key(data.slot, data.port));
            if (node) updateNode(node, data);
        });
        refreshMetrics();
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

    function handleScrapingProgress(event) {
        if (!event || Number(event.olt?.id) !== oltId) return;

        if (Array.isArray(event.ports)) {
            nodes.forEach(node => {
                node.classList.remove('scrape-updating', 'scrape-completed', 'scrape-failed');
                node.dataset.scrapeState = 'waiting';
            });
            event.ports.forEach(port => {
                if (Number(port.frame) !== frame) return;
                const node = nodes.get(key(port.slot, port.port));
                if (node) node.dataset.scrapeState = 'waiting';
            });
        }

        const hasProgress = event.total_ports !== undefined;
        const total = Number(event.total_ports || 0);
        const processed = Number(event.processed_ports || 0);
        const percent = total > 0 ? Math.min(100, Math.round(processed / total * 100)) : 0;
        const bar = root.querySelector('[data-scrape-progress-bar]');
        const percentLabel = root.querySelector('[data-scrape-progress-percent]');
        const countLabel = root.querySelector('[data-scrape-progress-count]');
        const statusLabel = root.querySelector('[data-scrape-progress-status]');
        const currentLabel = root.querySelector('[data-scrape-current-port]');
        const updatedLabel = root.querySelector('[data-scrape-updated-at]');

        if (hasProgress && bar) bar.style.width = percent + '%';
        if (hasProgress && percentLabel) percentLabel.textContent = percent + '%';
        if (hasProgress && countLabel) countLabel.textContent = processed.toLocaleString('id-ID') + ' / ' + total.toLocaleString('id-ID') + ' port';
        if (statusLabel) {
            statusLabel.textContent = event.status === 'completed' ? 'COMPLETED' : event.status === 'partial' ? 'PARTIAL' : event.status === 'failed' ? 'FAILED' : 'RUNNING';
            statusLabel.dataset.state = event.status || 'running';
        }
        if (currentLabel) {
            const port = event.current_port;
            currentLabel.textContent = port
                ? 'Port ' + port.frame + '/' + port.slot + '/' + port.port + (event.port_status === 'updating' ? ' · Updating...' : event.port_status === 'failed' ? ' · Failed' : ' · Completed')
                : (event.status === 'completed' ? 'Seluruh port selesai dipindai' : event.status === 'partial' ? 'Pemindaian selesai dengan beberapa error' : event.status === 'failed' ? (event.message || 'Scraping gagal') : 'Menyiapkan port...');
        }

        const metrics = {
            total_ont: event.total_onts,
            online: event.total_online_onts,
            offline: event.total_offline_onts,
            los: event.total_los,
            dying_gasp: event.total_dying_gasp,
        };
        Object.entries(metrics).forEach(([name, value]) => {
            const target = root.querySelector('[data-scrape-stat="' + name + '"]');
            if (target && value !== undefined) target.textContent = Number(value).toLocaleString('id-ID');
        });

        const port = event.current_port;
        if (port && Number(port.frame) === frame) {
            const node = nodes.get(key(port.slot, port.port));
            if (node) {
                node.classList.remove('scrape-updating', 'scrape-completed', 'scrape-failed');
                const state = event.port_status || (event.status === 'completed' ? 'completed' : 'waiting');
                node.dataset.scrapeState = state;
                if (state === 'updating') node.classList.add('scrape-updating');
                if (state === 'completed') node.classList.add('scrape-completed');
                if (state === 'failed') node.classList.add('scrape-failed');
                if (event.port_onts !== undefined) node.dataset.ont = event.port_onts;
                if (event.port_online !== undefined) node.dataset.online = event.port_online;
                if (event.port_offline !== undefined) node.dataset.offline = event.port_offline;
                if (event.port_los !== undefined) node.dataset.los = event.port_los;
                if (detail && detail.dataset.slot === String(port.slot) && detail.dataset.port === String(port.port)) {
                    node.dispatchEvent(new Event('mouseenter'));
                }
            }
        }
        if (updatedLabel && event.updated_at) updatedLabel.textContent = 'Last updated ' + new Date(event.updated_at).toLocaleTimeString('id-ID');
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
        refreshMetrics();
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

    const subscribe = () => {
        if (subscribed || !window.Echo) return;
        subscribed = true;
        const channel = window.Echo.private('network-intelligence');
        channel.listen('.network.ports.updated', handleEvent);
        channel.listen('.network.scraping.progress', handleScrapingProgress);
    };
    if (window.Echo) subscribe();
    window.JanetaRealtime?.subscribe(state => { if (state === 'connected') { subscribe(); sync(); } });
    sync();
})();
