<?php
/**
 * Poll Post Controller v1.4
 * v1.4: FIX getWebApp() — loeste die Webapp ueber users.tenant_id (LIMIT 1) auf.
 *       Bei Communities deren Member einen ANDEREN Home-tenant_id haben als die
 *       Webapp (Additional Communities / geteilter Tenant, z.B. yoga333: Webapp
 *       89/tenant 91, Member aber tenant_id 1) lieferte das die FALSCHE Webapp
 *       (1 statt 89). Folge: get() verglich post.webapp_id(89) != webapp.id(1)
 *       -> 403 -> Frontend cachte d.options=undefined als false -> Umfragen
 *       wurden NIE gerendert, obwohl korrekt in posts.metadata.poll gespeichert.
 *       Fix: $GLOBALS['webapp_id'] (von TenantMiddleware aus der Subdomain
 *       gesetzt, autoritativ — wie DashboardFeedController) als Primaerquelle,
 *       Fallback active_webapp_id, dann alte tenant-Aufloesung. Tenant-Isolation
 *       bleibt erhalten, da get()/vote() weiterhin post.webapp_id == webapp.id pruefen.
 * v1.3: get() — wenn kein Poll am Post: 200 + {has_poll:false} statt 404
 *       → stoppt Console-Spam beim Feed-Scan (Frontend prüft d.options und cached)
 *       Backward-compatible: Frontend-Check `if (!d || !d.options)` greift weiter
 * v1.2: color-Feld für Umfragen (whitelist purple|blue|green|pink|orange|teal),
 *       Default purple, abwärtskompatibel (alte Polls ohne color rendern lila).
 * v1.1: BUGFIX — Tenant-Isolation in get() und vote() (Cross-Tenant Lese-/Vote-Schutz)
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
     * v1.3: Statt 404 bei "keine Umfrage" wird 200 + {has_poll:false} zurückgegeben,
     *       um Console- und Server-Log-Spam beim Feed-Scan zu vermeiden.
     */
    public function get(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $postId = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::success(['has_poll' => false]); return; }
        if ((int)$post->webapp_id !== (int)$webapp->id) {
            Response::error('Kein Zugang.', 403); return;
        }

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

        // v1.2: color zurückgeben (Default 'purple' falls nicht gesetzt)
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
        $webapp = $this->getWebApp($user);
        $postId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $optIdx = isset($input['option_idx']) ? (int)$input['option_idx'] : -1;

        $post = $this->db->queryOne(
            "SELECT id, webapp_id, metadata FROM posts WHERE id = ?", [$postId]
        );
        if (!$post) { Response::error('Post nicht gefunden.', 404); return; }
        if ((int)$post->webapp_id !== (int)$webapp->id) {
            Response::error('Kein Zugang.', 403); return;
        }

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
        // v1.2: color (whitelisted, Default 'purple')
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

    /**
     * v1.4: Webapp aus dem AKTUELLEN Community-Kontext aufloesen, nicht aus dem
     * Home-tenant des Users. $GLOBALS['webapp_id'] wird von TenantMiddleware aus
     * der Subdomain gesetzt und ist autoritativ (gleiche Quelle wie der Feed in
     * DashboardFeedController). Verhindert das Fehl-Mapping bei Membern deren
     * tenant_id nicht der Webapp entspricht. Tenant-Isolation bleibt erhalten,
     * weil get()/vote()/set()/remove() post.webapp_id gegen webapp.id pruefen.
     */
    private function getWebApp(object $user): object
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$wid) {
            $row = $this->db->queryOne("SELECT active_webapp_id FROM users WHERE id = ?", [$user->sub]);
            if ($row && $row->active_webapp_id) $wid = (int)$row->active_webapp_id;
        }
        if ($wid) {
            $w = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
            if ($w) return $w;
        }
        // Fallback: alte tenant-basierte Aufloesung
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
