<?php

use Dedoc\Scramble\Http\Middleware\RestrictedDocsAccess;

return [
    /*
     * Dokumentasikan hanya dua kelompok endpoint publik:
     * - AutoProvision: /api/v1/provisioning/*
     * - OLT: /api/v1/olts/* (termasuk GET, POST, dan operasi terkait OLT)
     * Prefix lain di bawah api/v1 tidak ditampilkan di dokumentasi.
     */
    'api_path' => [
        'include' => [
            'api/v1/provisioning',
            'api/v1/olts',
        ],
    ],

    'api_domain' => null,
    'export_path' => 'api.json',

    'cache' => [
        'key' => 'scramble.openapi',
        'store' => 'file',
    ],

    'openapi_version' => \Dedoc\Scramble\OpenApiVersion::V3_1,

    'info' => [
        'version' => env('API_VERSION', '1.0.0'),
        'description' => 'Dokumentasi REST API JANETA - JangkauNet NetOps Assistant.',
    ],

    'ui' => [
        'title' => 'JANETA API Documentation',
    ],

    'dev_tools' => [
        'enabled' => env('SCRAMBLE_DEV_TOOLS', env('APP_DEBUG', false)),
    ],

    'renderer' => 'elements',

    'renderers' => [
        'elements' => [
            'view' => 'scramble::docs',
            'theme' => 'dark',
            'hideTryIt' => false,
            'hideSchemas' => false,
            'logo' => '',
            'tryItCredentialsPolicy' => 'include',
            'layout' => 'responsive',
            'router' => 'hash',
        ],

        'scalar' => [
            'view' => 'scramble::scalar',
            'theme' => 'default',
            'darkMode' => true,
            'credentials' => 'include',
        ],
    ],

    'servers' => null,

    'enum_cases_description_strategy' => 'description',
    'enum_cases_names_strategy' => false,
    'enum_cases_auto_description_strategy' => false,
    'flatten_deep_query_parameters' => true,

    'middleware' => [
        'web',
        RestrictedDocsAccess::class,
    ],

    'extensions' => [],

    /*
     * Dokumentasikan autentikasi API Client menggunakan header X-API-Key.
     */
    'security_strategy' => [
        \Dedoc\Scramble\SecurityDocumentation\MiddlewareAuthSecurityStrategy::class,
        [
            'middleware' => ['api.client'],
            'scheme' => \Dedoc\Scramble\Support\Generator\SecurityScheme::apiKey(
                'header',
                'X-API-Key'
            ),
        ],
    ],
];
