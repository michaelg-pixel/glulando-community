<?php
/**
 * CourseSearchController v1.1
 * v1.1: + Kapitelmarken + Quiz-Generierung Endpoints
 * v1.0: Transkript-Suche
 *
 * POST /courses/search-content      — Freitext-Suche in Transkripten
 * GET  /courses/{id}/chapters/{vid}  — Kapitelmarken laden/generieren
 * POST /courses/{id}/generate-quiz   — Quiz aus Transkript generieren
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseTranscriptSearchService;
use Glulando\Services\CourseChapterService;
use Glulando\Services\CourseQuizGeneratorService;

class CourseSearchController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /courses/search-content
     */
    public function searchContent(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $query = trim($input['query'] ?? '');
        if (empty($query) || mb_strlen($query) < 2) {
            Response::error('Suchbegriff muss mindestens 2 Zeichen lang sein.', 422); return;
        }

        $courseId = !empty($input['course_id']) ? (int) $input['course_id'] : null;
        $limit = min(10, max(1, (int) ($input['limit'] ?? 5)));

        $service = new CourseTranscriptSearchService();
        $results = $service->search((int) $webapp->id, $query, $courseId, $limit);

        foreach ($results as &$r) {
            $r['deep_link'] = "/courses/{$r['course_id']}?video={$r['video_id']}&t={$r['timestamp_seconds']}";
        }
        unset($r);

        Response::success([
            'query' => $query,
            'results' => $results,
            'count' => count($results),
            'hint' => empty($results) ? 'Zu diesem Thema wurde in den Kursen nichts gefunden.' : null,
        ]);
    }

    /**
     * GET /courses/{id}/chapters/{videoId}
     * Kapitelmarken fuer ein Video laden/generieren.
     */
    public function chapters(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['id'] ?? 0);
        $videoId = $params['videoId'] ?? '';

        if (!$courseId || empty($videoId)) {
            Response::error('courseId und videoId erforderlich.', 422); return;
        }

        $service = new CourseChapterService();
        $chapters = $service->getChapters((int) $webapp->id, $courseId, $videoId);

        Response::success([
            'course_id' => $courseId,
            'video_id' => $videoId,
            'chapters' => $chapters,
            'count' => count($chapters),
        ]);
    }

    /**
     * POST /courses/{id}/generate-quiz
     * Quiz fuer eine Lektion aus Transkript generieren.
     * Body: { "video_id": "v0", "question_count": 5 }
     */
    public function generateQuiz(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $courseId = (int) ($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $videoId = $input['video_id'] ?? '';
        $questionCount = (int) ($input['question_count'] ?? 5);

        if (!$courseId || empty($videoId)) {
            Response::error('courseId und video_id erforderlich.', 422); return;
        }

        // Pruefen ob Admin
        $userRole = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = in_array($userRole->role ?? '', ['admin', 'superadmin']);

        // Transkript laden
        $course = $this->db->queryOne("SELECT video_ids, title FROM courses WHERE id = ? AND webapp_id = ?", [$courseId, $webapp->id]);
        if (!$course) { Response::error('Kurs nicht gefunden.', 404); return; }

        $videos = json_decode($course->video_ids ?? '[]', true) ?: [];
        $transcript = '';
        $lessonTitle = '';
        foreach ($videos as $i => $v) {
            if (!is_array($v)) continue;
            $vid = $v['id'] ?? "v{$i}";
            if ($vid === $videoId) {
                $transcript = $v['transcript'] ?? '';
                $lessonTitle = $v['title'] ?? "Lektion " . ($i + 1);
                break;
            }
        }

        if (empty($transcript)) {
            Response::error('Kein Transkript fuer diese Lektion vorhanden.', 422); return;
        }

        $service = new CourseQuizGeneratorService();
        $result = $service->generateFromTranscript(
            (int) $webapp->id, $courseId, $videoId,
            $lessonTitle, $transcript, $questionCount
        );

        if (!$result) {
            Response::error('Quiz konnte nicht generiert werden.', 500); return;
        }

        Response::success($result, 'Quiz erstellt!');
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if ($webappId) {
            $webapp = $this->db->queryOne("SELECT id, tenant_id FROM webapps WHERE id = ? AND status = 'active'", [$webappId]);
            if ($webapp) return $webapp;
        }
        $webapp = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$webapp) { Response::error('Keine aktive WebApp.', 404); exit; }
        return $webapp;
    }
}
