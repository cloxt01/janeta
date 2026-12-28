document.querySelectorAll('[data-network-intelligence]').forEach(root => {
    if (root.dataset.initialized === '1') return;
    root.dataset.initialized = '1';

    const endpoint = root.dataset.endpoint;
    const oltId = Number(root.dataset.oltId);
    const frame = Number(root.dataset.frame);
    const seenEvents = new Set();
    let syncing = false;
    let subscribed = false;

    const key = (slot, port) => Number(slot) + ':' + Number(port);
    const rows = new Map([...root.querySelectorAll('[data-port-row]')].map(row => [key(row.dataset.slot, row.dataset.port), row]));

    const topologyNodes = new Map([...root.querySelectorAll('[data-topology-node]')].map(node => [key(node.dataset.slot, node.dataset.port), node]));
    const detail = root.querySelector('[data-topology-content]');
    const emptyDetail = root.querySelector('[data-topology-empty]');

    function updateTopologyNode(node, data) {
        if (!node) return;
        const values = {
            totalOnt: data.total_ont ?? data.totalOnt ?? node.dataset.totalOnt,
            online: data.online ?? node.dataset.online,
            offline: data.offline ?? node.dataset.offline,
            los: data.los ?? node.dataset.los,
            dyingGasp: data.dyingGasp ?? data.dying_gasp ?? node.dataset.dyingGasp,
        };
        Object.entries(values).forEach(([name, value]) => { node.dataset[name] = Number(value || 0); });
        const coverageFields = {
            coverageBranches: data.branches,
            coverageCities: data.cities,
            coverageKelurahans: data.kelurahans,
            coverageAreas: data.areas,
            coverageSubAreas: data.sub_areas,
            coverageSubAreaIds: Array.isArray(data.sub_area_ids) ? data.sub_area_ids.join(',') : undefined,
            coverageSubAreaItems: Array.isArray(data.sub_area_items) ? JSON.stringify(data.sub_area_items) : undefined,
            totalCustomer: data.total_customer,
        };
        Object.entries(coverageFields).forEach(([name, value]) => {
            if (value !== undefined) node.dataset[name] = value ?? '';
        });
        const state = Number(values.online) > 0 ? 'online' : Number(values.los) > 0 ? 'los' : Number(values.totalOnt) > 0 ? 'offline' : 'inactive';
        node.dataset.state = state;
        node.classList.remove('online', 'offline', 'los', 'inactive');
        node.classList.add(state);
        node.setAttribute('aria-label', 'Slot ' + node.dataset.slot + ' Port ' + node.dataset.port + ' ' + state);
    }

    function selectTopologyNode(node) {
        if (!node) return;
        areaNodes.forEach(item => item.classList.remove('selected'));
        topologyNodes.forEach(item => item.classList.toggle('selected', item === node));
        if (emptyDetail) emptyDetail.hidden = true;
        if (detail) detail.hidden = false;
        const position = root.querySelector('[data-detail-position]');
        const status = root.querySelector('[data-detail-status]');
        if (position) position.textContent = frame + '/' + node.dataset.slot + '/' + node.dataset.port;
        if (status) {
            const state = node.dataset.state || 'inactive';
            status.textContent = state.toUpperCase();
            status.className = 'jn-constellation-status ' + state;
        }
        const stats = { totalOnt: 'totalOnt', online: 'online', offline: 'offline', los: 'los', dyingGasp: 'dyingGasp' };
        Object.entries(stats).forEach(([field, dataset]) => {
            const target = root.querySelector('[data-detail-stat="' + field + '"]');
            if (target) target.textContent = Number(node.dataset[dataset] || 0).toLocaleString('id-ID');
        });
        // The directory row is the server-rendered source of truth for coverage.
        // Read it first so the inspector still works if SVG data attributes are stale.
        const directoryRow = rows.get(key(node.dataset.slot, node.dataset.port));
        const coverageSource = directoryRow || node;
        const branchName = String(coverageSource.dataset.branchName || '').trim();
        const branchCode = String(coverageSource.dataset.branchCode || '').trim();
        const latitude = coverageSource.dataset.branchLatitude;
        const longitude = coverageSource.dataset.branchLongitude;
        const hasBranchCoordinates = latitude !== undefined && latitude !== '' && longitude !== undefined && longitude !== '';
        const branchLocation = hasBranchCoordinates
            ? Number(latitude).toFixed(7) + ', ' + Number(longitude).toFixed(7)
            : 'Koordinat belum tersedia di Billing';
        const oltBranch = branchName
            ? branchName + (branchCode ? ' · ' + branchCode : '') + ' · ' + branchLocation
            : '';
        const coverage = {
            branches: [coverageSource.dataset.coverageBranches, oltBranch ? 'OLT Branch: ' + oltBranch : ''].filter(Boolean).join(' | '),
            cities: coverageSource.dataset.coverageCities,
            kelurahans: coverageSource.dataset.coverageKelurahans,
            areas: coverageSource.dataset.coverageAreas,
            'sub-areas': coverageSource.dataset.coverageSubAreas,
        };
        let visibleCoverage = 0;
        Object.entries(coverage).forEach(([field, value]) => {
            const row = root.querySelector('[data-detail-coverage-row="' + field + '"]');
            const target = root.querySelector('[data-detail-coverage="' + field + '"]');
            const text = String(value || '').trim();
            if (row) row.hidden = text === '';
            if (target) target.textContent = text;
            if (text !== '') visibleCoverage++;
        });
        const coverageEmpty = root.querySelector('[data-detail-coverage-empty]');
        if (coverageEmpty) coverageEmpty.hidden = visibleCoverage > 0;
        const customerCount = root.querySelector('[data-detail-customer-count]');
        if (customerCount) customerCount.textContent = Number(coverageSource.dataset.totalCustomer || 0).toLocaleString('id-ID') + ' pelanggan';
        const row = directoryRow;
        if (row) {
            const link = root.querySelector('.jn-constellation-open-directory');
            if (link) {
                link.href = '#port-directory';
                link.innerHTML = 'Lihat di Port Directory <span>→</span>';
                link.onclick = event => {
                event.preventDefault();
                row.hidden = false;
                row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                row.classList.add('is-topology-focused');
                window.setTimeout(() => row.classList.remove('is-topology-focused'), 1800);
                };
            }
        }
    }

    topologyNodes.forEach(node => {
        node.addEventListener('click', () => selectTopologyNode(node));
        node.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); selectTopologyNode(node); }
        });
    });

    const areaNodes = [...root.querySelectorAll('[data-area-node]')];
    function selectTopologyArea(node) {
        if (!node) return;
        topologyNodes.forEach(item => item.classList.remove('selected'));
        areaNodes.forEach(item => item.classList.toggle('selected', item === node));
        if (emptyDetail) emptyDetail.hidden = true;
        if (detail) detail.hidden = false;
        const position = root.querySelector('[data-detail-position]');
        const status = root.querySelector('[data-detail-status]');
        if (position) position.textContent = 'AREA · ' + node.dataset.areaName;
        if (status) {
            status.textContent = 'CAKUPAN WILAYAH';
            status.className = 'jn-constellation-status online';
        }
        const stats = { totalOnt: '0', online: '0', offline: '0', los: '0', dyingGasp: '0' };
        Object.keys(stats).forEach(field => {
            const target = root.querySelector('[data-detail-stat="' + field + '"]');
            if (target) target.textContent = '—';
        });
        const coverage = {
            branches: '—', cities: '—', kelurahans: '—',
            areas: node.dataset.areaName || '—', 'sub-areas': 'Klik area untuk melihat relasi port.',
        };
        Object.entries(coverage).forEach(([field, value]) => {
            const row = root.querySelector('[data-detail-coverage-row="' + field + '"]');
            const target = root.querySelector('[data-detail-coverage="' + field + '"]');
            if (row) row.hidden = false;
            if (target) target.textContent = value;
        });
        const customerCount = root.querySelector('[data-detail-customer-count]');
        if (customerCount) customerCount.textContent = '';
        const coverageEmpty = root.querySelector('[data-detail-coverage-empty]');
        if (coverageEmpty) coverageEmpty.hidden = true;
        const link = root.querySelector('.jn-constellation-open-directory');
        if (link) {
            link.removeAttribute('href');
            link.textContent = 'Port terhubung: ' + (node.dataset.areaPorts || '—');
        }
    }
    areaNodes.forEach(node => {
        node.addEventListener('click', () => selectTopologyArea(node));
        node.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); selectTopologyArea(node); }
        });
    });

    // Filter directory by port number while keeping every row in the DOM for Reverb updates.
    const slotFilter = root.querySelector('[data-slot-filter]');
    const slotFilterInfo = root.querySelector('[data-slot-filter-info]');
    let selectedSlot = slotFilter?.value || 'all';

    function renderSlotFilter() {
        const allRows = [...rows.values()];
        const visibleRows = allRows.filter(row => selectedSlot === 'all' || Number(row.dataset.slot) === Number(selectedSlot));
        allRows.forEach(row => {
            row.hidden = selectedSlot !== 'all' && Number(row.dataset.slot) !== Number(selectedSlot);
        });
        if (slotFilterInfo) slotFilterInfo.textContent = visibleRows.length.toLocaleString('id-ID') + ' dari ' + allRows.length.toLocaleString('id-ID') + ' port ditampilkan';
    }
    slotFilter?.addEventListener('change', () => { selectedSlot = slotFilter.value || 'all'; renderSlotFilter(); });
    renderSlotFilter();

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
        const coverageFields = {
            coverageBranches: data.branches,
            coverageCities: data.cities,
            coverageKelurahans: data.kelurahans,
            coverageAreas: data.areas,
            coverageSubAreas: data.sub_areas,
            totalCustomer: data.total_customer,
        };
        Object.entries(coverageFields).forEach(([name, value]) => {
            if (value !== undefined) row.dataset[name] = value ?? '';
        });
        setStatus(row, state, false);
        updateTopologyNode(topologyNodes.get(key(row.dataset.slot, row.dataset.port)), data);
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
});
