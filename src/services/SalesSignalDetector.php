<?php
/**
 * glulando.de — Sales Signal Detector v1.0
 * Erkennt Kaufsignale in Community-Posts/Kommentaren und sendet
 * dem Member eine private Push → 1-on-1 Chat mit dem KI-Coach.
 *
 * Kaufsignale:
 * - Fragen zu Themen die ein Kurs abdeckt
 * - Frustration/Struggle mit einem Thema
 * - "Wie macht man X?" / "Kann mir jemand helfen bei Y?"
 * - Wunsch zu lernen / sich weiterzubilden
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
     * Prueft neue Posts/Kommentare auf Kaufsignale
     */
    public function run(): array
    {
        $stats = ['detected' => 0, 'pushed' => 0, 'skipped' => 0];

        $webapps = $this->db->query(
            "SELECT w.id, cac.recommend_products FROM webapps w
             JOIN community_ai_config cac ON cac.webapp_id = w.id
             WHERE w.status = 'active' AND cac.enabled = 1 AND cac.recommend_products = 1"
        );

        foreach ($webapps ?: [] as $wa) {
            $wid = (int)$wa->id;

            // Kurse dieser Community laden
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
                if ($result) {
                    $stats['detected']++;
                    $pushed = $this->sendPrivatePush($wid, $comment, $result);
                    if ($pushed) $stats['pushed']++;
                    else $stats['skipped']++;
                }
            }
        }

        return $stats;
    }

    /**
     * Analysiert ob ein Kommentar ein Kaufsignal enthaelt
     * Nutzt KI fuer semantisches Matching
     */
    private function analyzeSignal(int $wid, object $comment, array $courses): ?array
    {
        // Schneller Vorfilter: Mindestlaenge + Fragezeichen oder Schluesswoerter
        $text = $comment->content;
        if (mb_strlen($text) < 20) return null;

        $hasQuestion = str_contains($text, '?');
        $keywords = ['wie', 'hilfe', 'problem', 'schwierig', 'verstehe nicht', 'tipps',
                     'empfehl', 'lernen', 'kurs', 'tutorial', 'anleitung', 'frust',
                     'schaffe', 'klappt nicht', 'woher', 'wo finde', 'kennt jemand',
                     'hat jemand', 'brauche', 'suche', 'wuensche', 'moechte'];
        $lower = mb_strtolower($text);
        $hasKeyword = false;
        foreach ($keywords as $kw) {
            if (str_contains($lower, $kw)) { $hasKeyword = true; break; }
        }

        if (!$hasQuestion && !$hasKeyword) return null;

        // Bereits heute Push an diesen Member geschickt?
        $todayPush = $this->db->queryOne(
            "SELECT id FROM agent_push_queue WHERE webapp_id = ? AND user_id = ? AND push_type = 'sales_signal' AND created_at > CURDATE() LIMIT 1",
            [$wid, $comment->user_id]
        );
        if ($todayPush) return null; // Max 1 Sales-Push pro Tag pro Member

        // KI-Matching: Passt der Kommentar zu einem Kurs?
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
     * Sendet private Push-Nachricht + speichert Kontext fuer den Agent
     */
    private function sendPrivatePush(int $wid, object $comment, array $signal): bool
    {
        $userId = (int)$comment->user_id;
        $courseId = (int)$signal['course_id'];
        $firstName = $comment->first_name ?: explode(' ', $comment->user_name ?? '')[0] ?: 'Hey';
        $hook = $signal['hook'] ?? 'Ich hab einen Tipp fuer dich';

        // Coach-Name laden
        $admin = $this->db->queryOne(
            "SELECT u.first_name, u.name, w.bubble_coach_name FROM users u
             JOIN webapps w ON w.tenant_id = u.tenant_id
             WHERE w.id = ? AND u.role = 'admin' LIMIT 1",
            [$wid]
        );
        $coachName = $admin->bubble_coach_name ?: $admin->first_name ?: $admin->name ?: 'Dein Coach';

        // 1. Signal tracken
        SalesEscalationService::trackSignal($wid, $userId, $courseId, 'detected', [
            'comment_id' => $comment->id,
            'reason' => $signal['reason'] ?? '',
            'hook' => $hook,
        ]);

        // 2. Agent-Kontext setzen → wenn Member den Chat oeffnet, weiss der Agent Bescheid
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

        // 3. Push-Nachricht in Queue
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

            // 4. In-App Notification
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                 VALUES (?, ?, 'private_coach', ?, ?, '/dashboard', 0, NOW())",
                [$userId, $wid, "\uD83D\uDCAC {$coachName}", $pushBody]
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
