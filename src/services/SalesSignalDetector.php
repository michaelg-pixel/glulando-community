<?php
/**
 * glulando.de — Sales Signal Detector v3.0
 * v3.0: + Posts scannen (nicht nur Kommentare), verzögerter Reply via Queue,
 *         Kollisions-Flag fuer SpaceAutoReplyService
 * v2.0: + Community-Reply mit Checkout-Link
 * v1.0: Kaufsignal-Erkennung → Push
 *
 * Flow:
 *  1. Scannt neue Posts + Kommentare auf Kaufsignale (KI-Matching)
 *  2. Queued Sales-Reply mit 3-8 Min Delay (wirkt natuerlich)
 *  3. Sendet Push → Member landet im KI-Coach-Chat
 *  4. Agent-Kontext → 1:1 Verkaufsgespraech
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

    public function run(): array
    {
        $stats = ['detected' => 0, 'queued' => 0, 'pushed' => 0, 'skipped' => 0];

        $webapps = $this->db->query(
            "SELECT w.id FROM webapps w
             JOIN community_ai_config cac ON cac.webapp_id = w.id
             WHERE w.status = 'active' AND cac.enabled = 1 AND cac.recommend_products = 1"
        );

        foreach ($webapps ?: [] as $wa) {
            $wid = (int)$wa->id;
            $courses = $this->db->query(
                "SELECT id, title, description, niche, target_audience
                 FROM courses WHERE webapp_id = ? AND status = 'published'",
                [$wid]
            );
            if (empty($courses)) continue;

            // 1. Kommentare scannen
            $comments = $this->db->query(
                "SELECT c.id, c.content, c.user_id, c.post_id, 'comment' as src,
                        u.name as user_name, u.first_name
                 FROM comments c
                 JOIN users u ON u.id = c.user_id
                 JOIN posts p ON p.id = c.post_id
                 WHERE p.webapp_id = ? AND c.is_ai_reply = 0
                   AND c.created_at > DATE_SUB(NOW(), INTERVAL 20 MINUTE)
                   AND u.role = 'member'
                   AND c.id NOT IN (
                       SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(signal_data, '$.comment_id')) AS UNSIGNED)
                       FROM course_interest_signals WHERE webapp_id = ? AND signal_type = 'detected'
                         AND JSON_EXTRACT(signal_data, '$.source') = 'comment'
                   )
                 ORDER BY c.created_at DESC LIMIT 10",
                [$wid, $wid]
            );

            // 2. Posts scannen (NEU v3.0)
            $posts = $this->db->query(
                "SELECT p.id as post_id, p.content, p.user_id, p.id, 'post' as src,
                        u.name as user_name, u.first_name
                 FROM posts p
                 JOIN users u ON u.id = p.user_id
                 WHERE p.webapp_id = ? AND p.is_ai_generated = 0
                   AND p.created_at > DATE_SUB(NOW(), INTERVAL 20 MINUTE)
                   AND u.role = 'member'
                   AND p.id NOT IN (
                       SELECT CAST(JSON_UNQUOTE(JSON_EXTRACT(signal_data, '$.post_id')) AS UNSIGNED)
                       FROM course_interest_signals WHERE webapp_id = ? AND signal_type = 'detected'
                         AND JSON_EXTRACT(signal_data, '$.source') = 'post'
                   )
                 ORDER BY p.created_at DESC LIMIT 10",
                [$wid, $wid]
            );

            $items = array_merge($comments ?: [], $posts ?: []);

            foreach ($items as $item) {
                $result = $this->analyzeSignal($wid, $item, $courses);
                if (!$result) continue;

                $stats['detected']++;
                $courseId = (int)$result['course_id'];
                $hook = $result['hook'] ?? 'Ich hab einen Tipp fuer dich';
                $src = $item->src ?? 'comment';
                $postId = (int)$item->post_id;
                $commentId = $src === 'comment' ? (int)$item->id : null;

                // Sales-Reply in Queue mit 3-8 Min Delay
                $delayMin = rand(3, 8);
                try {
                    $this->db->insert(
                        "INSERT INTO sales_reply_queue (webapp_id, post_id, comment_id, user_id, course_id, member_text, hook, source_type, process_after, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE), NOW())",
                        [$wid, $postId, $commentId, (int)$item->user_id, $courseId,
                         mb_substr($item->content, 0, 500), $hook, $src, $delayMin]
                    );
                    $stats['queued']++;
                } catch (\Throwable $e) {
                    error_log("SalesSignal Queue: " . $e->getMessage());
                }

                // Kollisions-Flag: SpaceAutoReply soll diesen Post/Kommentar skippen
                $this->markAsSalesHandled($wid, $postId, $commentId);

                // Push → KI-Chat (sofort, ohne Delay)
                $pushed = $this->sendPrivatePush($wid, $item, $result, $src);
                if ($pushed) $stats['pushed']++;
                else $stats['skipped']++;
            }
        }

        return $stats;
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
        foreach ($keywords as $kw) {
            if (str_contains($lower, $kw)) { $hasKeyword = true; break; }
        }
        if (!$hasQuestion && !$hasKeyword) return null;

        // Max 1 Sales-Push pro Tag pro Member
        $todayPush = $this->db->queryOne(
            "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND user_id = ? AND push_type = 'sales_signal' AND created_at > CURDATE() LIMIT 1",
            [$wid, $item->user_id]
        );
        if ($todayPush) return null;

        $courseList = implode("\n", array_map(
            fn($c) => "ID:{$c->id} \"{$c->title}\" — " . mb_substr($c->description ?? '', 0, 80),
            $courses
        ));

        $prompt = "Community-Beitrag:\n\"{$text}\"\n\nKurse:\n{$courseList}\n\n"
            . "Kaufsignal vorhanden? (Frage, Problem, Lernwunsch)\n"
            . "JSON: {\"signal\":true/false,\"course_id\":123,\"reason\":\"...\",\"hook\":\"persoenlicher Aufhaenger\",\"hook_type\":\"frage|frustration|lernwunsch|hilfe\"}\n"
            . "Kein Signal: {\"signal\":false}";

        try {
            $r = $this->ai->chat(
                'Sales-Analyst. Kaufsignale erkennen. NUR JSON.',
                [['role' => 'user', 'content' => $prompt]],
                '', $wid, 0.3, 200
            );
            $parsed = $this->parseJson($r['content'] ?? '');
            if ($parsed && !empty($parsed['signal']) && !empty($parsed['course_id'])) {
                return $parsed;
            }
        } catch (\Throwable $e) {
            error_log("SalesSignal AI: " . $e->getMessage());
        }
        return null;
    }

    /**
     * Markiert Post/Kommentar als von SalesSignal behandelt
     * → SpaceAutoReplyService ueberspringt diese
     */
    private function markAsSalesHandled(int $wid, int $postId, ?int $commentId): void
    {
        $key = $commentId ? "sales_handled_comment_{$commentId}" : "sales_handled_post_{$postId}";
        try {
            $this->db->execute(
                "INSERT INTO agent_context (webapp_id, user_id, context_key, context_value, expires_at, created_at)
                 VALUES (?, 0, ?, '1', DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())
                 ON DUPLICATE KEY UPDATE context_value = '1'",
                [$wid, $key]
            );
        } catch (\Throwable $e) {}
    }

    /**
     * Statische Pruefung: Wurde dieser Post/Kommentar schon von SalesSignal behandelt?
     */
    public static function isHandled(int $wid, int $postId, ?int $commentId = null): bool
    {
        $db = Database::getInstance();
        $key = $commentId ? "sales_handled_comment_{$commentId}" : "sales_handled_post_{$postId}";
        $r = $db->queryOne(
            "SELECT id FROM agent_context WHERE webapp_id = ? AND context_key = ? AND expires_at > NOW() LIMIT 1",
            [$wid, $key]
        );
        return (bool)$r;
    }

    private function sendPrivatePush(int $wid, object $item, array $signal, string $src): bool
    {
        $userId = (int)$item->user_id;
        $courseId = (int)$signal['course_id'];
        $hook = $signal['hook'] ?? 'Ich hab einen Tipp fuer dich';

        $admin = $this->db->queryOne(
            "SELECT u.first_name, u.name, w.bubble_coach_name FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        $coachName = $admin->bubble_coach_name ?: $admin->first_name ?: $admin->name ?: 'Dein Coach';

        SalesEscalationService::trackSignal($wid, $userId, $courseId, 'detected', [
            'comment_id' => $src === 'comment' ? (int)$item->id : null,
            'post_id' => (int)$item->post_id,
            'source' => $src,
            'reason' => $signal['reason'] ?? '',
            'hook' => $hook,
            'hook_type' => $signal['hook_type'] ?? 'unknown',
        ]);

        $this->db->execute(
            "INSERT INTO agent_context (webapp_id, user_id, context_key, context_value, expires_at, created_at)
             VALUES (?, ?, 'sales_signal_pending', ?, DATE_ADD(NOW(), INTERVAL 48 HOUR), NOW())
             ON DUPLICATE KEY UPDATE context_value = VALUES(context_value), expires_at = VALUES(expires_at)",
            [$wid, $userId, json_encode([
                'course_id' => $courseId, 'hook' => $hook,
                'comment_text' => mb_substr($item->content, 0, 200),
                'reason' => $signal['reason'] ?? '',
                'hook_type' => $signal['hook_type'] ?? 'unknown',
                'detected_at' => date('Y-m-d H:i:s'),
            ])]
        );

        $pushBody = mb_substr($hook, 0, 100);
        try {
            $this->db->insert(
                "INSERT INTO agent_push_queue (webapp_id, user_id, push_type, title, body, action_url, action_data, scheduled_at, status, source_context, created_at)
                 VALUES (?, ?, 'sales_signal', ?, ?, '/dashboard', ?, NOW(), 'scheduled', ?, NOW())",
                [$wid, $userId, "{$coachName} hat eine Nachricht fuer dich", $pushBody,
                 json_encode(['open_chat' => true, 'course_id' => $courseId]),
                 json_encode(['course_id' => $courseId, 'source' => $src])]
            );
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                 VALUES (?, ?, 'private_coach', ?, ?, '/dashboard', 0, NOW())",
                [$userId, $wid, "\xF0\x9F\x92\xAC {$coachName}", $pushBody]
            );
            return true;
        } catch (\Throwable $e) {
            error_log("SalesSignal Push: " . $e->getMessage());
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
