<?php
/**
 * Poll Post Controller v1.5
 * v1.5 (26.05.2026): CROSS-COMMUNITY-FIX (analog ScheduledPostController v3.3).
 *       set()/get()/vote()/remove() loesten die Webapp ueber $GLOBALS['webapp_id']
 *       (= Subdomain-Webapp) auf und verglichen post.webapp_id dagegen. Beim
 *       Posten in eine ANDERE als die Subdomain-Webapp (z.B. Space-Post in
 *       gl_last_community=90 auf community.glulando.de) schlug der Vergleich fehl
 *       -> 403 beim Anhaengen (set) UND beim Rendern (get). Folge: Umfragen im
 *       Space erschienen nie. Fix: Zugriff POST-BASIERT pruefen (assertPostAccess):
 *       superadmin immer, sonst Tenant-Owner ODER Community-Member der
 *       post.webapp_id. Tenant-Isolation bleibt erhalten (Member fremder
 *       Communities erhalten weiterhin 403). getWebApp() entfaellt.
 * v1.4: $GLOBALS['webapp_id'] als Primaerquelle (ersetzt durch v1.5).
 * v1.3: get() — kein Poll am Post: 200 + {has_poll:false} statt 404.
 * v1.2: color-Feld (whitelist purple|blue|green|pink|orange|teal), Default purple.
 * v1.1: BUGFIX — Tenant-Isolation in get() und vote().
 * v1.0: Speichert Umfrage-Daten in posts.metadata.poll, Votes in post_poll_votes
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PollPostController
{
    private Database $db;

    /** v1.2: Whitelist erlaubter Farb-Keys. JS-Renderer kennt die Mapping-Tabelle. */
    private const ALLOWED_COLORS = ['purple','blue','green','pink','orange','teal'];

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * GET /api/v1/community/polls/{id}
     * Liefert Poll-Daten + Vote-Counts + my_vote + color
     */
    public function get(array $params = []): void
    {
        $user = $this->getAuthUser();
        $postId = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::success(['has_poll' => false]); return; }
        $this->assertPostAccess($user, $post);

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        if (empty($meta['poll'])) { Response::success(['has_poll' => false]); return; }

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

        $color = (isset($poll['color']) && in_array($poll['color'], self::ALLOWED_COLORS, true))
            ? $poll['color'] : 'purple';

        Response::success([
            'question'   => $poll['question'] ?? '',
            'options'    => $poll['options'] ?? [],
            'expires_at' => $poll['expires_at'] ?? null,
            'counts'     => $counts,
            'total'      => $total,
            'my_vote'    => $myVote ? (int)$myVote->option_idx : null,
            'expired'    => $expired,
            'color'      => $color,
        ]);
    }

    /**
     * POST /api/v1/community/polls/{id}/vote
     * Body: { option_idx: int }
     */
    public function vote(array $params = []): void
    {
        $user = $this->getAuthUser();
        $postId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $optIdx = isset($input['option_idx']) ? (int)$input['option_idx'] : -1;

        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        $this->assertPostAccess($user, $post);

        $meta = $post->metadata ? json_decode($post->metadata, true) : [];
        $poll = $meta['poll'] ?? null;
        if (!$poll) { Response::error('Keine Umfrage.', 404); return; }

        if (!empty($poll['expires_at']) && strtotime($poll['expires_at']) < time()) {
            Response::error('Umfrage abgelaufen.', 410); return;
        }

        $optCount = count($poll['options'] ?? []);
        if ($optIdx < 0 || $optIdx >= $optCount) {
            Response::error('Ungültige Option.', 422); return;
        }

        $this->db->execute(
            "INSERT INTO post_poll_votes (post_id, user_id, option_idx) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE option_idx = VALUES(option_idx), created_at = CURRENT_TIMESTAMP",
            [$postId, $user->sub, $optIdx]
        );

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
     * Body: { question, options[], expires_at, color }
     */
    public function set(array $params = []): void
    {
        $user = $this->getAuthUser();
        $this->requireAdmin($user);
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        $this->assertPostAccess($user, $post);

        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $question = trim($input['question'] ?? '');
        $options = $input['options'] ?? [];
        $expiresAt = trim($input['expires_at'] ?? '');
        $colorRaw = trim((string)($input['color'] ?? 'purple'));
        $color = in_array($colorRaw, self::ALLOWED_COLORS, true) ? $colorRaw : 'purple';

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
            'color'      => $color,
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
        $postId = (int)($params['id'] ?? 0);

        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        $this->assertPostAccess($user, $post);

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

    /**
     * v1.5: Post-basierte Zugriffspruefung (ersetzt getWebApp + starren
     * webapp_id-Vergleich). Erlaubt Zugriff wenn: superadmin (global), ODER
     * Tenant-Owner der post.webapp_id, ODER Community-Member der post.webapp_id.
     * Wahrt Tenant-Isolation: Member fremder Communities -> 403.
     */
    private function assertPostAccess(object $user, object $post): void
    {
        $uid = (int)$user->sub;
        $roleRow = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$uid]);
        if (($roleRow->role ?? '') === 'superadmin') return;

        $wid = (int)$post->webapp_id;
        $ok = $this->db->queryOne(
            "SELECT 1 AS ok FROM webapps w
             WHERE w.id = ? AND w.status = 'active' AND (
                EXISTS (SELECT 1 FROM users u WHERE u.id = ? AND u.tenant_id = w.tenant_id)
                OR EXISTS (SELECT 1 FROM user_community_memberships m WHERE m.user_id = ? AND m.webapp_id = w.id)
             ) LIMIT 1",
            [$wid, $uid, $uid]
        );
        if (!$ok) { Response::error('Kein Zugang.', 403); exit; }
    }

    private function requireAdmin(object $user): void
    {
        $u = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!in_array($u->role ?? '', ['admin', 'superadmin'])) {
            Response::error('Nur Admins.', 403); exit;
        }
    }
}
