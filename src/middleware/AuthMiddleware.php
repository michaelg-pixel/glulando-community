<?php
/**
 * glulando.de — Auth Middleware v2.7
 * v2.7 05.07.2026: FIX Multipart-Uploads "Nicht autorisiert". Bei
 *       multipart/form-data-POSTs (z.B. KI-Wissensbasis PDF-Upload) strippt
 *       Nginx/FPM den Authorization-Header haeufig -> extractToken() fand kein
 *       Bearer -> 401. Jetzt zusaetzlicher Fallback: X-Auth-Token-Header
 *       (custom Header wird NICHT gestrippt) + getallheaders()-Fallback fuer
 *       den Authorization-Header selbst.
 * v2.6 16.06.2026: MEMBER-CONTEXT-SWITCH. applyContextSwitch() greift jetzt
 *       auch fuer Rolle 'member' (vorher nur admin/superadmin). Membership-gated,
 *       fail-safe.
 * v2.5 16.06.2026: FIX Member-Vorschau in eigener Zweit-Community auf
 *       community.glulando.de (Owner-Check auf Member-Pfaden).
 * v2.4 05.05.2026: + Same-Owner-Switch auf beliebigen Tenant-Subdomains.
 * v2.3 05.05.2026: community.glulando.de als Admin-App-Host auf Admin-API-Pfaden.
 * v2.2 04.05.2026: ContextSwitch nur auf Admin-App-Hosts.
 * v2.1: + Query-Token-Fallback (nur GET).
 * v2.0: Admin-Context-Switch — active_webapp_id ueberschreibt webapp_id.
 */

namespace Glulando\Middleware;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;

class AuthMiddleware
{
    private Auth $auth;

    public function __construct()
    {
        $this->auth = new Auth();
    }

    public function handle(array &$params): bool
    {
        $token = $this->extractToken();

        if (!$token) {
            Response::error('Nicht autorisiert', 401);
            return false;
        }

        $payload = $this->auth->validateAccessToken($token);

        if (!$payload) {
            Response::error('Token abgelaufen oder ungültig', 401);
            return false;
        }

        $GLOBALS['auth_user'] = $payload;
        $params['_user'] = $payload;

        $this->applyContextSwitch($payload);

        return true;
    }

    private function applyContextSwitch($payload): void
    {
        $role = $payload->role ?? (is_array($payload) ? ($payload['role'] ?? '') : '');
        $isStaff = in_array($role, ['admin', 'superadmin'], true);
        $isMember = ($role === 'member');
        if (!$isStaff && !$isMember) return;

        $userId = $payload->id ?? $payload->sub ?? (is_array($payload) ? ($payload['id'] ?? $payload['sub'] ?? 0) : 0);
        if (!$userId) return;

        try {
            $db = Database::getInstance();
            $user = $db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [(int)$userId]);
            if (!$user || empty($user->active_webapp_id)) return;

            $overrideId = (int)$user->active_webapp_id;

            $webapp = $db->queryOne("SELECT id, status FROM webapps WHERE id = ? AND status = 'active'", [$overrideId]);
            if (!$webapp) return;

            if ($role === 'superadmin') {
                // ok
            } elseif ($isStaff) {
                $access = $db->queryOne(
                    "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ? AND role = 'moderator'",
                    [(int)$userId, $overrideId]
                );
                if (!$access) return;
            } else { // Member
                $access = $db->queryOne(
                    "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?",
                    [(int)$userId, $overrideId]
                );
                if (!$access) return;
            }

            if (!$this->mayApplySwitch($db, $overrideId, (int)$userId, $isMember)) return;

            $GLOBALS['webapp_id'] = $overrideId;

        } catch (\Throwable $e) {
            error_log('ContextSwitch error: ' . $e->getMessage());
        }
    }

    private function mayApplySwitch(Database $db, int $overrideId, int $userId, bool $isMember = false): bool
    {
        $host = strtolower(trim($_SERVER['HTTP_HOST'] ?? ''));
        if (str_contains($host, ':')) $host = explode(':', $host)[0];

        if ($host === '' || $host === 'localhost' || $host === '127.0.0.1' || $host === 'glulando.de') {
            return true;
        }
        if (preg_match('/^(www|app|admin)\.glulando\.de$/', $host)) {
            return true;
        }

        if ($host === 'community.glulando.de') {
            if ($isMember) return true;
            if ($this->isAdminApiPath()) return true;
            return $this->ownsWebapp($db, $overrideId, $userId);
        }

        if ($isMember) return false;

        if (!$this->isAdminApiPath()) return false;

        $currentWid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($currentWid <= 0 || $currentWid === $overrideId) return true;

        $row = $db->queryOne(
            "SELECT t1.owner_user_id AS a, t2.owner_user_id AS b
             FROM webapps w1 JOIN tenants t1 ON t1.id = w1.tenant_id
             JOIN webapps w2 ON w2.id = ?
             JOIN tenants t2 ON t2.id = w2.tenant_id
             WHERE w1.id = ?",
            [$overrideId, $currentWid]
        );
        if (!$row) return false;
        $a = (int)($row->a ?? 0); $b = (int)($row->b ?? 0);
        return $a > 0 && $a === $b;
    }

    private function ownsWebapp(Database $db, int $overrideId, int $userId): bool
    {
        if ($overrideId <= 0 || $userId <= 0) return false;
        try {
            $owner = $db->queryOne(
                "SELECT t.owner_user_id AS owner
                 FROM webapps w JOIN tenants t ON t.id = w.tenant_id
                 WHERE w.id = ?",
                [$overrideId]
            );
            if ($owner && (int)($owner->owner ?? 0) === $userId) return true;

            $mod = $db->queryOne(
                "SELECT id FROM user_community_memberships
                 WHERE user_id = ? AND webapp_id = ? AND role = 'moderator'",
                [$userId, $overrideId]
            );
            return $mod !== null;
        } catch (\Throwable $e) {
            error_log('ownsWebapp check error: ' . $e->getMessage());
            return false;
        }
    }

    private function isAdminApiPath(): bool
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
        return str_starts_with($path, '/api/v1/admin/')
            || str_starts_with($path, '/api/admin/')
            || str_starts_with($path, '/api/v1/superadmin/')
            || str_starts_with($path, '/api/superadmin/');
    }

    private function extractToken(): ?string
    {
        // 1) Standard: Authorization-Header (kann bei Multipart von Nginx/FPM
        //    gestrippt werden -> siehe Fallbacks unten).
        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        // v2.7: getallheaders()-Fallback, falls der Header nicht in $_SERVER
        //       landet (haeufig bei FPM + multipart/form-data).
        if ($header === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strcasecmp($k, 'Authorization') === 0) { $header = (string)$v; break; }
            }
        }

        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return trim($m[1]);
        }

        // v2.7: Custom-Header-Fallback. Nginx/FPM strippen nur den Standard-
        //       Authorization-Header; ein eigener X-Auth-Token kommt durch.
        //       Frontend setzt ihn bei multipart/form-data-Uploads.
        $xToken = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
        if ($xToken === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strcasecmp($k, 'X-Auth-Token') === 0) { $xToken = (string)$v; break; }
            }
        }
        if ($xToken !== '') {
            return trim(preg_replace('/^Bearer\s+/i', '', $xToken));
        }

        // v2.1: Query-Token-Fallback nur fuer GET.
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && !empty($_GET['token'])) {
            return (string)$_GET['token'];
        }

        return null;
    }
}
