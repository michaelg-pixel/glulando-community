<?php
/**
 * glulando.de — MemberAreaSession v1.0 (10.08.2026)
 *
 * Gemeinsame Sitzungs-/Consent-Logik des tenant-losen Mitgliederbereichs
 * (/mitglied). Ausgelagert aus PlatformMemberAreaController (v1.15, ~900
 * Zeilen) — die Datei war ueber die 300-Zeilen-Grenze gewachsen und hielt
 * Login, Passwort-Reset, Consent, To-Dos und Kurse in einer Klasse.
 *
 * NEU in v1.0 (Bugfix): currentUser() akzeptiert jetzt auch einen JWT aus
 * ?token=. CourseThankYouController v2.9 baut fuer Mitglieder-Kurse die URL
 *   https://glulando.de/mitglied/kurs/{slug}/lernen?token={JWT}
 * und sein Kommentar sagt "wird vom Mitglied-Cookie-Login aufgenommen" —
 * implementiert war das nie: currentUser() las ausschliesslich Cookies, der
 * Kaeufer landete ueber die DS24-Danke-Seite also auf der Login-Seite.
 * Jetzt wird ein gueltiger Access-Token aus der Query in die gl_member-
 * Cookies uebernommen (inkl. frischem Refresh-Token) — identisch zu dem,
 * was die Community-SPA mit ?token= macht.
 */

namespace Glulando\Helpers;

use Glulando\Core\Auth;
use Glulando\Core\Database;

class MemberAreaSession
{
    public const COOKIE           = 'gl_member';
    public const RCOOKIE          = 'gl_member_refresh';
    public const NEXT_COOKIE      = 'gl_member_next';
    public const REFRESH_TTL      = 604800; // 7 Tage
    public const MASTER_WEBAPP_ID = 1;
    public const AUDIENCE         = 'mitglied';

    /**
     * Pflicht-Einwilligungen — IDENTISCH zu MemberDigistoreController::
     * logJoinConsents(), damit ein Community-Kaeufer das Gate nie doppelt sieht.
     */
    public const CONSENTS = [
        ['tos', '3.0'],
        ['datenschutz', '3.0'],
        ['ai_disclosure', '1.0'],
    ];

    private static ?Auth $auth = null;

    public static function auth(): Auth
    {
        if (self::$auth === null) self::$auth = new Auth();
        return self::$auth;
    }

    private static function db(): Database
    {
        return Database::getInstance();
    }

    // ──────────────────────────────────────────────────────────────
    // Sitzung
    // ──────────────────────────────────────────────────────────────

    public static function currentUser(): ?object
    {
        // 1. JWT aus ?token= (DS24-Danke-Seite / Auto-Login-Links)
        $q = trim((string)($_GET['token'] ?? ''));
        if ($q !== '' && substr_count($q, '.') === 2) {
            $payload = self::auth()->validateAccessToken($q);
            if ($payload && !empty($payload->sub)) {
                self::setAccessCookie($q);
                try {
                    $r = self::auth()->createRefreshTokenWithTtl((int)$payload->sub, self::REFRESH_TTL);
                    self::setRefreshCookie($r);
                } catch (\Throwable $e) {
                    error_log('[MemberSession] refresh via query token: ' . $e->getMessage());
                }
                return $payload;
            }
        }

        // 2. Access-Cookie
        $token = $_COOKIE[self::COOKIE] ?? '';
        if ($token !== '') {
            $payload = self::auth()->validateAccessToken($token);
            if ($payload && !empty($payload->sub)) return $payload;
        }

        // 3. Refresh-Cookie
        return self::tryRefresh();
    }

    private static function tryRefresh(): ?object
    {
        $rt = $_COOKIE[self::RCOOKIE] ?? '';
        if ($rt === '') return null;

        $rec = self::auth()->validateRefreshToken($rt);
        if (!$rec) { self::clearRefreshCookie(); return null; }

        $user = self::auth()->getUserById((int)$rec->user_id);
        if (!$user) { self::auth()->revokeRefreshToken($rt); self::clearRefreshCookie(); return null; }

        if ((int)$user->tenant_id !== self::masterTenantId()) {
            self::auth()->revokeRefreshToken($rt); self::clearRefreshCookie(); return null;
        }

        self::auth()->revokeRefreshToken($rt);
        self::setRefreshCookie(self::auth()->createRefreshTokenWithTtl((int)$user->id, self::REFRESH_TTL));

        $access = self::auth()->createAccessToken($user);
        self::setAccessCookie($access);

        return self::auth()->validateAccessToken($access);
    }

    /** Vollstaendiger Login (Passwort-Login + Magic Link). */
    public static function login(object $user): void
    {
        self::setAccessCookie(self::auth()->createAccessToken($user));
        self::setRefreshCookie(self::auth()->createRefreshTokenWithTtl((int)$user->id, self::REFRESH_TTL));
        self::logLogin($user);
    }

