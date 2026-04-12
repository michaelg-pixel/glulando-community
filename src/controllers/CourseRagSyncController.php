<?php
/**
 * CourseRagSyncController v1.0
 * POST /api/v1/admin/courses/{id}/rag-sync
 * Ingestiert alle vorhandenen Transkripte eines Kurses in RAG (rag_ingested=0)
 * POST /api/v1/admin/courses/{id}/pending-transcripts
 * Gibt alle Lektionen ohne Transkript zurueck (fuer Frontend-Queue)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\RagService;

class CourseRagSyncController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // POST /api/v1/admin/courses/{id}/rag-sync
    public function ragSync(array $params): void
    {
        $user     = $this->getAuthUser();
        $courseId = (int) ($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id, title, webapp_id FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $GLOBALS['webapp_id'] ?? 0]
        );
        if (!$course) {
            Response::error('Kurs nicht gefunden.', 404);
            return;
        }

        $videos = $this->db->query(
            "SELECT id, title, transcript FROM course_videos
             WHERE course_id = ? AND (rag_ingested = 0 OR rag_ingested IS NULL)
               AND transcript IS NOT NULL AND transcript != ''",
            [$courseId]
        );

        if (empty($videos)) {
            Response::success(['synced' => 0, 'skipped' => 0], 'Alle Transkripte bereits in KI-Wissen gespeichert.');
            return;
        }

        $rag     = new RagService();
        $synced  = 0;
        $failed  = 0;
        $details = [];

        foreach ($videos as $v) {
            try {
                $text  = "[KURS-TRANSKRIPT]\nKurs: {$course->title}\nLektion: {$v->title}\n\n"
                       . mb_substr($v->transcript, 0, 60000);
                $title = "Transkript: {$course->title} \xe2\x80\x94 {$v->title}";
                $rag->ingestText((int) $course->webapp_id, $title, $text);
                $this->db->execute("UPDATE course_videos SET rag_ingested = 1 WHERE id = ?", [$v->id]);
                $synced++;
                $details[] = ['id' => $v->id, 'title' => $v->title, 'status' => 'ok'];
            } catch (\Exception $e) {
                $failed++;
                error_log("CourseRagSync: video {$v->id}: " . $e->getMessage());
                $details[] = ['id' => $v->id, 'title' => $v->title, 'status' => 'error'];
            }
        }

        Response::success([
            'synced'  => $synced,
            'failed'  => $failed,
            'details' => $details,
        ], "{$synced} Transkripte in KI-Wissen gespeichert.");
    }

    // GET /api/v1/admin/courses/{id}/pending-transcripts
    // Gibt Videos ohne Transkript zurueck (fuer Frontend-Transcribe-Queue)
    public function pendingTranscripts(array $params): void
    {
        $this->getAuthUser();
        $courseId = (int) ($params['id'] ?? 0);

        $course = $this->db->queryOne(
            "SELECT id, webapp_id FROM courses WHERE id = ? AND webapp_id = ?",
            [$courseId, $GLOBALS['webapp_id'] ?? 0]
        );
        if (!$course) {
            Response::error('Kurs nicht gefunden.', 404);
            return;
        }

        $pending = $this->db->query(
            "SELECT id, title, video_url,
                    (transcript IS NOT NULL AND transcript != '') as has_transcript,
                    rag_ingested
             FROM course_videos
             WHERE course_id = ? AND video_url IS NOT NULL AND video_url != ''
             ORDER BY sort_order ASC",
            [$courseId]
        );

        Response::success(['videos' => $pending ?? []]);
    }

    private function getAuthUser(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
