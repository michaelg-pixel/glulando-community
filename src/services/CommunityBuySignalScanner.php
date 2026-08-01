<?php
/**
 * glulando.de — CommunityBuySignalScanner v1.1
 *
 * v1.1 (2026-08-01): Reply-Delay 3 Min -> 20-30 Min (randomisiert). Angleichung
 *      an SalesSignalDetector v4.7 / Community-First-Delay. 3 Min wirkte
 *      robotic und liess echten Membern keinen Raum zu reagieren.
 *
 * Phase-3-Komponente: Erkennt Kaufsignale in Member-Folge-Kommentaren und
 * leitet an den existierenden SalesReplyService (sales_reply_queue) weiter.
 *
 * Flow:
 *   1) Member postet Frage -> KI-Experte antwortet mit Kurs-Empfehlung.
 *   2) Member antwortet mit Kaufsignal ("was kostet", "wo kann ich kaufen"...).
 *   3) Dieser Scanner erkennt das Signal, findet den passenden Paid-Kurs
 *      (aus Expert-Kommentar oder via Recommender) und legt einen Eintrag
 *      in sales_reply_queue ab.
 *   4) SalesReplyService::processQueue() postet dann die Sales-Antwort
 *      vom Community-Fake-Expert mit Checkout-Link.
 *
 * Voraussetzungen:
 *   - community_ai_config.sales_replies_enabled = 1
 *   - feature_flag 'sales_agent' enabled fuer die webapp
 *   - Mindestens 1 paid Kurs (access_level != 'free') existiert
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CommunityBuySignalScanner
{
    private Database $db;

    /** Nur Kaufsignal-Member-Kommentare der letzten N Minuten scannen */
    private const LOOKBACK_MINUTES = 30;

    /** Min. Alter des Member-Kommentars bevor er ueberhaupt gescannt wird */
    private const REPLY_DELAY_MINUTES = 2;

    /** v1.1: Verzoegerung bis die Sales-Antwort gepostet wird (Minuten) */
    private const POST_DELAY_MIN = 20;
    private const POST_DELAY_MAX = 30;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Haupt-Einstieg fuer den Cron-Runner.
     * @return array{scanned:int, queued:int, skipped:int}
     */
    public function scanAll(): array
    {
        $stats = ['scanned' => 0, 'queued' => 0, 'skipped' => 0];

        $webapps = $this->db->query(
            "SELECT cac.webapp_id FROM community_ai_config cac
             WHERE cac.sales_replies_enabled = 1"
        );
        foreach ($webapps ?: [] as $w) {
            try {
                $r = $this->scanWebapp((int)$w->webapp_id);
                $stats['scanned'] += $r['scanned'];
                $stats['queued']  += $r['queued'];
                $stats['skipped'] += $r['skipped'];
            } catch (\Throwable $e) {
                error_log("[BuySignalScanner] wid={$w->webapp_id}: " . $e->getMessage());
            }
        }
        return $stats;
    }

    public function scanWebapp(int $wid): array
    {
        $stats = ['scanned' => 0, 'queued' => 0, 'skipped' => 0];

        // Feature-Flag pruefen
        $flag = $this->db->queryOne(
            "SELECT enabled FROM feature_flags WHERE webapp_id = ? AND feature = 'sales_agent'", [$wid]
        );
        if (!$flag || (int)$flag->enabled !== 1) return $stats;

        // Member-Kommentare der letzten LOOKBACK_MINUTES in Posts mit Expert-Reply
        $candidates = $this->db->query(
            "SELECT c.id as comment_id, c.post_id, c.user_id, c.content, c.created_at
             FROM comments c
             JOIN users u ON u.id = c.user_id
             JOIN posts p ON p.id = c.post_id
             WHERE p.webapp_id = ?
               AND u.role IN ('member','free')
               AND c.fake_member_id IS NULL
               AND c.is_ai_reply = 0
               AND c.created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
               AND c.created_at <= DATE_SUB(NOW(), INTERVAL ? MINUTE)
               AND p.ai_commented = 1
               AND NOT EXISTS (
                   SELECT 1 FROM sales_reply_queue srq
                   WHERE srq.comment_id = c.id
               )
             ORDER BY c.created_at DESC
             LIMIT 20",
            [$wid, self::LOOKBACK_MINUTES, self::REPLY_DELAY_MINUTES]
        );

        if (empty($candidates)) return $stats;

        $detector = new SalesIntentDetector();

        foreach ($candidates as $c) {
            $stats['scanned']++;

            $result = $detector->detect($c->content, $wid, (int)$c->user_id);
            if (!$result['should_route_to_sales']) { $stats['skipped']++; continue; }

            $courseId = $this->resolveCourseId($wid, (int)$c->post_id, $c->content);
            if (!$courseId) { $stats['skipped']++; continue; }

            // v1.1: randomisierte Verzoegerung 20-30 Min statt fix 3 Min
            $delayMin = rand(self::POST_DELAY_MIN, self::POST_DELAY_MAX);

            // Queue-Entry
            try {
                $this->db->insert(
                    "INSERT INTO sales_reply_queue
                       (webapp_id, post_id, comment_id, user_id, course_id, member_text, hook, source_type, status, process_after, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'community_comment', 'pending', DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                    [$wid, (int)$c->post_id, (int)$c->comment_id, (int)$c->user_id, $courseId,
                     mb_substr($c->content, 0, 500), $result['matched_keyword'] ?? $result['signal'], $delayMin]
                );
                $stats['queued']++;
                error_log("[BuySignalScanner] wid={$wid} comment={$c->comment_id} signal={$result['signal']} course={$courseId} delay={$delayMin}m");
            } catch (\Throwable $e) {
                error_log("[BuySignalScanner] insert failed: " . $e->getMessage());
                $stats['skipped']++;
            }
        }

        return $stats;
    }

    /**
     * Findet die passende Kurs-ID fuer einen Post.
     * Priorisiert paid Kurse (nicht access_level='free').
     *
     * Strategie:
     *   a) Scanne Expert-Kommentare im Thread nach /courses/{id} Links.
     *      Wenn Paid-Kurs gefunden -> nimm den.
     *   b) Fallback: Recommender auf Basis des Original-Posts.
     */
    private function resolveCourseId(int $wid, int $postId, string $commentText): ?int
    {
        // a) Kurs-IDs aus Expert-Kommentaren im Thread extrahieren
        $experts = $this->db->query(
            "SELECT content FROM comments
             WHERE post_id = ? AND fake_member_id IS NOT NULL
             ORDER BY created_at DESC LIMIT 5", [$postId]
        );
        $candidateIds = [];
        foreach ($experts ?: [] as $e) {
            if (preg_match_all('#/courses/(\d+)#', $e->content, $m)) {
                foreach ($m[1] as $id) $candidateIds[(int)$id] = true;
            }
        }

        if (!empty($candidateIds)) {
            $ids = array_keys($candidateIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $params = array_merge($ids, [$wid]);
            // Bevorzuge paid Kurse
            $paid = $this->db->queryOne(
                "SELECT id FROM courses WHERE id IN ($placeholders) AND webapp_id = ?
                 AND status = 'published' AND access_level != 'free'
                 ORDER BY FIELD(access_level,'premium','member') LIMIT 1", $params
            );
            if ($paid) return (int)$paid->id;
        }

        // b) Fallback: Recommender mit Original-Post-Text
        $post = $this->db->queryOne("SELECT content FROM posts WHERE id = ?", [$postId]);
        $searchText = ($post->content ?? '') . ' ' . $commentText;

        try {
            $rec = new ExpertCourseRecommender();
            $recs = $rec->findRelevantCourses($wid, '', $searchText);
            if (!empty($recs['paid']['id'])) return (int)$recs['paid']['id'];
        } catch (\Throwable $e) {
            error_log("[BuySignalScanner] recommender: " . $e->getMessage());
        }

        // c) Letzter Fallback: irgendein published paid Kurs
        $any = $this->db->queryOne(
            "SELECT id FROM courses WHERE webapp_id = ? AND status = 'published'
             AND access_level != 'free'
             ORDER BY id DESC LIMIT 1", [$wid]
        );
        return $any ? (int)$any->id : null;
    }
}
