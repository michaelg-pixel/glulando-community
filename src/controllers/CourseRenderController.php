<?php
/**
 * glulando.de — Course Render Controller v1.0
 * Erlaubt nachtraegliches Video-Rendering fuer Kurse,
 * die ohne Rendering erstellt wurden (z.B. "Spaeter" im Wizard).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CourseRenderController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * GET /admin/courses/{id}/render-status
     * Prueft ob ein Kurs ungerenderte Slides hat
     */
    public function renderStatus(array $params = []): void
    {
        $this->auth(); $wid = $this->wid();
        $courseId = (int)($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id, title FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        // Leere video_urls in course_videos zaehlen
        $empty = (int)($this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_videos WHERE course_id = ? AND (video_url IS NULL OR video_url = '')",
            [$courseId]
        )->cnt ?? 0);

        $total = (int)($this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_videos WHERE course_id = ?",
            [$courseId]
        )->cnt ?? 0);

        // Slides mit Scripts vorhanden?
        $scripted = (int)($this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_slides WHERE course_id = ? AND webapp_id = ? AND tts_script IS NOT NULL AND tts_script != ''",
            [$courseId, $wid]
        )->cnt ?? 0);

        // Laufender Render-Job?
        $activeJob = $this->db->queryOne(
            "SELECT aj.id, aj.status, aj.payload FROM async_jobs aj
             INNER JOIN course_slides cs ON cs.job_id = JSON_UNQUOTE(JSON_EXTRACT(aj.payload, '$.parse_job_id'))
             WHERE cs.course_id = ? AND aj.webapp_id = ? AND aj.job_type = 'pptx_render' AND aj.status IN ('pending','processing')
             LIMIT 1",
            [$courseId, $wid]
        );

        Response::success([
            'course_id'      => $courseId,
            'total_videos'   => $total,
            'empty_videos'   => $empty,
            'scripted_slides' => $scripted,
            'can_render'     => $empty > 0 && $scripted > 0,
            'active_job'     => $activeJob ? ['id' => (int)$activeJob->id, 'status' => $activeJob->status] : null,
        ]);
    }

    /**
     * POST /admin/courses/{id}/render-videos
     * Startet das Rendering fuer einen bestehenden Kurs
     */
    public function renderVideos(array $params = []): void
    {
        $user = $this->auth(); $wid = $this->wid();
        $courseId = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $course = $this->db->queryOne(
            "SELECT id, title FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        // Parse-Job der Slides finden
        $slideInfo = $this->db->queryOne(
            "SELECT job_id, COUNT(*) as cnt FROM course_slides
             WHERE course_id = ? AND webapp_id = ? AND tts_script IS NOT NULL AND tts_script != ''
             GROUP BY job_id ORDER BY cnt DESC LIMIT 1",
            [$courseId, $wid]
        );
        if (!$slideInfo || !$slideInfo->job_id) {
            Response::error('Keine Slides mit Scripts gefunden. Bitte zuerst Scripts generieren.', 422);
            return;
        }

        $parseJobId = (int)$slideInfo->job_id;
        $slideCount = (int)$slideInfo->cnt;
        $voiceId = $input['voice_id'] ?? 'de-DE-Wavenet-A';
        $ttsProvider = $input['tts_provider'] ?? 'google';

        // Pruefen ob bereits ein aktiver Job laeuft
        $existing = $this->db->queryOne(
            "SELECT id FROM async_jobs WHERE webapp_id = ? AND job_type = 'pptx_render' AND status IN ('pending','processing')
             AND JSON_UNQUOTE(JSON_EXTRACT(payload, '$.parse_job_id')) = ?",
            [$wid, (string)$parseJobId]
        );
        if ($existing) {
            Response::error('Es l\u{00e4}uft bereits ein Rendering f\u{00fc}r diesen Kurs.', 409);
            return;
        }

        // Slides auf scripted zuruecksetzen falls noetig (failed → scripted)
        $this->db->execute(
            "UPDATE course_slides SET status = 'scripted', error_message = NULL
             WHERE course_id = ? AND webapp_id = ? AND status = 'failed'
             AND tts_script IS NOT NULL AND tts_script != ''",
            [$courseId, $wid]
        );

        // Render-Job anlegen
        $jobId = $this->db->insert(
            "INSERT INTO async_jobs (webapp_id, user_id, job_type, payload, status, created_at) VALUES (?,?,'pptx_render',?,'pending',NOW())",
            [$wid, $user->sub, json_encode([
                'parse_job_id' => $parseJobId,
                'voice_id'     => $voiceId,
                'tts_provider' => $ttsProvider,
                'slide_count'  => $slideCount,
            ])]
        );

        // Worker im Hintergrund starten
        $workerScript = dirname(__DIR__, 2) . '/scripts/job-worker.php';
        if (file_exists($workerScript)) {
            exec(sprintf('/usr/bin/php8.5 %s >> /tmp/job-worker.log 2>&1 &', escapeshellarg($workerScript)));
        }

        Response::success([
            'render_job_id'    => (int)$jobId,
            'slides_to_render' => $slideCount,
            'tts_provider'     => $ttsProvider,
            'voice_id'         => $voiceId,
        ], "Rendering gestartet f\u{00fc}r {$slideCount} Slides.");
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }

    private function wid(): int
    {
        $w = $GLOBALS['webapp_id'] ?? 0;
        if (!$w) { Response::error('Keine WebApp.', 404); exit; }
        return (int)$w;
    }
}
