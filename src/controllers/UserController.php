<?php
/**
 * glulando.de — User Controller v1.8
 * v1.8: delete() — Cascade erweitert um user_community_memberships,
 *       gamification_points, user_gamification, course_enrollments,
 *       course_progress, member_points, push_subscriptions.
 *       Bug: Loeschung hinterliess Orphans (Member-Zaehler/Leaderboards
 *       zaehlten geloeschte User mit). Safety-Net: orphan-cleanup-runner.php.
 * v1.7: publicProfile() — user.avatar_url (via /admin/settings gepflegt) bevorzugen;
 *       coach_avatar_url nur Fallback. (v1.6 bevorzugte coach_avatar_url, das blockierte
 *       aber den Settings-Upload, da die alte coach_avatar-Datei tot war.)
 * v1.6: publicProfile() — Coach-Avatar bevorzugen (revertiert in v1.7)
 * v1.5: publicProfile() — Cross-Community-Support + Coach-Bio aus webapps
 * v1.4: + getProfile() / updateProfile() mit phone-Feld fuer KI-Telefonie
 * v1.3: + searchMembers() — combined real + fake member search
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class UserController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** v1.4: GET /api/v1/profile */
    public function getProfile(array $params = []): void
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); return; }
        $user = $this->db->queryOne("SELECT id, name, first_name, email, phone, avatar_url, bio, role, access_level, created_at FROM users WHERE id = ?", [$u->sub]);
        if (!$user) { Response::error('User nicht gefunden', 404); return; }
        Response::success($user);
    }

    /** v1.4: PATCH /api/v1/profile */
    public function updateProfile(array $params = []): void
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); return; }
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $updates = []; $values = [];
        $allowed = ['name', 'first_name', 'bio', 'avatar_url', 'phone'];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) {
                $val = $input[$f];
                if ($f === 'phone' && $val !== null) {
                    $val = preg_replace('/[^\d+\s\-()]/', '', trim($val));
                    if (strlen($val) > 0 && strlen($val) < 6) { Response::error('Telefonnummer zu kurz', 422); return; }
                }
                $updates[] = "{$f} = ?"; $values[] = $val;
            }
        }
        if (empty($updates)) { Response::error('Keine Aenderungen', 422); return; }
        $values[] = $u->sub;
        $this->db->execute("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?", $values);
        Response::success(null, 'Profil aktualisiert');
    }

    public function searchMembers(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) Response::error('Nicht autorisiert', 401);
        $q = trim($_GET['q'] ?? '');
        if (strlen($q) < 1) { Response::success(['members' => []]); return; }
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $results = [];
        $users = $this->db->query("SELECT u.id, u.name, u.first_name, u.avatar_url, u.role, u.bio FROM users u WHERE u.tenant_id = ? AND (u.name LIKE ? OR u.first_name LIKE ?) ORDER BY u.name ASC LIMIT 10", [$authUser->tid, "%{$q}%", "%{$q}%"]);
        foreach ($users ?: [] as $u) { $results[] = ['id' => (int)$u->id, 'name' => $u->name, 'avatar_url' => $u->avatar_url, 'role' => $u->role, 'bio' => $u->bio, 'is_fake' => false]; }
        if ($wid) {
            $fakes = $this->db->query("SELECT id, display_name, avatar_url, bio, persona_type FROM fake_community_members WHERE webapp_id = ? AND is_active = 1 AND display_name LIKE ? ORDER BY display_name ASC LIMIT 10", [$wid, "%{$q}%"]);
            foreach ($fakes ?: [] as $f) { $results[] = ['id' => 900000 + (int)$f->id, 'name' => $f->display_name, 'avatar_url' => $f->avatar_url, 'role' => 'member', 'bio' => $f->bio, 'is_fake' => true]; }
        }
        usort($results, fn($a, $b) => strcasecmp($a['name'], $b['name']));
        Response::success(['members' => array_slice($results, 0, 15)]);
    }

    /**
     * v1.5: publicProfile — Cross-Community + Coach-Bio Enrichment
     * 1) Fake Members (>= 900000)
     * 2) Same tenant
     * 3) Shared community (user_community_memberships)
     * 4) Admin/Coach: Coach-Bio aus webapps anreichern
     */
    public function publicProfile(array $params): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }

        $userId = (int)($params['id'] ?? 0);

        // Fake Members
        if ($userId >= 900000) {
            $fakeId = $userId - 900000;
            $fm = $this->db->queryOne("SELECT id, display_name, avatar_url, bio, interests, persona_type, created_at FROM fake_community_members WHERE id = ?", [$fakeId]);
            if (!$fm) { Response::error('Benutzer nicht gefunden', 404); return; }
            Response::success(['id' => $userId, 'name' => $fm->display_name, 'first_name' => explode(' ', $fm->display_name)[0], 'avatar_url' => $fm->avatar_url, 'bio' => $fm->bio, 'interests' => $fm->interests, 'role' => 'member', 'member_since' => $fm->created_at]);
            return;
        }

        // 1) Same tenant
        $user = $this->db->queryOne(
            "SELECT id, name, first_name, last_name, avatar_url, bio, role, tenant_id, created_at FROM users WHERE id = ?",
            [$userId]
        );
        if (!$user) { Response::error('Benutzer nicht gefunden', 404); return; }

        // Zugriffs-Check: same tenant ODER shared community
        $tid = $authUser->tid ?? null;
        $allowed = ($tid && (int)$user->tenant_id === (int)$tid);

        if (!$allowed) {
            // Check: teilen sich beide eine Community?
            $wid = $GLOBALS['webapp_id'] ?? 0;
            if ($wid) {
                // Admin der Webapp?
                $adminWa = $this->db->queryOne(
                    "SELECT id FROM webapps WHERE id = ? AND tenant_id = ?",
                    [$wid, $user->tenant_id]
                );
                if ($adminWa) $allowed = true;

                // Oder beide Mitglieder dieser Webapp?
                if (!$allowed) {
                    $mem = $this->db->queryOne(
                        "SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?",
                        [$userId, $wid]
                    );
                    if ($mem) $allowed = true;
                }
            }
        }

        if (!$allowed) { Response::error('Benutzer nicht gefunden', 404); return; }

        $displayName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: $user->name;
        $bio = $user->bio;
        $headline = null;
        $credentials = [];
        $socialLinks = [];

        // Admin/Coach: Coach-Profil aus webapps anreichern
        if (in_array($user->role, ['admin', 'superadmin'])) {
            $wid = $GLOBALS['webapp_id'] ?? 0;
            $coach = null;
            if ($wid) {
                $coach = $this->db->queryOne(
                    "SELECT coach_display_name, coach_avatar_url, coach_headline, coach_bio, coach_credentials, coach_social_links FROM webapps WHERE id = ?",
                    [$wid]
                );
            }
            if (!$coach) {
                $coach = $this->db->queryOne(
                    "SELECT coach_display_name, coach_avatar_url, coach_headline, coach_bio, coach_credentials, coach_social_links FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
                    [$user->tenant_id]
                );
            }

            if ($coach) {
                if ($coach->coach_display_name) $displayName = $coach->coach_display_name;
                if ($coach->coach_bio) $bio = $coach->coach_bio;
                if ($coach->coach_headline) $headline = $coach->coach_headline;
                // v1.7: user.avatar_url bevorzugen (wird ueber /admin/settings gepflegt),
                //       coach_avatar_url nur Fallback wenn user noch kein Bild hat.
                if ($coach->coach_avatar_url && empty($user->avatar_url)) {
                    $user->avatar_url = $coach->coach_avatar_url;
                }
                $credentials = json_decode($coach->coach_credentials ?: '[]', true) ?? [];
                $socialLinks = json_decode($coach->coach_social_links ?: '{}', true) ?? [];
            }
        }

        $result = [
            'id'           => (int)$user->id,
            'name'         => $displayName,
            'first_name'   => $user->first_name,
            'avatar_url'   => $user->avatar_url,
            'bio'          => $bio,
            'headline'     => $headline,
            'role'         => $user->role,
            'member_since' => $user->created_at,
        ];

        if (!empty($credentials)) $result['credentials'] = $credentials;
        if (!empty($socialLinks)) $result['social_links'] = $socialLinks;

        Response::success($result);
    }

    public function index(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $tenantId = $authUser->tid;
        $page = max(1, (int)($_GET['page'] ?? 1)); $perPage = min(50, max(10, (int)($_GET['per_page'] ?? 20))); $search = $_GET['search'] ?? ''; $role = $_GET['role'] ?? ''; $offset = ($page - 1) * $perPage;
        $where = ['u.tenant_id = ?']; $values = [$tenantId];
        if ($search) { $where[] = '(u.name LIKE ? OR u.email LIKE ?)'; $values[] = "%$search%"; $values[] = "%$search%"; }
        if ($role && in_array($role, ['superadmin', 'admin', 'member', 'free'])) { $where[] = 'u.role = ?'; $values[] = $role; }
        $whereClause = implode(' AND ', $where);
        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM users u WHERE $whereClause", $values);
        $users = $this->db->query("SELECT u.id, u.name, u.email, u.role, u.access_level, u.avatar_url, u.dark_mode, u.last_login_at, u.created_at, COALESCE(uc.balance, 0) as credit_balance FROM users u LEFT JOIN user_credits uc ON u.id = uc.user_id WHERE $whereClause ORDER BY u.created_at DESC LIMIT ? OFFSET ?", [...$values, $perPage, $offset]);
        Response::paginated(array_map(fn($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'access_level' => $u->access_level, 'avatar_url' => $u->avatar_url, 'credit_balance' => (int)$u->credit_balance, 'last_login_at' => $u->last_login_at, 'created_at' => $u->created_at], $users), $total->cnt, $page, $perPage);
    }

    public function show(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $userId = (int)$params['id'];
        $user = $this->db->queryOne("SELECT u.*, COALESCE(uc.balance, 0) as credit_balance, COALESCE(uc.total_purchased, 0) as credits_purchased, COALESCE(uc.total_used, 0) as credits_used, uip.intent, uip.niche, uip.experience_level, uip.monthly_goal_eur, uip.onboarding_completed, uip.onboarding_step, uip.first_quick_win_at FROM users u LEFT JOIN user_credits uc ON u.id = uc.user_id LEFT JOIN user_intent_profiles uip ON u.id = uip.user_id WHERE u.id = ? AND u.tenant_id = ?", [$userId, $authUser->tid]);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);
        Response::success(['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'access_level' => $user->access_level, 'avatar_url' => $user->avatar_url, 'credit_balance' => (int)$user->credit_balance, 'credits_purchased' => (int)$user->credits_purchased, 'credits_used' => (int)$user->credits_used, 'intent' => $user->intent, 'niche' => $user->niche, 'level' => $user->experience_level, 'monthly_goal' => $user->monthly_goal_eur, 'onboarding_done' => (bool)($user->onboarding_completed ?? false), 'last_login_at' => $user->last_login_at, 'created_at' => $user->created_at]);
    }

    public function update(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $userId = (int)$params['id'];
        if (!in_array($authUser->role, ['superadmin', 'admin'])) Response::error('Zugriff verweigert', 403);
        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ? AND tenant_id = ?", [$userId, $authUser->tid]);
        if (!$user) Response::error('Benutzer nicht gefunden', 404);
        if ($user->role === 'superadmin' && $authUser->role !== 'superadmin') Response::error('SuperAdmin kann nicht von Admin bearbeitet werden', 403);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $updates = []; $values = [];
        if (isset($input['role']) && in_array($input['role'], ['admin', 'member', 'free'])) { $updates[] = 'role = ?'; $values[] = $input['role']; }
        if (isset($input['access_level']) && in_array($input['access_level'], ['free', 'member', 'premium'])) { $updates[] = 'access_level = ?'; $values[] = $input['access_level']; }
        if (isset($input['name'])) { $updates[] = 'name = ?'; $values[] = trim($input['name']); }
        if (empty($updates)) Response::error('Keine Aenderungen', 422);
        $values[] = $userId;
        $this->db->execute("UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?", $values);
        $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at) VALUES (?, 'user_update', 'user', ?, ?, ?, NOW())", [$authUser->sub, $userId, json_encode($input), $_SERVER['REMOTE_ADDR'] ?? null]);
        Response::success(null, 'Benutzer aktualisiert');
    }

    public function delete(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $userId = (int)$params['id'];
        if ($authUser->role !== 'superadmin') Response::error('Nur SuperAdmin', 403);
        if ($userId === $authUser->sub) Response::error('Selbst loeschen nicht moeglich', 422);
        $user = $this->db->queryOne("SELECT * FROM users WHERE id = ? AND tenant_id = ?", [$userId, $authUser->tid]);
        if (!$user) Response::error('Nicht gefunden', 404);
        $this->db->beginTransaction();
        try {
            $this->db->execute("DELETE FROM user_credits WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM credit_transactions WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM user_intent_profiles WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM coach_memory WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM chat_messages WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM refresh_tokens WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM notifications WHERE user_id = ?", [$userId]);
            // v1.8: fehlende Cascade-Tabellen (Orphan-Bug)
            $this->db->execute("DELETE FROM user_community_memberships WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM gamification_points WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM user_gamification WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM course_enrollments WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM course_progress WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM member_points WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM push_subscriptions WHERE user_id = ?", [$userId]);
            $this->db->execute("DELETE FROM users WHERE id = ?", [$userId]);
            $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, ip_address, created_at) VALUES (?, 'user_delete', 'user', ?, ?, ?, NOW())", [$authUser->sub, $userId, json_encode(['email' => $user->email]), $_SERVER['REMOTE_ADDR'] ?? null]);
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            Response::error('Fehler', 500);
        }
        Response::success(null, 'Benutzer geloescht');
    }

    public function credits(array $params): void
    {
        $authUser = $GLOBALS['auth_user']; $userId = (int)$params['id'];
        if ($userId !== $authUser->sub && !in_array($authUser->role, ['superadmin', 'admin'])) Response::error('Zugriff verweigert', 403);
        $page = max(1, (int)($_GET['page'] ?? 1)); $perPage = 20; $offset = ($page - 1) * $perPage;
        $total = $this->db->queryOne("SELECT COUNT(*) as cnt FROM credit_transactions WHERE user_id = ?", [$userId]);
        $transactions = $this->db->query("SELECT id, amount, type, feature_key, description, balance_after, created_at FROM credit_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT ? OFFSET ?", [$userId, $perPage, $offset]);
        $balance = $this->db->queryOne("SELECT balance FROM user_credits WHERE user_id = ?", [$userId]);
        Response::success(['balance' => (int)($balance->balance ?? 0), 'transactions' => $transactions, 'meta' => ['total' => $total->cnt, 'page' => $page, 'per_page' => $perPage, 'total_pages' => (int)ceil($total->cnt / $perPage)]]);
    }
}
