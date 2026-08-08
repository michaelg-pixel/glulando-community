<?php
/**
 * glulando.de — Admin Member Extensions v5
 *
 * v5 08.08.2026: FIX Doppelte Mitglieder in der Liste.
 *      Der Join lautete bisher:
 *         LEFT JOIN webapps w ON w.tenant_id = u.tenant_id AND w.status='active'
 *      Hat ein Tenant MEHRERE aktive Webapps (Multi-Community / Slot-Add-on),
 *      liefert dieser Join eine Zeile PRO Webapp -> jedes Mitglied stand
 *      so oft in der Liste, wie der Tenant Communities hat. Live-Beispiel:
 *      tenant_id=1 hat 2 aktive Webapps (community + leicht-ab-40), also
 *      erschienen alle 4 Mitglieder dieses Tenants doppelt (15 echte
 *      Mitglieder -> 19 Tabellenzeilen). Die COUNT-Query hatte denselben
 *      Join und meldete deshalb ebenfalls zu viele.
 *
 *      Jetzt wird GENAU EINE Webapp je Nutzer aufgeloest, und zwar seine
 *      eigene: active_webapp_id -> signup_webapp_id -> aelteste aktive
 *      Webapp des Tenants als Fallback fuer Altbestand ohne diese Felder.
 *      Nebeneffekt (gewollt): die Spalte "Community" zeigt jetzt die
 *      Community, in der das Mitglied wirklich ist, statt einer beliebigen
 *      des Tenants. Damit filtert auch ?subdomain= korrekt.
 *
 *      Der Join-Ausdruck steht bewusst in einer Konstanten und wird in
 *      Liste UND Count identisch verwendet, damit beide nie wieder
 *      auseinanderlaufen koennen.
 *
 * v4 20.05.2026: + paid_access_until im SELECT (Sub-Cancel-Anzeige in der Liste)
 * v3: AVV entfernt, registration_ip hinzugefuegt
 * v2: SuperAdmin sieht alle Members cross-tenant + Subdomain-Spalte
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminMemberExtController
{
    private Database $db;

    /**
     * v5: Genau EINE Webapp pro Nutzer. Ohne diese Aufloesung multipliziert
     * ein Tenant mit mehreren Communities jede Mitglieder-Zeile.
     * Enthaelt keine Platzhalter -> gefahrlos in beide Queries einsetzbar.
     */
    private const WEBAPP_JOIN = "LEFT JOIN webapps w ON w.id = COALESCE(
            u.active_webapp_id,
            u.signup_webapp_id,
            (SELECT MIN(w2.id) FROM webapps w2
              WHERE w2.tenant_id = u.tenant_id AND w2.status = 'active')
        ) AND w.status = 'active'";

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/members/extended
     */
    public function extendedList(array $params = []): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $webappId = $GLOBALS['webapp_id'];
        $role = $GLOBALS['auth_user']->role ?? 'member';
        $isSuperAdmin = ($role === 'superadmin');

        $search = $_GET['search'] ?? null;
        $level  = $_GET['level'] ?? null;
        $subFilter = $_GET['subdomain'] ?? null;
        $limit  = 50;
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $offset = ($page - 1) * $limit;

        $where  = ["u.role IN ('member','free')"];
        $qParams = [];

        if (!$isSuperAdmin) {
            $where[] = "u.tenant_id = ?";
            $qParams[] = $tenantId;
        }

        if ($search) {
            $where[] = "(u.email LIKE ? OR u.name LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)";
            $s = "%{$search}%";
            $qParams = array_merge($qParams, [$s, $s, $s, $s]);
        }
        if ($level && in_array($level, ['free', 'member', 'premium'])) {
            $where[] = "u.access_level = ?";
            $qParams[] = $level;
        }
        if ($isSuperAdmin && $subFilter) {
            $where[] = "w.subdomain = ?";
            $qParams[] = $subFilter;
        }

        $wc = "WHERE " . implode(' AND ', $where);

        $creditJoin = $isSuperAdmin
            ? "LEFT JOIN user_credits uc ON uc.user_id = u.id AND uc.webapp_id = w.id"
            : "LEFT JOIN user_credits uc ON uc.user_id = u.id AND uc.webapp_id = ?";

        $creditParams = $isSuperAdmin ? [] : [$webappId];

        // v4: + u.paid_access_until
        $sql = "SELECT u.id, u.email, u.name, u.first_name, u.last_name,
                    u.access_level, u.status, u.last_login_at, u.created_at,
                    u.avatar_url, u.registration_ip, u.paid_access_until,
                    COALESCE(uc.balance, 0) AS credit_balance,
                    w.subdomain,
                    w.name AS community_name
                FROM users u
                " . self::WEBAPP_JOIN . "
                {$creditJoin}
                {$wc}
                ORDER BY u.created_at DESC
                LIMIT {$limit} OFFSET {$offset}";

        $queryParams = array_merge($creditParams, $qParams);
        $members = $this->db->query($sql, $queryParams);

        // v5: identischer Join wie oben — sonst weicht die Gesamtzahl
        // von der tatsaechlich gelieferten Liste ab.
        $countSql = "SELECT COUNT(*) as cnt FROM users u
                     " . self::WEBAPP_JOIN . "
                     {$wc}";
        $total = $this->db->query($countSql, $qParams);

        $response = [
            'members' => $members,
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ];

        if ($isSuperAdmin) {
            $subs = $this->db->query(
                "SELECT DISTINCT w.subdomain, w.name AS community_name
                 FROM webapps w WHERE w.status = 'active' ORDER BY w.subdomain"
            );
            $response['subdomains'] = $subs;
        }

        Response::success($response);
    }

    /**
     * POST /api/v1/admin/members/{id}/login-as
     */
    public function loginAsMember(array $params = []): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $memberId = (int) ($params['id'] ?? 0);
        $role = $GLOBALS['auth_user']->role ?? 'member';
        $isSuperAdmin = ($role === 'superadmin');

        $whereClause = $isSuperAdmin
            ? "id = ? AND role IN ('member','free')"
            : "id = ? AND tenant_id = ? AND role IN ('member','free')";
        $whereParams = $isSuperAdmin ? [$memberId] : [$memberId, $tenantId];

        $member = $this->db->queryOne(
            "SELECT id, email, first_name, last_name, name, role, access_level, tenant_id
             FROM users WHERE {$whereClause}",
            $whereParams
        );
        if (!$member) { Response::error('Mitglied nicht gefunden.', 404); return; }

        $secret = $_ENV['JWT_SECRET'] ?? 'glulando-secret-key';
        $now = time();
        $payload = [
            'sub' => $member->id, 'email' => $member->email, 'role' => $member->role,
            'level' => $member->access_level, 'tid' => $member->tenant_id,
            'imp' => true, 'imp_by' => $GLOBALS['auth_user']->sub ?? 0,
            'iat' => $now, 'exp' => $now + 1800,
        ];
        $header = base64_encode(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body   = base64_encode(json_encode($payload));
        $sig    = hash_hmac('sha256', "{$header}.{$body}", $secret, true);
        $token  = "{$header}.{$body}." . base64_encode($sig);

        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->query(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
             VALUES (?, 'login_as_member', 'users', ?, ?, ?, NOW())",
            [$adminId, $memberId, json_encode(['member_id' => $memberId]), $_SERVER['REMOTE_ADDR'] ?? '']
        );

        $webapp = $this->db->queryOne(
            "SELECT subdomain FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
            [$member->tenant_id]
        );
        $domain = ($webapp->subdomain ?? 'app') . '.glulando.de';

        Response::success([
            'token' => $token, 'url' => "https://{$domain}/community",
            'member' => $member->first_name ?: $member->name, 'expires' => 1800,
        ]);
    }
}
