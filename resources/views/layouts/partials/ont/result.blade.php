{{-- resources/views/layouts/partials/ont/result.blade.php --}}

@php
    $resultData = $request->result ?? [];
    $displayData = $resultData['data'] ?? $resultData;
    $isCompleted = $request->status === 'completed';

    $ont = is_array($displayData) ? $displayData : [];

    $sn = $ont['sn'] ?? '-';
    $olt = $ont['olt'] ?? '-';
    $type = $ont['type'] ?? $ont['ont_model'] ?? null;
    $brand = $ont['brand'] ?? $ont['ont_vendor'] ?? 'Unknown';
    $brandLogo = $ont['brandLogo'] ?? null;
    $brandInitial = strtoupper(substr((string) $brand, 0, 1));
    $brandKey = strtolower(trim((string) ($ont['ont_vendor'] ?? $brand)));
    $brandPalette = [
        'huawei' => ['top' => '#e85b5b', 'bottom' => '#b91f32', 'accent' => '#ffb4b4'],
        'hwtc' => ['top' => '#e85b5b', 'bottom' => '#b91f32', 'accent' => '#ffb4b4'],
        'zte' => ['top' => '#68bd83', 'bottom' => '#23834a', 'accent' => '#b9f0cb'],
        'zxic' => ['top' => '#68bd83', 'bottom' => '#23834a', 'accent' => '#b9f0cb'],
        'fiberhome' => ['top' => '#e6a34d', 'bottom' => '#a85b20', 'accent' => '#ffdda8'],
        'fh' => ['top' => '#e6a34d', 'bottom' => '#a85b20', 'accent' => '#ffdda8'],
        'nokia' => ['top' => '#62a9ed', 'bottom' => '#2456a6', 'accent' => '#b8d9ff'],
        'tp-link' => ['top' => '#6dbb83', 'bottom' => '#287b49', 'accent' => '#c0f0ce'],
        'tplg' => ['top' => '#6dbb83', 'bottom' => '#287b49', 'accent' => '#c0f0ce'],
        'cdata' => ['top' => '#55b9bd', 'bottom' => '#23777e', 'accent' => '#b4eff0'],
        'cdtc' => ['top' => '#55b9bd', 'bottom' => '#23777e', 'accent' => '#b4eff0'],
    ];
    $brandColors = $brandPalette[$brandKey] ?? ['top' => '#6b9bc9', 'bottom' => '#365f91', 'accent' => '#c2ddfb'];
    $dualBand = $ont['dualBand'] ?? $ont['ont_dual_band'] ?? null;
    $bandLabel = $dualBand === null ? '-' : ((bool) $dualBand ? 'Dual Band 2.4 / 5 GHz' : 'Single Band 2.4 GHz');

    $frame = $ont['frame'] ?? '-';
    $slot = $ont['slot'] ?? '-';
    $port = $ont['port'] ?? '-';
    $ontId = $ont['ontId'] ?? '-';
    $fsp = "{$frame}/{$slot}/{$port}";

    $state = strtolower($ont['state'] ?? $ont['runState'] ?? 'unknown');
    $isOnline = $state === 'online';
    $lastDownCause = trim((string) ($ont['lastDownCause'] ?? ''));
    $isLoss = !$isOnline && preg_match('/\bLOS\b|loss.?of.?signal/i', $lastDownCause) === 1;
    $isDyingGasp = !$isOnline && preg_match('/dying.?gasp/i', $lastDownCause) === 1;
    $ponLedColor = $isOnline ? '#7cf0a2' : ($isLoss || $isDyingGasp ? '#59636e' : '#7cf0a2');
    $ponLedClass = !$isOnline && !$isLoss && !$isDyingGasp ? 'pon-sync-blink' : '';
    $losLedColor = $isLoss ? '#ff3038' : '#59636e';
    $pwrLedColor = $isDyingGasp ? '#59636e' : ($isOnline || $isLoss || !$isOnline ? '#7cf0a2' : '#6b7280');

    $controlFlag = strtolower(trim((string) ($ont['controlFlag'] ?? '')));

    $customerId = $ont['customerId'] ?? $ont['idcust'] ?? '-';
    $customerName = filled($billingCustomerName ?? null) ? $billingCustomerName : 'Nama tidak ditemukan di billing';

    $modemImagePath = $type
        ? public_path('images/modem/' . basename($type) . '.png')
        : null;

    $modemImage = $modemImagePath && file_exists($modemImagePath)
        ? asset('images/modem/' . basename($type) . '.png')
        : null;

    $wlan = $ont['wlan'] ?? [];
    $ssids = $wlan['ssids'] ?? [];

    $wifiDevices = collect($ssids)->sum(
        fn ($s) => (int) ($s['deviceCount'] ?? 0)
    );

    $wifiUp = collect($ssids)->contains(
        fn ($s) => strtolower($s['opState'] ?? '') === 'up'
    );

    $jsonOutput = json_encode(
        $displayData,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    // Optical
    $num = fn ($v) => is_numeric($v) && (float) $v > -79
        ? (float) $v
        : null;

    $fmt = fn ($v, $d = 2) => $v === null
        ? '-'
        : number_format($v, $d);

    $grade = function (?float $v): string {
        if ($v === null) return 'na';
        if ($v > -8 || $v <= -28) return 'bad';
        if ($v < -25) return 'warn';
        return 'ok';
    };

    $ontRx = $num($ont['rxPower'] ?? null);
    $oltRx = $num($ont['oltRxPower'] ?? null);
    $ontTx = $num($ont['txPower'] ?? null);
    $oltTx = $num($ont['oltTxPower'] ?? null);

    $lossUp = ($ontTx !== null && $oltRx !== null)
        ? $ontTx - $oltRx
        : null;

    $lossDown = ($oltTx !== null && $ontRx !== null)
        ? $oltTx - $ontRx
        : null;

    $gDown = $grade($ontRx);
    $gUp = $grade($oltRx);

    $rank = ['na' => 0, 'ok' => 1, 'warn' => 2, 'bad' => 3];

    $worst = collect([$gDown, $gUp])
        ->sortByDesc(fn ($g) => $rank[$g])
        ->first();

    $overall = $isOnline ? $worst : 'bad';

    $gText = [
        'ok' => 'OK',
        'warn' => 'Lemah',
        'bad' => 'Kritis',
        'na' => 'N/A',
    ];

    $lineColor = [
        'ok' => '#7fcf8a',
        'warn' => '#e0b155',
        'bad' => '#f08a8a',
        'na' => '#5a5f66',
    ][$overall];

    $pillColor = [
        'ok' => '#4cd286',
        'warn' => '#e0b155',
        'bad' => '#f08a8a',
        'na' => '#6b7078',
    ][$overall];

    $ponType = $ont['ponType'] ?? 'GPON';
    $odnClass = $ont['odnClass'] ?? '-';

    $distance = isset($ont['distance']) && is_numeric($ont['distance'])
        ? number_format((float) $ont['distance']) . ' m'
        : '-';

    $canRemotePortal = auth()->user()?->hasPermission('ont.remote') ?? false;
    $remotePortalUrl = \App\Support\OntRemotePortalUrl::forIp($ont['wanIp'] ?? null);

    $wanOk = in_array(
        strtolower((string) ($ont['wanStatus'] ?? '')),
        ['connected', 'up', 'online'],
        true
    );

    $wanItems = [
        ['label' => 'WAN IP Address', 'value' => $ont['wanIp'] ?? '-'],
        ['label' => 'Gateway', 'value' => $ont['wanGateway'] ?? '-'],
        ['label' => 'Subnet Mask', 'value' => $ont['wanSubnet'] ?? '-'],
        ['label' => 'DNS Primary', 'value' => $ont['wanDns1'] ?? '-'],
        ['label' => 'DNS Secondary', 'value' => $ont['wanDns2'] ?? '-'],
        ['label' => 'Connection Type', 'value' => $ont['wanConnType'] ?? '-'],
        ['label' => 'Access Type', 'value' => $ont['wanAccessType'] ?? '-'],
        ['label' => 'WAN Status', 'value' => $ont['wanStatus'] ?? '-'],
    ];

    $deviceItems = [
        ['label' => 'Brand', 'value' => $brand],
        ['label' => 'Model', 'value' => $type ?? '-'],
        ['label' => 'WLAN Band', 'value' => $bandLabel],
        ['label' => 'OLT', 'value' => $olt],
        ['label' => 'F/S/P', 'value' => $fsp],
        ['label' => 'ONT ID', 'value' => $ontId],
        ['label' => 'Status', 'value' => strtoupper($state)],
        ['label' => 'Control Flag', 'value' => $controlFlag ?: '-'],
        ['label' => 'Last Up Time', 'value' => $ont['lastUpTime'] ?? '-'],
        ['label' => 'Last Down Cause', 'value' => $ont['lastDownCause'] ?? '-'],
    ];

    $copyIcon = '<svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><rect x="8" y="8" width="13" height="13" rx="2" stroke-width="1.7"/><path stroke-linecap="round" stroke-width="1.7" d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/></svg>';
@endphp

<style>
    .ont-stage {
        border-radius: 16px;
        background: linear-gradient(145deg, #1b1d20 0%, #202328 100%);
        border: 1px solid #30343a;
        padding: 16px 12px 10px;
        overflow-x: auto;
    }

    .ont-stage svg {
        display: block;
        width: 100%;
        min-width: 620px;
        max-width: 840px;
        height: auto;
        margin: 0 auto;
        font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif;
        text-rendering: geometricPrecision;
    }

    .ont-stage .t-label {
        fill: #e5e5e5;
        font-size: 12px;
        font-weight: 650;
        letter-spacing: .01em;
    }

    .ont-stage .t-sub {
        fill: #8a8a8a;
        font-size: 10px;
        font-weight: 500;
        letter-spacing: .01em;
    }

    @keyframes ponLossBlink {
        0%, 49% { opacity: 1; filter: drop-shadow(0 0 5px #ff3038); }
        50%, 100% { opacity: .18; filter: none; }
    }

    .ont-stage .pon-loss-blink {
        animation: ponLossBlink .8s steps(1, end) infinite;
    }

    @keyframes ponSyncBlink {
        0%, 49% { opacity: 1; filter: drop-shadow(0 0 4px #7cf0a2); }
        50%, 100% { opacity: .2; filter: none; }
    }

    .ont-stage .pon-sync-blink {
        animation: ponSyncBlink 1s steps(1, end) infinite;
    }

    @media (prefers-reduced-motion: reduce) {
        .ont-stage .pon-loss-blink,
        .ont-stage .pon-sync-blink { animation: none; opacity: 1; }
    }

    .ont-stage [data-target] {
        cursor: pointer;
        outline: 0;
    }

    .ont-stage .ring,
    .ont-stage .body-ring {
        fill: none;
        stroke: transparent;
        stroke-width: 3;
        transition: stroke .15s;
    }

    .ont-stage [data-target]:hover .ring,
    .ont-stage [data-target]:focus-visible .ring,
    .ont-stage [data-target].is-active .ring,
    .ont-stage [data-target]:hover .body-ring,
    .ont-stage [data-target]:focus-visible .body-ring,
    .ont-stage [data-target].is-active .body-ring {
        stroke: #4cd286;
    }

    .ont-stage .hit {
        fill: transparent;
    }

    .stage-hint {
        margin: 12px 0 4px;
        color: #9299a3;
        font-size: 11px;
        text-align: center;
    }

    .tip {
        position: fixed;
        z-index: 60;
        width: max-content;
        max-width: min(280px, calc(100vw - 24px));
        pointer-events: none;
        border-radius: 11px;
        border: 1px solid #3b424b;
        background: #171a1f;
        color: #cbd2dc;
        padding: 10px 12px;
        font-size: 11px;
        line-height: 1.5;
        box-shadow: 0 8px 24px rgb(0 0 0 / 50%);
        opacity: 0;
        transform: translateY(4px);
        transition: opacity .12s, transform .12s;
    }

    .tip.show {
        opacity: 1;
        transform: none;
    }

    .tip b {
        display: block;
        color: #fff;
        font-size: 11.5px;
        letter-spacing: .01em;
    }

    .tip i {
        display: block;
        margin-top: 3px;
        font-style: normal;
        color: #75cfa0;
        font-size: 10px;
    }

    .popup {
        position: fixed;
        inset: 0;
        z-index: 90;
        display: none;
        align-items: center;
        justify-content: center;
        padding: clamp(10px, 2.5vw, 28px);
        background: rgb(3 8 15 / 78%);
        backdrop-filter: blur(10px) saturate(125%);
        -webkit-backdrop-filter: blur(10px) saturate(125%);
    }

    .popup.open { display: flex; }

    .popup-dialog {
        position: relative;
        width: min(100%, 900px);
        max-height: min(88vh, 900px);
        overflow: auto;
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: #465363 transparent;
        border: 1px solid #354253;
        border-radius: 22px;
        background:
            radial-gradient(ellipse at 8% 0%, rgb(22 65 148 / 17%), transparent 42%),
            linear-gradient(155deg, #171e29 0%, #111720 58%, #10161f 100%);
        padding: clamp(20px, 3vw, 32px);
        box-shadow: 0 32px 100px rgb(0 0 0 / 68%), 0 0 0 1px rgb(255 255 255 / 3%) inset;
        outline: 0;
        animation: pop .2s cubic-bezier(.2,.8,.2,1);
    }

    .popup-dialog::before {
        content: "";
        position: absolute;
        top: 0;
        left: 32px;
        right: 32px;
        height: 2px;
        border-radius: 0 0 4px 4px;
        background: linear-gradient(90deg, #164194, #4b9cff 48%, transparent);
        pointer-events: none;
    }

    .popup-close {
        position: sticky;
        z-index: 3;
        float: right;
        top: 0;
        display: grid;
        place-items: center;
        width: 36px;
        height: 36px;
        margin: -7px -7px 0 12px;
        border: 1px solid #3a4655;
        border-radius: 11px;
        background: #202a37;
        color: #aebdce;
        font-size: 21px;
        line-height: 1;
        cursor: pointer;
        transition: background .16s, border-color .16s, color .16s, transform .16s;
    }

    .popup-close:hover {
        transform: translateY(-1px);
        border-color: #6486b5;
        background: #29394d;
        color: #fff;
    }

    .popup-body { clear: both; }

    .popup-body .info-panel {
        margin: 0;
        border: 0;
        box-shadow: none;
        padding: 0;
        border-radius: 0;
        background: transparent;
    }

    @keyframes pop {
        from { opacity: 0; transform: translateY(12px) scale(.985); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }

    .info-panel {
        border: 1px solid #303d4d;
        border-radius: 16px;
        background: linear-gradient(145deg, #192330, #151d28);
        padding: 20px;
        color: #dce5ef;
    }

    .info-panel h2 {
        font-size: clamp(16px, 2vw, 19px);
        line-height: 1.3;
        font-weight: 700;
        letter-spacing: -.025em;
        color: #f4f7fb;
    }

    .info-panel .sub {
        margin-top: 5px;
        font-size: 12px;
        line-height: 1.55;
        color: #91a0b2;
    }

    .popup-body .info-panel h2 { padding-right: 42px; }
    .popup-body .info-panel .kv { gap: 10px; }
    .popup-body .info-panel .kv > div {
        min-width: 0;
        padding: 12px 14px;
        border: 1px solid #2d3a49;
        border-radius: 11px;
        background: rgb(255 255 255 / 2.5%);
    }
    .popup-body .info-panel .kv dt {
        color: #91a2b5;
        font-size: 9px;
        letter-spacing: .1em;
    }
    .popup-body .info-panel .kv dd {
        color: #edf3fa;
        font-size: 13px;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }
    .popup-body .ld-grid { gap: 14px; }
    .popup-body .ld-table { gap: 3px; }
    .popup-body .ld-l,
    .popup-body .ld-v {
        min-height: 38px;
        padding: 7px 11px;
        border: 1px solid #303c4b;
        font-size: 11.5px;
    }
    .popup-body .ld-l { background: #202b38; color: #aab8c8; }
    .popup-body .ld-v { background: #18222e; color: #edf4fb; }
    .popup-body .ld-ok { background: #123326 !important; color: #73e0a5 !important; border-color: #245b42 !important; }
    .popup-body .ld-warn { background: #382d17 !important; color: #f0c66e !important; border-color: #665026 !important; }
    .popup-body .ld-bad { background: #3a2025 !important; color: #ff9299 !important; border-color: #69343b !important; }
    .popup-body .ld-na { background: #222d39 !important; color: #a5b2c1 !important; border-color: #354252 !important; }
    .popup-body .ld-foot { color: #8999ab; line-height: 1.6; }

    @media (max-width: 640px) {
        .popup { align-items: flex-end; padding: 8px; }
        .popup-dialog {
            width: 100%;
            max-height: 92dvh;
            border-radius: 20px 20px 14px 14px;
            padding: 20px 16px 24px;
        }
        .popup-dialog::before { left: 20px; right: 20px; }
        .popup-body .info-panel .kv { grid-template-columns: 1fr 1fr; }
        .popup-body .ld-grid { grid-template-columns: 1fr; }
    }

    .kv {
        display: grid;
        gap: 14px 28px;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        margin-top: 16px;
    }

    .kv dt {
        font-size: 10px;
        font-weight: 600;
        letter-spacing: .08em;
        text-transform: uppercase;
        color: #8a8a8a;
    }

    .kv dd {
        margin-top: 3px;
        font-size: 13.5px;
        font-weight: 600;
        color: #f2f2f2;
        word-break: break-all;
    }

    .ld-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
        margin-top: 16px;
    }

    .ld-table {
        display: grid;
        grid-template-columns: minmax(96px, .9fr) 1.1fr;
        gap: 2px;
        align-content: start;
    }

    .ld-l,
    .ld-v {
        display: flex;
        align-items: center;
        min-height: 32px;
        padding: 4px 10px;
        font-size: 12.5px;
    }

    .ld-l {
        background: #262626;
        color: #b5b5b5;
        font-weight: 500;
        border-radius: 6px 0 0 6px;
    }

    .ld-v {
        justify-content: flex-end;
        background: #222;
        color: #f2f2f2;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
        text-align: right;
        border-radius: 0 6px 6px 0;
    }

    .ld-ok { background: #14281d !important; color: #4cd286 !important; }
    .ld-warn { background: #2a2417 !important; color: #e0b155 !important; }
    .ld-bad { background: #2a1717 !important; color: #f08a8a !important; }
    .ld-na { background: #242424 !important; color: #8a8a8a !important; }

    .ld-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        border-radius: 9999px;
        padding: 4px 12px;
        font-size: 12px;
        font-weight: 700;
    }

    .ld-foot {
        margin-top: 12px;
        color: #8a8a8a;
        font-size: 11px;
    }

    @media (max-width: 760px) {
        .ld-grid { grid-template-columns: 1fr; }
        .popup-dialog { padding: 20px; }
    }

    @media (prefers-reduced-motion: reduce) {
        .popup-dialog, .tip { animation: none; transition: none; }
    }
</style>

{{-- RESULT STATUS --}}
<div class="mb-5 flex items-center gap-4 rounded-2xl border border-[#2e2e2e] bg-[#1c1c1c] px-5 py-4">
    <div class="grid h-10 w-10 shrink-0 place-items-center rounded-full
        {{ $isCompleted ? 'bg-[#14281d] text-[#4cd286]' : 'bg-[#2a1717] text-[#f08a8a]' }}">

        @if($isCompleted)
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
            </svg>
        @else
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
            </svg>
        @endif
    </div>

    <div class="min-w-0">
        <div class="text-sm font-semibold {{ $isCompleted ? 'text-[#4cd286]' : 'text-[#f08a8a]' }}">
            {{ $isCompleted ? 'Request berhasil diselesaikan' : 'Request tidak berhasil diselesaikan' }}
        </div>

        <p class="mt-0.5 text-[11px] text-[#8a8a8a]">
            {{ strtoupper($request->status) }} · JANETA OLT Management
        </p>
    </div>
</div>

@if($isCompleted && !empty($ont))

    <section class="overflow-hidden rounded-2xl border border-[#2e2e2e] bg-[#1c1c1c]">

        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#2e2e2e] px-5 py-4">
            <div>
                <h2 class="text-sm font-semibold text-[#f2f2f2]">
                    {{ $type ?? 'ONT' }}
                    <span class="font-normal text-[#8a8a8a]">· {{ $customerId }}</span>
                </h2>

                <p class="mt-0.5 text-[11px] text-[#8a8a8a]">
                    {{ $olt }} · F/S/P {{ $fsp }} · ONT ID {{ $ontId }}
                </p>
            </div>

            <span class="rounded-full border px-3 py-1 text-[11px] font-semibold uppercase tracking-wider
                {{ $isOnline ? 'border-[#1f5a38] bg-[#14281d] text-[#4cd286]' : 'border-[#5e2b2b] bg-[#2a1717] text-[#f08a8a]' }}">
                {{ strtoupper($state) }}
            </span>
        </div>

        <div class="p-5">

            {{-- NETWORK PATH: ONT -> RK -> OLT --}}
            @php
                $path = $networkPath ?? [];
                $pathStatus = $path['status'] ?? 'incomplete';
                $pathMapped = $pathStatus === 'mapped';
                $pathStatusText = match ($pathStatus) {
                    'mapped' => 'MAPPING TERHUBUNG',
                    'port_unmapped' => 'PORT BELUM DIPETAKAN',
                    'rk_unassigned' => 'RK BELUM DITENTUKAN',
                    'rk_not_found' => 'RK TIDAK DITEMUKAN DI BILLING',
                    'olt_not_found' => 'OLT TIDAK DITEMUKAN',
                    'lookup_error' => 'GAGAL MEMBACA MAPPING',
                    default => 'DATA LOKASI BELUM LENGKAP',
                };
            @endphp
            <section class="mb-5 overflow-hidden rounded-2xl border border-[#2d3b4d] bg-[linear-gradient(135deg,#172437,#141c28)]">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#2d3b4d] px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="grid h-8 w-8 place-items-center rounded-lg bg-[#164194]/25 text-[#8bb8ff]">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h6m4 0h6M7 4v6m10-6v6M4 17h6m4 0h6M7 14v6m10-6v6M10 7h4m-4 10h4"/>
                            </svg>
                        </span>
                        <div>
                            <h3 class="text-xs font-bold tracking-wide text-[#edf4ff]">NETWORK PATH</h3>
                            <p class="text-[10px] text-[#91a2b8]">Pemetaan ONT → RK → OLT</p>
                        </div>
                    </div>
                    <span class="rounded-full border px-2.5 py-1 text-[9px] font-bold tracking-wider {{ $pathMapped ? 'border-[#245b42] bg-[#123326] text-[#73e0a5]' : 'border-[#665026] bg-[#382d17] text-[#f0c66e]' }}">
                        {{ $pathStatusText }}
                    </span>
                </div>

                {{-- Visual topology: customer ONT -> distribution RK -> OLT --}}
                <div class="px-3 pt-4">
                    <svg viewBox="0 0 900 174" class="h-auto w-full" role="img" aria-label="Topologi {{ $type ?? 'ONT' }} menuju RK lalu OLT">
                        <defs>
                            <linearGradient id="pathLine" x1="0" x2="1">
                                <stop offset="0" stop-color="#60a5fa"/>
                                <stop offset="1" stop-color="{{ $pathMapped ? '#4ade80' : '#d6a94c' }}"/>
                            </linearGradient>
                        </defs>
                        <path d="M145 66 H755" stroke="#34465e" stroke-width="5" stroke-linecap="round"/>
                        <path d="M145 66 H755" stroke="url(#pathLine)" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="8 8"/>
                        <g transform="translate(145 66)">
                            <circle r="43" fill="#163b68" stroke="#60a5fa" stroke-width="2"/>
                            <rect x="-24" y="-17" width="48" height="34" rx="6" fill="#dcecff" stroke="#8fc4ff" stroke-width="2"/>
                            <path d="M-15 -7h30M-15 0h30M-15 7h18" stroke="#164194" stroke-width="2" stroke-linecap="round"/>
                            <circle cx="15" cy="10" r="2.5" fill="#22c55e"/>
                            <text y="68" text-anchor="middle" fill="#dbeafe" font-size="14" font-weight="700">ONT {{ $ontId }}</text>
                            <text y="87" text-anchor="middle" fill="#91a6c0" font-size="11">{{ $type ?? 'ONT' }}</text>
                        </g>
                        <g transform="translate(450 66)">
                            <circle r="43" fill="{{ $pathMapped ? '#26351f' : '#3b3020' }}" stroke="{{ $pathMapped ? '#4ade80' : '#d6a94c' }}" stroke-width="2"/>
                            <path d="M-23 15V-7L0 -23L23 -7V15H-23Z" fill="none" stroke="#f3d28b" stroke-width="3" stroke-linejoin="round"/>
                            <path d="M-10 15V0H10V15M-14 -6H-7M7 -6H14" fill="none" stroke="#f3d28b" stroke-width="2"/>
                            <text y="68" text-anchor="middle" fill="#f8e7bf" font-size="14" font-weight="700">{{ $pathMapped ? ($path['rk_name'] ?? 'RK') : 'RK ' . ($path['rk_id'] ?? '?') }}</text>
                            <text y="87" text-anchor="middle" fill="#b6a17b" font-size="11">{{ $pathMapped ? ($path['rk_location'] ?? 'Distribution') : 'Mapping belum lengkap' }}</text>
                        </g>
                        <g transform="translate(755 66)">
                            <circle r="43" fill="#17372e" stroke="#4ade80" stroke-width="2"/>
                            <rect x="-20" y="-26" width="40" height="52" rx="4" fill="none" stroke="#86efac" stroke-width="2.5"/>
                            <path d="M-12 -15H12M-12 -5H12M-12 5H12M-12 15H12" stroke="#86efac" stroke-width="2"/>
                            <circle cx="13" cy="-15" r="2" fill="#4ade80"/><circle cx="13" cy="-5" r="2" fill="#4ade80"/>
                            <text y="68" text-anchor="middle" fill="#bbf7d0" font-size="14" font-weight="700">{{ $path['olt_name'] ?? $olt }}</text>
                            <text y="87" text-anchor="middle" fill="#91b6a5" font-size="11">F/S/P {{ $fsp }}</text>
                        </g>
                    </svg>
                </div>

                <div class="grid gap-2 p-3 sm:grid-cols-3">
                    <div class="rounded-xl border border-[#344255] bg-[#101a28]/75 p-3">
                        <div class="mb-2 flex items-center gap-2 text-[9px] font-bold tracking-widest text-[#8fa4bd]">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#69b8ff]"></span> ONT / PORT
                        </div>
                        <div class="break-all text-xs font-semibold text-white">{{ $customerId !== '-' ? $customerId : ($sn ?: 'ONT') }}</div>
                        <div class="mt-1 text-[11px] text-[#a9b9cc]">{{ $olt }} · F/S/P {{ $fsp }} · ONT {{ $ontId }}</div>
                    </div>

                    <div class="rounded-xl border border-[#344255] bg-[#101a28]/75 p-3">
                        <div class="mb-2 flex items-center gap-2 text-[9px] font-bold tracking-widest text-[#8fa4bd]">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#e0b155]"></span> RK / DISTRIBUTION
                        </div>
                        @if($pathMapped)
                            <div class="break-words text-xs font-semibold text-white">{{ $path['rk_name'] }}</div>
                            <div class="mt-1 text-[11px] text-[#a9b9cc]">{{ $path['rk_location'] ?: 'Lokasi tidak tersedia' }}</div>
                            <div class="mt-1 text-[10px] text-[#71849b]">RK ID: {{ $path['rk_id'] }} · {{ $path['port_description'] ?: 'Tanpa deskripsi port' }}</div>
                            @if(isset($path['rk_longitude'], $path['rk_latitude']))
                                <div class="mt-1 text-[10px] text-[#71849b] tabular-nums">Koordinat RK: {{ $path['rk_latitude'] }}, {{ $path['rk_longitude'] }}</div>
                            @endif
                        @else
                            <div class="text-xs font-semibold text-[#f0c66e]">{{ $path['port_description'] ?? 'Belum ada data RK' }}</div>
                            <div class="mt-1 text-[11px] text-[#a9b9cc]">
                                @if($pathStatus === 'rk_not_found')
                                    RK ID {{ $path['rk_id'] ?? '-' }} belum memiliki pasangan di billing.
                                @elseif($pathStatus === 'rk_unassigned')
                                    Port belum memiliki RK ID.
                                @elseif($pathStatus === 'port_unmapped')
                                    Deskripsi dan RK untuk port ini belum tersedia.
                                @else
                                    Jalur distribusi belum dapat diverifikasi.
                                @endif
                            </div>
                        @endif
                    </div>

                    <div class="rounded-xl border border-[#344255] bg-[#101a28]/75 p-3">
                        <div class="mb-2 flex items-center gap-2 text-[9px] font-bold tracking-widest text-[#8fa4bd]">
                            <span class="h-1.5 w-1.5 rounded-full bg-[#4cd286]"></span> OLT / ACCESS
                        </div>
                        <div class="break-words text-xs font-semibold text-white">{{ $path['olt_name'] ?? $olt }}</div>
                        <div class="mt-1 text-[11px] text-[#a9b9cc]">Frame {{ $frame }} · Slot {{ $slot }} · Port {{ $port }}</div>
                        @if(isset($path['olt_latitude'], $path['olt_longitude']))
                            <div class="mt-1 text-[10px] text-[#71849b]">{{ $path['branch_name'] ?? 'Branch' }} · {{ $path['branch_code'] ?? '-' }}</div>
                            <div class="mt-1 text-[10px] text-[#71849b] tabular-nums">Koordinat OLT: {{ $path['olt_latitude'] }}, {{ $path['olt_longitude'] }}</div>
                        @else
                            <div class="mt-1 text-[10px] text-[#71849b]">Koordinat branch belum tersedia.</div>
                        @endif
                    </div>
                </div>
            </section>

            {{-- DIAGRAM --}}
            <div class="ont-stage" id="ontStage">
                <svg viewBox="0 0 960 590" role="group" aria-label="Diagram ONT {{ $type ?? 'ONT' }}" xmlns="http://www.w3.org/2000/svg">
                    <defs>
                        <linearGradient id="ontShell" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="{{ $brandColors['top'] }}"/>
                            <stop offset=".48" stop-color="{{ $brandColors['top'] }}"/>
                            <stop offset="1" stop-color="{{ $brandColors['bottom'] }}"/>
                        </linearGradient>
                        <linearGradient id="ontFace" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0" stop-color="#ffffff" stop-opacity=".18"/>
                            <stop offset=".55" stop-color="#ffffff" stop-opacity=".035"/>
                            <stop offset="1" stop-color="#05080d" stop-opacity=".2"/>
                        </linearGradient>
                        <linearGradient id="ontEdge" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#ffffff" stop-opacity=".45"/>
                            <stop offset="1" stop-color="#05080d" stop-opacity=".24"/>
                        </linearGradient>
                        <filter id="ontShadow" x="-20%" y="-30%" width="140%" height="180%">
                            <feGaussianBlur in="SourceAlpha" stdDeviation="12"/>
                            <feOffset dy="12"/>
                            <feComponentTransfer><feFuncA type="linear" slope=".34"/></feComponentTransfer>
                            <feMerge><feMergeNode/><feMergeNode in="SourceGraphic"/></feMerge>
                        </filter>
                        <filter id="ontGlow" x="-100%" y="-100%" width="300%" height="300%">
                            <feGaussianBlur stdDeviation="4" result="blur"/>
                            <feMerge><feMergeNode in="blur"/><feMergeNode in="SourceGraphic"/></feMerge>
                        </filter>
                    </defs>

                    <!-- Fiber source -->
                    <path d="M154 116 H250 Q270 116 270 136 V205" fill="none" stroke="{{ $lineColor }}" stroke-width="2.5" stroke-linecap="round" {!! $overall === 'na' ? 'stroke-dasharray="6 7"' : '' !!}/>
                    <g data-target="optical" tabindex="0" role="button" aria-label="Info optik dan link"
                       data-tip-title="Optik &amp; Link · {{ $isOnline ? $gText[$overall] : 'ONT offline' }}"
                       data-tip-sub="ONT RX {{ $ontRx !== null ? $fmt($ontRx) . ' dBm' : '-' }} · OLT RX {{ $oltRx !== null ? $fmt($oltRx) . ' dBm' : '-' }}">
                        <rect class="hit" x="28" y="28" width="210" height="165" rx="18"/>
                        <rect x="52" y="45" width="112" height="74" rx="15" fill="#182b25" stroke="#315d49"/>
                        <rect x="64" y="58" width="88" height="48" rx="8" fill="#203c30"/>
                        <g fill="none" stroke="#a6e8c1" stroke-width="2" stroke-linecap="round">
                            <path d="M77 70h62M77 81h62M77 92h62"/>
                        </g>
                        <circle cx="84" cy="70" r="2" fill="#65dfa0"/><circle cx="84" cy="81" r="2" fill="#65dfa0"/><circle cx="84" cy="92" r="2" fill="#65dfa0"/>
                        <circle class="ring" cx="108" cy="82" r="49"/>
                        <text x="108" y="145" text-anchor="middle" class="t-label">OLT</text>
                        <text x="108" y="162" text-anchor="middle" class="t-sub">{{ $olt }}</text>
                        <rect x="52" y="174" width="112" height="22" rx="11" fill="#182b25" stroke="#315d49"/>
                        <circle cx="66" cy="185" r="3.5" fill="{{ $pillColor }}"/>
                        <text x="109" y="189" text-anchor="middle" class="t-sub">{{ $gText[$overall] }} · OPTICAL</text>
                    </g>

                    <!-- Wireless -->
                    <path d="M710 205 V145 Q710 116 739 116 H790" fill="none" stroke="{{ $wifiUp ? '#63b8f5' : '#626b78' }}" stroke-width="2.5" stroke-linecap="round" stroke-dasharray="6 7"/>
                    <g data-target="wifi" tabindex="0" role="button" aria-label="Info Wi-Fi"
                       data-tip-title="Wi-Fi"
                       data-tip-sub="{{ count($ssids) }} SSID · {{ $wifiDevices }} perangkat terhubung">
                        <rect class="hit" x="744" y="28" width="190" height="170" rx="18"/>
                        <rect x="778" y="45" width="112" height="74" rx="15" fill="#17283a" stroke="#315778"/>
                        <g fill="none" stroke="{{ $wifiUp ? '#83cfff' : '#7c8795' }}" stroke-width="3" stroke-linecap="round">
                            <path d="M812 91a31 31 0 0 1 44 0"/>
                            <path d="M821 101a18 18 0 0 1 26 0"/>
                        </g>
                        <circle cx="834" cy="108" r="4" fill="{{ $wifiUp ? '#83cfff' : '#7c8795' }}"/>
                        <circle class="ring" cx="834" cy="82" r="49"/>
                        <text x="834" y="145" text-anchor="middle" class="t-label">WI-FI</text>
                        <text x="834" y="162" text-anchor="middle" class="t-sub">{{ $wifiDevices }} perangkat</text>
                        <rect x="778" y="174" width="112" height="22" rx="11" fill="#17283a" stroke="#315778"/>
                        <circle cx="792" cy="185" r="3.5" fill="{{ $wifiUp ? '#63b8f5' : '#626b78' }}"/>
                        <text x="834" y="189" text-anchor="middle" class="t-sub">{{ $wifiUp ? 'ACTIVE' : 'IDLE' }}</text>
                    </g>

                    <!-- ONT chassis -->
                    <g data-target="device" tabindex="0" role="button" aria-label="Info perangkat ONT"
                       data-tip-title="{{ $type ?? 'ONT' }}"
                       data-tip-sub="{{ $brand }} · {{ strtoupper($state) }}">
                        <rect class="hit" x="120" y="196" width="720" height="190" rx="28"/>
                        <g filter="url(#ontShadow)">
                            <rect x="142" y="214" width="676" height="142" rx="22" fill="url(#ontShell)" stroke="url(#ontEdge)" stroke-width="2"/>
                            <rect x="151" y="222" width="658" height="126" rx="17" fill="url(#ontFace)" stroke="#ffffff" stroke-opacity=".12"/>
                            <path d="M164 236 Q164 230 174 230 H786" fill="none" stroke="#fff" stroke-opacity=".18" stroke-width="1.5"/>
                            <path d="M165 337 H795" fill="none" stroke="#080d14" stroke-opacity=".22"/>
                            <rect x="166" y="356" width="72" height="9" rx="4.5" fill="#101820" opacity=".8"/>
                            <rect x="722" y="356" width="72" height="9" rx="4.5" fill="#101820" opacity=".8"/>
                        </g>
                        <rect class="body-ring" x="138" y="210" width="684" height="150" rx="25"/>

                        <!-- Brand and model: fixed left column -->
                        <g>
                            <rect x="178" y="245" width="190" height="72" rx="12" fill="#07111d" fill-opacity=".16" stroke="#fff" stroke-opacity=".13"/>
                            @if($brandLogo)
                                <image href="{{ $brandLogo }}" x="207" y="254" width="132" height="34"
                                    preserveAspectRatio="xMidYMid meet" opacity=".98"
                                    @if(in_array($brandKey, ['huawei', 'hwtc'], true))
                                        style="filter: brightness(0) invert(1);"
                                    @endif
                                />
                            @else
                                <text x="273" y="280" text-anchor="middle" fill="#fff" font-size="25" font-weight="800">{{ $brandInitial }}</text>
                            @endif
                            <text x="273" y="305" text-anchor="middle" fill="#fff" font-size="12.5" font-weight="650" letter-spacing=".45">
                                {{ \Illuminate\Support\Str::limit($type ?? 'ONT', 24, '…') }}
                            </text>
                        </g>

                        <!-- Status at the top-right, separated from physical controls -->
                        <g>
                            <rect x="674" y="229" width="112" height="27" rx="13.5"
                                fill="{{ $isOnline ? '#102d21' : '#381c21' }}"
                                stroke="{{ $isOnline ? '#6cf08a' : '#ef777d' }}" stroke-opacity=".78"/>
                            <circle cx="691" cy="242.5" r="4" fill="{{ $isOnline ? '#6cf08a' : '#ff777d' }}" {!! $isOnline ? 'filter="url(#ontGlow)"' : '' !!}/>
                            <text x="738" y="246.5" text-anchor="middle" fill="#fff" font-size="10.5" font-weight="750" letter-spacing=".8">{{ strtoupper($state) }}</text>
                        </g>

                        <!-- Indicator LEDs -->
                        <g>
                            <text x="440" y="258" fill="#fff" fill-opacity=".72" font-size="9" font-weight="700" letter-spacing="1.1">INDICATOR</text>
                            @foreach([
                                ['PWR', $pwrLedColor, ''],
                                ['PON', $ponLedColor, $isLoss ? '' : $ponLedClass],
                                ['LOS', $losLedColor, $isLoss ? 'pon-loss-blink' : ''],
                                ['LAN', $wifiUp ? '#7bc8ff' : '#59636e', ''],
                            ] as $ledIndex => $led)
                                <g>
                                    <circle cx="{{ 451 + ($ledIndex * 42) }}" cy="284" r="6" fill="#07111a" fill-opacity=".55"/>
                                    <circle class="{{ $led[2] }}" cx="{{ 451 + ($ledIndex * 42) }}" cy="284" r="3.2" fill="{{ $led[1] }}" {!! $led[1] !== '#59636e' && $led[1] !== '#6b7280' ? 'filter="url(#ontGlow)"' : '' !!}/>
                                    <text x="{{ 451 + ($ledIndex * 42) }}" y="305" text-anchor="middle" fill="#fff" fill-opacity=".72" font-size="8" font-weight="650">{{ $led[0] }}</text>
                                </g>
                            @endforeach
                        </g>

                        <!-- Physical USB port -->
                        <g>
                            <rect x="636" y="278" width="43" height="19" rx="3" fill="#0a1118" stroke="#cbd5e1" stroke-opacity=".72" stroke-width="1.2"/>
                            <rect x="642" y="284" width="31" height="7" rx="1" fill="#b9c7d4"/>
                            <path d="M647 285v5M653 285v5M659 285v5M665 285v5" stroke="#263342" stroke-width="1"/>
                            <text x="657" y="315" text-anchor="middle" fill="#fff" fill-opacity=".8" font-size="9" font-weight="700" letter-spacing=".8">USB</text>
                        </g>
                    </g>

                    <!-- Reset control remains a distinct clickable target -->
                    <g data-target="control" tabindex="0" role="button" aria-label="Kontrol ONT"
                       data-tip-title="Kontrol ONT"
                       data-tip-sub="Restart, aktifkan, atau nonaktifkan ONT">
                        <rect class="hit" x="704" y="264" width="92" height="84" rx="14"/>
                        <circle cx="750" cy="289" r="13" fill="#401e25" stroke="#ff9b9f" stroke-opacity=".8"/>
                        <path d="M750 280v10m-6-7a9 9 0 1 0 12 0" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round"/>
                        <text x="750" y="320" text-anchor="middle" fill="#fff" fill-opacity=".85" font-size="9" font-weight="750" letter-spacing=".8">RESET</text>
                    </g>

                    <!-- Downstream topology -->
                    <path d="M270 356 V421 H174 V444" fill="none" stroke="{{ $wanOk ? '#7fcf8a' : '#626b78' }}" stroke-width="2.5" stroke-linecap="round" {!! $wanOk ? '' : 'stroke-dasharray="6 7"' !!}/>
                    <path d="M480 356 V444" fill="none" stroke="#6b9fd4" stroke-width="2.5" stroke-linecap="round"/>
                    <path d="M690 356 V421 H786 V444" fill="none" stroke="#7fcf8a" stroke-width="2.5" stroke-linecap="round"/>

                    <g data-target="wan" tabindex="0" role="button" aria-label="Info WAN"
                       data-tip-title="WAN · {{ $ont['wanStatus'] ?? '-' }}"
                       data-tip-sub="IP {{ $ont['wanIp'] ?? '-' }}">
                        <rect class="hit" x="88" y="430" width="172" height="142" rx="18"/>
                        <circle cx="174" cy="474" r="29" fill="{{ $wanOk ? '#174b35' : '#303944' }}" stroke="{{ $wanOk ? '#4cd286' : '#687482' }}"/>
                        <circle class="ring" cx="174" cy="474" r="36"/>
                        <g fill="none" stroke="#d7f4e4" stroke-width="1.8">
                            <circle cx="174" cy="474" r="14"/><ellipse cx="174" cy="474" rx="6" ry="14"/>
                            <path d="M160 474h28M163 467h22M163 481h22"/>
                        </g>
                        <text x="174" y="526" text-anchor="middle" class="t-label">WAN</text>
                        <text x="174" y="544" text-anchor="middle" class="t-sub">{{ $ont['wanIp'] ?? '-' }}</text>
                    </g>

                    <g data-target="customer" tabindex="0" role="button" aria-label="Info pelanggan"
                       data-tip-title="Pelanggan"
                       data-tip-sub="{{ $customerId }} · {{ $customerName }}">
                        <rect class="hit" x="394" y="430" width="172" height="142" rx="18"/>
                        <circle cx="480" cy="474" r="29" fill="#1d4770" stroke="#69b8ff"/>
                        <circle class="ring" cx="480" cy="474" r="36"/>
                        <g fill="#e7f3ff"><circle cx="480" cy="466" r="7"/><path d="M466 489c0-8 6-13 14-13s14 5 14 13z"/></g>
                        <text x="480" y="526" text-anchor="middle" class="t-label">PELANGGAN</text>
                        <text x="480" y="544" text-anchor="middle" class="t-sub">{{ \Illuminate\Support\Str::limit($customerId, 22) }}</text>
                    </g>

                    <g data-target="request" tabindex="0" role="button" aria-label="Info request"
                       data-tip-title="Request"
                       data-tip-sub="{{ strtoupper(str_replace('.', ' · ', $request->operation)) }} · {{ $request->duration_ms !== null ? number_format($request->duration_ms) . ' ms' : '-' }}">
                        <rect class="hit" x="700" y="430" width="172" height="142" rx="18"/>
                        <circle cx="786" cy="474" r="29" fill="#173f32" stroke="#4cd286"/>
                        <circle class="ring" cx="786" cy="474" r="36"/>
                        <g fill="none" stroke="#d9fbe9" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M777 474h18M786 465v18"/><path d="M776 464h-3v20h3M796 464h3v20h-3"/>
                        </g>
                        <text x="786" y="526" text-anchor="middle" class="t-label">REQUEST</text>
                        <text x="786" y="544" text-anchor="middle" class="t-sub">{{ $request->duration_ms !== null ? number_format($request->duration_ms) . ' ms' : 'OLT operation' }}</text>
                    </g>
                </svg>
            </div>

            <p class="stage-hint">
                Arahkan kursor untuk ringkasan, klik bagian gambar untuk melihat detail teknisnya.
            </p>
        </div>

        {{-- POPUP SOURCE --}}
        <div id="popupSource" class="hidden">

            {{-- OPTICAL --}}
            <div data-panel="optical" class="info-panel ld hidden">

                @include('layouts.partials.ont.customer-identity')

                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2>Optik &amp; Link</h2>
                        <p class="sub">Daya optik jalur OLT ⇄ ONT · {{ $ponType }}</p>
                    </div>

                    <span class="ld-chip ld-{{ $overall }}">
                        {{ $isOnline ? $gText[$overall] : 'ONT tidak online' }}
                    </span>
                </div>

                <div class="ld-grid">
                    <div class="ld-table">
                        <div class="ld-l">ONT RX</div>
                        <div class="ld-v ld-{{ $gDown }}">
                            {{ $ontRx !== null ? $fmt($ontRx) . ' dBm' : '-' }}
                        </div>

                        <div class="ld-l">OLT RX</div>
                        <div class="ld-v ld-{{ $gUp }}">
                            {{ $oltRx !== null ? $fmt($oltRx) . ' dBm' : '-' }}
                        </div>

                        <div class="ld-l">ONT TX</div>
                        <div class="ld-v">
                            {{ $ontTx !== null ? $fmt($ontTx) . ' dBm' : '-' }}
                        </div>

                        <div class="ld-l">OLT TX</div>
                        <div class="ld-v">
                            {{ $oltTx !== null ? $fmt($oltTx) . ' dBm' : '-' }}
                        </div>
                    </div>

                    <div class="ld-table">
                        <div class="ld-l">ODN Loss ↑</div>
                        <div class="ld-v">{{ $lossUp !== null ? $fmt($lossUp, 1) . ' dB' : '-' }}</div>

                        <div class="ld-l">ODN Loss ↓</div>
                        <div class="ld-v">{{ $lossDown !== null ? $fmt($lossDown, 1) . ' dB' : '-' }}</div>

                        <div class="ld-l">Suhu</div>
                        <div class="ld-v">
                            {{ isset($ont['temp']) && $ont['temp'] !== '-' ? $ont['temp'] . ' °C' : '-' }}
                        </div>

                        <div class="ld-l">Voltase</div>
                        <div class="ld-v">
                            {{ isset($ont['voltage']) && $ont['voltage'] !== '0' ? $ont['voltage'] . ' V' : '-' }}
                        </div>

                        <div class="ld-l">Jarak</div>
                        <div class="ld-v">{{ $distance }}</div>

                        <div class="ld-l">Kelas ODN</div>
                        <div class="ld-v">{{ $odnClass }}</div>
                    </div>
                </div>

                <p class="ld-foot">
                    Ambang: OK −8 s/d −25 dBm · Lemah −25 s/d −28 dBm ·
                    Kritis di bawah −28 atau di atas −8 dBm.
                    Nilai kosong berarti OLT tidak mengembalikan data.
                </p>
            </div>

            {{-- DEVICE --}}
            <div data-panel="device" class="info-panel hidden">

                @include('layouts.partials.ont.customer-identity')

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div class="flex min-w-0 items-center gap-3">
                        <div class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-lg border border-[#343434] bg-[#242424]">
                            @if($modemImage)
                                <img src="{{ $modemImage }}"
                                    alt="Modem {{ $type }}"
                                    class="h-full w-full object-contain p-1"
                                    onerror="this.style.display='none'; this.nextElementSibling.hidden=false">
                                <span hidden class="text-lg font-bold tracking-tight text-[#d8e3f5]">{{ $brandInitial }}</span>
                            @else
                                <span class="text-lg font-bold tracking-tight text-[#d8e3f5]">{{ $brandInitial }}</span>
                            @endif
                        </div>

                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                @if($brandLogo)
                                    <img src="{{ $brandLogo }}" alt="{{ $brand }} logo" class="h-5 max-w-[92px] object-contain" loading="lazy">
                                @endif
                                <p class="text-[10px] font-semibold uppercase tracking-[.14em] text-[#8a8a8a]">Brand / Manufacturer</p>
                            </div>
                            <h2 class="mt-0.5 text-base font-semibold text-[#f2f2f2]">{{ $brand !== '' ? $brand : 'Unknown' }}</h2>
                            <p class="mt-0.5 text-sm font-medium text-[#c4c4c4]">{{ $type ?: 'Model belum tersedia' }}</p>
                            <p class="sub">Identitas ONT dan lokasinya pada OLT.</p>
                        </div>
                    </div>


                </div>

                <dl class="kv">
                    @foreach($deviceItems as $item)
                        <div>
                            <dt>{{ $item['label'] }}</dt>
                            <dd>{{ $item['value'] ?? '-' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>

            {{-- WIFI --}}
            <div data-panel="wifi" class="info-panel hidden">

                @include('layouts.partials.ont.customer-identity')

                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h2>Wireless / WLAN</h2>
                        <p class="sub">SSID dan perangkat yang terhubung.</p>
                    </div>

                    <span class="rounded-full border border-[#3a3a3a] bg-[#242424] px-3 py-1 text-[11px] font-medium text-[#c4c4c4]">
                        {{ count($ssids) }} SSID · {{ $wifiDevices }} perangkat
                    </span>
                </div>

                @if(empty($ssids))
                    <p class="mt-4 text-sm text-[#8a8a8a]">
                        Data WLAN tidak tersedia. ONT mungkin tidak mendukung pembacaan WLAN atau sedang offline.
                    </p>
                @else
                    <div class="mt-4 divide-y divide-[#272727]">
                        @foreach($ssids as $ssid)
                            @php
                                $ssidIndex = (string) ($ssid['index'] ?? '');
                                $is5G = in_array($ssidIndex, ['5', '6', '7', '8']);
                                $ssidOnline = strtolower($ssid['opState'] ?? '') === 'up';
                            @endphp

                            <div class="flex flex-col gap-3 py-3 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-semibold text-[#f2f2f2]">
                                        {{ $ssid['name'] ?? 'Unknown SSID' }}
                                    </p>
                                    <p class="mt-1 text-xs text-[#8a8a8a]">
                                        Index {{ $ssidIndex }} · {{ $is5G ? '5 GHz' : '2.4 GHz' }}
                                    </p>
                                </div>

                                <div class="flex flex-wrap items-center gap-3 sm:justify-end">
                                    <p class="text-sm font-semibold text-[#f2f2f2]">
                                        {{ $ssid['deviceCount'] ?? 0 }}
                                        <span class="font-normal text-[#8a8a8a]">
                                            / {{ $ssid['deviceMax'] ?? '-' }}
                                        </span>
                                        <span class="text-[10px] font-normal text-[#8a8a8a]">perangkat</span>
                                    </p>

                                    <span class="rounded-full border px-2.5 py-0.5 text-[10px] font-semibold uppercase
                                        {{ $ssidOnline ? 'border-[#1f5a38] bg-[#14281d] text-[#4cd286]' : 'border-[#5e2b2b] bg-[#2a1717] text-[#f08a8a]' }}">
                                        {{ $ssid['opState'] ?? 'unknown' }}
                                    </span>

                                    <span class="rounded-full bg-[#2c2c2c] px-2.5 py-0.5 text-[10px] font-medium text-[#bbb]">
                                        {{ $ssid['adminState'] ?? '-' }}
                                    </span>

                                    <button type="button"
                                        data-copy="{{ $ssid['name'] ?? '' }}"
                                        class="copy-value rounded-full border border-[#3a3a3a] p-2 text-[#8a8a8a] transition hover:bg-[#2a2a2a] hover:text-[#f2f2f2]"
                                        title="Salin SSID">
                                        {!! $copyIcon !!}
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- WAN --}}
            <div data-panel="wan" class="info-panel hidden">
                <h2>WAN configuration</h2>
                <p class="sub">Informasi koneksi jaringan pelanggan.</p>

                <dl class="kv">
                    @foreach($wanItems as $item)
                        <div>
                            <dt>{{ $item['label'] }}</dt>
                            <dd class="flex items-center gap-2">
                                <span>{{ $item['value'] }}</span>

                                @if($item['value'] !== '-')
                                    <button type="button"
                                        data-copy="{{ $item['value'] }}"
                                        class="copy-value shrink-0 text-[#8a8a8a] transition hover:text-[#f2f2f2]"
                                        title="Salin">
                                        {!! $copyIcon !!}
                                    </button>
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>

                @if($canRemotePortal && $remotePortalUrl)
                    <form method="POST" action="{{ route('dashboard.ont.lookup.remote') }}"
                        target="_blank" rel="noopener" class="mt-5">
                        @csrf
                        <input type="hidden" name="ip" value="{{ $ont['wanIp'] }}">
                        <input type="hidden" name="serial_number" value="{{ $sn }}">
                        <input type="hidden" name="customer_id" value="{{ $customerId }}">
                        <button type="submit"
                            class="inline-flex items-center gap-2 rounded-lg border border-[#276b45] bg-[#173524] px-4 py-2.5 text-sm font-semibold text-[#72d99a] transition hover:bg-[#1d4530]">
                            <span>Remote ONT</span>
                            <span aria-hidden="true">↗</span>
                        </button>
                    </form>
                @endif
            </div>

            {{-- CUSTOMER --}}
            <div data-panel="customer" class="info-panel hidden">
                <h2>Pelanggan</h2>
                <p class="sub">Data pelanggan dari deskripsi ONT di OLT.</p>

                <dl class="kv">
                    <div><dt>Customer ID</dt><dd>{{ $customerId }}</dd></div>
                    <div><dt>Nama</dt><dd>{{ $customerName }}</dd></div>
                    <div><dt>Serial Number</dt><dd>{{ $sn }}</dd></div>
                    <div><dt>Status ONT</dt><dd>{{ strtoupper($state) }}</dd></div>
                    <div><dt>Last Up Time</dt><dd>{{ $ont['lastUpTime'] ?? '-' }}</dd></div>
                    <div><dt>Last Down Cause</dt><dd>{{ $ont['lastDownCause'] ?? '-' }}</dd></div>
                </dl>
            </div>

            {{-- REQUEST --}}
            <div data-panel="request" class="info-panel hidden">
                <h2>Informasi request</h2>
                <p class="sub">Detail eksekusi request ke JANETA.</p>

                <dl class="kv">
                    <div>
                        <dt>Operation</dt>
                        <dd>{{ strtoupper(str_replace('.', ' · ', $request->operation)) }}</dd>
                    </div>

                    <div>
                        <dt>Status</dt>
                        <dd class="{{ $isCompleted ? '!text-[#4cd286]' : '!text-[#f08a8a]' }}">
                            {{ strtoupper($request->status) }}
                        </dd>
                    </div>

                    <div>
                        <dt>Started At</dt>
                        <dd>{{ $request->started_at?->format('d-m-Y H:i:s') ?? '-' }}</dd>
                    </div>

                    <div>
                        <dt>Duration</dt>
                        <dd>{{ $request->duration_ms !== null ? number_format($request->duration_ms) . ' ms' : '-' }}</dd>
                    </div>

                    <div class="sm:col-span-2">
                        <dt>Request ID</dt>
                        <dd class="font-mono text-xs">{{ $request->uuid }}</dd>
                    </div>
                </dl>

                @if(!empty($displayData))
                    <details class="mt-5">
                        <summary class="cursor-pointer text-sm font-semibold text-[#c4c4c4] hover:text-[#f2f2f2]">
                            Lihat JSON mentah
                        </summary>

                        <div class="mt-4">
                            <div class="mb-3 flex justify-end">
                                <button type="button" id="copyResult"
                                    class="rounded-full border border-[#3a3a3a] px-4 py-1.5 text-xs font-semibold text-[#c4c4c4] transition hover:bg-[#2a2a2a]">
                                    Salin JSON
                                </button>
                            </div>

                            <pre id="resultJson"
                                class="max-h-[500px] overflow-auto whitespace-pre-wrap break-words rounded-xl border border-[#2e2e2e] bg-[#151515] p-4 font-mono text-xs leading-relaxed text-[#c4c4c4]">{{ $jsonOutput }}</pre>
                        </div>
                    </details>
                @endif
            </div>

            {{-- CONTROL --}}
            <div data-panel="control" class="hidden">
                <section id="ontControl"
                    class="info-panel overflow-hidden !p-0"
                    data-url="{{ route('api.v1.ont.control') }}"
                    data-csrf="{{ csrf_token() }}"
                    data-olt="{{ $olt }}"
                    data-frame="{{ $frame }}"
                    data-slot="{{ $slot }}"
                    data-port="{{ $port }}"
                    data-ont-id="{{ $ontId }}"
                    data-control-flag="{{ $controlFlag }}">

                    <div class="border-b border-[#2e2e2e] p-5 sm:p-6">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2>ONT control</h2>
                                <p class="sub">Kelola status dan operasional perangkat ONT.</p>
                            </div>

                            <span class="flex items-center gap-1.5 rounded-full border border-[#3a3a3a] bg-[#242424] px-3 py-1 text-[10px] font-semibold uppercase tracking-wider text-[#bbb]">
                                <span class="h-1.5 w-1.5 rounded-full bg-[#00a34a]"></span>
                                Remote management
                            </span>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-xs text-[#8a8a8a]">
                            <span>OLT <strong class="text-[#f2f2f2]">{{ $olt }}</strong></span>
                            <span>F/S/P <strong class="text-[#f2f2f2]">{{ $fsp }}</strong></span>
                            <span>ONT ID <strong class="text-[#f2f2f2]">{{ $ontId }}</strong></span>
                        </div>
                    </div>

                    <div class="grid gap-3 p-5 sm:grid-cols-3 sm:p-6">

                        <button type="button" data-ont-action="restart"
                            class="ont-control-button group flex items-center gap-3 rounded-xl border border-[#5a4a22] bg-[#2a2417] p-4 text-left transition-all hover:bg-[#352d1b] active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50">
                            <span class="ont-button-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#3a3120] text-[#e0b155]">
                                <svg class="h-5 w-5 transition-transform duration-300 group-hover:rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7v5h-5M4 17v-5h5"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M5.64 9a7 7 0 0 1 11.67-2L20 12M4 12l2.69 5a7 7 0 0 0 11.67-2"/>
                                </svg>
                            </span>

                            <span class="min-w-0 flex-1">
                                <span class="ont-button-label block text-sm font-semibold text-[#e0b155]">Restart ONT</span>
                                <span class="block text-[11px] text-[#e0b155]/60">Reboot perangkat</span>
                            </span>
                        </button>

                        @if($controlFlag === 'deactivated')
                            <button type="button" data-ont-action="activate"
                                class="ont-control-button group flex items-center gap-3 rounded-xl border border-[#1f5a38] bg-[#14281d] p-4 text-left transition-all hover:bg-[#193324] active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50">
                                <span class="ont-button-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#1b3a28] text-[#4cd286]">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-width="2" stroke-linecap="round" d="M12 2v10"/>
                                        <path stroke-width="2" stroke-linecap="round" d="M6.2 5.8a8 8 0 1 0 11.6 0"/>
                                    </svg>
                                </span>

                                <span class="min-w-0 flex-1">
                                    <span class="ont-button-label block text-sm font-semibold text-[#4cd286]">Aktifkan ONT</span>
                                    <span class="block text-[11px] text-[#4cd286]/60">Enable perangkat</span>
                                </span>
                            </button>
                        @endif

                        @if($controlFlag === 'active')
                            <button type="button" data-ont-action="deactivate"
                                class="ont-control-button group flex items-center gap-3 rounded-xl border border-[#5e2b2b] bg-[#2a1717] p-4 text-left transition-all hover:bg-[#361d1d] active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50">
                                <span class="ont-button-icon flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#3a2020] text-[#f08a8a]">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-width="2" stroke-linecap="round" d="M12 2v8"/>
                                        <path stroke-width="2" stroke-linecap="round" d="M6.2 5.8a8 8 0 1 0 11.6 0"/>
                                        <path stroke-width="2" stroke-linecap="round" d="m4 4 16 16"/>
                                    </svg>
                                </span>

                                <span class="min-w-0 flex-1">
                                    <span class="ont-button-label block text-sm font-semibold text-[#f08a8a]">Nonaktifkan ONT</span>
                                    <span class="block text-[11px] text-[#f08a8a]/60">Disable perangkat</span>
                                </span>
                            </button>
                        @endif
                    </div>

                    <div id="ontControlMessage" class="hidden border-t border-[#2e2e2e] px-5 py-4 sm:px-6">
                        <div class="flex items-start gap-2">
                            <span id="ontControlIcon" class="mt-0.5"></span>
                            <div class="min-w-0">
                                <p id="ontControlTitle" class="text-sm font-semibold"></p>
                                <p id="ontControlText" class="mt-1 break-words text-xs"></p>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </section>

    <div id="hoverTip" class="tip" role="tooltip"></div>

    <div id="popup" class="popup" aria-hidden="true">
        <div id="popupDialog" class="popup-dialog" role="dialog" aria-modal="true" tabindex="-1">
            <button type="button" id="popupClose" class="popup-close" aria-label="Tutup">&times;</button>
            <div id="popupBody" class="popup-body"></div>
        </div>
    </div>

@elseif(!$isCompleted)

    <div class="rounded-2xl border border-[#5e2b2b] bg-[#2a1717] px-5 py-4">
        <h2 class="text-sm font-semibold text-[#f08a8a]">Request gagal diproses</h2>

        <p class="mt-1 text-sm text-[#f08a8a]/80">
            {{ $displayData['message'] ?? $resultData['message'] ?? 'Terjadi kesalahan saat memproses request.' }}
        </p>

        <p class="mt-3 font-mono text-[11px] text-[#f08a8a]/60">{{ $request->uuid }}</p>
    </div>

@else

    <div class="rounded-2xl border border-dashed border-[#3a3a3a] bg-[#1c1c1c] px-6 py-12 text-center">
        <p class="text-sm text-[#8a8a8a]">Tidak ada data ONT yang dikembalikan.</p>
    </div>

@endif

{{-- ACTIONS --}}
<div class="mt-6 flex flex-wrap gap-2">
    <a href="{{ route('dashboard') }}"
        class="inline-flex h-9 items-center rounded-full bg-[#0b8a3e] px-5 text-xs font-semibold text-white transition-colors hover:bg-[#0da048]">
        Dashboard
    </a>

    <button type="button" data-ont-back
        class="inline-flex h-9 items-center rounded-full border border-[#3a3a3a] px-5 text-xs font-semibold text-[#d0d0d0] transition-colors hover:bg-[#2a2a2a]">
        Cari lagi
    </button>
</div>

<script>
(() => {
    const cleanups = [];

    // Hindari listener lama tertinggal ketika partial diganti.
    if (typeof window.__ontCleanup === 'function') {
        window.__ontCleanup();
    }

    window.__ontCleanup = () => {
        cleanups.forEach(fn => {
            try { fn(); } catch (error) {
                console.error('[JANETA] Cleanup error:', error);
            }
        });

        cleanups.length = 0;
    };

    // ========================================
    // CARI LAGI
    // ========================================

    const backButton = document.querySelector('[data-ont-back]');

    if (backButton) {
        const onBack = () => {
            window.dispatchEvent(new CustomEvent('ont:back', {
                cancelable: true
            }));
        };

        backButton.addEventListener('click', onBack);
        cleanups.push(() => backButton.removeEventListener('click', onBack));
    }

    // ========================================
    // POPUP + TOOLTIP
    // ========================================

    const stage = document.getElementById('ontStage');

    if (stage) {
        const tip = document.getElementById('hoverTip');
        const popup = document.getElementById('popup');
        const dialog = document.getElementById('popupDialog');
        const body = document.getElementById('popupBody');
        const source = document.getElementById('popupSource');
        const closeButton = document.getElementById('popupClose');
        const targets = stage.querySelectorAll('[data-target]');

        let openPanel = null;
        let lastTrigger = null;
        let previousOverflow = '';

        function fillTip(el) {
            tip.textContent = '';

            const title = document.createElement('b');
            title.textContent = el.dataset.tipTitle || '';

            const sub = document.createElement('span');
            sub.textContent = el.dataset.tipSub || '';

            const hint = document.createElement('i');
            hint.textContent = 'Klik untuk detail';

            tip.append(title, sub, hint);
        }

        function placeTip(el) {
            const rect = el.getBoundingClientRect();
            const width = tip.offsetWidth;
            const height = tip.offsetHeight;
            const gap = 12;

            let left = rect.right + gap;
            if (left + width > window.innerWidth - 8) {
                left = rect.left - width - gap;
            }
            if (left < 8) {
                left = Math.min(Math.max(8, rect.left), window.innerWidth - width - 8);
            }

            let top = rect.top + (rect.height - height) / 2;
            top = Math.min(Math.max(8, top), window.innerHeight - height - 8);

            tip.style.left = left + 'px';
            tip.style.top = top + 'px';
        }

        function showTip(el) {
            if (popup.classList.contains('open')) return;

            fillTip(el);
            tip.classList.add('show');
            placeTip(el);
        }

        function hideTip() {
            tip.classList.remove('show');
        }

        function closePopup(restoreFocus = true) {
            if (openPanel) {
                openPanel.classList.add('hidden');
                source.appendChild(openPanel);
                openPanel = null;
            }

            popup.classList.remove('open');
            popup.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = previousOverflow;

            targets.forEach(target => target.classList.remove('is-active'));

            if (restoreFocus && lastTrigger) {
                lastTrigger.focus({ preventScroll: true });
            }
        }

        function openPopup(key, trigger) {
            const panel = source.querySelector(`[data-panel="${key}"]`);

            if (!panel) return;

            hideTip();
            closePopup(false);

            openPanel = panel;
            lastTrigger = trigger;

            panel.classList.remove('hidden');
            body.appendChild(panel);

            targets.forEach(target => {
                target.classList.toggle('is-active', target === trigger);
            });

            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';

            popup.classList.add('open');
            popup.setAttribute('aria-hidden', 'false');

            dialog.scrollTop = 0;
            dialog.focus();
        }

        targets.forEach(el => {
            const onMouseEnter = () => {
                showTip(el);
            };

            const onMouseLeave = hideTip;

            const onFocus = () => {
                const rect = el.getBoundingClientRect();

                showTip(el);
            };

            const onBlur = hideTip;
            const onClick = () => openPopup(el.dataset.target, el);

            const onKeydown = event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    openPopup(el.dataset.target, el);
                }
            };

            el.addEventListener('mouseenter', onMouseEnter);
            el.addEventListener('mouseleave', onMouseLeave);
            el.addEventListener('focus', onFocus);
            el.addEventListener('blur', onBlur);
            el.addEventListener('click', onClick);
            el.addEventListener('keydown', onKeydown);

            cleanups.push(() => {
                el.removeEventListener('mouseenter', onMouseEnter);
                el.removeEventListener('mouseleave', onMouseLeave);
                el.removeEventListener('focus', onFocus);
                el.removeEventListener('blur', onBlur);
                el.removeEventListener('click', onClick);
                el.removeEventListener('keydown', onKeydown);
            });
        });

        const onCloseClick = () => closePopup();

        const onPopupClick = event => {
            if (event.target === popup) closePopup();
        };

        const onEscape = event => {
            if (event.key === 'Escape' && popup.classList.contains('open')) {
                closePopup();
            }
        };

        closeButton.addEventListener('click', onCloseClick);
        popup.addEventListener('click', onPopupClick);
        document.addEventListener('keydown', onEscape);

        cleanups.push(() => {
            closeButton.removeEventListener('click', onCloseClick);
            popup.removeEventListener('click', onPopupClick);
            document.removeEventListener('keydown', onEscape);

            if (openPanel) {
                openPanel.classList.add('hidden');
                source.appendChild(openPanel);
                openPanel = null;
            }

            document.body.style.overflow = previousOverflow;
        });
    }

    // ========================================
    // COPY HANDLER - SATU LISTENER
    // ========================================

    async function copyText(value, button = null) {
        if (!value) return;

        try {
            await navigator.clipboard.writeText(String(value));

            if (!button) return;

            const label = button.querySelector('.copy-label');
            const original = label
                ? label.textContent
                : button.textContent;

            if (label) {
                label.textContent = 'Tersalin';
            } else {
                button.textContent = 'Tersalin';
            }

            button.classList.add('!text-[#4cd286]');

            window.setTimeout(() => {
                if (label) {
                    label.textContent = original;
                } else {
                    button.textContent = original;
                }

                button.classList.remove('!text-[#4cd286]');
            }, 1500);

        } catch (error) {
            console.error('[JANETA] Copy error:', error);

            if (button) {
                button.textContent = 'Gagal menyalin';
            }
        }
    }

    const onCopyClick = event => {
        const button = event.target.closest('.copy-value, #copyResult');

        if (!button) return;

        if (button.id === 'copyResult') {
            const json = document.getElementById('resultJson');

            if (json) copyText(json.textContent, button);
            return;
        }

        copyText(button.dataset.copy, button);
    };

    document.addEventListener('click', onCopyClick);

    cleanups.push(() => {
        document.removeEventListener('click', onCopyClick);
    });

    // ========================================
    // ONT CONTROL
    // ========================================

    const ontControl = document.getElementById('ontControl');

    if (!ontControl) return;

    const controlButtons = ontControl.querySelectorAll('[data-ont-action]');
    const messageBox = document.getElementById('ontControlMessage');
    const messageTitle = document.getElementById('ontControlTitle');
    const messageText = document.getElementById('ontControlText');
    const messageIcon = document.getElementById('ontControlIcon');

    const actionConfig = {
        restart: {
            title: 'Restart ONT',
            loading: 'Restarting...',
            confirm: 'Restart ONT ini?\n\nKoneksi pelanggan mungkin terputus sementara.',
        },
        activate: {
            title: 'Aktifkan ONT',
            loading: 'Activating...',
            confirm: 'Aktifkan kembali ONT ini?',
        },
        deactivate: {
            title: 'Nonaktifkan ONT',
            loading: 'Deactivating...',
            confirm: 'Nonaktifkan ONT ini?\n\nPERINGATAN: Koneksi pelanggan akan terputus.',
        },
    };

    function showControlMessage(type, title, message) {
        const styles = {
            success: {
                box: 'bg-[#14281d]',
                title: 'text-[#4cd286]',
                text: 'text-[#4cd286]/80',
                icon: `<svg class="h-4 w-4 text-[#4cd286]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>`,
            },
            error: {
                box: 'bg-[#2a1717]',
                title: 'text-[#f08a8a]',
                text: 'text-[#f08a8a]/80',
                icon: `<svg class="h-4 w-4 text-[#f08a8a]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>`,
            },
            info: {
                box: 'bg-[#242424]',
                title: 'text-[#f2f2f2]',
                text: 'text-[#a0a0a0]',
                icon: `<svg class="h-4 w-4 text-[#bbb]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><circle cx="12" cy="12" r="9" stroke-width="2"/><path stroke-width="2" stroke-linecap="round" d="M12 11v5m0-8h.01"/></svg>`,
            },
        };

        const style = styles[type] || styles.info;

        messageBox.className =
            `border-t border-[#2e2e2e] px-5 py-4 sm:px-6 ${style.box}`;

        messageBox.classList.remove('hidden');

        messageTitle.className = `text-sm font-semibold ${style.title}`;
        messageText.className = `mt-1 break-words text-xs ${style.text}`;

        messageTitle.textContent = title;
        messageText.textContent = message;
        messageIcon.innerHTML = style.icon;
    }

    function setButtonLoading(button, loading, action) {
        const label = button.querySelector('.ont-button-label');
        const icon = button.querySelector('.ont-button-icon');

        if (loading) {
            if (!button.dataset.originalLabel) {
                button.dataset.originalLabel = label.textContent.trim();
                button.dataset.originalIcon = icon.innerHTML;
            }

            label.textContent = actionConfig[action].loading;

            icon.innerHTML = `
                <svg class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10"
                        stroke="currentColor" stroke-width="3"></circle>
                    <path class="opacity-75" fill="currentColor"
                        d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4z"></path>
                </svg>
            `;
        } else {
            label.textContent = button.dataset.originalLabel || label.textContent;
            icon.innerHTML = button.dataset.originalIcon || icon.innerHTML;
        }
    }

    function setAllButtonsDisabled(disabled) {
        controlButtons.forEach(button => {
            button.disabled = disabled;
        });
    }

    function getErrorMessage(body, response) {
        if (body?.message) return body.message;

        if (body?.errors && typeof body.errors === 'object') {
            return Object.values(body.errors)
                .flat()
                .join('\n');
        }

        return `Request gagal. HTTP ${response.status} ${response.statusText}`;
    }

    async function submitOntAction(action, button) {
        const config = actionConfig[action];

        if (!config) return;

        const olt = ontControl.dataset.olt;
        const frame = ontControl.dataset.frame;
        const slot = ontControl.dataset.slot;
        const port = ontControl.dataset.port;
        const ontId = ontControl.dataset.ontId;

        if (
            !olt ||
            !frame || frame === '-' ||
            !slot || slot === '-' ||
            !port || port === '-' ||
            !ontId || ontId === '-'
        ) {
            showControlMessage(
                'error',
                'Data ONT tidak lengkap',
                'OLT, frame, slot, port, atau ONT ID tidak valid.'
            );
            return;
        }

        if (!window.confirm(config.confirm)) return;

        setAllButtonsDisabled(true);
        setButtonLoading(button, true, action);

        messageBox.classList.add('hidden');

        try {
            const response = await fetch(ontControl.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': ontControl.dataset.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    action: action,
                    olt: olt,
                    frame: frame,
                    slot: slot,
                    port: port,
                    ont_id: ontId,
                }),
            });

            let body;

            try {
                body = await response.json();
            } catch {
                throw new Error(
                    `Server mengembalikan respons yang tidak valid (HTTP ${response.status}).`
                );
            }

            if (!response.ok || body.success === false) {
                throw new Error(getErrorMessage(body, response));
            }

            const result = body.data ?? body;
            const requestId = result.request_id ?? result.id ?? null;

            showControlMessage(
                'success',
                'Request masuk antrean',
                result.message ||
                    `Perintah ${config.title} berhasil dikirim ke antrean JANETA.` +
                    (requestId ? ` Request ID: ${requestId}` : '')
            );

        } catch (error) {
            console.error('[JANETA] ONT control error:', error);

            showControlMessage(
                'error',
                'Request gagal',
                error.message || 'Terjadi kesalahan saat mengirim perintah ke OLT.'
            );

        } finally {
            setButtonLoading(button, false, action);
            setAllButtonsDisabled(false);
        }
    }

    controlButtons.forEach(button => {
        const onControlClick = () => {
            submitOntAction(button.dataset.ontAction, button);
        };

        button.addEventListener('click', onControlClick);

        cleanups.push(() => {
            button.removeEventListener('click', onControlClick);
        });
    });

})();
</script>