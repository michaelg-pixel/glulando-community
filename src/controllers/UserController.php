<?php
/**
 * glulando.de — User Controller v1.3
 * v1.3: + searchMembers() — combined real + fake member search
 * v1.2: publicProfile() supports fake member IDs (>= 900000)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class UserController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /api/v1/members/search?q=...
     * v1.3: Combined search — real users + fake community members
     */
    public function searchMembers(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);

        $q = trim($_GET['q'] ?? '');
        if (strlen($q) < 1) { Response::success(['members' => []]); return; }

        $wid = $GLOBALS['webapp_id'] ?? 0;
        $results = [];

        // 1) Real users
        $users = $this->db->query(
            "SELECT u.id, u.name, u.first_name, u.avatar_url, u.role, u.bio
             FROM users u WHERE u.tenant_id = ? AND (u.name LIKE ? OR u.first_name LIKE ?)
             ORDER BY u.name ASC LIMIT 10",
            [$authUser->tid, "%{$q}%", "%{$q}%"]
        );
        foreach ($users ?: [] as $u) {
            $results[] = ['id' => (int)$u->id, 'name' => $u->name, 'avatar_url' => $u->avatar_url, 'role' => $u->role, 'bio' => $u->bio, 'is_fake' => false];
        }

        // 2) Fake community members
        if ($wid) {
            $fakes = $this->db->query(
                "SELECT id, display_name, avatar_url, bio, persona_type
                 FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND display_name LIKE ?
                 ORDER BY display_name ASC LIMIT 10",
                [$wid, "%{$q}%"]
            );
            foreach ($fakes ?: [] as $f) {
                $results[] = ['id' => 900000 + (int)$f->id, 'name' => $f->display_name, 'avatar_url' => $f->avatar_url, 'role' => 'member', 'bio' => $f->bio, 'is_fake' => true];
            }
        }

        // Sort by name
        usort($results, fn($a, $b) => strcasecmp($a['name'], $b['name']));

        Response::success(['members' => array_slice($results, 0, 15)]);
    }

    public function publicProfile(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);
        $userId = (int) $params['id'];
        if ($userId >= 900000) {
            $fakeId = $userId - 900000;
            $fm = $this->db->queryOne("SELECT id, display_name, avatar_url, bio, interests, persona_type, created_at FROM fake_community_members WHERE id = ?", [$fakeId]);
            if (!$fm) Response::error('Benutzer nicht gefunden', 404);
            Response::success(['id' => $userId, 'name' => $fm->display_name, 'first_name' => explode(' ', $fm->display_name)[0], 'avatar_url' => $fm->avatar_url, 'bio' => $fm->bio, 'interests' => $fm->interests, 'role' => 'member', 'member_since' => $fm->created_at]);
            return;
        }
        $user = $this->db->queryOne("SELECT id, name, first_name, avatar_url, bio, role, created_at FROM users WHERE id = ? AND tenant_id = ?", [$userId, $authUser->tid]);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);
        Response::success(['id' => (int) $user->id, 'name' => $user->name, 'first_name' => $user->first_name, 'avatar_url' => $user->avatar_url, 'bio' => $user->bio, 'role' => $user->role, 'member_since' => $user->created_at]);
    }

    public function index(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $tenantId = $authUser->tid;
        $page = max(1, (int) ($_GET['page'] ?? 1)); $perPage = min(50, max(10, (int) ($_GET['per_page'] ?? 20))); $search = $_GET['search'] ?? ''; $role = $_GET['role'] ?? ''; $offset = ($page - 1) * $perPage;
        $where = ['u.tenant_id = ?']; $values = [$tenantId];
        if ($search) { $where[] = '(u.name LIKE ? OR u.email LIKE ?)'; $values[] = "%$search%"; $values[] = "%$search%"; }
        if ($role && in_array($role, ['superadmin', 'admin', 'member', 'free'])) { $where[] = 'u.role = ?'; $values[] = $role; }
        $whereClause = implode(' AND ', $where);
        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users u WHERE $whereClause", $values);
        $users = $this->db->query("SELECT u.id, u.name, u.email, u.role, u.access_level, u.avatar_url, u.dark_mode, u.last_login_at, u.created_at, COALESCE(uc.balance, 0) as credit_balance FROM users u LEFT JOIN user_credits uc ON u.id = uc.user_id WHERE $whereClause ORDER BY u.created_at DESC LIMIT ? OFFSET ?", [...$values, $perPage, $offset]);
        Response::paginated(array_map(fn($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'access_level' => $u->access_level, 'avatar_url' => $u->avatar_url, 'credit_balance' => (int) $u->credit_balance, 'last_login_at' => $u->last_login_at, 'created_at' => $u->created_at], $users), $total->cnt, $page, $perPage);
    }

    public function show(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $userId = (int) $params['id'];
        $user = $this->db->queryOne("SELECT u.*, COALESCE(uc.balance, 0) as credit_balance, COALESCE(uc.total_purchased, 0) as credits_purchased, COALESCE(uc.total_used, 0) as credits_used, uip.intent, uip.niche, uip.experience_level, uip.monthly_goal_eur, uip.onboarding_completed, uip.onboarding_step, uip.first_quick_win_at FROM users u LEFT JOIN user_credits uc ON u.id = uc.user_id LEFT JOIN user_intent_profiles uip ON u.id = uip.user_id WHERE u.id = ? AND u.tenant_id = ?", [$userId, $authUser->tid]);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);
        Response::success(['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'access_level' => $user->access_level, 'avatar_url' => $user->avatar_url, 'credit_balance' => (int) $user->credit_balance, 'credits_purchased' => (int) $user->credits_purchased, 'credits_used' => (int) $user->credits_used, 'intent' => $user->intent, 'niche' => $user->niche, 'level' => $user->experience_level, 'monthly_goal' => $user->monthly_goal_eur, 'onboarding_done' => (bool) ($user->onboarding_completed ?? false), 'last_login_at' => $user->last_login_at, 'created_at' => $user->created_at]);
    }

    public function update(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $userId = (int) $params['id'];
        if (!in_array($authUser->role, ['superadmin', 'admin'])) Response::error('Zugriff verweigert', 403);
        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ? AND tenant_id = ?", [$userId, $authUser->tid]);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);
        if ($user->role === 'superadmin' && $authUser->role !== 'superadmin') Response::error('SuperAdmin kann nicht von Admin bearbeitet werden', 403);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $updates = []; $values = [];
        if (isset($input['role']) && in_array($input['role'], ['admin', 'member', 'free'])) { $updates[] = 'role = ?'; $values[] = $input['role']; }
        if (isset($input['access_level']) && in_array($input['access_level'], ['free', 'member', 'premium'])) { $updates[] = 'access_level = ?'; $values[] = $input['access_level']; }
        if (isset($input['name'])) { $updates[] = 'name = ?'; $values[] = trim($input['name']); }
        if (empty($updates)) Response::error('Keine Änderungen', 422);
        $values[] = $userId;
        $this->db->execute("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?", $values);
        $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at) VALUES (?, 'user_update', 'user', ?, ?, ?, NOW())", [$authUser->sub, $userId, json_encode($input), $_SERVER['REMOTE_ADDR'] ?? null]);
        Response::success(null, 'Benutzer aktualisiert');
    }

    public function delete(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $userId = (int) $params['id'];
        if ($authUser->role !== 'superadmin') Response::error('Nur SuperAdmin kann User löschen', 403);
        if ($userId === $authUser->sub) Response::error('Du kannst dich nicht selbst löschen', 422);
        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ? AND tenant_id = ?", [$userId, $authUser->tid]);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);
        $this->db->beginTransaction();
        try {
            $this->db->execute("DELETE FROM user_credits WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM credit_transactions WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM user_intent_profiles WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM coach_memory WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM chat_messages WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM refresh_tokens WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM notifications WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM users WHERE id = ?", [$userId]);
            $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, ip_address, created_at) VALUES (?, 'user_delete', 'user', ?, ?, ?, NOW())", [$authUser->sub, $userId, json_encode(['email' => $user->email]), $_SERVER['REMOTE_ADDR'] ?? null]);
            $this->db->commit();
        } catch (\Exception $e) { $this->db->rollBack(); Response::error('Löschen fehlgeschlagen', 500); }
        Response::success(null, 'Benutzer gelöscht (DSGVO-konform)');
    }

    public function credits(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $userId = (int) $params['id'];
        if ($userId !== $authUser->sub && !in_array($authUser->role, ['superadmin', 'admin'])) Response::error('Zugriff verweigert', 403);
        $page = max(1, (int) ($_GET['page'] ?? 1)); $perPage = 20; $offset = ($page - 1) * $perPage;
        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM credit_transactions WHERE user_id = ?", [$userId]);
        $transactions = $this->db->query("SELECT id, amount, type, feature_key, description, balance_after, created_at FROM credit_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?", [$userId, $perPage, $offset]);
        $balance = $this->db->queryOne("SELECT balance FROM user_credits WHERE user_id = ?", [$userId]);
        Response::success(['balance' => (int) ($balance->balance ?? 0), 'transactions' => $transactions, 'meta' => ['total' => $total->cnt, 'page' => $page, 'per_page' => $perPage, 'total_pages' => (int) ceil($total->cnt / $perPage)]]);
    }
}
