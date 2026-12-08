<?php

use App\Scraper\Huawei\HuaweiMa5800Scraper;

return [
    'driver' => env('SCRAPER_DRIVER', 'huawei'),

    // Default: simpan snapshot ke koneksi billing. Override per-request dengan save=0|1.
    'save_by_default' => (bool) env('SCRAPER_SAVE_DEFAULT', true),
    'history_retention_days' => (int) env('SCRAPER_HISTORY_RETENTION_DAYS', 30),
    'schedule' => [
        'enabled' => (bool) env('SCRAPER_SCHEDULE_ENABLED', true),
    ],

    // Batas waktu satu REQUEST HTTP (detik). Di CLI/artisan tidak ada batas (lihat ScrapeManager).
    'max_execution_seconds' => (int) env('SCRAPER_MAX_EXECUTION', 1800),

    // Satu scraping per OLT; scraper juga mengambil slot SSH yang dipakai OltService.
    'lock' => [
        'wait_seconds' => (int) env('SCRAPER_LOCK_WAIT', 20),
        // Harus LEBIH BESAR dari durasi run terpanjang (run pertama dengan detail ~70+ menit).
        'ttl_seconds' => (int) env('SCRAPER_LOCK_TTL', 7200),
    ],

    'cli' => [
        'connect_timeout' => (int) env('SCRAPER_CONNECT_TIMEOUT', 10),
        'command_timeout' => (int) env('SCRAPER_COMMAND_TIMEOUT', 30),
        // Guard READ-ONLY: hanya perintah yang cocok regex ini yang boleh dikirim ke OLT.
        'allowed_commands' => '/^(display\s|interface\s+gpon\s|quit$|enable$|config$|scroll(\s|$))/i',
    ],

    'drivers' => [
        'huawei' => HuaweiMa5800Scraper::class,
    ],

    'huawei' => [
        'collect_wan' => (bool) env('SCRAPER_COLLECT_WAN', true),

        // Error pada init command diabaikan (mis. sudah di mode config).
        'init_commands' => ['enable', 'config', 'scroll 512'],

        // Template perintah. Sesuaikan jika firmware MA5800 Anda berbeda.
        'commands' => [
            'ont_by_sn' => 'display ont info by-sn {sn}',
            'ont_detail' => 'display ont info {f} {s} {p} {ont}',
            'ont_port_all' => 'display ont info {f} {s} {p} all',
            'ont_version_all' => 'display ont version {f} {s} {p} all',   // model ONT, hanya ONT online
            'enter_gpon' => 'interface gpon {f}/{s}',     // dipakai untuk optical-info
            'optical_one' => 'display ont optical-info {p} {ont}',
            'optical_all' => 'display ont optical-info {p} all',
            'wan_info' => 'display ont wan-info {p} {ont}',
            'boards' => 'display board {f}',
            'version' => 'display version',
        ],

        // Auto-discovery port GPON untuk bulk scraping (jika `ports` tidak diberikan)
        'frames' => [0],
        'gpon_board_regex' => '/(GP[A-Z]{2}|XG[A-Z]{2}|XS[A-Z]{2})$/i',
        'ports_per_board' => 16,

        // table = hanya `optical-info {p} all`; per_ont = satu-satu; auto = table lalu fallback per_ont
        'optical_mode' => 'auto',
        // Urutan kolom tabel `optical-info {p} all` (sesuaikan dengan output OLT Anda)
        'optical_table_columns' => [
            'ont_rx_power_dbm', 'ont_tx_power_dbm', 'olt_rx_power_dbm',
            'temperature_c', 'voltage_v', 'bias_ma',
        ],
    ],
];
