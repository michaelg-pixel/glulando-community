<?php
/**
 * glulando.de — VideoPlayerController v1.7
 * v1.7: FIX Router v2.3 — alle Methoden nutzen array $params (vorher: string $id)
 *       Behebt 500-Fehler bei /member/video/{id}/subtitle, watch-progress,
 *       webinar/{id}/config, webinar/{id}/progress, toggleSubtitles.
 *       Konsistent mit feedbackPrompt/storeFeedback (bereits array-basiert).
 * v1.6: + feedbackPrompt + storeFeedback (Invisible Form)
 * v1.5: FIX toggleSubtitles — Existence-Check vor UPDATE
 * v1.4: + subtitles_enabled in getSubtitle + toggleSubtitles (Admin)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\VideoWatchBilling;
use Glulando\Services\VideoFeedbackService;

class VideoPlayerController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /api/v1/member/watch-progress/{video_id} */
    public function getProgress(array $params = []): void
    {
        $user    = $this->getAuthUser();
        $videoId = (int) ($params['video_id'] ?? 0);
        $row     = $this->db->queryOne(
            "SELECT progress_seconds, completed FROM course_progress WHERE user_id = ? AND video_id = ? LIMIT 1",
            [$user->sub, $videoId]
        );
        Response::success([
            'last_second' => $row ? (int) $row->progress_seconds : 0,
            'completed'   => $row ? (bool) $row->completed : false,
        ]);
    }

    /** GET /api/v1/member/video/{id}/subtitle */
    public function getSubtitle(array $params = []): void
    {
        $this->getAuthUser();
        $vid = (int) ($params['id'] ?? 0);
        if (!$vid) { Response::error('video_id fehlt', 422); return; }

        $row = $this->db->queryOne(
            "SELECT subtitle_vtt_url, subtitles_enabled, transcript, title FROM course_videos WHERE id = ?",
            [$vid]
        );
        if (!$row) { Response::error('Video nicht gefunden', 404); return; }

        Response::success([
            'vtt_url'           => $row->subtitle_vtt_url ?? null,
            'has_vtt'           => !empty($row->subtitle_vtt_url),
            'subtitles_enabled' => (bool) ($row->subtitles_enabled ?? 1),
            'transcript'        => $row->transcript ? mb_substr($row->transcript, 0, 4000) : null,
            'title'             => $row->title ?? '',
        ]);
    }

    /** PATCH /api/v1/admin/courses/videos/{id}/subtitles */
    public function toggleSubtitles(array $params = []): void
    {
        $user  = $this->getAuthUser();
        $this->requireAdmin($user);
        $vid   = (int) ($params['id'] ?? 0);
        $input = $this->getJson();

        if (!$vid) { Response::error('video_id fehlt', 422); return; }
        $enabled = isset($input['enabled']) ? (int) (bool) $input['enabled'] : null;
        if ($enabled === null) { Response::error('enabled (true/false) erforderlich.', 422); return; }

        $exists = $this->db->queryOne("SELECT id FROM course_videos WHERE id = ?", [$vid]);
        if (!$exists) { Response::error('Video nicht gefunden.', 404); return; }

        $this->db->execute("UPDATE course_videos SET subtitles_enabled = ? WHERE id = ?", [$enabled, $vid]);

        Response::success([
            'video_id' => $vid, 'subtitles_enabled' => (bool) $enabled,
        ], $enabled ? 'Untertitel aktiviert.' : 'Untertitel deaktiviert.');
    }

    /** POST /api/v1/member/watch-progress */
    public function saveProgress(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $input  = $this->getJson();
        $webapp = $this->getWebapp($user);
        $courseId = (int) ($input['course_id'] ?? 0);
        $videoId  = (int) ($input['video_id'] ?? 0);
        $seconds  = (int) ($input['last_second'] ?? 0);
        if (!$videoId) { Response::error('video_id fehlt', 422); return; }
        $this->db->execute(
            "INSERT INTO course_progress (user_id, course_id, video_id, progress_seconds, completed, updated_at)
             VALUES (?, ?, ?, ?, 0, NOW())
             ON DUPLICATE KEY UPDATE progress_seconds = ?, updated_at = NOW()",
            [$user->sub, $courseId, $videoId, $seconds, $seconds]
        );
        $billing = VideoWatchBilling::chargeIfNeeded((int) $webapp->id, (int) $user->sub, (string) $videoId, $courseId);
        Response::success(['saved' => true, 'billing' => $billing]);
    }

    /** POST /api/v1/agent/video-complete */
    public function videoComplete(array $params = []): void
    {
        $user   = $this->getAuthUser();
        $input  = $this->getJson();
        $webapp = $this->getWebapp($user);
        $videoId  = (int) ($input['video_id'] ?? 0);
        $courseId = (int) ($input['course_id'] ?? 0);
        if (!$videoId) { Response::error('video_id fehlt', 422); return; }
        $this->db->execute(
            "INSERT INTO course_progress (user_id, course_id, video_id, progress_seconds, completed, completed_at, updated_at)
             VALUES (?, ?, ?, 0, 1, NOW(), NOW())
             ON DUPLICATE KEY UPDATE completed = 1, completed_at = IF(completed = 0, NOW(), completed_at), updated_at = NOW()",
            [$user->sub, $courseId, $videoId]
        );
        $this->db->insert(
            "INSERT INTO gamification_points (user_id, webapp_id, points, type, reason, reference_type, reference_id)
             VALUES (?, ?, 10, 'earn', 'Video abgeschlossen', 'video_complete', ?)",
            [$user->sub, $webapp->id, $videoId]
        );
        Response::success(['completed' => true, 'xp_earned' => 10]);
    }

    /** GET /api/v1/member/video-feedback/prompt/{videoId} — Invisible Form Frage */
    public function feedbackPrompt(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebapp($user);
        $videoId = (int) ($params['videoId'] ?? 0);
        if (!$videoId) { Response::error('videoId fehlt.', 422); return; }

        // Bereits Feedback gegeben?
        $existing = $this->db->queryOne(
            "SELECT id FROM video_feedback WHERE user_id = ? AND video_id = ?",
            [$user->sub, $videoId]
        );
        if ($existing) {
            Response::success(['already_given' => true, 'question' => null]);
            return;
        }

        $svc = new VideoFeedbackService();
        $result = $svc->getFeedbackPrompt((int) $webapp->id, $videoId);
        Response::success(['already_given' => false, 'question' => $result['question']]);
    }

    /** POST /api/v1/member/video-feedback — Feedback speichern */
    public function storeFeedback(array $params = []): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebapp($user);
        $input = $this->getJson();
        $svc = new VideoFeedbackService();
        $id = $svc->storeFeedback((int) $webapp->id, (int) $user->sub, $input);
        Response::success(['feedback_id' => $id], 'Danke f\u00fcr dein Feedback!');
    }

    /** GET /api/v1/member/webinar/{id}/config */
    public function webinarConfig(array $params = []): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebapp($user);
        $webinarId = (int) ($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT * FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden', 404); return; }
        $chats = $this->db->query("SELECT name, message, show_at_second FROM webinar_fake_chats WHERE webinar_id = ? AND webapp_id = ? ORDER BY show_at_second ASC", [$webinarId, $webapp->id]);
        $seatsLeft = null;
        if ($w->seats_display !== null) $seatsLeft = (int) $w->seats_display;
        elseif ($w->seats_total !== null) $seatsLeft = max(0, (int) $w->seats_total - (int) $w->seats_sold);
        $prog = $this->db->queryOne("SELECT last_second FROM webinar_watch_progress WHERE webinar_id = ? AND member_id = ?", [$webinarId, $user->sub]);
        Response::success([
            'title' => $w->title, 'video_url' => $w->video_url,
            'fake_viewer_count' => (int) ($w->fake_viewer_count ?? 0), 'fake_viewer_growth' => (float) ($w->fake_viewer_growth ?? 0.1),
            'cta_reveal_at_second' => (int) ($w->cta_timestamp ?? 0), 'cta_text' => $w->cta_text ?? '',
            'cta_button_text' => $w->cta_button_text ?? 'Jetzt sichern', 'cta_url' => $w->cta_url ?? '',
            'countdown_expires_at' => $w->countdown_expires_at, 'scarcity_text' => $w->scarcity_text ?? '',
            'scarcity_at_second' => $w->scarcity_at_second ? (int) $w->scarcity_at_second : null,
            'seats_total' => $w->seats_total ? (int) $w->seats_total : null, 'seats_left' => $seatsLeft,
            'last_second' => $prog ? (int) $prog->last_second : 0,
            'fake_chats' => array_map(fn($c) => ['name' => $c->name, 'message' => $c->message, 'show_at_second' => (int) $c->show_at_second], $chats),
        ]);
    }

    /** POST /api/v1/member/webinar-expired */
    public function webinarExpired(array $params = []): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebapp($user); $input = $this->getJson(); $webinarId = (int) ($input['webinar_id'] ?? 0);
        $this->db->execute("INSERT INTO webinar_watch_progress (webinar_id, member_id, webapp_id, completed, updated_at) VALUES (?, ?, ?, 1, NOW()) ON DUPLICATE KEY UPDATE completed = 1, updated_at = NOW()", [$webinarId, $user->sub, $webapp->id]);
        Response::success(['expired_logged' => true]);
    }

    /** POST /api/v1/member/webinar/{id}/progress */
    public function saveWebinarProgress(array $params = []): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebapp($user); $input = $this->getJson();
        $webinarId = (int) ($params['id'] ?? 0); $seconds = (int) ($input['last_second'] ?? 0);
        $this->db->execute("INSERT INTO webinar_watch_progress (webinar_id, member_id, webapp_id, last_second, updated_at) VALUES (?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE last_second = ?, updated_at = NOW()", [$webinarId, $user->sub, $webapp->id, $seconds, $seconds]);
        Response::success(['saved' => true]);
    }

    private function requireAdmin(object $user): void
    {
        $u = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        if (!$u || !in_array($u->role, ['admin', 'superadmin', 'customer_admin'])) { Response::error('Keine Berechtigung.', 403); exit; }
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function getWebapp(object $user): object
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) { $w = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$wid]); if ($w) return $w; }
        $w = $this->db->queryOne("SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('WebApp nicht gefunden', 404); exit; }
        return $w;
    }

    private function getJson(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
