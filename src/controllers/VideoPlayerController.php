<?php
/**
 * glulando.de — VideoPlayerController
 * Kurs-Fortschritt (Smart Resume) + Webinar-Player-Config
 * v1.0 — März 2026
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class VideoPlayerController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── KURS: Watch Progress ────────────────────────────────

    /**
     * GET /api/v1/member/watch-progress/{video_id}
     * Gibt letzten Fortschritt zurück (für Smart Resume)
     */
    public function getProgress(string $videoId = ''): void
    {
        $user    = $this->getAuthUser();
        $videoId = (int) $videoId;

        $row = $this->db->queryOne(
            "SELECT progress_seconds, completed FROM course_progress
             WHERE user_id = ? AND video_id = ? LIMIT 1",
            [$user->sub, $videoId]
        );

        Response::success([
            'last_second' => $row ? (int) $row->progress_seconds : 0,
            'completed'   => $row ? (bool) $row->completed : false,
        ]);
    }

    /**
     * POST /api/v1/member/watch-progress
     * Speichert Fortschritt (alle 5 Sek. via timeupdate)
     */
    public function saveProgress(): void
    {
        $user  = $this->getAuthUser();
        $input = $this->getJson();

        $courseId = (int) ($input['course_id'] ?? 0);
        $videoId  = (int) ($input['video_id'] ?? 0);
        $seconds  = (int) ($input['last_second'] ?? 0);
        $webapp   = $this->getWebapp($user);

        if (!$videoId) { Response::error('video_id fehlt', 422); }

        $this->db->execute(
            "INSERT INTO course_progress (user_id, course_id, video_id, webapp_id, progress_seconds, completed, updated_at)
             VALUES (?, ?, ?, ?, ?, 0, NOW())
             ON DUPLICATE KEY UPDATE progress_seconds = ?, updated_at = NOW()",
            [$user->sub, $courseId, $videoId, $webapp->id, $seconds, $seconds]
        );

        Response::success(['saved' => true]);
    }

    /**
     * POST /api/v1/agent/video-complete
     * Video abgeschlossen — Gamification + Notification
     */
    public function videoComplete(): void
    {
        $user  = $this->getAuthUser();
        $input = $this->getJson();
        $videoId  = (int) ($input['video_id'] ?? 0);
        $courseId = (int) ($input['course_id'] ?? 0);
        $webapp   = $this->getWebapp($user);

        if (!$videoId) { Response::error('video_id fehlt', 422); }

        // Als abgeschlossen markieren
        $this->db->execute(
            "INSERT INTO course_progress (user_id, course_id, video_id, webapp_id, progress_seconds, completed, completed_at, updated_at)
             VALUES (?, ?, ?, ?, 0, 1, NOW(), NOW())
             ON DUPLICATE KEY UPDATE completed = 1, completed_at = IF(completed = 0, NOW(), completed_at), updated_at = NOW()",
            [$user->sub, $courseId, $videoId, $webapp->id]
        );

        // XP vergeben
        $this->db->execute(
            "INSERT INTO gamification_points (user_id, webapp_id, action, points, reference_id, created_at)
             VALUES (?, ?, 'video_complete', 10, ?, NOW())",
            [$user->sub, $webapp->id, $videoId]
        );

        Response::success(['completed' => true, 'xp_earned' => 10]);
    }

    // ─── WEBINAR: Config + Expired ───────────────────────────

    /**
     * GET /api/v1/member/webinar/{id}/config
     * Gibt alle Player-Parameter: CTA, Countdown, Fake-Chats, Seats
     */
    public function webinarConfig(string $id = ''): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebapp($user);
        $webinarId = (int) $id;

        $w = $this->db->queryOne(
            "SELECT * FROM webinars WHERE id = ? AND webapp_id = ?",
            [$webinarId, $webapp->id]
        );
        if (!$w) { Response::error('Webinar nicht gefunden', 404); }

        // Fake Chats laden
        $chats = $this->db->query(
            "SELECT name, message, show_at_second FROM webinar_fake_chats
             WHERE webinar_id = ? AND webapp_id = ? ORDER BY show_at_second ASC",
            [$webinarId, $webapp->id]
        );

        // Plätze berechnen
        $seatsLeft = null;
        if ($w->seats_display !== null) {
            $seatsLeft = (int) $w->seats_display;
        } elseif ($w->seats_total !== null) {
            $seatsLeft = max(0, (int) $w->seats_total - (int) $w->seats_sold);
        }

        // Watch-Progress des Members
        $prog = $this->db->queryOne(
            "SELECT last_second FROM webinar_watch_progress WHERE webinar_id = ? AND member_id = ?",
            [$webinarId, $user->sub]
        );

        Response::success([
            'title'                => $w->title,
            'video_url'            => $w->video_url,
            'fake_viewer_count'    => (int) ($w->fake_viewer_count ?? 0),
            'fake_viewer_growth'   => (float) ($w->fake_viewer_growth ?? 0.1),
            'cta_reveal_at_second' => (int) ($w->cta_timestamp ?? 0),
            'cta_text'             => $w->cta_text ?? '',
            'cta_button_text'      => $w->cta_button_text ?? 'Jetzt sichern',
            'cta_url'              => $w->cta_url ?? '',
            'countdown_expires_at' => $w->countdown_expires_at,
            'scarcity_text'        => $w->scarcity_text ?? '',
            'scarcity_at_second'   => $w->scarcity_at_second ? (int) $w->scarcity_at_second : null,
            'seats_total'          => $w->seats_total ? (int) $w->seats_total : null,
            'seats_left'           => $seatsLeft,
            'last_second'          => $prog ? (int) $prog->last_second : 0,
            'fake_chats'           => array_map(fn($c) => [
                'name'           => $c->name,
                'message'        => $c->message,
                'show_at_second' => (int) $c->show_at_second,
            ], $chats),
        ]);
    }

    /**
     * POST /api/v1/member/webinar-expired
     * Countdown abgelaufen — serverseitig protokollieren
     */
    public function webinarExpired(): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebapp($user);
        $input     = $this->getJson();
        $webinarId = (int) ($input['webinar_id'] ?? 0);

        // Fortschritt auf "completed" setzen
        $this->db->execute(
            "INSERT INTO webinar_watch_progress (webinar_id, member_id, webapp_id, completed, updated_at)
             VALUES (?, ?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE completed = 1, updated_at = NOW()",
            [$webinarId, $user->sub, $webapp->id]
        );

        Response::success(['expired_logged' => true]);
    }

    /**
     * POST /api/v1/member/webinar/{id}/progress
     * Webinar-Fortschritt speichern
     */
    public function saveWebinarProgress(string $id = ''): void
    {
        $user      = $this->getAuthUser();
        $webapp    = $this->getWebapp($user);
        $input     = $this->getJson();
        $webinarId = (int) $id;
        $seconds   = (int) ($input['last_second'] ?? 0);

        $this->db->execute(
            "INSERT INTO webinar_watch_progress (webinar_id, member_id, webapp_id, last_second, updated_at)
             VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE last_second = ?, updated_at = NOW()",
            [$webinarId, $user->sub, $webapp->id, $seconds, $seconds]
        );

        Response::success(['saved' => true]);
    }

    // ─── Helpers ─────────────────────────────────────────────

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebapp(object $user): object
    {
        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('WebApp nicht gefunden', 404); exit; }
        return $w;
    }

    private function getJson(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
