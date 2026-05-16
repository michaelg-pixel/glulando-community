<?php
/**
 * Poll Post Controller v1.1
 * v1.1: BUGFIX — Tenant-Isolation in get() und vote() (Cross-Tenant Lese-/Vote-Schutz)
 * v1.0: Speichert Umfrage-Daten in posts.metadata.poll, Votes in post_poll_votes
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PollPostController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * GET /api/v1/community/polls/{id}
     * Liefert Poll-Daten + Vote-Counts + my_vote
     */
    public function get(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $postId = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        // v1.1: Tenant-Isolation
        if ((int)$post->webapp_id !== (int)$webapp->id) {
            Response::error('Kein Zugang.', 403); return;
        }

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        if (empty($meta['poll'])) { Response::error('Keine Umfrage.', 404); return; }

        $poll = $meta['poll'];
        $optCount = count($poll['options'] ?? []);
        $counts = array_fill(0, $optCount, 0);

        $rows = $this->db->query(
            "SELECT option_idx, COUNT(*) AS c FROM post_poll_votes WHERE post_id = ? GROUP BY option_idx",
            [$postId]
        );
        foreach ($rows as $r) {
            $idx = (int)$r->option_idx;
            if ($idx >= 0 && $idx < $optCount) $counts[$idx] = (int)$r->c;
        }

        $myVote = $this->db->queryOne(
            "SELECT option_idx FROM post_poll_votes WHERE post_id = ? AND user_id = ?",
            [$postId, $user->sub]
        );

        $total = array_sum($counts);
        $expired = !empty($poll['expires_at']) && strtotime($poll['expires_at']) < time();

        Response::success([
            'question'   => $poll['question'] ?? '',
            'options'    => $poll['options'] ?? [],
            'expires_at' => $poll['expires_at'] ?? null,
            'counts'     => $counts,
            'total'      => $total,
            'my_vote'    => $myVote ? (int)$myVote->option_idx : null,
            'expired'    => $expired,
        ]);
    }

    /**
     * POST /api/v1/community/polls/{id}/vote
     * Body: { option_idx: int }
     */
    public function vote(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $postId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $optIdx = isset($input['option_idx']) ? (int)$input['option_idx'] : -1;

        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        // v1.1: Tenant-Isolation — Member darf nur in eigener Webapp voten
        if ((int)$post->webapp_id !== (int)$webapp->id) {
            Response::error('Kein Zugang.', 403); return;
        }

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        $poll = $meta['poll'] ?? null;
        if (!$poll) { Response::error('Keine Umfrage.', 404); return; }

        // Ablauf prüfen
        if (!empty($poll['expires_at']) && strtotime($poll['expires_at']) < time()) {
            Response::error('Umfrage abgelaufen.', 410); return;
        }

        $optCount = count($poll['options'] ?? []);
        if ($optIdx < 0 || $optIdx >= $optCount) {
            Response::error('Ungültige Option.', 422); return;
        }

        // Upsert Vote (ein Vote pro User pro Post, Stimmwechsel erlaubt)
        $this->db->execute(
            "INSERT INTO post_poll_votes (post_id, user_id, option_idx) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE option_idx = VALUES(option_idx), created_at = CURRENT_TIMESTAMP",
            [$postId, $user->sub, $optIdx]
        );

        // Aktuelle Counts zurückgeben
        $counts = array_fill(0, $optCount, 0);
        $rows = $this->db->query(
            "SELECT option_idx, COUNT(*) AS c FROM post_poll_votes WHERE post_id = ? GROUP BY option_idx",
            [$postId]
        );
        foreach ($rows as $r) {
            $idx = (int)$r->option_idx;
            if ($idx >= 0 && $idx < $optCount) $counts[$idx] = (int)$r->c;
        }

        Response::success([
            'counts'  => $counts,
            'total'   => array_sum($counts),
            'my_vote' => $optIdx,
        ], 'Stimme gespeichert.');
    }

    /**
     * POST /api/v1/community/polls/{id}/set
     * Admin-only: Poll an bestehenden Post anhängen
     * Body: { question, options[], expires_at }
     */
    public function set(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $webapp = $this->getWebApp($user);
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        if ((int)$post->webapp_id !== (int)$webapp->id) { Response::error('Kein Zugang.', 403); return; }

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $question = trim($input['question'] ?? '');
        $options = $input['options'] ?? [];
        $expiresAt = trim($input['expires_at'] ?? '');

        if ($question === '') { Response::error('Frage fehlt.', 422); return; }
        if (!is_array($options) || count($options) < 2 || count($options) > 6) {
            Response::error('2 bis 6 Optionen erlaubt.', 422); return;
        }
        $clean = [];
        foreach ($options as $o) {
            $t = trim((string)$o);
            if ($t !== '') $clean[] = mb_substr($t, 0, 100);
        }
        if (count($clean) < 2) { Response::error('Mindestens 2 gültige Optionen.', 422); return; }

        if ($expiresAt !== '' && strtotime($expiresAt) === false) {
            Response::error('Ungültiges Ablaufdatum.', 422); return;
        }

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        $meta['poll'] = [
            'question'   => mb_substr($question, 0, 200),
            'options'    => array_values($clean),
            'expires_at' => $expiresAt !== '' ? date('c', strtotime($expiresAt)) : null,
        ];

        $this->db->execute(
            "UPDATE posts SET metadata = ? WHERE id = ?",
            [json_encode($meta, JSON_UNESCAPED_UNICODE), $postId]
        );

        Response::success($meta['poll'], 'Umfrage gesetzt.');
    }

    /**
     * DELETE /api/v1/community/polls/{id}
     * Admin-only: Umfrage entfernen (Votes bleiben für Audit)
     */
    public function remove(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $webapp = $this->getWebApp($user);
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        if ((int)$post->webapp_id !== (int)$webapp->id) { Response::error('Kein Zugang.', 403); return; }

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        unset($meta['poll']);
        $metaJson = empty($meta) ? null : json_encode($meta, JSON_UNESCAPED_UNICODE);
        $this->db->execute("UPDATE posts SET metadata = ? WHERE id = ?", [$metaJson, $postId]);

        Response::success(null, 'Umfrage entfernt.');
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebApp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w
             JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $w;
    }

    private function requireAdmin(object $user): void
    {
        $u = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($u->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admins.', 403); exit;
        }
    }
}
