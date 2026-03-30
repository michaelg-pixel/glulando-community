<?php
/**
 * CourseSearchController v1.0
 * Durchsucht Kurs-Inhalte (Transkripte) nach Themen.
 * Wird vom KI-Coach und direkt von Members genutzt.
 *
 * POST /courses/search-content  — Freitext-Suche in Transkripten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CourseTranscriptSearchService;

class CourseSearchController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * POST /courses/search-content
     * Body: { "query": "Facebook Ads", "course_id": null, "limit": 5 }
     *
     * Returns: Treffer mit Kurs/Modul/Lektion-Info + Timestamp + Snippet
     */
    public function searchContent(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $query = trim($input['query'] ?? '');
        if (empty($query) || mb_strlen($query) < 2) {
            Response::error('Suchbegriff muss mindestens 2 Zeichen lang sein.', 422);
            return;
        }

        $courseId = !empty($input['course_id']) ? (int) $input['course_id'] : null;
        $limit = min(10, max(1, (int) ($input['limit'] ?? 5)));

        $service = new CourseTranscriptSearchService();
        $results = $service->search((int) $webapp->id, $query, $courseId, $limit);

        // Ergebnisse mit Deep-Links anreichern
        foreach ($results as &$r) {
            $r['deep_link'] = "/courses/{$r['course_id']}?video={$r['video_id']}&t={$r['timestamp_seconds']}";
        }
        unset($r);

        Response::success([
            'query' => $query,
            'results' => $results,
            'count' => count($results),
            'hint' => empty($results)
                ? 'Zu diesem Thema wurde in den Kursen nichts gefunden.'
                : null,
        ]);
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
