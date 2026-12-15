<?php

return [
    'enabled' => (bool) env('CACTI_ENABLED', false),
    'sync_enabled' => (bool) env('CACTI_SYNC_ENABLED', false),
    'sync_limit' => (int) env('CACTI_SYNC_LIMIT', 500),

    // Dedicated read-only account on the Cacti database.
    'database' => [
        'driver' => env('CACTI_DB_CONNECTION', 'mysql'),
        'host' => env('CACTI_DB_HOST', '127.0.0.1'),
        'port' => env('CACTI_DB_PORT', 3306),
        'database' => env('CACTI_DB_DATABASE', 'cacti'),
        'username' => env('CACTI_DB_USERNAME'),
        'password' => env('CACTI_DB_PASSWORD'),
        'charset' => 'utf8',
        'collation' => 'utf8_general_ci',
        'prefix' => '',
        'strict' => false,
        'engine' => null,
        'options' => extension_loaded('pdo_mysql') ? array_filter([
            PDO::ATTR_TIMEOUT => 5,
            PDO::ATTR_PERSISTENT => false,
        ]) : [],
    ],

    // Optional SSH read-only access for RRDTool. Keep credentials in .env only.
    'rrd' => [
        'host' => env('CACTI_SSH_HOST'),
        'port' => (int) env('CACTI_SSH_PORT', 22),
        'username' => env('CACTI_SSH_USERNAME'),
        'password' => env('CACTI_SSH_PASSWORD'),
        'private_key' => env('CACTI_SSH_PRIVATE_KEY'),
        'base_path' => env('CACTI_RRD_BASE_PATH', '/var/lib/cacti/rra'),
        'rrdtool' => env('CACTI_RRDTOOL_BIN', '/usr/bin/rrdtool'),
        'timeout' => (int) env('CACTI_SSH_TIMEOUT', 10),
    ],
];
