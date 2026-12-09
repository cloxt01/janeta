<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · Janeta</title>


    <meta name="description" content="@yield('description', 'JANETA (JangkauNet NetOps Assistant): aplikasi internal untuk mendukung operasional manajemen jaringan dan perangkat.')">
    <meta name="robots" content="noindex, nofollow">

    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="JANETA">
    <meta property="og:title" content="@yield('title', 'JANETA - JangkauNet NetOps Assistant')">
    <meta property="og:description" content="@yield('description', 'Aplikasi internal JangkauNet untuk operasional manajemen jaringan dan perangkat.')">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ asset('og-image.jpg') }}?v=1">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:locale" content="id_ID">

    <!-- Twitter / X -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="@yield('title', 'JANETA - JangkauNet NetOps Assistant')">
    <meta name="twitter:description" content="@yield('description', 'Aplikasi internal JangkauNet untuk operasional manajemen jaringan dan perangkat.')">
    <meta name="twitter:image" content="{{ asset('favicon.png') }}?v=1">

    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=2">
    @vite(['resources/css/app.css', 'resources/js/app.js'])


    <script>
        (() => {
            try {
                const saved = localStorage.getItem('janeta-theme');
                const systemDark = window.matchMedia?.('(prefers-color-scheme: dark)').matches;
                document.documentElement.dataset.theme = saved === 'light' || saved === 'dark'
                    ? saved : (systemDark ? 'dark' : 'light');
            } catch (_) {
                document.documentElement.dataset.theme = 'dark';
            }
        })();
    </script>
    <style>
        :root[data-theme="dark"] {
            color-scheme: dark;
            --login-bg:#0b1220; --login-card:#111d30; --login-border:#263750;
            --login-text:#f5f8ff; --login-muted:#9aabc2; --login-input:#16243a;
        }
        :root[data-theme="light"] {
            color-scheme: light;
            --login-bg:#f4f7fc; --login-card:#fff; --login-border:#dce4f0;
            --login-text:#17243a; --login-muted:#64748b; --login-input:#f7f9fd;
        }
        .login-page {
            background:var(--login-bg)!important;
            color:var(--login-text)!important;
        }
        .login-card {
            width:min(100%,360px);
            padding:28px;
            border:1px solid var(--login-border);
            border-radius:20px;
            background:var(--login-card);
            box-shadow:0 18px 55px rgba(2,12,27,.12);
        }
        .login-input {
            border:1px solid var(--login-border)!important;
            background:var(--login-input)!important;
            color:var(--login-text)!important;
        }
        .login-input::placeholder { color:var(--login-muted)!important; }
        .login-input:focus {
            border-color:#164194!important;
            box-shadow:0 0 0 3px rgba(22,65,148,.16)!important;
            outline:0;
        }
        .login-button { background:#164194!important; color:#fff!important; }
        .login-button:hover { background:#1d50ad!important; }
        .login-button:focus-visible { outline:3px solid rgba(46,111,211,.32); outline-offset:2px; }
        .login-page label { color:var(--login-muted)!important; }
        .login-page input[type=checkbox] { accent-color:#164194; }
        :root[data-theme="light"] .login-page [class*="bg-rose-950"] { background:#fff0f1!important; }
        :root[data-theme="light"] .login-page [class*="text-rose-300"] { color:#b42335!important; }
        .login-page { background: #08090C; color: #f8fafc; }
        .login-card { width: min(100%, 320px); }
        .login-input { border: 1px solid #334155; background: #0f172a; color: #f8fafc; }
        .login-input:focus { border-color: #38bdf8; box-shadow: 0 0 0 3px rgb(56 189 248 / 25%); outline: 0; }
        .login-button { background: #f8fafc; color: #0f172a; }
        .login-button:hover { background: #e2e8f0; }
    </style>
</head>
<body class="login-page min-h-screen">
    <main class="mx-auto flex min-h-screen w-full max-w-[400px] items-center px-6 py-8">
        <div class="login-card mx-auto">
            <div style="margin-bottom: 20px;">
                <img
                    src="{{ asset('images/jangkaunet-logo.png') }}"
                    alt="JANETA Logo"
                    style="width: 140px; max-width: 100%; height: auto; display: block; margin-left: auto; margin-right: auto;"
                >
            </div>

            @if($errors->any())
                <div class="mb-4 rounded border border-rose-900/50 bg-rose-950/40 px-3 py-2.5 text-xs text-rose-300">{{ $errors->first() }}</div>
            @endif

            <form method="post" action="{{ route('api.v1.login') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="email" class="sr-only">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="Email" required autofocus autocomplete="username" class="login-input h-[46px] w-full rounded-lg px-4 text-sm placeholder:text-slate-400">
                </div>
                <div>
                    <label for="password" class="sr-only">Password</label>
                    <input id="password" name="password" type="password" placeholder="Password" required autocomplete="current-password" class="login-input h-[46px] w-full rounded-lg px-4 text-sm placeholder:text-slate-400">
                </div>
                <label class="flex cursor-pointer items-center gap-2 text-xs text-slate-300">
                    <input type="checkbox" id="show-password" class="h-3.5 w-3.5 accent-slate-100 rounded">
                    Tampilkan Password
                </label>
                <button type="submit" class="cursor-pointer login-button h-[46px] w-full rounded-lg text-sm font-semibold transition">MASUK</button>
            </form>
        </div>
    </main>
    <script>
        const password = document.getElementById('password');
        document.getElementById('show-password').addEventListener('change', (event) => {
            password.type = event.target.checked ? 'text' : 'password';
        });
    </script>
</body>
</html>
