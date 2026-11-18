<?php
declare(strict_types=1);

/**
 * InertiaCakephp Plugin Configuration
 *
 * Host applications copy settings into `config/inertia_cakephp.php` and load via
 * `Configure::load('inertia_cakephp')`. Keys are read as `Configure::read('InertiaCakephp.*')`.
 */
return [
    'InertiaCakephp' => [
        'ssr' => [
            'enabled' => (bool)env('INERTIA_SSR_ENABLED', true),
            'url' => env('INERTIA_SSR_URL', 'http://127.0.0.1:13714'),
            'bundle' => env('INERTIA_SSR_BUNDLE', ROOT . DS . 'bootstrap' . DS . 'ssr' . DS . 'ssr.js'),
            'throw_on_error' => (bool)env('INERTIA_SSR_THROW_ON_ERROR', false),
            'ensure_bundle_exists' => (bool)env('INERTIA_SSR_ENSURE_BUNDLE_EXISTS', true),
        ],
        'pages' => [
            'ensure_pages_exist' => false,
            'paths' => [],
            'extensions' => [
                'js',
                'jsx',
                'svelte',
                'ts',
                'tsx',
                'vue',
            ],
        ],
        'testing' => [
            'ensure_pages_exist' => true,
        ],
        'expose_shared_prop_keys' => true,
        'store_previous_url' => false,
        'devtools' => [
            'enabled' => env('INERTIA_DEVTOOLS_ENABLED'),
            'except' => ['speculum*', 'monitor*', '_inertia/devtools*', 'debug-bar*', 'debug-kit*'],
            'storage' => [
                'path' => null,
                'ttl' => (int)env('INERTIA_DEVTOOLS_TTL_HOURS', 24),
                'prune_interval' => (int)env('INERTIA_DEVTOOLS_PRUNE_INTERVAL_SECONDS', 300),
                'limit' => (int)env('INERTIA_DEVTOOLS_LIMIT', 100),
            ],
            'middleware' => ['web'],
            'gate' => env('INERTIA_DEVTOOLS_GATE'),
            'redact' => [
                'keys' => [
                    'password',
                    'password_confirmation',
                    'current_password',
                    'token',
                    '_token',
                    'access_token',
                    'refresh_token',
                    'secret',
                    'client_secret',
                    'api_key',
                ],
                'headers' => [
                    'cookie',
                    'set-cookie',
                    'authorization',
                    'proxy-authorization',
                    'x-xsrf-token',
                    'x-csrf-token',
                ],
            ],
        ],
        'history' => [
            'encrypt' => (bool)env('INERTIA_ENCRYPT_HISTORY', false),
        ],
        'preserve_big_integers' => (bool)env('INERTIA_PRESERVE_BIG_INTEGERS', false),
    ],
];
