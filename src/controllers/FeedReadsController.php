<?php
/**
 * glulando.de — FeedReadsController v1.1 (06.08.2026)
 *
 * Zweck: Uebersicht in grossen Communities.
 *  1) Ungelesen-Zaehler pro Space (Badge in Space-Strip / Space-Liste)
 *  2) Feed-Sortierung: neu | beliebt | ungelesen
 *
 * v1.1 (06.08.2026): + PostVisibility-Filter in unread() und sorted().
 *   Beide Pfade lasen bisher ALLE Posts der Webapp. Userbezogene
 *   Workshop-Funnel-Posts (posts.visible_user_id) waeren dadurch
 *   a) im sortierten Feed jedes Members sichtbar gewesen und
 *   b) im Ungelesen-Badge mitgezaehlt worden — letzteres haette die
 *   Existenz fremder Funnel-Posts selbst dann verraten, wenn der Post
 *   nicht gerendert wird.
 *
 * Tabelle: community_reads (user_id, webapp_id, space_id, last_read_at)
 *          space_id = 0  -> Haupt-Feed (Community gesamt)
 *
 * Endpunkte (routes-member-spaces-ext.php):
 *   GET  /api/v1/feed-unread
 *   POST /api/v1/feed-read          {space_id}
 *   GET  /api/v1/feed-sorted        ?sort=&page=&limit=&space_id=
 *
 * Antwort-Shape von /feed-sorted ist identisch zu /feed
 * (posts[].author{id,name,avatar} + pagination.total_pages).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\PostVisibility;

class FeedReadsController
{
    /** Fallback-Fenster wenn der User einen Space noch nie geoeffnet hat */
    private const FALLBACK_DAYS = 14;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/feed-unread — Ungelesen-Zaehler pro Space + Haupt-Feed */
    public function unread(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }
        $uid = (int)$user->sub;

        $reads = [];
        try {
            $rows = $this->db->query(
                "SELECT space_id, last_read_at FROM community_reads
                 WHERE user_id = ? AND webapp_id = ?",
                [$uid, $wid]
            );
            foreach ($rows as $r) { $reads[(int)$r->space_id] = $r->last_read_at; }
        } catch (\Throwable $e) { $reads = []; }

        $fallback = date('Y-m-d H:i:s', strtotime('-' . self::FALLBACK_DAYS . ' days'));
        $since    = $reads ? min($fallback, min($reads)) : $fallback;

        try {
            // v1.1: Tabellenname als Alias — die Query nutzt keinen kurzen
            // Alias, `posts.visible_user_id` ist daher die korrekte Referenz.
            $posts = $this->db->query(
                "SELECT COALESCE(space_id, 0) AS sid, created_at
                 FROM posts
                 WHERE webapp_id = ? AND user_id <> ?
                   AND archived_at IS NULL
                   AND (moderation_status IS NULL OR moderation_status = 'approved')
                   AND " . PostVisibility::sql('posts') . "
                   AND created_at >= ? AND created_at <= NOW()",
                array_merge([$wid, $uid], PostVisibility::bind($uid), [$since])
            );
        } catch (\Throwable $e) { $posts = []; }

        $spaces = [];
        $total  = 0;
        foreach ($posts as $p) {
            $sid  = (int)$p->sid;
            $mark = $reads[$sid] ?? ($reads[0] ?? $fallback);
            if ($p->created_at <= $mark) continue;
            $spaces[$sid] = ($spaces[$sid] ?? 0) + 1;
            $total++;
        }

        $feed = $spaces[0] ?? 0;
        unset($spaces[0]);

        Response::success([
            'spaces' => (object)$spaces,
            'feed'   => $feed,
            'total'  => $total,
        ]);
    }

    /** POST /api/v1/feed-read — Space (oder Haupt-Feed) als gelesen markieren */
    public function markRead(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }
        $uid = (int)$user->sub;

        $body = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($body)) $body = [];
        $sid = (int)($body['space_id'] ?? $_POST['space_id'] ?? 0);
        if ($sid < 0) $sid = 0;

        try {
            $this->db->execute(
                "INSERT INTO community_reads (user_id, webapp_id, space_id, last_read_at)
                 VALUES (?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE last_read_at = NOW()",
                [$uid, $wid, $sid]
            );
        } catch (\Throwable $e) {
            Response::error('Speichern fehlgeschlagen.', 500); return;
        }

        Response::success(['space_id' => $sid, 'read' => true]);
    }

    /** GET /api/v1/feed-sorted — Feed sortiert (new | top | unread) */
    public function sorted(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        $wid  = (int)($GLOBALS['webapp_id'] ?? 0);
        if (!$user || !$wid) { Response::error('Nicht autorisiert.', 401); return; }
        $uid = (int)$user->sub;

        $sort  = strtolower((string)($_GET['sort'] ?? 'new'));
        $page  = max(1, (int)($_GET['page'] ?? 1));
        $limit = min(50, max(5, (int)($_GET['limit'] ?? 30)));
        $off   = ($page - 1) * $limit;
        $sid   = (isset($_GET['space_id']) && $_GET['space_id'] !== '') ? (int)$_GET['space_id'] : null;

        // v1.1: Sichtbarkeitsfilter steht direkt hinter webapp_id, damit die
        // Bind-Reihenfolge unabhaengig von den optionalen Zusatz-Bedingungen
        // (space_id, unread) stabil bleibt.
        $where = "p.webapp_id = ? AND " . PostVisibility::sql('p') . "
                  AND p.archived_at IS NULL
                  AND (p.moderation_status IS NULL OR p.moderation_status = 'approved')
                  AND p.created_at <= NOW()";
        $args  = array_merge([$wid], PostVisibility::bind($uid));

        if ($sid !== null) { $where .= " AND p.space_id = ?"; $args[] = $sid; }

        if ($sort === 'unread') {
            $where .= " AND p.created_at > ? AND p.user_id <> ?";
            $args[] = $this->readMark($uid, $wid, $sid ?? 0);
            $args[] = $uid;
            $order  = "p.created_at DESC";
        } elseif ($sort === 'top') {
            $where .= " AND p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
            $order  = "(p.likes_count * 2 + p.comments_count * 3) DESC, p.created_at DESC";
        } else {
            $order  = "p.is_pinned DESC, p.created_at DESC";
        }

        try {
            $cnt = $this->db->queryOne("SELECT COUNT(*) AS c FROM posts p WHERE {$where}", $args);
            $totalRows = $cnt ? (int)$cnt->c : 0;

            $rows = $this->db->query(
                "SELECT p.id, p.content, p.image_url, p.media_type, p.space_id,
                        p.likes_count, p.comments_count, p.is_pinned,
                        p.is_ai_generated, p.created_at,
                        u.id AS a_id, u.name AS a_name, u.avatar_url AS a_avatar
                 FROM posts p
                 LEFT JOIN users u ON u.id = p.user_id
                 WHERE {$where}
                 ORDER BY {$order}
                 LIMIT {$limit} OFFSET {$off}",
                $args
            );
        } catch (\Throwable $e) {
            Response::error('Feed konnte nicht geladen werden.', 500); return;
        }

        $posts = array_map(function ($r) {
            return [
                'id'              => (int)$r->id,
                'content'         => $r->content,
                'image_url'       => $r->image_url,
                'media_type'      => $r->media_type,
                'space_id'        => $r->space_id !== null ? (int)$r->space_id : null,
                'likes_count'     => (int)$r->likes_count,
                'comments_count'  => (int)$r->comments_count,
                'is_pinned'       => (int)$r->is_pinned,
                'is_ai_generated' => (int)$r->is_ai_generated,
                'created_at'      => $r->created_at,
                'author'          => [
                    'id'     => $r->a_id !== null ? (int)$r->a_id : null,
                    'name'   => $r->a_name ?: 'Mitglied',
                    'avatar' => $r->a_avatar,
                ],
            ];
        }, $rows);

        Response::success([
            'posts'      => $posts,
            'sort'       => $sort,
            'pagination' => [
                'page'        => $page,
                'limit'       => $limit,
                'total'       => $totalRows,
                'total_pages' => (int)max(1, ceil($totalRows / $limit)),
            ],
        ]);
    }

    /** Letzter Lese-Zeitpunkt (Space, sonst Community, sonst Fallback-Fenster) */
    private function readMark(int $uid, int $wid, int $sid): string
    {
        $fallback = date('Y-m-d H:i:s', strtotime('-' . self::FALLBACK_DAYS . ' days'));
        try {
            $r = $this->db->queryOne(
                "SELECT last_read_at FROM community_reads
                 WHERE user_id = ? AND webapp_id = ? AND space_id IN (?, 0)
                 ORDER BY space_id DESC LIMIT 1",
                [$uid, $wid, $sid]
            );
            if ($r && !empty($r->last_read_at)) return $r->last_read_at;
        } catch (\Throwable $e) {}
        return $fallback;
    }
}
