
@php
    $layoutPreference = \Illuminate\Support\Facades\DB::table('user_dashboard_preferences')->where('user_id', auth()->id())->value('settings');
    $layoutSettings = json_decode($layoutPreference ?? '{}', true) ?: [];
    $activeUiTheme = ($layoutSettings['ui_theme'] ?? 'default') === 'naruto' ? 'naruto' : 'default';
@endphp
<!DOCTYPE html>
<html lang="id" data-ui-theme="{{ $activeUiTheme }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $activeUiTheme === 'naruto' ? 'Shinobi Command · ' . ($title ?? 'Dashboard') : (($title ?? 'Dashboard') . ' · JANETA') }}</title>

    <meta name="description" content="JANETA - JangkauNet NetOps Assistant">
    <meta name="robots" content="noindex, nofollow">

    @if($activeUiTheme === 'naruto')
        <link rel="icon" type="image/svg+xml" href="{{ asset('images/themes/naruto/sharingan.svg') }}?v=1">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Bangers&family=Rajdhani:wght@400;500;600;700&display=swap" rel="stylesheet">
    @else
        <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=2">
    @endif

    @if($activeUiTheme === 'naruto')
        <script defer src="https://cdn.jsdelivr.net/npm/@tsparticles/engine@4/tsparticles.engine.min.js"></script>
        <script defer src="https://cdn.jsdelivr.net/npm/tsparticles@4/tsparticles.bundle.min.js"></script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if($activeUiTheme === 'naruto')
        <link rel="stylesheet" href="{{ asset('css/themes/naruto.css') }}?v=7">
    @endif

    <script>
        (() => {
            try {
                const saved = localStorage.getItem('janeta-theme');
                const systemDark = window.matchMedia?.('(prefers-color-scheme: dark)').matches;
                document.documentElement.dataset.theme = saved === 'light' || saved === 'dark'
                    ? saved
                    : (systemDark ? 'dark' : 'light');
            } catch (_) {
                document.documentElement.dataset.theme = 'dark';
            }
        })();

        // Restore the desktop sidebar preference before the page is painted.
        try {
            if (localStorage.getItem('janeta-sidebar-hidden') === '1') {
                document.documentElement.classList.add('jn-sidebar-collapsed');
            }
        } catch (_) {}
    </script>

    <style>
        :root {
            color-scheme: dark;

            --jn-bg: #1f1f1f;
            --jn-sidebar: #1c1c1c;
            --jn-panel: #222222;
            --jn-panel-hover: #292929;

            --jn-text: #e5e5e5;
            --jn-muted: #929292;
            --jn-subtle: #666666;

            --jn-border: #363636;
            --jn-border-soft: rgba(255,255,255,.07);

            --jn-green: #00a34a;
            --jn-green-soft: rgba(0,163,74,.14);

            --jn-sidebar-width: 260px;
            --jn-topbar-height: 58px;
            --jn-radius: 11px;
        }

        * {
            box-sizing: border-box;
            scrollbar-width: thin;
            scrollbar-color: #444 transparent;
        }

        html {
            min-height: 100%;
            background: var(--jn-bg);
        }

        body {
            min-height: 100vh;
            margin: 0;
            background: var(--jn-bg);
            color: var(--jn-text);
            font-family: Geist, Inter, ui-sans-serif, system-ui,
            -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            font-size: 14px;
            -webkit-font-smoothing: antialiased;
        }

        a {
            color: inherit;
            text-decoration: none;
        }

        /* APP SHELL */

        .jn-app {
            min-height: 100vh;
        }

        /* SIDEBAR */

        .jn-sidebar {
            position: fixed;
            inset: 0 auto 0 0;
            z-index: 100;
            width: var(--jn-sidebar-width);
            display: flex;
            flex-direction: column;
            background: var(--jn-sidebar);
            border-right: 1px solid var(--jn-border);
            transition: transform .25s ease;
            will-change: transform;
        }

        .jn-workspace {
            transition: margin-left .25s ease;
        }

        /* Desktop collapsed mode: keep a compact icon rail. */
        @media (min-width: 901px) {
            .jn-sidebar-collapsed {
                --jn-sidebar-width: 72px;
            }

            .jn-sidebar-collapsed .jn-sidebar {
                width: 72px;
                transform: none !important;
                visibility: visible;
                pointer-events: auto;
                transition: width .25s ease;
            }

            .jn-sidebar-collapsed .jn-workspace {
                margin-left: 72px;
            }

            .jn-sidebar-collapsed .jn-sidebar-brand {
                justify-content: center;
                padding: 0;
            }

            .jn-sidebar-collapsed .jn-brand-logo {
                display: none;
            }

            /* Keep the expand control centered in the compact rail. */
            .jn-sidebar-collapsed .jn-desktop-collapse-toggle {
                margin: 0 auto;
                flex: 0 0 34px;
                transform: none;
            }

            .jn-sidebar-collapsed .jn-sidebar-scroll {
                overflow-x: visible;
                padding: 13px 9px 24px;
            }

            .jn-sidebar-collapsed .jn-sidebar-section {
                margin-top: 10px;
            }

            .jn-sidebar-collapsed .jn-section-label,
            .jn-sidebar-collapsed .jn-nav-item span,
            .jn-sidebar-collapsed .jn-nav-group > summary span,
            .jn-sidebar-collapsed .jn-nav-chevron,
            .jn-sidebar-collapsed .jn-sidebar-footer {
                display: none;
            }

            .jn-sidebar-collapsed .jn-nav-item,
            .jn-sidebar-collapsed .jn-nav-group > summary {
                width: 46px;
                height: 42px;
                min-height: 42px;
                justify-content: center;
                padding: 0;
                margin: 3px auto;
                border-radius: 9px;
            }

            .jn-sidebar-collapsed .jn-nav-item svg,
            .jn-sidebar-collapsed .jn-nav-group > summary svg {
                width: 19px;
                height: 19px;
            }

            .jn-sidebar-collapsed .jn-nav-item::after,
            .jn-sidebar-collapsed .jn-nav-group > summary::after {
                content: attr(data-tooltip);
                position: absolute;
                left: calc(100% + 12px);
                top: 50%;
                z-index: 300;
                transform: translateY(-50%) translateX(-4px);
                padding: 7px 10px;
                border: 1px solid var(--jn-border);
                border-radius: 7px;
                background: #252525;
                color: #f3f3f3;
                font-size: 12px;
                font-weight: 500;
                line-height: 1.2;
                white-space: nowrap;
                box-shadow: 0 8px 22px rgba(0,0,0,.28);
                opacity: 0;
                visibility: hidden;
                pointer-events: none;
                transition: opacity .12s ease, transform .12s ease, visibility .12s;
            }

            .jn-sidebar-collapsed .jn-nav-item:hover::after,
            .jn-sidebar-collapsed .jn-nav-group > summary:hover::after,
            .jn-sidebar-collapsed .jn-nav-item:focus-visible::after,
            .jn-sidebar-collapsed .jn-nav-group > summary:focus-visible::after {
                opacity: 1;
                visibility: visible;
                transform: translateY(-50%) translateX(0);
            }

            .jn-sidebar-collapsed .jn-nav-children {
                display: none;
                position: absolute;
                left: calc(100% + 5px);
                top: 0;
                z-index: 250;
                width: 205px;
                margin: 0;
                padding: 7px;
                border: 1px solid var(--jn-border);
                border-radius: 9px;
                background: var(--jn-sidebar);
                box-shadow: 0 12px 28px rgba(0,0,0,.35);
            }

            .jn-sidebar-collapsed .jn-nav-group {
                position: relative;
            }

            .jn-sidebar-collapsed .jn-nav-group:hover > .jn-nav-children,
            .jn-sidebar-collapsed .jn-nav-group:focus-within > .jn-nav-children,
            .jn-sidebar-collapsed .jn-nav-group[open] > .jn-nav-children {
                display: block;
            }

            .jn-sidebar-collapsed .jn-nav-children .jn-nav-item,
            .jn-sidebar-collapsed .jn-nav-children .jn-nav-group > summary {
                width: 100%;
                justify-content: flex-start;
                padding: 0 10px;
                margin: 2px 0;
            }

            .jn-sidebar-collapsed .jn-nav-children .jn-nav-item span,
            .jn-sidebar-collapsed .jn-nav-children .jn-nav-group > summary span,
            .jn-sidebar-collapsed .jn-nav-children .jn-nav-chevron {
                display: inline-flex;
            }

            .jn-sidebar-collapsed .jn-nav-children .jn-nav-item::after,
            .jn-sidebar-collapsed .jn-nav-children .jn-nav-group > summary::after {
                display: none;
            }

            .jn-sidebar-toggle {
                display: none !important;
            }
        }

        .jn-sidebar-brand {
            height: var(--jn-topbar-height);
            min-height: var(--jn-topbar-height);
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 0 20px;
            border-bottom: 1px solid var(--jn-border);
        }

        .jn-brand-mark {
            width: 26px;
            height: 26px;
            display: grid;
            place-items: center;
            overflow: hidden;
            flex-shrink: 0;
            border-radius: 7px;
            background: var(--jn-green);
        }

        .jn-brand-mark img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }

        .jn-brand-logo {
            min-width: 0;
            display: flex;
            align-items: center;
            overflow: hidden;
        }

        .jn-desktop-collapse-toggle {
            width: 34px;
            height: 34px;
            display: grid;
            place-items: center;
            flex: 0 0 auto;
            margin-left: auto;
            border: 1px solid transparent;
            border-radius: 8px;
            background: transparent;
            color: #999;
            cursor: pointer;
        }

        .jn-desktop-collapse-toggle:hover {
            background: var(--jn-panel-hover);
            border-color: var(--jn-border);
            color: var(--jn-text);
        }

        .jn-desktop-collapse-toggle svg {
            width: 17px;
            height: 17px;
        }

        @media (max-width: 900px) {
            .jn-desktop-collapse-toggle { display: none; }
        }

        .jn-brand-name {
            font-size: 14px;
            font-weight: 650;
            letter-spacing: -.3px;
            color: #ededed;
        }

        .jn-sidebar-scroll {
            flex: 1;
            min-height: 0;
            overflow-y: auto;
            padding: 13px 12px 24px;
        }

        .jn-sidebar-section {
            margin-top: 22px;
        }

        .jn-sidebar-section:first-child {
            margin-top: 0;
        }

        .jn-section-label {
            padding: 0 9px;
            margin-bottom: 8px;
            color: #888;
            font-size: 12px;
            font-weight: 550;
        }

        .jn-nav-item,
        .jn-nav-group > summary {
            position: relative;
            min-height: 38px;
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 0 10px;
            border-radius: 7px;
            color: #999;
            font-size: 13.5px;
            font-weight: 450;
            cursor: pointer;
            list-style: none;
            transition: background .15s, color .15s;
        }

        .jn-nav-group > summary::-webkit-details-marker {
            display: none;
        }

        .jn-nav-item:hover,
        .jn-nav-group > summary:hover {
            background: #292929;
            color: #f2f2f2;
        }

        .jn-nav-item.active,
        .jn-nav-group.active > summary {
            background: #303030;
            color: #fff;
        }

        .jn-nav-item.active::before {
            position: absolute;
            left: 0;
            top: 9px;
            bottom: 9px;
            width: 3px;
            content: "";
            border-radius: 0 4px 4px 0;
            background: var(--jn-green);
        }

        .jn-nav-item svg,
        .jn-nav-group > summary svg {
            width: 17px;
            height: 17px;
            flex-shrink: 0;
            stroke-width: 1.7;
        }

        .jn-nav-chevron {
            width: 13px !important;
            height: 13px !important;
            margin-left: auto;
            color: #777;
            transition: transform .2s;
        }

        .jn-nav-group[open] > summary .jn-nav-chevron {
            transform: rotate(90deg);
        }

        .jn-nav-children {
            margin: 3px 0 5px 18px;
            padding-left: 9px;
            border-left: 1px solid #3a3a3a;
        }

        .jn-nav-children .jn-nav-item,
        .jn-nav-children .jn-nav-group > summary {
            min-height: 35px;
            font-size: 12.5px;
        }

        .jn-sidebar-footer {
            padding: 12px 15px;
            border-top: 1px solid var(--jn-border);
            color: #777;
            font-size: 11px;
        }

        /* MAIN AREA */

        .jn-workspace {
            min-height: 100vh;
            margin-left: var(--jn-sidebar-width);
        }

        /* TOPBAR */

        .jn-topbar {
            position: sticky;
            top: 0;
            z-index: 80;
            height: var(--jn-topbar-height);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 20px;
            padding: 0 20px;
            background: rgba(31,31,31,.96);
            border-bottom: 1px solid var(--jn-border);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
        }

        .jn-topbar-left {
            display: flex;
            align-items: center;
            gap: 13px;
            min-width: 0;
        }

        .jn-page-heading {
            font-size: 14px;
            font-weight: 600;
            color: #ddd;
            white-space: nowrap;
        }

        .jn-mobile-toggle {
            display: none;
            width: 34px;
            height: 34px;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--jn-border);
            border-radius: 8px;
            background: transparent;
            color: var(--jn-text);
            cursor: pointer;
        }

        .jn-sidebar-toggle {
            display: inline-flex;
            flex: 0 0 auto;
            transition: background-color .15s ease, border-color .15s ease, color .15s ease;
        }

        .jn-sidebar-toggle:hover {
            background: var(--jn-panel-hover);
            border-color: var(--jn-primary);
        }

        .jn-sidebar-toggle svg {
            width: 17px;
            height: 17px;
        }

        .jn-topbar-right {
            display: flex;
            align-items: center;
            gap: 18px;
        }

        .jn-global-search {
            width: min(430px, 40vw);
            height: 40px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 0 12px;
            border: 1px solid var(--jn-border);
            border-radius: 8px;
            background: #202020;
            color: #888;
        }
        .jn-global-search { position: relative; }

        .jn-sr {
            position: absolute;
            top: calc(100% + 6px);
            left: 0;
            right: 0;
            z-index: 120;
            max-height: 70vh;
            overflow-y: auto;
            padding: 5px;
            border: 1px solid var(--jn-border);
            border-radius: 9px;
            background: #222;
            box-shadow: 0 12px 32px rgba(0,0,0,.45);
        }
        .jn-sr-item {
            display: block;
            padding: 9px 10px;
            border-radius: 7px;
            color: #ddd;
        }
        .jn-sr-item:hover,
        .jn-sr-item.active { background: #2d2d2d; }
        .jn-sr-top { display: flex; align-items: center; gap: 8px; }
        .jn-sr-title { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 13px; font-weight: 550; }
        .jn-sr-sub { margin-top: 3px; color: #888; font-size: 11.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .jn-sr-empty { padding: 14px; color: #888; font-size: 12.5px; text-align: center; }
        .jn-sr-badge { padding: 1px 7px; border-radius: 99px; font-size: 10.5px; font-weight: 600; background: rgba(255,70,70,.12); color: #ff8a8a; }
        .jn-sr-badge.ok { background: var(--jn-green-soft); color: #65d995; }

        .jn-global-search svg {
            width: 15px;
            height: 15px;
            flex-shrink: 0;
        }

        .jn-global-search input {
            width: 100%;
            min-width: 0;
            border: 0;
            outline: none;
            background: transparent;
            color: #eee;
            font: inherit;
            font-size: 13px;
        }

        .jn-global-search input::placeholder {
            color: #858585;
        }

        .jn-account {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .jn-avatar {
            width: 32px;
            height: 32px;
            display: grid;
            place-items: center;
            flex-shrink: 0;
            border-radius: 50%;
            background: #303030;
            color: #bbb;
            font-size: 11px;
            font-weight: 600;
        }

        .jn-account-name {
            max-width: 150px;
            overflow: hidden;
            color: #aaa;
            font-size: 12px;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .jn-logout {
            width: 30px;
            height: 30px;
            display: grid;
            place-items: center;
            border: 0;
            border-radius: 7px;
            background: transparent;
            color: #888;
            cursor: pointer;
        }

        .jn-logout:hover {
            background: rgba(255,70,70,.1);
            color: #ff7777;
        }

        /* CONTENT */

        .jn-main {
            width: 100%;
            max-width: 1800px;
            min-height: calc(100vh - var(--jn-topbar-height));
            margin: 0 auto;
            padding: 25px 22px 35px;
        }

        .jn-breadcrumb {
            display: flex;
            align-items: center;
            gap: 7px;
            margin-bottom: 17px;
            color: #888;
            font-size: 12px;
        }

        .jn-breadcrumb svg {
            width: 13px;
            height: 13px;
        }

        .jn-alert {
            margin-bottom: 18px;
            padding: 12px 14px;
            border: 1px solid;
            border-radius: 8px;
            font-size: 13px;
        }

        .jn-alert-success {
            background: rgba(16,185,129,.07);
            border-color: rgba(16,185,129,.2);
            color: #6ee7b7;
        }

        .jn-alert-error {
            background: rgba(244,63,94,.07);
            border-color: rgba(244,63,94,.2);
            color: #fda4af;
        }

        /* SHARED CARD STYLE */

        .jn-card {
            background: var(--jn-panel);
            border: 1px solid var(--jn-border);
            border-radius: var(--jn-radius);
        }

        .jn-card-header {
            padding: 17px 17px 0;
        }

        .jn-card-title {
            color: #e5e5e5;
            font-size: 14px;
            font-weight: 600;
        }

        .jn-card-description {
            margin-top: 4px;
            color: #888;
            font-size: 12px;
        }

        /* MOBILE */

        .jn-sidebar-backdrop {
            display: none;
        }

        /* JANETA DARK PAGINATION */

        .jn-pagination nav {
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .jn-pagination nav > div:first-child {
            color: #888;
            font-size: 12px;
        }

        .jn-pagination nav > div:last-child > span,
        .jn-pagination nav > div:last-child > a {
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .jn-pagination a,
        .jn-pagination span[aria-current="page"] span,
        .jn-pagination span[aria-disabled="true"] span {
            min-width: 32px;
            min-height: 32px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 9px;
            border: 1px solid #363636;
            border-radius: 7px;
            background: #252525;
            color: #aaa;
            font-size: 12px;
        }

        .jn-pagination a:hover {
            background: #303030;
            color: #fff;
        }

        .jn-pagination span[aria-current="page"] span {
            background: #17452d;
            border-color: #23663e;
            color: #65d995;
        }

        .jn-pagination span[aria-disabled="true"] span {
            opacity: .4;
        }


        @media(max-width: 900px) {
            .jn-sidebar {
                transform: translateX(-100%);
            }

            .jn-sidebar.open {
                transform: translateX(0);
            }

            .jn-sidebar-backdrop.show {
                position: fixed;
                inset: 0;
                z-index: 90;
                display: block;
                background: rgba(0,0,0,.6);
                backdrop-filter: blur(3px);
            }

            .jn-workspace {
                margin-left: 0;
            }

            .jn-mobile-toggle {
                display: flex;
            }

            .jn-main {
                padding: 20px 16px 30px;
            }
        }

        @media(max-width: 600px) {
            .jn-topbar {
                padding: 0 13px;
            }

            .jn-topbar-right {
                gap: 10px;
            }

            .jn-global-search {
                width: 36px;
                height: 36px;
                justify-content: center;
                padding: 0;
                border: 0;
                background: transparent;
            }

            .jn-global-search input {
                display: none;
            }

            .jn-account-name,
            .jn-logout {
                display: none;
            }

            .jn-main {
                padding: 17px 12px 25px;
            }
        }

        @media(prefers-reduced-motion:reduce) {
            *,
            *::before,
            *::after {
                transition-duration: .01ms !important;
                animation-duration: .01ms !important;
            }
        }

        /* JANETA THEME SYSTEM — shared content surfaces */
        :root {
            color-scheme: dark;
            --jn-primary: #164194;
            --jn-primary-hover: #1d50ad;
            --jn-primary-soft: rgba(22,65,148,.18);
            --jn-accent: var(--jn-primary);
            --jn-accent-hover: var(--jn-primary-hover);
            --jn-accent-soft: var(--jn-primary-soft);
        }
        :root[data-theme="light"] {
            color-scheme: light;
            --jn-bg: #f3f6fb;
            --jn-sidebar: #ffffff;
            --jn-panel: #ffffff;
            --jn-panel-hover: #f1f5f9;
            --jn-surface: #ffffff;
            --jn-surface-2: #f8fafc;
            --jn-active: #e8eef9;
            --jn-border: #dbe3ef;
            --jn-border-soft: rgba(15,23,42,.08);
            --jn-line: #e2e8f0;
            --jn-line-soft: #edf1f6;
            --jn-line-input: #cbd5e1;
            --jn-text: #334155;
            --jn-text-strong: #172033;
            --jn-text-muted: #64748b;
            --jn-muted: #64748b;
            --jn-subtle: #94a3b8;
            --jn-accent: #164194;
            --jn-accent-hover: #1d50ad;
            --jn-accent-soft: rgba(22,65,148,.10);
            --jn-ok-bg: #ecfdf5;
            --jn-ok-border: #a7f3d0;
            --jn-danger-bg: #fff1f2;
            --jn-danger-border: #fecdd3;
            --jn-warn-bg: #fffbeb;
            --jn-warn-border: #fde68a;
        }

        :root[data-theme="light"] html,
        :root[data-theme="light"] body { background: var(--jn-bg); color: var(--jn-text); }
        :root[data-theme="light"] .jn-sidebar,
        :root[data-theme="light"] .jn-card,
        :root[data-theme="light"] .jn-section { background: #fff; }
        :root[data-theme="light"] .jn-sidebar-brand { background: #fff; }
        :root[data-theme="light"] .jn-topbar { background: rgba(255,255,255,.94); }
        :root[data-theme="light"] .jn-brand-name,
        :root[data-theme="light"] .jn-page-heading,
        :root[data-theme="light"] .jn-card-title,
        :root[data-theme="light"] .jn-section-title,
        :root[data-theme="light"] .jn-row dd { color: #172033; }
        :root[data-theme="light"] .jn-section-label,
        :root[data-theme="light"] .jn-sidebar-footer,
        :root[data-theme="light"] .jn-breadcrumb,
        :root[data-theme="light"] .jn-card-description,
        :root[data-theme="light"] .jn-section-sub,
        :root[data-theme="light"] .jn-row dt { color: #64748b; }
        :root[data-theme="light"] .jn-nav-item,
        :root[data-theme="light"] .jn-nav-group > summary { color: #475569; }
        :root[data-theme="light"] .jn-nav-item:hover,
        :root[data-theme="light"] .jn-nav-group > summary:hover { background: #f1f5f9; color: #0f172a; }
        :root[data-theme="light"] .jn-nav-item.active,
        :root[data-theme="light"] .jn-nav-group.active > summary { background: #e8eef9; color: #164194; }
        :root[data-theme="light"] .jn-global-search,
        :root[data-theme="light"] .jn-sr { background: #fff; color: #64748b; }
        :root[data-theme="light"] .jn-global-search input { color: #1e293b; }
        :root[data-theme="light"] .jn-global-search input::placeholder { color: #94a3b8; }
        :root[data-theme="light"] .jn-sr-item { color: #334155; }
        :root[data-theme="light"] .jn-sr-item:hover,
        :root[data-theme="light"] .jn-sr-item.active { background: #f1f5f9; }
        :root[data-theme="light"] .jn-account-name { color: #64748b; }
        :root[data-theme="light"] .jn-avatar { background: #e2e8f0; color: #334155; }
        :root[data-theme="light"] .jn-mobile-toggle,
        :root[data-theme="light"] .jn-logout { color: #334155; }
        :root[data-theme="light"] .jn-pagination a,
        :root[data-theme="light"] .jn-pagination span[aria-current="page"] span,
        :root[data-theme="light"] .jn-pagination span[aria-disabled="true"] span { background: #fff; border-color: #dbe3ef; color: #475569; }
        :root[data-theme="light"] .jn-pagination span[aria-current="page"] span { background: #e8eef9; border-color: #b8c9e8; color: #164194; }

        .jn-theme-toggle {
            width: 34px; height: 34px; display: inline-flex; align-items: center; justify-content: center;
            flex: 0 0 auto; border: 1px solid var(--jn-border); border-radius: 8px;
            background: var(--jn-panel); color: var(--jn-text); cursor: pointer;
        }
        .jn-theme-toggle:hover { background: var(--jn-panel-hover); }
        .jn-theme-toggle svg { width: 16px; height: 16px; }

        /* Global primary action: blue in both themes, never green. */
        .jn-btn-primary,
        .jn-main button[type="submit"]:not(.jn-logout),
        .jn-main a.jn-btn-primary {
            --tw-bg-opacity: 1;
        }
        .jn-btn-primary { background: #164194; color: #fff; }
        .jn-btn-primary:hover:not(:disabled) { background: #1d50ad; }

        /* Legacy arbitrary Tailwind colors used throughout existing feature pages. */
        :root[data-theme="light"] .jn-main [class~="bg-[#1c1c1c]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#171717]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#17191d]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#202020]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#222]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#222222]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#232323]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#242424]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#292929]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#2a2a2a]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#2c2c2c]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#303030]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#3a3a3a]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#3b3b3b]"] { background-color: #fff !important; }
        :root[data-theme="light"] .jn-main [class~="text-[#f2f2f2]"],
        :root[data-theme="light"] .jn-main [class~="text-[#f2f2f2]"],
        :root[data-theme="light"] .jn-main [class~="text-[#e5e5e5]"],
        :root[data-theme="light"] .jn-main [class~="text-[#e6e6e6]"],
        :root[data-theme="light"] .jn-main [class~="text-[#eee]"],
        :root[data-theme="light"] .jn-main [class~="text-[#ddd]"],
        :root[data-theme="light"] .jn-main [class~="text-[#d6d6d6]"],
        :root[data-theme="light"] .jn-main [class~="text-[#d0d0d0]"],
        :root[data-theme="light"] .jn-main [class~="text-[#ccc]"],
        :root[data-theme="light"] .jn-main [class~="text-[#c4c4c4]"],
        :root[data-theme="light"] .jn-main [class~="text-[#bbb]"],
        :root[data-theme="light"] .jn-main [class~="text-[#aaa]"],
        :root[data-theme="light"] .jn-main [class~="text-[#999]"] { color: #1e293b !important; }
        :root[data-theme="light"] .jn-main [class~="text-[#a0a0a0]"],
        :root[data-theme="light"] .jn-main [class~="text-[#8a8a8a]"],
        :root[data-theme="light"] .jn-main [class~="text-[#888]"],
        :root[data-theme="light"] .jn-main [class~="text-[#777]"],
        :root[data-theme="light"] .jn-main [class~="text-[#666]"],
        :root[data-theme="light"] .jn-main [class~="text-[#555]"] { color: #64748b !important; }
        :root[data-theme="light"] .jn-main [class~="border-[#3a3a3a]"],
        :root[data-theme="light"] .jn-main [class~="border-[#363636]"],
        :root[data-theme="light"] .jn-main [class~="border-[#303030]"],
        :root[data-theme="light"] .jn-main [class~="border-[#2e2e2e]"],
        :root[data-theme="light"] .jn-main [class~="border-[#2a2a2a]"],
        :root[data-theme="light"] .jn-main [class~="border-[#262626]"],
        :root[data-theme="light"] .jn-main [class~="border-[#333]"] { border-color: #e2e8f0 !important; }

        /* Old green primary utility classes become JANETA blue; status greens stay semantic. */
        .jn-main [class~="bg-[#0b8a3e]"] { background-color: #164194 !important; }
        .jn-main [class~="hover:bg-[#0da048]"]:hover { background-color: #1d50ad !important; }
        .jn-main [class~="bg-emerald-700"] { background-color: #164194 !important; }
        .jn-main [class~="hover:bg-emerald-600"]:hover { background-color: #1d50ad !important; }
        :root[data-theme="light"] .jn-main [class~="bg-[#0b8a3e]"] { color: #fff !important; }

        /* Light theme content: cards, panels, tables, filters and form controls. */
        :root[data-theme="light"] .jn-main { color: #334155; }
        :root[data-theme="light"] .jn-main [class~="bg-[#17191d]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#1c1c1c]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#202020]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#222222]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#242424]"],
        :root[data-theme="light"] .jn-main [class~="bg-[#0d0f12]"],
        :root[data-theme="light"] .jn-main [class~="bg-gray-950"],
        :root[data-theme="light"] .jn-main [class~="bg-gray-900"],
        :root[data-theme="light"] .jn-main [class~="bg-neutral-950"],
        :root[data-theme="light"] .jn-main [class~="bg-neutral-900"],
        :root[data-theme="light"] .jn-main [class~="bg-slate-900"],
        :root[data-theme="light"] .jn-main [class~="bg-slate-950"] {
            background-color: #fff !important;
        }
        :root[data-theme="light"] .jn-main [class~="bg-gray-800"],
        :root[data-theme="light"] .jn-main [class~="bg-neutral-800"],
        :root[data-theme="light"] .jn-main [class~="bg-slate-800"] {
            background-color: #f8fafc !important;
        }
        :root[data-theme="light"] .jn-main [class~="text-white"],
        :root[data-theme="light"] .jn-main [class~="text-gray-100"],
        :root[data-theme="light"] .jn-main [class~="text-gray-200"],
        :root[data-theme="light"] .jn-main [class~="text-gray-300"],
        :root[data-theme="light"] .jn-main [class~="text-slate-100"],
        :root[data-theme="light"] .jn-main [class~="text-slate-200"],
        :root[data-theme="light"] .jn-main [class~="text-slate-300"] { color: #1e293b !important; }
        :root[data-theme="light"] .jn-main [class~="text-gray-400"],
        :root[data-theme="light"] .jn-main [class~="text-gray-500"],
        :root[data-theme="light"] .jn-main [class~="text-slate-400"],
        :root[data-theme="light"] .jn-main [class~="text-slate-500"] { color: #64748b !important; }
        :root[data-theme="light"] .jn-main [class~="border-white/10"],
        :root[data-theme="light"] .jn-main [class~="border-gray-700"],
        :root[data-theme="light"] .jn-main [class~="border-gray-800"],
        :root[data-theme="light"] .jn-main [class~="border-slate-700"],
        :root[data-theme="light"] .jn-main [class~="border-slate-800"] { border-color: #e2e8f0 !important; }
        :root[data-theme="light"] .jn-main input:not([type="checkbox"]):not([type="radio"]),
        :root[data-theme="light"] .jn-main select,
        :root[data-theme="light"] .jn-main textarea {
            background-color: #fff !important; color: #1e293b !important; border-color: #cbd5e1 !important;
        }
        :root[data-theme="light"] .jn-main input::placeholder,
        :root[data-theme="light"] .jn-main textarea::placeholder { color: #94a3b8 !important; }
        :root[data-theme="light"] .jn-main table { color: #334155; }
        :root[data-theme="light"] .jn-main thead,
        :root[data-theme="light"] .jn-main [class~="bg-[#111315]"] { background-color: #f8fafc !important; }
        :root[data-theme="light"] .jn-main tbody tr { border-color: #e2e8f0; }
        :root[data-theme="light"] .jn-main code,
        :root[data-theme="light"] .jn-main pre { color: #334155; }

        @media (prefers-reduced-motion: no-preference) {
            body, .jn-sidebar, .jn-topbar, .jn-card, .jn-section, .jn-theme-toggle {
                transition: background-color .18s ease, color .18s ease, border-color .18s ease;
            }
        }
    

        /* JANETA UI CONSISTENCY PASS — interaction states, typography and form controls */
        :root {
            --jn-primary: #164194;
            --jn-primary-hover: #1d50ad;
            --jn-primary-pressed: #123778;
            --jn-focus-ring: rgba(22,65,148,.28);
            --jn-control-bg: #202020;
            --jn-control-border: #414141;
            --jn-control-placeholder: #858585;
            --jn-hover-bg: #292929;
            --jn-selected-bg: rgba(22,65,148,.20);
            --jn-selected-border: rgba(80,130,220,.55);
        }

        :root[data-theme="light"] {
            color-scheme: light;
            --jn-bg: #f4f6fa;
            --jn-sidebar: #ffffff;
            --jn-panel: #ffffff;
            --jn-panel-hover: #f8fafc;
            --jn-text: #334155;
            --jn-text-strong: #0f172a;
            --jn-text-muted: #64748b;
            --jn-muted: #64748b;
            --jn-subtle: #94a3b8;
            --jn-border: #e2e8f0;
            --jn-control-bg: #ffffff;
            --jn-control-border: #cbd5e1;
            --jn-control-placeholder: #94a3b8;
            --jn-hover-bg: #f1f5f9;
            --jn-selected-bg: #eaf0fb;
            --jn-selected-border: #b8c9e8;
            --jn-focus-ring: rgba(22,65,148,.18);
        }

        /* Brand and navigation selection use blue; semantic success indicators remain green. */
        .jn-brand-mark,
        .jn-nav-item.active::before { background: var(--jn-primary); }
        .jn-nav-item:active,
        .jn-nav-group > summary:active { background: var(--jn-selected-bg); }
        .jn-nav-item:focus-visible,
        .jn-nav-group > summary:focus-visible,
        .jn-theme-toggle:focus-visible,
        .jn-mobile-toggle:focus-visible,
        .jn-logout:focus-visible {
            outline: 2px solid var(--jn-primary);
            outline-offset: 2px;
        }

        /* Typography: readable hierarchy in both themes. */
        .jn-main { color: var(--jn-text); }
        .jn-main h1, .jn-main h2, .jn-main h3, .jn-main h4,
        .jn-main .jn-page-title, .jn-main .jn-section-title,
        .jn-main .jn-card-title { color: var(--jn-text-strong, #e5e5e5); }
        .jn-main p, .jn-main .text-muted, .jn-main .jn-card-description {
            color: var(--jn-text-muted, #929292);
        }
        :root[data-theme="light"] body { color: #334155; }
        :root[data-theme="light"] .jn-main { color: #334155; }
        :root[data-theme="light"] .jn-main h1,
        :root[data-theme="light"] .jn-main h2,
        :root[data-theme="light"] .jn-main h3,
        :root[data-theme="light"] .jn-main h4,
        :root[data-theme="light"] .jn-main label,
        :root[data-theme="light"] .jn-main th,
        :root[data-theme="light"] .jn-main strong { color: #172033; }
        :root[data-theme="light"] .jn-main small,
        :root[data-theme="light"] .jn-main .text-xs,
        :root[data-theme="light"] .jn-main .text-sm { color: #64748b; }

        /* Consistent hover, pressed, selected and keyboard focus states. */
        .jn-main a, .jn-main button, .jn-main [role="button"],
        .jn-main input, .jn-main select, .jn-main textarea,
        .jn-main [tabindex]:not([tabindex="-1"]) {
            transition: background-color .15s ease, border-color .15s ease,
                        color .15s ease, box-shadow .15s ease;
        }
        .jn-main a:focus-visible,
        .jn-main button:focus-visible,
        .jn-main [role="button"]:focus-visible,
        .jn-main input:focus-visible,
        .jn-main select:focus-visible,
        .jn-main textarea:focus-visible,
        .jn-main [tabindex]:not([tabindex="-1"]):focus-visible {
            outline: 2px solid var(--jn-primary);
            outline-offset: 2px;
        }
        .jn-main button:active:not(:disabled),
        .jn-main [role="button"]:active,
        .jn-main a[aria-current="page"]:active {
            transform: translateY(1px);
        }
        .jn-main button:disabled,
        .jn-main input:disabled,
        .jn-main select:disabled,
        .jn-main textarea:disabled {
            cursor: not-allowed;
            opacity: .55;
        }

        /* Form controls share one neutral surface and blue focus treatment. */
        .jn-main input:not([type="checkbox"]):not([type="radio"]):not([type="range"]),
        .jn-main select,
        .jn-main textarea {
            color: var(--jn-text);
            background-color: var(--jn-control-bg);
            border-color: var(--jn-control-border);
        }
        .jn-main input::placeholder,
        .jn-main textarea::placeholder { color: var(--jn-control-placeholder); opacity: 1; }
        .jn-main input:focus,
        .jn-main select:focus,
        .jn-main textarea:focus {
            border-color: var(--jn-primary) !important;
            box-shadow: 0 0 0 3px var(--jn-focus-ring);
            outline: none;
        }
        :root[data-theme="light"] .jn-main input:not([type="checkbox"]):not([type="radio"]):not([type="range"]),
        :root[data-theme="light"] .jn-main select,
        :root[data-theme="light"] .jn-main textarea {
            color: #1e293b;
            background-color: #fff;
            border-color: #cbd5e1;
        }
        :root[data-theme="light"] .jn-main input::placeholder,
        :root[data-theme="light"] .jn-main textarea::placeholder { color: #94a3b8; }

        /* Tables: subtle row hover without overriding status badges or semantic colors. */
        .jn-main table tbody tr { transition: background-color .15s ease; }
        .jn-main table tbody tr:hover { background-color: var(--jn-hover-bg); }
        .jn-main table tbody tr[aria-selected="true"],
        .jn-main table tbody tr.selected { background-color: var(--jn-selected-bg); }
        :root[data-theme="light"] .jn-main table th {
            color: #475569;
            background-color: #f8fafc;
        }
        :root[data-theme="light"] .jn-main table td { color: #334155; }

        /* Shared active treatment for tabs, filters and pagination. */
        .jn-main [role="tab"][aria-selected="true"],
        .jn-main [aria-current="page"],
        .jn-main .active:not(.jn-alert):not(.jn-sr-badge) {
            --tw-ring-color: var(--jn-primary);
        }
        .jn-pagination a:hover { background: var(--jn-hover-bg); color: var(--jn-text); }
        .jn-pagination span[aria-current="page"] span {
            background: var(--jn-primary);
            border-color: var(--jn-primary);
            color: #fff;
        }
        .jn-pagination a:focus-visible { outline: 2px solid var(--jn-primary); outline-offset: 2px; }

        @media (prefers-reduced-motion: reduce) {
            .jn-main a, .jn-main button, .jn-main [role="button"],
            .jn-main input, .jn-main select, .jn-main textarea,
            .jn-main table tbody tr { transition: none !important; }
            .jn-main button:active:not(:disabled),
            .jn-main [role="button"]:active { transform: none; }
        }


        /* =========================================================
           JANETA MONITORING DESIGN SYSTEM
           Restrained, data-first surfaces inspired by NOC consoles.
           Shared by every page rendered through this dashboard shell.
        ========================================================= */
        :root {
            --jn-bg: #101820;
            --jn-sidebar: #111b27;
            --jn-panel: #162333;
            --jn-panel-raised: #1a2a3c;
            --jn-panel-hover: #203247;
            --jn-surface: #142131;
            --jn-surface-2: #19283a;
            --jn-text: #dce5ef;
            --jn-text-strong: #f2f6fb;
            --jn-muted: #9aaabd;
            --jn-subtle: #71839a;
            --jn-border: #2a3b50;
            --jn-border-soft: rgba(166,188,211,.13);
            --jn-green: #35c58a;
            --jn-green-soft: rgba(53,197,138,.12);
            --jn-blue: #6ba8e8;
            --jn-blue-soft: rgba(107,168,232,.12);
            --jn-amber: #e7ad55;
            --jn-amber-soft: rgba(231,173,85,.12);
            --jn-red: #e4777e;
            --jn-red-soft: rgba(228,119,126,.12);
            --jn-radius: 9px;
            --jn-shadow: 0 8px 24px rgba(0,0,0,.12);
            --jn-focus: 0 0 0 3px rgba(107,168,232,.22);
        }

        :root[data-theme="light"] {
            --jn-bg: #f3f6fa;
            --jn-sidebar: #ffffff;
            --jn-panel: #ffffff;
            --jn-panel-raised: #ffffff;
            --jn-panel-hover: #f2f6fb;
            --jn-surface: #ffffff;
            --jn-surface-2: #f7f9fc;
            --jn-text: #42536a;
            --jn-text-strong: #17283e;
            --jn-muted: #687b92;
            --jn-subtle: #8b9aab;
            --jn-border: #dbe3ed;
            --jn-border-soft: rgba(37,59,86,.10);
            --jn-green: #168b61;
            --jn-green-soft: rgba(22,139,97,.09);
            --jn-blue: #3478bd;
            --jn-blue-soft: rgba(52,120,189,.09);
            --jn-amber: #b87920;
            --jn-amber-soft: rgba(184,121,32,.10);
            --jn-red: #c64f5c;
            --jn-red-soft: rgba(198,79,92,.09);
            --jn-shadow: 0 5px 18px rgba(31,55,82,.055);
            --jn-focus: 0 0 0 3px rgba(52,120,189,.15);
        }

        html, body { background: var(--jn-bg); color: var(--jn-text); }
        body { font-family: Inter, "Segoe UI", sans-serif; letter-spacing: 0; }
        ::selection { background: var(--jn-blue-soft); color: var(--jn-text-strong); }
        :focus-visible { outline: none; box-shadow: var(--jn-focus); }

        .jn-sidebar { background: var(--jn-sidebar); border-color: var(--jn-border); }
        .jn-sidebar-brand, .jn-topbar { border-color: var(--jn-border); }
        .jn-topbar {
            background: color-mix(in srgb, var(--jn-bg) 94%, transparent);
            box-shadow: 0 1px 0 var(--jn-border-soft);
        }
        .jn-page-heading, .jn-brand-name { color: var(--jn-text-strong); }
        .jn-nav-item, .jn-nav-group > summary { color: var(--jn-muted); }
        .jn-nav-item:hover, .jn-nav-group > summary:hover { background: var(--jn-panel-hover); color: var(--jn-text-strong); }
        .jn-nav-item.active, .jn-nav-group.active > summary { background: var(--jn-blue-soft); color: var(--jn-text-strong); }
        .jn-nav-item.active::before { background: var(--jn-blue); }
        .jn-section-label { color: var(--jn-subtle); text-transform: uppercase; letter-spacing: .075em; font-size: 10px; font-weight: 650; }
        .jn-main { max-width: 1920px; padding-top: 22px; }
        .jn-card, .jn-panel, .jn-section, [class*="rounded"][class*="border"] {
            border-color: var(--jn-border);
        }
        .jn-card {
            background: var(--jn-panel);
            border-radius: var(--jn-radius);
            box-shadow: var(--jn-shadow);
        }
        .jn-card-header { padding: 15px 16px 0; }
        .jn-card-title { color: var(--jn-text-strong); font-weight: 620; }
        .jn-card-description { color: var(--jn-muted); }

        /* Shared data surfaces: tables remain compact and scannable. */
        table { border-collapse: separate; border-spacing: 0; }
        thead th {
            color: var(--jn-muted);
            background: var(--jn-surface-2);
            font-size: 10px;
            font-weight: 650;
            letter-spacing: .065em;
            text-transform: uppercase;
            border-bottom: 1px solid var(--jn-border);
        }
        tbody td { border-bottom: 1px solid var(--jn-border-soft); color: var(--jn-text); }
        tbody tr:last-child td { border-bottom: 0; }
        tbody tr:hover td { background: var(--jn-panel-hover); }
        th, td { vertical-align: middle; }
        hr { border-color: var(--jn-border); opacity: 1; }

        /* Form controls share consistent sizing, focus and contrast. */
        input:not([type="checkbox"]):not([type="radio"]),
        select, textarea {
            color: var(--jn-text-strong);
            background: var(--jn-surface);
            border: 1px solid var(--jn-border);
            border-radius: 7px;
        }
        input::placeholder, textarea::placeholder { color: var(--jn-subtle); }
        input:focus, select:focus, textarea:focus {
            border-color: var(--jn-blue);
            outline: none;
            box-shadow: var(--jn-focus);
        }
        button { transition: background-color .14s ease, border-color .14s ease, color .14s ease; }
        button:disabled { cursor: not-allowed; opacity: .55; }

        /* Status colors are semantic and restrained, not decorative. */
        .text-green-500, .text-green-600, .text-emerald-500, .text-emerald-600 { color: var(--jn-green) !important; }
        .text-red-500, .text-red-600, .text-rose-500, .text-rose-600 { color: var(--jn-red) !important; }
        .text-amber-500, .text-amber-600, .text-yellow-500 { color: var(--jn-amber) !important; }
        .bg-green-500\/10, .bg-emerald-500\/10 { background: var(--jn-green-soft) !important; }
        .bg-red-500\/10, .bg-rose-500\/10 { background: var(--jn-red-soft) !important; }
        .bg-amber-500\/10, .bg-yellow-500\/10 { background: var(--jn-amber-soft) !important; }

        :root[data-theme="light"] .jn-sidebar,
        :root[data-theme="light"] .jn-sidebar-brand,
        :root[data-theme="light"] .jn-topbar { color: var(--jn-text); }
        :root[data-theme="light"] .jn-nav-item:hover,
        :root[data-theme="light"] .jn-nav-group > summary:hover { color: var(--jn-text-strong); }
        :root[data-theme="light"] .jn-global-search { background: var(--jn-surface); border-color: var(--jn-border); }
        :root[data-theme="light"] .jn-global-search input { color: var(--jn-text-strong); }
        :root[data-theme="light"] .jn-avatar { background: var(--jn-surface-2); color: var(--jn-text); }
        :root[data-theme="light"] .jn-logout { color: var(--jn-muted); }
        :root[data-theme="light"] .jn-sidebar-collapsed .jn-nav-item::after,
        :root[data-theme="light"] .jn-sidebar-collapsed .jn-nav-group > summary::after {
            background: #17283e; color: #fff; border-color: #17283e;
        }

        @media (max-width: 900px) {
            .jn-main { padding: 18px 15px 28px; }
        }

    </style>
<style id="janeta-theme-system">
/* ===== janeta-design-refresh ===== */
/* JANETA DESIGN SYSTEM — cohesive dark/light surfaces */
:root {
  --jn-primary:#164194; --jn-primary-hover:#1d50ad; --jn-primary-pressed:#123575;
  --jn-focus:rgba(46,111,211,.32); --jn-radius:14px;
}
:root[data-theme="dark"] {
  color-scheme:dark;
  --jn-bg:#0b1220; --jn-sidebar:#0e1728; --jn-panel:#111d30; --jn-panel-hover:#17263d;
  --jn-surface:#111d30; --jn-surface-2:#16243a; --jn-active:rgba(44,102,190,.19);
  --jn-text:#e8eef8; --jn-text-strong:#f5f8ff; --jn-text-muted:#9aaac0; --jn-muted:#9aaac0;
  --jn-border:#263750; --jn-line:#263750; --jn-line-soft:rgba(148,163,184,.12);
  --jn-primary-soft:rgba(38,95,184,.2);
}
:root[data-theme="light"] {
  color-scheme:light;
  --jn-bg:#f4f7fc; --jn-sidebar:#fff; --jn-panel:#fff; --jn-panel-hover:#f4f7fc;
  --jn-surface:#fff; --jn-surface-2:#f7f9fd; --jn-active:#eaf0fb;
  --jn-text:#334155; --jn-text-strong:#17243a; --jn-text-muted:#64748b; --jn-muted:#64748b;
  --jn-border:#dce4f0; --jn-line:#e3eaf3; --jn-line-soft:#edf1f7;
  --jn-primary-soft:rgba(22,65,148,.09);
}
html,body { background:var(--jn-bg); color:var(--jn-text); }
.jn-sidebar { background:var(--jn-sidebar); border-color:var(--jn-border); box-shadow:8px 0 30px rgba(2,12,27,.05); }
.jn-sidebar-brand,.jn-sidebar-footer { border-color:var(--jn-border); }
.jn-brand-mark { background:var(--jn-primary)!important; box-shadow:0 5px 14px rgba(22,65,148,.22); }
.jn-brand-name,.jn-page-heading { color:var(--jn-text-strong)!important; }
.jn-section-label,.jn-sidebar-footer { color:var(--jn-text-muted)!important; }
.jn-nav-item,.jn-nav-group>summary { color:var(--jn-text-muted); border-radius:9px; min-height:40px; }
.jn-nav-item:hover,.jn-nav-group>summary:hover { background:var(--jn-panel-hover); color:var(--jn-text-strong); }
.jn-nav-item.active,.jn-nav-group.active>summary { color:var(--jn-primary)!important; background:var(--jn-active)!important; font-weight:650; }
.jn-nav-item.active::before { background:var(--jn-primary)!important; }
.jn-nav-children { border-color:var(--jn-border); }
.jn-topbar { background:color-mix(in srgb,var(--jn-sidebar) 92%,transparent); border-color:var(--jn-border); }
.jn-global-search,.jn-sr { background:var(--jn-surface-2); border-color:var(--jn-border); color:var(--jn-text-muted); }
.jn-global-search input { color:var(--jn-text-strong); }
.jn-global-search input::placeholder { color:var(--jn-text-muted); }
.jn-sr-item { color:var(--jn-text); }
.jn-sr-item:hover,.jn-sr-item.active { background:var(--jn-panel-hover); }
.jn-account-name { color:var(--jn-text-muted); }
.jn-avatar { background:var(--jn-active); color:var(--jn-primary); }
.jn-mobile-toggle,.jn-logout { color:var(--jn-text-muted); border-color:var(--jn-border); }
.jn-main { color:var(--jn-text); }
.jn-breadcrumb { color:var(--jn-text-muted); }
.jn-card,.jn-section { background:var(--jn-panel); border:1px solid var(--jn-border); border-radius:var(--jn-radius); box-shadow:0 8px 26px rgba(2,12,27,.035); }
.jn-card-title,.jn-section-title { color:var(--jn-text-strong); }
.jn-card-description,.jn-section-sub { color:var(--jn-text-muted); }

/* Controls: explicit foregrounds in BOTH themes; never inherit accidental text colors. */
.jn-main button,.jn-main [role="button"],.jn-main input,.jn-main select,.jn-main textarea { font:inherit; }
.jn-main button:focus-visible,.jn-main a:focus-visible,.jn-main input:focus-visible,
.jn-main select:focus-visible,.jn-main textarea:focus-visible,.jn-topbar button:focus-visible,
.jn-sidebar a:focus-visible,.jn-sidebar summary:focus-visible {
  outline:3px solid var(--jn-focus)!important; outline-offset:2px!important;
}
.jn-main button:disabled { cursor:not-allowed; opacity:.55; }
.jn-main input:not([type=checkbox]):not([type=radio]),.jn-main select,.jn-main textarea {
  color:var(--jn-text-strong); background:var(--jn-surface-2); border-color:var(--jn-border);
}
.jn-main input::placeholder,.jn-main textarea::placeholder { color:var(--jn-text-muted); opacity:1; }
.jn-main input[type=checkbox],.jn-main input[type=radio] { accent-color:var(--jn-primary); }
.jn-main button[class~="bg-[#164194]"],
.jn-main a[class~="bg-[#164194]"],
.jn-main [class~="jn-btn-primary"] {
  color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important;
}
.jn-main button[class~="bg-[#164194]"]:hover,
.jn-main a[class~="bg-[#164194]"]:hover,
.jn-main [class~="jn-btn-primary"]:hover { color:#fff!important; background:var(--jn-primary-hover)!important; }
.jn-main button[class~="bg-[#164194]"]:active,
.jn-main a[class~="bg-[#164194]"]:active { background:var(--jn-primary-pressed)!important; }
.jn-main .oi .oi-btn.primary { color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important; }
.jn-main .oi .oi-btn.primary:hover { color:#fff!important; background:var(--jn-primary-hover)!important; }
.jn-main .oi .oi-btn:not(.primary) { color:var(--jn-text)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.jn-main .oi .oi-btn:not(.primary):hover { background:var(--jn-panel-hover)!important; color:var(--jn-text-strong)!important; }

/* Tables, dropdowns, tabs and pagination */
.jn-main table { color:var(--jn-text); }
.jn-main thead th { color:var(--jn-text-muted); border-color:var(--jn-line); }
.jn-main tbody td { color:var(--jn-text); border-color:var(--jn-line); }
.jn-main tbody tr:hover { background:var(--jn-panel-hover); }
.jn-pagination a,.jn-pagination span[aria-current="page"] span,.jn-pagination span[aria-disabled="true"] span {
  color:var(--jn-text-muted); background:var(--jn-surface-2); border-color:var(--jn-border);
}
.jn-pagination a:hover { color:var(--jn-text-strong); background:var(--jn-panel-hover); }
.jn-pagination span[aria-current="page"] span { color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important; }

/* ONT Inspector — analytics workspace */
.jn-main .oi { --g:var(--jn-primary); --oi-trk:var(--jn-line); --oi-line:var(--jn-line); --oi-mute:var(--jn-text-muted); color:var(--jn-text); }
.jn-main .oi .oi-card { background:var(--jn-panel); border-color:var(--jn-border); border-radius:16px; box-shadow:0 8px 26px rgba(2,12,27,.04); }
.jn-main .oi .oi-title,.jn-main .oi .oi-k strong,.jn-main .oi .oi-ch h3 { color:var(--jn-text-strong)!important; }
.jn-main .oi .oi-sub,.jn-main .oi .oi-crumb,.jn-main .oi .oi-k span,.jn-main .oi .oi-k small,
.jn-main .oi .oi-ch p,.jn-main .oi .oi-col span,.jn-main .oi .oi-hsum { color:var(--jn-text-muted)!important; }
.jn-main .oi .oi-k:hover,.jn-main .oi .oi-mmain:hover,.jn-main .oi .oi-lbrow:hover,
.jn-main .oi .oi-act:hover,.jn-main .oi .oi-leg:hover,.jn-main .oi .oi-leg.hl { background:var(--jn-panel-hover)!important; }
.jn-main .oi .oi-seg button[aria-selected=true],.jn-main .oi .oi-tgl[aria-pressed=true] { color:var(--jn-primary)!important; background:var(--jn-active)!important; }
.jn-main .oi .oi-chip { color:var(--jn-text-muted); background:var(--jn-surface-2); border-color:var(--jn-border); }
.jn-main .oi .oi-chip:hover { color:var(--jn-text-strong); background:var(--jn-panel-hover); }
.jn-main .oi .oi-filter { border-color:var(--jn-line); }
.jn-main .oi .oi-filter input,.jn-main .oi .oi-filter select { color:var(--jn-text-strong)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.jn-main .oi .oi-pop { color:var(--jn-text); background:var(--jn-panel); border-color:var(--jn-border); }
.jn-main .oi .oi-pop label { color:var(--jn-text); }
.jn-main .oi .oi-pop label:hover,.jn-main .oi .oi-table tbody tr:hover { background:var(--jn-panel-hover)!important; }
.jn-main .oi .oi-table th,.jn-main .oi .oi-table td { border-color:var(--jn-line); }
.jn-main .oi .oi-table th a:hover,.jn-main .oi .oi-table a.name { color:var(--jn-text-strong); }
.jn-main .oi .oi-table td,.jn-main .oi .oi-leg,.jn-main .oi .oi-mmain .l,
.jn-main .oi .oi-lbrow .t b,.jn-main .oi .oi-act b { color:var(--jn-text)!important; }
.jn-main .oi .oi-table .sub,.jn-main .oi .oi-lbrow .t span,.jn-main .oi .oi-act span { color:var(--jn-text-muted)!important; }
.jn-main .oi .oi-tip { color:var(--jn-text); background:var(--jn-panel); border-color:var(--jn-border); box-shadow:0 12px 32px rgba(0,0,0,.18); }

/* ONT Processing — progress console */
.jn-main #processingApp { color:var(--jn-text); }
.jn-main #processingApp .jb-stage { filter:drop-shadow(0 14px 30px rgba(22,65,148,.10)); }
.jn-main #processingApp .jb-ping,.jn-main #processingApp .jb-eye { fill:var(--jn-primary)!important; }
.jn-main #processingApp .jb-shadow { fill:var(--jn-primary)!important; opacity:.16; }
.jn-main #processingApp .pr-pill { border:1px solid var(--jn-border); background:var(--jn-surface-2); color:var(--jn-text-muted); }
.jn-main #processingApp .pr-pill[data-tone="amber"] { color:#946200; background:#fff7df; border-color:#f1d48a; }
:root[data-theme="dark"] .jn-main #processingApp .pr-pill[data-tone="amber"] { color:#f4c96c; background:rgba(224,179,65,.12); border-color:rgba(224,179,65,.3); }
.jn-main #processingApp .pr-pill[data-tone="done"] { color:#087443; background:#e9f9f0; border-color:#b5e8cc; }
:root[data-theme="dark"] .jn-main #processingApp .pr-pill[data-tone="done"] { color:#65d995; background:rgba(47,191,113,.12); border-color:rgba(47,191,113,.28); }
.jn-main #processingApp .pr-pill[data-tone="red"] { color:#b42335; background:#fff0f1; border-color:#f5c3ca; }
:root[data-theme="dark"] .jn-main #processingApp .pr-pill[data-tone="red"] { color:#ff929d; background:rgba(229,96,92,.12); border-color:rgba(229,96,92,.28); }
.jn-main #processingApp .pr-node-label { color:var(--jn-text); }
.jn-main #processingApp .pr-node-sub { color:var(--jn-text-muted); }
.jn-main #processingApp .pr-node[data-state="active"] .pr-dot { background:var(--jn-primary)!important; box-shadow:0 0 0 5px var(--jn-primary-soft)!important; }
.jn-main #processingApp .pr-node[data-state="active"] .pr-node-label { color:var(--jn-primary)!important; }
.jn-main #processingApp .pr-node[data-state="done"] .pr-dot { background:#15945a!important; }
.jn-main #processingApp .pr-seg { background:var(--jn-line); }
.jn-main #processingApp .pr-fill { background:var(--jn-primary)!important; }
.jn-main #processingApp .jb-bar { background:var(--jn-line); }
.jn-main #processingApp .jb-bar::after { background:var(--jn-primary)!important; }

/* ONT Result — topology, detail modal and actions */
.jn-main .ont-stage { background:var(--jn-surface); border-color:var(--jn-border); border-radius:16px; }
.jn-main .ont-stage .t-label { fill:var(--jn-text-strong); }
.jn-main .ont-stage .t-sub { fill:var(--jn-text-muted); }
.jn-main .ont-stage [data-target]:hover .ring,.jn-main .ont-stage [data-target]:focus-visible .ring,
.jn-main .ont-stage [data-target].is-active .ring,.jn-main .ont-stage [data-target]:hover .body-ring,
.jn-main .ont-stage [data-target]:focus-visible .body-ring,.jn-main .ont-stage [data-target].is-active .body-ring { stroke:var(--jn-primary); }
.jn-main .stage-hint { color:var(--jn-text-muted); }
.jn-main .tip,.jn-main .popup-dialog { color:var(--jn-text); background:var(--jn-panel); border-color:var(--jn-border); box-shadow:0 18px 55px rgba(2,12,27,.22); }
.jn-main .tip b { color:var(--jn-text-strong); }
.jn-main .tip i { color:var(--jn-primary); }
.jn-main .popup { background:rgba(8,18,35,.58); }
.jn-main .popup-close { color:var(--jn-text-muted); }
.jn-main .popup-close:hover { color:var(--jn-text-strong); background:var(--jn-panel-hover); }
.jn-main [data-ont-back] { color:var(--jn-text)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.jn-main [data-ont-back]:hover { background:var(--jn-panel-hover)!important; }
:root[data-theme="light"] .jn-main .ont-stage,
:root[data-theme="light"] .jn-main .popup-dialog { color:var(--jn-text); }

/* Light theme legacy utility text and button contrast; primary actions are explicit above. */
:root[data-theme="light"] .jn-main [class~="text-[#f2f2f2]"],
:root[data-theme="light"] .jn-main [class~="text-[#e5e5e5]"],
:root[data-theme="light"] .jn-main [class~="text-[#d0d0d0]"],
:root[data-theme="light"] .jn-main [class~="text-[#d6d6d6]"],
:root[data-theme="light"] .jn-main [class~="text-[#ddd]"] { color:var(--jn-text)!important; }
:root[data-theme="light"] .jn-main [class~="text-[#8a8a8a]"],
:root[data-theme="light"] .jn-main [class~="text-[#777]"],
:root[data-theme="light"] .jn-main [class~="text-[#858585]"],
:root[data-theme="light"] .jn-main [class~="text-[#666]"] { color:var(--jn-text-muted)!important; }
:root[data-theme="light"] .jn-main [class~="bg-[#1c1c1c]"],
:root[data-theme="light"] .jn-main [class~="bg-[#202020]"],
:root[data-theme="light"] .jn-main [class~="bg-[#222]"],
:root[data-theme="light"] .jn-main [class~="bg-[#242424]"] { background:var(--jn-surface-2)!important; }
:root[data-theme="light"] .jn-main [class~="border-[#3a3a3a]"],
:root[data-theme="light"] .jn-main [class~="border-[#2e2e2e]"],
:root[data-theme="light"] .jn-main [class~="border-[#363636]"] { border-color:var(--jn-border)!important; }
:root[data-theme="light"] .jn-main button[class~="bg-[#164194]"],
:root[data-theme="light"] .jn-main a[class~="bg-[#164194]"],
:root[data-theme="light"] .jn-main .oi .oi-btn.primary { color:#fff!important; background:var(--jn-primary)!important; }
@media(max-width:900px) { .jn-sidebar { box-shadow:14px 0 40px rgba(2,12,27,.16); } }
@media(prefers-reduced-motion:reduce) { .jn-main *, .jn-sidebar *, .jn-topbar * { scroll-behavior:auto!important; transition-duration:.01ms!important; animation-duration:.01ms!important; } }

/* ===== janeta-theme-audit ===== */
/* One token system for every dashboard view and dynamically mounted partial. */
:root[data-theme="dark"] {
  color-scheme:dark;
  --jn-bg:#0b1220; --jn-sidebar:#0e1728; --jn-panel:#111d30; --jn-panel-hover:#17263d;
  --jn-surface:#111d30; --jn-surface-2:#16243a; --jn-active:rgba(44,102,190,.19);
  --jn-text:#dce6f4; --jn-text-strong:#f5f8ff; --jn-text-muted:#9aabc2; --jn-muted:#9aabc2; --jn-subtle:#75869f;
  --jn-border:#263750; --jn-line:#263750; --jn-line-soft:rgba(148,163,184,.12); --jn-line-input:#354a67;
  --jn-primary:#164194; --jn-primary-hover:#1d50ad; --jn-primary-pressed:#123575; --jn-primary-soft:rgba(38,95,184,.2);
}
:root[data-theme="light"] {
  color-scheme:light;
  --jn-bg:#f4f7fc; --jn-sidebar:#fff; --jn-panel:#fff; --jn-panel-hover:#f4f7fc;
  --jn-surface:#fff; --jn-surface-2:#f7f9fd; --jn-active:#eaf0fb;
  --jn-text:#334155; --jn-text-strong:#17243a; --jn-text-muted:#64748b; --jn-muted:#64748b; --jn-subtle:#94a3b8;
  --jn-border:#dce4f0; --jn-line:#e3eaf3; --jn-line-soft:#edf1f7; --jn-line-input:#cbd5e1;
  --jn-primary:#164194; --jn-primary-hover:#1d50ad; --jn-primary-pressed:#123575; --jn-primary-soft:rgba(22,65,148,.09);
}
html,body { background:var(--jn-bg); color:var(--jn-text); }
.jn-sidebar { background:var(--jn-sidebar); border-color:var(--jn-border); }
.jn-sidebar-brand,.jn-sidebar-footer { border-color:var(--jn-border); }
.jn-brand-mark { background:var(--jn-primary)!important; box-shadow:0 5px 14px rgba(22,65,148,.2); }
.jn-brand-name,.jn-page-heading { color:var(--jn-text-strong)!important; }
.jn-section-label,.jn-sidebar-footer { color:var(--jn-text-muted)!important; }
.jn-nav-item,.jn-nav-group>summary { color:var(--jn-text-muted); }
.jn-nav-item:hover,.jn-nav-group>summary:hover { background:var(--jn-panel-hover); color:var(--jn-text-strong); }
.jn-nav-item.active,.jn-nav-group.active>summary { background:var(--jn-active)!important; color:var(--jn-primary)!important; }
.jn-nav-item.active::before { background:var(--jn-primary)!important; }
.jn-topbar { background:color-mix(in srgb,var(--jn-sidebar) 93%,transparent); border-color:var(--jn-border); }
.jn-global-search,.jn-sr { color:var(--jn-text-muted); background:var(--jn-surface-2); border-color:var(--jn-border); }
.jn-global-search input { color:var(--jn-text-strong); }
.jn-global-search input::placeholder { color:var(--jn-text-muted); }
.jn-sr-item { color:var(--jn-text); }
.jn-sr-item:hover,.jn-sr-item.active { background:var(--jn-panel-hover); }
.jn-account-name { color:var(--jn-text-muted); }
.jn-avatar { background:var(--jn-active); color:var(--jn-primary); }
.jn-mobile-toggle,.jn-logout { color:var(--jn-text-muted); border-color:var(--jn-border); }
.jn-main { color:var(--jn-text); }
.jn-breadcrumb,.jn-card-description { color:var(--jn-text-muted); }
.jn-card,.jn-section { background:var(--jn-panel); border-color:var(--jn-border); }
.jn-card-title,.jn-section-title { color:var(--jn-text-strong); }
.jn-theme-toggle { color:var(--jn-text); background:var(--jn-panel); border-color:var(--jn-border); }
.jn-theme-toggle:hover { background:var(--jn-panel-hover); }
.jn-main :is(button,a,input,select,textarea,summary):focus-visible,
.jn-sidebar :is(a,summary,button):focus-visible,
.jn-topbar :is(a,button,input):focus-visible {
  outline:3px solid rgba(46,111,211,.32)!important; outline-offset:2px!important;
}
.jn-main input:not([type=checkbox]):not([type=radio]),
.jn-main select,.jn-main textarea {
  color:var(--jn-text-strong); background:var(--jn-surface-2); border-color:var(--jn-line-input);
}
.jn-main input::placeholder,.jn-main textarea::placeholder { color:var(--jn-text-muted); opacity:1; }
.jn-main input[type=checkbox],.jn-main input[type=radio] { accent-color:var(--jn-primary); }
.jn-main select option { background:var(--jn-panel); color:var(--jn-text-strong); }
.jn-main button:disabled { cursor:not-allowed; opacity:.55; }
.jn-btn-primary,.jn-main .jn-btn-primary { color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important; }
.jn-btn-primary:hover:not(:disabled),.jn-main .jn-btn-primary:hover:not(:disabled) { color:#fff!important; background:var(--jn-primary-hover)!important; }

/* Map the legacy neutral Tailwind palette to semantic surfaces in BOTH themes. */
.jn-main [class~="bg-[#171717]"] { background:var(--jn-surface-2)!important; }
.jn-main [class~="bg-[#1c1c1c]"] { background:var(--jn-panel)!important; }
.jn-main [class~="bg-[#202020]"],.jn-main [class~="bg-[#222]"],
.jn-main [class~="bg-[#232323]"],.jn-main [class~="bg-[#242424]"],
.jn-main [class~="bg-[#252525]"] { background:var(--jn-surface-2)!important; }
.jn-main [class~="bg-[#262626]"],.jn-main [class~="bg-[#272727]"],
.jn-main [class~="bg-[#292929]"],.jn-main [class~="bg-[#2a2a2a]"],
.jn-main [class~="bg-[#2c2c2c]"],.jn-main [class~="bg-[#2d2d2d]"],
.jn-main [class~="bg-[#303030]"],.jn-main [class~="bg-[#333]"] { background:var(--jn-panel-hover)!important; }
.jn-main [class~="border-[#2a2a2a]"],.jn-main [class~="border-[#262626]"],
.jn-main [class~="border-[#272727]"],.jn-main [class~="border-[#2e2e2e]"],
.jn-main [class~="border-[#2f2f2f]"],.jn-main [class~="border-[#333]"],
.jn-main [class~="border-[#363636]"],.jn-main [class~="border-[#3a3a3a]"],
.jn-main [class*="border-white/10"],.jn-main [class*="border-white/5"],
.jn-main [class*="divide-white/5"] { border-color:var(--jn-border)!important; }
.jn-main [class~="text-[#f2f2f2]"],.jn-main [class~="text-[#f0f0f0]"],
.jn-main [class~="text-[#eee]"],.jn-main [class~="text-[#e5e5e5]"],
.jn-main [class~="text-[#e6e6e6]"],.jn-main [class~="text-[#ddd]"],
.jn-main [class~="text-[#d6d6d6]"],.jn-main [class~="text-[#d0d0d0]"] { color:var(--jn-text-strong)!important; }
.jn-main [class~="text-[#cfcfcf]"],.jn-main [class~="text-[#c4c4c4]"],
.jn-main [class~="text-[#bdbdbd]"],.jn-main [class~="text-[#bbb]"],
.jn-main [class~="text-[#aaa]"] { color:var(--jn-text)!important; }
.jn-main [class~="text-[#a0a0a0]"],.jn-main [class~="text-[#999]"],
.jn-main [class~="text-[#8a8a8a]"],.jn-main [class~="text-[#888]"],
.jn-main [class~="text-[#858585]"],.jn-main [class~="text-[#7d7d7d]"],
.jn-main [class~="text-[#777]"],.jn-main [class~="text-[#6f6f6f]"],
.jn-main [class~="text-[#6d6d6d]"],.jn-main [class~="text-[#666]"] { color:var(--jn-text-muted)!important; }
.jn-main [class~="text-gray-100"],.jn-main [class~="text-gray-200"],
.jn-main [class~="text-gray-300"] { color:var(--jn-text)!important; }
.jn-main [class~="text-gray-400"],.jn-main [class~="text-gray-500"],
.jn-main [class~="text-gray-600"] { color:var(--jn-text-muted)!important; }
.jn-main [class~="text-white"]:not(button):not(a) { color:var(--jn-text-strong)!important; }
.jn-main [class~="bg-gray-950"],.jn-main [class~="bg-gray-900"],
.jn-main [class~="bg-gray-800"],.jn-main [class~="bg-gray-700"],
.jn-main [class~="border-gray-900"],.jn-main [class~="border-gray-800"],
.jn-main [class~="border-gray-700"],.jn-main [class*="border-white/"] { border-color:var(--jn-border)!important; }
.jn-main table { color:var(--jn-text); }
.jn-main thead th { color:var(--jn-text-muted); border-color:var(--jn-line); }
.jn-main tbody td { color:var(--jn-text); border-color:var(--jn-line); }
.jn-main tbody tr:hover { background:var(--jn-panel-hover); }
.jn-pagination a,.jn-pagination span[aria-current="page"] span,.jn-pagination span[aria-disabled="true"] span {
  color:var(--jn-text-muted); background:var(--jn-surface-2); border-color:var(--jn-border);
}
.jn-pagination a:hover { color:var(--jn-text-strong); background:var(--jn-panel-hover); }
.jn-pagination span[aria-current="page"] span { color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important; }

/* Semantic alert/status utilities stay semantically colored, but become legible on light surfaces. */
:root[data-theme="light"] .jn-main [class~="bg-[#14281d]"],
:root[data-theme="light"] .jn-main [class~="bg-[#17291e]"],
:root[data-theme="light"] .jn-main [class~="bg-[#1b3a28]"] { background:#eaf7ef!important; }
:root[data-theme="light"] .jn-main [class~="border-[#294333]"],
:root[data-theme="light"] .jn-main [class~="border-[#1f5a38]"] { border-color:#b8dec7!important; }
:root[data-theme="light"] .jn-main [class~="text-[#4cd286]"],
:root[data-theme="light"] .jn-main [class~="text-[#65d995]"] { color:#087443!important; }
:root[data-theme="light"] .jn-main [class~="bg-[#2a1717]"] { background:#fff0f1!important; }
:root[data-theme="light"] .jn-main [class~="border-[#5e2b2b]"] { border-color:#f3c5cb!important; }
:root[data-theme="light"] .jn-main [class~="text-[#f08a8a]"] { color:#b42335!important; }
:root[data-theme="light"] .jn-main [class~="bg-[#2a2314]"],
:root[data-theme="light"] .jn-main [class~="bg-[#2a2417]"] { background:#fff7df!important; }
:root[data-theme="light"] .jn-main [class~="text-[#e0b04c]"],
:root[data-theme="light"] .jn-main [class~="text-[#e0b155]"] { color:#946200!important; }
:root[data-theme="light"] .jn-main [class*="bg-emerald-950"],
:root[data-theme="light"] .jn-main [class*="bg-emerald-900"] { background:#eaf7ef!important; }
:root[data-theme="light"] .jn-main [class*="text-emerald-300"],
:root[data-theme="light"] .jn-main [class*="text-emerald-400"] { color:#087443!important; }
:root[data-theme="light"] .jn-main [class*="border-emerald-"] { border-color:#b8dec7!important; }
:root[data-theme="light"] .jn-main [class*="bg-red-950"] { background:#fff0f1!important; }
:root[data-theme="light"] .jn-main [class*="text-red-300"] { color:#b42335!important; }
:root[data-theme="light"] .jn-main [class*="border-red-"] { border-color:#f3c5cb!important; }
:root[data-theme="light"] .jn-main [class*="bg-sky-950"] { background:#edf5ff!important; }
:root[data-theme="light"] .jn-main [class*="text-sky-300"] { color:#164194!important; }
:root[data-theme="light"] .jn-main [class*="bg-amber-950"] { background:#fff7df!important; }
:root[data-theme="light"] .jn-main [class*="text-amber-300"] { color:#946200!important; }
:root[data-theme="light"] .jn-main [class*="bg-rose-950"] { background:#fff0f1!important; }
:root[data-theme="light"] .jn-main [class*="text-rose-300"] { color:#b42335!important; }

/* Primary actions: explicit foreground/background pairing in both themes. */
.jn-main .oi .oi-btn.primary,.jn-main .dv-btn-primary,.jn-main .ac-btn-primary,
.jn-main .od-btn.primary,.jn-main .h-btn-primary,
.jn-main button[class~="bg-[#164194]"],.jn-main a[class~="bg-[#164194]"],
.jn-main button[class~="bg-[#0b8a3e]"],.jn-main a[class~="bg-[#0b8a3e]"] {
  color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important;
}
.jn-main .oi .oi-btn.primary:hover,.jn-main .dv-btn-primary:hover:not(:disabled),
.jn-main .ac-btn-primary:hover,.jn-main .od-btn.primary:hover,
.jn-main .h-btn-primary:hover,.jn-main button[class~="bg-[#164194]"]:hover,
.jn-main a[class~="bg-[#164194]"]:hover,.jn-main button[class~="bg-[#0b8a3e]"]:hover,
.jn-main a[class~="bg-[#0b8a3e]"]:hover {
  color:#fff!important; background:var(--jn-primary-hover)!important; border-color:var(--jn-primary-hover)!important;
}
.jn-main .dv-btn-ghost,.jn-main .ac-btn-secondary,.jn-main .od-btn:not(.primary),.jn-main .h-btn:not(.h-btn-primary) {
  color:var(--jn-text)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important;
}
.jn-main .dv-btn-ghost:hover,.jn-main .ac-btn-secondary:hover,.jn-main .od-btn:not(.primary):hover,.jn-main .h-btn:not(.h-btn-primary):hover {
  color:var(--jn-text-strong)!important; background:var(--jn-panel-hover)!important;
}

/* Devices: shared MikroTik / OLT component styles. */
.jn-main .dv-page {
  --bg:var(--jn-panel); --bg2:var(--jn-surface-2); --bg3:var(--jn-panel-hover);
  --line:var(--jn-border); --line2:var(--jn-line-input);
  --tx:var(--jn-text-strong); --tx2:var(--jn-text); --mu:var(--jn-text-muted); --fa:var(--jn-subtle);
  --gr:var(--jn-primary); --gr-hi:var(--jn-primary-hover);
  color:var(--jn-text);
}
.jn-main .dv-icon { background:var(--jn-active); color:var(--jn-primary); }
.jn-main .dv-chip { color:var(--jn-text-muted); background:var(--jn-surface-2); border-color:var(--jn-border); }
.jn-main .dv-svc[open] { background:var(--jn-panel-hover); }
.jn-main .dv-input { color:var(--jn-text-strong)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.jn-main .dv-input::placeholder { color:var(--jn-text-muted)!important; }
.jn-main .dv-input:focus { border-color:var(--jn-primary)!important; box-shadow:0 0 0 3px var(--jn-primary-soft)!important; }
.jn-main .dv-switch:checked { background:var(--jn-primary)!important; }
.jn-main .dv-switch:focus-visible { outline:2px solid var(--jn-primary)!important; }
.jn-main .dv-link { color:var(--jn-primary)!important; }
.jn-main .dv-btn-primary { color:#fff!important; }
.jn-main .dv-btn-ghost:hover { background:var(--jn-panel-hover)!important; }
:root[data-theme="light"] .jn-main .dv-pill.online { background:#eaf7ef; border-color:#b8dec7; color:#087443; }
:root[data-theme="light"] .jn-main .dv-pill.offline { background:#fff0f1; border-color:#f3c5cb; color:#b42335; }
:root[data-theme="light"] .jn-main .dv-pill.unknown { background:#fff7df; border-color:#f2d58a; color:#946200; }

/* Access control uses component-scoped tokens; modal is moved to body by its script. */
.jn-main .ac-page,.ac-modal {
  --ac-bg:var(--jn-surface-2); --ac-surface:var(--jn-panel); --ac-surface-2:var(--jn-panel-hover);
  --ac-hover:var(--jn-active); --ac-border:var(--jn-border); --ac-border-2:var(--jn-line-input);
  --ac-text:var(--jn-text-strong); --ac-muted:var(--jn-text-muted); --ac-faint:var(--jn-subtle);
}
.jn-main .ac-btn-primary,.ac-modal .ac-btn-primary { color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important; }
.jn-main .ac-btn-primary:hover,.ac-modal .ac-btn-primary:hover { background:var(--jn-primary-hover)!important; border-color:var(--jn-primary-hover)!important; }
.jn-main .ac-tab.active { color:var(--jn-primary)!important; background:var(--jn-active)!important; }
.jn-main .role-selector.active { border-color:var(--jn-primary)!important; background:var(--jn-primary-soft)!important; }
.jn-main .ac-module-title,.jn-main .ac-link-btn:hover { color:var(--jn-primary)!important; }
.jn-main .ac-input:focus { border-color:var(--jn-primary)!important; box-shadow:0 0 0 3px var(--jn-primary-soft)!important; }
.jn-main .ac-check { accent-color:var(--jn-primary)!important; }
.jn-main .ac-modal,.ac-modal { background:rgba(4,12,24,.62); }

/* ONT Inspector analytics: blue is navigation/action accent; green/amber/red remain health states. */
.jn-main .oi { --g:var(--jn-primary); --oi-trk:var(--jn-line); --oi-line:var(--jn-line); --oi-mute:var(--jn-text-muted); color:var(--jn-text); }
.jn-main .oi .oi-card { background:var(--jn-panel); border-color:var(--jn-border); }
.jn-main .oi .oi-title,.jn-main .oi .oi-k strong,.jn-main .oi .oi-ch h3 { color:var(--jn-text-strong)!important; }
.jn-main .oi .oi-sub,.jn-main .oi .oi-crumb,.jn-main .oi .oi-k span,.jn-main .oi .oi-k small,
.jn-main .oi .oi-ch p,.jn-main .oi .oi-hsum { color:var(--jn-text-muted)!important; }
.jn-main .oi .oi-k:hover,.jn-main .oi .oi-mmain:hover,.jn-main .oi .oi-lbrow:hover,
.jn-main .oi .oi-act:hover,.jn-main .oi .oi-leg:hover,.jn-main .oi .oi-leg.hl { background:var(--jn-panel-hover)!important; }
.jn-main .oi .oi-seg button[aria-selected=true],.jn-main .oi .oi-tgl[aria-pressed=true] { color:var(--jn-primary)!important; background:var(--jn-active)!important; }
.jn-main .oi .oi-chip { color:var(--jn-text-muted); background:var(--jn-surface-2); border-color:var(--jn-border); }
.jn-main .oi .oi-chip:hover { color:var(--jn-text-strong); background:var(--jn-panel-hover); }
.jn-main .oi .oi-filter { border-color:var(--jn-line); }
.jn-main .oi .oi-filter input,.jn-main .oi .oi-filter select { color:var(--jn-text-strong)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.jn-main .oi .oi-pop { color:var(--jn-text); background:var(--jn-panel); border-color:var(--jn-border); }
.jn-main .oi .oi-pop label { color:var(--jn-text); }
.jn-main .oi .oi-pop label:hover { background:var(--jn-panel-hover)!important; }
.jn-main .oi .oi-table th,.jn-main .oi .oi-table td { border-color:var(--jn-line); }
.jn-main .oi .oi-table th { color:var(--jn-text-muted); }
.jn-main .oi .oi-table td,.jn-main .oi .oi-leg,.jn-main .oi .oi-mmain .l,
.jn-main .oi .oi-lbrow .t b,.jn-main .oi .oi-act b { color:var(--jn-text)!important; }
.jn-main .oi .oi-table .sub,.jn-main .oi .oi-lbrow .t span,.jn-main .oi .oi-act span { color:var(--jn-text-muted)!important; }
.jn-main .oi .oi-link,.jn-main .oi .oi-tag { color:var(--jn-primary)!important; }
.jn-main .oi .oi-btn.primary { color:#fff!important; }
.jn-main .oi .oi-bar { background:var(--jn-line); }
.jn-main .oi .oi-tip { color:var(--jn-text); background:var(--jn-panel); border-color:var(--jn-border); box-shadow:0 12px 32px rgba(0,0,0,.18); }

/* ONT detail charts and metric cards. */
.jn-main .od-title,.jn-main .od-gauge .num,.jn-main .od-donut text,.jn-main .od-range-top strong,
.jn-main .od-history-title,.jn-main .od-history-label,.jn-main .od-history-stat b,
.jn-main .od-dist strong,.jn-main .od-row dd { color:var(--jn-text-strong)!important; }
.jn-main .od-meta,.jn-main .od-gauge-cap,.jn-main .od-donut,.jn-main .od-sub-title,
.jn-main .od-range-top,.jn-main .od-range-scale,.jn-main .od-stats,.jn-main .od-empty,
.jn-main .od-history-note,.jn-main .od-history-reading-label,.jn-main .od-history-sample-count,
.jn-main .od-history-axis,.jn-main .od-history-stat,.jn-main .od-history-time,
.jn-main .od-history-no-data,.jn-main .od-row dt,.jn-main .od-raw summary { color:var(--jn-text-muted)!important; }
.jn-main .od-btn { color:var(--jn-text)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.jn-main .od-btn:hover { color:var(--jn-text-strong)!important; background:var(--jn-panel-hover)!important; }
.jn-main .od-btn.primary { color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important; }
.jn-main .od-history-kicker { color:var(--jn-primary)!important; }
.jn-main .od-history-count { color:var(--jn-primary)!important; background:var(--jn-primary-soft)!important; border-color:var(--jn-border)!important; }
.jn-main .od-history-card { background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.jn-main .od-history-controls button { color:var(--jn-text-muted)!important; background:var(--jn-panel)!important; border-color:var(--jn-border)!important; }
.jn-main .od-history-controls button:hover { color:var(--jn-text-strong)!important; border-color:var(--jn-primary)!important; }
.jn-main .od-history-controls button[aria-pressed=true] { color:var(--jn-primary)!important; background:var(--jn-active)!important; border-color:var(--jn-primary)!important; }
.jn-main .od-history-gridline { stroke:var(--jn-border); }
.jn-main .od-history-point { fill:var(--jn-panel); }
.jn-main .od-trend .line { stroke:var(--jn-primary)!important; }
.jn-main .od-gauge .sub,.jn-main .od-history-axis { fill:var(--jn-text-muted)!important; }
.jn-main .od-gauge .num,.jn-main .od-donut text { fill:var(--jn-text-strong)!important; }

/* ONT processing: active stage blue, completed/failed/warning retain their meaning. */
.jn-main #processingApp { color:var(--jn-text); }
.jn-main #processingApp .pr-hero { background:radial-gradient(ellipse 65% 35% at 50% 0%,var(--jn-primary-soft),transparent 100%); }
.jn-main #processingApp .jb-glow { background:radial-gradient(closest-side,var(--jn-primary-soft),transparent 70%); }
.jn-main #processingApp #jbScan stop { stop-color:var(--jn-primary)!important; }
.jn-main #processingApp .jb-ping,.jn-main #processingApp .jb-eye { fill:var(--jn-primary)!important; }
.jn-main #processingApp .jb-shadow { fill:var(--jn-primary)!important; opacity:.16; }
.jn-main #processingApp .pr-pill { border-color:var(--jn-border); background:var(--jn-surface-2); color:var(--jn-text-muted); }
.jn-main #processingApp .pr-dot { border-color:var(--jn-border); background:var(--jn-surface-2); color:var(--jn-text-muted); }
.jn-main #processingApp .pr-node-label { color:var(--jn-text-muted); }
.jn-main #processingApp .pr-node-sub { color:var(--jn-subtle); }
.jn-main #processingApp .pr-node[data-state="active"] .pr-dot { border-color:var(--jn-primary)!important; color:#fff!important; background:var(--jn-primary)!important; box-shadow:0 0 0 5px var(--jn-primary-soft)!important; }
.jn-main #processingApp .pr-node[data-state="active"] .pr-node-label { color:var(--jn-primary)!important; }
.jn-main #processingApp .pr-node[data-state="done"] .pr-dot { border-color:#15945a!important; background:#15945a!important; color:#fff!important; }
.jn-main #processingApp .pr-node[data-state="done"] .pr-node-label { color:#15945a!important; }
.jn-main #processingApp .pr-seg { background:var(--jn-line); }
.jn-main #processingApp .pr-fill,.jn-main #processingApp .jb-bar::after { background:var(--jn-primary)!important; }

/* ONT result topology, popovers, customer identity and result controls. */
.jn-main .ont-stage { color:var(--jn-text); background:var(--jn-surface)!important; border-color:var(--jn-border)!important; }
.jn-main .ont-stage .t-label { fill:var(--jn-text-strong)!important; }
.jn-main .ont-stage .t-sub { fill:var(--jn-text-muted)!important; }
.jn-main .ont-stage [data-target]:hover .ring,.jn-main .ont-stage [data-target]:focus-visible .ring,
.jn-main .ont-stage [data-target].is-active .ring,.jn-main .ont-stage [data-target]:hover .body-ring,
.jn-main .ont-stage [data-target]:focus-visible .body-ring,.jn-main .ont-stage [data-target].is-active .body-ring { stroke:var(--jn-primary)!important; }
.jn-main .stage-hint { color:var(--jn-text-muted)!important; }
.jn-main .tip,.jn-main .popup-dialog { color:var(--jn-text); background:var(--jn-panel); border-color:var(--jn-border); box-shadow:0 18px 55px rgba(2,12,27,.22); }
.jn-main .tip b { color:var(--jn-text-strong); }
.jn-main .tip i { color:var(--jn-primary); }
.jn-main .popup { background:rgba(4,12,24,.62); }
.jn-main .popup-close { color:var(--jn-text-muted); }
.jn-main .popup-close:hover { color:var(--jn-text-strong); background:var(--jn-panel-hover); }
.jn-main .popup-dialog [class~="text-[#f08a8a]"] { color:#b42335!important; }
.jn-main .popup-dialog [class~="text-[#4cd286]"] { color:#087443!important; }
.jn-main .popup-dialog [class~="text-[#f2f2f2]"],
.jn-main .popup-dialog [class~="text-[#e5e5e5]"],
.jn-main .popup-dialog [class~="text-[#d0d0d0]"],
.jn-main .popup-dialog [class~="text-[#ddd]"] { color:var(--jn-text-strong)!important; }
.jn-main [data-ont-back] { color:var(--jn-text)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.jn-main [data-ont-back]:hover { background:var(--jn-panel-hover)!important; }
.jn-main .customer-identity { background:var(--jn-primary-soft)!important; border-color:var(--jn-border)!important; }
.jn-main .customer-identity [class~="bg-[#17291e]"],
.jn-main .customer-identity [class~="bg-[#1b3a28]"] { background:var(--jn-surface-2)!important; }
.jn-main .customer-identity [class~="border-[#294333]"] { border-color:var(--jn-border)!important; }
.jn-main .customer-identity [class~="text-[#4cd286]"] { color:var(--jn-primary)!important; }

/* Activity badges keep status semantics; neutral source badges follow surfaces. */
.jn-main .oa-badge { color:var(--jn-text-muted); background:var(--jn-surface-2); border-color:var(--jn-border); }
.jn-main .oa-source { color:var(--jn-text-muted); background:var(--jn-panel-hover); }
.jn-main .oa-source.telegram { color:var(--jn-primary); background:var(--jn-primary-soft); }
:root[data-theme="light"] .jn-main .oa-badge.running { color:#946200; background:#fff7df; border-color:#f2d58a; }
:root[data-theme="light"] .jn-main .oa-badge.completed { color:#087443; background:#eaf7ef; border-color:#b8dec7; }
:root[data-theme="light"] .jn-main .oa-badge.failed { color:#b42335; background:#fff0f1; border-color:#f3c5cb; }

.jn-main .maplibregl-ctrl-group { background:var(--jn-panel)!important; border-color:var(--jn-border)!important; }
.jn-main .maplibregl-ctrl-group button { border-color:var(--jn-border)!important; }
.jn-main .maplibregl-ctrl-group button:hover { background:var(--jn-panel-hover)!important; }
.jn-main .maplibregl-ctrl-group button .maplibregl-ctrl-icon { filter:none!important; }
.jn-main .maplibregl-ctrl-attrib { background:color-mix(in srgb,var(--jn-panel) 92%,transparent)!important; color:var(--jn-text-muted)!important; }
.jn-main .maplibregl-ctrl-attrib a { color:var(--jn-primary)!important; }
.jn-main .maplibregl-ctrl-attrib-button { filter:none!important; }
.jn-main .maplibregl-popup-content { background:var(--jn-panel)!important; color:var(--jn-text-strong)!important; border-color:var(--jn-border)!important; box-shadow:0 8px 24px rgba(0,0,0,.18)!important; }
.jn-main .maplibregl-popup-anchor-bottom .maplibregl-popup-tip { border-top-color:var(--jn-border)!important; }
.jn-main .maplibregl-popup-anchor-top .maplibregl-popup-tip { border-bottom-color:var(--jn-border)!important; }

/* Location history page is inside the dashboard shell, unlike permission gate. */
.jn-main .history-page { color:var(--jn-text); }
.jn-main .history-page .h-card { background:var(--jn-panel); border-color:var(--jn-border); }
.jn-main .history-page .h-table thead { background:var(--jn-surface-2); }
.jn-main .history-page .h-table th,.jn-main .history-page .h-muted { color:var(--jn-text-muted); }
.jn-main .history-page .h-table td { color:var(--jn-text); border-color:var(--jn-line); }
.jn-main .history-page .h-faint { color:var(--jn-subtle); }
.jn-main .history-page .h-table tbody tr:hover { background:var(--jn-panel-hover); }
.jn-main .history-page .h-input { color:var(--jn-text-strong); background:var(--jn-surface-2); border-color:var(--jn-border); }
.jn-main .history-page .h-btn { color:var(--jn-text); background:var(--jn-surface-2); border-color:var(--jn-border); }
.jn-main .history-page .h-btn:hover { color:var(--jn-primary); border-color:var(--jn-primary); background:var(--jn-active); }
.jn-main .history-page .h-btn-primary { color:#fff!important; background:var(--jn-primary)!important; border-color:var(--jn-primary)!important; }
.jn-main .history-page .h-btn-primary:hover { color:#fff!important; background:var(--jn-primary-hover)!important; }
.jn-main .history-page .text-emerald-600 { color:var(--jn-primary)!important; }
.jn-main .history-page [class*="border-slate-"] { border-color:var(--jn-border)!important; }

/* Port Monitor chassis is intentionally rendered as hardware: keep the device itself charcoal.
   The surrounding page/cards/forms use the shared semantic surface rules above. */
.jn-main .rack-scroll { color:var(--jn-text); }

/* Legacy status backgrounds in Light Mode are softened without recoloring their meaning. */
:root[data-theme="light"] .jn-main [class~="bg-[#14281d]"],
:root[data-theme="light"] .jn-main [class~="bg-[#17291e]"],
:root[data-theme="light"] .jn-main [class~="bg-[#1b3a28]"] { background:#eaf7ef!important; }
:root[data-theme="light"] .jn-main [class~="bg-[#2a1717]"] { background:#fff0f1!important; }
:root[data-theme="light"] .jn-main [class~="bg-[#2a2314]"],
:root[data-theme="light"] .jn-main [class~="bg-[#2a2417]"] { background:#fff7df!important; }
:root[data-theme="light"] .jn-main [class~="border-[#294333]"],
:root[data-theme="light"] .jn-main [class~="border-[#1f5a38]"] { border-color:#b8dec7!important; }
:root[data-theme="light"] .jn-main [class~="border-[#5e2b2b]"] { border-color:#f3c5cb!important; }
:root[data-theme="light"] .jn-main [class~="border-[#5a4a1f]"] { border-color:#f2d58a!important; }

/* Reduce motion consistently. */
@media(prefers-reduced-motion:reduce) {
  .jn-main *,.jn-sidebar *,.jn-topbar * { scroll-behavior:auto!important; transition-duration:.01ms!important; animation-duration:.01ms!important; }
}

/* ===== janeta-theme-audit-fixups ===== */
/* Contrast corrections for nested button labels and icon-only controls. */
.jn-main .jn-btn-primary *, .jn-main .dv-btn-primary *, .jn-main .ac-btn-primary *,
.jn-main .od-btn.primary *, .jn-main .h-btn-primary *,
.jn-main button[class~="bg-[#164194]"] *, .jn-main a[class~="bg-[#164194]"] *,
.jn-main button[class~="bg-[#0b8a3e]"] *, .jn-main a[class~="bg-[#0b8a3e]"] {
  color:#fff!important;
}
:root[data-theme="light"] .jn-main [class*="hover:text-white"]:hover {
  color:var(--jn-text-strong)!important;
}

/* Preserve success / warning / failure semantics inside ONT result popovers
   even when legacy utility classes contain dark-mode colors. */
:root[data-theme="light"] .jn-main .popup-dialog [class~="bg-[#14281d]"],
:root[data-theme="light"] .jn-main .popup-dialog [class~="bg-[#17291e]"],
:root[data-theme="light"] .jn-main .popup-dialog [class~="bg-[#1b3a28]"] { background:#eaf7ef!important; }
:root[data-theme="light"] .jn-main .popup-dialog [class~="border-[#294333]"],
:root[data-theme="light"] .jn-main .popup-dialog [class~="border-[#1f5a38]"] { border-color:#b8dec7!important; }
:root[data-theme="light"] .jn-main .popup-dialog [class~="text-[#4cd286]"],
:root[data-theme="light"] .jn-main .popup-dialog [class~="text-[#65d995]"] { color:#087443!important; }
:root[data-theme="light"] .jn-main .popup-dialog [class~="bg-[#2a1717]"] { background:#fff0f1!important; }
:root[data-theme="light"] .jn-main .popup-dialog [class~="border-[#5e2b2b]"] { border-color:#f3c5cb!important; }
:root[data-theme="light"] .jn-main .popup-dialog [class~="text-[#f08a8a]"] { color:#b42335!important; }
:root[data-theme="light"] .jn-main .popup-dialog [class~="bg-[#2a2314]"],
:root[data-theme="light"] .jn-main .popup-dialog [class~="bg-[#2a2417]"] { background:#fff7df!important; }
:root[data-theme="light"] .jn-main .popup-dialog [class~="text-[#e0b04c]"],
:root[data-theme="light"] .jn-main .popup-dialog [class~="text-[#e0b155]"] { color:#946200!important; }

/* Customer identity is an information panel; brand accent remains JANETA blue. */
.jn-main .customer-identity [class~="text-[#4cd286]"],
.jn-main .customer-identity [class~="bg-[#1b3a28]"] { color:var(--jn-primary)!important; }
.jn-main .customer-identity [class~="bg-[#1b3a28]"] { background:var(--jn-active)!important; }

/* Map canvas backgrounds and Leaflet chrome inherit the active surface.
   Geographic tiles stay map imagery and are not recolored by the UI theme. */
.jn-main #map,.jn-main #historyMap { background:var(--jn-surface-2)!important; }
.jn-main .history-page .leaflet-control-attribution {
  background:color-mix(in srgb,var(--jn-panel) 92%,transparent)!important;
  color:var(--jn-text-muted)!important;
}
.jn-main .history-page .leaflet-control-attribution a { color:var(--jn-primary)!important; }
.jn-main .history-page .leaflet-bar a {
  color:var(--jn-text)!important; background:var(--jn-panel)!important; border-color:var(--jn-border)!important;
}
.jn-main .history-page .leaflet-bar a:hover { color:var(--jn-primary)!important; background:var(--jn-panel-hover)!important; }
.jn-main .history-page .leaflet-popup-content-wrapper,
.jn-main .history-page .leaflet-popup-tip {
  color:var(--jn-text)!important; background:var(--jn-panel)!important;
}
.jn-main .history-page .leaflet-tooltip {
  color:var(--jn-text-strong)!important; background:var(--jn-panel)!important; border-color:var(--jn-border)!important;
}

/* Access Control modal is teleported to body by JS, so keep its controls theme-aware. */
.ac-modal .ac-card { background:var(--jn-panel)!important; border-color:var(--jn-border)!important; color:var(--jn-text)!important; }
.ac-modal .ac-input { color:var(--jn-text-strong)!important; background:var(--jn-surface-2)!important; border-color:var(--jn-border)!important; }
.ac-modal .ac-input::placeholder { color:var(--jn-text-muted)!important; }
.ac-modal .ac-input:focus { border-color:var(--jn-primary)!important; box-shadow:0 0 0 3px var(--jn-primary-soft)!important; }
.ac-modal .ac-check { accent-color:var(--jn-primary)!important; }
.ac-modal .ac-btn-primary *, .ac-modal .ac-btn-primary { color:#fff!important; }
.ac-modal .ac-btn-primary:hover { background:var(--jn-primary-hover)!important; border-color:var(--jn-primary-hover)!important; }

/* Status pills on devices and activity remain semantic while neutral actions stay neutral. */
:root[data-theme="light"] .jn-main .dv-pill.online { color:#087443!important; background:#eaf7ef!important; border-color:#b8dec7!important; }
:root[data-theme="light"] .jn-main .dv-pill.offline { color:#b42335!important; background:#fff0f1!important; border-color:#f3c5cb!important; }
:root[data-theme="light"] .jn-main .dv-pill.unknown { color:#946200!important; background:#fff7df!important; border-color:#f2d58a!important; }
.jn-main .dv-btn-danger,.jn-main .ac-btn-danger {
  color:#b42335;
}
:root[data-theme="dark"] .jn-main .dv-btn-danger,
:root[data-theme="dark"] .jn-main .ac-btn-danger { color:#f08a8a; }
.jn-main .dv-btn-danger:hover:not(:disabled),
.jn-main .ac-btn-danger:hover:not(:disabled) { background:var(--jn-danger-bg-hover); }

/* Keep the detailed chassis drawing intentionally dark, but make surrounding labels readable. */
.jn-main .chassis-label,.jn-main .slot-group-head small,.jn-main .sfp-num { color:#aebbd0; }

/* ===== janeta-ont-processing-status-fix ===== */
/* Processing state: blue is the active action; green/amber/red remain semantic states. */
.jn-main #processingApp .pr-pill[data-tone="amber"] {
  color:#e0b155!important; background:rgba(224,177,85,.12)!important; border-color:rgba(224,177,85,.32)!important;
}
.jn-main #processingApp .pr-pill[data-tone="green"],
.jn-main #processingApp .pr-pill[data-tone="done"] {
  color:#4cd286!important; background:rgba(47,191,113,.12)!important; border-color:rgba(47,191,113,.28)!important;
}
.jn-main #processingApp .pr-pill[data-tone="red"] {
  color:#f08a8a!important; background:rgba(229,96,92,.12)!important; border-color:rgba(229,96,92,.28)!important;
}
.jn-main #processingApp .pr-seg[data-flow="on"]::before,
.jn-main #processingApp .pr-seg[data-flow="on"]::after {
  background:linear-gradient(90deg,transparent,var(--jn-primary),transparent)!important;
}
:root[data-theme="light"] .jn-main #processingApp .pr-pill[data-tone="amber"] {
  color:#946200!important; background:#fff7df!important; border-color:#f2d58a!important;
}
:root[data-theme="light"] .jn-main #processingApp .pr-pill[data-tone="green"],
:root[data-theme="light"] .jn-main #processingApp .pr-pill[data-tone="done"] {
  color:#087443!important; background:#eaf7ef!important; border-color:#b8dec7!important;
}
:root[data-theme="light"] .jn-main #processingApp .pr-pill[data-tone="red"] {
  color:#b42335!important; background:#fff0f1!important; border-color:#f3c5cb!important;
}
.jn-main #terminalIconInner {
  background:var(--jn-surface-2)!important;
  box-shadow:0 0 0 1px var(--jn-border)!important;
}

/* ===== janeta-overview-and-legacy-utility-fix ===== */
/* ONT Inspector remote action is an action link, not a success state. */
.jn-main .oi .oi-remote-form button { color:var(--jn-primary)!important; }
.jn-main .oi .oi-remote-form button:hover { color:var(--jn-primary-hover)!important; }

/* Overview uses these small semantic wrappers; define them in the active theme
   rather than relying on an unbundled legacy stylesheet. */
.jn-main .jn-stat-card {
  min-width:0; padding:1.15rem 1.25rem;
  color:var(--jn-text); background:var(--jn-panel);
  border:1px solid var(--jn-border); border-radius:var(--jn-radius);
  box-shadow:0 8px 24px rgba(2,12,27,.035);
}
.jn-main .jn-panel {
  min-width:0; padding:1.15rem 1.25rem;
  color:var(--jn-text); background:var(--jn-panel);
  border:1px solid var(--jn-border); border-radius:var(--jn-radius);
  box-shadow:0 8px 24px rgba(2,12,27,.035);
}
/* Action links: high contrast in dark/light themes, styled as clear secondary actions. */
.jn-main a.jn-link {
  display:inline-flex; align-items:center; justify-content:center; gap:.4rem;
  min-height:34px; padding:7px 11px;
  color:var(--jn-text-strong)!important;
  background:var(--jn-surface-2);
  border:1px solid var(--jn-border); border-radius:9px;
  font-weight:650; text-decoration:none;
  transition:background-color .16s ease,border-color .16s ease,box-shadow .16s ease;
}
.jn-main a.jn-link:hover {
  color:var(--jn-text-strong)!important;
  background:var(--jn-panel-hover); border-color:var(--jn-primary);
  box-shadow:0 0 0 2px var(--jn-primary-soft);
}
.jn-main a.jn-link:active { transform:translateY(1px); }

/* A few older pages use Tailwind Slate utilities instead of arbitrary colors. */
.jn-main [class~="text-slate-900"],.jn-main [class~="text-slate-800"],
.jn-main [class~="text-slate-700"],.jn-main [class~="text-gray-900"],
.jn-main [class~="text-gray-800"] { color:var(--jn-text-strong)!important; }
.jn-main [class~="text-slate-600"],.jn-main [class~="text-slate-500"],
.jn-main [class~="text-slate-400"],.jn-main [class~="text-gray-700"],
.jn-main [class~="text-gray-600"],.jn-main [class~="text-gray-500"],
.jn-main [class~="text-gray-400"] { color:var(--jn-text-muted)!important; }
.jn-main [class~="bg-white"],.jn-main [class~="bg-slate-50"],
.jn-main [class~="bg-slate-100"],.jn-main [class~="bg-gray-50"],
.jn-main [class~="bg-gray-100"] { background:var(--jn-surface-2)!important; }
.jn-main [class*="border-slate-"],.jn-main [class*="divide-slate-"],
.jn-main [class*="border-gray-"] { border-color:var(--jn-border)!important; }
.jn-main [class*="hover:bg-slate-"]:hover,.jn-main [class*="hover:bg-gray-"]:hover {
  background:var(--jn-panel-hover)!important;
}
.jn-main [class*="hover:text-slate-"]:hover,.jn-main [class*="hover:text-gray-"]:hover {
  color:var(--jn-text-strong)!important;
}

/* ===== janeta-processing-active-accent-fix ===== */
.jn-main #processingApp .pr-node[data-state="active"] .pr-node-sub { color:var(--jn-primary)!important; }
.jn-main #processingApp .pr-node[data-state="active"] .pr-dot::before,
.jn-main #processingApp .pr-node[data-state="active"] .pr-dot::after { border-color:var(--jn-primary)!important; }
.jn-main #processingApp .jb-bar:not([data-state="failed"]):not([data-state="done"]) {
  background-color:var(--jn-primary)!important;
}
.jn-main #processingApp .jb-bar[data-state="done"] { background-color:#15945a!important; }
.jn-main #processingApp .jb-bar[data-state="failed"] { background-color:#dc3545!important; }

/* ===== janeta-ont-result-popover-theme ===== */
/* ONT detail popovers and their nested key/value cards. */
.jn-main .popup-close { color:var(--jn-text-muted)!important; background:var(--jn-surface-2)!important; }
.jn-main .popup-close:hover { color:var(--jn-text-strong)!important; background:var(--jn-panel-hover)!important; }
.jn-main .info-panel { color:var(--jn-text); background:var(--jn-panel); border-color:var(--jn-border); }
.jn-main .info-panel h2,.jn-main .kv dd { color:var(--jn-text-strong)!important; }
.jn-main .info-panel .sub,.jn-main .kv dt,.jn-main .ld-foot { color:var(--jn-text-muted)!important; }
.jn-main .ld-l { color:var(--jn-text-muted)!important; background:var(--jn-surface-2)!important; }
.jn-main .ld-v { color:var(--jn-text-strong)!important; background:var(--jn-panel-hover)!important; }
:root[data-theme="light"] .jn-main .ld-ok { color:#087443!important; background:#eaf7ef!important; }
:root[data-theme="light"] .jn-main .ld-warn { color:#946200!important; background:#fff7df!important; }
:root[data-theme="light"] .jn-main .ld-bad { color:#b42335!important; background:#fff0f1!important; }
:root[data-theme="light"] .jn-main .ld-na { color:#64748b!important; background:#eef2f7!important; }

/* ===== janeta-ont-detail-theme-completion ===== */
.jn-main { --od-trk:var(--jn-line); }
.jn-main .od-badge { color:#b42335!important; background:#fff0f1!important; }
.jn-main .od-badge.ok { color:#087443!important; background:#eaf7ef!important; }
.jn-main .od-stats b { color:var(--jn-text-strong)!important; }
.jn-main .od-history-empty { color:var(--jn-text-muted)!important; border-color:var(--jn-border)!important; }
.jn-main .od-history-empty strong { color:var(--jn-text-strong)!important; }
.jn-main .od-raw pre { color:var(--jn-text)!important; }
:root[data-theme="dark"] .jn-main .od-badge { color:#ff8a8a!important; background:rgba(255,70,70,.12)!important; }
:root[data-theme="dark"] .jn-main .od-badge.ok { color:#65d995!important; background:var(--jn-green-soft)!important; }

/* ===== janeta-ont-inspector-theme-completion ===== */
.jn-main .oi .oi-empty { color:var(--jn-text-muted)!important; }
.jn-main .oi .oi-st { color:var(--jn-text)!important; }
.jn-main .oi .oi-cell span { color:var(--jn-text-muted)!important; }
.jn-main .oi .oi-x { color:var(--jn-text-muted)!important; }
.jn-main .oi .oi-x:hover { color:var(--jn-text-strong)!important; background:var(--jn-panel-hover)!important; }
.jn-main .oi .oi-tip b { color:var(--jn-text-strong)!important; }
.jn-main .oi .oi-tip small { color:var(--jn-text-muted)!important; }
.jn-main .oi #oi-donut .big { fill:var(--jn-text-strong)!important; }
.jn-main .oi #oi-donut .sm { fill:var(--jn-text-muted)!important; }

/* ===== janeta-access-control-light-contrast ===== */
:root[data-theme="light"] .jn-main .ac-badge-green,
:root[data-theme="light"] .ac-modal .ac-badge-green,
:root[data-theme="light"] .jn-main .ac-avatar.green {
  color:#087443!important; background:#eaf7ef!important; border-color:#b8dec7!important;
}
:root[data-theme="light"] .jn-main .ac-callout-info,
:root[data-theme="light"] .ac-modal .ac-callout-info {
  color:#164194!important; background:#edf4ff!important; border-color:#c7d9f6!important;
}
:root[data-theme="light"] .jn-main .ac-callout-warn,
:root[data-theme="light"] .ac-modal .ac-callout-warn {
  color:#946200!important; background:#fff7df!important; border-color:#f2d58a!important;
}

/* ===== janeta-theme-state-safe-utilities ===== */
/* Utility state classes must style only their state, not the resting element. */
.jn-main input:not([type="checkbox"]):not([type="radio"]),
.jn-main select,.jn-main textarea { color:var(--jn-text-strong)!important; }
.jn-main input::placeholder,.jn-main textarea::placeholder { color:var(--jn-text-muted)!important; opacity:1; }
.jn-main input::-webkit-input-placeholder,.jn-main textarea::-webkit-input-placeholder { color:var(--jn-text-muted)!important; }
.jn-main input[type="file"]::file-selector-button {
  color:var(--jn-text)!important; background:var(--jn-panel-hover)!important;
  border:1px solid var(--jn-border)!important; border-radius:7px; padding:5px 10px; margin-right:10px;
}
:root[data-theme="light"] .jn-main [class~="text-[#f08a8a]/80"],
:root[data-theme="light"] .jn-main [class~="text-[#f08a8a]/60"] { color:#b42335!important; }
:root[data-theme="light"] .jn-main [class~="text-[#4cd286]/80"],
:root[data-theme="light"] .jn-main [class~="text-[#4cd286]/60"],
:root[data-theme="light"] .jn-main [class~="!text-[#4cd286]"] { color:#087443!important; }
:root[data-theme="light"] .jn-main [class~="text-[#e0b155]/80"],
:root[data-theme="light"] .jn-main [class~="text-[#e0b155]/60"] { color:#946200!important; }
:root[data-theme="light"] .jn-main .customer-identity [class~="text-[#4cd286]"] { color:var(--jn-primary)!important; }
:root[data-theme="light"] .jn-main .customer-identity [class*="hover:text-[#4cd286]"]:hover { color:var(--jn-primary)!important; }
:root[data-theme="light"] .jn-main .ont-control-button[class*="hover:bg-[#193324]"]:hover { background:#eaf7ef!important; }
:root[data-theme="light"] .jn-main .ont-control-button[class*="hover:bg-[#352d1b]"]:hover { background:#fff7df!important; }
:root[data-theme="light"] .jn-main .ont-control-button[class*="hover:bg-[#361d1d]"]:hover { background:#fff0f1!important; }
:root[data-theme="light"] .jn-main [class*="hover:text-white"]:hover { color:var(--jn-text-strong)!important; }

/* ===== janeta-processing-translucent-status ===== */
:root[data-theme="light"] .jn-main #processingApp [class~="bg-[#2a1717]/40"] { background:#fff0f1!important; }
:root[data-theme="light"] .jn-main #processingApp [class~="bg-[#5e2b2b]/40"] { background:#fff0f1!important; }
:root[data-theme="light"] .jn-main #processingApp [class~="border-[#5e2b2b]/70"] { border-color:#f3c5cb!important; }

/* Shared Reverb connection indicator used by every realtime-enabled page. */
.jn-realtime-status {
    display:inline-flex; align-items:center; gap:8px; min-height:30px;
    max-width:100%; padding:5px 11px; border:1px solid var(--jn-border);
    border-radius:999px; background:var(--jn-surface-2); color:var(--jn-text-muted);
    font-size:11px; font-weight:600; line-height:1.2; white-space:nowrap;
}
.jn-realtime-status__dot {
    display:block; width:7px; height:7px; flex:0 0 7px;
    border-radius:50%; background:var(--jn-subtle);
}
.jn-realtime-status[data-state="connected"] {
    color:var(--jn-ok); border-color:var(--jn-ok-border); background:var(--jn-ok-bg);
}
.jn-realtime-status[data-state="connected"] .jn-realtime-status__dot {
    background:var(--jn-ok-dot); box-shadow:0 0 0 3px color-mix(in srgb,var(--jn-ok) 16%,transparent);
}
.jn-realtime-status[data-state="connecting"],
.jn-realtime-status[data-state="initialized"] {
    color:var(--jn-primary); border-color:color-mix(in srgb,var(--jn-primary) 28%,var(--jn-border));
    background:var(--jn-primary-soft);
}
.jn-realtime-status[data-state="connecting"] .jn-realtime-status__dot,
.jn-realtime-status[data-state="initialized"] .jn-realtime-status__dot { background:var(--jn-primary); animation:jn-pulse 1.2s ease-in-out infinite; }
.jn-realtime-status[data-state="unavailable"] {
    color:var(--jn-warn); border-color:var(--jn-warn-border); background:var(--jn-warn-bg);
}
.jn-realtime-status[data-state="unavailable"] .jn-realtime-status__dot { background:var(--jn-warn); }
.jn-realtime-status[data-state="disconnected"],
.jn-realtime-status[data-state="failed"],
.jn-realtime-status[data-state="error"] {
    color:var(--jn-danger); border-color:var(--jn-danger-border); background:var(--jn-danger-bg);
}
.jn-realtime-status[data-state="disconnected"] .jn-realtime-status__dot,
.jn-realtime-status[data-state="failed"] .jn-realtime-status__dot,
.jn-realtime-status[data-state="error"] .jn-realtime-status__dot { background:var(--jn-danger-dot); }
@media(max-width:600px) {
    .jn-realtime-status { font-size:10px; padding:5px 9px; }
}


/* Incident list/detail share a responsive, theme-aware layout. */
.incident-page {
    display:grid; width:100%; min-width:0; max-width:1480px; margin:0 auto;
    gap:18px; color:var(--jn-text);
}
.incident-header { min-width:0; }
.incident-eyebrow {
    margin-bottom:7px; color:var(--jn-text-muted); font-size:10px;
    font-weight:700; letter-spacing:.12em; text-transform:uppercase;
}
.incident-title {
    margin:0; color:var(--jn-text-strong); font-size:25px;
    font-weight:700; letter-spacing:-.035em; line-height:1.15;
}
.incident-description {
    max-width:720px; margin-top:7px; color:var(--jn-text-muted);
    font-size:12px; line-height:1.7;
}
.incident-stats {
    display:grid; grid-template-columns:repeat(2,minmax(0,1fr));
    overflow:hidden; border:1px solid var(--jn-border); border-radius:15px;
    background:var(--jn-panel);
}
.incident-stat { min-width:0; padding:17px 19px; }
.incident-stat + .incident-stat { border-left:1px solid var(--jn-border); }
.incident-stat-label {
    display:flex; align-items:center; gap:8px; color:var(--jn-text-muted);
    font-size:11px; font-weight:550;
}
.incident-stat-dot { width:7px; height:7px; flex:0 0 7px; border-radius:50%; }
.incident-stat-dot.is-active { background:var(--jn-danger-dot); }
.incident-stat-dot.is-resolved { background:var(--jn-ok-dot); }
.incident-stat-value {
    margin-top:8px; color:var(--jn-text-strong); font-size:25px;
    font-weight:700; letter-spacing:-.035em; line-height:1.1;
}
.incident-stat-value.is-active { color:var(--jn-danger); }
.incident-stat-value.is-resolved { color:var(--jn-ok); }
.incident-card {
    min-width:0; overflow:hidden; border:1px solid var(--jn-border);
    border-radius:15px; background:var(--jn-panel);
    box-shadow:0 8px 24px rgba(2,12,27,.035);
}
.incident-toolbar {
    display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between;
    gap:12px; padding:14px 16px; border-bottom:1px solid var(--jn-border);
}
.incident-tabs {
    display:inline-flex; max-width:100%; flex-wrap:wrap; gap:3px;
    padding:4px; border:1px solid var(--jn-border); border-radius:10px;
    background:var(--jn-surface-2);
}
.incident-tab {
    display:inline-flex; min-height:32px; align-items:center; justify-content:center;
    gap:5px; padding:0 11px; border-radius:7px; color:var(--jn-text-muted);
    font-size:11px; font-weight:600; white-space:nowrap;
    transition:background .15s,color .15s;
}
.incident-tab:hover { color:var(--jn-text-strong); background:var(--jn-panel-hover); }
.incident-tab.active {
    color:var(--jn-primary); background:var(--jn-primary-soft);
    box-shadow:inset 0 0 0 1px color-mix(in srgb,var(--jn-primary) 16%,transparent);
}
.incident-tab-count { color:inherit; font-variant-numeric:tabular-nums; opacity:.8; }
.incident-search {
    display:flex; flex:1 1 330px; min-width:0; max-width:460px;
    align-items:center; gap:8px; margin-left:auto;
}
.incident-search input {
    display:block; width:100%; min-width:0; height:39px; flex:1 1 auto;
    padding:0 12px; border:1px solid var(--jn-line-input); border-radius:9px;
    outline:none; color:var(--jn-text-strong); background:var(--jn-surface-2);
    font:inherit; font-size:11px;
}
.incident-search input::placeholder { color:var(--jn-text-muted); opacity:1; }
.incident-search input:focus {
    border-color:var(--jn-primary); box-shadow:0 0 0 3px var(--jn-primary-soft);
}
.incident-search button {
    display:inline-flex; min-width:82px; min-height:39px; flex:0 0 auto;
    align-items:center; justify-content:center; padding:0 15px;
    border:1px solid var(--jn-primary); border-radius:9px;
    color:#fff; background:var(--jn-primary); font-size:11px; font-weight:650;
    white-space:nowrap; cursor:pointer; transition:background .15s,border-color .15s;
}
.incident-search button:hover { background:var(--jn-primary-hover); border-color:var(--jn-primary-hover); }
.incident-search button:active { background:var(--jn-primary-pressed); }
.incident-table-wrap { width:100%; overflow-x:auto; }
.incident-table { width:100%; min-width:790px; border-collapse:collapse; text-align:left; }
.incident-table--detail { min-width:650px; }
.incident-table th {
    padding:12px 17px; border-bottom:1px solid var(--jn-line);
    color:var(--jn-text-muted); background:var(--jn-surface-2);
    font-size:10px; font-weight:700; letter-spacing:.045em;
    text-transform:uppercase; white-space:nowrap;
}
.incident-table td {
    padding:14px 17px; border-bottom:1px solid var(--jn-line-soft);
    color:var(--jn-text); font-size:11px; vertical-align:middle;
}
.incident-table tbody tr:last-child td { border-bottom:0; }
.incident-table tbody tr:hover { background:var(--jn-panel-hover); }
.incident-primary-text { color:var(--jn-text-strong); font-weight:650; }
.incident-muted-text { color:var(--jn-text-muted); }
.incident-subtext { display:block; margin-top:4px; color:var(--jn-text-muted); font-size:10px; line-height:1.5; }
.incident-status {
    display:inline-flex; align-items:center; gap:7px; color:var(--jn-text-muted);
    font-size:10px; font-weight:650; white-space:nowrap;
}
.incident-status::before {
    width:6px; height:6px; flex:0 0 6px; border-radius:50%;
    background:var(--jn-subtle); content:"";
}
.incident-status.is-active { color:var(--jn-danger); }
.incident-status.is-active::before { background:var(--jn-danger-dot); }
.incident-status.is-resolved { color:var(--jn-ok); }
.incident-status.is-resolved::before { background:var(--jn-ok-dot); }
.incident-detail-status {
    display:inline-flex; min-height:27px; align-items:center; padding:0 10px;
    border:1px solid var(--jn-border); border-radius:999px;
    color:var(--jn-text-muted); background:var(--jn-surface-2);
    font-size:10px; font-weight:650; white-space:nowrap;
}
.incident-detail-status.is-active {
    color:var(--jn-danger); border-color:var(--jn-danger-border); background:var(--jn-danger-bg);
}
.incident-detail-status.is-resolved {
    color:var(--jn-ok); border-color:var(--jn-ok-border); background:var(--jn-ok-bg);
}
.incident-detail-grid {
    display:grid; grid-template-columns:repeat(4,minmax(0,1fr));
    border-top:1px solid var(--jn-border);
}
.incident-detail-metric { min-width:0; padding:16px 18px; }
.incident-detail-metric + .incident-detail-metric { border-left:1px solid var(--jn-border); }
.incident-detail-label { color:var(--jn-text-muted); font-size:10px; }
.incident-detail-value {
    margin-top:6px; color:var(--jn-text-strong); font-size:12px;
    font-weight:650; line-height:1.5; overflow-wrap:anywhere;
}
.incident-section-head {
    display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between;
    gap:10px; padding:15px 18px; border-bottom:1px solid var(--jn-border);
}
.incident-link { color:var(--jn-primary); font-size:11px; font-weight:650; }
.incident-link:hover { color:var(--jn-primary-hover); text-decoration:underline; }
.incident-empty { padding:42px 18px!important; color:var(--jn-text-muted)!important; text-align:center; }
.incident-empty-icon {
    display:grid; width:40px; height:40px; place-items:center; margin:0 auto 12px;
    border:1px solid var(--jn-border); border-radius:50%;
    color:var(--jn-text-muted); background:var(--jn-surface-2);
}
.incident-footer {
    display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between;
    gap:12px; padding:13px 18px; border-top:1px solid var(--jn-border);
}
.incident-back {
    display:inline-flex; width:max-content; max-width:100%; align-items:center; gap:8px;
    color:var(--jn-text-muted); font-size:11px; font-weight:600;
}
.incident-back:hover { color:var(--jn-primary); }
@media(max-width:900px) {
    .incident-detail-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .incident-detail-metric:nth-child(3) { border-left:0; border-top:1px solid var(--jn-border); }
    .incident-detail-metric:nth-child(4) { border-top:1px solid var(--jn-border); }
}
@media(max-width:640px) {
    .incident-title { font-size:23px; }
    .incident-toolbar { align-items:stretch; padding:12px; }
    .incident-tabs { width:100%; }
    .incident-tab { flex:1 1 auto; padding:0 8px; }
    .incident-search { width:100%; max-width:none; flex:1 1 100%; margin-left:0; }
    .incident-search button { min-width:78px; }
    .incident-stats { grid-template-columns:minmax(0,1fr); }
    .incident-stat + .incident-stat { border-left:0; border-top:1px solid var(--jn-border); }
    .incident-detail-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
    .incident-detail-metric { padding:14px; }
    .incident-footer { padding:12px 14px; }
}

/* ===== janeta-cloudguard-layout =====
   Tempel sebagai <style id="janeta-cloudguard-layout"> PALING AKHIR di <head>
   (setelah semua <style> yang sudah ada). Prefix `:root[data-theme]` dipakai
   supaya menang dari aturan light/dark lama yang specificity-nya sama. */

/* ---------- Token: abu-abu netral, panel putih ---------- */
:root[data-theme="light"] {
  --jn-bg:#ececed; --jn-sidebar:#ececed;
  --jn-panel:#fff; --jn-panel-hover:#f4f4f5; --jn-surface:#fff; --jn-surface-2:#f6f6f7;
  --jn-border:#e7e7e9; --jn-line:#ececee; --jn-line-soft:#f1f1f3; --jn-line-input:#d9d9dd;
  --jn-text:#4a4a50; --jn-text-strong:#151517;
  --jn-text-muted:#85858c; --jn-muted:#85858c; --jn-subtle:#a4a4ab;
  --jn-nav-active:#fff; --jn-nav-hover:rgba(0,0,0,.045);
  --jn-radius:16px; --jn-topbar-height:64px;
}
:root[data-theme="dark"] {
  --jn-bg:#141415; --jn-sidebar:#141415;
  --jn-panel:#1c1c1e; --jn-panel-hover:#242427; --jn-surface:#1c1c1e; --jn-surface-2:#222225;
  --jn-border:#2d2d31; --jn-line:#2d2d31; --jn-line-soft:rgba(255,255,255,.06); --jn-line-input:#3a3a3f;
  --jn-text:#d2d2d8; --jn-text-strong:#f6f6f8;
  --jn-text-muted:#8f8f98; --jn-muted:#8f8f98; --jn-subtle:#6f6f78;
  --jn-nav-active:#252528; --jn-nav-hover:rgba(255,255,255,.05);
  --jn-radius:16px; --jn-topbar-height:64px;
}

/* ---------- Sidebar: menyatu dengan background, tanpa garis ---------- */
:root[data-theme] .jn-sidebar {
  background:var(--jn-sidebar); border-right:0; box-shadow:none;
}
:root[data-theme] .jn-sidebar-brand {
  height:var(--jn-topbar-height); padding:0 14px 0 20px;
  background:transparent; border-bottom:0;
}
:root[data-theme] .jn-desktop-collapse-toggle {
  width:30px; height:30px; border-radius:9px; color:var(--jn-subtle);
}
:root[data-theme] .jn-desktop-collapse-toggle:hover {
  color:var(--jn-text-strong); background:var(--jn-nav-hover); border-color:transparent;
}
:root[data-theme] .jn-sidebar-scroll { padding:8px 12px 16px; }
:root[data-theme] .jn-sidebar-section { margin-top:20px; }
:root[data-theme] .jn-sidebar-section:first-child { margin-top:10px; }
:root[data-theme] .jn-sidebar-footer {
  padding:12px 20px; border-top:0; color:var(--jn-subtle)!important;
}

/* Workspace switcher (pill putih di bawah logo) */
.jn-ws-card {
  display:flex; align-items:center; gap:10px; margin:2px 12px 4px; padding:9px 10px;
  border:1px solid var(--jn-border); border-radius:14px; background:var(--jn-surface);
  box-shadow:0 1px 2px rgba(0,0,0,.04); color:var(--jn-text-strong);
}
.jn-ws-logo {
  width:26px; height:26px; flex:0 0 26px; display:grid; place-items:center;
  border-radius:8px; background:var(--jn-text-strong); color:var(--jn-surface);
  font-size:12px; font-weight:700;
}
.jn-ws-name {
  flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;
  font-size:13px; font-weight:550;
}
.jn-ws-card > svg { width:14px; height:14px; flex:0 0 14px; color:var(--jn-subtle); }

/* Label section & item navigasi */
:root[data-theme] .jn-section-label {
  padding:0 10px; margin-bottom:6px; font-size:10.5px; font-weight:600;
  letter-spacing:.07em; text-transform:uppercase; color:var(--jn-subtle)!important;
}
:root[data-theme] .jn-nav-item,
:root[data-theme] .jn-nav-group > summary {
  min-height:36px; gap:10px; border-radius:10px;
  font-size:13px; font-weight:500; color:var(--jn-text-muted);
}
:root[data-theme] .jn-nav-item:hover,
:root[data-theme] .jn-nav-group > summary:hover {
  background:var(--jn-nav-hover); color:var(--jn-text-strong);
}
/* Aktif = pill putih mengambang, tanpa bar hijau di kiri */
:root[data-theme] .jn-sidebar .jn-nav-item.active,
:root[data-theme] .jn-sidebar .jn-nav-group.active > summary {
  background:var(--jn-nav-active)!important; color:var(--jn-text-strong)!important;
  font-weight:600; box-shadow:0 1px 2px rgba(0,0,0,.07), 0 0 0 1px var(--jn-border);
}
:root[data-theme] .jn-nav-item.active::before { display:none; }
:root[data-theme] .jn-nav-item svg,
:root[data-theme] .jn-nav-group > summary svg { width:16px; height:16px; }
:root[data-theme] .jn-nav-children { margin-left:19px; border-left-color:var(--jn-border); }

/* Badge hitungan di kanan item (pakai <span class="jn-nav-badge">3</span>) */
.jn-nav-badge {
  margin-left:auto; min-width:22px; height:22px; padding:0 6px;
  display:grid; place-items:center; border-radius:7px;
  background:var(--jn-surface); color:var(--jn-text-muted);
  font-size:11px; font-weight:600; box-shadow:0 0 0 1px var(--jn-border);
}

/* ---------- Topbar: transparan, search pill di kiri, ikon kotak di kanan ---------- */
:root[data-theme] .jn-topbar {
  padding:0 18px 0 8px; gap:12px;
  background:var(--jn-bg); border-bottom:0; box-shadow:none;
  backdrop-filter:none; -webkit-backdrop-filter:none;
}
:root[data-theme] .jn-topbar-left { flex:0 0 auto; }
:root[data-theme] .jn-topbar-right { flex:1 1 auto; min-width:0; gap:10px; }

:root[data-theme] .jn-theme-toggle,
:root[data-theme] .jn-mobile-toggle,
:root[data-theme] .jn-logout {
  width:38px; height:38px; border:1px solid var(--jn-border); border-radius:11px;
  background:var(--jn-surface); color:var(--jn-text-muted);
  box-shadow:0 1px 2px rgba(0,0,0,.03);
}
:root[data-theme] .jn-theme-toggle:hover,
:root[data-theme] .jn-mobile-toggle:hover {
  background:var(--jn-panel-hover); color:var(--jn-text-strong); border-color:var(--jn-border);
}
:root[data-theme] .jn-logout:hover { background:rgba(229,72,77,.1); color:#d23f48; }
:root[data-theme] .jn-avatar {
  width:36px; height:36px; border:1px solid var(--jn-border);
  background:var(--jn-surface); color:var(--jn-text-strong);
}

.jn-kbd {
  flex:0 0 auto; padding:3px 7px; border-radius:7px; border:1px solid var(--jn-border);
  background:var(--jn-surface-2); color:var(--jn-text-muted);
  font:600 11px/1 Inter, system-ui, sans-serif;
}
:root[data-theme] .jn-sr { border-radius:12px; }

@media (min-width:601px) {
  :root[data-theme] .jn-global-search {
    order:-1; margin-right:auto; width:min(440px,100%); height:40px;
    padding:0 8px 0 13px; border:1px solid var(--jn-border); border-radius:12px;
    background:var(--jn-surface); box-shadow:0 1px 2px rgba(0,0,0,.03);
  }
}

/* ---------- Konten: satu panel putih besar yang mengambang ---------- */
:root[data-theme] .jn-workspace { padding:0 14px 14px 0; }
:root[data-theme] .jn-main {
  max-width:none; margin:0;
  min-height:calc(100vh - var(--jn-topbar-height) - 14px);
  padding:26px 28px 36px;
  background:var(--jn-panel); border:1px solid var(--jn-border);
  border-radius:22px; box-shadow:0 1px 2px rgba(16,16,20,.04);
}
/* Card di dalam panel: datar, hanya border tipis */
:root[data-theme] .jn-main :is(.jn-card,.jn-section,.jn-stat-card,.jn-panel,.incident-card,.incident-stats) {
  box-shadow:none; border-radius:16px;
}

/* ---------- Desktop ---------- */
@media (min-width:901px) {
  /* judul halaman tampil di dalam panel, bukan di topbar */
  :root[data-theme] .jn-page-heading,
  :root[data-theme] .jn-topbar .jn-sidebar-toggle { display:none!important; }

  /* rail ikon saat sidebar diciutkan */
  :root[data-theme].jn-sidebar-collapsed .jn-sidebar-brand { padding:0; }
  :root[data-theme].jn-sidebar-collapsed .jn-ws-card {
    width:46px; margin:2px auto 4px; padding:9px 0; justify-content:center;
  }
  :root[data-theme].jn-sidebar-collapsed .jn-ws-name,
  :root[data-theme].jn-sidebar-collapsed .jn-ws-card > svg { display:none; }
}

/* ---------- Tablet & mobile ---------- */
@media (max-width:900px) {
  :root[data-theme] .jn-sidebar { background:var(--jn-bg); border-right:1px solid var(--jn-border); }
  :root[data-theme] .jn-workspace { padding:0 8px 8px; }
  :root[data-theme] .jn-topbar { padding:0 8px; }
  :root[data-theme] .jn-main { padding:18px 16px 28px; border-radius:18px; }
}
@media (max-width:600px) {
  :root[data-theme] .jn-main { padding:16px 14px 24px; border-radius:16px; }
  .jn-kbd { display:none; }
}

:root[data-theme] body {
  font-family: "Inter Variable", Inter, ui-sans-serif, system-ui, "Segoe UI", sans-serif;
  font-feature-settings: "cv11", "ss01", "tnum";
  -webkit-font-smoothing: antialiased;
}
:root[data-theme] .jn-main { letter-spacing: -0.005em; }

:root[data-theme] .jn-topbar { padding:0; gap:0; }
@media (min-width:901px) {
  :root[data-theme] .jn-topbar-left { display:none; }
}
@media (max-width:900px) {
  :root[data-theme] .jn-topbar { padding:0; gap:10px; }
}

/* Hapus kotak input di dalam pill search (border dobel) */
:root[data-theme] .jn-global-search input[type="search"] {
  height:100%; padding:0; border:0!important; border-radius:0;
  background:transparent!important; box-shadow:none!important; outline:none!important;
}
/* Fokus ditampilkan di pill-nya, bukan di input */
:root[data-theme] .jn-global-search:focus-within {
  border-color:var(--jn-primary);
  box-shadow:0 0 0 3px var(--jn-primary-soft);
}

/* Napas antara sidebar dan panel (desktop) */
@media (min-width:901px) {
  :root[data-theme] .jn-workspace { padding:0 16px 16px 14px; }
  :root[data-theme] .jn-main { min-height:calc(100vh - var(--jn-topbar-height) - 16px); }
}

/* Sembunyikan scrollbar sidebar (scroll mouse/trackpad tetap jalan) */
:root[data-theme] .jn-sidebar-scroll { scrollbar-width:none; padding-right:12px; }
:root[data-theme] .jn-sidebar-scroll::-webkit-scrollbar { display:none; }

/* Isi panel lebih lega */
:root[data-theme] .jn-main { padding:32px 36px 44px; }
:root[data-theme] .jn-breadcrumb { margin-bottom:20px; }

/* Sidebar sedikit lebih lega */
:root[data-theme] .jn-sidebar-section { margin-top:24px; }
:root[data-theme] .jn-nav-item,
:root[data-theme] .jn-nav-group > summary { min-height:38px; }
:root[data-theme] .jn-nav-item + .jn-nav-item { margin-top:2px; }

/* Tablet & mobile tetap padat */
@media (max-width:900px) {
  :root[data-theme] .jn-main { padding:18px 16px 28px; }
}
@media (max-width:600px) {
  :root[data-theme] .jn-main { padding:16px 14px 24px; }
}

.jn-logo { width:300px; height:auto; display:block; }
:root[data-theme="light"] .jn-logo--for-dark  { display:none; }
:root[data-theme="dark"]  .jn-logo--for-light { display:none; }

:root[data-theme] .jn-brand-logo {
  height:100%; display:flex; align-items:center; flex:0 1 auto;
}
:root[data-theme] .jn-logo {
  height:34px; max-width:170px;
}
:root[data-theme] .jn-logo--for-dark  { display:block; }
:root[data-theme] .jn-logo--for-light { display:none; }
:root[data-theme="light"] .jn-logo--for-dark  { display:none; }
:root[data-theme="light"] .jn-logo--for-light { display:block; }
:root[data-theme="dark"]  .jn-logo--for-light { display:none; }

/* Tombol collapse sejajar dengan logo */
:root[data-theme] .jn-desktop-collapse-toggle { align-self:center; margin-top:0; margin-bottom:0; }

/* Logo besar & rata tengah di sidebar */
:root[data-theme] .jn-sidebar-brand {
  position:relative; justify-content:center; padding:0 48px;
}
:root[data-theme] .jn-brand-logo {
  flex:1 1 auto; justify-content:center; align-items:center; height:100%;
}
:root[data-theme] .jn-logo {
  height:42px; width:auto; max-width:100%;
  object-fit:contain; object-position:center;
}
:root[data-theme] .jn-desktop-collapse-toggle {
  position:absolute; right:12px; top:50%; transform:translateY(-50%); margin:0;
}

/* Mode sidebar ciut: tombol kembali ke tengah rail */
@media (min-width:901px) {
  :root[data-theme].jn-sidebar-collapsed .jn-desktop-collapse-toggle {
    position:static; transform:none; margin:0 auto;
  }
}

@media (min-width:901px) {
  :root[data-theme].jn-sidebar-collapsed .jn-brand-logo,
  :root[data-theme].jn-sidebar-collapsed .jn-logo {
    display:none!important;
  }
  :root[data-theme].jn-sidebar-collapsed .jn-sidebar-brand {
    justify-content:center; padding:0;
  }
}

</style>


    </head>

<body>
@php
    $user = auth()->user();

    $can = fn (string $permission) => $user->hasPermission($permission);

    $initials = collect(preg_split('/\s+/', trim($user->name)))
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_substr($part, 0, 1))
        ->implode('');

    $sections = [
        [
            'label' => 'Workspace',
            'items' => [
                [
                    'label' => 'Dashboard',
                    'icon' => 'layout-dashboard',
                    'route' => 'dashboard',
                    'url' => route('dashboard'),
                    'match' => ['dashboard'],
                    'can' => $can('dashboard.view'),
                ],
                [
                    'label' => 'Cari ONT',
                    'icon' => 'search',
                    'route' => 'dashboard.ont',
                    'match' => ['dashboard.ont'],
                    'can' => $can('ont.lookup'),
                ],
            ],
        ],
        [
            'label' => 'Network',
            'items' => [
                [
                    'label' => 'Perangkat',
                    'icon' => 'server',
                    'match' => ['olts.*', 'router.*'],
                    'children' => [
                        [
                            'label' => 'OLT Management',
                            'icon' => 'server',
                            'route' => 'olts.index',
                            'match' => ['olts.index'],
                            'can' => $can('olt.view'),
                        ],
                        [
                            'label' => 'Router Management',
                            'icon' => 'cpu',
                            'match' => ['router.*'],
                            'children' => [
                                [
                                    'label' => 'MikroTik',
                                    'icon' => 'router',
                                    'route' => 'router.mikrotik.index',
                                    'match' => ['router.mikrotik.*'],
                                    'can' => $can('router-mikrotik.view'),
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'label' => 'Live Location',
                    'icon' => 'map-pin',
                    'route' => 'location.live',
                    'match' => ['location.live', 'location.history'],
                    'can' => $can('location.view'),
                ],
            ],
        ],
        [
            'label' => 'Monitoring',
            'items' => [
                [
                    'label' => 'Atlas',
                    'icon' => 'map',
                    'route' => 'dashboard.atlas',
                    'match' => ['dashboard.atlas'],
                    'can' => $user->hasRole(['admin', 'super-admin', 'noc']),
                ],
                [
                    'label' => 'Incident',
                    'icon' => 'triangle-alert',
                    'route' => 'incidents.index',
                    'match' => ['incidents.*'],
                    'can' => $can('incident.view'),
                ],
                [
                    'label' => 'Customer Downtime',
                    'icon' => 'history',
                    'route' => 'customer-downtime.index',
                    'match' => ['customer-downtime.*'],
                    'can' => $can('incident.view'),
                ],
            ],
        ],
        [
            'label' => 'Tools',
            'items' => [
                // Semua menu tools
                [
                    'label' => 'Customer Inspector',
                    'icon' => 'users-round',
                    'route' => 'customers.index',
                    'match' => ['customers.*'],
                    'can' => $can('customer.intelligence.view'),
                ],
                [
                    'label' => 'Auto Provision',
                    'icon' => 'plug-zap',
                    'route' => 'auto-provision.index',
                    'match' => ['auto-provision.*'],
                    'can' => $can('tools.auto-provision'),
                ],
                [
                    'label' => 'ONT Inspector',
                    'icon' => 'activity',
                    'route' => 'tools.ont-inspector',
                    'match' => ['tools.ont-inspector'],
                    'can' => $can('tools.ont-inspector'),
                ],
            ],
        ],
        [
            'label' => 'Activity',
            'items' => [
                [
                    'label' => 'OLT Activity',
                    'icon' => 'server',
                    'route' => 'olt-activity',
                    'match' => ['olt-activity'],
                    'can' => $can('activity.olt.view'),
                ],
                [
                    'label' => 'MikroTik Activity',
                    'icon' => 'router',
                    'route' => 'router-activity',
                    'match' => ['router-activity'],
                    'can' => $can('activity.mikrotik.view'),
                ],
                [
                    'label' => 'User Activity',
                    'icon' => 'shield-check',
                    'route' => 'user-activity',
                    'match' => ['user-activity'],
                    'can' => $can('activity.user.view'),
                ],
            ],
        ],
        [
            'label' => 'Management',
            'items' => [
                [
                    'label' => 'Telegram',
                    'icon' => 'send',
                    'route' => 'telegram.whitelist.index',
                    'match' => ['telegram.whitelist.*'],
                    'can' => $can('telegram.whitelist.view'),
                ],
                [
                    'label' => 'Mapping Polygon Sub-area',
                    'icon' => 'map-pinned',
                    'route' => 'area-mapping.index',
                    'match' => ['area-mapping.*'],
                    'can' => $can('access.manage'),
                ],
                [
                    'label' => 'Pengguna',
                    'icon' => 'users',
                    'route' => 'users.index',
                    'match' => ['users.*'],
                    'can' => $can('users.view'),
                ],
                [
                    'label' => 'Access Control',
                    'icon' => 'shield-check',
                    'route' => 'access.index',
                    'match' => ['access.*'],
                    'can' => $can('access.view'),
                ],
            ],
        ],
    ];

    $filterItems = function (array $items) use (&$filterItems) {
        return collect($items)
            ->filter(fn ($item) => $item['can'] ?? true)
            ->map(function ($item) use (&$filterItems) {
                if (isset($item['children'])) {
                    $item['children'] = $filterItems($item['children'])->all();
                }

                return $item;
            })
            ->filter(fn ($item) =>
                !isset($item['children']) || count($item['children']) > 0
            )
            ->values();
    };

    foreach ($sections as &$section) {
        $section['items'] = $filterItems($section['items'])->all();
    }
    unset($section);

    $sections = array_values(array_filter(
        $sections,
        fn ($section) => count($section['items']) > 0
    ));
    $isActive = fn (array $item) =>
    !empty($item['match']) &&
    request()->routeIs(...$item['match']);

    $canTrack = $can('location.track');
@endphp

<div class="jn-app">

    {{-- SIDEBAR --}}
    <aside class="jn-sidebar" id="jnSidebar">

        <div class="jn-sidebar-brand">
            @if($activeUiTheme === 'naruto')
                <a href="{{ route('dashboard') }}" class="jn-naruto-brand" aria-label="Naruto Dashboard" title="Naruto Shinobi Edition">
                    <img class="jn-naruto-brand-full" src="{{ asset('images/themes/naruto/naruto-wordmark.svg') }}?v=1" alt="NARUTO">
                    <img class="jn-naruto-brand-compact" src="{{ asset('images/themes/naruto/konoha-mark.svg') }}?v=1" alt="">
                </a>
            @else
                <a href="{{ route('dashboard') }}" class="jn-brand-logo" aria-label="JANETA Dashboard">
                    <img class="jn-logo jn-logo--for-dark"
                        src="{{ asset('images/jangkau-logo-light.png') }}" alt="JANETA">
                    <img class="jn-logo jn-logo--for-light"
                        src="{{ asset('images/jangkaunet-logo-dark.png') }}" alt="JANETA">
                </a>
            @endif
            <button type="button"
                    class="jn-desktop-collapse-toggle"
                    id="jnDesktopSidebarToggle"
                    aria-label="Collapse sidebar"
                    aria-controls="jnSidebar"
                    aria-expanded="true"
                    title="Collapse sidebar">
                <i data-lucide="panel-left-close"></i>
            </button>
        </div>

        <div class="jn-sidebar-scroll">

            @foreach($sections as $section)
                <section class="jn-sidebar-section">

                    <div class="jn-section-label">
                        {{ $section['label'] }}
                    </div>

                    @include('layouts.partials.sidebar-items', [
                        'items' => $section['items'],
                        'depth' => 0,
                        'isActive' => $isActive,
                    ])

                </section>
            @endforeach

        </div>

        <div class="jn-sidebar-footer">
            JangkauNet NetOps Assistant
            <span class="float-right">v1.0</span>
        </div>

    </aside>

    <div class="jn-sidebar-backdrop" id="jnSidebarBackdrop"></div>

    {{-- WORKSPACE --}}
    <div class="jn-workspace">

        {{-- TOPBAR --}}
        <header class="jn-topbar">

            <div class="jn-topbar-left">
                <button type="button"
                        class="jn-mobile-toggle jn-sidebar-toggle"
                        id="jnSidebarToggle"
                        aria-label="Sembunyikan sidebar"
                        aria-controls="jnSidebar"
                        aria-expanded="true"
                        title="Sembunyikan sidebar">
                    <i data-lucide="panel-left-close"></i>
                </button>

                <div class="jn-page-heading">
                    {{ $title ?? 'Dashboard' }}
                </div>
            </div>

            <div class="jn-topbar-right">

                <button type="button"
                        class="jn-theme-toggle"
                        id="jnThemeToggle"
                        aria-label="Ganti tema"
                        aria-pressed="false"
                        title="Ganti tema">
                    <i data-lucide="sun"></i>
                </button>

                @if($can('ont.search'))
                    <div class="jn-global-search">
                        <i data-lucide="search"></i>
                        <input type="search"
                               id="jnGlobalSearch"
                               autocomplete="off"
                               data-endpoint="{{ route('api.v1.ont.search') }}"
                               placeholder="Cari ONT: SN, ID pelanggan, nama...  ( / )">

                        <div class="jn-sr" id="jnSearchResults" hidden></div>
                    </div>
                @endif

                <div class="jn-account">

                    <span class="jn-account-name" title="{{ $user->name }}">
                        {{ $user->name }}
                    </span>

                    <div class="jn-avatar" title="{{ $user->name }}">
                        {{ $initials }}
                    </div>

                    <form method="POST"
                          action="{{ route('api.v1.logout') }}"
                          onsubmit="window.__locationTracker?.stop();">
                        @csrf

                        <button type="submit"
                                class="jn-logout"
                                title="Keluar"
                                aria-label="Keluar">
                            <i data-lucide="log-out"></i>
                        </button>
                    </form>

                </div>
            </div>

        </header>

        {{-- MAIN CONTENT --}}
        <main class="jn-main">
            @if($activeUiTheme === 'naruto')
                <section class="jn-shinobi-worldbar" aria-label="Shinobi Network Operations">
                    <div class="jn-world-brand">
                        <img src="{{ asset('images/themes/naruto/sharingan.svg') }}?v=2" alt="" loading="eager">
                        <div><div class="jn-world-kicker">KONOHA SHINOBI COMMAND</div><div class="jn-world-title">SHINOBI WORLD OPERATIONS</div><div class="jn-world-subtitle">WILL OF FIRE · CHAKRA · CONNECTIVITY</div></div>
                    </div>
                    <div class="jn-world-roster" aria-label="Shinobi roster">
                        <span class="jn-world-character naruto"><b>火</b>NARUTO</span>
                        <span class="jn-world-character sasuke"><b>写</b>SASUKE</span>
                        <span class="jn-world-character itachi"><b>暁</b>ITACHI</span>
                        <span class="jn-world-character kakashi"><b>忍</b>KAKASHI</span>
                        <span class="jn-world-character akatsuki"><b>雲</b>AKATSUKI</span>
                    </div>
                </section>
            @endif

            @if(session('success'))
                <div class="jn-alert jn-alert-success">
                    <i data-lucide="check-circle" class="inline-block w-4 h-4 mr-2"></i>
                    {{ session('success') }}
                </div>
            @endif

            @if(session('error'))
                <div class="jn-alert jn-alert-error">
                    <i data-lucide="alert-circle" class="inline-block w-4 h-4 mr-2"></i>
                    {{ session('error') }}
                </div>
            @endif

            @if($errors->any())
                <div class="jn-alert jn-alert-error">
                    <ul class="list-inside list-disc space-y-1">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{ $slot }}

        </main>

    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const sidebar = document.getElementById('jnSidebar');
        const toggle = document.getElementById('jnSidebarToggle');
        const desktopToggle = document.getElementById('jnDesktopSidebarToggle');
        const backdrop = document.getElementById('jnSidebarBackdrop');
        const themeToggle = document.getElementById('jnThemeToggle');
        const root = document.documentElement;

        const applyTheme = (theme, persist = false) => {
            root.dataset.theme = theme;
            window.dispatchEvent(new CustomEvent('janeta:themechange', { detail: { theme } }));
            if (persist) {
                try { localStorage.setItem('janeta-theme', theme); } catch (_) {}
            }
            if (themeToggle) {
                const nextIcon = theme === 'dark' ? 'sun' : 'moon';
                themeToggle.innerHTML = `<i data-lucide="${nextIcon}"></i>`;
                themeToggle.setAttribute('aria-pressed', String(theme === 'dark'));
                themeToggle.title = theme === 'dark' ? 'Aktifkan light mode' : 'Aktifkan dark mode';
                themeToggle.setAttribute('aria-label', themeToggle.title);
                window.lucide?.createIcons();
            }
        };

        applyTheme(root.dataset.theme || 'dark');
        themeToggle?.addEventListener('click', () => {
            applyTheme(root.dataset.theme === 'dark' ? 'light' : 'dark', true);
        });

        const desktopSidebar = window.matchMedia('(min-width: 901px)');
        const sidebarStorageKey = 'janeta-sidebar-hidden';

        const setToggleState = (hidden) => {
            if (!toggle) return;
            const icon = hidden ? 'panel-left-open' : 'panel-left-close';
            const label = hidden ? 'Tampilkan sidebar' : 'Sembunyikan sidebar';
            toggle.innerHTML = `<i data-lucide="${icon}"></i>`;
            toggle.setAttribute('aria-expanded', String(!hidden));
            toggle.setAttribute('aria-label', label);
            toggle.title = label;
            window.lucide?.createIcons();
        };

        const closeSidebar = () => {
            sidebar?.classList.remove('open');
            backdrop?.classList.remove('show');

            if (!desktopSidebar.matches && toggle) {
                toggle.innerHTML = '<i data-lucide="menu"></i>';
                toggle.setAttribute('aria-expanded', 'false');
                toggle.setAttribute('aria-label', 'Buka sidebar');
                toggle.title = 'Buka sidebar';
                window.lucide?.createIcons();
            }
        };

        const setDesktopSidebarHidden = (hidden, persist = false) => {
            root.classList.toggle('jn-sidebar-collapsed', hidden);
            setToggleState(hidden);
            if (desktopToggle) {
                const icon = hidden ? 'panel-left-open' : 'panel-left-close';
                const label = hidden ? 'Expand sidebar' : 'Collapse sidebar';
                desktopToggle.innerHTML = `<i data-lucide="${icon}"></i>`;
                desktopToggle.setAttribute('aria-expanded', String(!hidden));
                desktopToggle.setAttribute('aria-label', label);
                desktopToggle.title = label;
                window.lucide?.createIcons();
            }
            if (persist) {
                try { localStorage.setItem(sidebarStorageKey, hidden ? '1' : '0'); } catch (_) {}
            }
        };

        // Desktop preference is independent from the temporary mobile drawer state.
        const applySidebarMode = () => {
            if (desktopSidebar.matches) {
                closeSidebar();
                let hidden = root.classList.contains('jn-sidebar-collapsed');
                try {
                    const saved = localStorage.getItem(sidebarStorageKey);
                    if (saved === '1' || saved === '0') hidden = saved === '1';
                } catch (_) {}
                setDesktopSidebarHidden(hidden);
            } else {
                root.classList.remove('jn-sidebar-collapsed');
                closeSidebar();
                if (toggle) {
                    toggle.innerHTML = '<i data-lucide="menu"></i>';
                    toggle.setAttribute('aria-expanded', 'false');
                    toggle.setAttribute('aria-label', 'Buka sidebar');
                    toggle.title = 'Buka sidebar';
                    window.lucide?.createIcons();
                }
            }
        };

        applySidebarMode();
        desktopSidebar.addEventListener?.('change', applySidebarMode);

        desktopToggle?.addEventListener('click', () => {
            if (desktopSidebar.matches) {
                setDesktopSidebarHidden(!root.classList.contains('jn-sidebar-collapsed'), true);
            }
        });

        toggle?.addEventListener('click', () => {
            if (desktopSidebar.matches) {
                setDesktopSidebarHidden(!root.classList.contains('jn-sidebar-collapsed'), true);
                return;
            }

            const opening = !sidebar?.classList.contains('open');
            sidebar?.classList.toggle('open', opening);
            backdrop?.classList.toggle('show', opening);
            if (toggle) {
                toggle.setAttribute('aria-expanded', String(opening));
                toggle.setAttribute('aria-label', opening ? 'Tutup sidebar' : 'Buka sidebar');
                toggle.title = opening ? 'Tutup sidebar' : 'Buka sidebar';
                toggle.innerHTML = `<i data-lucide="${opening ? 'panel-left-close' : 'menu'}"></i>`;
                window.lucide?.createIcons();
            }
        });

        backdrop?.addEventListener('click', closeSidebar);

        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                closeSidebar();
            }
        });

        // Close sibling dropdowns only at the same nesting level.
        document.querySelectorAll('.jn-nav-group').forEach(group => {
            group.addEventListener('toggle', () => {
                if (!group.open) return;

                [...group.parentElement.children]
                    .filter(el =>
                        el !== group &&
                        el.matches('.jn-nav-group') &&
                        el.open
                    )
                    .forEach(el => el.removeAttribute('open'));
            });
        });

        // Close mobile sidebar after navigation.
        sidebar?.querySelectorAll('a.jn-nav-item').forEach(link => {
            link.addEventListener('click', closeSidebar);
        });

        window.lucide?.createIcons();

        (() => {
            const input = document.getElementById('jnGlobalSearch');
            const box = document.getElementById('jnSearchResults');
            if (!input || !box) return;

            let timer, ctrl, active = -1;

            const el = (tag, cls, text) => {
                const e = document.createElement(tag);
                if (cls) e.className = cls;
                if (text != null) e.textContent = text;
                return e;
            };

            const hide = () => { box.hidden = true; active = -1; };
            const items = () => [...box.querySelectorAll('.jn-sr-item')];

            const setActive = (i) => {
                const list = items();
                if (!list.length) return;
                active = (i + list.length) % list.length;
                list.forEach((a, n) => a.classList.toggle('active', n === active));
                list[active].scrollIntoView({ block: 'nearest' });
            };

            const message = (text) => {
                box.replaceChildren(el('div', 'jn-sr-empty', text));
                box.hidden = false;
            };

            const render = (rows, q) => {
                if (!rows.length) return message(`Tidak ada hasil untuk "${q}"`);

                box.replaceChildren(...rows.map(r => {
                    const a = el('a', 'jn-sr-item');
                    a.href = r.url;

                    const top = el('div', 'jn-sr-top');
                    top.append(
                        el('span', 'jn-sr-title', r.customer_name || r.description || r.serial_number),
                        el('span',
                            'jn-sr-badge' + ((r.run_state || '').toLowerCase() === 'online' ? ' ok' : ''),
                            r.run_state || '-')
                    );

                    const sub = [
                        r.customer_id,
                        r.serial_number,
                        r.olt && `${r.olt} ${r.position}`,
                        r.rx != null && `${r.rx} dBm`,
                    ].filter(Boolean).join(' · ');

                    a.append(top, el('div', 'jn-sr-sub', sub));
                    return a;
                }));

                box.hidden = false;
                active = -1;
            };

            const run = async (q) => {
                ctrl?.abort();
                ctrl = new AbortController();

                try {
                    const res = await fetch(`${input.dataset.endpoint}?q=${encodeURIComponent(q)}`, {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        signal: ctrl.signal,
                    });

                    if (res.status === 429) return message('Terlalu banyak request, coba sebentar lagi.');
                    if (!res.ok) return message('Gagal mencari, coba lagi.');

                    render((await res.json()).data, q);
                } catch (e) {
                    if (e.name !== 'AbortError') message('Gagal mencari, coba lagi.');
                }
            };

            input.addEventListener('input', () => {
                clearTimeout(timer);
                const q = input.value.trim();

                if (q.length < 3) { ctrl?.abort(); return hide(); }
                timer = setTimeout(() => run(q), 250);
            });

            input.addEventListener('focus', () => { if (box.children.length) box.hidden = false; });

            input.addEventListener('keydown', (e) => {
                if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
                else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
                else if (e.key === 'Enter') {
                    const list = items();
                    const target = list[active] ?? list[0];
                    if (target) { e.preventDefault(); target.click(); }
                }
                else if (e.key === 'Escape') { hide(); input.blur(); }
            });

            document.addEventListener('click', (e) => {
                if (!e.target.closest('.jn-global-search')) hide();
            });

            // shortcut "/" untuk fokus ke search
            document.addEventListener('keydown', (e) => {
                if (e.key !== '/' || e.ctrlKey || e.metaKey) return;
                if (e.target.matches('input, textarea, select, [contenteditable]')) return;
                e.preventDefault();
                input.focus();
            });
        })();
    });
</script>

@if($canTrack)
    @include('location._tracker')
@endif

@stack('scripts')






































@if($activeUiTheme === 'naruto')
    <div class="jn-fire-cursor" id="jnFireCursor" aria-hidden="true"></div>
    <div class="jn-shinobi-loader" id="jnShinobiLoader" aria-hidden="true">
        <div class="jn-loader-backdrop"></div>
        <div class="jn-loader-core">
            <div class="jn-loader-eye">
                <span class="jn-loader-orbit"></span>
                <img src="{{ asset('images/themes/naruto/sharingan.svg') }}" alt="">
            </div>
            <div class="jn-loader-title">CHAKRA FLOW</div>
            <div class="jn-loader-caption">HIDDEN LEAF VILLAGE · NINJA NETWORK DEFENSE</div>
            <div class="jn-loader-seal"><span></span><span></span><span></span></div>
        </div>
    </div>
    <script>
        (() => {
            const root = document.documentElement;
            if (root.dataset.uiTheme !== 'naruto') return;

            const loader = document.getElementById('jnShinobiLoader');
            if (!loader) return;

            const show = () => {
                loader.classList.add('is-active');
                loader.setAttribute('aria-hidden', 'false');
            };
            const hide = () => {
                loader.classList.remove('is-active');
                loader.setAttribute('aria-hidden', 'true');
            };

            // Trigger only when the browser is actually navigating away.
            // Click/submit handlers are intentionally avoided because JANETA
            // ONT search and other Reverb/AJAX workflows can cancel navigation.
            window.addEventListener('beforeunload', show);
            window.addEventListener('pageshow', hide);
            window.addEventListener('pagehide', hide);
        })();

        // Card ignition: flame starts exactly where the pointer enters/moves,
        // so entering at bottom-right makes the burn travel toward top-left.
        (() => {
            const root = document.documentElement;
            if (root.dataset.uiTheme !== 'naruto') return;
            if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

            const selector = '.jn-main .jn-card, .jn-main .jn-section, .jn-main .ci-card, .jn-main .ci-stat, .jn-main .ia-card, .jn-main .ia-metric, .jn-main .stat-card, .jn-main .dashboard-stat-card, .jn-main .metric-card, .jn-main [data-stat-card], .jn-main [class*="statistic-card"], .jn-main [class*="summary-card"]';
            let activeCard = null;
            const setOrigin = (card, event) => {
                const rect = card.getBoundingClientRect();
                const x = Math.max(0, Math.min(100, ((event.clientX - rect.left) / rect.width) * 100));
                const y = Math.max(0, Math.min(100, ((event.clientY - rect.top) / rect.height) * 100));
                card.style.setProperty('--jn-fire-x', x + '%');
                card.style.setProperty('--jn-fire-y', y + '%');
            };
            document.addEventListener('pointerover', event => {
                const card = event.target.closest(selector);
                if (!card || card.contains(event.relatedTarget)) return;
                if (activeCard && activeCard !== card) activeCard.classList.remove('jn-fire-active');
                activeCard = card;
                setOrigin(card, event);
                card.classList.remove('jn-fire-active');
                void card.offsetWidth;
                card.classList.add('jn-fire-active');
            }, { passive: true });
            document.addEventListener('pointermove', event => {
                const card = event.target.closest(selector);
                if (!card) return;
                if (activeCard !== card) {
                    if (activeCard) activeCard.classList.remove('jn-fire-active');
                    activeCard = card;
                    card.classList.remove('jn-fire-active');
                    void card.offsetWidth;
                    card.classList.add('jn-fire-active');
                }
                setOrigin(card, event);
            }, { passive: true });
            document.addEventListener('pointerout', event => {
                const card = event.target.closest(selector);
                if (!card || card.contains(event.relatedTarget)) return;
                card.classList.remove('jn-fire-active');
                if (activeCard === card) activeCard = null;
            }, { passive: true });
        })();

        // Desktop pointer aura: a small flame follows the pointer; clicks ignite a burst.
        (() => {
            const root = document.documentElement;
            const cursor = document.getElementById('jnFireCursor');
            if (root.dataset.uiTheme !== 'naruto' || !cursor) return;
            if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

            let x = -100, y = -100, frame = 0, lastSpark = 0;
            const move = (event) => {
                x = event.clientX;
                y = event.clientY;
                if (!cursor.classList.contains('is-visible')) cursor.classList.add('is-visible');
                if (!frame) frame = requestAnimationFrame(() => {
                    cursor.style.transform = `translate3d(${x - 17}px,${y - 17}px,0)`;
                    frame = 0;
                });

                const now = performance.now();
                if (now - lastSpark > 38) {
                    lastSpark = now;
                    spark(x + (Math.random() - .5) * 12, y + (Math.random() - .5) * 12, 14);
                }
            };
            const spark = (sx, sy, spread) => {
                const particle = document.createElement('i');
                particle.className = 'jn-fire-spark';
                particle.style.left = `${sx}px`;
                particle.style.top = `${sy}px`;
                particle.style.setProperty('--dx', `${(Math.random() - .5) * spread}px`);
                particle.style.setProperty('--dy', `${-6 - Math.random() * spread}px`);
                particle.style.setProperty('--life', `${380 + Math.random() * 240}ms`);
                document.body.appendChild(particle);
                particle.addEventListener('animationend', () => particle.remove(), { once: true });
            };
            const ignite = (event) => {
                cursor.classList.remove('is-ignited');
                void cursor.offsetWidth;
                cursor.classList.add('is-ignited');
                window.setTimeout(() => cursor.classList.remove('is-ignited'), 260);

                for (let i = 0; i < 11; i++) {
                    const angle = (Math.PI * 2 * i / 11) + Math.random() * .24;
                    const distance = 22 + Math.random() * 42;
                    const particle = document.createElement('i');
                    particle.className = 'jn-fire-burst';
                    particle.style.left = `${event.clientX - 4}px`;
                    particle.style.top = `${event.clientY - 4}px`;
                    particle.style.setProperty('--dx', `${Math.cos(angle) * distance}px`);
                    particle.style.setProperty('--dy', `${Math.sin(angle) * distance}px`);
                    document.body.appendChild(particle);
                    particle.addEventListener('animationend', () => particle.remove(), { once: true });
                }
            };
            document.addEventListener('pointermove', move, { passive: true });
            document.addEventListener('click', event => {
                if (event.target.closest('#jnShinobiLoader')) return;
                ignite(event);
            }, { passive: true });
            document.addEventListener('pointerleave', () => cursor.classList.remove('is-visible'));
            document.addEventListener('pointerenter', () => cursor.classList.add('is-visible'));
        })();
    </script>
@endif

</body>
</html>
