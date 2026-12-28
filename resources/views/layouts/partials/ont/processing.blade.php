{{-- ONT Processing --}}
@php
    // Resolve the theme here as well: this partial can be rendered from async lookup views.
    $processingThemeSettings = json_decode(\\Illuminate\\Support\\Facades\\DB::table('user_dashboard_preferences')->where('user_id', auth()->id())->value('settings') ?? '{}', true) ?: [];
    $processingUiTheme = ($processingThemeSettings['ui_theme'] ?? ($activeUiTheme ?? 'default')) === 'naruto' ? 'naruto' : 'default';
@endphp

<div
    id="processingApp"
    class="ont-processing mx-auto w-full"
    data-request-id="{{ $request->uuid }}"
    data-status-url="{{ route('api.v1.ont.request-status', $request->uuid) }}"
    data-result-url="{{ route('api.v1.ont.result', $request->uuid) }}"
    data-channel-user="{{ auth()->id() }}"
    data-created-ms="{{ $request->created_at ? $request->created_at->timestamp * 1000 : '' }}"
>
    <div class="ont-processing__top">
        <span id="pillWrap" class="ont-processing__pill" data-tone="amber">
            <span class="ont-processing__pill-dot" aria-hidden="true"></span>
            <span id="pillText">SENDING</span>
        </span>

        @include('layouts.partials.realtime-status')
    </div>

    <section class="ont-processing__stage" aria-live="polite">
        @if($processingUiTheme === 'naruto')
            {{-- Gunakan runner/video/chakra yang sama dengan global Naruto loader. --}}
            <div id="videoWrap" class="jn-loader-runner ont-processing__video-wrap--naruto">
                <video
                    id="processingVideo"
                    class="jn-loader-naruto"
                    autoplay
                    muted
                    loop
                    playsinline
                    preload="auto"
                    disablepictureinpicture
                    aria-label="Animasi Naruto JANETA"
                >
                    <source src="{{ asset('videos/naruto-run-loader.mp4') }}?v=2" type="video/mp4">
                </video>
                <span class="jn-loader-chakra" aria-hidden="true"></span>
                <div id="processingVideoFallback" class="ont-processing__video-fallback" hidden>
                    <i data-lucide="loader-circle" class="h-8 w-8"></i>
                    <span>Memproses permintaan…</span>
                </div>
            </div>
        @else
            <div id="videoWrap" class="ont-processing__video-wrap">
                <video
                    id="processingVideo"
                    class="ont-processing__video"
                    autoplay
                    muted
                    loop
                    playsinline
                    preload="metadata"
                    disablepictureinpicture
                    aria-label="Animasi loading JANETA"
                >
                    <source src="{{ asset('videos/jangkau-loading.mp4') }}" type="video/mp4">
                </video>
                <div id="processingVideoFallback" class="ont-processing__video-fallback" hidden>
                    <i data-lucide="loader-circle" class="h-8 w-8"></i>
                    <span>Memproses permintaan…</span>
                </div>
            </div>
        @endif

        <h2 id="stageTitle" class="ont-processing__title">Mengirim request ke JANETA</h2>
        <p id="stageMessage" class="ont-processing__message">Request sedang dikirim dan divalidasi.</p>
        <p id="hintText" class="ont-processing__hint">Menghubungi JANETA…</p>
    </section>

    {{-- Satu indikator progres: 4 segmen tipis + satu baris info --}}
    <div class="ont-processing__progress" id="pipeline" role="progressbar" aria-valuemin="1" aria-valuemax="4" aria-valuenow="1">
        <div class="ont-processing__track">
            <span data-node data-state="active"></span>
            <span data-node data-state="pending"></span>
            <span data-node data-state="pending"></span>
            <span data-node data-state="pending"></span>
        </div>
        <div class="ont-processing__progress-info">
            <span id="progressLabel">Tahap 1 dari 4 · Kirim request</span>
            <span id="progressTime" class="ont-processing__progress-time">0.0s</span>
        </div>
    </div>

    <div class="ont-processing__request">
        <span class="ont-processing__request-label">Request ID</span>
        <span id="requestIdText" class="ont-processing__request-id">{{ $request->uuid }}</span>
        <button type="button" id="copyId" class="ont-processing__copy">
            <i data-lucide="copy" class="h-3.5 w-3.5"></i>
            <span id="copyLabel">Salin ID</span>
        </button>
    </div>

    <div id="errorPanel" class="ont-processing__error" hidden role="alert">
        <h3 class="ont-processing__error-title">
            <i data-lucide="alert-circle" class="h-4 w-4"></i>
            Request gagal diproses
        </h3>
        <p id="errorMessage" class="ont-processing__error-message"></p>

        <p class="ont-processing__error-help">
            Salin informasi laporan lalu kirim ke administrator JANETA untuk diperiksa.
        </p>

        <div class="ont-processing__error-actions">
            <button type="button" id="copyErrorInfo" class="ont-processing__error-copy">
                <i data-lucide="copy" class="h-3.5 w-3.5"></i>
                <span id="copyErrorLabel">Salin informasi</span>
            </button>
            <a href="{{ route('dashboard') }}" class="ont-processing__back">
                <i data-lucide="arrow-left" class="h-3.5 w-3.5"></i>
                Kembali ke dashboard
            </a>
        </div>
    </div>
