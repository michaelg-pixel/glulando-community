<?php
/**
 * glulando.de — WebApp Controller
 * Gibt Informationen zur aktuellen WebApp zurück
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WebAppController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/webapp
     * Gibt die aktuelle WebApp-Konfiguration zurück
     */
    public function current(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];

        $webapp = $this->db->queryOne(
            "SELECT w.*, t.name as tenant_name, t.plan, t.primary_color as tenant_color
             FROM webapps w
             JOIN tenants t ON w.tenant_id = t.id
             WHERE w.tenant_id = ? AND w.status = 'active'
             LIMIT 1",
            [$authUser->tid]
        );

        if (!$webapp) {
            Response::error('WebApp nicht gefunden', 404);
        }

        // Agents laden
        $agents = $this->db->query(
            "SELECT agent_key, name, description, is_active
             FROM ai_agents WHERE webapp_id = ? AND is_active = TRUE",
            [$webapp->id]
        );

        // Custom Domains
        $domains = $this->db->query(
            "SELECT domain, verified, ssl_active, purpose
             FROM custom_domains WHERE webapp_id = ?",
            [$webapp->id]
        );

        Response::success([
            'webapp' => [
                'id'            => $webapp->id,
                'name'          => $webapp->name,
                'subdomain'     => $webapp->subdomain,
                'description'   => $webapp->description,
                'niche'         => $webapp->niche,
                'logo_url'      => $webapp->logo_url,
                'primary_color' => $webapp->primary_color,
                'status'        => $webapp->status,
                'billing_plan'  => $webapp->billing_plan,
                'billing_type'  => $webapp->billing_type,
            ],
            'tenant' => [
                'name'  => $webapp->tenant_name,
                'plan'  => $webapp->plan,
            ],
            'agents'  => $agents,
            'domains' => $domains,
        ]);
    }

    /**
     * PATCH /api/v1/webapp
     * WebApp-Einstellungen aktualisieren (nur Admin)
     */
    public function update(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];

        if (!in_array($authUser->role, ['superadmin', 'admin'])) {
            Response::error('Zugriff verweigert', 403);
        }

        $webapp = $this->db->queryOne(
            "SELECT * FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
            [$authUser->tid]
        );

        if (!$webapp) {
            Response::error('WebApp nicht gefunden', 404);
        }

        $raw = file_get_contents('php://input');
        $input = json_decode($raw, true) ?: [];

        $updates = [];
        $values = [];

        $allowedFields = ['name', 'description', 'niche', 'logo_url', 'primary_color'];

        foreach ($allowedFields as $field) {
            if (isset($input[$field])) {
                $updates[] = "$field = ?";
                $values[] = $input[$field];
            }
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen', 422);
        }

        $values[] = $webapp->id;

        $this->db->execute(
            "UPDATE webapps SET " . implode(', ', $updates) . " WHERE id = ?",
            $values
        );

        Response::success(null, 'WebApp aktualisiert');
    }

    /**
     * GET /api/v1/webapp/stats
     * Dashboard-Statistiken (Admin)
     */
    public function stats(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];

        if (!in_array($authUser->role, ['superadmin', 'admin'])) {
            Response::error('Zugriff verweigert', 403);
        }

        $tenantId = $authUser->tid;

        // User-Statistiken
        $userStats = $this->db->queryOne(
            "SELECT 
                COUNT(*) as total_users,
                SUM(CASE WHEN role = 'member' OR role = 'admin' THEN 1 ELSE 0 END) as paying_users,
                SUM(CASE WHEN role = 'free' THEN 1 ELSE 0 END) as free_users,
                SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as new_30d
             FROM users WHERE tenant_id = ?",
            [$tenantId]
        );

        // Chat-Statistiken
        $chatStats = $this->db->queryOne(
            "SELECT COUNT(*) as total_messages,
                    COUNT(DISTINCT user_id) as unique_chatters,
                    SUM(tokens_used) as total_tokens
             FROM chat_messages cm
             JOIN users u ON cm.user_id = u.id
             WHERE u.tenant_id = ?
             AND cm.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$tenantId]
        );

        // Credit-Statistiken
        $creditStats = $this->db->queryOne(
            "SELECT SUM(uc.balance) as total_balance,
                    SUM(uc.total_purchased) as total_purchased,
                    SUM(uc.total_used) as total_used
             FROM user_credits uc
             JOIN users u ON uc.user_id = u.id
             WHERE u.tenant_id = ?",
            [$tenantId]
        );

        // Community-Statistiken
        $communityStats = $this->db->queryOne(
            "SELECT COUNT(*) as total_posts,
                    SUM(likes_count) as total_likes,
                    SUM(comments_count) as total_comments
             FROM posts WHERE webapp_id IN (SELECT id FROM webapps WHERE tenant_id = ?)",
            [$tenantId]
        );

        Response::success([
            'users' => [
                'total'     => (int) $userStats->total_users,
                'paying'    => (int) $userStats->paying_users,
                'free'      => (int) $userStats->free_users,
                'active_7d' => (int) $userStats->active_7d,
                'new_30d'   => (int) $userStats->new_30d,
            ],
            'chat' => [
                'messages_30d'   => (int) $chatStats->total_messages,
                'unique_users'   => (int) $chatStats->unique_chatters,
                'tokens_used'    => (int) $chatStats->total_tokens,
            ],
            'credits' => [
                'total_balance'   => (int) ($creditStats->total_balance ?? 0),
                'total_purchased' => (int) ($creditStats->total_purchased ?? 0),
                'total_used'      => (int) ($creditStats->total_used ?? 0),
            ],
            'community' => [
                'posts'    => (int) ($communityStats->total_posts ?? 0),
                'likes'    => (int) ($communityStats->total_likes ?? 0),
                'comments' => (int) ($communityStats->total_comments ?? 0),
            ],
        ]);
    }
}
