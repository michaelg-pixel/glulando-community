<?php
/**
 * glulando.de — Role Middleware v2.0
 *
 * v2.0: Webapp-Scope-Check fuer role='admin'.
 *
 *   Vorher: role IN ('superadmin','admin') reichte global. Damit konnte
 *   jeder Community-Owner (users.role='admin') auf /api/v1/admin/* JEDER
 *   anderen Community zugreifen, sobald er auf der Subdomain war
 *   (horizontale Privilege-Escalation / IDOR auf Tenant-Ebene).
 *
 *   Jetzt:
 *   - 'superadmin' = Plattform-Owner, darf alles (unveraendert).
 *   - 'admin' = Community-Owner — muss zusaetzlich entweder
 *       (a) Tenant-Owner der Webapp sein (tenants.owner_user_id), ODER
 *       (b) Membership mit role IN ('admin','moderator') haben.
 *     Sonst 403.
 *
 *   Der Owner-Fallback ist absichtlich da: falls aus irgendeinem Grund
 *   die Membership fehlt (z.B. Race bei frischen Signups, manuelle
 *   DB-Edits), greift der owner_user_id-Check als robustes Sicherheitsnetz.
 *
 *   Wenn $GLOBALS['webapp_id'] nicht gesetzt ist (z.B. /superadmin/*
 *   Routes ohne Subdomain-Kontext), wird KEIN Scope-Check gemacht — dort
 *   gelten andere Middlewares.
 *
 * v1.0: Globale Rollen-Pruefung (allowed_roles match).
 */

namespace Glulando\Middleware;

use Glulando\Core\Database;
use Glulando\Core\Response;

class RoleMiddleware
{
    private array $allowedRoles;

    public function __construct(string ...$roles)
    {
        $this->allowedRoles = $roles;
    }

    public function handle(array &$params): bool
    {
        $user = $GLOBALS['auth_user'] ?? null;

        if (!$user || !in_array($user->role ?? '', $this->allowedRoles, true)) {
            Response::error('Zugriff verweigert', 403);
            return false;
        }

        // v2.0: Webapp-Scope-Check fuer 'admin' (nicht superadmin).
        if (($user->role ?? '') === 'admin') {
            if (!$this->hasWebappAccess($user)) {
                Response::error('Zugriff verweigert (nicht Admin dieser Community)', 403);
                return false;
            }
        }

        return true;
    }

    /**
     * Prueft ob der Admin-User Zugriff auf $GLOBALS['webapp_id'] hat.
     *
     * Erlaubt, wenn EINES dieser Kriterien zutrifft:
     *   (a) Es ist kein webapp_id-Kontext gesetzt (Plattform-Route)
     *   (b) Tenant-Owner der Webapp (tenants.owner_user_id)
     *   (c) Membership mit role IN ('admin','moderator')
     */
    private function hasWebappAccess(object $user): bool
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($webappId <= 0) {
            // Kein Webapp-Kontext = keine Tenant-Pruefung moeglich.
            // Routes ohne Subdomain-Kontext haben in der Regel andere
            // Middlewares (z.B. SuperAdmin-Routes). Hier nicht blocken.
            return true;
        }

        $userId = (int)($user->sub ?? $user->id ?? 0);
        if ($userId <= 0) return false;

        try {
            $db = Database::getInstance();

            // (b) Tenant-Owner-Check
            $owner = $db->queryOne(
                "SELECT 1 AS ok
                 FROM webapps w
                 JOIN tenants t ON t.id = w.tenant_id
                 WHERE w.id = ? AND t.owner_user_id = ?
                 LIMIT 1",
                [$webappId, $userId]
            );
            if ($owner) return true;

            // (c) Membership-Check
            $member = $db->queryOne(
                "SELECT 1 AS ok
                 FROM user_community_memberships
                 WHERE user_id = ? AND webapp_id = ? AND role IN ('admin','moderator')
                 LIMIT 1",
                [$userId, $webappId]
            );
            if ($member) return true;

            return false;
        } catch (\Throwable $e) {
            // Bei DB-Fehler: fail-closed, aber loggen.
            error_log('[RoleMiddleware::hasWebappAccess] ' . $e->getMessage());
            return false;
        }
    }

    // Factory methods fuer haeufige Rollen-Checks
    public static function admin(): self
    {
        return new self('superadmin', 'admin');
    }

    public static function superadmin(): self
    {
        return new self('superadmin');
    }

    public static function member(): self
    {
        return new self('superadmin', 'admin', 'member');
    }
}
