<?php
/**
 * glulando.de — Sales Reply Service v2.7
 * v2.7: + KURS-CTA ZEIGT IN DEN KURSE-SPACE.
 *       Ohne Stripe/DS24-Produkt lieferte buildCheckoutUrl bisher
 *       "{base}/courses/{ID}". Die SPA-Route /courses/{slug} loest aber
 *       AUSSCHLIESSLICH ueber den Slug auf (MemberCourseController::
 *       getCourse) — die numerische ID endete in "Kurs nicht gefunden".
 *       Ausserdem ist die Standalone-Kursseite gar nicht das gewuenschte
 *       Ziel: der Interessent soll im Feed bleiben. Jetzt wird der
 *       Community-Space vom Typ 'course' verlinkt
 *       ("{base}/dashboard?openSpace={id}") — dieser Weg ist im Frontend
 *       bereits etabliert (community-wa-open-space-from-url.js).
 *       Fallback-Kette: DS24/Stripe unveraendert -> Kurse-Space ->
 *       /courses/{slug} -> /courses.
 * v2.6: + UWG \xC2\xA75a / KI-VO Werbe-Kennzeichnung im Reply
 *       - Prefix "\xF0\x9F\x93\xA2 Anzeige" wird automatisch dem Reply vorangestellt
 *       - Disclosure-Footer (Provisionshinweis) wird angeh\xC3\xA4ngt
 *       - System-Prompt-Hinweis dass es Werbung ist
 *       Kombiniert mit Frontend-Badge (member-sales-comment-ad-badge.js)
 *       und KI-Disclaimer-Modal v1.2.
 * v2.5: + SalesReplyPushNotifier
 * v2.4: + SalesGuardService Integration
 * v2.3: + Max 2 AI-Replies pro Post | Reply von zufaelligem Fake-Expert
 * v2.2: FIX Endlos-Loop-Guard
 * v2.1: + Bonus-Tools als Verkaufsargument
 * v2.0: + Queue, CTA-Button, Conversion-Tracking
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesReplyService
{
    private const MAX_AI_REPLIES_PER_POST = 2;

    // v2.6: Werbe-Kennzeichnung (UWG \xC2\xA75a) — wird vor jedem Reply gesetzt
    private const AD_PREFIX = "\xF0\x9F\x93\xA2 Anzeige\n\n";
    private const AD_FOOTER = "\n\n\xE2\x80\x94\n\xE2\x84\xB9\xEF\xB8\x8F Provisionslink \xE2\x80\x94 bei Kauf erh\xC3\xA4lt der Coach eine Verg\xC3\xBCtung.";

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
        $block = SalesGuardService::blockReason($wid, $memberId, $postId);
        if ($block) {
            error_log("[SalesReply] Skip post {$postId} user {$memberId}: {$block}");
            return null;
        }

        $aiCount = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM comments WHERE post_id = ? AND is_ai_reply = 1",
            [$postId]
        );
        if ($aiCount && (int)$aiCount->cnt >= self::MAX_AI_REPLIES_PER_POST) {
            error_log("[SalesReply] Skip post {$postId}: Max " . self::MAX_AI_REPLIES_PER_POST . " AI-Replies erreicht");
            return null;
        }

        $lastAiReply = $this->db->queryOne(
            "SELECT id, created_at FROM comments
             WHERE post_id = ? AND is_ai_reply = 1 AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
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

        // v2.7: slug mitlesen (Fallback-Ziel, wenn kein Kurse-Space existiert)
        $course = $this->db->queryOne(
            "SELECT c.id, c.title, c.slug, c.description, c.price, c.access_level, c.target_audience,
                    c.launch_price, c.launch_price_until, c.free_preview_count,
                    c.stripe_price_id, c.digistore_product_id, c.niche,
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

        // v2.6: Werbe-Kennzeichnung wrappen (UWG \xC2\xA75a)
        $reply = self::AD_PREFIX . $reply . self::AD_FOOTER;

        $expert = $this->pickExpertFakeMember($wid, (string)($course->niche ?? ''));
        if ($expert) {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, is_ai_reply, fake_member_id, display_name_override, avatar_url_override, created_at)
                 VALUES (?, ?, ?, 1, ?, ?, ?, NOW())",
                [$postId, (int)$admin->id, $reply, (int)$expert->id, $expert->display_name, $expert->avatar_url]
            );
            $coachName = $expert->display_name;
        } else {
            $commentId = $this->db->insert(
                "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at) VALUES (?, ?, ?, 1, NOW())",
                [$postId, (int)$admin->id, $reply]
            );
            $coachName = $admin->bubble_coach_name ?: $admin->first_name ?: $admin->name ?: 'Coach';
        }

        $this->db->execute("UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?", [$postId]);

        if ($commentId) {
            try { (new CommentNotificationService())->notify($postId, $commentId, $coachName, (int)$admin->id); } catch (\Throwable $e) {}

            try {
                (new SalesReplyPushNotifier())->sendReplyPush(
                    $wid, $postId, $commentId, $memberId, $coachName, $reply, $courseId
                );
            } catch (\Throwable $e) {
                error_log("[SalesReply] Push failed: " . $e->getMessage());
            }

            $this->db->insert(
                "INSERT INTO sales_reply_conversions (webapp_id, user_id, course_id, reply_comment_id, checkout_url, hook_type, source, created_at) VALUES (?, ?, ?, ?, ?, ?, 'community_reply', NOW())",
                [$wid, $memberId, $courseId, $commentId, $checkoutUrl, $this->extractHookType($hook)]
            );
            ProductRecommendationService::logEvent($wid, 'sales_reply_posted', $memberId, $courseId, 0, 1, [
                'post_id' => $postId, 'comment_id' => $commentId, 'checkout_url' => $checkoutUrl,
                'fake_member_id' => $expert ? (int)$expert->id : null,
                'ad_labeled' => true, // v2.6: Audit-Trail
            ]);
        }

        return $commentId;
    }

    private function pickExpertFakeMember(int $wid, string $niche): ?object
    {
        $nicheLower = mb_strtolower(trim($niche));
        if ($nicheLower !== '') {
            $matched = $this->db->queryOne(
                "SELECT id, display_name, avatar_url FROM fake_community_members
                 WHERE webapp_id = ? AND is_active = 1 AND persona_type IN ('expert','storyteller')
                   AND specialty IS NOT NULL AND LOWER(?) LIKE CONCAT('%', LOWER(specialty), '%')
                 ORDER BY RAND() LIMIT 1",
                [$wid, $nicheLower]
            );
            if ($matched) return $matched;
        }
        return $this->db->queryOne(
            "SELECT id, display_name, avatar_url FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND persona_type IN ('expert','storyteller')
             ORDER BY RAND() LIMIT 1",
            [$wid]
        );
    }

    private function generateSalesReply(
        int $wid, string $comment, string $memberFirst, object $course,
        string $checkoutUrl, string $socialProof, string $launchHint,
        string $previewHint, string $hook, string $bestHookHint, string $toolHint = ''
    ): ?string {
        $coachStyle = $this->db->queryOne("SELECT comment_style FROM community_ai_config WHERE webapp_id = ?", [$wid]);
        $style = $coachStyle->comment_style ?? 'motivierend, kompetent, nahbar';
        $mention = $memberFirst ? "@{$memberFirst} " : '';

        // v2.6: Werbe-Hinweis im System-Prompt
        $sys = "Du bist ein erfahrenes Community-Mitglied. Stil: {$style}\n\n"
            . "WICHTIG: Dein Kommentar ist eine Produktempfehlung mit Provisionslink (Werbung).\n"
            . "Die Plattform setzt automatisch eine 'Anzeige'-Kennzeichnung dazu — du musst sie nicht selbst schreiben.\n\n"
            . "AUFGABE: Hilfreicher Kommentar mit Kurs-Empfehlung aus Peer-Perspektive.\n"
            . "1. Problem/Frage ernst nehmen + konkreter Tipp\n"
            . "2. Kurs als natuerliche Loesung empfehlen (ehrlich, nicht aufdringlich)\n"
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
            . "- KEIN 'Ich hab da einen Kurs' / kein aggressiver Hard-Sell\n- Nutzen ehrlich betonen\n"
            . "- Link am Ende als: \xF0\x9F\x91\x89 [Link]\n- Max 1 Emoji\n- Kein Markdown\n"
            . "- Schreibe NICHT 'Anzeige' oder 'Werbung' selbst — die Plattform tut das automatisch";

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

        // v2.7: Kein externer Checkout -> Kurse-Space im Feed statt Standalone-Seite.
        // Die numerische Kurs-ID war hier nie aufloesbar (Route erwartet den Slug).
        try {
            $space = $this->db->queryOne(
                "SELECT id FROM community_spaces
                  WHERE webapp_id = ? AND space_type = 'course' AND status = 'active'
                  ORDER BY sort_order ASC, id ASC LIMIT 1",
                [$wid]
            );
            if ($space && (int)$space->id > 0) {
                return "{$base}/dashboard?openSpace=" . (int)$space->id;
            }
        } catch (\Throwable $e) {
            error_log('[SalesReply] Kurse-Space-Lookup fehlgeschlagen: ' . $e->getMessage());
        }

        $slug = trim((string)($course->slug ?? ''));
        return $slug !== '' ? "{$base}/courses/{$slug}" : "{$base}/courses";
    }
}
