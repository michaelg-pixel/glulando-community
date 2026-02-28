<?php
/**
 * glulando.de — Auth Configuration
 * JWT + Security Settings
 * UPDATE 28.02.2026: Remember-Me (60d) + Password Reset TTL
 */

return [
    'jwt' => [
        'secret'          => getenv('JWT_SECRET') ?: 'CHANGE_ME_IN_PRODUCTION',
        'access_ttl'      => 900,         // 15 Minuten
        'refresh_ttl'     => 604800,      // 7 Tage (Standard)
        'remember_me_ttl' => 5184000,     // 60 Tage (wenn "Angemeldet bleiben" aktiv)
        'algorithm'       => 'HS256',
        'issuer'          => 'glulando.de',
    ],
    'password' => [
        'algorithm'   => PASSWORD_ARGON2ID,
        'memory_cost' => 65536,
        'time_cost'   => 4,
        'threads'     => 3,
    ],
    'password_reset' => [
        'ttl'          => 3600,    // Token 1 Stunde gültig
        'rate_limit'   => 3,       // Max 3 Anfragen pro Stunde
        'rate_window'  => 3600,    // Zeitfenster in Sekunden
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
