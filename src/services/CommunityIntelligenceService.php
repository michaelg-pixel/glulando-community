<?php
namespace Glulando\Services;

/**
 * CommunityIntelligenceService v1.0
 * 8 KI-Features: Digest, Challenges, FAQ, Health, Icebreaker, PeerReview, Spotlight, LearningPaths
 * REGEL: Alles was KI postet → Admin wird vorher informiert (community_ki_notifications)
 */
class CommunityIntelligenceService
{
    private $db;
    private int $webappId;

    public function __construct()
    {
        $this->db = \Glulando\Core\Database::getInstance();
        $this->webappId = (int)($GLOBALS['webapp_id'] ?? 0);
    }

    // ─── 1. COMMUNITY DIGEST ──────────────────────────────────
    public function generateWeeklyDigest(int $userId): array
    {
        $topPosts = $this->db->query(
            "SELECT p.id, p.content, p.likes_count, u.name as author
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             ORDER BY p.likes_count DESC LIMIT 5",
            [$this->webappId]
        );
        $newCompletions = $this->db->query(
            "SELECT COUNT(*) as cnt FROM course_progress
             WHERE webapp_id = ? AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$this->webappId]
        )[0]['cnt'] ?? 0;
        $memberCount = $this->db->query(
            "SELECT COUNT(*) as cnt FROM users WHERE webapp_id = ? AND role = 'member'",
            [$this->webappId]
        )[0]['cnt'] ?? 0;

