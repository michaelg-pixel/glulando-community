<?php
/**
 * glulando — Community List Controller v1.5
 * v1.5: getUserId mit allen Fallbacks (id, user_id, auth_user_id)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CommunityListController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function getUserId(): int
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if ($user) {
            if (!empty($user->id)) return (int)$user->id;
            if (!empty($user->user_id)) return (int)$user->user_id;
            if (is_array($user) && !empty($user['id'])) return (int)$user['id'];
        }
        if (!empty($GLOBALS['auth_user_id'])) return (int)$GLOBALS['auth_user_id'];
        if (!empty($GLOBALS['user_id'])) return (int)$GLOBALS['user_id'];
        return 0;
    }

    /** GET /admin/communities */
    public function list(array $params = []): void
    {
        $userId = $this->getUserId();
        $user = $GLOBALS['auth_user'] ?? null;
        $role = is_object($user) ? ($user->role ?? '') : (is_array($user) ? ($user['role'] ?? '') : '');

        try {
            if ($role === 'superadmin') {
                $communities = $this->db->query(
                    "SELECT id, name, emoji, subdomain, logo_url,
                            primary_color, secondary_color, accent_color, status
                     FROM webapps WHERE status = 'active' ORDER BY id ASC"
                );
            } elseif ($userId) {
                $communities = $this->db->query(
                    "SELECT w.id, w.name, w.emoji, w.subdomain, w.logo_url,
                            w.primary_color, w.secondary_color, w.accent_color, w.status
                     FROM webapps w
                     JOIN user_community_memberships ucm ON ucm.webapp_id = w.id
                     WHERE ucm.user_id = ? AND ucm.role = 'moderator'
                     ORDER BY w.id ASC",
                    [$userId]
                );

                // Fallback tenant_id
                if (empty($communities)) {
                    $tenantId = is_object($user) ? (int)($user->tenant_id ?? 0) : 0;
                    if ($tenantId) {
                        $communities = $this->db->query(
                            "SELECT id, name, emoji, subdomain, logo_url,
                                    primary_color, secondary_color, accent_color, status
                             FROM webapps WHERE tenant_id = ? ORDER BY id ASC",
                            [$tenantId]
                        );
                        foreach ($communities as $c) {
                            $this->db->execute(
                                "INSERT IGNORE INTO user_community_memberships
                                 (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'moderator', NOW())",
                                [$userId, $c->id]
                            );
                        }
                    }
                }
            } else {
                // Kein User — leere Liste
                $communities = [];
            }

            foreach ($communities as &$c) {
                $cnt = $this->db->queryOne(
                    "SELECT COUNT(*) as cnt FROM user_community_memberships WHERE webapp_id = ? AND role = 'member'",
                    [$c->id]
                );
                $c->member_count = (int)($cnt->cnt ?? 0);
                $bal = $this->db->queryOne(
                    "SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$c->id]
                );
                $c->credit_balance = (int)($bal->balance ?? 0);
            }

            Response::success([
                'communities' => $communities ?: [],
                '_debug' => ['user_id' => $userId, 'role' => $role],
            ]);
        } catch (\Throwable $e) {
            Response::error('DB: ' . $e->getMessage(), 500);
        }
    }

    /** POST /admin/communities */
    public function create(array $params = []): void
    {
        $userId = $this->getUserId();
        if (!$userId) {
            Response::error('User-ID = 0. Auth-Problem.', 401);
            return;
        }

        $d = json_decode(file_get_contents('php://input'), true) ?: [];
        $name = trim($d['name'] ?? '');
        $subdomain = trim($d['subdomain'] ?? '');
        $emoji = trim($d['emoji'] ?? '');

        if (empty($name) || empty($subdomain)) {
            Response::error('Name und Subdomain erforderlich.', 422);
            return;
        }

        $subdomain = strtolower(preg_replace('/[^a-z0-9\-]/', '', $subdomain));
        if (strlen($subdomain) < 3) {
            Response::error('Subdomain min. 3 Zeichen.', 422);
            return;
        }

        $exists = $this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$subdomain]);
        if ($exists) {
            Response::error('Subdomain vergeben.', 409);
            return;
        }

        try {
            $tenantId = $this->db->insert(
                "INSERT INTO tenants (owner_user_id, name, subdomain, status, plan, created_at)
                 VALUES (?, ?, ?, 'active', 'starter', NOW())",
                [$userId, $name, $subdomain]
            );

            $webappId = $this->db->insert(
                "INSERT INTO webapps (tenant_id, name, emoji, subdomain, logo_url,
                                      primary_color, secondary_color, accent_color,
                                      status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())",
                [
                    $tenantId, $name, $emoji ?: null, $subdomain,
                    $d['logo_url'] ?? null,
                    $d['primary_color'] ?? '#0d9488',
                    $d['secondary_color'] ?? '#64748b',
                    $d['accent_color'] ?? '#f59e0b',
                ]
            );

            $this->db->insert(
                "INSERT INTO user_community_memberships (user_id, webapp_id, role, joined_at)
                 VALUES (?, ?, 'moderator', NOW())",
                [$userId, $webappId]
            );

            $this->db->execute(
                "INSERT IGNORE INTO webapp_credits (webapp_id, balance) VALUES (?, 0)",
                [$webappId]
            );

            Response::success([
                'webapp_id' => $webappId,
                'subdomain' => $subdomain . '.glulando.de',
                '_debug_uid' => $userId,
            ], 'Community erstellt!', 201);

        } catch (\Throwable $e) {
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    /** GET /admin/communities/{id} */
    public function detail(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $c = $this->db->queryOne("SELECT * FROM webapps WHERE id = ?", [$id]);
        if (!$c) { Response::error('Nicht gefunden.', 404); return; }
        Response::success(['community' => $c]);
    }
}