    public static function logout(): void
    {
        $rt = $_COOKIE[self::RCOOKIE] ?? '';
        if ($rt !== '') { try { self::auth()->revokeRefreshToken($rt); } catch (\Throwable $e) {} }
        self::clearAccessCookie();
        self::clearRefreshCookie();
    }

    public static function masterTenantId(): int
    {
        $row = self::db()->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [self::MASTER_WEBAPP_ID]);
        return (int)($row->tenant_id ?? 1);
    }

    public static function logLogin(object $user): void
    {
        try {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP']
                ?? $_SERVER['HTTP_X_FORWARDED_FOR']
                ?? $_SERVER['REMOTE_ADDR']
                ?? null;
            if ($ip !== null) { $ip = substr(trim(explode(',', $ip)[0]), 0, 45); }
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null;
            self::db()->execute(
                "INSERT INTO member_login_log (user_id, email, ip_address, user_agent) VALUES (?, ?, ?, ?)",
                [(int)$user->id, (string)$user->email, $ip, $ua]
            );
        } catch (\Throwable $e) {
            // Protokoll ist Beiwerk — darf den Login nie blockieren.
        }
    }

    // ──────────────────────────────────────────────────────────────
    // Consent
    // ──────────────────────────────────────────────────────────────

    /**
     * Fehlertolerant: bei DB-Problem true, um den Kaeufer nicht auszusperren.
     * Schneller Cache: users.tos_accepted_at != NULL.
     */
    public static function hasConsent(int $uid): bool
    {
        if ($uid <= 0) return true;
        try {
            $u = self::db()->queryOne("SELECT tos_accepted_at FROM users WHERE id = ? LIMIT 1", [$uid]);
            if ($u && $u->tos_accepted_at !== null) return true;

            foreach (self::CONSENTS as [$type, $version]) {
                $row = self::db()->queryOne(
                    "SELECT id FROM consent_log
                     WHERE user_id = ? AND consent_type = ? AND version = ? AND action = 'accepted' LIMIT 1",
                    [$uid, $type, $version]
                );
                if (!$row) return false;
            }
            return true;
        } catch (\Throwable $e) {
            error_log('[MemberSession] hasConsent: ' . $e->getMessage());
            return true;
        }
    }

    /**
     * Merkt das urspruenglich angeforderte Ziel, bevor auf /mitglied/consent
     * umgeleitet wird — damit der Kaeufer nach dem Zustimmen im GEKAUFTEN Kurs
     * landet statt pauschal in der Kursliste. Kurzlebig (30 Min), nur Pfade
     * innerhalb von /mitglied/ (kein Open Redirect).
     */
    public static function rememberNext(string $path): void
    {
        $path = trim(explode('?', $path)[0]);
        if ($path === '' || !str_starts_with($path, '/mitglied/')) return;
        if ($path === '/mitglied/consent') return;
        setcookie(self::NEXT_COOKIE, $path, [
            'expires'  => time() + 1800,
            'path'     => '/',
            'domain'   => '.glulando.de',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /** Liest das gemerkte Ziel und loescht es. Leerer String = keins. */
    public static function takeNext(): string
    {
        $next = (string)($_COOKIE[self::NEXT_COOKIE] ?? '');
        if ($next !== '') {
            setcookie(self::NEXT_COOKIE, '', [
                'expires' => time() - 3600, 'path' => '/', 'domain' => '.glulando.de',
                'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        if ($next === '' || !str_starts_with($next, '/mitglied/')) return '';
        if (!preg_match('#^/mitglied/[A-Za-z0-9/_\-]{0,220}$#', $next)) return '';
        return $next;
    }

    // ──────────────────────────────────────────────────────────────
    // Cookies / Ausgabe
    // ──────────────────────────────────────────────────────────────

    public static function setAccessCookie(string $jwt): void  { self::cookie(self::COOKIE, $jwt, 3600); }
    public static function setRefreshCookie(string $t): void   { self::cookie(self::RCOOKIE, $t, self::REFRESH_TTL); }
    public static function clearAccessCookie(): void           { self::cookie(self::COOKIE, '', -3600); }
    public static function clearRefreshCookie(): void          { self::cookie(self::RCOOKIE, '', -3600); }

    private static function cookie(string $name, string $value, int $ttl): void
    {
        setcookie($name, $value, [
            'expires'  => time() + $ttl,
            'path'     => '/',
            'domain'   => '.glulando.de',
            'secure'   => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function view(string $name, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        header('X-Robots-Tag: noindex, nofollow');
        require __DIR__ . '/../../public/views/' . $name . '.php';
    }

    public static function redirect(string $to): void
    {
        header('Location: https://glulando.de' . $to, true, 302);
        exit;
    }
}
