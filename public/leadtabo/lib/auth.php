<?php
/**
 * Leadtabo — Auth (Session-basiert)
 * Path: public/leadtabo/lib/auth.php
 *
 * Schlanke Owner-Auth gegen leadtabo_tenants. Bewusst KEIN JWT/Glulando-
 * Auth (das hängt an users/tenants). Eigener Session-Name verhindert
 * Kollision mit Glulando-Sessions auf derselben Domain.
 *
 * Nutzung:
 *     require __DIR__ . '/lib/auth.php';
 *     Leadtabo\Auth::start();
 *     $tenant = Leadtabo\Auth::attempt($email, $password); // ?object
 *     Leadtabo\Auth::login($tenantId);
 *     $t = Leadtabo\Auth::tenant();   // ?object oder null
 *     Leadtabo\Auth::requireLogin();  // redirect wenn nicht eingeloggt
 *     Leadtabo\Auth::logout();
 *
 * Version: 1.0
 */

namespace Leadtabo;

require_once __DIR__ . '/db.php';

if (!class_exists('Leadtabo\\Auth')) {

final class Auth
{
    private const SESSION_NAME = 'LEADTABO_SESS';
    private const KEY_TENANT   = 'lt_tenant_id';

    /** Session sicher starten (idempotent, eigener Name/Cookie). */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
               || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name(self::SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/leadtabo',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    /**
     * Prüft Credentials gegen leadtabo_tenants.
     * @return object|null  Tenant-Row bei Erfolg, sonst null.
     */
    public static function attempt(string $email, string $password): ?object
    {
        $email = strtolower(trim($email));
        if ($email === '' || $password === '') {
            return null;
        }
        $tenant = Db::queryOne(
            'SELECT id, owner_email, owner_password_hash, status, slug
             FROM leadtabo_tenants WHERE owner_email = ? LIMIT 1',
            [$email]
        );
        if (!$tenant || empty($tenant->owner_password_hash)) {
            return null;
        }
        if (!password_verify($password, $tenant->owner_password_hash)) {
            Db::audit('auth.login_failed', ['email' => $email], (int)$tenant->id, null, 'warn');
            return null;
        }
        if ($tenant->status === 'cancelled') {
            return null;
        }
        // Rehash falls Algo-Parameter veraltet
        if (password_needs_rehash($tenant->owner_password_hash, PASSWORD_DEFAULT)) {
            try {
                $new = password_hash($password, PASSWORD_DEFAULT);
                Db::execute('UPDATE leadtabo_tenants SET owner_password_hash = ? WHERE id = ?',
                    [$new, (int)$tenant->id]);
            } catch (\Throwable $e) {
                error_log('[Leadtabo Auth] rehash: ' . $e->getMessage());
            }
        }
        return $tenant;
    }

    /** Eingeloggten Zustand setzen (Session-Fixation-Schutz). */
    public static function login(int $tenantId): void
    {
        self::start();
        session_regenerate_id(true);
        $_SESSION[self::KEY_TENANT] = $tenantId;
        Db::audit('auth.login_ok', [], $tenantId);
    }

    /** Aktuell eingeloggte Tenant-ID oder null. */
    public static function tenantId(): ?int
    {
        self::start();
        $id = $_SESSION[self::KEY_TENANT] ?? null;
        return $id ? (int)$id : null;
    }

    /** Vollständige Tenant-Row des eingeloggten Owners oder null. */
    public static function tenant(): ?object
    {
        $id = self::tenantId();
        if (!$id) {
            return null;
        }
        return Db::queryOne(
            'SELECT id, slug, company_name, niche, website_url, owner_email,
                    owner_name, plan, status, brand_primary, brand_secondary,
                    brand_logo_url
             FROM leadtabo_tenants WHERE id = ? LIMIT 1',
            [$id]
        );
    }

    /** Redirect zur Login-Seite, wenn nicht eingeloggt. */
    public static function requireLogin(): object
    {
        $tenant = self::tenant();
        if (!$tenant) {
            header('Location: /leadtabo/login.php', true, 302);
            exit;
        }
        return $tenant;
    }

    /** Abmelden + Session vollständig zerstören. */
    public static function logout(): void
    {
        self::start();
        $tid = self::tenantId();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(self::SESSION_NAME, '', time() - 42000,
                $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
        }
        session_destroy();
        if ($tid) {
            Db::audit('auth.logout', [], $tid);
        }
    }
}

} // class_exists guard