</div>


<style>
    :root[data-theme="dark"] #processingApp.ont-processing {
        --op-success:#4cd286;
        --op-success-border:rgba(47,191,113,.30);
        --op-warning:#e0b155;
        --op-warning-border:rgba(224,177,85,.30);
        --op-danger:#f08a8a;
        --op-danger-border:rgba(229,96,92,.30);
    }

    :root[data-theme="light"] #processingApp.ont-processing {
        --op-success:#087443;
        --op-success-border:#b8dec7;
        --op-warning:#946200;
        --op-warning-border:#f2d58a;
        --op-danger:#b42335;
        --op-danger-border:#f3c5cb;
    }

    /* Tanpa card: tidak ada background, border, maupun shadow di wrapper */
    #processingApp.ont-processing {
        --op-border:var(--jn-border);
        --op-text:var(--jn-text-strong);
        --op-muted:var(--jn-text-muted);
        --op-primary:var(--jn-primary);
        --op-success:var(--jn-ok);
        --op-success-border:var(--jn-ok-border);
        --op-warning:var(--jn-warn);
        --op-warning-border:var(--jn-warn-border);
        --op-danger:var(--jn-danger);
        --op-danger-border:var(--jn-danger-border);

        width:100%;
        max-width:560px;
        margin:clamp(20px,6vh,64px) auto;
        padding:0 20px;
        color:var(--op-text);
        background:transparent;
    }

    /* ---------- top ---------- */
    .ont-processing__top {
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        justify-content:center;
        gap:14px;
        font-size:11px;
    }

    .ont-processing__pill {
        display:inline-flex;
        align-items:center;
        gap:7px;
        color:var(--op-warning);
        font-size:11px;
        font-weight:650;
        letter-spacing:.06em;
        white-space:nowrap;
    }

    .ont-processing__pill-dot {
        width:7px;
        height:7px;
        border-radius:50%;
        background:currentColor;
        animation:op-pulse 1.8s ease-in-out infinite;
    }

    .ont-processing__pill[data-tone="blue"]  { color:var(--op-primary); }
    .ont-processing__pill[data-tone="green"],
    .ont-processing__pill[data-tone="done"]  { color:var(--op-success); }
    .ont-processing__pill[data-tone="red"]   { color:var(--op-danger); }
    .ont-processing__pill[data-tone="done"] .ont-processing__pill-dot,
    .ont-processing__pill[data-tone="red"] .ont-processing__pill-dot { animation:none; }

    .ont-processing__operation {
        color:var(--op-muted);
        font-size:11px;
        letter-spacing:.04em;
    }

    /* ---------- stage ---------- */
    .ont-processing__stage {
        display:flex;
        flex-direction:column;
        align-items:center;
        padding:clamp(8px,3vh,28px) 0 8px;
        text-align:center;
    }

    /*
      Video menyatu dengan latar halaman:
      - JS mengambil warna piksel pojok video lalu memakainya di sini (--op-video-bg)
      - tepi dilunturkan dengan mask supaya tidak ada garis batas
    */
    .ont-processing__video-wrap {
        position:relative;
        display:flex;
        width:min(320px,76vw);
        aspect-ratio:16/10;
        align-items:center;
        justify-content:center;
        margin-bottom:6px;
        background:var(--op-video-bg,transparent);
        -webkit-mask-image:radial-gradient(ellipse 70% 70% at 50% 50%,#000 55%,transparent 100%);
                mask-image:radial-gradient(ellipse 70% 70% at 50% 50%,#000 55%,transparent 100%);
    }

    /*
      Blend harus di wrapper, bukan di <video>: wrapper punya mask sehingga
      jadi stacking context sendiri, dan blend di dalamnya hanya "melihat"
      wrapper yang transparan (bukan latar halaman), jadi tidak ada efek.
    */
    .ont-processing__video-wrap[data-blend="multiply"] { mix-blend-mode:multiply; }
    .ont-processing__video-wrap[data-blend="screen"]   { mix-blend-mode:screen; }
    .ont-processing__video-wrap[data-blend="invert"]   {
        mix-blend-mode:screen;
        filter:invert(1) hue-rotate(180deg);
    }

    .ont-processing__video {
        display:block;
        width:30%;
        height:30%;
        object-fit:contain;
        border:0;
        outline:0;
        background:transparent;
    }

    /* ONT lookup reuses the exact runner/video/chakra classes from global Naruto loader. */
    :root[data-ui-theme="naruto"] #processingApp .ont-processing__video-wrap--naruto {
        width:min(390px,76vw);
        height:clamp(130px,28vw,205px);
        min-height:130px;
        margin:0 auto 8px;
        overflow:visible;
        background:transparent;
        filter:none;
        border-radius:0;
    }
    :root[data-ui-theme="naruto"] #processingApp .ont-processing__video-wrap--naruto .jn-loader-naruto {
        width:100%;
        height:100%;
        object-fit:contain;
    }
    :root[data-ui-theme="naruto"] #processingApp .ont-processing__video-wrap--naruto .jn-loader-chakra {
        bottom:13%;
    }
    :root[data-ui-theme="naruto"] #processingApp .ont-processing__title {
        color:#ffb27a;
        font-family:'Bangers','Impact',fantasy;
        letter-spacing:.08em;
        text-shadow:0 0 18px rgba(240,100,45,.28);
    }
    :root[data-ui-theme="naruto"] #processingApp .ont-processing__hint {
        color:#ff8755;
    }

    .ont-processing__video-fallback {
        display:flex;
        flex-direction:column;
        align-items:center;
        justify-content:center;
        gap:9px;
        color:var(--op-muted);
        font-size:12px;
    }

    .ont-processing__title {
        margin:0;
        color:var(--op-text);
        font-size:clamp(19px,2.6vw,23px);
        font-weight:650;
        letter-spacing:-.02em;
        line-height:1.3;
    }

    .ont-processing__message {
        max-width:440px;
        margin:8px 0 0;
        color:var(--op-muted);
        font-size:13px;
        line-height:1.7;
    }

    .ont-processing__hint {
        min-height:18px;
        margin:10px 0 0;
        color:var(--op-primary);
        font-size:12px;
        line-height:1.5;
    }

    /* ---------- progress (satu indikator) ---------- */
    .ont-processing__progress { margin-top:26px; }

    .ont-processing__track {
        display:grid;
        grid-template-columns:repeat(4,1fr);
        gap:6px;
    }

    .ont-processing__track > span {
        height:3px;
        border-radius:3px;
        background:var(--op-border);
        transition:background-color .4s ease;
    }

    .ont-processing__track > span[data-state="done"]   { background:var(--op-primary); }
    .ont-processing__track > span[data-state="active"] {
        background:var(--op-primary);
        animation:op-fade 1.6s ease-in-out infinite;
    }
    .ont-processing__track > span[data-state="failed"] { background:var(--op-danger); }

    .ont-processing__progress[data-finished="1"] .ont-processing__track > span { background:var(--op-success); animation:none; }

    .ont-processing__progress-info {
        display:flex;
        align-items:baseline;
        justify-content:space-between;
        gap:12px;
        margin-top:10px;
        color:var(--op-muted);
        font-size:12px;
    }

    .ont-processing__progress-time {
        font-variant-numeric:tabular-nums;
        white-space:nowrap;
    }

    /* ---------- request id (teks biasa, bukan card) ---------- */
    .ont-processing__request {
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        justify-content:center;
        gap:6px 10px;
        margin-top:34px;
        color:var(--op-muted);
        font-size:11px;
    }

    .ont-processing__request-id {
        overflow-wrap:anywhere;
        color:var(--op-text);
        font-family:ui-monospace,SFMono-Regular,Menlo,monospace;
        font-size:11px;
    }

    .ont-processing__copy,
    .ont-processing__error-copy {
        display:inline-flex;
        align-items:center;
        gap:6px;
        padding:2px 0;
        border:0;
        color:var(--op-muted);
        background:none;
        font-size:11px;
        font-weight:600;
        cursor:pointer;
    }

    .ont-processing__copy:hover,
    .ont-processing__error-copy:hover { color:var(--op-primary); }

    .ont-processing__copy:focus-visible,
    .ont-processing__error-copy:focus-visible,
    .ont-processing__back:focus-visible {
        outline:2px solid var(--op-primary);
        outline-offset:3px;
        border-radius:4px;
    }

    /* ---------- error (garis atas saja, tanpa kotak) ---------- */
    .ont-processing__error {
        margin-top:28px;
        padding-top:20px;
        border-top:1px solid var(--op-danger-border);
        text-align:center;
    }

    .ont-processing__error[hidden],
    .ont-processing__video-fallback[hidden] { display:none!important; }

    .ont-processing__error-title {
        display:inline-flex;
        align-items:center;
        gap:7px;
        margin:0;
        color:var(--op-danger);
        font-size:13px;
        font-weight:650;
    }

    .ont-processing__error-message {
        margin:8px auto 0;
        max-width:460px;
        color:var(--op-text);
        font-size:12px;
        line-height:1.7;
        overflow-wrap:anywhere;
    }

    .ont-processing__error-help {
        margin:10px auto 0;
        max-width:420px;
        color:var(--op-muted);
        font-size:11px;
        line-height:1.7;
    }

    .ont-processing__error-actions {
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        justify-content:center;
        gap:8px 22px;
        margin-top:14px;
    }

    .ont-processing__error-copy { color:var(--op-danger); }

    .ont-processing__back {
        display:inline-flex;
        align-items:center;
        gap:6px;
        color:var(--op-muted);
        font-size:11px;
        font-weight:600;
    }

    .ont-processing__back:hover { color:var(--op-text); text-decoration:underline; }

    @keyframes op-pulse { 0%,100% { opacity:1; } 50% { opacity:.35; } }
    @keyframes op-fade  { 0%,100% { opacity:1; } 50% { opacity:.45; } }

    @media(max-width:600px) {
        #processingApp.ont-processing { margin:12px auto; padding:0 16px; }
        .ont-processing__progress { margin-top:20px; }
        .ont-processing__request { margin-top:26px; }
    }

    @media(prefers-reduced-motion:reduce) {
        #processingApp *,
        #processingApp *::before,
        #processingApp *::after {
            scroll-behavior:auto!important;
            animation:none!important;
            transition:none!important;
        }
    }
