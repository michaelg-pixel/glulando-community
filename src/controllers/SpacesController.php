<?php
/**
 * glulando.de — Community Spaces Controller v1.1
 * v1.1: + memberFeed returns liked_by_me, members avatars
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SpacesController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════ ADMIN: CRUD ═══════════════════════════════

    public function adminList(array $params): void
    {
        [, $webapp] = $this->auth();
        $spaces = $this->db->query(
            "SELECT s.*, (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id) as member_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id) as post_count
             FROM community_spaces s WHERE s.webapp_id = ? ORDER BY s.sort_order ASC, s.created_at ASC",
            [$webapp->id]
        );
        Response::success(['spaces' => $spaces]);
    }

    public function adminCreate(array $params): void
    {
        [, $webapp] = $this->auth();
        $d = $this->json();
        $name = trim($d['name'] ?? '');
        if (!$name) Response::error('Name erforderlich.', 422);

        $slug = $this->makeSlug($name, $webapp->id);
        $id = $this->db->insert(
            "INSERT INTO community_spaces (webapp_id, name, slug, description, icon, color, sort_order, access_type, price_eur, price_interval, credit_cost, credit_interval, drip_days, invite_code, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $webapp->id, $name, $slug,
                $d['description'] ?? '', $d['icon'] ?? '💬', $d['color'] ?? '#6366F1',
                (int)($d['sort_order'] ?? 0), $d['access_type'] ?? 'free',
                (float)($d['price_eur'] ?? 0), $d['price_interval'] ?? 'monthly',
                (int)($d['credit_cost'] ?? 0), $d['credit_interval'] ?? 'once',
                (int)($d['drip_days'] ?? 0),
                ($d['access_type'] ?? '') === 'invite' ? bin2hex(random_bytes(8)) : null,
                'active'
            ]
        );
        Response::success(['id' => $id, 'slug' => $slug], 'Space erstellt.', 201);
    }

    public function adminUpdate(array $params): void
    {
        [, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$space) Response::error('Space nicht gefunden.', 404);

        $d = $this->json();
        $fields = []; $vals = [];
        foreach (['name','description','icon','color','access_type','price_interval','credit_interval','status'] as $f) {
            if (array_key_exists($f, $d)) { $fields[] = "$f = ?"; $vals[] = $d[$f]; }
        }
        foreach (['sort_order','credit_cost','drip_days'] as $f) {
            if (array_key_exists($f, $d)) { $fields[] = "$f = ?"; $vals[] = (int)$d[$f]; }
        }
        if (array_key_exists('price_eur', $d)) { $fields[] = "price_eur = ?"; $vals[] = (float)$d['price_eur']; }
        if (array_key_exists('is_archived', $d)) { $fields[] = "is_archived = ?"; $vals[] = (int)$d['is_archived']; }

        if (empty($fields)) Response::error('Keine Aenderungen.', 422);
        $vals[] = $id;
        $this->db->execute("UPDATE community_spaces SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        Response::success(null, 'Space aktualisiert.');
    }

    public function adminDelete(array $params): void
    {
        [, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$space) Response::error('Space nicht gefunden.', 404);

        $this->db->execute("DELETE FROM community_space_members WHERE space_id = ?", [$id]);
        $this->db->execute("UPDATE posts SET space_id = NULL WHERE space_id = ?", [$id]);
        $this->db->execute("DELETE FROM community_spaces WHERE id = ?", [$id]);
        Response::success(null, 'Space geloescht.');
    }

    public function adminMembers(array $params): void
    {
        [, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $members = $this->db->query(
            "SELECT sm.*, u.name, u.first_name, u.last_name, u.email, u.avatar_url
             FROM community_space_members sm
             JOIN users u ON u.id = sm.user_id
             WHERE sm.space_id = ? ORDER BY sm.joined_at DESC",
            [$id]
        );
        Response::success(['members' => $members]);
    }

    public function adminAddMember(array $params): void
    {
        [, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $d = $this->json();
        $userId = (int)($d['user_id'] ?? 0);
        if (!$userId) Response::error('user_id erforderlich.', 422);

        $exists = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $userId]);
        if ($exists) Response::error('Bereits Mitglied.', 409);

        $this->db->insert(
            "INSERT INTO community_space_members (space_id, user_id, role, expires_at) VALUES (?, ?, ?, ?)",
            [$id, $userId, $d['role'] ?? 'member', $d['expires_at'] ?? null]
        );
        Response::success(null, 'Mitglied hinzugefuegt.');
    }

    public function adminRemoveMember(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        $userId = (int)($params['userId'] ?? 0);
        $this->db->execute("DELETE FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $userId]);
        Response::success(null, 'Mitglied entfernt.');
    }

    public function adminRegenInvite(array $params): void
    {
        [, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $code = bin2hex(random_bytes(8));
        $this->db->execute("UPDATE community_spaces SET invite_code = ? WHERE id = ? AND webapp_id = ?", [$code, $id, $webapp->id]);
        Response::success(['invite_code' => $code], 'Neuer Einladungscode generiert.');
    }

    // ═══════ MEMBER ═══════════════════════════════════

    public function memberList(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $spaces = $this->db->query(
            "SELECT s.id, s.name, s.slug, s.description, s.icon, s.color, s.access_type,
                    s.price_eur, s.price_interval, s.credit_cost, s.credit_interval, s.drip_days, s.is_archived,
                    (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id) as member_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id) as post_count,
                    (SELECT id FROM community_space_members WHERE space_id = s.id AND user_id = ?) as my_membership
             FROM community_spaces s
             WHERE s.webapp_id = ? AND s.status = 'active'
             ORDER BY s.sort_order ASC",
            [$user->sub, $webapp->id]
        );

        $memberSince = $this->db->queryOne("SELECT created_at FROM users WHERE id = ?", [$user->sub]);
        $daysSince = $memberSince ? (int)((time() - strtotime($memberSince->created_at)) / 86400) : 0;

        foreach ($spaces as &$s) {
            $s->has_access = false;
            if ($s->access_type === 'free') {
                $s->has_access = true;
            } elseif ($s->my_membership) {
                $s->has_access = true;
            } elseif ($s->access_type === 'drip' && $daysSince >= $s->drip_days) {
                $s->has_access = true;
            }
        }
        Response::success(['spaces' => $spaces, 'days_since_join' => $daysSince]);
    }

    public function memberJoin(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $d = $this->json();

        $space = $this->db->queryOne("SELECT * FROM community_spaces WHERE id = ? AND webapp_id = ? AND status = 'active'", [$id, $webapp->id]);
        if (!$space) Response::error('Space nicht gefunden.', 404);

        $exists = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $user->sub]);
        if ($exists) Response::error('Du bist bereits Mitglied.', 409);

        if ($space->access_type === 'invite') {
            $code = trim($d['invite_code'] ?? '');
            if ($code !== $space->invite_code) Response::error('Ungueltiger Einladungscode.', 403);
        }

        if ($space->access_type === 'drip') {
            $memberSince = $this->db->queryOne("SELECT created_at FROM users WHERE id = ?", [$user->sub]);
            $days = $memberSince ? (int)((time() - strtotime($memberSince->created_at)) / 86400) : 0;
            if ($days < $space->drip_days) Response::error("Dieser Space wird nach {$space->drip_days} Tagen freigeschaltet. Du bist seit {$days} Tagen dabei.", 403);
        }

        if ($space->access_type === 'paid') {
            Response::error('Bezahlte Spaces sind noch nicht aktiviert.', 501);
        }

        if ($space->access_type === 'credits') {
            $bal = $this->db->queryOne(
                "SELECT COALESCE(SUM(CASE WHEN type='add' THEN amount WHEN type='refund' THEN amount ELSE -amount END),0) as bal
                 FROM credit_transactions WHERE user_id = ? AND webapp_id = ?",
                [$user->sub, $webapp->id]
            );
            if ((int)($bal->bal ?? 0) < $space->credit_cost) Response::error('Nicht genug Credits.', 422);

            $this->db->insert(
                "INSERT INTO credit_transactions (webapp_id, user_id, amount, type, description) VALUES (?, ?, ?, 'use', ?)",
                [$webapp->id, $user->sub, $space->credit_cost, 'Space: ' . $space->name]
            );
        }

        $expiresAt = null;
        if ($space->access_type === 'credits' && $space->credit_interval === 'monthly') {
            $expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));
        }

        $this->db->insert(
            "INSERT INTO community_space_members (space_id, user_id, expires_at) VALUES (?, ?, ?)",
            [$id, $user->sub, $expiresAt]
        );
        Response::success(null, 'Willkommen im Space!');
    }

    public function memberFeed(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);

        $space = $this->db->queryOne("SELECT * FROM community_spaces WHERE id = ? AND webapp_id = ? AND status = 'active'", [$id, $webapp->id]);
        if (!$space) Response::error('Space nicht gefunden.', 404);

        $isMember = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $user->sub]);
        if ($space->access_type !== 'free' && !$isMember) Response::error('Kein Zugang.', 403);

        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $posts = $this->db->query(
            "SELECT p.*, u.name, u.first_name, u.last_name, u.email, u.avatar_url, u.role as author_role
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.space_id = ? AND p.webapp_id = ?
             ORDER BY p.is_pinned DESC, p.created_at DESC LIMIT ? OFFSET ?",
            [$id, $webapp->id, $limit, $offset]
        );

        // Likes des aktuellen Users
        $postIds = array_column($posts, 'id');
        $myLikes = [];
        if (!empty($postIds)) {
            $ph = implode(',', array_fill(0, count($postIds), '?'));
            $rows = $this->db->query(
                "SELECT post_id FROM likes WHERE user_id = ? AND post_id IN ({$ph})",
                array_merge([$user->sub], $postIds)
            );
            foreach ($rows as $r) $myLikes[$r->post_id] = true;
        }

        $formattedPosts = array_map(function($p) use ($user, $myLikes) {
            return [
                'id' => $p->id, 'user_id' => $p->user_id, 'content' => $p->content,
                'image_url' => $p->image_url, 'media_url' => $p->media_url, 'media_type' => $p->media_type,
                'likes_count' => (int)$p->likes_count, 'comments_count' => (int)$p->comments_count,
                'is_pinned' => (bool)$p->is_pinned, 'created_at' => $p->created_at,
                'is_mine' => (int)$p->user_id === (int)$user->sub,
                'liked_by_me' => isset($myLikes[$p->id]),
                'author' => [
                    'name' => $p->first_name ? trim($p->first_name . ' ' . $p->last_name) : $p->name,
                    'avatar' => $p->avatar_url, 'role' => $p->author_role
                ]
            ];
        }, $posts);

        // Mitglieder-Avatare (letzte 8)
        $members = $this->db->query(
            "SELECT u.id, u.name, u.first_name, u.last_name, u.avatar_url
             FROM community_space_members sm JOIN users u ON u.id = sm.user_id
             WHERE sm.space_id = ? ORDER BY sm.joined_at DESC LIMIT 8",
            [$id]
        );
        $memberCount = $this->db->queryOne("SELECT COUNT(*) as cnt FROM community_space_members WHERE space_id = ?", [$id]);

        Response::success([
            'posts' => $formattedPosts,
            'space' => $space,
            'members' => $members,
            'member_count' => (int)($memberCount->cnt ?? 0),
            'current_user_id' => (int)$user->sub
        ]);
    }

    // ═══════ Helpers ═══════════════════════════════════

    private function makeSlug(string $name, int $webappId): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
        $slug = $slug ?: 'space';
        $base = $slug;
        $i = 1;
        while ($this->db->queryOne("SELECT id FROM community_spaces WHERE slug = ? AND webapp_id = ?", [$slug, $webappId])) {
            $slug = $base . '-' . $i++;
        }
        return $slug;
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $wid = $GLOBALS['webapp_id'] ?? null;
        $webapp = $wid
            ? $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid])
            : $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
