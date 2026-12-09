{{-- ONT Processing --}}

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

        <span class="ont-processing__operation">
            {{ strtoupper(str_replace('.', ' · ', $request->operation)) }}
        </span>

        @include('layouts.partials.realtime-status')
    </div>

    <section class="ont-processing__intro" aria-live="polite">
        <div class="ont-processing__video-wrap">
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

        <h2 id="stageTitle" class="ont-processing__title">
            Mengirim request ke JANETA
        </h2>
        <p id="stageMessage" class="ont-processing__message">
            Request sedang dikirim dan divalidasi.
        </p>
        <p id="hintText" class="ont-processing__hint">
            Menghubungi JANETA…
        </p>
    </section>

    <section class="ont-processing__details" aria-label="Detail tahapan proses">
        <div class="ont-processing__details-head">
            <div>
                <h3 class="ont-processing__details-title">Detail proses</h3>
                <p class="ont-processing__details-caption">Status setiap tahap permintaan ONT</p>
            </div>
            <span class="ont-processing__details-count">4 tahap</span>
        </div>

        <div id="pipeline" class="ont-processing__steps">
            <div class="ont-processing__step" data-node data-state="active">
                <span class="ont-processing__step-index" aria-hidden="true">01</span>
                <div class="ont-processing__step-copy">
                    <div class="ont-processing__step-title">Kirim request</div>
                    <div class="ont-processing__step-sub" data-sub>Mengirim ke JANETA…</div>
                </div>
                <span class="ont-processing__step-state" data-step-state>Berlangsung</span>
            </div>

            <div class="ont-processing__step" data-node data-state="pending">
                <span class="ont-processing__step-index" aria-hidden="true">02</span>
                <div class="ont-processing__step-copy">
                    <div class="ont-processing__step-title">Antrean JANETA</div>
                    <div class="ont-processing__step-sub" data-sub>Menunggu tahap sebelumnya</div>
                </div>
                <span class="ont-processing__step-state" data-step-state>Menunggu</span>
            </div>

            <div class="ont-processing__step" data-node data-state="pending">
                <span class="ont-processing__step-index" aria-hidden="true">03</span>
                <div class="ont-processing__step-copy">
                    <div class="ont-processing__step-title">Proses di OLT</div>
                    <div class="ont-processing__step-sub" data-sub>Menunggu tahap sebelumnya</div>
                </div>
                <span class="ont-processing__step-state" data-step-state>Menunggu</span>
            </div>

            <div class="ont-processing__step" data-node data-state="pending">
                <span class="ont-processing__step-index" aria-hidden="true">04</span>
                <div class="ont-processing__step-copy">
                    <div class="ont-processing__step-title">Menyiapkan hasil</div>
                    <div class="ont-processing__step-sub" data-sub>Menunggu tahap sebelumnya</div>
                </div>
                <span class="ont-processing__step-state" data-step-state>Menunggu</span>
            </div>
        </div>
    </section>

    <div class="ont-processing__request">
        <div class="ont-processing__request-copy">
            <span class="ont-processing__request-label">Request ID</span>
            <span id="requestIdText" class="ont-processing__request-id">{{ $request->uuid }}</span>
        </div>
        <button type="button" id="copyId" class="ont-processing__copy">
            <i data-lucide="copy" class="h-3.5 w-3.5"></i>
            <span id="copyLabel">Salin ID</span>
        </button>
    </div>

    <div id="errorPanel" class="ont-processing__error" hidden>
        <div class="ont-processing__error-icon">
            <i data-lucide="alert-circle" class="h-5 w-5"></i>
        </div>
        <div class="min-w-0 flex-1">
            <h3 class="ont-processing__error-title">Request gagal diproses</h3>
            <p id="errorMessage" class="ont-processing__error-message"></p>

            <div class="ont-processing__error-meta">
                <div>
                    <p class="ont-processing__error-label">Informasi untuk laporan</p>
                    <p class="ont-processing__error-id">{{ $request->uuid }}</p>
                </div>
                <button type="button" id="copyErrorInfo" class="ont-processing__error-copy">
                    <i data-lucide="copy" class="h-3.5 w-3.5"></i>
                    <span id="copyErrorLabel">Salin informasi</span>
                </button>
            </div>

            <p class="ont-processing__error-help">
                Salin informasi di atas dan laporkan kepada administrator JANETA untuk pemeriksaan lebih lanjut.
            </p>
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
        --op-success-bg:rgba(47,191,113,.12);
        --op-success-border:rgba(47,191,113,.30);
        --op-warning:#e0b155;
        --op-warning-bg:rgba(224,177,85,.12);
        --op-warning-border:rgba(224,177,85,.30);
        --op-danger:#f08a8a;
        --op-danger-bg:rgba(229,96,92,.12);
        --op-danger-border:rgba(229,96,92,.30);
    }

    :root[data-theme="light"] #processingApp.ont-processing {
        --op-success:#087443;
        --op-success-bg:#eaf7ef;
        --op-success-border:#b8dec7;
        --op-warning:#946200;
        --op-warning-bg:#fff7df;
        --op-warning-border:#f2d58a;
        --op-danger:#b42335;
        --op-danger-bg:#fff0f1;
        --op-danger-border:#f3c5cb;
    }

    #processingApp.ont-processing {
        --op-border:var(--jn-border);
        --op-surface:var(--jn-panel);
        --op-surface-2:var(--jn-surface-2);
        --op-text:var(--jn-text-strong);
        --op-muted:var(--jn-text-muted);
        --op-primary:var(--jn-primary);
        --op-primary-soft:var(--jn-primary-soft);
        --op-success:var(--jn-ok);
        --op-success-bg:var(--jn-ok-bg);
        --op-success-border:var(--jn-ok-border);
        --op-warning:var(--jn-warn);
        --op-warning-bg:var(--jn-warn-bg);
        --op-warning-border:var(--jn-warn-border);
        --op-danger:var(--jn-danger);
        --op-danger-bg:var(--jn-danger-bg);
        --op-danger-border:var(--jn-danger-border);

        width:100%;
        max-width:760px;
        margin:24px auto;
        padding:clamp(18px,3vw,30px);
        color:var(--op-text);
        background:var(--op-surface);
        border:1px solid var(--op-border);
        border-radius:20px;
        box-shadow:0 12px 36px rgba(2,12,27,.045);
    }

    .ont-processing__top {
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        justify-content:center;
        gap:9px;
    }

    .ont-processing__pill {
        display:inline-flex;
        min-height:27px;
        align-items:center;
        gap:7px;
        padding:4px 10px;
        border:1px solid var(--op-warning-border);
        border-radius:999px;
        color:var(--op-warning);
        background:var(--op-warning-bg);
        font-size:9px;
        font-weight:750;
        letter-spacing:.075em;
        white-space:nowrap;
    }

    .ont-processing__pill-dot {
        width:6px;
        height:6px;
        flex:0 0 6px;
        border-radius:50%;
        background:currentColor;
    }

    .ont-processing__pill[data-tone="blue"] {
        color:var(--op-primary);
        background:var(--op-primary-soft);
        border-color:color-mix(in srgb,var(--op-primary) 28%,var(--op-border));
    }

    .ont-processing__pill[data-tone="green"],
    .ont-processing__pill[data-tone="done"] {
        color:var(--op-success);
        background:var(--op-success-bg);
        border-color:var(--op-success-border);
    }

    .ont-processing__pill[data-tone="red"] {
        color:var(--op-danger);
        background:var(--op-danger-bg);
        border-color:var(--op-danger-border);
    }

    .ont-processing__operation {
        color:var(--op-muted);
        font-size:9px;
        font-weight:650;
        letter-spacing:.09em;
        text-transform:uppercase;
    }

    .ont-processing__intro {
        display:flex;
        flex-direction:column;
        align-items:center;
        padding:22px 8px 25px;
        text-align:center;
    }

    .ont-processing__video-wrap {
        display:flex;
        width:100%;
        min-height:140px;
        align-items:center;
        justify-content:center;
        margin-bottom:14px;
    }

    .ont-processing__video {
        display:block;
        width:min(232px,62vw);
        max-height:148px;
        height:auto;
        object-fit:contain;
        border:0;
        outline:0;
        background:transparent;
    }

    .ont-processing__video-fallback {
        display:flex;
        min-height:120px;
        flex-direction:column;
        align-items:center;
        justify-content:center;
        gap:9px;
        color:var(--op-muted);
        font-size:11px;
    }

    .ont-processing__title {
        margin:0;
        color:var(--op-text);
        font-size:clamp(18px,2.5vw,22px);
        font-weight:700;
        letter-spacing:-.025em;
        line-height:1.3;
    }

    .ont-processing__message {
        max-width:540px;
        margin:8px 0 0;
        color:var(--op-muted);
        font-size:12px;
        line-height:1.7;
    }

    .ont-processing__hint {
        min-height:16px;
        margin:9px 0 0;
        color:var(--op-primary);
        font-size:10px;
        font-weight:600;
        line-height:1.5;
    }

    .ont-processing__details {
        overflow:hidden;
        border:1px solid var(--op-border);
        border-radius:13px;
        background:var(--op-surface-2);
    }

    .ont-processing__details-head {
        display:flex;
        align-items:center;
        justify-content:space-between;
        gap:12px;
        padding:13px 15px;
        border-bottom:1px solid var(--op-border);
    }

    .ont-processing__details-title {
        margin:0;
        color:var(--op-text);
        font-size:11px;
        font-weight:700;
    }

    .ont-processing__details-caption {
        margin:3px 0 0;
        color:var(--op-muted);
        font-size:9px;
    }

    .ont-processing__details-count {
        display:inline-flex;
        min-height:23px;
        align-items:center;
        padding:0 8px;
        border:1px solid var(--op-border);
        border-radius:999px;
        color:var(--op-muted);
        font-size:9px;
        font-weight:650;
        white-space:nowrap;
    }

    .ont-processing__steps { padding:5px 14px; }

    .ont-processing__step {
        display:grid;
        grid-template-columns:32px minmax(0,1fr) auto;
        align-items:center;
        gap:11px;
        min-height:58px;
        padding:8px 2px;
        border-bottom:1px solid color-mix(in srgb,var(--op-border) 70%,transparent);
    }

    .ont-processing__step:last-child { border-bottom:0; }

    .ont-processing__step-index {
        display:grid;
        width:30px;
        height:30px;
        place-items:center;
        border:1px solid var(--op-border);
        border-radius:9px;
        color:var(--op-muted);
        background:var(--op-surface);
        font-size:9px;
        font-weight:750;
        font-variant-numeric:tabular-nums;
    }

    .ont-processing__step-copy { min-width:0; }

    .ont-processing__step-title {
        color:var(--op-muted);
        font-size:11px;
        font-weight:650;
        line-height:1.4;
    }

    .ont-processing__step-sub {
        margin-top:3px;
        color:var(--op-muted);
        font-size:9px;
        line-height:1.45;
    }

    .ont-processing__step-state {
        color:var(--op-muted);
        font-size:9px;
        font-weight:650;
        white-space:nowrap;
    }

    .ont-processing__step[data-state="active"] .ont-processing__step-index {
        color:var(--op-primary);
        border-color:color-mix(in srgb,var(--op-primary) 42%,var(--op-border));
        background:var(--op-primary-soft);
    }

    .ont-processing__step[data-state="active"] .ont-processing__step-title,
    .ont-processing__step[data-state="active"] .ont-processing__step-state {
        color:var(--op-primary);
    }

    .ont-processing__step[data-state="done"] .ont-processing__step-index {
        color:var(--op-success);
        border-color:var(--op-success-border);
        background:var(--op-success-bg);
    }

    .ont-processing__step[data-state="done"] .ont-processing__step-title,
    .ont-processing__step[data-state="done"] .ont-processing__step-state {
        color:var(--op-success);
    }

    .ont-processing__step[data-state="failed"] .ont-processing__step-index,
    .ont-processing__step[data-state="failed"] .ont-processing__step-title,
    .ont-processing__step[data-state="failed"] .ont-processing__step-state {
        color:var(--op-danger);
        border-color:var(--op-danger-border);
    }

    .ont-processing__request {
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        justify-content:space-between;
        gap:10px;
        margin-top:15px;
        padding:12px 14px;
        border:1px solid var(--op-border);
        border-radius:11px;
        background:var(--op-surface-2);
    }

    .ont-processing__request-copy {
        display:flex;
        min-width:0;
        flex-direction:column;
        gap:4px;
    }

    .ont-processing__request-label,
    .ont-processing__error-label {
        color:var(--op-muted);
        font-size:8px;
        font-weight:750;
        letter-spacing:.09em;
        text-transform:uppercase;
    }

    .ont-processing__request-id {
        overflow-wrap:anywhere;
        color:var(--op-text);
        font-family:ui-monospace,SFMono-Regular,Menlo,monospace;
        font-size:10px;
    }

    .ont-processing__copy,
    .ont-processing__error-copy {
        display:inline-flex;
        min-height:30px;
        align-items:center;
        gap:6px;
        padding:0 9px;
        border:1px solid var(--op-border);
        border-radius:8px;
        color:var(--op-muted);
        background:var(--op-surface);
        font-size:9px;
        font-weight:650;
        cursor:pointer;
    }

    .ont-processing__copy:hover,
    .ont-processing__error-copy:hover {
        color:var(--op-primary);
        border-color:var(--op-primary);
    }

    .ont-processing__error {
        display:flex;
        gap:12px;
        margin-top:15px;
        padding:15px;
        border:1px solid var(--op-danger-border);
        border-radius:12px;
        color:var(--op-danger);
        background:var(--op-danger-bg);
    }

    .ont-processing__error[hidden],
    .ont-processing__video-fallback[hidden] { display:none!important; }

    .ont-processing__error-icon {
        display:grid;
        width:34px;
        height:34px;
        flex:0 0 34px;
        place-items:center;
        border:1px solid var(--op-danger-border);
        border-radius:10px;
        color:var(--op-danger);
        background:var(--op-surface);
    }

    .ont-processing__error-title {
        margin:0;
        color:var(--op-danger);
        font-size:11px;
        font-weight:750;
    }

    .ont-processing__error-message {
        margin:7px 0 0;
        color:var(--op-text);
        font-size:10px;
        line-height:1.6;
        overflow-wrap:anywhere;
    }

    .ont-processing__error-meta {
        display:flex;
        flex-wrap:wrap;
        align-items:center;
        justify-content:space-between;
        gap:10px;
        margin-top:12px;
        padding:10px;
        border:1px solid var(--op-danger-border);
        border-radius:9px;
        background:var(--op-surface);
    }

    .ont-processing__error-id {
        margin:4px 0 0;
        color:var(--op-text);
        font-family:ui-monospace,SFMono-Regular,Menlo,monospace;
        font-size:9px;
        overflow-wrap:anywhere;
    }

    .ont-processing__error-copy {
        color:var(--op-danger);
        border-color:var(--op-danger-border);
    }

    .ont-processing__error-help {
        margin:10px 0 0;
        color:var(--op-muted);
        font-size:9px;
        line-height:1.6;
    }

    .ont-processing__back {
        display:inline-flex;
        align-items:center;
        gap:6px;
        margin-top:12px;
        color:var(--op-danger);
        font-size:10px;
        font-weight:700;
    }

    .ont-processing__back:hover { text-decoration:underline; }

    @media(max-width:600px) {
        #processingApp.ont-processing {
            margin:12px auto;
            padding:15px;
            border-radius:15px;
        }

        .ont-processing__top { gap:7px; }

        .ont-processing__video-wrap {
            min-height:112px;
            margin-bottom:12px;
        }

        .ont-processing__video {
            width:min(190px,64vw);
            max-height:118px;
        }

        .ont-processing__intro { padding:17px 2px 20px; }
        .ont-processing__steps { padding:4px 10px; }

        .ont-processing__step {
            grid-template-columns:29px minmax(0,1fr) auto;
            gap:9px;
            min-height:54px;
        }

        .ont-processing__step-index { width:27px; height:27px; }
        .ont-processing__step-title { font-size:10px; }
        .ont-processing__step-sub,.ont-processing__step-state { font-size:8px; }
        .ont-processing__request { align-items:flex-start; }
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
            videoFallback: $('processingVideoFallback'),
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
                label: 'Mengirim ke JANETA',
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
                label: 'Dalam antrean',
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
                label: 'Diproses OLT',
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
                label: 'Selesai',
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
        const pad = n => String(n).padStart(2, '0');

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
            if (element) {
                element.textContent = value;
            }
        }

        function setCopy(title, message) {

            if (el.title && el.title.textContent !== title) {
                setText(el.title, title);
            }

            if (el.message && el.message.textContent !== message) {
                setText(el.message, message);
            }
        }


        // --------------------------------------------------
        // RENDER
        // --------------------------------------------------

        function render() {
            nodes.forEach((node, i) => {
                let state = i < stage ? 'done' : i === stage ? 'active' : 'pending';

                if (finished && !failed) state = 'done';
                if (failed && i === stage) state = 'failed';

                node.dataset.state = state;

                const sub = node.querySelector('[data-sub]');
                const status = node.querySelector('[data-step-state]');

                if (state === 'done') {
                    const duration = spent[i];
                    if (sub) sub.textContent = duration != null
                        ? 'Selesai dalam ' + secs(duration)
                        : 'Selesai';
                    if (status) status.textContent = 'Selesai';
                } else if (state === 'active') {
                    if (sub) sub.textContent = [
                        'Request divalidasi dan dikirim',
                        'Menunggu worker mengambil request',
                        'Perintah sedang dijalankan di perangkat',
                        'Menyiapkan data hasil',
                    ][i];
                    if (status) status.textContent = 'Berlangsung';
                } else if (state === 'failed') {
                    if (sub) sub.textContent = 'Tahap ini gagal diproses';
                    if (status) status.textContent = 'Gagal';
                } else {
                    if (sub) sub.textContent = 'Menunggu tahap sebelumnya';
                    if (status) status.textContent = 'Menunggu';
                }
            });

            const cfg = STAGES[Math.min(stage, 3)];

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

            clearTimeout(redirectTimer);

            pollTimer = null;
            hintTimer = null;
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

            setCopy(
                STAGES[3].title,
                STAGES[3].msg
            );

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

            if (
                /^(queued|pending|waiting|created|dispatched)$/.test(status)
            ) {

                request(1);

                return;
            }

            if (
                /^(running|processing|in_progress|started|executing)$/.test(status)
            ) {

                request(2);

                return;
            }

            if (
                /^(completed|complete|success|succeeded|done|finished)$/.test(status)
            ) {

                request(3);

                if (ready) {

                    succeed();

                } else {

                    setTimeout(() => {

                        if (!finished) {
                            succeed();
                        }

                    }, 1000);

                }

                return;
            }

            if (
                /^(failed|error|timeout|timed_out|cancelled|canceled)$/.test(status)
            ) {

                const reason =
                    json?.error ??
                    json?.message ??
                    json?.data?.error ??
                    'Request gagal diproses.';

                fail(
                    typeof reason === 'string'
                        ? reason
                        : 'Request gagal diproses.'
                );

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

                channel.listen(
                    '.OltServiceRequestUpdated',
                    event => {

                        if (finished) return;

                        const eventRequestId =
                            event.request_id ??
                            event.uuid ??
                            event.request?.uuid;

                        if (
                            eventRequestId &&
                            eventRequestId !== requestId
                        ) {
                            return;
                        }

                        log('Reverb event diterima');

                        applyStatus(event);

                    }
                );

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

            if (
                finished ||
                reverbConnected ||
                pollRunning ||
                !fallbackActive
            ) {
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

                const json = await response.json();

                applyStatus(json);

            } catch (error) {

                log('Fallback polling: ' + error.message);

            } finally {

                pollRunning = false;

                if (
                    fallbackActive &&
                    !finished &&
                    !reverbConnected
                ) {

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
        // TICKER
        // --------------------------------------------------

        function startHintCycle() {
            hintTimer = setInterval(() => {
                if (finished) return;

                const hints = STAGES[stage].hints;
                hintIndex = (hintIndex + 1) % hints.length;
                setText(el.hint, hints[hintIndex]);
            }, 4200);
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

                setTimeout(() => {
                    setText(buttonLabel, originalLabel);
                }, 1600);

            } catch (error) {

                log('Gagal menyalin informasi');

                setText(buttonLabel, 'Gagal menyalin');

                setTimeout(() => {
                    setText(buttonLabel, originalLabel);
                }, 1600);

            }

        }

        el.copyId?.addEventListener('click', () => {

            copyText(
                requestId,
                el.copyLabel,
                'Salin'
            );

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

            copyText(
                report,
                el.copyErrorLabel,
                'Salin informasi'
            );

        });


        // --------------------------------------------------
        // START
        // --------------------------------------------------

        log('Request dibuat');

        setText(el.hint, STAGES[0].hints[0]);

        if (el.video) {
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

