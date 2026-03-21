<?php
/**
 * glulando.de — WebApp Controller v2.1
 * v2.1: /webapp/stats — Member-safe (gibt nur eigene Stats zurück)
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

    public function current(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $webapp = $this->db->queryOne(
            "SELECT w.*, t.name as tenant_name, t.plan, t.primary_color as tenant_color
             FROM webapps w JOIN tenants t ON w.tenant_id = t.id
             WHERE w.tenant_id = ? AND w.status = 'active' LIMIT 1",
            [$authUser->tid]
        );
        if (!$webapp) Response::error('WebApp nicht gefunden', 404);

        $agents = $this->db->query("SELECT agent_key, name, persona, active FROM ai_agents WHERE webapp_id = ? AND active = 1", [$webapp->id]);
        $domains = $this->db->query("SELECT domain, verified, ssl_status, use_case FROM custom_domains WHERE webapp_id = ?", [$webapp->id]);
        $features = $this->db->query("SELECT feature, enabled FROM feature_flags WHERE webapp_id = ?", [$webapp->id]);
        $featureMap = [];
        foreach ($features as $f) { $featureMap[$f->feature] = (bool) $f->enabled; }

        Response::success([
            'webapp' => [
                'id' => $webapp->id, 'name' => $webapp->name, 'subdomain' => $webapp->subdomain,
                'description' => $webapp->description, 'niche' => $webapp->niche,
                'logo_url' => $webapp->logo_url, 'primary_color' => $webapp->primary_color,
                'status' => $webapp->status, 'billing_plan' => $webapp->billing_plan, 'billing_type' => $webapp->billing_type,
            ],
            'tenant' => ['name' => $webapp->tenant_name, 'plan' => $webapp->plan],
            'agents' => $agents, 'domains' => $domains, 'features' => $featureMap,
        ]);
    }

    public function update(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        if (!in_array($authUser->role, ['superadmin', 'admin'])) { Response::error('Zugriff verweigert', 403); }
        $webapp = $this->db->queryOne("SELECT * FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$authUser->tid]);
        if (!$webapp) Response::error('WebApp nicht gefunden', 404);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $updates = []; $values = [];
        foreach (['name', 'description', 'niche', 'logo_url', 'primary_color'] as $field) {
            if (isset($input[$field])) { $updates[] = "$field = ?"; $values[] = $input[$field]; }
        }
        if (empty($updates)) Response::error('Keine Änderungen', 422);
        $values[] = $webapp->id;
        $this->db->execute("UPDATE webapps SET " . implode(', ', $updates) . " WHERE id = ?", $values);
        Response::success(null, 'WebApp aktualisiert');
    }

    /**
     * GET /api/v1/webapp/stats
     * Admin: volle Plattform-Stats
     * Member: nur eigene Stats (Posts, Credits, Unread)
     */
    public function stats(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $tenantId = $authUser->tid;
        $isAdmin = in_array($authUser->role, ['superadmin', 'admin']);

        if ($isAdmin) {
            $userStats = $this->db->queryOne(
                "SELECT COUNT(*) as total_users,
                    SUM(CASE WHEN last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) as active_7d,
                    SUM(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as new_30d
                 FROM users WHERE tenant_id = ?", [$tenantId]
            );
            $chatStats = $this->db->queryOne(
                "SELECT COUNT(*) as total_messages, COUNT(DISTINCT cm.user_id) as unique_chatters
                 FROM chat_messages cm JOIN users u ON cm.user_id = u.id
                 WHERE u.tenant_id = ? AND cm.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$tenantId]
            );
            $creditStats = $this->db->queryOne(
                "SELECT COALESCE(SUM(uc.balance), 0) as total_balance, COALESCE(SUM(uc.total_used), 0) as total_used
                 FROM user_credits uc JOIN users u ON uc.user_id = u.id WHERE u.tenant_id = ?", [$tenantId]
            );
            $communityStats = $this->db->queryOne(
                "SELECT COUNT(*) as total_posts, COALESCE(SUM(likes_count), 0) as total_likes
                 FROM posts WHERE webapp_id IN (SELECT id FROM webapps WHERE tenant_id = ?)", [$tenantId]
            );
            Response::success([
                'users' => ['total' => (int)$userStats->total_users, 'active_7d' => (int)$userStats->active_7d, 'new_30d' => (int)$userStats->new_30d],
                'chat' => ['messages_30d' => (int)$chatStats->total_messages, 'unique_users' => (int)$chatStats->unique_chatters],
                'credits' => ['total_balance' => (int)$creditStats->total_balance, 'total_used' => (int)$creditStats->total_used],
                'community' => ['posts' => (int)($communityStats->total_posts ?? 0), 'likes' => (int)($communityStats->total_likes ?? 0)],
            ]);
        } else {
            // Member: eigene Stats
            $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$tenantId]);
            $wid = $webapp ? $webapp->id : 0;

            $myPosts = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ?", [$authUser->sub, $wid]);
            $members = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users WHERE tenant_id = ? AND role = 'member'", [$tenantId]);

            Response::success([
                'members_count' => (int)($members->cnt ?? 0),
                'posts_count' => (int)($myPosts->cnt ?? 0),
            ]);
        }
    }

    // ── Widget API (Member Dashboard Widgets) ──

    public function getWidgets(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$authUser->tid]);
        if (!$webapp) { Response::success(['widgets' => []]); return; }

        $rows = $this->db->query(
            "SELECT widget_key, position FROM user_dashboard_widgets WHERE user_id = ? AND webapp_id = ? ORDER BY position ASC",
            [$authUser->sub, $webapp->id]
        );
        Response::success(['widgets' => $rows ?: []]);
    }

    public function addWidget(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$authUser->tid]);
        if (!$webapp) Response::error('Keine WebApp', 404);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $key = trim($input['widget_key'] ?? '');

        $allowed = ['course_continue','community_feed','webinar_next','progress','support','credits','coach','streak','group_coaching','content_planner','bookmarks','daily_quote'];
        if (!in_array($key, $allowed)) Response::error('Unbekanntes Widget', 422);

        $maxPos = $this->db->queryOne("SELECT COALESCE(MAX(position),0) as mx FROM user_dashboard_widgets WHERE user_id = ? AND webapp_id = ?", [$authUser->sub, $webapp->id]);

        $this->db->execute(
            "INSERT IGNORE INTO user_dashboard_widgets (user_id, webapp_id, widget_key, position) VALUES (?, ?, ?, ?)",
            [$authUser->sub, $webapp->id, $key, ($maxPos->mx ?? 0) + 1]
        );
        Response::success(null, 'Widget hinzugefügt');
    }

    public function removeWidget(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$authUser->tid]);
        if (!$webapp) Response::error('Keine WebApp', 404);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $key = trim($input['widget_key'] ?? '');
        if (!$key) Response::error('widget_key fehlt', 422);

        $this->db->execute("DELETE FROM user_dashboard_widgets WHERE user_id = ? AND webapp_id = ? AND widget_key = ?", [$authUser->sub, $webapp->id, $key]);
        Response::success(null, 'Widget entfernt');
    }

    public function reorderWidgets(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $webapp = $this->db->queryOne("SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1", [$authUser->tid]);
        if (!$webapp) Response::error('Keine WebApp', 404);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $order = $input['order'] ?? [];
        if (!is_array($order)) Response::error('order muss Array sein', 422);

        foreach ($order as $i => $key) {
            $this->db->execute(
                "UPDATE user_dashboard_widgets SET position = ? WHERE user_id = ? AND webapp_id = ? AND widget_key = ?",
                [$i, $authUser->sub, $webapp->id, $key]
            );
        }
        Response::success(null, 'Reihenfolge gespeichert');
    }
}
