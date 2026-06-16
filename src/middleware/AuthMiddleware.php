<?php
/**
 * glulando.de — Auth Middleware v2.6
 * v2.6 16.06.2026: MEMBER-CONTEXT-SWITCH. applyContextSwitch() greift jetzt
 *       auch fuer Rolle 'member' (vorher nur admin/superadmin). Ein Member kann
 *       so communityweit Inhalte (Kurse, Feed, Spaces) seiner ZWEIT-Community
 *       sehen, wenn active_webapp_id darauf zeigt — ABER nur, wenn er dort
 *       Mitglied ist (user_community_memberships, beliebige Rolle) und der Host
 *       den Switch erlaubt (mayApplySwitch). Behebt: Member aus Community A auf
 *       community.glulando.de konnte Kurse aus Community B (eigene Mitgliedschaft)
 *       nicht oeffnen/freischalten (webapp_id blieb auf Subdomain-Default).
 *       Sicherheit: Member-Override ist strikt membership-gated, fail-safe.
 * v2.5 16.06.2026: FIX Member-Vorschau in eigener Zweit-Community auf
 *       community.glulando.de. Bisher griff der Admin-Context-Switch
 *       (active_webapp_id -> webapp_id) auf community.glulando.de NUR auf
 *       Admin-API-Pfaden. Member-Endpoints wie /api/v1/courses/{slug}/player
 *       liefen daher weiter unter webapp_id=1 -> Kurs einer anderen eigenen
 *       Community (z.B. #131) wurde nicht gefunden (404, kein Player, nicht im
 *       Space sichtbar). Jetzt: Auf community.glulando.de greift der Switch auch
 *       auf Member-Pfaden, ABER nur wenn der Ziel-Webapp dem eingeloggten User
 *       gehoert (Owner-Check) — kein Zugriff auf fremde Member-Inhalte.
 * v2.4 05.05.2026: + Same-Owner-Switch auf beliebigen Tenant-Subdomains.
 *       Ein Admin auf seiner eigenen Subdomain (z.B. meinecommunity.glulando.de)
 *       kann via /admin/switch-context in eine andere seiner Communities wechseln —
 *       der Switch greift jetzt auch hier auf /api/v1/admin/* + /api/v1/superadmin/*.
 *       Schutz: Owner-Match — wechselt nur, wenn beide Communities (Subdomain +
 *       active_webapp_id) demselben tenants.owner_user_id gehoeren. Fremde Tenants
 *       bleiben isoliert.
 * v2.3 05.05.2026: community.glulando.de wird auf Admin-API-Pfaden als
 *       Admin-App-Host anerkannt (Hybrid-Host fuer Insider-Community + Admin-Hub).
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
        // v2.6: Member zusaetzlich erlauben (membership-gated, siehe unten).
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

            // Berechtigung pruefen.
            // - SuperAdmin: alles
            // - Admin: braucht moderator-Membership
            // - Member (v2.6): braucht IRGENDEINE Membership (jede Rolle) in der
            //   Ziel-Community. Reine Mitgliedschaft genuegt fuer Lese-/Enroll-
            //   Zugriff auf Community-Inhalte.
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

            // Host-Gate: wo darf der Switch greifen?
            if (!$this->mayApplySwitch($db, $overrideId, (int)$userId, $isMember)) return;

            $GLOBALS['webapp_id'] = $overrideId;

        } catch (\Throwable $e) {
            error_log('ContextSwitch error: ' . $e->getMessage());
        }
    }

    /**
     * v2.4/v2.5/v2.6: Entscheidet ob Switch greifen darf.
     * - Reine Admin-App-Hosts (app/admin/www.glulando.de, glulando.de, localhost): immer
     * - community.glulando.de:
     *     * Staff: Admin-API-Pfade immer; Member-Pfade nur bei Owner-Check.
     *     * Member (v2.6): erlaubt (Berechtigung wurde bereits per Membership
     *       in applyContextSwitch geprueft).
     * - Andere Tenant-Subdomains: nur Admin-API-Pfade + Same-Owner-Check (Staff).
     *   Member: kein Switch (Subdomain hat Vorrang).
     */
    private function mayApplySwitch(Database $db, int $overrideId, int $userId, bool $isMember = false): bool
    {
        $host = strtolower(trim($_SERVER['HTTP_HOST'] ?? ''));
        if (str_contains($host, ':')) $host = explode(':', $host)[0];

        // (a) Reine Admin-App-Hosts
        if ($host === '' || $host === 'localhost' || $host === '127.0.0.1' || $host === 'glulando.de') {
            return true;
        }
        if (preg_match('/^(www|app|admin)\.glulando\.de$/', $host)) {
            return true;
        }

        // (b) community.glulando.de — Insider-Community + Admin-Hub-Hybrid.
        if ($host === 'community.glulando.de') {
            // v2.6: Member duerfen hier wechseln (Membership bereits geprueft).
            if ($isMember) return true;
            // Staff: Admin-Pfade immer, Member-Pfade nur bei Owner-Check.
            if ($this->isAdminApiPath()) return true;
            return $this->ownsWebapp($db, $overrideId, $userId);
        }

        // v2.6: Member auf fremder Tenant-Subdomain -> kein Switch (Subdomain
        // hat Vorrang; Member arbeiten dort im Subdomain-Kontext).
        if ($isMember) return false;

        // Ab hier: nur Admin-API-Pfade erlauben Switch (Staff)
        if (!$this->isAdminApiPath()) return false;

        // (c) v2.4: Andere Tenant-Subdomain — Same-Owner-Check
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

    /**
     * v2.5: Gehoert der Ziel-Webapp dem eingeloggten User?
     * SuperAdmin (tenant owner_user_id) ODER Admin mit moderator-Membership.
     * Fail-safe: bei Fehler false (kein Switch -> kein ungewollter Zugriff).
     */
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
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return $m[1];
        }

        // v2.1: Query-Token-Fallback nur fuer GET (HTML-Endpoints wie PDF-Export
        //       koennen keine Authorization-Header setzen ueber window.open)
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && !empty($_GET['token'])) {
            return (string)$_GET['token'];
        }

        return null;
    }
}
