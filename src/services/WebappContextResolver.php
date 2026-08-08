<?php
/**
 * glulando.de - WebappContextResolver v1.0
 *
 * Zentrale Aufloesung der aktiven Community (webapp_id) fuer Admin-Endpoints.
 * Ersetzt die bisher in jedem Controller kopierte wid()-Logik.
 *
 * Prioritaet:
 *   1. ?webapp_id= (expliziter Override aus dem Frontend)
 *   2. users.active_webapp_id (Community-Switcher - die bewusste Auswahl)
 *   3. $GLOBALS['webapp_id'] (Subdomain-Default aus der TenantMiddleware)
 *   4. Erste aktive Webapp im Tenant des Users (letzter Fallback)
 *
 * Zugriff gilt, wenn der User Tenant-Owner ist ODER zum selben Tenant gehoert.
 * Frueher wurde nur t.owner_user_id geprueft - Admins, die nicht selbst Owner
 * des Tenants sind, fielen dadurch immer auf die erste Webapp zurueck und der
 * Community-Switcher hatte keine Wirkung.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class WebappContextResolver
{
    /**
     * @return int|null null = keine zugaengliche Webapp gefunden
     */
    public static function resolve(Database $db, ?object $user): ?int
    {
        if (!$user) return null;
        $uid = (int)($user->sub ?? 0);
        if ($uid <= 0) return null;
        $sa = ($user->role ?? '') === 'superadmin';

        $candidates = [];
        if (!empty($_GET['webapp_id'])) $candidates[] = (int)$_GET['webapp_id'];

        $row = $db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$uid]);
        if ($row && $row->active_webapp_id) $candidates[] = (int)$row->active_webapp_id;

        if (!empty($GLOBALS['webapp_id'])) $candidates[] = (int)$GLOBALS['webapp_id'];

        foreach ($candidates as $wid) {
            if ($wid <= 0) continue;
            if (self::canAccess($db, $wid, $uid, $sa)) return $wid;
        }

        $w = $db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' ORDER BY w.id ASC LIMIT 1",
            [$uid]
        );
        return $w ? (int)$w->id : null;
    }

    public static function canAccess(Database $db, int $wid, int $uid, bool $isSuperAdmin = false): bool
    {
        if ($wid <= 0 || $uid <= 0) return false;
        if ($isSuperAdmin) {
            $w = $db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
            return (bool)$w;
        }
        $w = $db->queryOne(
            "SELECT w.id FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ?
               AND (t.owner_user_id = ? OR w.tenant_id = (SELECT tenant_id FROM users WHERE id = ?))
               AND w.status = 'active'",
            [$wid, $uid, $uid]
        );
        return (bool)$w;
    }

    /** Alle Communities, auf die der User zugreifen darf (fuer Umschalter-UIs). */
    public static function accessible(Database $db, ?object $user): array
    {
        if (!$user) return [];
        $uid = (int)($user->sub ?? 0);
        if ($uid <= 0) return [];

        if (($user->role ?? '') === 'superadmin') {
            return $db->query(
                "SELECT w.id, w.name, w.emoji, w.subdomain, w.language, w.primary_color
                 FROM webapps w WHERE w.status = 'active' ORDER BY w.name ASC"
            ) ?: [];
        }
        return $db->query(
            "SELECT w.id, w.name, w.emoji, w.subdomain, w.language, w.primary_color
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE (t.owner_user_id = ? OR w.tenant_id = (SELECT tenant_id FROM users WHERE id = ?))
               AND w.status = 'active' AND t.status = 'active'
             GROUP BY w.id ORDER BY w.name ASC",
            [$uid, $uid]
        ) ?: [];
    }
}