</style>

<script>
    (() => {
        'use strict';

        const root = document.getElementById('processingApp');

        if (!root || root.dataset.initialized === '1') return;

        root.dataset.initialized = '1';

        const $ = id => document.getElementById(id);

        const requestId = root.dataset.requestId;
        const statusUrl = root.dataset.statusUrl;
        const resultUrl = root.dataset.resultUrl;
        const userId = root.dataset.channelUser;

        const nodes = [...root.querySelectorAll('[data-node]')];

        const el = {
            title: $('stageTitle'),
            message: $('stageMessage'),
            hint: $('hintText'),
            pill: $('pillWrap'),
            pillText: $('pillText'),
            video: $('processingVideo'),
            videoWrap: $('videoWrap'),
            videoFallback: $('processingVideoFallback'),
            progress: $('pipeline'),
            progressLabel: $('progressLabel'),
            progressTime: $('progressTime'),
            errorPanel: $('errorPanel'),
            errorMessage: $('errorMessage'),
            copyId: $('copyId'),
            copyLabel: $('copyLabel'),
            copyError: $('copyErrorInfo'),
            copyErrorLabel: $('copyErrorLabel'),
        };


        const STAGES = [
            {
                key: 'Kirim',
                tone: 'amber',
                pill: 'SENDING',
                label: 'Kirim request',
                title: 'Mengirim request ke JANETA',
                msg: 'Request sedang dikirim dan divalidasi.',
                hints: [
                    'Menghubungi JANETA…',
                    'Memvalidasi request…'
                ],
            },
            {
                key: 'Antrean',
                tone: 'amber',
                pill: 'QUEUED',
                label: 'Antrean JANETA',
                title: 'Request masuk antrean',
                msg: 'JANETA sudah menerima request Anda dan menunggu giliran diproses oleh OLT.',
                hints: [
                    'Request tersimpan di antrean JANETA',
                    'Menunggu worker mengambil request…'
                ],
            },
            {
                key: 'Proses OLT',
                tone: 'blue',
                pill: 'RUNNING',
                label: 'Proses di OLT',
                title: 'OLT sedang memproses',
                msg: 'Perintah sedang dijalankan di perangkat. Hasil akan ditampilkan otomatis.',
                hints: [
                    'Perintah dikirim ke OLT',
                    'Menunggu respons perangkat…',
                    'Membaca data dari OLT…'
                ],
            },
            {
                key: 'Hasil',
                tone: 'green',
                pill: 'DONE',
                label: 'Menyiapkan hasil',
                title: 'Request selesai',
                msg: 'Data berhasil diterima. Membuka hasil…',
                hints: [
                    'Menyiapkan hasil…'
                ],
            }
        ];

        let stage = 0;
        let target = 0;

        let ready = false;
        let finished = false;
        let failed = false;
        let redirected = false;

        let hintIndex = 0;

        let pollTimer = null;
        let hintTimer = null;
        let redirectTimer = null;
        let clockTimer = null;

        let channel = null;
        let reverbConnected = false;
        let fallbackActive = false;
        let pollRunning = false;

        const t0 = Date.now();
        const created = Number(root.dataset.createdMs);

        const startedAt =
            created &&
            Math.abs(t0 - created) < 6 * 3600 * 1000 &&
            created <= t0
                ? created
                : t0;

        let endedAt = null;

        const enteredAt = [t0];
        const spent = [];
        const marks = {}; // waktu masuk stage dari server: {1: ms, 2: ms, 3: ms}

        const toMs = v => {
            const n = v ? Date.parse(v) : NaN;
            return Number.isFinite(n) ? n : null;
        };

        function readMarks(json) {
            const d = json?.data ?? json ?? {};
            const q = toMs(d.queued_at ?? d.created_at);
            const s = toMs(d.started_at);
            const c = toMs(d.completed_at ?? d.finished_at);

            if (q && !marks[1]) marks[1] = q;
            if (s && !marks[2]) marks[2] = s;
            if (c && !marks[3]) marks[3] = c;
        }

        function durationOf(i) {
            const begin = i === 0 ? startedAt : (marks[i] ?? enteredAt[i]);
            const end   = marks[i + 1] ?? enteredAt[i + 1] ?? Date.now();
            return Number.isFinite(begin) && Number.isFinite(end)
                ? Math.max(0, end - begin)
                : 0;
        }

        const secs = ms => {

            if (!Number.isFinite(ms) || ms < 0) {
                ms = 0;
            }

            return (
                ms < 10000
                    ? (ms / 1000).toFixed(1)
                    : Math.round(ms / 1000)
            ) + 's';
        };


        // --------------------------------------------------
        // HELPERS
        // --------------------------------------------------

        function log(message) {
            console.log(`[JANETA] ${message}`);
        }

        function setText(element, value) {
            if (element && element.textContent !== value) {
                element.textContent = value;
            }
        }

        function setCopy(title, message) {
            setText(el.title, title);
            setText(el.message, message);
        }


        // --------------------------------------------------
        // VIDEO BLEND
        // Ambil warna piksel pojok video, lalu samakan dengan latar
        // halaman supaya video terlihat menyatu tanpa kotak.
        // --------------------------------------------------

        function luminance(r, g, b) {
            return (0.2126 * r + 0.7152 * g + 0.0722 * b) / 255;
        }

        function blendVideo() {
            const video = el.video;
            const wrap = el.videoWrap;

            if (!video || !wrap || !video.videoWidth) return;

            const isDark = document.documentElement.dataset.theme === 'dark';

            try {
                const canvas = document.createElement('canvas');
                canvas.width = 8;
                canvas.height = 8;

                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                ctx.drawImage(video, 0, 0, 8, 8);

                const [r, g, b] = ctx.getImageData(0, 0, 1, 1).data;
                const lum = luminance(r, g, b);

                if (lum > 0.85 && !isDark) {
                    wrap.dataset.blend = 'multiply';       // latar putih hilang di tema terang
                } else if (lum > 0.85 && isDark) {
                    wrap.dataset.blend = 'invert';         // putih dibalik jadi hitam, lalu hilang di tema gelap
                } else if (lum < 0.15 && isDark) {
                    wrap.dataset.blend = 'screen';         // latar hitam hilang di tema gelap
                } else {
                    wrap.style.setProperty('--op-video-bg', `rgb(${r}, ${g}, ${b})`);
                }
            } catch (error) {
                // Canvas tidak bisa dibaca (CORS): pakai blend mode sesuai tema
                wrap.dataset.blend = isDark ? 'screen' : 'multiply';
            }
        }


        // --------------------------------------------------
        // RENDER
        // --------------------------------------------------

        function renderClock() {
            const end = endedAt ?? Date.now();
            setText(el.progressTime, secs(end - startedAt));
        }

        function render() {
            nodes.forEach((node, i) => {
                let state = i < stage ? 'done' : i === stage ? 'active' : 'pending';

                if (finished && !failed) state = 'done';
                if (failed && i === stage) state = 'failed';

                node.dataset.state = state;
            });

            const cfg = STAGES[Math.min(stage, 3)];

            if (el.progress) {
                el.progress.setAttribute('aria-valuenow', String(Math.min(stage, 3) + 1));
                el.progress.dataset.finished = finished && !failed ? '1' : '0';
            }

            if (failed) {
                setText(el.progressLabel, `Gagal di tahap ${stage + 1} · ${cfg.label}`);
            } else if (finished) {
                setText(el.progressLabel, 'Selesai');
            } else {
                setText(el.progressLabel, `Tahap ${stage + 1} dari 4 · ${cfg.label}`);
            }

            if (failed) {
                if (el.pill) el.pill.dataset.tone = 'red';
                setText(el.pillText, 'FAILED');
            } else if (finished) {
                if (el.pill) el.pill.dataset.tone = 'done';
                setText(el.pillText, 'DONE');
            } else {
                if (el.pill) el.pill.dataset.tone = cfg.tone;
                setText(el.pillText, cfg.pill);
            }

            renderClock();
        }


        // --------------------------------------------------
        // STAGE MANAGEMENT
        // --------------------------------------------------

        function step(next) {
            if (finished || next <= stage) return;

            const now = Date.now();

            for (let i = stage + 1; i <= next; i++) {
                enteredAt[i] = enteredAt[i] ?? now;
            }
            for (let i = stage; i < next; i++) {
                spent[i] = durationOf(i);
            }

            stage = next;
            hintIndex = 0;

            const cfg = STAGES[stage];
            setCopy(cfg.title, cfg.msg);
            setText(el.hint, cfg.hints[0]);

            if (stage === 1) log('Request diterima JANETA, masuk antrean');
            if (stage === 2) log('OLT mulai memproses request');

            render();
        }

        function goTo(next) {
            next = Math.min(next, 3);
            if (finished || next <= stage) return;

            if (next > stage + 1) {
                step(stage + 1);
                setTimeout(() => goTo(next), 700);
                return;
            }
            step(next);
        }

        function request(nextStage) {
            if (finished) return;

            target = Math.max(target, nextStage);

            if (ready) {
                goTo(target);
            }
        }


        // --------------------------------------------------
        // CLEANUP
        // --------------------------------------------------

        function stopTimers() {
            clearTimeout(pollTimer);
            clearInterval(hintTimer);
            clearInterval(clockTimer);
            clearTimeout(redirectTimer);

            pollTimer = null;
            hintTimer = null;
            clockTimer = null;
            redirectTimer = null;
        }

        function redirectResult() {
            if (redirected || failed || !resultUrl) return;
            redirected = true;

            redirectTimer = setTimeout(() => {
                window.dispatchEvent(new CustomEvent('ont:completed', {
                    cancelable: true,
                    detail: { resultUrl },
                }));
            }, 1200);
        }

        // --------------------------------------------------
        // SUCCESS
        // --------------------------------------------------

        function succeed() {

            if (finished) return;

            const now = Date.now();

            for (let i = stage + 1; i <= 3; i++) {
                enteredAt[i] = enteredAt[i] ?? now;
            }
            for (let i = 0; i < 3; i++) {
                spent[i] = durationOf(i);
            }

            stage = 3;
            finished = true;
            endedAt = now;

            setCopy(STAGES[3].title, STAGES[3].msg);
            setText(el.hint, 'Selesai · membuka hasil');

            log('Request selesai');

            render();

            stopTimers();

            redirectResult();
        }


        // --------------------------------------------------
        // FAILED
        // --------------------------------------------------

        function fail(reason) {

            if (finished) return;

            finished = true;
            failed = true;
            endedAt = Date.now();

            reason =
                typeof reason === 'string' && reason.trim()
                    ? reason
                    : 'Terjadi kesalahan saat memproses request.';

            setCopy('Request gagal', reason);
            setText(el.hint, 'Proses dihentikan');

            if (el.errorPanel) {
                el.errorPanel.hidden = false;
            }

            setText(el.errorMessage, reason);

            log('Request gagal: ' + reason);

            render();

            stopTimers();
            window.dispatchEvent(new CustomEvent('ont:processing-failed'));
        }


        // --------------------------------------------------
        // STATUS PARSER
        // --------------------------------------------------

        function readStatus(json) {
            return String(
                json?.status ??
                json?.data?.status ??
                json?.request?.status ??
                json?.result?.status ??
                ''
            ).toLowerCase();
        }

        function applyStatus(json) {

            if (finished || !json) return;
            readMarks(json);

            const status = readStatus(json);

            log('Status: ' + status);

            if (/^(queued|pending|waiting|created|dispatched)$/.test(status)) {
                request(1);
                return;
            }

            if (/^(running|processing|in_progress|started|executing)$/.test(status)) {
                request(2);
                return;
            }

            if (/^(completed|complete|success|succeeded|done|finished)$/.test(status)) {

                request(3);

                if (ready) {
                    succeed();
                } else {
                    setTimeout(() => {
                        if (!finished) succeed();
                    }, 1000);
                }

                return;
            }

            if (/^(failed|error|timeout|timed_out|cancelled|canceled)$/.test(status)) {

                const reason =
                    json?.error ??
                    json?.message ??
                    json?.data?.error ??
                    'Request gagal diproses.';

                fail(typeof reason === 'string' ? reason : 'Request gagal diproses.');
            }
        }


        // --------------------------------------------------
        // REVERB
        // --------------------------------------------------

        function setupReverb() {

            if (!window.Echo) {
                log('Echo tidak tersedia');
                return false;
            }

            if (!userId) {
                log('User ID tidak tersedia');
                return false;
            }

            try {

                const channelName = `users.${userId}`;

                channel = window.Echo.private(channelName);

                channel.listen('.OltServiceRequestUpdated', event => {

                    if (finished) return;

                    const eventRequestId =
                        event.request_id ??
                        event.uuid ??
                        event.request?.uuid;

                    if (eventRequestId && eventRequestId !== requestId) {
                        return;
                    }

                    log('Reverb event diterima');

                    applyStatus(event);
                });

                log('Reverb listener aktif');

                const syncReverbState = state => {
                    const connected = state === 'connected';
                    if (connected === reverbConnected) return;

                    reverbConnected = connected;

                    if (connected) {
                        log('Reverb connected');
                        stopFallback();
                    } else {
                        log('Reverb state: ' + state);
                        startFallback();
                    }
                };

                if (window.JanetaRealtime?.subscribe) {
                    window.JanetaRealtime.subscribe(syncReverbState);
                } else {
                    const connection = window.Echo.connector?.pusher?.connection;
                    if (connection) {
                        connection.bind('state_change', change => {
                            syncReverbState(change?.current || connection.state);
                        });
                        syncReverbState(connection.state || 'initialized');
                    }
                }

                return true;

            } catch (error) {
                log('Reverb error: ' + error.message);
                return false;
            }
        }


        // --------------------------------------------------
        // FALLBACK POLLING
        // Only when WebSocket is disconnected.
        // --------------------------------------------------

        async function poll() {

            if (finished || reverbConnected || pollRunning || !fallbackActive) {
                return;
            }

            pollRunning = true;

            try {

                const response = await fetch(statusUrl, {
                    method: 'GET',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    credentials: 'same-origin',
                    cache: 'no-store'
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                applyStatus(await response.json());

            } catch (error) {

                log('Fallback polling: ' + error.message);

            } finally {

                pollRunning = false;

                if (fallbackActive && !finished && !reverbConnected) {
                    pollTimer = setTimeout(poll, 5000);
                }
            }
        }

        function startFallback() {

            if (finished || fallbackActive) return;

            fallbackActive = true;

            log('Fallback polling aktif');

            clearTimeout(pollTimer);

            poll();
        }

        function stopFallback() {

            fallbackActive = false;

            clearTimeout(pollTimer);

            pollTimer = null;

            log('Fallback polling dihentikan');
        }


        // --------------------------------------------------
        // TICKERS
        // --------------------------------------------------

        function startHintCycle() {
            hintTimer = setInterval(() => {
                if (finished) return;

                const hints = STAGES[stage].hints;
                hintIndex = (hintIndex + 1) % hints.length;
                setText(el.hint, hints[hintIndex]);
            }, 4200);
        }

        function startClock() {
            clockTimer = setInterval(() => {
                if (!finished) renderClock();
            }, 200);
        }

        fetch(statusUrl, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            cache: 'no-store'
        })
            .then(r => r.ok ? r.json() : null)
            .then(json => json && applyStatus(json))
            .catch(() => {});

        // --------------------------------------------------
        // COPY REQUEST INFORMATION
        // --------------------------------------------------

        async function copyText(text, buttonLabel, originalLabel) {

            try {

                if (navigator.clipboard?.writeText) {

                    await navigator.clipboard.writeText(text);

                } else {

                    const textarea = document.createElement('textarea');

                    textarea.value = text;
                    textarea.style.position = 'fixed';
                    textarea.style.opacity = '0';

                    document.body.appendChild(textarea);

                    textarea.select();

                    const copied = document.execCommand('copy');

                    textarea.remove();

                    if (!copied) {
                        throw new Error('Clipboard tidak tersedia');
                    }
                }

                setText(buttonLabel, 'Tersalin');

            } catch (error) {

                log('Gagal menyalin informasi');

                setText(buttonLabel, 'Gagal menyalin');
            }

            setTimeout(() => setText(buttonLabel, originalLabel), 1600);
        }

        el.copyId?.addEventListener('click', () => {
            copyText(requestId, el.copyLabel, 'Salin ID');
        });

        el.copyError?.addEventListener('click', () => {

            const errorText =
                el.errorMessage?.textContent ||
                'Tidak ada detail error';

            const report = [
                'JANETA - ERROR REPORT',
                '-------------------------',
                'Request ID: ' + requestId,
                'Operation: {{ $request->operation }}',
                'Error: ' + errorText,
                '-------------------------'
            ].join('\n');

            copyText(report, el.copyErrorLabel, 'Salin informasi');
        });


        // --------------------------------------------------
        // START
        // --------------------------------------------------

        log('Request dibuat');

        setText(el.hint, STAGES[0].hints[0]);

        if (el.video) {
            el.video.addEventListener('loadeddata', blendVideo, { once: true });
            if (el.video.readyState >= 2) blendVideo();

            el.video.play().catch(() => {
                if (el.videoFallback) el.videoFallback.hidden = false;
            });
            el.video.addEventListener('error', () => {
                el.video.hidden = true;
                if (el.videoFallback) el.videoFallback.hidden = false;
            }, { once: true });
        }

        render();

        const reverbReady = setupReverb();

        if (!reverbReady || !reverbConnected) {
            startFallback();
        }

        startHintCycle();
        startClock();


        // Berikan waktu agar tahap pengiriman terlihat.

        setTimeout(() => {

            if (finished) return;

            ready = true;

            goTo(target);

        }, 1100);


        // --------------------------------------------------
        // CLEANUP WHEN LEAVING PAGE
        // --------------------------------------------------

        window.addEventListener('pagehide', () => {

            stopTimers();

            if (channel && window.Echo) {

                try {
                    window.Echo.leave(`users.${userId}`);
                } catch (error) {
                    log('Channel cleanup error');
                }
            }
        });

    })();
</script>