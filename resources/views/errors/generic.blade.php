<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Terjadi Kesalahan · JANETA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body{margin:0;min-height:100vh;background:#101113;color:#eee;font-family:Inter,system-ui,sans-serif;display:grid;place-items:center;padding:24px}
        .error-card{width:min(620px,100%);background:#1b1d20;border:1px solid #34373c;border-radius:18px;padding:30px}
        .error-icon{width:48px;height:48px;display:grid;place-items:center;border-radius:14px;background:#4b2025;color:#ff858e;font-size:24px}
        .muted{color:#9ca3af}.request{font:12px ui-monospace,monospace;background:#111316;border:1px solid #35383d;border-radius:8px;padding:12px;overflow-wrap:anywhere}
        button{border:1px solid #454950;border-radius:9px;padding:10px 14px;background:#26292e;color:#eee;cursor:pointer}button.primary{background:#087c45;border-color:#087c45}
    </style>
</head>
<body>
    <main class="error-card">
        <div class="error-icon">!</div>
        <p class="muted" style="margin:22px 0 8px">JANETA · SYSTEM ERROR</p>
        <h1 style="font-size:25px;margin:0 0 10px">Halaman tidak dapat diproses</h1>
        <p class="muted" style="line-height:1.65">{{ $message ?? 'Terjadi kesalahan saat memproses permintaan Anda.' }}</p>
        <p class="muted" style="font-size:13px;margin:22px 0 8px">Request ID</p>
        <div class="request" id="janeta-error-request-id">{{ $requestId }}</div>
        <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:18px">
            <button class="primary" type="button" onclick="window.JanetaErrorReport?.reportCurrent({type:'server_page_error',message:@js($message ?? 'Halaman tidak dapat diproses'),http_status:@js($status ?? 500),request_id:@js($requestId)})">Kirim laporan ke administrator</button>
            <button type="button" onclick="window.JanetaErrorReport?.copyCurrent()">Salin detail error</button>
            <button type="button" onclick="window.location.reload()">Coba lagi</button>
        </div>
        <p class="muted" style="font-size:12px;margin-top:22px">Jika masalah berlanjut, kirim Request ID kepada administrator JANETA.</p>
    </main>
</body>
</html>
