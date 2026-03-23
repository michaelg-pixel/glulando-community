<?php
namespace Glulando\Controllers;

use Glulando\Core\Response;
use Glulando\Services\CommunityIntelligenceService;

/**
 * CommunityIntelligenceController v1.0
 * Admin + Member Endpoints fuer alle 8 KI-Community-Features
 */
class CommunityIntelligenceController
{
    private CommunityIntelligenceService $service;
    private $db;

    public function __construct()
    {
        $this->service = new CommunityIntelligenceService();
        $this->db = \Glulando\Core\Database::getInstance();
    }

    // ─── ADMIN: KI-Notifications ──────────────────────────────
    public function adminNotifications(array $params = []): void
    {
        $pending = ($_GET['pending'] ?? '0') === '1';
        Response::json($this->service->getAdminNotifications($pending));
    }

    public function adminApprove(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::json(['error' => 'ID fehlt'], 400); return; }
        $ok = $this->service->approveNotification($id);
        Response::json(['success' => $ok]);
    }

    public function adminReject(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $this->db->execute("UPDATE community_ki_notifications SET approved = 0, requires_approval = 0 WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        Response::json(['success' => true]);
    }

    // ─── ADMIN: Health Score ──────────────────────────────────
    public function adminHealthScore(array $params = []): void
    {
        Response::json($this->service->calculateHealthScore());
    }

    public function adminHealthHistory(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $rows = $this->db->query(
            "SELECT score, engagement_trend, active_ratio, churn_risk_count, recommendations, calculated_at
             FROM community_health_scores WHERE webapp_id = ? ORDER BY calculated_at DESC LIMIT 30", [$webappId]
        );
        Response::json($rows);
    }

    // ─── ADMIN: Challenges ────────────────────────────────────
    public function adminChallenges(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $rows = $this->db->query(
            "SELECT c.*, (SELECT COUNT(*) FROM community_challenge_participants p WHERE p.challenge_id = c.id) as participants
             FROM community_challenges c WHERE c.webapp_id = ? ORDER BY c.created_at DESC", [$webappId]
        );
        Response::json($rows);
    }

    public function adminCreateChallenge(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $topic = trim($data['topic'] ?? '');
        $days = (int)($data['days'] ?? 7);
        if (!$topic) { Response::json(['error' => 'Thema fehlt'], 400); return; }
        Response::json($this->service->createChallenge($topic, $days));
    }

    public function adminApproveChallenge(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $this->db->execute(
            "UPDATE community_challenges SET status = 'active', admin_approved_at = NOW(), starts_at = NOW(), ends_at = DATE_ADD(NOW(), INTERVAL duration_days DAY) WHERE id = ? AND webapp_id = ?",
            [$id, $webappId]
        );
        Response::json(['success' => true]);
    }

    // ─── ADMIN: Icebreaker ────────────────────────────────────
    public function adminIcebreakers(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $rows = $this->db->query("SELECT * FROM community_icebreakers WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 20", [$webappId]);
        Response::json($rows);
    }

    public function adminGenerateIcebreaker(array $params = []): void
    {
        Response::json($this->service->generateIcebreaker());
    }

    public function adminApproveIcebreaker(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $this->db->execute("UPDATE community_icebreakers SET status = 'approved' WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        Response::json(['success' => true]);
    }

    // ─── ADMIN: Spotlights ────────────────────────────────────
    public function adminSpotlights(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $rows = $this->db->query(
            "SELECT s.*, u.name as member_name FROM community_spotlights s JOIN users u ON u.id = s.user_id WHERE s.webapp_id = ? ORDER BY s.created_at DESC", [$webappId]
        );
        Response::json($rows);
    }

    public function adminGenerateSpotlight(array $params = []): void
    {
        Response::json($this->service->generateSpotlight());
    }

    // ─── ADMIN: FAQ ───────────────────────────────────────────
    public function adminFaq(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $rows = $this->db->query("SELECT * FROM community_faq WHERE webapp_id = ? ORDER BY helpful_count DESC, created_at DESC LIMIT 50", [$webappId]);
        Response::json($rows);
    }

    public function adminBuildFaq(array $params = []): void
    {
        Response::json(['new_entries' => $this->service->buildFaqFromPosts()]);
    }

    public function adminDeleteFaq(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $this->db->execute("DELETE FROM community_faq WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        Response::json(['success' => true]);
    }

    // ─── ADMIN: Learning Paths ────────────────────────────────
    public function adminLearningPaths(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $rows = $this->db->query(
            "SELECT lp.*, c1.title as source_title, c2.title as next_title
             FROM community_learning_paths lp
             JOIN courses c1 ON c1.id = lp.source_course_id
             JOIN courses c2 ON c2.id = lp.recommended_next_id
             WHERE lp.webapp_id = ? ORDER BY lp.confidence DESC", [$webappId]
        );
        Response::json($rows);
    }

    public function adminAnalyzePaths(array $params = []): void
    {
        Response::json($this->service->analyzeLearningPaths());
    }

    // ─── ADMIN: Peer Reviews ──────────────────────────────────
    public function adminPeerReviews(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $rows = $this->db->query(
            "SELECT pr.*, u.name as author_name FROM community_peer_reviews pr
             JOIN users u ON u.id = pr.user_id WHERE pr.webapp_id = ? ORDER BY pr.created_at DESC", [$webappId]
        );
        Response::json($rows);
    }

    // ─── MEMBER: Challenges ───────────────────────────────────
    public function memberChallenges(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId = (int)($GLOBALS['auth_user']['id'] ?? 0);
        $rows = $this->db->query(
            "SELECT c.*, (SELECT COUNT(*) FROM community_challenge_participants p WHERE p.challenge_id = c.id) as participants,
             (SELECT completed_days FROM community_challenge_participants p WHERE p.challenge_id = c.id AND p.user_id = ?) as my_progress
             FROM community_challenges c WHERE c.webapp_id = ? AND c.status = 'active' ORDER BY c.starts_at DESC", [$userId, $webappId]
        );
        Response::json($rows);
    }

    public function memberJoinChallenge(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $userId = (int)($GLOBALS['auth_user']['id'] ?? 0);
        Response::json(['joined' => $this->service->joinChallenge($id, $userId)]);
    }

    public function memberCompleteDay(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $userId = (int)($GLOBALS['auth_user']['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);
        Response::json($this->service->completeDay($id, $userId, (int)($data['day'] ?? 0)));
    }

    // ─── MEMBER: FAQ Search ───────────────────────────────────
    public function memberSearchFaq(array $params = []): void
    {
        $q = trim($_GET['q'] ?? '');
        if (strlen($q) < 3) { Response::json([]); return; }
        Response::json($this->service->searchFaq($q));
    }

    // ─── MEMBER: Peer Review ──────────────────────────────────
    public function memberSubmitReview(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $userId = (int)($GLOBALS['auth_user']['id'] ?? 0);
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $id = $this->db->insert(
            "INSERT INTO community_peer_reviews (webapp_id, user_id, title, review_type, content_url, content_text) VALUES (?, ?, ?, ?, ?, ?)",
            [$webappId, $userId, $data['title'] ?? '', $data['type'] ?? 'other', $data['url'] ?? null, $data['text'] ?? null]
        );
        Response::json(['id' => $id]);
    }

    public function memberAddFeedback(array $params = []): void
    {
        $reviewId = (int)($params['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);
        $userId = (int)($GLOBALS['auth_user']['id'] ?? 0);
        $this->db->execute(
            "INSERT INTO community_peer_feedbacks (review_id, user_id, rating, feedback) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), feedback = VALUES(feedback)",
            [$reviewId, $userId, (int)($data['rating'] ?? 3), $data['feedback'] ?? '']
        );
        $this->db->execute("UPDATE community_peer_reviews SET review_count = (SELECT COUNT(*) FROM community_peer_feedbacks WHERE review_id = ?) WHERE id = ?", [$reviewId, $reviewId]);
        $cnt = (int)($this->db->query("SELECT COUNT(*) c FROM community_peer_feedbacks WHERE review_id = ?", [$reviewId])[0]['c'] ?? 0);
        if ($cnt >= 3) $this->service->summarizePeerReview($reviewId);
        Response::json(['success' => true]);
    }

    // ─── MEMBER: Digest ───────────────────────────────────────
    public function memberDigest(array $params = []): void
    {
        $userId = (int)($GLOBALS['auth_user']['id'] ?? 0);
        Response::json($this->service->generateWeeklyDigest($userId));
    }

    // ─── MEMBER: Learning Path Recommendation ─────────────────
    public function memberRecommendedCourse(array $params = []): void
    {
        $userId = (int)($GLOBALS['auth_user']['id'] ?? 0);
        $rec = $this->service->getRecommendedCourse($userId);
        Response::json($rec ?: ['none' => true]);
    }
}
