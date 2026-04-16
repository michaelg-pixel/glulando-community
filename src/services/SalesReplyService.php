<?php
/**
 * glulando.de — Sales Reply Service v2.2
 * v2.2: FIX — Endlos-Loop-Guard: kein Reply wenn bereits AI-Reply <24h existiert
 *              und seitdem kein echter User geantwortet hat
 * v2.1: + Bonus-Tools als Verkaufsargument in Community-Kommentaren
 * v2.0: + Queue-Verarbeitung, CTA-Button, Conversion-Tracking, Best-Hook-Feedback
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesReplyService
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai  = new AiService();
    }

    public function processQueue(int $limit = 3): array
    {
        $stats = ['posted' => 0, 'failed' => 0, 'skipped' => 0];
        $pending = $this->db->query(
            "SELECT * FROM sales_reply_queue WHERE status = 'pending' AND process_after <= NOW() ORDER BY created_at ASC LIMIT ?",
            [$limit]
        );
        foreach ($pending ?: [] as $item) {
            $this->db->execute("UPDATE sales_reply_queue SET status = 'processing' WHERE id = ? AND status = 'pending'", [$item->id]);
            try {
                $commentId = $this->postSalesReply(
                    (int)$item->webapp_id, (int)$item->post_id, (int)$item->user_id,
                    (int)$item->course_id, $item->member_text, $item->hook ?? ''
                );
                if ($commentId) {
                    $this->db->execute("UPDATE sales_reply_queue SET status = 'done', result_comment_id = ?, processed_at = NOW() WHERE id = ?", [$commentId, $item->id]);
                    $stats['posted']++;
                } else {
                    $this->db->execute("UPDATE sales_reply_queue SET status = 'skipped', processed_at = NOW() WHERE id = ?", [$item->id]);
                    $stats['skipped']++;
                }
            } catch (\Throwable $e) {
                error_log("SalesReply Queue #{$item->id}: " . $e->getMessage());
                $this->db->execute("UPDATE sales_reply_queue SET status = 'failed', processed_at = NOW() WHERE id = ?", [$item->id]);
                $stats['failed']++;
            }
        }
        return $stats;
    }

    public function postSalesReply(int $wid, int $postId, int $memberId, int $courseId, string $memberComment, string $hook): ?int
    {
        // v2.2 GUARD: Kein Spam — wenn in den letzten 24h bereits ein AI-Reply auf diesem Post existiert
        // und seitdem KEIN echter User-Kommentar kam, dann NICHT nochmal posten.
        $lastAiReply = $this->db->queryOne(
            "SELECT id, created_at FROM comments
             WHERE post_id = ? AND is_ai_reply = 1
               AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             ORDER BY created_at DESC LIMIT 1",
            [$postId]
        );
        if ($lastAiReply) {
            $userReplyAfter = $this->db->queryOne(
                "SELECT c.id FROM comments c
                 JOIN users u ON u.id = c.user_id
                 WHERE c.post_id = ? AND c.is_ai_reply = 0
                   AND c.created_at > ? AND u.role = 'member'
                 LIMIT 1",
                [$postId, $lastAiReply->created_at]
            );
            if (!$userReplyAfter) {
                error_log("[SalesReply] Skip post {$postId}: AI-Reply <24h ohne User-Reaktion");
                return null;
            }
        }

        $course = $this->db->queryOne(
            "SELECT c.id, c.title, c.description, c.price, c.access_level, c.target_audience,
                    c.launch_price, c.launch_price_until, c.free_preview_count,
                    c.stripe_price_id, c.digistore_product_id,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) as enrollments,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) as video_count
             FROM courses c WHERE c.id = ? AND c.webapp_id = ? AND c.status = 'published'",
            [$courseId, $wid]
        );
        if (!$course) return null;

        $admin = $this->db->queryOne(
            "SELECT u.id, u.first_name, u.name, w.bubble_coach_name, w.subdomain
             FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]
        );
        if (!$admin) return null;

        $checkoutUrl = $this->buildCheckoutUrl($wid, $course, $admin);
        $member = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$memberId]);
        $memberFirst = $member->first_name ?: explode(' ', $member->name ?? '')[0] ?: '';

        $enrollCount = (int)$course->enrollments;
        $socialProof = $enrollCount > 5 ? "{$enrollCount} Members machen den Kurs bereits" : ($enrollCount > 0 ? "Andere Members arbeiten bereits damit" : "");

        $launchHint = '';
        if ($course->launch_price && $course->launch_price_until && strtotime($course->launch_price_until) > time()) {
            $days = (int)ceil((strtotime($course->launch_price_until) - time()) / 86400);
            $launchHint = "Launch-Preis: {$course->launch_price} EUR (noch {$days} Tage)";
        }

        $previewHint = (int)($course->free_preview_count ?? 0) > 0
            ? "Die ersten {$course->free_preview_count} Videos kannst du kostenlos anschauen" : '';

        $bestHookHint = $this->getBestHookFeedback($wid);

        // v2.1: Bonus-Tools laden
        $toolHint = '';
        $tools = $this->db->query(
            "SELECT name, icon FROM course_tools WHERE course_id = ? AND webapp_id = ? AND code_status = 'ready' AND active = 1 LIMIT 3",
            [$courseId, $wid]
        );
        if (!empty($tools)) {
            $names = array_map(fn($t) => ($t->icon ?: "\xF0\x9F\x9B\xA0") . ' ' . $t->name, $tools);
            $toolHint = "Bonus-Tools inklusive: " . implode(', ', $names);
        }

        $reply = $this->generateSalesReply(
            $wid, $memberComment, $memberFirst, $course, $checkoutUrl,
            $socialProof, $launchHint, $previewHint, $hook, $bestHookHint, $toolHint
        );
        if (!$reply) return null;

        $commentId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
            [$postId, $admin->id, $reply]
        );
        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$postId]);

        if ($commentId) {
            $coachName = $admin->bubble_coach_name ?: $admin->first_name ?: $admin->name ?: 'Coach';
            try { (new CommentNotificationService())->notify($postId, $commentId, $coachName, (int)$admin->id); } catch (\Throwable $e) {}
            $this->db->insert(
                "INSERT INTO sales_reply_conversions (webapp_id, user_id, course_id, reply_comment_id, checkout_url, hook_type, source, created_at) VALUES (?, ?, ?, ?, ?, ?, 'community_reply', NOW())",
                [$wid, $memberId, $courseId, $commentId, $checkoutUrl, $this->extractHookType($hook)]
            );
            ProductRecommendationService::logEvent($wid, 'sales_reply_posted', $memberId, $courseId, 0, 1, [
                'post_id' => $postId, 'comment_id' => $commentId, 'checkout_url' => $checkoutUrl,
            ]);
        }

        return $commentId;
    }

    private function generateSalesReply(
        int $wid, string $comment, string $memberFirst, object $course,
        string $checkoutUrl, string $socialProof, string $launchHint,
        string $previewHint, string $hook, string $bestHookHint, string $toolHint = ''
    ): ?string {
        $coachStyle = $this->db->queryOne("SELECT comment_style FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $style = $coachStyle->comment_style ?? 'motivierend, kompetent, nahbar';
        $mention = $memberFirst ? "@{$memberFirst} " : '';

        $sys = "Du bist Coach in einer Community. Stil: {$style}\n\n"
            . "AUFGABE: Ueberzeugender Kommentar mit Kurs-Empfehlung.\n"
            . "1. Problem/Frage ernst nehmen + konkreter Tipp\n"
            . "2. Kurs als natuerliche Loesung empfehlen\n"
            . "3. Checkout-Link als CTA einbauen\n\n"
            . "KURS: \"{$course->title}\" ({$course->video_count} Videos)\n"
            . "Beschreibung: " . mb_substr($course->description ?? '', 0, 120) . "\n";

        if ($toolHint) $sys .= "{$toolHint} \xE2\x80\x94 erwaehne 1 Tool als Bonus wenn es zum Thema passt\n";
        if ($socialProof) $sys .= "Social Proof: {$socialProof}\n";
        if ($launchHint) $sys .= "{$launchHint}\n";
        if ($previewHint) $sys .= "{$previewHint}\n";
        if ($bestHookHint) $sys .= "\nFEEDBACK: {$bestHookHint}\n";

        $sys .= "\nCheckout: {$checkoutUrl}\n\n"
            . "REGELN:\n- Starte mit {$mention}\n- Max 400 Zeichen\n"
            . "- KEIN 'Ich hab da einen Kurs'\n- Nutzen betonen\n"
            . "- Link am Ende als: \xF0\x9F\x91\x89 [Link]\n- Max 1 Emoji\n- Kein Markdown";

        $result = $this->ai->chat($sys,
            [['role' => 'user', 'content' => "Beitrag:\n\"{$comment}\"\nAufhaenger: {$hook}"]],
            '', $wid, 0.85, 200
        );

        $reply = trim($result['content'] ?? '');
        if (empty($reply) || mb_strlen($reply) < 30) return null;

        if (!str_contains($reply, $checkoutUrl)) $reply .= "\n\xF0\x9F\x91\x89 {$checkoutUrl}";

        if (mb_strlen($reply) > 500) {
            $cut = mb_substr($reply, 0, 470);
            $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
            $reply = $lastDot > 50 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
            if (!str_contains($reply, $checkoutUrl)) $reply .= "\n\xF0\x9F\x91\x89 {$checkoutUrl}";
        }

        return $reply;
    }

    private function getBestHookFeedback(int $wid): string
    {
        $best = $this->db->queryOne(
            "SELECT hook_type, COUNT(*) as total, SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicks, SUM(CASE WHEN purchased_at IS NOT NULL THEN 1 ELSE 0 END) as sales FROM sales_reply_conversions WHERE webapp_id = ? AND hook_type IS NOT NULL GROUP BY hook_type ORDER BY sales DESC, clicks DESC LIMIT 1",
            [$wid]
        );
        if (!$best || (int)$best->total < 3) return '';
        $ctr = $best->total > 0 ? round(($best->clicks / $best->total) * 100) : 0;
        return "Hook-Typ '{$best->hook_type}' hat {$ctr}% CTR und {$best->sales} Verkaeufe — bevorzuge diesen Stil.";
    }

    public static function trackClick(int $wid, int $userId, int $courseId): void
    {
        $db = Database::getInstance();
        $db->execute("UPDATE sales_reply_conversions SET clicked_at = NOW() WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND clicked_at IS NULL ORDER BY created_at DESC LIMIT 1", [$wid, $userId, $courseId]);
    }

    public static function trackPurchase(int $wid, int $userId, int $courseId, float $value): void
    {
        $db = Database::getInstance();
        $db->execute("UPDATE sales_reply_conversions SET purchased_at = NOW(), purchase_value_eur = ? WHERE webapp_id = ? AND user_id = ? AND course_id = ? AND purchased_at IS NULL ORDER BY created_at DESC LIMIT 1", [$value, $wid, $userId, $courseId]);
    }

    private function extractHookType(string $hook): string
    {
        $lower = mb_strtolower($hook);
        if (preg_match('/(frust|problem|klappt nicht|schwierig)/i', $lower)) return 'frustration';
        if (preg_match('/(wie|frage|versteh)/i', $lower)) return 'frage';
        if (preg_match('/(lernen|weiterbilden|kurs|wissen)/i', $lower)) return 'lernwunsch';
        if (preg_match('/(hilfe|brauche|suche)/i', $lower)) return 'hilfe';
        return 'allgemein';
    }

    private function buildCheckoutUrl(int $wid, object $course, object $admin): string
    {
        $sub = $admin->subdomain ?? 'app';
        $base = "https://{$sub}.glulando.de";
        if (!empty($course->stripe_price_id)) return "{$base}/courses/{$course->id}/checkout";
        if (!empty($course->digistore_product_id)) return "https://www.digistore24.com/product/{$course->digistore_product_id}";
        return "{$base}/courses/{$course->id}";
    }
}
