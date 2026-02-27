<?php
/**
 * glulando.de — Auth Configuration
 * JWT + Security Settings
 */

return [
    'jwt' => [
        'secret'          => getenv('JWT_SECRET') ?: 'CHANGE_ME_IN_PRODUCTION',
        'access_ttl'      => 900,       // 15 Minuten
        'refresh_ttl'     => 604800,    // 7 Tage
        'algorithm'       => 'HS256',
        'issuer'          => 'glulando.de',
    ],
    'password' => [
        'algorithm'   => PASSWORD_ARGON2ID,
        'memory_cost' => 65536,
        'time_cost'   => 4,
        'threads'     => 3,
    ],
    'rate_limit' => [
        'login'    => ['max' => 5, 'window' => 300],   // 5 pro 5min
        'register' => ['max' => 3, 'window' => 3600],  // 3 pro Stunde
        'api'      => ['max' => 60, 'window' => 60],   // 60 pro Minute
    ],
    'cookie' => [
        'name'     => 'gl_refresh',
        'httponly'  => true,
        'secure'   => true,
        'samesite' => 'Lax',
        'path'     => '/api/v1/auth',
    ],
    'csrf' => [
        'header' => 'X-CSRF-Token',
        'cookie' => 'gl_csrf',
    ],
];
