<?php
/**
 * DeepDiveController v1.0
 * Admin: CRUD f\u00fcr Vertiefungsinhalte pro Video-Timestamp
 * Member: Abruf verf\u00fcgbarer Deep Dives + Agent-Integration
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class DeepDiveController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /admin/deep-dives/{videoId} */
    public function adminList(array $params = []): void
    {
        $user = $this->authAdmin();
        $webapp = $this->getWebapp($user);
        $videoId = (int) ($params['videoId'] ?? 0);
        if (!$videoId) { Response::error('videoId fehlt.', 422); return; }

        $items = $this->db->query(
            "SELECT * FROM course_deep_dives
             WHERE webapp_id = ? AND video_id = ?
             ORDER BY timestamp_seconds ASC",
            [$webapp->id, $videoId]
        );

        Response::success(['deep_dives' => array_map(fn($d) => [
            'id' => (int) $d->id, 'video_id' => (int) $d->video_id,
            'timestamp_seconds' => (int) $d->timestamp_seconds,
            'title' => $d->title, 'content' => $d->content,
            'content_type' => $d->content_type, 'media_url' => $d->media_url,
            'active' => (bool) $d->active,
        ], $items)]);
    }

    /** POST /admin/deep-dives */
    public function adminCreate(array $params = []): void
    {
        $user = $this->authAdmin();
        $webapp = $this->getWebapp($user);
        $input = $this->json();

        $videoId = (int) ($input['video_id'] ?? 0);
        $title = mb_substr(trim($input['title'] ?? ''), 0, 255);
        $content = trim($input['content'] ?? '');
        $type = in_array($input['content_type'] ?? '', ['text','video_url','audio_url'])
            ? $input['content_type'] : 'text';
        $ts = (int) ($input['timestamp_seconds'] ?? 0);

        if (!$videoId || empty($title) || empty($content)) {
            Response::error('video_id, title und content erforderlich.', 422); return;
        }

        // Course-ID ermitteln
        $cv = $this->db->queryOne("SELECT course_id FROM course_videos WHERE id = ?", [$videoId]);

        $id = $this->db->insert(
            "INSERT INTO course_deep_dives
             (webapp_id, video_id, course_id, timestamp_seconds, title, content,
              content_type, media_url, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [$webapp->id, $videoId, $cv->course_id ?? 0, $ts, $title, $content,
             $type, $input['media_url'] ?? null, (int) ($input['sort_order'] ?? 0)]
        );

        Response::success(['id' => $id], 'Deep Dive erstellt.');
    }

    /** PUT /admin/deep-dives/{id} */
    public function adminUpdate(array $params = []): void
    {
        $user = $this->authAdmin();
        $webapp = $this->getWebapp($user);
        $id = (int) ($params['id'] ?? 0);
        $input = $this->json();

        if (!$id) { Response::error('ID fehlt.', 422); return; }

        $fields = [];
        $vals = [];
        foreach (['title','content','content_type','media_url'] as $f) {
            if (isset($input[$f])) { $fields[] = "$f = ?"; $vals[] = $input[$f]; }
        }
        if (isset($input['timestamp_seconds'])) {
            $fields[] = "timestamp_seconds = ?"; $vals[] = (int) $input['timestamp_seconds'];
        }
        if (isset($input['active'])) {
            $fields[] = "active = ?"; $vals[] = (int) (bool) $input['active'];
        }
        if (empty($fields)) { Response::error('Keine \u00c4nderungen.', 422); return; }

        $vals[] = $id; $vals[] = $webapp->id;
        $this->db->execute(
            "UPDATE course_deep_dives SET " . implode(', ', $fields) . " WHERE id = ? AND webapp_id = ?",
            $vals
        );
        Response::success(null, 'Deep Dive aktualisiert.');
    }

    /** DELETE /admin/deep-dives/{id} */
    public function adminDelete(array $params = []): void
    {
        $user = $this->authAdmin();
        $webapp = $this->getWebapp($user);
        $id = (int) ($params['id'] ?? 0);
        $this->db->execute(
            "DELETE FROM course_deep_dives WHERE id = ? AND webapp_id = ?",
            [$id, $webapp->id]
        );
        Response::success(null, 'Deep Dive gel\u00f6scht.');
    }

    /** GET /member/deep-dives/{videoId} — verf\u00fcgbare Deep Dives f\u00fcr Member */
    public function memberList(array $params = []): void
    {
        $user = $this->auth();
        $webapp = $this->getWebapp($user);
        $videoId = (int) ($params['videoId'] ?? 0);

        $items = $this->db->query(
            "SELECT id, timestamp_seconds, title, content_type,
                    SUBSTRING(content, 1, 150) AS preview
             FROM course_deep_dives
             WHERE webapp_id = ? AND video_id = ? AND active = 1
             ORDER BY timestamp_seconds ASC",
            [$webapp->id, $videoId]
        );

        Response::success(['deep_dives' => $items]);
    }

    /** GET /member/deep-dives/detail/{id} — Einzelnen Deep Dive laden */
    public function memberDetail(array $params = []): void
    {
        $user = $this->auth();
        $webapp = $this->getWebapp($user);
        $id = (int) ($params['id'] ?? 0);

        $dd = $this->db->queryOne(
            "SELECT * FROM course_deep_dives WHERE id = ? AND webapp_id = ? AND active = 1",
            [$id, $webapp->id]
        );
        if (!$dd) { Response::error('Deep Dive nicht gefunden.', 404); return; }

        Response::success([
            'id' => (int) $dd->id, 'title' => $dd->title, 'content' => $dd->content,
            'content_type' => $dd->content_type, 'media_url' => $dd->media_url,
            'timestamp_seconds' => (int) $dd->timestamp_seconds,
        ]);
    }

    // ─── Auth-Helpers ───────────────────────────────────
    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function authAdmin(): object
    {
        $u = $this->auth();
        $row = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$u->sub]);
        if (!$row || !in_array($row->role, ['admin','superadmin','customer_admin'])) {
            Response::error('Keine Berechtigung.', 403); exit;
        }
        return $u;
    }

    private function getWebapp(object $user): object
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) { $w = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status='active'", [$wid]); if ($w) return $w; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id=w.tenant_id WHERE u.id=? AND w.status='active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('WebApp nicht gefunden', 404); exit; }
        return $w;
    }

    private function json(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
