<?php
/**
 * glulando.de — Course Batch Controller v1.0
 * API fuer Massen-Kursproduktion (bis zu 100 Kurse).
 *
 * POST /api/v1/admin/course-batch/niches  → Nischen generieren
 * POST /api/v1/admin/course-batch/start   → Batch starten
 * GET  /api/v1/admin/course-batch/status  → Fortschritt
 * POST /api/v1/admin/course-batch/cancel  → Abbrechen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseBatchService;

class CourseBatchController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** POST /api/v1/admin/course-batch/niches */
    public function generateNiches(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $niche = trim($input['niche'] ?? '');
        $count = max(5, min(50, (int)($input['count'] ?? 20)));

        if (empty($niche)) {
            Response::error('Nische ist erforderlich.', 422);
            return;
        }

        $svc = new CourseBatchService();
        $topics = $svc->generateNiches($wid, $niche, $count);

        if (empty($topics)) {
            Response::error('Konnte keine Kurs-Themen generieren.', 500);
            return;
        }

        Response::success([
            'niche' => $niche,
            'topics' => $topics,
            'count' => count($topics),
        ]);
    }

    /** POST /api/v1/admin/course-batch/start */
    public function startBatch(array $params): void
    {
        $user = $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $courses = $input['courses'] ?? [];
        $voiceProvider = $input['voice_provider'] ?? 'google';

        if (empty($courses) || !is_array($courses)) {
            Response::error('Mindestens 1 Kurs erforderlich.', 422);
            return;
        }

        // Bereits laufende Tasks pruefen
        $active = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_generation_queue
             WHERE webapp_id = ? AND status IN ('pending','processing')",
            [$wid]
        );
        if ($active && (int)$active->cnt > 50) {
            Response::error('Bereits ' . $active->cnt . ' Tasks in Queue. Bitte warten.', 429);
            return;
        }

        $svc = new CourseBatchService();
        $result = $svc->queueBatch($wid, $user->sub, $courses, $voiceProvider);

        Response::success($result, "{$result['queued']} Kurse in Queue.");
    }

    /** GET /api/v1/admin/course-batch/status */
    public function getStatus(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $svc = new CourseBatchService();
        $status = $svc->getStatus($wid);

        Response::success($status);
    }

    /** POST /api/v1/admin/course-batch/cancel */
    public function cancelBatch(array $params): void
    {
        $this->auth();
        $wid = $GLOBALS['webapp_id'] ?? 0;

        $svc = new CourseBatchService();
        $cancelled = $svc->cancelPending($wid);

        Response::success(['cancelled' => $cancelled], "Abgebrochen.");
    }

    private function auth(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        return $u;
    }
}
