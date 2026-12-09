
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ?? 'Dashboard' }} · JANETA</title>

    <meta name="description" content="JANETA - JangkauNet NetOps Assistant">
    <meta name="robots" content="noindex, nofollow">

    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}?v=2">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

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
            width: 32px;
            height: 32px;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--jn-border);
            border-radius: 7px;
            background: transparent;
            color: #ddd;
            cursor: pointer;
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

        /* Theme-aware utility fallbacks for common legacy text and surface classes. */
        :root[data-theme="light"] .jn-main .text-white,
        :root[data-theme="light"] .jn-main .text-gray-100,
        :root[data-theme="light"] .jn-main .text-gray-200,
        :root[data-theme="light"] .jn-main .text-gray-300 { color: #1e293b !important; }
        :root[data-theme="light"] .jn-main .text-gray-400,
        :root[data-theme="light"] .jn-main .text-gray-500 { color: #64748b !important; }
        :root[data-theme="light"] .jn-main .border-gray-700,
        :root[data-theme="light"] .jn-main .border-gray-800 { border-color: #e2e8f0 !important; }
        :root[data-theme="light"] .jn-main .bg-gray-800,
        :root[data-theme="light"] .jn-main .bg-gray-900 { background-color: #fff !important; }

        @media (prefers-reduced-motion: reduce) {
            .jn-main a, .jn-main button, .jn-main [role="button"],
            .jn-main input, .jn-main select, .jn-main textarea,
            .jn-main table tbody tr { transition: none !important; }
            .jn-main button:active:not(:disabled),
            .jn-main [role="button"]:active { transform: none; }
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
                [
                    'label' => 'Peta ODP',
                    'icon' => 'map',
                    'route' => 'network.odps.index',
                    'match' => ['network.odps.*'],
                    'can' => $can('network.odps.view'),
                ],
            ],
        ],
        [
            'label' => 'Monitoring',
            'items' => [
                [
                    'label' => 'Incident',
                    'icon' => 'triangle-alert',
                    'route' => 'incidents.index',
                    'match' => ['incidents.*'],
                    'can' => $can('incident.view'),
                ],
            ],
        ],
        [
            'label' => 'Tools',
            'items' => [
                // Semua menu tools
                [
                    'label' => 'Port Monitor',
                    'icon' => 'activity',
                    'route' => 'tools.port-monitor',
                    'match' => ['tools.port-monitor'],
                    'can' => $can('tools.port-monitor'),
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

        <a href="{{ route('dashboard') }}" class="jn-sidebar-brand">
                <img style="width: 150px;" src="{{ asset('images/jangkau-logo-light.png') }}" alt="JANETA">
        </a>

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
                        class="jn-mobile-toggle"
                        id="jnSidebarToggle"
                        aria-label="Toggle sidebar">
                    <i data-lucide="menu"></i>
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
        const backdrop = document.getElementById('jnSidebarBackdrop');
        const themeToggle = document.getElementById('jnThemeToggle');
        const root = document.documentElement;

        const applyTheme = (theme, persist = false) => {
            root.dataset.theme = theme;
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

        const closeSidebar = () => {
            sidebar?.classList.remove('open');
            backdrop?.classList.remove('show');
        };

        toggle?.addEventListener('click', () => {
            sidebar?.classList.toggle('open');
            backdrop?.classList.toggle('show');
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
                        el('span', 'jn-sr-title', r.customer_name || r.description || r.serial_text || r.serial_number),
                        el('span',
                            'jn-sr-badge' + ((r.run_state || '').toLowerCase() === 'online' ? ' ok' : ''),
                            r.run_state || '-')
                    );

                    const sub = [
                        r.customer_id,
                        r.serial_text || r.serial_number,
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

</body>
</html>
