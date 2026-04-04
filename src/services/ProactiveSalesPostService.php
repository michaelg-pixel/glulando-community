<?php
/**
 * glulando.de — Proactive Sales Post Service v1.0
 * KI erkennt Community-Muster und postet eigenstaendig Coach-Posts
 * mit Kurs-Empfehlung + Checkout-Link.
 *
 * Trigger:
 *  - Viele Members stecken bei gleichem Thema fest
 *  - Kurs hat 0 Enrollments aber passt zur Community
 *  - Members fragen wiederholt nach demselben Thema
 *  - Saisonale Gelegenheit (Neujahr, Sommer, etc.)
 *
 * Wird vom hourly Cron aufgerufen. Max 1 proaktiver Post pro Tag pro WebApp.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ProactiveSalesPostService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai  = new AiService();
    }

    public function run(): array
    {
        $stats = ['posted' => 0, 'skipped' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, w.subdomain, w.name, cac.comment_style
             FROM webapps w
             JOIN community_ai_config cac ON cac.webapp_id = w.id
             WHERE w.status = 'active' AND cac.enabled = 1 AND cac.recommend_products = 1"
        );

        foreach ($webapps ?: [] as $wa) {
            $wid = (int)$wa->id;

            // Max 1 proaktiver Sales-Post pro Tag
            $todayPost = $this->db->queryOne(
                "SELECT id FROM posts WHERE webapp_id = ? AND is_ai_generated = 1
                 AND JSON_EXTRACT(metadata, '$.type') = 'proactive_sales'
                 AND created_at > CURDATE() LIMIT 1",
                [$wid]
            );
            if ($todayPost) { $stats['skipped']++; continue; }

            // Pattern erkennen
            $pattern = $this->detectPattern($wid);
            if (!$pattern) { $stats['skipped']++; continue; }

            // Post generieren + posten
            $posted = $this->createProactivePost($wid, $wa, $pattern);
            if ($posted) $stats['posted']++;
            else $stats['skipped']++;
        }

        return $stats;
    }

    /**
     * Erkennt Community-Muster die einen proaktiven Post rechtfertigen.
     */
    private function detectPattern(int $wid): ?array
    {
        // Pattern 1: Haeufiges Thema in letzten 3 Tagen
        $topicCluster = $this->db->query(
            "SELECT c.course_id, COUNT(*) as cnt, co.title as course_title
             FROM course_interest_signals c
             JOIN courses co ON co.id = c.course_id
             WHERE c.webapp_id = ? AND c.created_at > DATE_SUB(NOW(), INTERVAL 3 DAY)
               AND c.signal_type = 'detected'
             GROUP BY c.course_id ORDER BY cnt DESC LIMIT 1",
            [$wid]
        );
        if (!empty($topicCluster) && (int)$topicCluster[0]->cnt >= 3) {
            return [
                'type' => 'topic_cluster',
                'course_id' => (int)$topicCluster[0]->course_id,
                'count' => (int)$topicCluster[0]->cnt,
                'course_title' => $topicCluster[0]->course_title,
                'prompt_hint' => "{$topicCluster[0]->cnt} Members haben in den letzten 3 Tagen Fragen zum Thema \"{$topicCluster[0]->course_title}\" gestellt",
            ];
        }

        // Pattern 2: Kurs ohne Enrollments
        $emptyCourse = $this->db->queryOne(
            "SELECT c.id, c.title, c.description, c.price
             FROM courses c
             WHERE c.webapp_id = ? AND c.status = 'published'
               AND (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) = 0
               AND c.created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
             ORDER BY c.created_at DESC LIMIT 1",
            [$wid]
        );
        if ($emptyCourse) {
            return [
                'type' => 'empty_course',
                'course_id' => (int)$emptyCourse->id,
                'course_title' => $emptyCourse->title,
                'prompt_hint' => "Der Kurs \"{$emptyCourse->title}\" hat noch 0 Teilnehmer — mach ihn bekannt",
            ];
        }

        // Pattern 3: Members stecken bei gleichem Kapitel fest
        $stuckMembers = $this->db->queryOne(
            "SELECT cp.course_id, co.title, COUNT(DISTINCT cp.user_id) as stuck_count
             FROM course_progress cp
             JOIN courses co ON co.id = cp.course_id
             WHERE co.webapp_id = ? AND cp.completed = 0
               AND cp.last_watched_at < DATE_SUB(NOW(), INTERVAL 5 DAY)
               AND cp.progress_percent BETWEEN 20 AND 80
             GROUP BY cp.course_id ORDER BY stuck_count DESC LIMIT 1",
            [$wid]
        );
        if ($stuckMembers && (int)$stuckMembers->stuck_count >= 3) {
            return [
                'type' => 'stuck_members',
                'course_id' => (int)$stuckMembers->course_id,
                'count' => (int)$stuckMembers->stuck_count,
                'course_title' => $stuckMembers->title,
                'prompt_hint' => "{$stuckMembers->stuck_count} Members haben den Kurs \"{$stuckMembers->title}\" angefangen aber nicht weitergemacht — motiviere sie",
            ];
        }

        return null;
    }

    /**
     * Erstellt den proaktiven Coach-Post.
     */
    private function createProactivePost(int $wid, object $wa, array $pattern): bool
    {
        $courseId = (int)$pattern['course_id'];
        $course = $this->db->queryOne(
            "SELECT c.*, (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count
             FROM courses c WHERE c.id = ? AND c.webapp_id = ?",
            [$courseId, $wid]
        );
        if (!$course) return false;

        $admin = $this->db->queryOne(
            "SELECT u.id, u.first_name, u.name, w.bubble_coach_name, w.subdomain
             FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        if (!$admin) return false;

        $sub = $admin->subdomain ?? $wa->subdomain ?? 'app';
        $checkoutUrl = !empty($course->stripe_price_id)
            ? "https://{$sub}.glulando.de/courses/{$courseId}/checkout"
            : (!empty($course->digistore_product_id)
                ? "https://www.digistore24.com/product/{$course->digistore_product_id}"
                : "https://{$sub}.glulando.de/courses/{$courseId}");

        $style = $wa->comment_style ?? 'motivierend, kompetent, nahbar';

        $sys = "Du bist Coach in der Community \"{$wa->name}\". Stil: {$style}\n\n"
            . "AUFGABE: Schreibe einen eigenstaendigen Community-Post (KEIN Kommentar!).\n"
            . "Muster erkannt: {$pattern['prompt_hint']}\n\n"
            . "KURS: \"{$course->title}\" ({$course->video_count} Videos)\n"
            . "Checkout: {$checkoutUrl}\n\n"
            . "REGELN:\n"
            . "- 100-250 Woerter. Persoenlich, wie ein Coach-Update.\n"
            . "- Starte mit einer Beobachtung oder Frage an die Community.\n"
            . "- Gib 1-2 echte Tipps (Mehrwert zuerst).\n"
            . "- Empfiehl den Kurs als natuerliche Vertiefung.\n"
            . "- Ende mit CTA + Checkout-Link.\n"
            . "- Kein Markdown. Max 2 Emojis. Wie ein echtes Social-Media-Post.\n"
            . "- Kein 'Ich hab da einen Kurs' — zeig den NUTZEN.";

        try {
            $result = $this->ai->chat($sys,
                [['role' => 'user', 'content' => "Erstelle den Post. Pattern: {$pattern['type']}"]],
                '', $wid, 0.9, 400
            );
            $content = trim($result['content'] ?? '');
            if (empty($content) || mb_strlen($content) < 50) return false;

            if (!str_contains($content, $checkoutUrl)) {
                $content .= "\n\n\xF0\x9F\x91\x89 {$checkoutUrl}";
            }

            // Post erstellen (als Admin)
            $metadata = json_encode(['type' => 'proactive_sales', 'pattern' => $pattern['type'], 'course_id' => $courseId]);
            $postId = $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, is_ai_generated, metadata, likes_count, comments_count, created_at, last_activity_at)
                 VALUES (?, ?, ?, 1, ?, 0, 0, NOW(), NOW())",
                [$wid, $admin->id, $content, $metadata]
            );

            if ($postId) {
                // Conversion-Tracking
                $this->db->insert(
                    "INSERT INTO sales_reply_conversions (webapp_id, user_id, course_id, checkout_url, hook_type, source, created_at)
                     VALUES (?, 0, ?, ?, ?, 'proactive_post', NOW())",
                    [$wid, $courseId, $checkoutUrl, $pattern['type']]
                );
                ProductRecommendationService::logEvent($wid, 'proactive_sales_post', null, $courseId, 0, 2, $pattern);
            }

            return (bool)$postId;
        } catch (\Throwable $e) {
            error_log("ProactiveSalesPost: " . $e->getMessage());
            return false;
        }
    }
}
