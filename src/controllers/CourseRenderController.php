<?php
/**
 * glulando.de — Course Render Controller v1.1
 * v1.1: FIX activeJob-Query ohne JSON_EXTRACT JOIN (Type-Mismatch + Performance)
 *       FIX duplicate-check ohne JSON_EXTRACT
 * v1.0: Initial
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

        $empty = (int)($this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_videos WHERE course_id = ? AND (video_url IS NULL OR video_url = '')",
            [$courseId]
        )->cnt ?? 0);

        $total = (int)($this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_videos WHERE course_id = ?",
            [$courseId]
        )->cnt ?? 0);

        $scripted = (int)($this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_slides WHERE course_id = ? AND webapp_id = ? AND tts_script IS NOT NULL AND tts_script != ''",
            [$courseId, $wid]
        )->cnt ?? 0);

        // v1.1: Erst job_id aus Slides holen, dann async_jobs direkt pruefen
        $activeJob = null;
        $jobIdRow = $this->db->queryOne(
            "SELECT DISTINCT job_id FROM course_slides WHERE course_id = ? AND webapp_id = ? AND job_id IS NOT NULL LIMIT 1",
            [$courseId, $wid]
        );
        if ($jobIdRow && $jobIdRow->job_id) {
            $activeJob = $this->db->queryOne(
                "SELECT id, status FROM async_jobs WHERE webapp_id = ? AND job_type = 'pptx_render' AND status IN ('pending','processing') AND payload LIKE ? LIMIT 1",
                [$wid, '%"parse_job_id":' . (int)$jobIdRow->job_id . '%']
            );
        }

        Response::success([
            'course_id'       => $courseId,
            'total_videos'    => $total,
            'empty_videos'    => $empty,
            'scripted_slides' => $scripted,
            'can_render'      => $empty > 0 && $scripted > 0,
            'active_job'      => $activeJob ? ['id' => (int)$activeJob->id, 'status' => $activeJob->status] : null,
        ]);
    }

    /**
     * POST /admin/courses/{id}/render-videos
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

        $slideInfo = $this->db->queryOne(
            "SELECT job_id, COUNT(*) as cnt FROM course_slides
             WHERE course_id = ? AND webapp_id = ? AND tts_script IS NOT NULL AND tts_script != ''
             GROUP BY job_id ORDER BY cnt DESC LIMIT 1",
            [$courseId, $wid]
        );
        if (!$slideInfo || !$slideInfo->job_id) {
            Response::error('Keine Slides mit Scripts gefunden.', 422);
            return;
        }

        $parseJobId = (int)$slideInfo->job_id;
        $slideCount = (int)$slideInfo->cnt;
        $voiceId = $input['voice_id'] ?? 'de-DE-Wavenet-A';
        $ttsProvider = $input['tts_provider'] ?? 'google';

        // v1.1: Duplicate-Check via LIKE statt JSON_EXTRACT
        $existing = $this->db->queryOne(
            "SELECT id FROM async_jobs WHERE webapp_id = ? AND job_type = 'pptx_render' AND status IN ('pending','processing') AND payload LIKE ?",
            [$wid, '%"parse_job_id":' . $parseJobId . '%']
        );
        if ($existing) {
            Response::error("Es l\u{00e4}uft bereits ein Rendering (Job #{$existing->id}).", 409);
            return;
        }

        // Failed Slides zuruecksetzen
        $this->db->execute(
            "UPDATE course_slides SET status = 'scripted', error_message = NULL
             WHERE course_id = ? AND webapp_id = ? AND status = 'failed'
             AND tts_script IS NOT NULL AND tts_script != ''",
            [$courseId, $wid]
        );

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
