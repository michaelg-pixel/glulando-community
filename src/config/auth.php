<?php
/**
 * glulando.de — Auth Configuration
 * JWT + Security Settings
 * UPDATE 11.04.2026: access_ttl 900→3600 (60 Min) — PPTX/KI-Wizard braucht mehr Zeit
 * UPDATE 11.04.2026: Cross-Subdomain Cookie (.glulando.de) + Remember-Me (60d)
 */

return [
    'jwt' => [
        'secret'          => getenv('JWT_SECRET') ?: 'CHANGE_ME_IN_PRODUCTION',
        'access_ttl'      => 3600,        // 60 Minuten (war: 15 Min — zu kurz für Wizards)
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
        'ttl'          => 3600,
        'rate_limit'   => 3,
        'rate_window'  => 3600,
    ],
    'rate_limit' => [
        'login'    => ['max' => 5, 'window' => 300],
        'register' => ['max' => 3, 'window' => 3600],
        'api'      => ['max' => 60, 'window' => 60],
    ],
    'cookie' => [
        'name'     => 'gl_refresh',
        'httponly'  => true,
        'secure'   => true,
        'samesite' => 'Lax',
        'path'     => '/api/v1/auth',
        'domain'   => '.glulando.de',
    ],
    'csrf' => [
        'header' => 'X-CSRF-Token',
        'cookie' => 'gl_csrf',
    ],
];
