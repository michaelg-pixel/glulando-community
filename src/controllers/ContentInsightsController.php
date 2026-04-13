<?php
/**
 * ContentInsightsController v1.0
 * Admin-API: Video-Qualit\u00e4tsreports, Frage-Cluster, Feedback-\u00dcbersicht
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\VideoInsightsService;

class ContentInsightsController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /admin/content-insights */
    public function dashboard(array $params = []): void
    {
        $user = $this->authAdmin();
        $webapp = $this->getWebapp($user);
        $svc = new VideoInsightsService();
        Response::success($svc->getDashboard((int) $webapp->id));
    }

    /** POST /admin/content-insights/analyze */
    public function triggerAnalysis(array $params = []): void
    {
        $user = $this->authAdmin();
        $webapp = $this->getWebapp($user);
        $svc = new VideoInsightsService();
        $result = $svc->analyzeWeekly((int) $webapp->id);
        Response::success($result, 'Analyse abgeschlossen.');
    }

    /** PATCH /admin/content-insights/clusters/{id}/resolve */
    public function resolveCluster(array $params = []): void
    {
        $user = $this->authAdmin();
        $webapp = $this->getWebapp($user);
        $id = (int) ($params['id'] ?? 0);
        if (!$id) { Response::error('Cluster-ID fehlt.', 422); return; }
        $svc = new VideoInsightsService();
        $svc->resolveCluster((int) $webapp->id, $id);
        Response::success(null, 'Cluster als gel\u00f6st markiert.');
    }

    /** GET /admin/content-insights/video/{id} — Detail pro Video */
    public function videoDetail(array $params = []): void
    {
        $user = $this->authAdmin();
        $webapp = $this->getWebapp($user);
        $videoId = (int) ($params['id'] ?? 0);
        if (!$videoId) { Response::error('video_id fehlt.', 422); return; }

        $clusters = $this->db->query(
            "SELECT * FROM video_question_clusters
             WHERE webapp_id = ? AND video_id = ? ORDER BY severity DESC, question_count DESC",
            [$webapp->id, $videoId]
        );

        $feedback = $this->db->query(
            "SELECT sentiment, COUNT(*) AS cnt, AVG(sentiment_score) AS avg_score
             FROM video_feedback WHERE webapp_id = ? AND video_id = ?
             GROUP BY sentiment",
            [$webapp->id, $videoId]
        );

        $recentFeedback = $this->db->query(
            "SELECT vf.feedback_text, vf.sentiment, vf.sentiment_score, vf.created_at,
                    u.display_name
             FROM video_feedback vf
             LEFT JOIN users u ON u.id = vf.user_id
             WHERE vf.webapp_id = ? AND vf.video_id = ?
             ORDER BY vf.created_at DESC LIMIT 20",
            [$webapp->id, $videoId]
        );

        $questionCount = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt, COUNT(DISTINCT user_id) AS users
             FROM lesson_chat_messages lcm
             JOIN course_videos cv ON cv.id = lcm.video_id
             JOIN courses c ON c.id = cv.course_id
             WHERE c.webapp_id = ? AND lcm.video_id = ? AND lcm.role = 'user'",
            [$webapp->id, $videoId]
        );

        Response::success([
            'clusters' => array_map(fn($c) => [
                'id' => (int) $c->id,
                'topic' => $c->cluster_topic,
                'count' => (int) $c->question_count,
                'severity' => $c->severity,
                'samples' => json_decode($c->sample_questions ?: '[]', true),
                'suggestion' => $c->ai_suggestion,
                'resolved' => (bool) $c->resolved,
            ], $clusters),
            'feedback_summary' => $feedback,
            'recent_feedback' => $recentFeedback,
            'total_questions' => (int) ($questionCount->cnt ?? 0),
            'unique_askers' => (int) ($questionCount->users ?? 0),
        ]);
    }

    private function authAdmin(): object
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) { Response::error('Nicht autorisiert', 401); exit; }
        $row = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$u->sub]);
        if (!$row || !in_array($row->role, ['admin','superadmin','customer_admin'])) {
            Response::error('Keine Berechtigung.', 403); exit;
        }
        return $u;
    }

    private function getWebapp(object $user): object
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) {
            $w = $this->db->queryOne("SELECT id FROM webapps WHERE id = ? AND status = 'active'", [$wid]);
            if ($w) return $w;
        }
        $w = $this->db->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id
             WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]
        );
        if (!$w) { Response::error('WebApp nicht gefunden', 404); exit; }
        return $w;
    }
}
