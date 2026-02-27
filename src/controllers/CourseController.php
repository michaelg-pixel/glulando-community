<?php
/**
 * glulando.de — Course Controller
 * Block 7: Video-Kurse — CRUD + Katalog + Fortschritt-Tracking.
 *
 * Endpunkte (User):
 * - GET    /courses                    → Kurs-Katalog (published, nach Access Level)
 * - GET    /courses/{id}               → Kurs-Detail mit Videos + eigenem Fortschritt
 * - POST   /courses/{id}/progress      → Video-Fortschritt speichern
 * - POST   /courses/{id}/complete      → Video als abgeschlossen markieren
 * - GET    /courses/my/progress        → Alle eigenen Fortschritte
 *
 * Endpunkte (Admin):
 * - POST   /admin/courses              → Kurs erstellen
 * - PATCH  /admin/courses/{id}         → Kurs bearbeiten
 * - DELETE /admin/courses/{id}         → Kurs löschen
 * - PATCH  /admin/courses/{id}/publish → Veröffentlichen/Zurückziehen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CourseController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── User-Endpunkte ─────────────────────────────────────

    /**
     * GET /api/v1/courses?status=published
     * Kurs-Katalog für Members.
     */
    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']);

        // Admins sehen alle, Members nur published + passenden access_level
        if ($isAdmin) {
            $courses = $this->db->query(
                "SELECT * FROM courses WHERE webapp_id = ? ORDER BY created_at DESC",
                [$webapp->id]
            );
        } else {
            $courses = $this->db->query(
                "SELECT * FROM courses WHERE webapp_id = ? AND status = 'published'
                 AND access_level IN ('free', 'member')
                 ORDER BY created_at DESC",
                [$webapp->id]
            );
        }

        // Fortschritt pro Kurs laden
        $items = [];
        foreach ($courses as $c) {
            $videoIds = json_decode($c->video_ids ?? '[]', true) ?: [];
            $totalVideos = count($videoIds);

            $completedCount = 0;
            if ($totalVideos > 0) {
                $completed = $this->db->queryOne(
                    "SELECT COUNT(*) as cnt FROM course_progress
                     WHERE user_id = ? AND course_id = ? AND completed = 1",
                    [$user->sub, $c->id]
                );
                $completedCount = (int) $completed->cnt;
            }

            $items[] = [
                'id'             => $c->id,
                'title'          => $c->title,
                'description'    => $c->description,
                'thumbnail_url'  => $c->thumbnail_url,
                'access_level'   => $c->access_level,
                'status'         => $c->status,
                'total_videos'   => $totalVideos,
                'completed'      => $completedCount,
                'progress_pct'   => $totalVideos > 0 ? round(($completedCount / $totalVideos) * 100) : 0,
                'created_at'     => $c->created_at,
            ];
        }

        Response::success([
            'courses' => $items,
            'count'   => count($items),
        ]);
    }

    /**
     * GET /api/v1/courses/{id}
     * Kurs-Detail mit Videos und eigenem Fortschritt pro Video.
     */
    public function show(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT * FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webapp->id]
        );

        if (!$course) {
            Response::error('Kurs nicht gefunden.', 404);
        }

        // Access-Check
        $userRecord = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRecord->role ?? '', ['admin', 'superadmin']);

        if (!$isAdmin && $course->status !== 'published') {
            Response::error('Kurs nicht verfügbar.', 403);
        }

        // Videos aus JSON
        $videoIds = json_decode($course->video_ids ?? '[]', true) ?: [];

        // Fortschritt pro Video laden
        $progressRows = $this->db->query(
            "SELECT video_id, progress_seconds, completed, completed_at
             FROM course_progress WHERE user_id = ? AND course_id = ?",
            [$user->sub, $courseId]
        );

        $progressMap = [];
        foreach ($progressRows as $p) {
            $progressMap[$p->video_id] = [
                'seconds'      => (int) $p->progress_seconds,
                'completed'    => (bool) $p->completed,
                'completed_at' => $p->completed_at,
            ];
        }

        // Videos mit Fortschritt anreichern
        $videos = [];
        foreach ($videoIds as $i => $video) {
            // video kann ein String (URL) oder ein Objekt sein
            $videoId = is_array($video) ? ($video['id'] ?? "v{$i}") : "v{$i}";
            $videoUrl = is_array($video) ? ($video['url'] ?? $video) : $video;
            $videoTitle = is_array($video) ? ($video['title'] ?? "Lektion " . ($i + 1)) : "Lektion " . ($i + 1);

            $progress = $progressMap[$videoId] ?? ['seconds' => 0, 'completed' => false, 'completed_at' => null];

            $videos[] = [
                'id'           => $videoId,
                'title'        => $videoTitle,
                'url'          => $videoUrl,
                'position'     => $i + 1,
                'progress'     => $progress,
            ];
        }

        $completedCount = count(array_filter($videos, fn($v) => $v['progress']['completed']));

        Response::success([
            'course' => [
                'id'            => $course->id,
                'title'         => $course->title,
                'description'   => $course->description,
                'thumbnail_url' => $course->thumbnail_url,
                'access_level'  => $course->access_level,
                'status'        => $course->status,
                'created_at'    => $course->created_at,
            ],
            'videos'       => $videos,
            'total_videos' => count($videos),
            'completed'    => $completedCount,
            'progress_pct' => count($videos) > 0 ? round(($completedCount / count($videos)) * 100) : 0,
        ]);
    }

    /**
     * POST /api/v1/courses/{id}/progress
     * Body: { "video_id": "v0", "seconds": 125 }
     */
    public function saveProgress(array $params): void
    {
        $user = $this->getAuthUser();
        $input = $this->getJsonInput();

        $courseId = (int) ($params['id'] ?? 0);
        $videoId = $input['video_id'] ?? '';
        $seconds = max(0, (int) ($input['seconds'] ?? 0));

        if (empty($videoId)) {
            Response::error('video_id ist erforderlich.', 422);
        }

        // Upsert
        $existing = $this->db->queryOne(
            "SELECT id FROM course_progress WHERE user_id = ? AND course_id = ? AND video_id = ?",
            [$user->sub, $courseId, $videoId]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE course_progress SET progress_seconds = ? WHERE id = ?",
                [$seconds, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO course_progress (user_id, course_id, video_id, progress_seconds, completed)
                 VALUES (?, ?, ?, ?, 0)",
                [$user->sub, $courseId, $videoId, $seconds]
            );
        }

        Response::success([
            'video_id' => $videoId,
            'seconds'  => $seconds,
        ], 'Fortschritt gespeichert.');
    }

    /**
     * POST /api/v1/courses/{id}/complete
     * Body: { "video_id": "v0" }
     */
    public function completeVideo(array $params): void
    {
        $user = $this->getAuthUser();
        $input = $this->getJsonInput();

        $courseId = (int) ($params['id'] ?? 0);
        $videoId = $input['video_id'] ?? '';

        if (empty($videoId)) {
            Response::error('video_id ist erforderlich.', 422);
        }

        $existing = $this->db->queryOne(
            "SELECT id FROM course_progress WHERE user_id = ? AND course_id = ? AND video_id = ?",
            [$user->sub, $courseId, $videoId]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE course_progress SET completed = 1, completed_at = NOW() WHERE id = ?",
                [$existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO course_progress (user_id, course_id, video_id, progress_seconds, completed, completed_at)
                 VALUES (?, ?, ?, 0, 1, NOW())",
                [$user->sub, $courseId, $videoId]
            );
        }

        // Gesamt-Fortschritt berechnen
        $course = $this->db->queryOne("SELECT video_ids FROM courses WHERE id = ?", [$courseId]);
        $totalVideos = count(json_decode($course->video_ids ?? '[]', true) ?: []);
        $completedCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND course_id = ? AND completed = 1",
            [$user->sub, $courseId]
        );

        $pct = $totalVideos > 0 ? round(((int) $completedCount->cnt / $totalVideos) * 100) : 0;
        $allDone = (int) $completedCount->cnt >= $totalVideos;

        Response::success([
            'video_id'     => $videoId,
            'completed'    => true,
            'progress_pct' => $pct,
            'course_done'  => $allDone,
        ], $allDone ? '🎉 Kurs abgeschlossen!' : 'Video abgeschlossen.');
    }

    /**
     * GET /api/v1/courses/my/progress
     * Alle Kurs-Fortschritte des Users.
     */
    public function myProgress(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $courses = $this->db->query(
            "SELECT c.id, c.title, c.thumbnail_url, c.video_ids,
                    COUNT(cp.id) as started_videos,
                    SUM(CASE WHEN cp.completed = 1 THEN 1 ELSE 0 END) as completed_videos
             FROM courses c
             LEFT JOIN course_progress cp ON cp.course_id = c.id AND cp.user_id = ?
             WHERE c.webapp_id = ? AND c.status = 'published'
             GROUP BY c.id
             HAVING started_videos > 0
             ORDER BY MAX(cp.completed_at) DESC",
            [$user->sub, $webapp->id]
        );

        $items = array_map(function ($c) {
            $totalVideos = count(json_decode($c->video_ids ?? '[]', true) ?: []);
            $completed = (int) $c->completed_videos;
            return [
                'course_id'     => $c->id,
                'title'         => $c->title,
                'thumbnail_url' => $c->thumbnail_url,
                'total_videos'  => $totalVideos,
                'completed'     => $completed,
                'progress_pct'  => $totalVideos > 0 ? round(($completed / $totalVideos) * 100) : 0,
            ];
        }, $courses);

        Response::success([
            'courses' => $items,
            'count'   => count($items),
        ]);
    }

    // ─── Admin-Endpunkte ────────────────────────────────────

    /**
     * POST /api/v1/admin/courses
     * Body: { "title": "...", "description": "...", "video_ids": [...], "access_level": "member" }
     */
    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $title = trim($input['title'] ?? '');
        if (empty($title)) {
            Response::error('Titel ist erforderlich.', 422);
        }

        $videoIds = $input['video_ids'] ?? [];
        if (!is_array($videoIds)) {
            $videoIds = [];
        }

        $courseId = $this->db->insert(
            "INSERT INTO courses (webapp_id, title, description, thumbnail_url, video_ids, access_level, status, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'draft', ?, NOW())",
            [
                $webapp->id,
                $title,
                $input['description'] ?? '',
                $input['thumbnail_url'] ?? null,
                json_encode($videoIds),
                $input['access_level'] ?? 'member',
                $user->sub,
            ]
        );

        Response::success([
            'id'     => $courseId,
            'title'  => $title,
            'status' => 'draft',
        ], 'Kurs erstellt (als Entwurf).', 201);
    }

    /**
     * PATCH /api/v1/admin/courses/{id}
     */
    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $courseId = (int) ($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webapp->id]
        );

        if (!$course) {
            Response::error('Kurs nicht gefunden.', 404);
        }

        $fields = [];
        $values = [];

        foreach (['title', 'description', 'thumbnail_url', 'access_level'] as $field) {
            if (isset($input[$field])) {
                $fields[] = "{$field} = ?";
                $values[] = $input[$field];
            }
        }

        if (isset($input['video_ids']) && is_array($input['video_ids'])) {
            $fields[] = "video_ids = ?";
            $values[] = json_encode($input['video_ids']);
        }

        if (empty($fields)) {
            Response::error('Keine Änderungen angegeben.', 422);
        }

        $values[] = $courseId;
        $this->db->execute(
            "UPDATE courses SET " . implode(', ', $fields) . " WHERE id = ?",
            $values
        );

        Response::success(null, 'Kurs aktualisiert.');
    }

    /**
     * DELETE /api/v1/admin/courses/{id}
     */
    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webapp->id]
        );

        if (!$course) {
            Response::error('Kurs nicht gefunden.', 404);
        }

        // Fortschritte löschen
        $this->db->execute("DELETE FROM course_progress WHERE course_id = ?", [$courseId]);
        $this->db->execute("DELETE FROM courses WHERE id = ?", [$courseId]);

        Response::success(null, 'Kurs gelöscht.');
    }

    /**
     * PATCH /api/v1/admin/courses/{id}/publish
     * Body: { "status": "published" } oder { "status": "draft" }
     */
    public function togglePublish(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $courseId = (int) ($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id, status FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $webapp->id]
        );

        if (!$course) {
            Response::error('Kurs nicht gefunden.', 404);
        }

        $newStatus = ($input['status'] ?? '') === 'published' ? 'published' : 'draft';

        $this->db->execute(
            "UPDATE courses SET status = ? WHERE id = ?",
            [$newStatus, $courseId]
        );

        Response::success([
            'status' => $newStatus,
        ], $newStatus === 'published' ? 'Kurs veröffentlicht.' : 'Kurs zurückgezogen.');
    }

    // ─── Helpers ────────────────────────────────────────────

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
