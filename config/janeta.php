<?php

return [
    'ont_remote_portal_url' => env('ONT_REMOTE_PORTAL_URL', 'https://{ip}'),

    'error_reporting' => ['enabled' => (bool) env('JANETA_ERROR_REPORTING', true)],
    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'api_url' => env('TELEGRAM_API_URL', 'https://api.telegram.org'),
        'polling_timeout' => (int) env('TELEGRAM_POLLING_TIMEOUT', 30),
    ],
    'monitor_ports' => [
        'DUTA' => [
            'frame' => 0,
            'slots' => [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15],
            'ports' => range(0, 15),
        ],

        // 'BATAVIA' => [
        //     'frame' => 0,
        //     'slots' => [1, 2, 3],
        //     'ports' => range(0, 7),
        // ],
    ],
    'alarm_interval' => (int) env('JANETA_ALARM_INTERVAL', 60),
    'alarm_threshold' => (int) env('JANETA_ALARM_LOS_THRESHOLD', 8),
    'alarm_chat_id' => env('JANETA_ALARM_CHAT_ID'),

    'ssh_timeout' => (int) env('OLT_SSH_TIMEOUT', 10),
    // Timeout untuk setiap command CLI setelah SSH login.
    // Sebelumnya key ini belum didefinisikan sehingga OltService selalu
    // memakai fallback 30 detik, walaupun OLT_SSH_TIMEOUT sudah diatur.
    'ssh_command_timeout' => (int) env('OLT_SSH_COMMAND_TIMEOUT', 15),
    'ssh_max_sessions' => (int) env('OLT_SSH_SESSION', 3),
    'ssh_session_wait' => (int) env('OLT_SSH_SESSION_WAIT', 60),
    'ssh_session_lock_ttl' => (int) env('OLT_SSH_SESSION_TTL', 120),

    'snmp_timeout' => (int) env('OLT_SNMP_TIMEOUT', 3000000),
    'snmp_retries' => (int) env('OLT_SNMP_RETRIES', 2),
    'debug_enabled' => (bool) env('OLT_DEBUG_ENABLED', false),
    'debug_log_channel' => env('OLT_DEBUG_LOG_CHANNEL', 'olt'),
];
