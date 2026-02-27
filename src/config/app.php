<?php
/**
 * glulando.de — App Configuration
 */

return [
    'name'        => 'glulando',
    'url'         => getenv('APP_URL') ?: 'https://glulando.de',
    'env'         => getenv('APP_ENV') ?: 'production',
    'debug'       => getenv('APP_DEBUG') === 'true',
    'timezone'    => 'Europe/Berlin',

    // Design System
    'design' => [
        'primary_blue'  => '#1E40AF',
        'light_blue'    => '#DBEAFE',
        'dark_blue'     => '#1E3A8A',
        'font'          => 'Inter',
        'border_radius' => [
            'card'   => '8px',
            'button' => '6px',
            'input'  => '4px',
        ],
    ],

    // Multi-Tenancy
    'tenancy' => [
        'base_domain'     => 'glulando.de',
        'max_domains'     => 2,
        'allowed_plans'   => ['starter', 'professional', 'enterprise'],
    ],

    // Redis
    'redis' => [
        'host'     => getenv('REDIS_HOST') ?: '127.0.0.1',
        'port'     => getenv('REDIS_PORT') ?: 6379,
        'password' => getenv('REDIS_PASS') ?: null,
        'prefix'   => 'gl:',
    ],
];
