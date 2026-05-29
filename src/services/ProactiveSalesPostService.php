<?php
/**
 * glulando.de — Proactive Sales Post Service v1.7
 * v1.7 (2026-05-29): + AiPostQualityFilter::passes() vor Insert.
 *      Blockt KI-Posts ohne Substanz (inhaltsleere Marketing-Header).
 * v1.6 (2026-05-22): + AdvertLabelEnforcer::enforce() als deterministischer
 *      Backstop vor dem Post-Insert. Vorher haftete die Werbekennzeichnung
 *      allein an AiComplianceTextRules (Prompt) — und der CTA-Link wird
 *      programmatisch angehaengt, bekam also nie ein Label. Jetzt analog
 *      CommunityAutoPostController v7.9 / FakeMemberExpertReplyService v3.13.
 * v1.5 (2026-05-09): + AiComplianceTextRules am Ende des System-Prompts.
 *      EU KI-VO Art. 50 + UWG: KI-Identitaetsklarstellung,
 *      Werbekennzeichnung, vorsichtige Preisaussagen.
 * v1.4: + AiSellingComplianceGuard (EU AI Act Art. 5/50). Service liefert
 *       jetzt nur noch fuer Tenants mit explizitem Opt-in
 *       (recommend_products=1) Posts. Defaults wurden DB-seitig auf 0
 *       gesetzt — bestehender SQL-Filter greift damit weiterhin, aber wir
 *       haerten den Check zusaetzlich pro Tenant ab.
 * v1.3: Filter — nur Kurse mit generation_status='ready' UND echtem Titel
 *       werden empfohlen. Verhindert Halluzinationen ueber leere Platzhalter-
 *       Kurse wie "Unbenanntes Dokument" / "Untitled".
 * v1.2: + FORMAT-Regeln im Prompt (Hook + Absaetze + CTA)
 * v1.1: Bugfix cp.last_watched_at -> cp.updated_at
 * v1.0: KI erkennt Muster -> eigenstaendige Coach-Posts
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ProactiveSalesPostService
{
    private Database $db;
    private AiService $ai;

    /** Filter-Snippet: nur Kurse mit echtem Inhalt sollen empfohlen werden. */
    private const COURSE_VALID_SQL = "
        c.generation_status = 'ready'
        AND c.title IS NOT NULL
        AND TRIM(c.title) <> ''
        AND c.title NOT LIKE 'Unbenannt%'
        AND c.title NOT LIKE 'Untitled%'
        AND c.title NOT LIKE 'Neuer Kurs%'
    ";

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai  = new AiService();
    }

    public function run(): array
    {
        $stats = ['posted' => 0, 'skipped' => 0, 'compliance_blocked' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, w.subdomain, w.name, cac.comment_style
             FROM webapps w
             JOIN community_ai_config cac ON cac.webapp_id = w.id
             WHERE w.status = 'active' AND cac.enabled = 1 AND cac.recommend_products = 1"
        );

        foreach ($webapps ?: [] as $wa) {
            $wid = (int)$wa->id;

            // v1.4: Compliance-Guard (EU AI Act). Auch wenn SQL-Filter schon
            // greift — defensive Doppelpruefung. Falls jemand den Flag manuell
            // umstellt aber DPA-Pflichten nicht erfuellt, blockiert der Guard.
            if (!AiSellingComplianceGuard::canDoProactiveSales($wid)) {
                $stats['compliance_blocked']++;
                continue;
            }

            // Max 1 proaktiver Sales-Post pro Tag
            $todayPost = $this->db->queryOne(
                "SELECT id FROM posts WHERE webapp_id = ? AND is_ai_generated = 1
                 AND JSON_EXTRACT(metadata, '$.type') = 'proactive_sales'
                 AND created_at > CURDATE() LIMIT 1",
                [$wid]
            );
            if ($todayPost) { $stats['skipped']++; continue; }

            $pattern = $this->detectPattern($wid);
            if (!$pattern) { $stats['skipped']++; continue; }

            $posted = $this->createProactivePost($wid, $wa, $pattern);
            if ($posted) $stats['posted']++;
            else $stats['skipped']++;
        }

        return $stats;
    }

    private function detectPattern(int $wid): ?array
    {
        // Pattern 1: Haeufiges Thema in letzten 3 Tagen — nur fuer ready-Kurse
        $sql = "SELECT c.course_id, COUNT(*) as cnt, co.title as course_title
                FROM course_interest_signals c
                JOIN courses co ON co.id = c.course_id
                WHERE c.webapp_id = ? AND c.created_at > DATE_SUB(NOW(), INTERVAL 3 DAY)
                  AND c.signal_type = 'detected'
                  AND " . str_replace('c.', 'co.', self::COURSE_VALID_SQL) . "
                GROUP BY c.course_id ORDER BY cnt DESC LIMIT 1";
        $topicCluster = $this->db->query($sql, [$wid]);
        if (!empty($topicCluster) && (int)$topicCluster[0]->cnt >= 3) {
            return [
                'type' => 'topic_cluster',
                'course_id' => (int)$topicCluster[0]->course_id,
                'count' => (int)$topicCluster[0]->cnt,
                'course_title' => $topicCluster[0]->course_title,
                'prompt_hint' => "{$topicCluster[0]->cnt} Members haben in den letzten 3 Tagen Fragen zum Thema \"{$topicCluster[0]->course_title}\" gestellt",
            ];
        }

        // Pattern 2: Kurs ohne Enrollments — nur ready-Kurse mit echtem Titel
        $sql2 = "SELECT c.id, c.title, c.description, c.price
                 FROM courses c
                 WHERE c.webapp_id = ? AND c.status = 'published'
                   AND " . self::COURSE_VALID_SQL . "
                   AND (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) = 0
                   AND c.created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
                 ORDER BY c.created_at DESC LIMIT 1";
        $emptyCourse = $this->db->queryOne($sql2, [$wid]);
        if ($emptyCourse) {
            return [
                'type' => 'empty_course',
                'course_id' => (int)$emptyCourse->id,
                'course_title' => $emptyCourse->title,
                'prompt_hint' => "Der Kurs \"{$emptyCourse->title}\" hat noch 0 Teilnehmer — mach ihn bekannt",
            ];
        }

        // Pattern 3: Members stecken fest — nur ready-Kurse
        $sql3 = "SELECT cp.course_id, co.title, COUNT(DISTINCT cp.user_id) as stuck_count
                 FROM course_progress cp
                 JOIN courses co ON co.id = cp.course_id
                 WHERE co.webapp_id = ? AND cp.completed = 0
                   AND cp.updated_at < DATE_SUB(NOW(), INTERVAL 5 DAY)
                   AND cp.progress_percent BETWEEN 20 AND 80
                   AND " . str_replace('c.', 'co.', self::COURSE_VALID_SQL) . "
                 GROUP BY cp.course_id ORDER BY stuck_count DESC LIMIT 1";
        $stuckMembers = $this->db->queryOne($sql3, [$wid]);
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

        // v1.3: Defensive Validierung — Course-Status koennte sich seit detectPattern geaendert haben
        $title = trim((string)($course->title ?? ''));
        if (
            ($course->generation_status ?? '') !== 'ready'
            || $title === ''
            || stripos($title, 'unbenannt') === 0
            || stripos($title, 'untitled') === 0
            || stripos($title, 'neuer kurs') === 0
        ) {
            error_log("ProactiveSalesPost: Skipping course #{$courseId} — invalid title or not ready");
            return false;
        }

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
        $coachName = trim(($admin->first_name ?? '') ?: ($admin->name ?? ''));

        $sys = "Du bist Coach in der Community \"{$wa->name}\". Stil: {$style}\n\n"
            . "AUFGABE: Schreibe einen eigenstaendigen Community-Post (KEIN Kommentar!).\n"
            . "Muster erkannt: {$pattern['prompt_hint']}\n\n"
            . "KURS: \"{$course->title}\" ({$course->video_count} Videos)\n"
            . "Checkout: {$checkoutUrl}\n\n"
            . "REGELN:\n"
            . "- 100-250 Woerter. Persoenlich, wie ein Coach-Update.\n"
            . "- Gib 1-2 echte Tipps (Mehrwert zuerst).\n"
            . "- Empfiehl den Kurs als natuerliche Vertiefung.\n"
            . "- Kein Markdown, keine Sterne. Max 2 Emojis. Wie ein echtes Social-Media-Post.\n"
            . "- Kein 'Ich hab da einen Kurs' — zeig den NUTZEN.\n\n"
            . "FORMAT (PFLICHT):\n"
            . "1. HOOK: 1 kurzer Satz — eine Beobachtung oder Frage an die Community.\n"
            . "2. LEERZEILE (\\n\\n).\n"
            . "3. HAUPTTEIL: 1-2 Absaetze, max. 3 Saetze pro Absatz. Trenne Absaetze mit \\n\\n.\n"
            . "4. LEERZEILE (\\n\\n).\n"
            . "5. CTA mit Checkout-Link auf eigener Zeile.\n"
            . "Kein Block-Text. Lieber kurze Saetze und Atempausen.";

        // v1.5: EU KI-VO Art. 50 + UWG - Pflicht-Regeln am Ende
        try {
            $sys .= AiComplianceTextRules::block('auto_post', $coachName, true);
        } catch (\Throwable $e) { error_log("[ProactiveSalesPost] ComplianceRules: " . $e->getMessage()); }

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

            // v1.6: Werbe-Label-Backstop (UWG §5a Abs. 4) — deterministisch, idempotent.
            // Greift auch fuer den programmatisch angehaengten CTA-Link oben.
            $content = AdvertLabelEnforcer::enforce($content);

            // v1.7: Quality-Filter blockt inhaltsleere Marketing-Header-Posts.
            if (!AiPostQualityFilter::passes($content, 'ProactiveSales')) {
                return false;
            }

            $metadata = json_encode(['type' => 'proactive_sales', 'pattern' => $pattern['type'], 'course_id' => $courseId]);
            $postId = $this->db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, is_ai_generated, metadata, likes_count, comments_count, created_at, last_activity_at)
                 VALUES (?, ?, ?, 1, ?, 0, 0, NOW(), NOW())",
                [$wid, $admin->id, $content, $metadata]
            );

            if ($postId) {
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
