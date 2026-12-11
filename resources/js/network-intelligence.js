(() => {
    const root = document.querySelector('[data-network-intelligence]');
    if (!root || root.dataset.initialized === '1') return;
    root.dataset.initialized = '1';

    const endpoint = root.dataset.endpoint;
    const oltId = Number(root.dataset.oltId);
    const frame = Number(root.dataset.frame);
    const seenEvents = new Set();
    let syncing = false;
    let subscribed = false;

    const key = (slot, port) => Number(slot) + ':' + Number(port);
    const rows = new Map([...root.querySelectorAll('[data-port-row]')].map(row => [key(row.dataset.slot, row.dataset.port), row]));

    // Client-side pagination keeps the complete snapshot in the DOM so Reverb
    // can continue updating every port, including rows on other pages.
    const pagination = root.querySelector('[data-port-pagination]');
    const pageSizeSelect = pagination?.querySelector('[data-port-page-size]');
    const pageInfo = pagination?.querySelector('[data-port-page-info]');
    const previousButton = pagination?.querySelector('[data-port-prev]');
    const nextButton = pagination?.querySelector('[data-port-next]');
    let currentPage = 0;
    let pageSize = Number(pageSizeSelect?.value || 10);

    function renderPortPage() {
        if (!pagination) return;
        const allRows = [...rows.values()];
        const total = allRows.length;
        const pageCount = Math.max(1, Math.ceil(total / pageSize));
        currentPage = Math.min(currentPage, pageCount - 1);
        const start = currentPage * pageSize;
        const end = Math.min(start + pageSize, total);

        allRows.forEach((row, index) => {
            row.hidden = index < start || index >= end;
        });

        if (pageInfo) pageInfo.textContent = total
            ? 'Menampilkan ' + (start + 1) + '–' + end + ' dari ' + total
            : 'Tidak ada port';
        if (previousButton) previousButton.disabled = currentPage <= 0;
        if (nextButton) nextButton.disabled = currentPage >= pageCount - 1;
    }

    pageSizeSelect?.addEventListener('change', () => {
        pageSize = Number(pageSizeSelect.value) || 10;
        currentPage = 0;
        renderPortPage();
    });
    previousButton?.addEventListener('click', () => {
        currentPage = Math.max(0, currentPage - 1);
        renderPortPage();
    });
    nextButton?.addEventListener('click', () => {
        currentPage += 1;
        renderPortPage();
    });
    renderPortPage();

    const normalizeState = data => Number(data.online ?? 0) > 0
        ? 'online'
        : (String(data.state || '').toLowerCase() === 'inactive' ? 'inactive' : 'offline');

    function setStatus(row, state, updating = false) {
        const label = row.querySelector('[data-port-status]');
        const dot = row.querySelector('[data-port-status-dot]');
        row.dataset.state = state;
        row.classList.toggle('is-updating', updating);
        if (!label || !dot) return;
        label.textContent = updating ? 'UPDATING...' : state.toUpperCase();
        label.classList.toggle('is-updating', updating);
        label.className = 'font-semibold ' + (updating ? 'is-updating' : state === 'online' ? 'text-[#4cd286]' : state === 'los' ? 'text-[#f08a8a]' : 'text-[#e0b155]');
        dot.className = 'port-dot ' + (updating ? '' : state);
    }

    function updateRow(row, data) {
        const online = Number(data.online ?? row.dataset.online ?? 0);
        const state = normalizeState({ ...data, online, state: data.state ?? row.dataset.state });
        for (const field of ['total_ont', 'totalOnt']) {
            if (data[field] !== undefined) row.dataset.totalOnt = data[field];
        }
        for (const field of ['online', 'offline', 'los']) {
            if (data[field] !== undefined) row.dataset[field] = data[field];
        }
        const dyingGasp = data.dyingGasp ?? data.dying_gasp;
        if (dyingGasp !== undefined) row.dataset.dyingGasp = dyingGasp;
        setStatus(row, state, false);
    }

    function refreshMetrics() {
        const totals = { total_ont: 0, online: 0, offline: 0, dyingGasp: 0 };
        const slots = new Map();
        rows.forEach(row => {
            const slot = Number(row.dataset.slot);
            const stats = slots.get(slot) || { up: 0, total_ont: 0, online: 0, offline: 0, dyingGasp: 0 };
            stats.total_ont += Number(row.dataset.totalOnt || 0);
            stats.online += Number(row.dataset.online || 0);
            stats.offline += Number(row.dataset.offline || 0);
            stats.dyingGasp += Number(row.dataset.dyingGasp || 0);
            if (row.dataset.state === 'online') stats.up++;
            slots.set(slot, stats);
            totals.total_ont += Number(row.dataset.totalOnt || 0);
            totals.online += Number(row.dataset.online || 0);
            totals.offline += Number(row.dataset.offline || 0);
            totals.dyingGasp += Number(row.dataset.dyingGasp || 0);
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

    function applyRows(dataRows) {
        dataRows.forEach(data => {
            const row = rows.get(key(data.slot, data.port));
            if (row) updateRow(row, data);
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
        } finally {
            syncing = false;
        }
    }

    function handleScrapingProgress(event) {
        if (!event || Number(event.olt?.id) !== oltId) return;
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

        const metrics = { total_ont: event.total_onts, online: event.total_online_onts, offline: event.total_offline_onts, los: event.total_los, dying_gasp: event.total_dying_gasp };
        Object.entries(metrics).forEach(([name, value]) => {
            const target = root.querySelector('[data-scrape-stat="' + name + '"]');
            if (target && value !== undefined) target.textContent = Number(value).toLocaleString('id-ID');
        });

        const port = event.current_port;
        if (port && Number(port.frame) === frame) {
            const row = rows.get(key(port.slot, port.port));
            if (row) {
                if (event.port_status === 'updating') {
                    setStatus(row, row.dataset.state || 'offline', true);
                } else if (event.port_status === 'completed' || event.port_status === 'failed') {
                    updateRow(row, {
                        online: event.port_online ?? row.dataset.online,
                        offline: event.port_offline ?? row.dataset.offline,
                        los: event.port_los ?? row.dataset.los,
                        dyingGasp: event.port_dying_gasp ?? row.dataset.dyingGasp,
                        state: row.dataset.state,
                    });
                }
            }
        }
        if (updatedLabel && event.updated_at) updatedLabel.textContent = 'Last updated ' + new Date(event.updated_at).toLocaleTimeString('id-ID');
    }

    function handleEvent(event) {
        if (!event || Number(event.olt?.id) !== oltId || !Array.isArray(event.changed_ports)) return;
        if (event.event_id && seenEvents.has(event.event_id)) return;
        if (event.event_id) {
            seenEvents.add(event.event_id);
            if (seenEvents.size > 200) seenEvents.delete(seenEvents.values().next().value);
        }
        event.changed_ports.forEach(change => {
            if (Number(change.frame) !== frame) return;
            const row = rows.get(key(change.slot, change.port));
            if (row) updateRow(row, change.current || {});
        });
        refreshMetrics();
        const label = root.querySelector('[data-port-sync-label]');
        if (label && event.changed_ports.length) label.textContent = event.changed_ports.length + ' port diperbarui · ' + new Date(event.scanned_at).toLocaleTimeString('id-ID');
    }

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
