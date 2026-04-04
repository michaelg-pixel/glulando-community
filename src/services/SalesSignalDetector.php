<?php
/**
 * glulando.de — Sales Signal Detector v2.0
 * v2.0: + Community-Reply mit Checkout-Link via SalesReplyService
 * v1.0: Erkennt Kaufsignale → private Push
 *
 * Flow:
 *  1. Scannt neue Kommentare auf Kaufsignale (KI-Matching)
 *  2. Postet ueberzeugenden Community-Reply mit Checkout-Link (NEU)
 *  3. Sendet private Push → Member landet im KI-Coach-Chat
 *  4. Agent-Kontext gesetzt → KI fuehrt 1:1 Verkaufsgespraech
 *
 * Wird vom minutely Cron aufgerufen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesSignalDetector
{
    private Database $db;
    private AiService $ai;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    /**
     * Hauptmethode — vom Cron aufgerufen
     */
    public function run(): array
    {
        $stats = ['detected' => 0, 'pushed' => 0, 'replied' => 0, 'skipped' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, cac.recommend_products FROM webapps w
             JOIN community_ai_config cac ON cac.webapp_id = w.id
             WHERE w.status = 'active' AND cac.enabled = 1 AND cac.recommend_products = 1"
        );

        foreach ($webapps ?: [] as $wa) {
            $wid = (int)$wa->id;

            $courses = $this->db->query(
                "SELECT id, title, description, category, niche, target_audience
                 FROM courses WHERE webapp_id = ? AND status = 'published'",
                [$wid]
            );
            if (empty($courses)) continue;

            // Neue Kommentare der letzten 20 Min (noch nicht gescannt)
            $comments = $this->db->query(
                "SELECT c.id, c.content, c.user_id, c.post_id, c.created_at,
                        u.name as user_name, u.first_name,
                        p.content as post_content
                 FROM comments c
                 JOIN users u ON u.id = c.user_id
                 JOIN posts p ON p.id = c.post_id
                 WHERE p.webapp_id = ? AND c.is_ai_reply = 0
                   AND c.created_at > DATE_SUB(NOW(), INTERVAL 20 MINUTE)
                   AND u.role = 'member'
                   AND c.id NOT IN (
                       SELECT JSON_UNQUOTE(JSON_EXTRACT(signal_data, '$.comment_id'))
                       FROM course_interest_signals WHERE webapp_id = ? AND signal_type = 'detected'
                   )
                 ORDER BY c.created_at DESC LIMIT 15",
                [$wid, $wid]
            );

            foreach ($comments ?: [] as $comment) {
                $result = $this->analyzeSignal($wid, $comment, $courses);
                if (!$result) continue;

                $stats['detected']++;
                $courseId = (int)$result['course_id'];
                $hook = $result['hook'] ?? 'Ich hab einen Tipp fuer dich';

                // 1. Community-Reply mit Checkout-Link posten
                try {
                    $replyService = new SalesReplyService();
                    $commentId = $replyService->postSalesReply(
                        $wid, (int)$comment->post_id, (int)$comment->user_id,
                        $courseId, $comment->content, $hook
                    );
                    if ($commentId) $stats['replied']++;
                } catch (\Throwable $e) {
                    error_log("SalesSignal Reply: " . $e->getMessage());
                }

                // 2. Private Push → KI-Coach-Chat
                $pushed = $this->sendPrivatePush($wid, $comment, $result);
                if ($pushed) $stats['pushed']++;
                else $stats['skipped']++;
            }
        }

        return $stats;
    }

    /**
     * Analysiert ob ein Kommentar ein Kaufsignal enthaelt
     */
    private function analyzeSignal(int $wid, object $comment, array $courses): ?array
    {
        $text = $comment->content;
        if (mb_strlen($text) < 20) return null;

        $hasQuestion = str_contains($text, '?');
        $keywords = ['wie', 'hilfe', 'problem', 'schwierig', 'verstehe nicht', 'tipps',
                     'empfehl', 'lernen', 'kurs', 'tutorial', 'anleitung', 'frust',
                     'schaffe', 'klappt nicht', 'woher', 'wo finde', 'kennt jemand',
                     'hat jemand', 'brauche', 'suche', 'wuensche', 'moechte',
                     'how', 'help', 'struggle', 'recommend', 'learn', 'course', 'need'];
        $lower = mb_strtolower($text);
        $hasKeyword = false;
        foreach ($keywords as $kw) {
            if (str_contains($lower, $kw)) { $hasKeyword = true; break; }
        }
        if (!$hasQuestion && !$hasKeyword) return null;

        // Max 1 Sales-Push pro Tag pro Member
        $todayPush = $this->db->queryOne(
            "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND user_id = ? AND push_type = 'sales_signal' AND created_at > CURDATE() LIMIT 1",
            [$wid, $comment->user_id]
        );
        if ($todayPush) return null;

        // KI-Matching
        $courseList = implode("\n", array_map(
            fn($c) => "ID:{$c->id} \"{$c->title}\" — {$c->description}",
            $courses
        ));

        $prompt = "Kommentar aus einer Community:\n\"{$text}\"\n\n"
            . "Verfuegbare Kurse:\n{$courseList}\n\n"
            . "Enthaelt der Kommentar ein Kaufsignal? (Frage, Problem, Wunsch zu lernen)\n"
            . "Wenn ja: Welcher Kurs passt am besten?\n\n"
            . "Antworte NUR mit JSON: {\"signal\": true/false, \"course_id\": 123, \"reason\": \"kurze Begruendung\", \"hook\": \"persoenlicher Aufhaenger fuer private Nachricht\"}\n"
            . "Wenn kein Signal: {\"signal\": false}";

        try {
            $r = $this->ai->chat(
                'Du bist ein Sales-Analyst. Erkenne Kaufsignale. NUR JSON, kein Markdown.',
                [['role' => 'user', 'content' => $prompt]],
                '', $wid, 0.3, 200
            );
            $parsed = $this->parseJson($r['content'] ?? '');
            if ($parsed && !empty($parsed['signal']) && !empty($parsed['course_id'])) {
                return $parsed;
            }
        } catch (\Throwable $e) {
            error_log("SalesSignalDetector AI: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Sendet private Push + setzt Agent-Kontext fuer 1:1 Verkaufsgespraech
     */
    private function sendPrivatePush(int $wid, object $comment, array $signal): bool
    {
        $userId = (int)$comment->user_id;
        $courseId = (int)$signal['course_id'];
        $firstName = $comment->first_name ?: explode(' ', $comment->user_name ?? '')[0] ?: 'Hey';
        $hook = $signal['hook'] ?? 'Ich hab einen Tipp fuer dich';

        $admin = $this->db->queryOne(
            "SELECT u.first_name, u.name, w.bubble_coach_name FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        $coachName = $admin->bubble_coach_name ?: $admin->first_name ?: $admin->name ?: 'Dein Coach';

        // Signal tracken
        SalesEscalationService::trackSignal($wid, $userId, $courseId, 'detected', [
            'comment_id' => $comment->id,
            'reason' => $signal['reason'] ?? '',
            'hook' => $hook,
        ]);

        // Agent-Kontext → KI weiss beim Chat-Oeffnen Bescheid
        $this->db->execute(
            "INSERT INTO agent_context (webapp_id, user_id, context_key, context_value, expires_at, created_at)
             VALUES (?, ?, 'sales_signal_pending', ?, DATE_ADD(NOW(), INTERVAL 48 HOUR), NOW())
             ON DUPLICATE KEY UPDATE context_value = VALUES(context_value), expires_at = VALUES(expires_at)",
            [$wid, $userId, json_encode([
                'course_id' => $courseId,
                'comment_text' => mb_substr($comment->content, 0, 200),
                'hook' => $hook,
                'reason' => $signal['reason'] ?? '',
                'detected_at' => date('Y-m-d H:i:s'),
            ])]
        );

        // Push + In-App Notification
        $pushBody = mb_substr($hook, 0, 100);

        try {
            $this->db->insert(
                "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, action_data, scheduled_at, status, source_context, created_at)
                 VALUES (?, ?, 'sales_signal', ?, ?, '/dashboard', ?, NOW(), 'scheduled', ?, NOW())",
                [
                    $wid, $userId,
                    "{$coachName} hat eine Nachricht fuer dich",
                    $pushBody,
                    json_encode(['open_chat' => true, 'course_id' => $courseId]),
                    json_encode(['comment_id' => $comment->id, 'course_id' => $courseId]),
                ]
            );

            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                 VALUES (?, ?, 'private_coach', ?, ?, '/dashboard', 0, NOW())",
                [$userId, $wid, "\xF0\x9F\x92\xAC {$coachName}", $pushBody]
            );

            return true;
        } catch (\Throwable $e) {
            error_log("SalesSignalDetector Push: " . $e->getMessage());
            return false;
        }
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\{[\s\S]*\}/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
