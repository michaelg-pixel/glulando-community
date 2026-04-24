<?php
/**
 * glulando.de — Scheduled Post Controller v2.5
 * v2.5: Toleranz-Fenster fuer scheduled_at auf 2h (Timezone-Drift Browser<->Server)
 *         + sprechendere Fehlermeldung mit Soll/Ist-Zeit
 * v2.4: + image_url separate Spalte (Bild+Video gleichzeitig)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ScheduledPostController
{
    private Database $db;
    private const VALID_LINKED = ['course','webinar','vsl','coaching'];
    private const LINKED_TABLES = ['course'=>'courses','webinar'=>'webinars','vsl'=>'vsls','coaching'=>'coaching_sessions'];
    /* v2.5: 2h Toleranz — deckt alle gaengigen TZ-Offsets + DST-Drift ab.
             Worst-Case: Post wird sofort veroeffentlicht statt Fehler. */
    private const PAST_TOLERANCE_SEC = 7200;

    public function __construct() { $this->db = Database::getInstance(); }

    public function index(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $month = $_GET['month'] ?? date('Y-m');
        $start = $month . '-01 00:00:00';
        $end = date('Y-m-t 23:59:59', strtotime($start));

        $posts = $this->db->query(
            "SELECT sp.id, sp.content, sp.media_url, sp.media_type, sp.image_url, sp.status, sp.scheduled_at,
                    sp.published_post_id, sp.recurrence, sp.recurrence_end, sp.linked_type, sp.linked_id,
                    CASE
                        WHEN sp.linked_type = 'course' THEN (SELECT title FROM courses WHERE id = sp.linked_id LIMIT 1)
                        WHEN sp.linked_type = 'webinar' THEN (SELECT title FROM webinars WHERE id = sp.linked_id LIMIT 1)
                        WHEN sp.linked_type = 'vsl' THEN (SELECT title FROM vsls WHERE id = sp.linked_id LIMIT 1)
                        WHEN sp.linked_type = 'coaching' THEN (SELECT title FROM coaching_sessions WHERE id = sp.linked_id LIMIT 1)
                        ELSE NULL
                    END as linked_name
             FROM scheduled_posts sp
             WHERE sp.webapp_id = ? AND sp.user_id = ? AND sp.scheduled_at BETWEEN ? AND ?
             ORDER BY sp.scheduled_at ASC",
            [$webapp->id, $user->sub, $start, $end]
        );

        $calendar = [];
        foreach ($posts as $p) {
            $day = substr($p->scheduled_at, 0, 10);
            $calendar[$day][] = [
                'id' => $p->id, 'content' => mb_substr($p->content, 0, 120),
                'full_content' => $p->content, 'media_url' => $p->media_url,
                'media_type' => $p->media_type, 'image_url' => $p->image_url ?? null,
                'status' => $p->status, 'scheduled_at' => $p->scheduled_at,
                'published_post_id' => $p->published_post_id,
                'recurrence' => $p->recurrence ?? 'none',
                'linked_type' => $p->linked_type ?? null,
                'linked_id' => $p->linked_id ?? null,
                'linked_name' => $p->linked_name ?? null,
            ];
        }
        Response::success(['calendar' => $calendar, 'month' => $month]);
    }

    public function store(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $content = trim($input['content'] ?? '');
        $scheduledAt = $input['scheduled_at'] ?? null;
        $status = in_array($input['status'] ?? '', ['draft','scheduled']) ? $input['status'] : 'scheduled';
        $recurrence = in_array($input['recurrence'] ?? '', ['none','daily','weekly','biweekly','monthly']) ? $input['recurrence'] : 'none';
        $recurrenceEnd = $input['recurrence_end'] ?? null;
        $linkedType = in_array($input['linked_type'] ?? '', self::VALID_LINKED) ? $input['linked_type'] : null;
        $linkedId = $linkedType ? ((int)($input['linked_id'] ?? 0) ?: null) : null;
        $imageUrl = $input['image_url'] ?? null;

        if (empty($content)) Response::error('Inhalt darf nicht leer sein.', 422);
        if (mb_strlen($content) > 5000) Response::error('Max 5000 Zeichen.', 422);
        if (!$scheduledAt) Response::error('Datum erforderlich.', 422);
        $ts = strtotime($scheduledAt);
        if (!$ts) Response::error('Ungueltiges Datumsformat.', 422);
        /* v2.5: Toleranz erweitert — TZ-Drift bedingte Rueckweisungen beheben.
                 Posts in der leichten Vergangenheit werden beim naechsten Cron sofort published. */
        if ($ts < time() - self::PAST_TOLERANCE_SEC) {
            Response::error(
                sprintf('Geplante Zeit liegt zu weit in der Vergangenheit. (Jetzt: %s, geplant: %s)',
                    date('d.m.Y H:i', time()), date('d.m.Y H:i', $ts)),
                422
            );
        }

        if ($linkedType && $linkedId) {
            $table = self::LINKED_TABLES[$linkedType] ?? null;
            if ($table) {
                $exists = $this->db->queryOne("SELECT id FROM {$table} WHERE id = ? AND webapp_id = ?", [$linkedId, $webapp->id]);
                if (!$exists) { $linkedType = null; $linkedId = null; }
            }
        }

        $parentId = $this->db->insert(
            "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, image_url, status, scheduled_at, recurrence, recurrence_end, linked_type, linked_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$webapp->id, $user->sub, $content, $input['media_url'] ?? null, $input['media_type'] ?? null, $imageUrl, $status, date('Y-m-d H:i:s', $ts), $recurrence, $recurrenceEnd, $linkedType, $linkedId]
        );

        if ($recurrence !== 'none') {
            $this->generateRecurring($webapp->id, $user->sub, $parentId, $content, $input['media_url'] ?? null, $input['media_type'] ?? null, $imageUrl, $status, $ts, $recurrence, $recurrenceEnd, $linkedType, $linkedId);
        }
        Response::success(['id' => $parentId], 'Post geplant.', 201);
    }

    private function generateRecurring(int $wid, int $uid, int $parentId, string $content, ?string $mediaUrl, ?string $mediaType, ?string $imageUrl, string $status, int $startTs, string $recurrence, ?string $endDate, ?string $linkedType = null, ?int $linkedId = null): void
    {
        $intervals = ['daily'=>'+1 day','weekly'=>'+1 week','biweekly'=>'+2 weeks','monthly'=>'+1 month'];
        $interval = $intervals[$recurrence] ?? null;
        if (!$interval) return;
        $maxEnd = $endDate ? strtotime($endDate) : strtotime('+12 weeks', $startTs);
        $current = strtotime($interval, $startTs);
        while ($current <= $maxEnd && $current <= strtotime('+6 months')) {
            $this->db->insert(
                "INSERT INTO scheduled_posts (webapp_id, user_id, content, media_url, media_type, image_url, status, scheduled_at, recurrence, recurrence_end, recurrence_parent_id, linked_type, linked_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$wid, $uid, $content, $mediaUrl, $mediaType, $imageUrl, $status, date('Y-m-d H:i:s', $current), $recurrence, $endDate, $parentId, $linkedType, $linkedId]
            );
            $current = strtotime($interval, $current);
        }
    }

    public function update(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $post = $this->db->queryOne("SELECT id, status FROM scheduled_posts WHERE id = ? AND webapp_id = ? AND user_id = ?", [$id, $webapp->id, $user->sub]);
        if (!$post) Response::error('Nicht gefunden.', 404);
        if ($post->status === 'published') Response::error('Bereits veroeffentlicht.', 422);
        $sets = []; $vals = [];
        if (isset($input['content'])) { $sets[] = 'content = ?'; $vals[] = trim($input['content']); }
        /* v2.5: Gleiche Toleranz wie in store() — sonst "still ignored" was Verwirrung stiftet */
        if (isset($input['scheduled_at'])) {
            $ts = strtotime($input['scheduled_at']);
            if ($ts && $ts >= time() - self::PAST_TOLERANCE_SEC) {
                $sets[] = 'scheduled_at = ?'; $vals[] = date('Y-m-d H:i:s', $ts);
            }
        }
        if (isset($input['status']) && in_array($input['status'], ['draft', 'scheduled'])) { $sets[] = 'status = ?'; $vals[] = $input['status']; }
        if (isset($input['media_url'])) { $sets[] = 'media_url = ?'; $vals[] = $input['media_url']; $sets[] = 'media_type = ?'; $vals[] = $input['media_type'] ?? null; }
        if (array_key_exists('image_url', $input)) { $sets[] = 'image_url = ?'; $vals[] = $input['image_url']; }
        if (array_key_exists('linked_type', $input)) {
            $lt = in_array($input['linked_type'] ?? '', self::VALID_LINKED) ? $input['linked_type'] : null;
            $li = $lt ? ((int)($input['linked_id'] ?? 0) ?: null) : null;
            $sets[] = 'linked_type = ?'; $vals[] = $lt;
            $sets[] = 'linked_id = ?'; $vals[] = $li;
        }
        if (empty($sets)) Response::error('Nichts zu aktualisieren.', 422);
        $vals[] = $id;
        $this->db->execute("UPDATE scheduled_posts SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert.');
    }

    public function destroy(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $post = $this->db->queryOne("SELECT id, status FROM scheduled_posts WHERE id = ? AND webapp_id = ? AND user_id = ?", [$id, $webapp->id, $user->sub]);
        if (!$post) Response::error('Nicht gefunden.', 404);
        if ($post->status === 'published') Response::error('Bereits veroeffentlicht.', 422);
        $this->db->execute("DELETE FROM scheduled_posts WHERE recurrence_parent_id = ? AND status != 'published'", [$id]);
        $this->db->execute("DELETE FROM scheduled_posts WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht.');
    }

    public function publishNow(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $sp = $this->db->queryOne("SELECT * FROM scheduled_posts WHERE id = ? AND webapp_id = ? AND user_id = ? AND status IN ('draft','scheduled')", [$id, $webapp->id, $user->sub]);
        if (!$sp) Response::error('Nicht gefunden oder bereits veroeffentlicht.', 404);

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_url, media_type, image_url, likes_count, comments_count, is_pinned, linked_type, linked_id, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, ?, ?, NOW())",
            [$webapp->id, $user->sub, $sp->content, $sp->media_url, $sp->media_type, $sp->image_url ?? null, $sp->linked_type, $sp->linked_id]
        );
        $this->db->execute("UPDATE scheduled_posts SET status = 'published', published_post_id = ? WHERE id = ?", [$postId, $id]);
        Response::success(['post_id' => $postId], 'Sofort veroeffentlicht.');
    }

    public function bestTime(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $rows = $this->db->query(
            "SELECT HOUR(p.created_at) as h, DAYOFWEEK(p.created_at) as dow, AVG(p.likes_count + p.comments_count) as engagement
             FROM posts p WHERE p.webapp_id = ? AND p.created_at > DATE_SUB(NOW(), INTERVAL 90 DAY)
             GROUP BY h, dow HAVING COUNT(*) >= 1 ORDER BY engagement DESC LIMIT 5", [$webapp->id]
        );
        $dayNames = ['','So','Mo','Di','Mi','Do','Fr','Sa'];
        $suggestions = [];
        foreach ($rows as $r) { $suggestions[] = ['day' => $dayNames[(int)$r->dow] ?? '?', 'hour' => str_pad((int)$r->h, 2, '0', STR_PAD_LEFT) . ':00', 'engagement' => round((float)$r->engagement, 1)]; }
        if (empty($suggestions)) { $suggestions = [['day'=>'Mo','hour'=>'09:00','engagement'=>0],['day'=>'Mi','hour'=>'12:00','engagement'=>0],['day'=>'Fr','hour'=>'18:00','engagement'=>0]]; }
        Response::success(['suggestions' => $suggestions]);
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(object $user): object { $w = Database::getInstance()->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine WebApp.', 404); exit; } return $w; }
}
