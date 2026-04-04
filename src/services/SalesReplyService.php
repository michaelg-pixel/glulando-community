<?php
/**
 * glulando.de — Sales Reply Service v1.0
 * Generiert ueberzeugende Community-Replies mit Kurs-Empfehlung + Checkout-Link.
 *
 * Aufgerufen vom SalesSignalDetector wenn ein Kaufsignal erkannt wird.
 * Postet als Admin/Coach im Community-Feed — oeffentlich, mit Social Proof.
 *
 * Kein plumpes "Ich hab da einen Kurs" — sondern:
 * Problem ansprechen → Loesung zeigen → Social Proof → CTA mit Checkout-Link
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

    /**
     * Erstellt einen ueberzeugenden Community-Reply mit Checkout-Link.
     * Returnt comment_id oder null bei Fehler/Skip.
     */
    public function postSalesReply(int $wid, int $postId, int $memberId, int $courseId, string $memberComment, string $hook): ?int
    {
        // Kurs laden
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

        // Admin laden
        $admin = $this->db->queryOne(
            "SELECT u.id, u.first_name, u.name, w.bubble_coach_name, w.subdomain
             FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        if (!$admin) return null;

        // Checkout-URL bauen
        $checkoutUrl = $this->buildCheckoutUrl($wid, $course, $admin);

        // Member-Name fuer @mention
        $member = $this->db->queryOne("SELECT first_name, name FROM users WHERE id = ?", [$memberId]);
        $memberFirst = $member->first_name ?: explode(' ', $member->name ?? '')[0] ?: '';

        // Social Proof
        $enrollCount = (int)$course->enrollments;
        $socialProof = $enrollCount > 5
            ? "{$enrollCount} Members machen den Kurs bereits"
            : ($enrollCount > 0 ? "Andere Members arbeiten bereits damit" : "");

        // Launch-Preis?
        $launchHint = '';
        if ($course->launch_price && $course->launch_price_until && strtotime($course->launch_price_until) > time()) {
            $days = (int)ceil((strtotime($course->launch_price_until) - time()) / 86400);
            $launchHint = "Launch-Preis: {$course->launch_price} EUR (noch {$days} Tage)";
        }

        // Free Preview?
        $previewHint = '';
        if ((int)($course->free_preview_count ?? 0) > 0) {
            $previewHint = "Die ersten {$course->free_preview_count} Videos kannst du kostenlos anschauen";
        }

        // KI-Prompt fuer ueberzeugenden Reply
        $reply = $this->generateSalesReply(
            $wid, $memberComment, $memberFirst, $course, $checkoutUrl,
            $socialProof, $launchHint, $previewHint, $hook
        );

        if (!$reply) return null;

        // Als Kommentar posten (vom Admin)
        $commentId = $this->db->insert(
            "INSERT INTO comments (post_id, user_id, content, is_ai_reply, created_at)
             VALUES (?, ?, ?, 1, NOW())",
            [$postId, $admin->id, $reply]
        );

        $this->db->execute(
            "UPDATE posts SET comments_count = comments_count + 1, last_activity_at = NOW() WHERE id = ?",
            [$postId]
        );

        // Notification an den Member
        if ($commentId) {
            $coachName = $admin->bubble_coach_name ?: $admin->first_name ?: $admin->name ?: 'Coach';
            try {
                (new CommentNotificationService())->notify($postId, $commentId, $coachName, (int)$admin->id);
            } catch (\Throwable $e) {}
        }

        // Revenue-Event tracken
        ProductRecommendationService::logEvent($wid, 'sales_reply_posted', $memberId, $courseId, 0, 1, [
            'post_id' => $postId,
            'comment_id' => $commentId,
            'checkout_url' => $checkoutUrl,
        ]);

        return $commentId;
    }

    private function generateSalesReply(
        int $wid, string $comment, string $memberFirst, object $course,
        string $checkoutUrl, string $socialProof, string $launchHint,
        string $previewHint, string $hook
    ): ?string {
        $coachStyle = $this->db->queryOne(
            "SELECT comment_style, comment_prompt FROM community_ai_config WHERE webapp_id = ?",
            [$wid]
        );
        $style = $coachStyle->comment_style ?? 'motivierend, kompetent, nahbar';

        $mention = $memberFirst ? "@{$memberFirst} " : '';

        $sys = "Du bist ein erfahrener Coach der in der Community antwortet.\n"
            . "Stil: {$style}\n\n"
            . "DEINE AUFGABE:\n"
            . "Schreibe einen ueberzeugenden Community-Kommentar der:\n"
            . "1. Das Problem/die Frage des Members ernst nimmt\n"
            . "2. Einen konkreten Tipp gibt (echten Mehrwert)\n"
            . "3. Den Kurs als natuerliche Loesung empfiehlt\n"
            . "4. Den Checkout-Link einbaut\n\n"
            . "KURS-DETAILS:\n"
            . "- Titel: \"{$course->title}\"\n"
            . "- Videos: {$course->video_count}\n"
            . "- Beschreibung: " . mb_substr($course->description ?? '', 0, 150) . "\n";

        if ($socialProof) $sys .= "- Social Proof: {$socialProof}\n";
        if ($launchHint) $sys .= "- {$launchHint}\n";
        if ($previewHint) $sys .= "- {$previewHint}\n";
        if ($course->target_audience) $sys .= "- Zielgruppe: {$course->target_audience}\n";

        $sys .= "\n- Checkout-Link: {$checkoutUrl}\n\n"
            . "REGELN:\n"
            . "- Starte mit {$mention} (direkte Ansprache)\n"
            . "- Max 400 Zeichen. Knackig, nicht lang.\n"
            . "- KEIN 'Ich hab da einen Kurs'. Stattdessen: Zeig WARUM der Kurs hilft.\n"
            . "- Nutzen und Ergebnis betonen, nicht Features.\n"
            . "- Checkout-Link am Ende als klarer CTA einbauen.\n"
            . "- Kein Markdown. Klartext mit dem Link als URL.\n"
            . "- Maximal 1 Emoji.\n"
            . "- Wie ein echter Coach der einem Freund einen Rat gibt.\n\n"
            . "BEISPIEL-STRUKTUR (nicht kopieren, nur Inspiration):\n"
            . "\"@Max genau das Thema hatte ich letzte Woche mit 3 Members. "
            . "Kurz-Tipp: [konkreter Tipp]. Wenn du das komplett durchziehen willst, "
            . "schau dir [Kurstitel] an — [Ergebnis/Nutzen]. "
            . "[Social Proof]. Hier: [Link]\"";

        $result = $this->ai->chat(
            $sys,
            [['role' => 'user', 'content' => "Kommentar des Members:\n\"{$comment}\"\n\nAufhaenger: {$hook}"]],
            '', $wid, 0.85, 200
        );

        $reply = trim($result['content'] ?? '');
        if (empty($reply) || mb_strlen($reply) < 30) return null;

        // Sicherstellen dass der Checkout-Link enthalten ist
        if (!str_contains($reply, $checkoutUrl)) {
            $reply .= "\n\n\xF0\x9F\x91\x89 {$checkoutUrl}";
        }

        // Char-Limit
        if (mb_strlen($reply) > 500) {
            $cut = mb_substr($reply, 0, 480);
            $lastDot = max((int)mb_strrpos($cut, '.'), (int)mb_strrpos($cut, '!'), (int)mb_strrpos($cut, '?'));
            $reply = $lastDot > 50 ? mb_substr($cut, 0, $lastDot + 1) : $cut;
            if (!str_contains($reply, $checkoutUrl)) {
                $reply .= "\n\xF0\x9F\x91\x89 {$checkoutUrl}";
            }
        }

        return $reply;
    }

    /**
     * Baut die Checkout-URL basierend auf verfuegbaren Payment-Providern.
     */
    private function buildCheckoutUrl(int $wid, object $course, object $admin): string
    {
        $sub = $admin->subdomain ?? 'app';
        $base = "https://{$sub}.glulando.de";

        // Stripe hat Prioritaet (embedded checkout)
        if (!empty($course->stripe_price_id)) {
            return "{$base}/courses/{$course->id}/checkout";
        }

        // Digistore24 Fallback
        if (!empty($course->digistore_product_id)) {
            return "https://www.digistore24.com/product/{$course->digistore_product_id}";
        }

        // Free oder kein Payment → Kurs-Detailseite
        if ($course->access_level === 'free' || (float)($course->price ?? 0) === 0.0) {
            return "{$base}/courses/{$course->id}";
        }

        // Fallback: Kurs-Detailseite
        return "{$base}/courses/{$course->id}";
    }
}
