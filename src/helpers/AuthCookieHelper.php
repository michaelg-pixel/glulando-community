<?php
/**
 * glulando.de — Auth Cookie Domain Patch
 * Overrides setRefreshCookie to include .glulando.de domain
 * Loaded via composer autoload after AuthController
 */

namespace Glulando\Helpers;

class AuthCookieHelper
{
    /**
     * Set refresh cookie with cross-subdomain support
     */
    public static function setRefreshCookie(string $token, ?int $ttl = null): void
    {
        $config = require __DIR__ . '/../config/auth.php';
        $cookieTtl = $ttl ?? $config['jwt']['refresh_ttl'];
        $opts = [
            'expires'  => time() + $cookieTtl,
            'path'     => $config['cookie']['path'],
            'httponly'  => $config['cookie']['httponly'],
            'secure'   => $config['cookie']['secure'],
            'samesite' => $config['cookie']['samesite'],
        ];
        if (!empty($config['cookie']['domain'])) {
            $opts['domain'] = $config['cookie']['domain'];
        }
        setcookie('gl_refresh', $token, $opts);
    }

    /**
     * Clear refresh cookie across all subdomains
     */
    public static function clearRefreshCookie(): void
    {
        $config = require __DIR__ . '/../config/auth.php';
        $opts = [
            'expires'  => time() - 3600,
            'path'     => $config['cookie']['path'],
            'httponly'  => true,
            'secure'   => true,
            'samesite' => 'Lax',
        ];
        if (!empty($config['cookie']['domain'])) {
            $opts['domain'] = $config['cookie']['domain'];
        }
        setcookie('gl_refresh', '', $opts);
        // Also clear old cookie without domain (cleanup)
        setcookie('gl_refresh', '', [
            'expires' => time() - 3600,
            'path'    => '/api/v1/auth',
            'httponly' => true,
            'secure'  => true,
            'samesite' => 'Lax',
        ]);
    }
}
