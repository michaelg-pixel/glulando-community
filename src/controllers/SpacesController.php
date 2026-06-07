<?php
/**
 * glulando.de — Community Spaces Controller v3.9
 * v3.9: FIX (EU AI Act Art. 50) — memberFeed() liefert jetzt IMMER is_ai_generated
 *       im Post-Item. Ursache des wiederkehrenden Problems: Space-Feed gab das Flag
 *       NICHT aus (obwohl SELECT p.* es laed), daher konnte der Space-Card-Renderer
 *       kein KI-Badge setzen und war allein vom fragilen /community/ai-labels-Endpoint
 *       abhaengig. Jetzt rendert das Badge direkt aus is_ai_generated -> kann nie
 *       wieder verschwinden.
 * v3.8: FIX — access_type='credits' (Punkte-Eintausch) ist nicht mehr automatisch
 *       frei. memberList setzt has_access nur bei vorhandener (nicht-free) Mitglied-
 *       schaft, memberFeed legt KEINEN Gratis-Auto-Join mehr fuer credits an und
 *       liefert 403 bis der Member den Space per Punkten freischaltet
 *       (POST /spaces/{id}/redeem-points). my_membership/isMember ignorieren
 *       Gratis-Auto-Joins auch fuer credits.
 * v3.7: SICHERHEIT — Zugriffspruefung fuer paid-Spaces ignoriert jetzt
 *       Gratis-Auto-Join-Mitgliedschaften (payment_type='free'). Verhindert,
 *       dass Alt-Member nach Umstellung free->paid weiterhin Zugang behalten.
 *       + adminUpdate loescht beim Wechsel auf paid bestehende free-Memberships.
 * v3.6: memberFeed liefert event-Metadaten (Datum/Ort/RSVP-Counts/my_rsvp) an Frontend
 * v3.5: + space_type Feld (feed/announcement/event/qa/poll/gallery/marketplace/resources/course)
 * v3.4: Bugfix — DS24-Validation in adminUpdate nur wenn pricing-relevante Felder im Body
 * v3.3: + digistore_product_id (Pflicht bei access_type=paid)
 * v3.2: + PremiumContentGuard (Quality Gate)
 * v3.1: + payment_status Check
 * v3.0: + Premium Spaces
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PremiumContentGuard;

class SpacesController
{
    private Database $db;
    private const VALID_SPACE_TYPES = ['feed','announcement','event','qa','poll','gallery','marketplace','resources','course'];

    public function __construct() { $this->db = Database::getInstance(); }

    // === ADMIN ===
    public function adminList(array $params): void
    {
        [, $webapp] = $this->auth();
        $spaces = $this->db->query(
            "SELECT s.*, (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id AND payment_status = 'active') as member_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id) as post_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id AND moderation_status = 'pending') as pending_count
             FROM community_spaces s WHERE s.webapp_id = ? ORDER BY s.sort_order ASC, s.created_at ASC",
            [$webapp->id]
        );
        Response::success(['spaces' => $spaces]);
    }

    public function adminCreate(array $params): void
    {
        [, $webapp] = $this->auth();
        $d = $this->json(); $name = trim($d['name'] ?? '');
        if (!$name) Response::error('Name erforderlich.', 422);
        $accessType = $d['access_type'] ?? 'free';
        $ds24Id = trim((string)($d['digistore_product_id'] ?? ''));
        if ($accessType === 'paid' && $ds24Id === '') {
            Response::error('Digistore24 Produkt-ID ist bei kostenpflichtigen Spaces erforderlich.', 422);
        }
        $spaceType = $d['space_type'] ?? 'feed';
        if (!in_array($spaceType, self::VALID_SPACE_TYPES, true)) $spaceType = 'feed';
        $slug = $this->makeSlug($name, $webapp->id);
        $teaserBenefits = isset($d['teaser_benefits']) ? json_encode($d['teaser_benefits']) : null;
        $id = $this->db->insert(
            "INSERT INTO community_spaces (webapp_id, name, space_type, slug, description, teaser_text, teaser_benefits, quality_min_chars, quality_ai_check, quality_admin_approval, icon, color, image_url, sort_order, access_type, price_eur, price_interval, digistore_product_id, credit_cost, credit_interval, drip_days, invite_code, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$webapp->id, $name, $spaceType, $slug, $d['description'] ?? '', $d['teaser_text'] ?? null, $teaserBenefits, (int)($d['quality_min_chars'] ?? 0), (int)($d['quality_ai_check'] ?? 0), (int)($d['quality_admin_approval'] ?? 0), $d['icon'] ?? "\xF0\x9F\x92\xAC", $d['color'] ?? '#6366F1', $d['image_url'] ?? null, (int)($d['sort_order'] ?? 0), $accessType, (float)($d['price_eur'] ?? 0), $d['price_interval'] ?? 'monthly', $ds24Id !== '' ? $ds24Id : null, (int)($d['credit_cost'] ?? 0), $d['credit_interval'] ?? 'once', (int)($d['drip_days'] ?? 0), $accessType === 'invite' ? bin2hex(random_bytes(8)) : null, 'active']
        );
        Response::success(['id' => $id, 'slug' => $slug, 'space_type' => $spaceType], 'Space erstellt.', 201);
    }

    public function adminUpdate(array $params): void
    {
        [, $webapp] = $this->auth();
        $id = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne("SELECT id, access_type, digistore_product_id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$space) Response::error('Space nicht gefunden.', 404);
        $d = $this->json();

        $accessChanged = array_key_exists('access_type', $d);
        $ds24Changed   = array_key_exists('digistore_product_id', $d);
        if ($accessChanged || $ds24Changed) {
            $newAccess = $accessChanged ? $d['access_type'] : $space->access_type;
            $newDs24   = $ds24Changed ? trim((string)$d['digistore_product_id']) : (string)($space->digistore_product_id ?? '');
            if ($newAccess === 'paid' && $newDs24 === '') {
                Response::error('Digistore24 Produkt-ID ist bei kostenpflichtigen Spaces erforderlich.', 422);
            }
        }

        $fields = []; $vals = [];
        foreach (['name','description','teaser_text','icon','color','image_url','access_type','price_interval','credit_interval','status'] as $f) {
            if (array_key_exists($f, $d)) { $fields[] = "$f = ?"; $vals[] = $d[$f]; }
        }
        if (array_key_exists('space_type', $d)) {
            $st = $d['space_type'];
            if (in_array($st, self::VALID_SPACE_TYPES, true)) {
                $fields[] = "space_type = ?";
                $vals[] = $st;
            }
        }
        if (array_key_exists('digistore_product_id', $d)) {
            $fields[] = "digistore_product_id = ?";
            $val = trim((string)$d['digistore_product_id']);
            $vals[] = $val !== '' ? $val : null;
        }
        if (array_key_exists('teaser_benefits', $d)) { $fields[] = "teaser_benefits = ?"; $vals[] = is_array($d['teaser_benefits']) ? json_encode($d['teaser_benefits']) : $d['teaser_benefits']; }
        foreach (['sort_order','credit_cost','drip_days','quality_min_chars','quality_ai_check','quality_admin_approval'] as $f) {
            if (array_key_exists($f, $d)) { $fields[] = "$f = ?"; $vals[] = (int)$d[$f]; }
        }
        if (array_key_exists('price_eur', $d)) { $fields[] = "price_eur = ?"; $vals[] = (float)$d['price_eur']; }
        if (array_key_exists('is_archived', $d)) { $fields[] = "is_archived = ?"; $vals[] = (int)$d['is_archived']; }
        if (empty($fields)) Response::error('Keine Aenderungen.', 422);
        $vals[] = $id;
        $this->db->execute("UPDATE community_spaces SET " . implode(', ', $fields) . " WHERE id = ?", $vals);
        // v3.7: Wechsel free/credits/drip/invite -> paid: Gratis-Auto-Join-Mitgliedschaften
        // entfernen, sonst behalten Alt-Member kostenlosen Zugang zum jetzt bezahlten Space.
        // v3.8: Auch beim Wechsel auf credits Gratis-Auto-Joins entfernen, damit das
        // Punkte-Gate sofort greift (Alt-Member muessen neu per Punkten freischalten).
        if ($accessChanged && in_array($d['access_type'] ?? '', ['paid','credits'], true) && !in_array($space->access_type, ['paid','credits'], true)) {
            $this->db->execute("DELETE FROM community_space_members WHERE space_id = ? AND payment_type = 'free'", [$id]);
        }
        Response::success(null, 'Space aktualisiert.');
    }

    public function adminDelete(array $params): void
    { [, $webapp] = $this->auth(); $id = (int)($params['id'] ?? 0); $space = $this->db->queryOne("SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]); if (!$space) Response::error('Space nicht gefunden.', 404); $this->db->execute("DELETE FROM community_space_members WHERE space_id = ?", [$id]); $this->db->execute("UPDATE posts SET space_id = NULL WHERE space_id = ?", [$id]); $this->db->execute("DELETE FROM community_spaces WHERE id = ?", [$id]); Response::success(null, 'Space geloescht.'); }

    public function adminMembers(array $params): void
    { [, $webapp] = $this->auth(); $id = (int)($params['id'] ?? 0); $members = $this->db->query("SELECT sm.*, u.name, u.first_name, u.last_name, u.email, u.avatar_url FROM community_space_members sm JOIN users u ON u.id = sm.user_id WHERE sm.space_id = ? ORDER BY sm.joined_at DESC", [$id]); Response::success(['members' => $members]); }

    public function adminAddMember(array $params): void
    { [, $webapp] = $this->auth(); $id = (int)($params['id'] ?? 0); $d = $this->json(); $userId = (int)($d['user_id'] ?? 0); if (!$userId) Response::error('user_id erforderlich.', 422); $exists = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $userId]); if ($exists) Response::error('Bereits Mitglied.', 409); $this->db->insert("INSERT INTO community_space_members (space_id, user_id, role, expires_at) VALUES (?, ?, ?, ?)", [$id, $userId, $d['role'] ?? 'member', $d['expires_at'] ?? null]); Response::success(null, 'Mitglied hinzugefuegt.'); }

    public function adminRemoveMember(array $params): void
    { $id = (int)($params['id'] ?? 0); $userId = (int)($params['userId'] ?? 0); $this->db->execute("DELETE FROM community_space_members WHERE space_id = ? AND user_id = ?", [$id, $userId]); Response::success(null, 'Mitglied entfernt.'); }

    public function adminRegenInvite(array $params): void
    { [, $webapp] = $this->auth(); $id = (int)($params['id'] ?? 0); $code = bin2hex(random_bytes(8)); $this->db->execute("UPDATE community_spaces SET invite_code = ? WHERE id = ? AND webapp_id = ?", [$code, $id, $webapp->id]); Response::success(['invite_code' => $code]); }

    public function adminModeratePost(array $params): void
    {
        [, $webapp] = $this->auth();
        $postId = (int)($params['postId'] ?? 0); $d = $this->json();
        $action = $d['action'] ?? '';
        if (!in_array($action, ['approve', 'reject'])) { Response::error('action muss approve oder reject sein.', 422); return; }
        $post = $this->db->queryOne("SELECT id, space_id FROM posts WHERE id = ? AND webapp_id = ? AND moderation_status = 'pending'", [$postId, $webapp->id]);
        if (!$post) { Response::error('Post nicht gefunden oder bereits verarbeitet.', 404); return; }
        $status = $action === 'approve' ? 'approved' : 'rejected';
        $this->db->execute("UPDATE posts SET moderation_status = ? WHERE id = ?", [$status, $postId]);
        Response::success(null, $action === 'approve' ? 'Post freigegeben.' : 'Post abgelehnt.');
    }

    // === MEMBER ===

    public function memberList(array $params): void
    {
        [$user, $webapp] = $this->auth();
        $spaces = $this->db->query(
            "SELECT s.id, s.name, s.space_type, s.slug, s.description, s.teaser_text, s.teaser_benefits, s.icon, s.color, s.image_url, s.access_type, s.price_eur, s.price_interval, s.digistore_product_id, s.credit_cost, s.credit_interval, s.drip_days, s.is_archived, s.quality_min_chars, s.quality_ai_check,
                    (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id AND payment_status = 'active') as member_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id AND moderation_status = 'approved') as post_count,
                    (SELECT COUNT(*) FROM posts WHERE space_id = s.id AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) AND moderation_status = 'approved') as recent_posts,
                    (SELECT id FROM community_space_members WHERE space_id = s.id AND user_id = ? AND payment_status = 'active' AND (s.access_type NOT IN ('paid','credits') OR payment_type <> 'free')) as my_membership
             FROM community_spaces s WHERE s.webapp_id = ? AND s.status = 'active' ORDER BY s.sort_order ASC",
            [$user->sub, $webapp->id]
        );
        $memberSince = $this->db->queryOne("SELECT created_at FROM users WHERE id = ?", [$user->sub]);
        $daysSince = $memberSince ? (int)((time() - strtotime($memberSince->created_at)) / 86400) : 0;
        foreach ($spaces as &$s) {
            $s->has_access = false;
            // v3.8: credits ist NICHT mehr automatisch frei — Zugang erst nach Punkte-Eintausch (my_membership).
            if ($s->access_type === 'free') $s->has_access = true;
            elseif ($s->my_membership) $s->has_access = true;
            elseif ($s->access_type === 'drip' && $daysSince >= $s->drip_days) $s->has_access = true;
            $s->teaser_benefits = $s->teaser_benefits ? json_decode($s->teaser_benefits, true) : [];
            if (!$s->has_access && $s->access_type !== 'free') {
                $preview = $this->db->query("SELECT u.first_name, u.avatar_url FROM community_space_members sm JOIN users u ON u.id = sm.user_id WHERE sm.space_id = ? AND sm.payment_status = 'active' ORDER BY RAND() LIMIT 5", [$s->id]);
                $s->preview_members = $preview ?: [];
            }
        }
        Response::success(['spaces' => $spaces, 'days_since_join' => $daysSince]);
    }

    public function memberPreview(array $params): void
    {
        [$user, $webapp] = $this->auth(); $id = (int)($params['id'] ?? 0);
        $space = $this->db->queryOne("SELECT s.*, (SELECT COUNT(*) FROM community_space_members WHERE space_id = s.id AND payment_status = 'active') as member_count, (SELECT COUNT(*) FROM posts WHERE space_id = s.id AND moderation_status = 'approved') as post_count, (SELECT COUNT(*) FROM posts WHERE space_id = s.id AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) AND moderation_status = 'approved') as recent_posts FROM community_spaces s WHERE s.id = ? AND s.webapp_id = ? AND s.status = 'active'", [$id, $webapp->id]);
        if (!$space) { Response::error('Space nicht gefunden.', 404); return; }
        $space->teaser_benefits = $space->teaser_benefits ? json_decode($space->teaser_benefits, true) : [];
        $posts = $this->db->query("SELECT p.id, LEFT(p.content, 60) as content_preview, p.comments_count, p.likes_count, p.created_at, COALESCE(p.display_name_override, u.first_name, u.name) as author_name, COALESCE(p.avatar_url_override, u.avatar_url) as author_avatar FROM posts p JOIN users u ON u.id = p.user_id WHERE p.space_id = ? AND p.webapp_id = ? AND p.moderation_status = 'approved' ORDER BY p.created_at DESC LIMIT 3", [$id, $webapp->id]);
        $members = $this->db->query("SELECT u.first_name, u.name, u.avatar_url FROM community_space_members sm JOIN users u ON u.id = sm.user_id WHERE sm.space_id = ? AND sm.payment_status = 'active' ORDER BY sm.joined_at DESC LIMIT 8", [$id]);
        Response::success(['space' => $space, 'preview_posts' => $posts, 'members' => $members]);
    }

    public function memberJoin(array $params): void
    { [$user, $webapp] = $this->auth(); $id = (int)($params['id'] ?? 0); $d = $this->json(); $space = $this->db->queryOne("SELECT * FROM community_spaces WHERE id = ? AND webapp_id = ? AND status = 'active'", [$id, $webapp->id]); if (!$space) Response::error('Space nicht gefunden.', 404); $exists = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ? AND payment_status = 'active'", [$id, $user->sub]); if ($exists) { Response::success(null, 'Bereits Mitglied.'); return; } if ($space->access_type === 'invite') { $code = trim($d['invite_code'] ?? ''); if ($code !== $space->invite_code) Response::error('Ungueltiger Einladungscode.', 403); } if ($space->access_type === 'drip') { $ms = $this->db->queryOne("SELECT created_at FROM users WHERE id = ?", [$user->sub]); $days = $ms ? (int)((time() - strtotime($ms->created_at)) / 86400) : 0; if ($days < $space->drip_days) Response::error("Freischaltung nach {$space->drip_days} Tagen.", 403); } if ($space->access_type === 'paid') Response::error('Bitte nutze den Checkout.', 403); if ($space->access_type === 'credits') Response::error('Bitte schalte den Space mit Punkten frei.', 403); $this->db->insert("INSERT INTO community_space_members (space_id, user_id, expires_at) VALUES (?, ?, ?)", [$id, $user->sub, null]); Response::success(null, 'Willkommen im Space!'); }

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
        // v3.7/v3.8: Bei paid- und credits-Spaces zaehlt eine Gratis-Auto-Join-Mitgliedschaft (payment_type='free') NICHT als Zugang.
        $isMember = $this->db->queryOne("SELECT id FROM community_space_members WHERE space_id = ? AND user_id = ? AND payment_status = 'active' AND (? NOT IN ('paid','credits') OR payment_type <> 'free')", [$id, $user->sub, $space->access_type]);
        // v3.8: Nur fuer free wird automatisch beigetreten. credits erfordert Punkte-Eintausch (POST /spaces/{id}/redeem-points).
        if (!$isMember && $space->access_type === 'free') {
            $this->db->insert("INSERT INTO community_space_members (space_id, user_id) VALUES (?, ?)", [$id, $user->sub]);
        } elseif (!$isMember) { Response::error('Kein Zugang.', 403); return; }
        $userRole = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRole->role ?? '', ['admin', 'superadmin']);
        $modFilter = $isAdmin ? '' : "AND p.moderation_status = 'approved'";
        $page = max(1, (int)($_GET['page'] ?? 1)); $limit = 20; $offset = ($page - 1) * $limit;
        $posts = $this->db->query(
            "SELECT p.*, p.moderation_status, p.quality_score, u.name, u.first_name, u.last_name, u.avatar_url, u.role as author_role, p.display_name_override, p.avatar_url_override
             FROM posts p JOIN users u ON u.id = p.user_id WHERE p.space_id = ? AND p.webapp_id = ? {$modFilter}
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
        // v3.6: RSVP-Daten fuer Event-Posts holen
        $rsvpData = $this->fetchRsvpData($postIds, (int)$user->sub);
        $formattedPosts = array_map(function($p) use ($user, $myReactions, $reactionCounts, $isAdmin, $rsvpData) {
            $authorName = $p->display_name_override ?: ($p->first_name ? trim($p->first_name.' '.$p->last_name) : $p->name);
            $authorAvatar = $p->avatar_url_override ?: $p->avatar_url;
            // v3.9: is_ai_generated IMMER mitliefern (EU AI Act Art. 50 — KI-Badge garantieren)
            $item = ['id'=>$p->id,'user_id'=>$p->user_id,'content'=>$p->content,'image_url'=>$p->image_url,'media_url'=>$p->media_url,'media_type'=>$p->media_type,'likes_count'=>(int)$p->likes_count,'comments_count'=>(int)$p->comments_count,'is_pinned'=>(bool)$p->is_pinned,'is_ai_generated'=>(int)($p->is_ai_generated ?? 0),'created_at'=>$p->created_at,'is_mine'=>(int)$p->user_id===(int)$user->sub,'liked_by_me'=>isset($myReactions[$p->id]),'my_reaction'=>$myReactions[$p->id]??null,'reaction_counts'=>$reactionCounts[$p->id]??[],'author'=>['name'=>$authorName,'avatar'=>$authorAvatar,'role'=>$p->author_role,'id'=>$p->user_id]];
            if ($isAdmin) { $item['moderation_status'] = $p->moderation_status; $item['quality_score'] = $p->quality_score; }
            // v3.6: Event-Metadaten aufloesen, damit Frontend (GLEventUI.enrichCards) den Termin-Banner + RSVP-Buttons rendern kann
            $event = $this->resolveEvent($p->metadata ?? null);
            if ($event) {
                $event['rsvp_counts'] = $rsvpData['counts'][$p->id] ?? [];
                $event['my_rsvp']     = $rsvpData['mine'][$p->id] ?? null;
                $item['event'] = $event;
            }
            return $item;
        }, $posts);
        $members = $this->db->query("SELECT u.id, u.name, u.first_name, u.last_name, u.avatar_url FROM community_space_members sm JOIN users u ON u.id = sm.user_id WHERE sm.space_id = ? AND sm.payment_status = 'active' ORDER BY sm.joined_at DESC LIMIT 8", [$id]);
        $mc = $this->db->queryOne("SELECT COUNT(*) as cnt FROM community_space_members WHERE space_id = ? AND payment_status = 'active'", [$id]);
        Response::success(['posts'=>$formattedPosts,'space'=>$space,'members'=>$members,'member_count'=>(int)($mc->cnt??0),'current_user_id'=>(int)$user->sub,'is_admin'=>$isAdmin]);
    }

    /** v3.6: Event-Metadaten aus Post-JSON parsen (parallel zu PostController::resolveEvent) */
    private function resolveEvent($metadataRaw): ?array
    {
        if (!$metadataRaw) return null;
        $m = is_array($metadataRaw) ? $metadataRaw : json_decode($metadataRaw, true);
        if (!is_array($m) || empty($m['event']) || empty($m['event']['starts_at'])) return null;
        $e = $m['event'];
        return [
            'starts_at'     => (string)$e['starts_at'],
            'duration_min'  => isset($e['duration_min']) ? (int)$e['duration_min'] : null,
            'location'      => isset($e['location']) ? (string)$e['location'] : null,
            'location_type' => in_array($e['location_type'] ?? '', ['online','offline','hybrid']) ? $e['location_type'] : 'online',
            'rsvp_enabled'  => !empty($e['rsvp_enabled']),
        ];
    }

    /** v3.6: RSVP-Counts und mein Status fuer Posts (parallel zu PostController::fetchRsvpData) */
    private function fetchRsvpData(array $postIds, int $userId): array
    {
        if (empty($postIds)) return ['counts' => [], 'mine' => []];
        $ph = implode(',', array_fill(0, count($postIds), '?'));
        $counts = []; $mine = [];
        $rows = $this->db->query("SELECT post_id, status, COUNT(*) as cnt FROM post_rsvps WHERE post_id IN ({$ph}) GROUP BY post_id, status", $postIds);
        foreach ($rows as $r) { $counts[$r->post_id][$r->status] = (int)$r->cnt; }
        $rows = $this->db->query("SELECT post_id, status FROM post_rsvps WHERE user_id = ? AND post_id IN ({$ph})", array_merge([$userId], $postIds));
        foreach ($rows as $r) { $mine[$r->post_id] = $r->status; }
        return ['counts' => $counts, 'mine' => $mine];
    }

    public function qualityPreCheck(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $id = (int)($params['id'] ?? 0); $d = $this->json();
        $content = trim($d['content'] ?? '');
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $guard = new PremiumContentGuard();
        $result = $guard->check($wid, $id, $content, $d['media_url'] ?? null);
        Response::success($result);
    }

    public function createSpacePost(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $id = (int)($params['id'] ?? 0); $d = $this->json(); $content = trim($d['content'] ?? '');
        if (!$content) { Response::error('Inhalt erforderlich.', 422); return; }
        $space = $this->db->queryOne("SELECT * FROM community_spaces WHERE id = ? AND status = 'active'", [$id]);
        if (!$space) { Response::error('Space nicht gefunden.', 404); return; }
        $spaceWebappId = (int)$space->webapp_id;
        $isTenant = $this->db->queryOne("SELECT id FROM users WHERE id = ? AND tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$user->sub, $spaceWebappId]);
        $isCommunityMember = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$user->sub, $spaceWebappId]);
        if (!$isTenant && !$isCommunityMember) { Response::error('Kein Zugang.', 403); return; }

        $guard = new PremiumContentGuard();
        $quality = $guard->check($spaceWebappId, $id, $content, $d['media_url'] ?? null);
        if (!$quality['pass']) { Response::error($quality['feedback'], 422); return; }

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, space_id, image_url, media_url, media_type, moderation_status, quality_score, likes_count, comments_count, is_pinned, created_at, last_activity_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, 0, NOW(), NOW())",
            [$spaceWebappId, $user->sub, $content, $id, $d['image_url'] ?? null, $d['media_url'] ?? null, $d['media_type'] ?? 'none', $quality['moderation_status'], $quality['score']]
        );

        $msg = $quality['moderation_status'] === 'pending' ? 'Dein Beitrag wird geprueft.' : 'Gepostet!';
        Response::success(['post_id' => $postId, 'moderation_status' => $quality['moderation_status'], 'quality_score' => $quality['score'], 'feedback' => $quality['feedback']], $msg, 201);
    }

    private function makeSlug(string $name, int $webappId): string
    { $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-')) ?: 'space'; $base = $slug; $i = 1; while ($this->db->queryOne("SELECT id FROM community_spaces WHERE slug = ? AND webapp_id = ?", [$slug, $webappId])) { $slug = $base . '-' . $i++; } return $slug; }

    private function auth(): array
    { $user = $GLOBALS['auth_user'] ?? null; if (!$user) { Response::error('Nicht autorisiert', 401); exit; } $requestedWid = isset($_GET['webapp_id']) ? (int)$_GET['webapp_id'] : 0; if ($requestedWid) { $membership = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$user->sub, $requestedWid]); if ($membership) { $targetWebapp = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$requestedWid]); if ($targetWebapp) return [$user, $targetWebapp]; } } $wid = $GLOBALS['webapp_id'] ?? null; $webapp = $wid ? $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid]) : $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$webapp) { Response::error('Keine WebApp.', 404); exit; } return [$user, $webapp]; }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
