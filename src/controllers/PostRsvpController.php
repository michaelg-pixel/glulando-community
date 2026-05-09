<?php
/**
 * glulando.de \u2014 Post RSVP Controller v1.0
 * RSVP-Endpoints fuer Event-Posts (Phase 2 Spaces & Widgets)
 *  - POST   /posts/{id}/rsvp   body: { status: going|maybe|declined|cancel }
 *  - GET    /posts/{id}/rsvps  Liste aller Teilnehmer (oeffentlich fuer Members)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PostRsvpController
{
    private Database $db;
    private const VALID = ['going','maybe','declined'];

    public function __construct() { $this->db = Database::getInstance(); }

    public function set(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $postId = (int)($params['id'] ?? 0);
        $input  = json_decode(file_get_contents('php://input'), true) ?: [];
        $status = (string)($input['status'] ?? 'going');

        $post = $this->db->queryOne("SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        if (!$this->hasAccess((int)$user->sub, (int)$post->webapp_id)) {
            Response::error('Kein Zugang.', 403); return;
        }

        $meta = $post->metadata ? (json_decode($post->metadata, true) ?: []) : [];
        $event = $meta['event'] ?? null;
        if (!$event || empty($event['starts_at'])) { Response::error('Kein Event.', 400); return; }
        if (empty($event['rsvp_enabled'])) { Response::error('RSVP fuer diesen Termin deaktiviert.', 400); return; }

        if ($status === 'cancel' || $status === '') {
            $this->db->execute("DELETE FROM post_rsvps WHERE post_id = ? AND user_id = ?", [$postId, $user->sub]);
            Response::success($this->buildState($postId, (int)$user->sub), 'RSVP entfernt.');
            return;
        }

        if (!in_array($status, self::VALID, true)) {
            Response::error('Ungueltiger Status.', 422); return;
        }

        $existing = $this->db->queryOne("SELECT id FROM post_rsvps WHERE post_id = ? AND user_id = ?", [$postId, $user->sub]);
        if ($existing) {
            $this->db->execute("UPDATE post_rsvps SET status = ? WHERE id = ?", [$status, $existing->id]);
        } else {
            $this->db->insert("INSERT INTO post_rsvps (post_id, user_id, status) VALUES (?, ?, ?)", [$postId, $user->sub, $status]);
        }
        Response::success($this->buildState($postId, (int)$user->sub), 'RSVP gespeichert.');
    }

    public function list(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }
        $postId = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne("SELECT id, webapp_id FROM posts WHERE id = ?", [$postId]);
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        if (!$this->hasAccess((int)$user->sub, (int)$post->webapp_id)) {
            Response::error('Kein Zugang.', 403); return;
        }
        $rows = $this->db->query(
            "SELECT r.status, r.user_id, COALESCE(u.first_name, u.name) as name, u.avatar_url
             FROM post_rsvps r JOIN users u ON u.id = r.user_id
             WHERE r.post_id = ? ORDER BY FIELD(r.status,'going','maybe','declined'), r.created_at ASC LIMIT 200",
            [$postId]
        );
        $counts = ['going'=>0,'maybe'=>0,'declined'=>0];
        foreach ($rows as $r) { if (isset($counts[$r->status])) $counts[$r->status]++; }
        Response::success(['rsvps' => $rows, 'counts' => $counts]);
    }

    private function buildState(int $postId, int $userId): array
    {
        $rows = $this->db->query("SELECT status, COUNT(*) as cnt FROM post_rsvps WHERE post_id = ? GROUP BY status", [$postId]);
        $counts = ['going'=>0,'maybe'=>0,'declined'=>0];
        foreach ($rows as $r) { if (isset($counts[$r->status])) $counts[$r->status] = (int)$r->cnt; }
        $mine = $this->db->queryOne("SELECT status FROM post_rsvps WHERE post_id = ? AND user_id = ?", [$postId, $userId]);
        return ['counts' => $counts, 'my_rsvp' => $mine->status ?? null];
    }

    private function hasAccess(int $userId, int $webappId): bool
    {
        $own = $this->db->queryOne("SELECT id FROM users WHERE id = ? AND tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$userId, $webappId]);
        if ($own) return true;
        $mem = $this->db->queryOne("SELECT id FROM user_community_memberships WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
        return !!$mem;
    }
}
