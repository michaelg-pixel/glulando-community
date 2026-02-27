<?php
/**
 * glulando.de — User Controller
 * Admin-Verwaltung der User innerhalb eines Tenants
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
     * GET /api/v1/users
     * Liste aller User im aktuellen Tenant (paginiert)
     */
    public function index(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $tenantId = $authUser->tid;

        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = min(50, max(10, (int) ($_GET['per_page'] ?? 20)));
        $search  = $_GET['search'] ?? '';
        $role    = $_GET['role'] ?? '';
        $offset  = ($page - 1) * $perPage;

        $where = ['u.tenant_id = ?'];
        $values = [$tenantId];

        if ($search) {
            $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
            $values[] = "%$search%";
            $values[] = "%$search%";
        }

        if ($role && in_array($role, ['superadmin', 'admin', 'member', 'free'])) {
            $where[] = 'u.role = ?';
            $values[] = $role;
        }

        $whereClause = implode(' AND ', $where);

        // Total Count
        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM users u WHERE $whereClause",
            $values
        );

        // Users laden mit Credits
        $users = $this->db->query(
            "SELECT u.id, u.name, u.email, u.role, u.access_level, u.avatar_url,
                    u.dark_mode, u.last_login_at, u.created_at,
                    COALESCE(uc.balance, 0) as credit_balance
             FROM users u
             LEFT JOIN user_credits uc ON u.id = uc.user_id
             WHERE $whereClause
             ORDER BY u.created_at DESC
             LIMIT ? OFFSET ?",
            [...$values, $perPage, $offset]
        );

        Response::paginated(
            array_map(fn($u) => [
                'id'             => $u->id,
                'name'           => $u->name,
                'email'          => $u->email,
                'role'           => $u->role,
                'access_level'   => $u->access_level,
                'avatar_url'     => $u->avatar_url,
                'credit_balance' => (int) $u->credit_balance,
                'last_login_at'  => $u->last_login_at,
                'created_at'     => $u->created_at,
            ], $users),
            $total->cnt,
            $page,
            $perPage
        );
    }

    /**
     * GET /api/v1/users/{id}
     */
    public function show(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $userId = (int) $params['id'];

        $user = $this->db->queryOne(
            "SELECT u.*, COALESCE(uc.balance, 0) as credit_balance,
                    COALESCE(uc.total_purchased, 0) as credits_purchased,
                    COALESCE(uc.total_used, 0) as credits_used,
                    uip.business_idea, uip.detected_niche, uip.detected_level,
                    uip.onboarding_answers, uip.first_quick_win_at
             FROM users u
             LEFT JOIN user_credits uc ON u.id = uc.user_id
             LEFT JOIN user_intent_profiles uip ON u.id = uip.user_id
             WHERE u.id = ? AND u.tenant_id = ?",
            [$userId, $authUser->tid]
        );

        if (!$user) {
            Response::error('Benutzer nicht gefunden', 404);
        }

        Response::success([
            'id'               => $user->id,
            'name'             => $user->name,
            'email'            => $user->email,
            'role'             => $user->role,
            'access_level'     => $user->access_level,
            'avatar_url'       => $user->avatar_url,
            'dark_mode'        => (bool) $user->dark_mode,
            'credit_balance'   => (int) $user->credit_balance,
            'credits_purchased'=> (int) $user->credits_purchased,
            'credits_used'     => (int) $user->credits_used,
            'business_idea'    => $user->business_idea,
            'niche'            => $user->detected_niche,
            'level'            => $user->detected_level,
            'onboarding_done'  => !empty($user->onboarding_answers),
            'last_login_at'    => $user->last_login_at,
            'created_at'       => $user->created_at,
        ]);
    }

    /**
     * PATCH /api/v1/users/{id}
     * Admin kann Rolle und Access-Level ändern
     */
    public function update(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $userId = (int) $params['id'];

        // Nur Admins dürfen andere User bearbeiten
        if (!in_array($authUser->role, ['superadmin', 'admin'])) {
            Response::error('Zugriff verweigert', 403);
        }

        $user = $this->db->queryOne(
            "SELECT * FROM users WHERE id = ? AND tenant_id = ?",
            [$userId, $authUser->tid]
        );

        if (!$user) {
            Response::error('Benutzer nicht gefunden', 404);
        }

        // SuperAdmin kann nicht von Admin degradiert werden
        if ($user->role === 'superadmin' && $authUser->role !== 'superadmin') {
            Response::error('SuperAdmin kann nicht von Admin bearbeitet werden', 403);
        }

        $raw = file_get_contents('php://input');
        $input = json_decode($raw, true) ?: [];

        $updates = [];
        $values = [];

        if (isset($input['role']) && in_array($input['role'], ['admin', 'member', 'free'])) {
            $updates[] = 'role = ?';
            $values[] = $input['role'];
        }

        if (isset($input['access_level']) && in_array($input['access_level'], ['free', 'member', 'premium'])) {
            $updates[] = 'access_level = ?';
            $values[] = $input['access_level'];
        }

        if (isset($input['name'])) {
            $updates[] = 'name = ?';
            $values[] = trim($input['name']);
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen', 422);
        }

        $values[] = $userId;

        $this->db->execute(
            "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?",
            $values
        );

        // Audit Log
        $this->db->insert(
            "INSERT INTO audit_log (user_id, action, target_type, target_id, details, created_at)
             VALUES (?, 'user_update', 'user', ?, ?, NOW())",
            [$authUser->sub, $userId, json_encode($input)]
        );

        Response::success(null, 'Benutzer aktualisiert');
    }

    /**
     * DELETE /api/v1/users/{id}
     * Soft-Delete oder Hard-Delete je nach Konfiguration
     */
    public function delete(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $userId = (int) $params['id'];

        if ($authUser->role !== 'superadmin') {
            Response::error('Nur SuperAdmin kann User löschen', 403);
        }

        if ($userId === $authUser->sub) {
            Response::error('Du kannst dich nicht selbst löschen', 422);
        }

        $user = $this->db->queryOne(
            "SELECT * FROM users WHERE id = ? AND tenant_id = ?",
            [$userId, $authUser->tid]
        );

        if (!$user) {
            Response::error('Benutzer nicht gefunden', 404);
        }

        // Hard Delete (DSGVO-konform)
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

            // Audit Log
            $this->db->insert(
                "INSERT INTO audit_log (user_id, action, target_type, target_id, details, created_at)
                 VALUES (?, 'user_delete', 'user', ?, ?, NOW())",
                [$authUser->sub, $userId, json_encode(['email' => $user->email, 'name' => $user->name])]
            );

            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            Response::error('Löschen fehlgeschlagen: ' . $e->getMessage(), 500);
        }

        Response::success(null, 'Benutzer gelöscht (DSGVO-konform)');
    }

    /**
     * GET /api/v1/users/{id}/credits
     * Credit-History eines Users
     */
    public function credits(array $params): void
    {
        $authUser = $GLOBALS['auth_user'];
        $userId = (int) $params['id'];

        // User darf eigene Credits sehen, Admins alle
        if ($userId !== $authUser->sub && !in_array($authUser->role, ['superadmin', 'admin'])) {
            Response::error('Zugriff verweigert', 403);
        }

        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = 20;
        $offset  = ($page - 1) * $perPage;

        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM credit_transactions WHERE user_id = ?",
            [$userId]
        );

        $transactions = $this->db->query(
            "SELECT id, amount, type, description, created_at
             FROM credit_transactions
             WHERE user_id = ?
             ORDER BY created_at DESC
             LIMIT ? OFFSET ?",
            [$userId, $perPage, $offset]
        );

        $balance = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ?",
            [$userId]
        );

        Response::success([
            'balance'      => (int) ($balance->balance ?? 0),
            'transactions' => $transactions,
            'meta'         => [
                'total'       => $total->cnt,
                'page'        => $page,
                'per_page'    => $perPage,
                'total_pages' => ceil($total->cnt / $perPage),
            ],
        ]);
    }
}
