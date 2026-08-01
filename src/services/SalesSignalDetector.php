<?php
/**
 * glulando.de — Sales Signal Detector v4.7
 * v4.7 (2026-08-01): Antwort-Delay 3-8 Min -> 20-30 Min. Angleichung an den
 *       Community-First-Delay (FakeMemberExpertReplyService v3.21, 60 Min).
 *       Sales-Replies duerfen schneller sein als Fachantworten, aber 3-8 Min
 *       wirkte robotic und liess echten Membern keinen Raum zu reagieren.
 * v4.6 (2026-05-06): Member/Free-Filter konsistent + Schutz gegen KI-Comments.
 *       - u.role IN ('member','free') statt nur 'member' (free-Member werden sonst ignoriert)
 *       - c.fake_member_id IS NULL (verhindert SalesSignal-Trigger auf KI-Experten-Comments)
 *       - p.fake_member_id IS NULL als Belt-and-Suspenders zusaetzlich zu is_ai_generated=0
 * v4.5: + Relevance-Threshold (>=70) im AI-Call — verhindert unpassende Kurs-Empfehlungen.
 *       Beispiel-Bug: Frage "Wie kann ich mit insta Geld verdienen" -> Kurs
 *       "Die 5 haeufigsten Fehler beim Empfehlen vermeiden" empfohlen, weil
 *       KI gezwungen war IRGENDEINEN Kurs zu liefern. Jetzt: relevance unter 70 = kein Signal.
 * v4.4: + SalesGuardService Integration (Kill-Switch, Opt-out, Cooldown) | Negativ-Intent -> persistent Opt-out
 * v4.3: + Negativ-Intent-Guard: stoppt Sales-Signal bei Ablehnungs-Keywords
 * v4.2: FIX — Queue-Dedup auf DB-Ebene (verhindert Duplikate auch bei failed/skipped)
 * v4.1: Bugfix — doppeltes p.id in Posts-Query bereinigt
 * v4.0: + Dedizierter Sales-Chatraum mit Voice-Clone
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesSignalDetector
{
    /** v4.5: Mindest-Relevance fuer eine Kurs-Empfehlung. Darunter -> kein Signal. */
    private const MIN_RELEVANCE = 70;

    /** v4.7: Verzoegerung bis die Sales-Antwort gepostet wird (Minuten). */
    private const REPLY_DELAY_MIN = 20;
    private const REPLY_DELAY_MAX = 30;

    /** v4.3: Negativ-Keywords — wenn eines vorkommt -> kein Sales-Signal + Opt-out */
    private const NEGATIVE_KEYWORDS = [
        'kein interesse', 'keine interesse', 'nicht interessiert',
        'kein bock', 'nervt', 'spam', 'werbung stoppen', 'keine werbung',
        'lass mich', 'lasst mich', 'hoer auf', 'hör auf',
        'aufhoeren', 'aufhören', 'stopp', 'bitte stop',
        'nicht mehr', 'unerwuenscht', 'unerwünscht',
        'verarsch', 'nervig', 'penetrant',
        'kein verkauf', 'kein kurs', 'keine empfehlung',
        'ich will nicht', 'kein angebot',
        'not interested', 'unsubscribe', 'leave me alone',
    ];

    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function run(): array
    {
        $stats = ['detected' => 0, 'queued' => 0, 'rooms' => 0, 'skipped' => 0, 'opted_out' => 0];

        $webapps = $this->db->query(
            "SELECT w.id FROM webapps w
             JOIN community_ai_config cac ON cac.webapp_id = w.id
             WHERE w.status = 'active' AND cac.enabled = 1 AND cac.recommend_products = 1"
        );

        foreach ($webapps ?: [] as $wa) {
            $wid = (int)$wa->id;

            // v4.4: Kill-Switch pro WebApp
            if (SalesGuardService::isKillSwitchActive($wid)) {
                $stats['skipped']++;
                continue;
            }

            $courses = $this->db->query(
                "SELECT id, title, description, niche, target_audience
                 FROM courses WHERE webapp_id = ? AND status = 'published'", [$wid]
            );
            if (empty($courses)) continue;

            // v4.6: + c.fake_member_id IS NULL + role free auch erlaubt
            $comments = $this->db->query(
                "SELECT c.id, c.content, c.user_id, c.post_id, 'comment' as src, u.name as user_name, u.first_name
                 FROM comments c JOIN users u ON u.id = c.user_id JOIN posts p ON p.id = c.post_id
                 WHERE p.webapp_id = ? AND c.is_ai_reply = 0 AND c.fake_member_id IS NULL
                   AND c.created_at > DATE_SUB(NOW(), INTERVAL 20 MINUTE)
                   AND u.role IN ('member','free')
                   AND c.id NOT IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(signal_data, '$.comment_id')) AS UNSIGNED)
                       FROM course_interest_signals WHERE webapp_id = ? AND signal_type = 'detected' AND JSON_EXTRACT(signal_data, '$.source') = 'comment')
                 ORDER BY c.created_at DESC LIMIT 10", [$wid, $wid]
            );

            // v4.6: + p.fake_member_id IS NULL + role free auch erlaubt
            $posts = $this->db->query(
                "SELECT p.id, p.id as post_id, p.content, p.user_id, 'post' as src, u.name as user_name, u.first_name
                 FROM posts p JOIN users u ON u.id = p.user_id
                 WHERE p.webapp_id = ? AND p.is_ai_generated = 0 AND p.fake_member_id IS NULL
                   AND p.created_at > DATE_SUB(NOW(), INTERVAL 20 MINUTE)
                   AND u.role IN ('member','free')
                   AND p.id NOT IN (SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(signal_data, '$.post_id')) AS UNSIGNED)
                       FROM course_interest_signals WHERE webapp_id = ? AND signal_type = 'detected' AND JSON_EXTRACT(signal_data, '$.source') = 'post')
                 ORDER BY p.created_at DESC LIMIT 10", [$wid, $wid]
            );

            foreach (array_merge($comments ?: [], $posts ?: []) as $item) {
                $src = $item->src ?? 'comment';
                $pid = (int)$item->post_id;
                $cid = $src === 'comment' ? (int)$item->id : null;
                $uid = (int)$item->user_id;

                // v4.4: User-Opt-out pruefen — wenn opt-out, als handled markieren, NICHT queuen
                if (SalesGuardService::isUserOptedOut($wid, $uid)) {
                    $this->markAsSalesHandled($wid, $pid, $cid);
                    $stats['opted_out']++;
                    continue;
                }

                // v4.2 GUARD: Bereits ein Queue-Eintrag fuer diesen Post/Comment in den letzten 24h?
                $dupe = $cid
                    ? $this->db->queryOne("SELECT id FROM sales_reply_queue WHERE comment_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) LIMIT 1", [$cid])
                    : $this->db->queryOne("SELECT id FROM sales_reply_queue WHERE post_id = ? AND source_type = 'post' AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) LIMIT 1", [$pid]);
                if ($dupe) { $stats['skipped']++; continue; }

                // v4.4: Negativ-Intent -> persistent Opt-out registrieren
                if ($this->hasNegativeIntent($item->content)) {
                    SalesGuardService::registerUserOptOut($wid, $uid, 'negative_intent', $item->content);
                    $this->markAsSalesHandled($wid, $pid, $cid);
                    SalesEscalationService::trackSignal($wid, $uid, 0, 'detected', [
                        'comment_id' => $cid, 'post_id' => $pid, 'source' => $src,
                        'reason' => 'negative_intent', 'hook' => 'opt_out', 'hook_type' => 'negative',
                    ]);
                    $stats['opted_out']++;
                    continue;
                }

                // v4.4: Post-Cooldown pruefen
                if (SalesGuardService::isPostOnCooldown($wid, $pid)) {
                    $stats['skipped']++;
                    continue;
                }

                $result = $this->analyzeSignal($wid, $item, $courses);
                if (!$result) continue;

                $stats['detected']++;
                $courseId = (int)$result['course_id'];
                $hook = $result['hook'] ?? 'Ich hab einen Tipp fuer dich';

                // v4.7: 20-30 Min statt 3-8 Min.
                $delayMin = rand(self::REPLY_DELAY_MIN, self::REPLY_DELAY_MAX);
                try {
                    $this->db->insert(
                        "INSERT INTO sales_reply_queue (webapp_id, post_id, comment_id, user_id, course_id, member_text, hook, source_type, process_after, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                        [$wid, $pid, $cid, $uid, $courseId, mb_substr($item->content, 0, 500), $hook, $src, $delayMin]
                    );
                    $stats['queued']++;
                } catch (\Throwable $e) { error_log("SalesSignal Queue: " . $e->getMessage()); }

                $this->markAsSalesHandled($wid, $pid, $cid);

                SalesEscalationService::trackSignal($wid, $uid, $courseId, 'detected', [
                    'comment_id' => $cid, 'post_id' => $pid, 'source' => $src,
                    'reason' => $result['reason'] ?? '', 'hook' => $hook, 'hook_type' => $result['hook_type'] ?? 'unknown',
                ]);

                try {
                    $salesRoom = new SalesChatRoomService();
                    $roomId = $salesRoom->createSalesRoom($wid, $uid, $courseId, $hook, $item->content);
                    if ($roomId) $stats['rooms']++;
                    else $stats['skipped']++;
                } catch (\Throwable $e) {
                    error_log("SalesSignal Room: " . $e->getMessage());
                    $stats['skipped']++;
                }
            }
        }

        return $stats;
    }

    private function hasNegativeIntent(string $text): bool
    {
        $lower = mb_strtolower($text);
        foreach (self::NEGATIVE_KEYWORDS as $kw) {
            if (str_contains($lower, $kw)) return true;
        }
        return false;
    }

    private function analyzeSignal(int $wid, object $item, array $courses): ?array
    {
        $text = $item->content;
        if (mb_strlen($text) < 15) return null;

        $hasQuestion = str_contains($text, '?');
        $keywords = ['wie', 'hilfe', 'problem', 'schwierig', 'verstehe nicht', 'tipps',
                     'empfehl', 'lernen', 'kurs', 'tutorial', 'anleitung', 'frust',
                     'schaffe', 'klappt nicht', 'woher', 'wo finde', 'kennt jemand',
                     'hat jemand', 'brauche', 'suche', 'wuensche', 'moechte',
                     'how', 'help', 'struggle', 'recommend', 'learn', 'course', 'need'];
        $lower = mb_strtolower($text);
        $hasKeyword = false;
        foreach ($keywords as $kw) { if (str_contains($lower, $kw)) { $hasKeyword = true; break; } }
        if (!$hasQuestion && !$hasKeyword) return null;

        $today = $this->db->queryOne(
            "SELECT id FROM sales_chat_rooms WHERE webapp_id = ? AND user_id = ? AND created_at > CURDATE() LIMIT 1",
            [$wid, $item->user_id]
        );
        if ($today) return null;

        $courseList = implode("\n", array_map(
            fn($c) => "ID:{$c->id} \"{$c->title}\" — " . mb_substr($c->description ?? '', 0, 80), $courses
        ));

        // v4.5: Prompt mit Relevance-Score + klarem Beispiel gegen Halluzination
        $threshold = self::MIN_RELEVANCE;
        $prompt = "Community-Beitrag:\n\"{$text}\"\n\nVerfuegbare Kurse:\n{$courseList}\n\n"
            . "AUFGABE: Pruefe ob EINER der Kurse THEMATISCH WIRKLICH zur Frage des Members passt.\n\n"
            . "WICHTIG: Wenn KEIN Kurs konkret die Frage loest, gib signal:false zurueck.\n"
            . "Lieber kein Signal als ein unpassender Kurs.\n\n"
            . "BEISPIELE:\n"
            . "- Frage 'Wie verdiene ich mit Insta Geld?' + Kurs 'Empfehlungen geben' = relevance 20 -> signal:false\n"
            . "- Frage 'SEO Tipps?' + Kurs 'SEO Mastery' = relevance 95 -> signal:true\n"
            . "- Frage 'Ich bin neu' + Kurs 'Funnel-Aufbau' = relevance 25 -> signal:false\n\n"
            . "JSON-Format:\n"
            . "{\"signal\":true,\"course_id\":123,\"relevance\":0-100,\"reason\":\"warum passt der Kurs\",\"hook\":\"Aufhaenger\",\"hook_type\":\"frage|frustration|lernwunsch|hilfe\"}\n"
            . "Bei relevance unter {$threshold} ODER kein passender Kurs:\n"
            . "{\"signal\":false}";

        try {
            $r = $this->ai->chat('Sales-Analyst. Streng. Lieber kein Signal als ein unpassender Kurs. NUR JSON.',
                [['role' => 'user', 'content' => $prompt]], '', $wid, 0.3, 200);
            $parsed = $this->parseJson($r['content'] ?? '');
            if (!$parsed || empty($parsed['signal']) || empty($parsed['course_id'])) return null;

            // v4.5: Relevance-Threshold-Gate
            $relevance = (int)($parsed['relevance'] ?? 0);
            if ($relevance < self::MIN_RELEVANCE) {
                error_log("[SalesSignal] Skip wid={$wid} relevance={$relevance} text=" . mb_substr($text, 0, 60));
                return null;
            }

            // Sicherheitscheck: course_id muss in der gelieferten Liste sein
            $validIds = array_map(fn($c) => (int)$c->id, $courses);
            if (!in_array((int)$parsed['course_id'], $validIds, true)) {
                error_log("[SalesSignal] Invalid course_id={$parsed['course_id']} wid={$wid}");
                return null;
            }

            return $parsed;
        } catch (\Throwable $e) { error_log("SalesSignal AI: " . $e->getMessage()); }
        return null;
    }

    private function markAsSalesHandled(int $wid, int $postId, ?int $commentId): void
    {
        $key = $commentId ? "sales_handled_comment_{$commentId}" : "sales_handled_post_{$postId}";
        try { $this->db->execute("INSERT INTO agent_context (webapp_id, user_id, context_key, context_value, expires_at, created_at) VALUES (?, 0, ?, '1', DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW()) ON DUPLICATE KEY UPDATE context_value = '1'", [$wid, $key]); } catch (\Throwable $e) {}
    }

    public static function isHandled(int $wid, int $postId, ?int $commentId = null): bool
    {
        $db = Database::getInstance();
        $key = $commentId ? "sales_handled_comment_{$commentId}" : "sales_handled_post_{$postId}";
        return (bool)$db->queryOne("SELECT id FROM agent_context WHERE webapp_id = ? AND context_key = ? AND expires_at > NOW() LIMIT 1", [$wid, $key]);
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\{[\s\S]*\}/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