        return [
            'top_posts' => $topPosts,
            'completions_this_week' => $newCompletions,
            'total_members' => $memberCount,
            'generated_for' => $userId
        ];
    }

    // ─── 2. KI-CHALLENGES ─────────────────────────────────────
    public function createChallenge(string $topic, int $days = 7): array
    {
        $aiPrompt = "Erstelle eine {$days}-Tage Community Challenge zum Thema: {$topic}. "
            . "Format: JSON Array mit {day, task, description} pro Tag. Nur JSON, kein Markdown.";
        $tasks = $this->callAi($aiPrompt);
        $parsed = json_decode($tasks, true) ?: [];

        $id = $this->db->insert(
            "INSERT INTO community_challenges (webapp_id, title, description, duration_days, daily_tasks, status, created_by)
             VALUES (?, ?, ?, ?, ?, 'pending_approval', 'ki')",
            [$this->webappId, "Challenge: {$topic}", "KI-generierte {$days}-Tage Challenge", $days, json_encode($parsed)]
        );
        $this->notifyAdmin('challenge', "Neue KI-Challenge: {$topic}",
            "Die KI hat eine {$days}-Tage Challenge erstellt. Bitte pruefen und freigeben.", true);
        return ['id' => $id, 'tasks' => $parsed, 'status' => 'pending_approval'];
    }

    public function joinChallenge(int $challengeId, int $userId): bool
    {
        $this->db->execute(
            "INSERT IGNORE INTO community_challenge_participants (challenge_id, user_id) VALUES (?, ?)",
            [$challengeId, $userId]
        );
        return true;
    }

    public function completeDay(int $challengeId, int $userId, int $day): array
    {
        $row = $this->db->query(
            "SELECT completed_days, score FROM community_challenge_participants WHERE challenge_id = ? AND user_id = ?",
            [$challengeId, $userId]
        )[0] ?? null;
        if (!$row) return ['error' => 'Nicht teilgenommen'];
        $done = json_decode($row['completed_days'] ?: '[]', true);
        if (!in_array($day, $done)) {
            $done[] = $day;
            $this->db->execute(
                "UPDATE community_challenge_participants SET completed_days = ?, current_day = ?, score = score + 10 WHERE challenge_id = ? AND user_id = ?",
                [json_encode($done), $day, $challengeId, $userId]
            );
        }
        return ['completed_days' => $done, 'day' => $day];
    }

    // ─── 3. SMART COMMUNITY FAQ ───────────────────────────────
    public function buildFaqFromPosts(): int
    {
        $questions = $this->db->query(
            "SELECT p.id, p.content FROM posts p
             WHERE p.webapp_id = ? AND p.content LIKE '%?%'
             AND p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             AND NOT EXISTS (SELECT 1 FROM community_faq f WHERE f.source_post_id = p.id)
             LIMIT 10",
            [$this->webappId]
        );
        $count = 0;
        foreach ($questions as $q) {
            $topAnswer = $this->db->query(
                "SELECT c.content, u.name FROM comments c JOIN users u ON u.id = c.user_id
                 WHERE c.post_id = ? ORDER BY c.likes_count DESC LIMIT 1",
                [$q['id']]
            )[0] ?? null;
            if ($topAnswer) {
                $this->db->insert(
                    "INSERT INTO community_faq (webapp_id, question, answer, source_post_id, auto_generated) VALUES (?, ?, ?, ?, 1)",
                    [$this->webappId, mb_substr($q['content'], 0, 500), $topAnswer['content'], $q['id']]
                );
                $count++;
            }
        }
        if ($count > 0) {
            $this->notifyAdmin('faq', "{$count} neue FAQ-Eintraege",
                "Die KI hat {$count} haeufige Fragen mit Antworten aus der Community erkannt.", false);
        }
        return $count;
    }

    public function searchFaq(string $query): array
    {
        return $this->db->query(
            "SELECT id, question, answer, helpful_count FROM community_faq
             WHERE webapp_id = ? AND MATCH(question, answer) AGAINST(? IN NATURAL LANGUAGE MODE) LIMIT 5",
            [$this->webappId, $query]
        );
    }

    // ─── 4. COMMUNITY HEALTH SCORE ────────────────────────────
    public function calculateHealthScore(): array
    {
        $total = (int)($this->db->query("SELECT COUNT(*) c FROM users WHERE webapp_id = ? AND role='member'", [$this->webappId])[0]['c'] ?? 0);
        $active7d = (int)($this->db->query("SELECT COUNT(*) c FROM users WHERE webapp_id = ? AND role='member' AND last_active_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$this->webappId])[0]['c'] ?? 0);
        $posts7d = (int)($this->db->query("SELECT COUNT(*) c FROM posts WHERE webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$this->webappId])[0]['c'] ?? 0);
        $postsPrev = (int)($this->db->query("SELECT COUNT(*) c FROM posts WHERE webapp_id = ? AND created_at BETWEEN DATE_SUB(NOW(), INTERVAL 14 DAY) AND DATE_SUB(NOW(), INTERVAL 7 DAY)", [$this->webappId])[0]['c'] ?? 0);
        $churnRisk = (int)($this->db->query("SELECT COUNT(*) c FROM users WHERE webapp_id = ? AND role='member' AND last_active_at < DATE_SUB(NOW(), INTERVAL 14 DAY) AND last_active_at IS NOT NULL", [$this->webappId])[0]['c'] ?? 0);

        $activeRatio = $total > 0 ? round($active7d / $total, 2) : 0;
        $engTrend = $postsPrev > 0 ? round(($posts7d - $postsPrev) / $postsPrev * 100, 1) : 0;
        $score = min(100, max(0, (int)($activeRatio * 40 + min($posts7d, 30) * 1.5 + max(0, $engTrend) * 0.3 - $churnRisk * 2)));

        $recs = [];
        if ($churnRisk > 0) $recs[] = "{$churnRisk} Members seit 14+ Tagen inaktiv — Reaktivierung senden?";
        if ($activeRatio < 0.3) $recs[] = "Engagement niedrig — KI-Icebreaker aktivieren?";
        if ($engTrend < -20) $recs[] = "Post-Aktivitaet faellt — Challenge starten?";

        $id = $this->db->insert(
            "INSERT INTO community_health_scores (webapp_id, score, engagement_trend, active_ratio, churn_risk_count, recommendations) VALUES (?, ?, ?, ?, ?, ?)",
            [$this->webappId, $score, $engTrend, $activeRatio, $churnRisk, json_encode($recs)]
        );
        return ['score' => $score, 'active_ratio' => $activeRatio, 'engagement_trend' => $engTrend, 'churn_risk' => $churnRisk, 'recommendations' => $recs];
    }

    // ─── 5. KI-ICEBREAKER ─────────────────────────────────────
    public function generateIcebreaker(): array
    {
        $recentTopics = $this->db->query(
            "SELECT title FROM courses WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 3", [$this->webappId]
        );
        $topicList = implode(', ', array_column($recentTopics, 'title')) ?: 'allgemein';
        $prompt = "Erstelle einen kurzen, engagierenden Community-Diskussionsimpuls (max 3 Saetze) "
            . "passend zu diesen Themen: {$topicList}. Stelle eine offene Frage die Diskussion anregt.";
        $content = $this->callAi($prompt);

        $id = $this->db->insert(
            "INSERT INTO community_icebreakers (webapp_id, content, context_source, status) VALUES (?, ?, 'course_topic', 'pending')",
            [$this->webappId, $content]
        );
        $this->notifyAdmin('icebreaker', 'Neuer KI-Diskussionsimpuls',
            "Vorschlag: \"{$content}\" — Bitte pruefen und freigeben.", true);
        return ['id' => $id, 'content' => $content, 'status' => 'pending'];
    }

    // ─── 6. PEER REVIEW ───────────────────────────────────────
    public function summarizePeerReview(int $reviewId): array
    {
        $feedbacks = $this->db->query(
            "SELECT pf.rating, pf.feedback, u.name FROM community_peer_feedbacks pf
             JOIN users u ON u.id = pf.user_id WHERE pf.review_id = ?", [$reviewId]
        );
        if (count($feedbacks) < 2) return ['error' => 'Mindestens 2 Feedbacks noetig'];
        $fbText = implode("\n", array_map(fn($f) => "({$f['rating']}/5) {$f['feedback']}", $feedbacks));
        $prompt = "Fasse diese Peer-Feedbacks zusammen und gib 3 konkrete Verbesserungsvorschlaege:\n{$fbText}";
        $summary = $this->callAi($prompt);
        $this->db->execute("UPDATE community_peer_reviews SET ki_summary = ?, status = 'summarized' WHERE id = ?", [$summary, $reviewId]);
        return ['summary' => $summary, 'feedback_count' => count($feedbacks)];
    }

    // ─── 7. KI-SPOTLIGHTS ─────────────────────────────────────
    public function generateSpotlight(): array
    {
        $period = date('Y-m');
        $exists = $this->db->query("SELECT id FROM community_spotlights WHERE webapp_id = ? AND period = ?", [$this->webappId, $period]);
        if (!empty($exists)) return ['error' => 'Spotlight fuer diesen Monat existiert bereits'];

        $topMember = $this->db->query(
            "SELECT u.id, u.name, COUNT(p.id) as post_count,
                    (SELECT COUNT(*) FROM comments c WHERE c.user_id = u.id AND c.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) as comment_count
             FROM users u LEFT JOIN posts p ON p.user_id = u.id AND p.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             WHERE u.webapp_id = ? AND u.role = 'member'
             GROUP BY u.id ORDER BY (post_count + comment_count) DESC LIMIT 1",
            [$this->webappId]
        )[0] ?? null;
        if (!$topMember) return ['error' => 'Keine aktiven Members'];

        $achievements = ["{$topMember['post_count']} Posts", "{$topMember['comment_count']} Kommentare"];
        $id = $this->db->insert(
            "INSERT INTO community_spotlights (webapp_id, user_id, period, reason, achievements, admin_approved) VALUES (?, ?, ?, ?, ?, 0)",
            [$this->webappId, $topMember['id'], $period, "Aktivstes Member im {$period}", json_encode($achievements)]
        );
        $this->notifyAdmin('spotlight', "Member des Monats: {$topMember['name']}",
            "Vorschlag: {$topMember['name']} mit " . implode(', ', $achievements) . ". Bitte bestaetigen.", true);
        return ['id' => $id, 'member' => $topMember['name'], 'achievements' => $achievements];
    }

    // ─── 8. ADAPTIVE LERNPFADE ────────────────────────────────
    public function analyzeLearningPaths(): array
    {
        $paths = $this->db->query(
            "SELECT cp1.course_id as source_id, cp2.course_id as next_id, COUNT(*) as cnt,
                    AVG(cp2.progress_pct) as avg_progress
             FROM course_progress cp1
             JOIN course_progress cp2 ON cp2.user_id = cp1.user_id AND cp2.webapp_id = cp1.webapp_id
                  AND cp2.course_id != cp1.course_id AND cp2.started_at > cp1.started_at
             WHERE cp1.webapp_id = ? AND cp1.progress_pct >= 80
             GROUP BY cp1.course_id, cp2.course_id HAVING cnt >= 3
             ORDER BY cnt DESC LIMIT 20",
            [$this->webappId]
        );
        foreach ($paths as $p) {
            $confidence = min(0.99, round($p['cnt'] / 20, 2));
            $this->db->execute(
                "INSERT INTO community_learning_paths (webapp_id, source_course_id, recommended_next_id, confidence, sample_size, reason)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE confidence = VALUES(confidence), sample_size = VALUES(sample_size), updated_at = NOW()",
                [$this->webappId, $p['source_id'], $p['next_id'], $confidence, $p['cnt'],
                 "Basierend auf {$p['cnt']} Members mit {$p['avg_progress']}% Fortschritt"]
            );
        }
        return ['paths_analyzed' => count($paths)];
    }

    public function getRecommendedCourse(int $userId): ?array
    {
        return $this->db->query(
            "SELECT lp.recommended_next_id, c.title, lp.confidence, lp.reason
             FROM community_learning_paths lp
             JOIN course_progress cp ON cp.course_id = lp.source_course_id AND cp.user_id = ? AND cp.progress_pct >= 80
             JOIN courses c ON c.id = lp.recommended_next_id
             WHERE lp.webapp_id = ? AND NOT EXISTS (SELECT 1 FROM course_progress cp2 WHERE cp2.user_id = ? AND cp2.course_id = lp.recommended_next_id)
             ORDER BY lp.confidence DESC LIMIT 1",
            [$userId, $this->webappId, $userId]
        )[0] ?? null;
    }

    // ─── ADMIN NOTIFICATIONS ──────────────────────────────────
    private function notifyAdmin(string $type, string $title, string $desc, bool $requiresApproval): void
    {
        $this->db->insert(
            "INSERT INTO community_ki_notifications (webapp_id, action_type, title, description, requires_approval) VALUES (?, ?, ?, ?, ?)",
            [$this->webappId, $type, $title, $desc, $requiresApproval ? 1 : 0]
        );
    }

    public function getAdminNotifications(bool $pendingOnly = false): array
    {
        $where = $pendingOnly ? "AND requires_approval = 1 AND approved = 0" : "";
        return $this->db->query(
            "SELECT * FROM community_ki_notifications WHERE webapp_id = ? {$where} ORDER BY created_at DESC LIMIT 50",
            [$this->webappId]
        );
    }

    public function approveNotification(int $id): bool
    {
        $notif = $this->db->query("SELECT * FROM community_ki_notifications WHERE id = ? AND webapp_id = ?", [$id, $this->webappId])[0] ?? null;
        if (!$notif) return false;
        $this->db->execute("UPDATE community_ki_notifications SET approved = 1, approved_at = NOW() WHERE id = ?", [$id]);

        if ($notif['action_type'] === 'icebreaker') {
            $this->db->execute("UPDATE community_icebreakers SET status = 'approved' WHERE webapp_id = ? AND status = 'pending' ORDER BY created_at DESC LIMIT 1", [$this->webappId]);
        } elseif ($notif['action_type'] === 'spotlight') {
            $this->db->execute("UPDATE community_spotlights SET admin_approved = 1 WHERE webapp_id = ? AND admin_approved = 0 ORDER BY created_at DESC LIMIT 1", [$this->webappId]);
        } elseif ($notif['action_type'] === 'challenge') {
            $this->db->execute("UPDATE community_challenges SET status = 'active', admin_approved_at = NOW(), starts_at = NOW(), ends_at = DATE_ADD(NOW(), INTERVAL duration_days DAY) WHERE webapp_id = ? AND status = 'pending_approval' ORDER BY created_at DESC LIMIT 1", [$this->webappId]);
        }
        return true;
    }

    private function callAi(string $prompt): string
    {
        $aiService = new AiService();
        return $aiService->chat($prompt, $this->webappId) ?? '';
    }
}
