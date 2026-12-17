<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>JANETA TV</title>
    <style>
        /* Skala mengikuti lebar layar: 1920px = 16px, 3840px = 32px. */
        :root {
            --ink: #0a1224;
            --ink-raised: #111b36;
            --line: #263558;
            --text: #eef2ff;
            --text-dim: #9db0d4;
            --calm: #a9bde3;
            --warn: #f4b942;
            --crit: #ff5a4f;
            --ok: #4fd1a1;
        }
        * { box-sizing: border-box; margin: 0; }
        html { font-size: calc(100vw / 120); background: var(--ink); }
        body {
            width: 100vw; height: 100vh; overflow: hidden; color: var(--text);
            font-family: "Segoe UI Variable Display", "Segoe UI", "Helvetica Neue", Arial, system-ui, sans-serif;
            font-variant-numeric: tabular-nums;
            cursor: none;
            background:
                radial-gradient(60rem 40rem at 30% 55%, #142349 0%, transparent 70%),
                var(--ink);
        }
        body.show-cursor { cursor: default; }
        .shell {
            height: 100vh; display: grid; grid-template-rows: auto 1fr; gap: 1.5rem;
            padding: 1.75rem 2.25rem 2rem; transition: transform 2s ease;
        }

        .bar { display: flex; align-items: flex-end; gap: 4rem; }
        .stat { display: grid; gap: .15rem; }
        .stat-value { font-size: 3.4rem; line-height: 1; font-weight: 650; letter-spacing: -.02em; }
        .stat-label { font-size: 1.3rem; color: var(--text-dim); }
        .stat.crit .stat-value { color: var(--crit); }
        .stat.warn .stat-value { color: var(--warn); }
        .stat.ok .stat-value { color: var(--ok); }
        .bar-end { margin-left: auto; text-align: right; display: grid; gap: .15rem; }
        .clock { font-size: 3.4rem; line-height: 1; font-weight: 300; }
        .link { font-size: 1.3rem; color: var(--text-dim); display: inline-flex; align-items: center; gap: .6rem; justify-content: flex-end; }
        .link i { width: .9rem; height: .9rem; border-radius: 50%; background: var(--ok); display: inline-block; }
        .link.stale { color: var(--warn); }
        .link.stale i { background: var(--warn); border-radius: 0; transform: rotate(45deg) scale(.85); }
        .link.lost { color: var(--crit); }
        .link.lost i { background: var(--crit); border-radius: 0; }

        .stage { min-height: 0; display: grid; grid-template-columns: minmax(0, 1fr) 34rem; gap: 2rem; }
        .sky { min-width: 0; min-height: 0; position: relative; }
        .sky svg { width: 100%; height: 100%; display: block; }
        .sky-note { position: absolute; left: .5rem; bottom: .25rem; font-size: 1.3rem; color: var(--text-dim); }

        .line { stroke: var(--line); stroke-width: 1.4; opacity: .7; transition: stroke .6s, opacity .6s; }
        .line.lit { stroke: var(--text-dim); opacity: 1; stroke-width: 2.4; }
        .star { cursor: pointer; outline: none; }
        .star .shape { transition: opacity .6s; }
        .star:focus .shape, .star.selected .shape { stroke: #ffffff; stroke-width: 4; }
        .star .tag { font-size: 21px; font-weight: 650; fill: var(--text); paint-order: stroke; stroke: var(--ink); stroke-width: 5px; stroke-linejoin: round; pointer-events: none; }
        .star .tag-n { font-size: 16px; font-weight: 500; fill: var(--text-dim); }
        .star.calm { color: var(--calm); }
        .star.warn { color: var(--warn); }
        .star.crit { color: var(--crit); }
        .star .shape { fill: currentColor; }
        .star.dim { opacity: .28; }
        .star .halo { fill: none; stroke-width: 3; transform-box: fill-box; transform-origin: center; }
        .star.warn .halo { stroke: var(--warn); }
        .star.crit .halo { stroke: var(--crit); animation: pulse 2.4s ease-out infinite; }
        .star .tag {
            font-size: 32px; font-weight: 600; fill: var(--text);
            paint-order: stroke; stroke: var(--ink); stroke-width: 7px; stroke-linejoin: round;
        }
        .star .tag-n { font-size: 26px; font-weight: 500; fill: var(--text-dim); }
        .star.spot .shape { filter: drop-shadow(0 0 14px currentColor); }
        @keyframes pulse { 0% { transform: scale(1); opacity: .9; } 100% { transform: scale(2.6); opacity: 0; } }

        .panel { display: grid; grid-template-rows: auto 1fr; gap: 1rem; min-height: 0; }
        .panel-title { font-size: 1.6rem; font-weight: 600; color: var(--text-dim); }
        .rows { display: grid; gap: .9rem; align-content: start; min-height: 0; }
        .row {
            display: grid; grid-template-columns: auto 1fr; gap: .4rem 1.1rem; align-items: center;
            padding: 1.05rem 1.3rem; background: var(--ink-raised); border-left: .55rem solid var(--warn);
            border-radius: .5rem; transition: opacity .6s, background .6s;
        }
        .row.crit { border-left-color: var(--crit); }
        .row.dim { opacity: .45; }
        .row.spot { background: #1a2850; }
        .row-pos { font-size: 2.1rem; font-weight: 650; }
        .row-badge { justify-self: end; font-size: 1.4rem; font-weight: 700; color: var(--ink); background: var(--warn); padding: .1rem .7rem; border-radius: .3rem; }
        .row.crit .row-badge { background: var(--crit); }
        .row-olt, .row-detail { grid-column: 1 / -1; }
        .row-olt { font-size: 1.4rem; color: var(--text-dim); }
        .row-detail { font-size: 1.5rem; line-height: 1.3; }
        .row-detail b { font-weight: 650; }
        .more { font-size: 1.5rem; color: var(--text-dim); padding: .2rem 1.3rem; }
        .calm { align-self: center; padding: 1.5rem 0; display: grid; gap: .6rem; }
        .calm strong { font-size: 2.6rem; font-weight: 600; color: var(--ok); }
        .calm span { font-size: 1.5rem; color: var(--text-dim); }

        @media (prefers-reduced-motion: reduce) {
            .star.crit .halo { animation: none; opacity: .8; transform: scale(1.7); }
            .shell { transition: none; }
        }
    </style>
</head>
<body>
<div class="shell" id="shell">
    <header class="bar">
        <div class="stat" id="stat-online"><span class="stat-value">–</span><span class="stat-label">ONT online</span></div>
        <div class="stat" id="stat-issue"><span class="stat-value">–</span><span class="stat-label">port bermasalah</span></div>
        <div class="stat" id="stat-incident"><span class="stat-value">–</span><span class="stat-label">incident aktif</span></div>
        <div class="bar-end">
            <span class="clock" id="clock">--:--</span>
            <span class="link" id="link"><i></i><span id="link-text">Menghubungkan</span></span>
        </div>
    </header>
    <main class="stage">
        <section class="sky"><svg id="sky" viewBox="0 0 1200 760" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Peta area"></svg><div class="sky-note" id="sky-note"></div></section>
        <aside class="panel">
            <h1 class="panel-title" id="panel-title">Port bermasalah</h1>
            <div class="rows" id="rows"></div>
        </aside>
    </main>
</div>

<script>
    window.TV = {
        url: @json($summaryUrl),
        refresh: @json($refreshSeconds),
        spotlight: @json($spotlightSeconds),
        initial: @json($snapshot),
    };
</script>
@verbatim
<script>
(() => {
    const NS = 'http://www.w3.org/2000/svg';
    const sky = document.getElementById('sky');
    const rowsEl = document.getElementById('rows');
    const W = 1200, H = 760, PAD_X = 90, PAD_Y = 70;
    let data = null, stars = [], spotIndex = 0, lastOk = 0, failures = 0;

    const n = (v) => Number(v || 0).toLocaleString('id-ID');
    const el = (tag, attrs = {}, parent) => {
        const node = document.createElementNS(NS, tag);
        Object.entries(attrs).forEach(([k, v]) => node.setAttribute(k, v));
        if (parent) parent.appendChild(node);
        return node;
    };
    const h = (tag, cls, text) => {
        const node = document.createElement(tag);
        if (cls) node.className = cls;
        if (text !== undefined) node.textContent = text;
        return node;
    };

    /* Posisi bintang ditentukan nama area (bukan urutan severity) supaya tidak melompat saat status berubah. */
    function layout(areas) {
        const sorted = [...areas].sort((a, b) => a.name.localeCompare(b.name, 'id'));
        const total = sorted.length;
        const golden = 2.399963;
        const rx = (W - PAD_X * 2) / 2, ry = (H - PAD_Y * 2) / 2;
        return sorted.map((area, i) => {
            const r = Math.sqrt((i + 0.5) / total);
            const t = i * golden;
            return { ...area, x: W / 2 + Math.cos(t) * r * rx, y: H / 2 + Math.sin(t) * r * ry };
        });
    }

    function edges(points) {
        const seen = new Set(), out = [];
        points.forEach((p, i) => {
            points
                .map((q, j) => ({ j, d: i === j ? Infinity : (p.x - q.x) ** 2 + (p.y - q.y) ** 2 }))
                .sort((a, b) => a.d - b.d).slice(0, 2)
                .forEach(({ j }) => {
                    const key = i < j ? i + '-' + j : j + '-' + i;
                    if (!seen.has(key)) { seen.add(key); out.push([i, j]); }
                });
        });
        return out;
    }

    const radius = (ont, max) => 9 + 15 * Math.sqrt(Math.max(0, ont) / Math.max(1, max));

    /* Bentuk membawa status selain warna: lingkaran = normal, belah ketupat = waspada, bintang runcing = kritis. */
    function shapeFor(sev, r) {
        if (sev === 2) {
            const pts = [];
            for (let k = 0; k < 16; k++) {
                const a = (Math.PI * 2 * k) / 16 - Math.PI / 2, rr = k % 2 ? r * 0.55 : r * 1.35;
                pts.push((Math.cos(a) * rr).toFixed(1) + ',' + (Math.sin(a) * rr).toFixed(1));
            }
            return ['polygon', { points: pts.join(' ') }];
        }
        if (sev === 1) {
            const q = r * 1.2;
            return ['polygon', { points: `0,${-q} ${q},0 0,${q} ${-q},0` }];
        }
        return ['circle', { r: r * 0.7 }];
    }

    function drawSky() {
        sky.replaceChildren();
        const note = document.getElementById('sky-note');
        const areas = data.areas || [];
        if (!areas.length) { stars = []; note.textContent = 'Belum ada area terpetakan'; return; }

        const pts = layout(areas);
        const max = Math.max(...pts.map(p => p.ont), 1);
        const lines = el('g', {}, sky);
        edges(pts).forEach(([a, b]) => {
            const line = el('line', { x1: pts[a].x, y1: pts[a].y, x2: pts[b].x, y2: pts[b].y, class: 'line' }, lines);
            pts[a].lines = (pts[a].lines || []).concat(line);
            pts[b].lines = (pts[b].lines || []).concat(line);
        });

        stars = pts.map((p) => {
            const cls = p.severity === 2 ? 'crit' : p.severity === 1 ? 'warn' : 'calm';
            const g = el('g', { class: 'star ' + cls, transform: `translate(${p.x.toFixed(1)} ${p.y.toFixed(1)})`, role: 'button', tabindex: '0', 'aria-label': `Detail area ${p.name}` }, sky);
            g.addEventListener('click', () => showArea(p));
            g.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); showArea(p); } });
            const r = radius(p.ont, max);
            if (p.severity > 0) el('circle', { r: r * 1.3, class: 'halo' }, g);
            const [tag, attrs] = shapeFor(p.severity, r);
            el(tag, { ...attrs, class: 'shape' }, g);
            const right = p.x < W * 0.62;
            const label = el('text', { x: right ? r * 1.55 : -r * 1.55, y: 7, 'text-anchor': right ? 'start' : 'end', class: 'tag' }, g);
            label.textContent = p.name;
            const sub = el('tspan', { x: right ? r * 1.55 : -r * 1.55, dy: 20, class: 'tag-n' });
            sub.textContent = `${n(p.ont)} ONT · ${n(p.ports || 0)} port`;
            label.appendChild(sub);
            return { ...p, g };
        });

        const hidden = data.summary.areas_hidden;
        note.textContent = hidden > 0 ? `+${n(hidden)} area sehat tidak ditampilkan` : '';
    }

    function showArea(area) {
        stars.forEach((star) => star.g.classList.toggle('selected', star.name === area.name));
        const title = document.getElementById('panel-title');
        title.textContent = area.name;
        rowsEl.replaceChildren();
        const card = h('div', 'calm');
        const status = area.severity === 2 ? 'KRITIS' : area.severity === 1 ? 'WASPADA' : 'NORMAL';
        const statusColor = area.severity === 2 ? 'var(--crit)' : area.severity === 1 ? 'var(--warn)' : 'var(--ok)';
        const heading = h('strong', '', status);
        heading.style.color = statusColor;
        card.append(heading, h('span', '', n(area.ont) + ' ONT terpetakan'), h('span', '', n(area.ports || 0) + ' port melayani area ini'), h('span', '', n(area.ports_issue || 0) + ' port bermasalah'));
        const subAreas = area.sub_areas || [];
        card.append(h('span', '', subAreas.length ? 'Sub-area: ' + subAreas.join(', ') : 'Belum ada sub-area tercatat'));
        const olts = area.olts || [];
        card.append(h('span', '', olts.length ? 'OLT: ' + olts.join(', ') : 'OLT tidak tersedia'));
        rowsEl.appendChild(card);
        document.getElementById('panel-title').textContent = 'Detail Area · ' + area.name;
    }

    function drawRows() {
        rowsEl.replaceChildren();
        const issues = data.issues || [];
        const title = document.getElementById('panel-title');
        if (!issues.length) {
            title.textContent = 'Status jaringan';
            const calm = h('div', 'calm');
            calm.append(h('strong', '', 'Semua port normal'), h('span', '', 'Tidak ada LOS massal atau port mati'));
            rowsEl.appendChild(calm);
            return;
        }
        title.textContent = 'Port bermasalah';
        issues.forEach((issue) => {
            const row = h('div', 'row ' + (issue.severity === 2 ? 'crit' : 'warn'));
            row.append(h('span', 'row-pos', issue.position), h('span', 'row-badge', issue.label), h('span', 'row-olt', issue.olt));
            const detail = h('div', 'row-detail');
            const b = h('b', '', n(issue.offline) + ' dari ' + n(issue.total_ont) + ' ONT offline');
            detail.appendChild(b);
            const where = (issue.areas || []).join(', ');
            if (where) detail.appendChild(document.createTextNode(' di ' + where + (issue.areas_more ? ' +' + issue.areas_more : '')));
            row.appendChild(detail);
            rowsEl.appendChild(row);
        });
        const rest = data.issues_total - issues.length;
        if (rest > 0) rowsEl.appendChild(h('div', 'more', '+' + n(rest) + ' port lainnya'));
    }

    function drawStats() {
        const s = data.summary;
        const set = (id, value, cls) => {
            const box = document.getElementById(id);
            box.querySelector('.stat-value').textContent = value;
            box.className = 'stat ' + cls;
        };
        const pct = s.ont_total ? (s.ont_online / s.ont_total * 100) : 0;
        set('stat-online', n(s.ont_online) + ' / ' + n(s.ont_total), pct >= 90 ? 'ok' : pct >= 75 ? 'warn' : 'crit');
        set('stat-issue', n(s.ports_issue), s.ports_critical > 0 ? 'crit' : s.ports_issue > 0 ? 'warn' : 'ok');
        set('stat-incident', n(s.incidents_active), s.incidents_active > 0 ? 'crit' : 'ok');
    }

    /* Spotlight: sorot satu masalah bergantian; area lain meredup. Tidak perlu klik. */
    function spotlight() {
        const issues = data ? (data.issues || []) : [];
        const rows = [...rowsEl.querySelectorAll('.row')];
        stars.forEach(s => { s.g.classList.remove('dim', 'spot'); (s.lines || []).forEach(l => l.classList.remove('lit')); });
        rows.forEach(r => r.classList.remove('dim', 'spot'));
        if (!issues.length) return;

        spotIndex = spotIndex % issues.length;
        const names = new Set(issues[spotIndex].areas || []);
        rows.forEach((r, i) => r.classList.add(i === spotIndex ? 'spot' : 'dim'));
        if (!names.size) return; /* port belum terpetakan ke area: jangan redupkan seluruh peta */
        stars.forEach((s) => {
            const hit = names.has(s.name);
            s.g.classList.add(hit ? 'spot' : 'dim');
            if (hit) (s.lines || []).forEach(l => l.classList.add('lit'));
        });
    }

    function render(next) {
        data = next;
        drawStats(); drawSky(); drawRows(); spotlight();
        updateLink();
    }

    function updateLink() {
        const link = document.getElementById('link'), text = document.getElementById('link-text');
        const age = (Date.now() - lastOk) / 1000;
        let state = 'ok', label = 'Data langsung';
        if (failures >= 3 || age > window.TV.refresh * 6) { state = 'lost'; label = 'Koneksi terputus'; }
        else if (data && data.summary.stale) { state = 'stale'; label = 'Data scraper tertunda'; }
        link.className = 'link ' + (state === 'ok' ? '' : state);
        text.textContent = label;
    }

    async function poll() {
        try {
            const res = await fetch(window.TV.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (res.status === 401 || res.status === 419) { location.reload(); return; }
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const next = await res.json();
            failures = 0; lastOk = Date.now();
            render(next);
        } catch (e) {
            failures++;
            updateLink(); /* tampilan terakhir tetap dipertahankan */
        }
    }

    function tickClock() {
        const d = new Date();
        document.getElementById('clock').textContent = d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false }).replace('.', ':');
    }

    /* Perangkat TV: kursor sembunyi, layar tetap nyala, posisi digeser sedikit agar aman dari burn-in. */
    let cursorTimer;
    window.addEventListener('mousemove', () => {
        document.body.classList.add('show-cursor');
        clearTimeout(cursorTimer);
        cursorTimer = setTimeout(() => document.body.classList.remove('show-cursor'), 2500);
    });
    window.addEventListener('keydown', (e) => {
        if (e.key.toLowerCase() === 'f') {
            if (document.fullscreenElement) document.exitFullscreen(); else document.documentElement.requestFullscreen?.();
        }
    });
    async function keepAwake() {
        try { if ('wakeLock' in navigator) await navigator.wakeLock.request('screen'); } catch (e) { /* TV tanpa dukungan: abaikan */ }
    }
    document.addEventListener('visibilitychange', () => { if (!document.hidden) keepAwake(); });
    const shell = document.getElementById('shell');
    setInterval(() => {
        const dx = Math.round((Math.random() - .5) * 16), dy = Math.round((Math.random() - .5) * 16);
        shell.style.transform = `translate(${dx}px, ${dy}px)`;
    }, 60000);

    lastOk = Date.now(); render(window.TV.initial);
    tickClock(); keepAwake();
    setInterval(tickClock, 1000);
    setInterval(poll, window.TV.refresh * 1000);
    setInterval(() => { spotIndex++; spotlight(); }, window.TV.spotlight * 1000);
    setInterval(updateLink, 5000);
})();
</script>
@endverbatim
</body>
</html>
