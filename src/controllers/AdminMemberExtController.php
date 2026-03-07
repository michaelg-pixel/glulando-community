<?php
/**
 * glulando.de — Admin Member Extensions v2
 * v2: SuperAdmin sieht alle Members cross-tenant + Subdomain-Spalte
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminMemberExtController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/admin/members/extended
     * SuperAdmin: alle Tenants + Subdomain
     * Admin: nur eigener Tenant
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

        // SuperAdmin: webapp_id für Credits dynamisch via Tenant
        $creditJoin = $isSuperAdmin
            ? "LEFT JOIN user_credits uc ON uc.user_id = u.id AND uc.webapp_id = w.id"
            : "LEFT JOIN user_credits uc ON uc.user_id = u.id AND uc.webapp_id = ?";

        $creditParams = $isSuperAdmin ? [] : [$webappId];

        $sql = "SELECT u.id, u.email, u.name, u.first_name, u.last_name,
                    u.access_level, u.status, u.last_login_at, u.created_at,
                    u.avatar_url, u.tos_accepted_at,
                    COALESCE(uc.balance, 0) AS credit_balance,
                    w.subdomain,
                    w.name AS community_name,
                    (SELECT COUNT(*) FROM consent_log cl
                     WHERE cl.user_id = u.id AND cl.consent_type = 'avv'
                     AND cl.action = 'accepted') AS avv_accepted
                FROM users u
                LEFT JOIN webapps w ON w.tenant_id = u.tenant_id AND w.status = 'active'
                {$creditJoin}
                {$wc}
                ORDER BY u.created_at DESC
                LIMIT {$limit} OFFSET {$offset}";

        $queryParams = array_merge($creditParams, $qParams);
        $members = $this->db->query($sql, $queryParams);

        $countSql = "SELECT COUNT(*) as cnt FROM users u
                     LEFT JOIN webapps w ON w.tenant_id = u.tenant_id AND w.status = 'active'
                     {$wc}";
        $total = $this->db->query($countSql, $qParams);

        $response = [
            'members' => $members,
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ];

        // SuperAdmin: verfügbare Subdomains für Filter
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

    /**
     * GET /api/v1/admin/members/{id}/avv-download
     */
    public function avvDownload(array $params = []): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $webappId = $GLOBALS['webapp_id'];
        $memberId = (int) ($params['id'] ?? 0);

        $member = $this->db->queryOne(
            "SELECT id, email, first_name, last_name, name, created_at
             FROM users WHERE id = ? AND tenant_id = ? AND role IN ('member','free')",
            [$memberId, $tenantId]
        );
        if (!$member) { Response::error('Mitglied nicht gefunden.', 404); return; }

        $consent = $this->db->queryOne(
            "SELECT * FROM consent_log
             WHERE user_id = ? AND consent_type = 'avv' AND action = 'accepted'
             ORDER BY created_at DESC LIMIT 1",
            [$memberId]
        );

        $avvPage = $this->db->queryOne(
            "SELECT title, content, version FROM legal_pages
             WHERE webapp_id = ? AND page_type = 'avv' AND published = 1
             ORDER BY published_at DESC LIMIT 1",
            [$webappId]
        );

        $tenant = $this->db->queryOne("SELECT name, subdomain FROM tenants WHERE id = ?", [$tenantId]);

        $memberName = trim(($member->first_name ?? '') . ' ' . ($member->last_name ?? '')) ?: ($member->name ?? 'Unbekannt');
        $companyName = $tenant->name ?? 'Community';
        $consentDate = $consent ? (new \DateTime($consent->created_at))->format('d.m.Y H:i:s') : null;
        $consentIp = $consent->ip_address ?? '–';
        $consentVersion = $consent->version ?? $avvPage->version ?? '1.0';
        $avvTitle = $avvPage->title ?? 'Auftragsverarbeitungsvertrag (AVV)';
        $avvContent = $avvPage->content ?? '<p><em>Kein AVV-Text hinterlegt.</em></p>';

        Response::success([
            'member_name'     => $memberName,
            'member_email'    => $member->email,
            'company_name'    => $companyName,
            'avv_title'       => $avvTitle,
            'avv_content'     => $avvContent,
            'avv_version'     => $consentVersion,
            'consent_date'    => $consentDate,
            'consent_ip'      => $consentIp,
            'consent_exists'  => !empty($consent),
            'member_since'    => (new \DateTime($member->created_at))->format('d.m.Y'),
        ]);
    }
}
