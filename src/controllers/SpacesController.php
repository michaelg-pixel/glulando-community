<?php
/**
 * glulando.de — Community Spaces Controller v3.0
 * v3.0: + Premium Spaces: teaser_text, teaser_benefits, memberPreview (blurred posts + social proof)
 * v2.0: + createSpacePost
 * v1.9: memberFeed per ID, Access via Membership, Fake-Member Namen
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SpacesController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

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
        $teaserBenefits = isset($d['teaser_benefits']) ? json_encode($d['teaser_benefits']) : null;
        $id = $this->db->insert(
            "INSERT INTO community_spaces (webapp_id, name, slug, description, teaser_text, teaser_benefits, icon, color, image_url, sort_order, access_type, price_eur, price_interval, credit_cost, credit_interval, drip_days, invite_code, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$webapp->id, $name, $slug, $d['description'] ?? '', $d['teaser_text'] ?? null, $teaserBenefits, $d['icon'] ?? "\xF0\x9F\x92\xAC", $d['color'] ?? '#6366F1', $d['image_url'] ?? null, (int)($d['sort_order'] ?? 0), $d['access_type'] ?? 'free', (float)($d['price_eur'] ?? 0), $d['price_interval'] ?? 'monthly', (int)($d['credit_cost'] ?? 0), $d['credit_interval'] ?? 'once', (int)($d['drip_days'] ?? 0), ($d['access_type'] ?? '') === 'invite' ? bin2hex(random_bytes(8)) : null, 'active']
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
        foreach (['name','description','teaser_text','icon','color','image_url','access_type','price_interval','credit_interval','status'] as $f) {
            if (array_key_exists($f, $d)) { $fields[] = "$f = ?"; $vals[] = $d[$f]; }
        }
        if (array_key_exists('teaser_benefits', $d)) {
            $fields[] = "teaser_benefits = ?";
            $vals[] = is_array($d['teaser_benefits']) ? json_encode($d['teaser_benefits']) : $d['teaser_benefits'];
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
        $members = $this->db->query("SELECT sm.*, u.name, u.first_name, u.last_name, u.email, u.avatar_url FROM community_space_members sm JOIN users u ON u.id = sm.user_id WHERE sm.space_id = ? ORDER BY sm.joined_at DESC", [$id]);
        Response::success(['members' => $members]);
    }

    public function adminAddMember(array $params): void
    {
        [, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0); $d = $this->json();
        $userId = (int)($d['user_id'] ?? 0);
        if (!$userId) Response::error('user_id erforderlich.', 422);
        $exists = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $userId]);
        if ($exists) Response::error('Bereits Mitglied.', 409);
        $this->db->insert("INSERT INTO community_space_members (space_id, user_id, role, expires_at) VALUES (?, ?, ?, ?)", [$id, $userId, $d['role'] ?? 'member', $d['expires_at'] ?? null]);
        Response::success(null, 'Mitglied hinzugefuegt.');
    }

    public function adminRemoveMember(array $params): void
    {
        $id = (int)($params['id'] ?? 0); $userId = (int)($params['userId'] ?? 0);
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
            "SELECT s.id, s.name, s.slug, s.description, s.teaser_text, s.teaser_benefits, s.icon, s.color, s.image_url, s.access_type, s.price_eur, s.price_interval, s.credit_cost, s.credit_interval, s.drip_days, s.is_archived,
                    (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id) as member_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id) as post_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)) as recent_posts,
                    (SELECT id FROM community_space_members WHERE space_id = s.id AND user_id = ?) as my_membership
             FROM community_spaces s WHERE s.webapp_id = ? AND s.status = 'active' ORDER BY s.sort_order ASC",
            [$user->sub, $webapp->id]
        );
        $memberSince = $this->db->queryOne("SELECT created_at FROM users WHERE id = ?", [$user->sub]);
        $daysSince = $memberSince ? (int)((time() - strtotime($memberSince->created_at)) / 86400) : 0;
        foreach ($spaces as &$s) {
            $s->has_access = false;
            if ($s->access_type === 'free' || $s->access_type === 'credits') $s->has_access = true;
            elseif ($s->my_membership) $s->has_access = true;
            elseif ($s->access_type === 'drip' && $daysSince >= $s->drip_days) $s->has_access = true;
            // v3.0: Parse teaser_benefits JSON
            $s->teaser_benefits = $s->teaser_benefits ? json_decode($s->teaser_benefits, true) : [];
            // v3.0: Preview-Mitglieder fuer Social Proof bei gesperrten Spaces
            if (!$s->has_access && $s->access_type !== 'free') {
                $preview = $this->db->query("SELECT u.first_name, u.avatar_url FROM community_space_members sm JOIN users u ON u.id = sm.user_id WHERE sm.space_id = ? ORDER BY RAND() LIMIT 5", [$s->id]);
                $s->preview_members = $preview ?: [];
            }
        }
        Response::success(['spaces' => $spaces, 'days_since_join' => $daysSince]);
    }

    /** v3.0: Preview fuer gesperrte Premium-Spaces (blurred posts + social proof) */
    public function memberPreview(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne(
            "SELECT s.*, (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id) as member_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id) as post_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)) as recent_posts
             FROM community_spaces s WHERE s.id = ? AND s.webapp_id = ? AND s.status = 'active'", [$id, $webapp->id]
        );
        if (!$space) { Response::error('Space nicht gefunden.', 404); return; }
        $space->teaser_benefits = $space->teaser_benefits ? json_decode($space->teaser_benefits, true) : [];
        // Letzte 3 Posts — Inhalt auf 60 Zeichen gekuerzt (fuer Blur-Preview)
        $posts = $this->db->query(
            "SELECT p.id, LEFT(p.content, 60) as content_preview, p.comments_count, p.likes_count, p.created_at,
                    COALESCE(p.display_name_override, u.first_name, u.name) as author_name,
                    COALESCE(p.avatar_url_override, u.avatar_url) as author_avatar
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.space_id = ? AND p.webapp_id = ? ORDER BY p.created_at DESC LIMIT 3",
            [$id, $webapp->id]
        );
        $members = $this->db->query(
            "SELECT u.first_name, u.name, u.avatar_url FROM community_space_members sm JOIN users u ON u.id = sm.user_id WHERE sm.space_id = ? ORDER BY sm.joined_at DESC LIMIT 8",
            [$id]
        );
        Response::success(['space' => $space, 'preview_posts' => $posts, 'members' => $members]);
    }

    public function memberJoin(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0); $d = $this->json();
        $space = $this->db->queryOne("SELECT * FROM community_spaces WHERE id = ? AND webapp_id = ? AND status = 'active'", [$id, $webapp->id]);
        if (!$space) Response::error('Space nicht gefunden.', 404);
        $exists = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $user->sub]);
        if ($exists) { Response::success(null, 'Bereits Mitglied.'); return; }
        if ($space->access_type === 'invite') { $code = trim($d['invite_code'] ?? ''); if ($code !== $space->invite_code) Response::error('Ungueltiger Einladungscode.', 403); }
        if ($space->access_type === 'drip') { $ms = $this->db->queryOne("SELECT created_at FROM users WHERE id = ?", [$user->sub]); $days = $ms ? (int)((time() - strtotime($ms->created_at)) / 86400) : 0; if ($days < $space->drip_days) Response::error("Freischaltung nach {$space->drip_days} Tagen.", 403); }
        if ($space->access_type === 'paid') Response::error('Bezahlte Spaces noch nicht aktiviert.', 501);
        $this->db->insert("INSERT INTO community_space_members (space_id, user_id, expires_at) VALUES (?, ?, ?)", [$id, $user->sub, null]);
        Response::success(null, 'Willkommen im Space!');
    }

    public function memberFeed(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $id = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne("SELECT * FROM community_spaces WHERE id = ? AND status = 'active'", [$id]);
        if (!$space) { Response::error('Space nicht gefunden.', 404); return; }
        $spaceWebappId = (int)$space->webapp_id;
        $isTenant = $this->db->queryOne("SELECT id FROM users WHERE id = ? AND tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$user->sub, $spaceWebappId]);
        $isCommunityMember = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$user->sub, $spaceWebappId]);
        if (!$isTenant && !$isCommunityMember) { Response::error('Kein Zugang.', 403); return; }
        $isMember = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $user->sub]);
        if (!$isMember && ($space->access_type === 'free' || $space->access_type === 'credits')) {
            $this->db->insert("INSERT INTO community_space_members (space_id, user_id) VALUES (?, ?)", [$id, $user->sub]);
        } elseif (!$isMember) { Response::error('Kein Zugang.', 403); return; }
        $page = max(1, (int)($_GET['page'] ?? 1)); $limit = 20; $offset = ($page - 1) * $limit;
        $posts = $this->db->query(
            "SELECT p.*, u.name, u.first_name, u.last_name, u.avatar_url, u.role as author_role, p.display_name_override, p.avatar_url_override
             FROM posts p JOIN users u ON u.id = p.user_id WHERE p.space_id = ? AND p.webapp_id = ?
             ORDER BY p.is_pinned DESC, p.created_at DESC LIMIT ? OFFSET ?",
            [$id, $spaceWebappId, $limit, $offset]
        );
        $postIds = array_column($posts, 'id');
        $myReactions = []; $reactionCounts = [];
        if (!empty($postIds)) {
            $ph = implode(',', array_fill(0, count($postIds), '?'));
            $rows = $this->db->query("SELECT post_id, reaction_type FROM likes WHERE user_id = ? AND post_id IN ({$ph})", array_merge([$user->sub], $postIds));
            foreach ($rows as $r) $myReactions[$r->post_id] = $r->reaction_type;
            $rows = $this->db->query("SELECT post_id, reaction_type, COUNT(*) as cnt FROM likes WHERE post_id IN ({$ph}) GROUP BY post_id, reaction_type", $postIds);
            foreach ($rows as $r) $reactionCounts[$r->post_id][$r->reaction_type] = (int)$r->cnt;
        }
        $formattedPosts = array_map(function($p) use ($user, $myReactions, $reactionCounts) {
            $authorName = $p->display_name_override ?: ($p->first_name ? trim($p->first_name.' '.$p->last_name) : $p->name);
            $authorAvatar = $p->avatar_url_override ?: $p->avatar_url;
            return ['id'=>$p->id,'user_id'=>$p->user_id,'content'=>$p->content,'image_url'=>$p->image_url,'media_url'=>$p->media_url,'media_type'=>$p->media_type,'likes_count'=>(int)$p->likes_count,'comments_count'=>(int)$p->comments_count,'is_pinned'=>(bool)$p->is_pinned,'created_at'=>$p->created_at,'is_mine'=>(int)$p->user_id===(int)$user->sub,'liked_by_me'=>isset($myReactions[$p->id]),'my_reaction'=>$myReactions[$p->id]??null,'reaction_counts'=>$reactionCounts[$p->id]??[],'author'=>['name'=>$authorName,'avatar'=>$authorAvatar,'role'=>$p->author_role,'id'=>$p->user_id]];
        }, $posts);
        $members = $this->db->query("SELECT u.id, u.name, u.first_name, u.last_name, u.avatar_url FROM community_space_members sm JOIN users u ON u.id = sm.user_id WHERE sm.space_id = ? ORDER BY sm.joined_at DESC LIMIT 8", [$id]);
        $mc = $this->db->queryOne("SELECT COUNT(*) as cnt FROM community_space_members WHERE space_id = ?", [$id]);
        Response::success(['posts'=>$formattedPosts,'space'=>$space,'members'=>$members,'member_count'=>(int)($mc->cnt??0),'current_user_id'=>(int)$user->sub]);
    }

    public function createSpacePost(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $id = (int)($params['id'] ?? 0);
        $d = $this->json();
        $content = trim($d['content'] ?? '');
        if (!$content) { Response::error('Inhalt erforderlich.', 422); return; }
        $space = $this->db->queryOne("SELECT * FROM community_spaces WHERE id = ? AND status = 'active'", [$id]);
        if (!$space) { Response::error('Space nicht gefunden.', 404); return; }
        $spaceWebappId = (int)$space->webapp_id;
        $isTenant = $this->db->queryOne("SELECT id FROM users WHERE id = ? AND tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$user->sub, $spaceWebappId]);
        $isCommunityMember = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$user->sub, $spaceWebappId]);
        if (!$isTenant && !$isCommunityMember) { Response::error('Kein Zugang.', 403); return; }
        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, space_id, image_url, media_url, media_type, likes_count, comments_count, is_pinned, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())",
            [$spaceWebappId, $user->sub, $content, $id, $d['image_url'] ?? null, $d['media_url'] ?? null, $d['media_type'] ?? 'none']
        );
        Response::success(['post_id' => $postId], 'Gepostet!', 201);
    }

    private function makeSlug(string $name, int $webappId): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-')) ?: 'space';
        $base = $slug; $i = 1;
        while ($this->db->queryOne("SELECT id FROM community_spaces WHERE slug = ? AND webapp_id = ?", [$slug, $webappId])) { $slug = $base . '-' . $i++; }
        return $slug;
    }

    private function auth(): array
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); exit; }
        $requestedWid = isset($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0;
        if ($requestedWid) {
            $membership = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$user->sub, $requestedWid]);
            if ($membership) {
                $targetWebapp = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$requestedWid]);
                if ($targetWebapp) return [$user, $targetWebapp];
            }
        }
        $wid = $GLOBALS['webapp_id'] ?? null;
        $webapp = $wid ? $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid])
            : $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$webapp) { Response::error('Keine WebApp.', 404); exit; }
        return [$user, $webapp];
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
