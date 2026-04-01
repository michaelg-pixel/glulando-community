<?php
/**
 * glulando.de — Accountability Partner Service v1.0
 * Feature 7: Taegliche KI-Motivations-Nachrichten basierend auf Member-Verhalten.
 * Proaktiv (nicht nur reaktiv wie BehavioralEngine).
 *
 * Cron: taeglich 09:00 via run.php
 * Nutzt: Kursfortschritt, Habits, Login-Daten, Community-Aktivitaet
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AccountabilityPartnerService
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Cron: Taegliche Accountability-Nachrichten fuer alle aktiven Webapps */
    public function runDaily(): array
    {
        $stats = ['sent' => 0, 'skipped' => 0];
        $webapps = $this->db->query("SELECT id, name, bubble_coach_name FROM webapps WHERE status = 'active'");

        foreach ($webapps as $wa) {
            $coach = $wa->bubble_coach_name ?: $wa->name ?: 'Dein Coach';
            $tid = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$wa->id])?->tenant_id;
            if (!$tid) continue;

            // Aktive Members der letzten 14 Tage (nicht heute schon benachrichtigt)
            $members = $this->db->query(
                "SELECT u.id, u.first_name, u.name, u.last_login_at
                 FROM users u
                 WHERE u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
                 AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
                 AND u.id NOT IN (
                     SELECT user_id FROM behavioral_notifications_sent
                     WHERE webapp_id = ? AND rule_key = 'accountability_daily' AND DATE(sent_at) = CURDATE()
                 ) LIMIT 100", [$tid, $wa->id]
            );

            foreach ($members as $m) {
                $sent = $this->sendDailyMessage($wa->id, (int)$m->id, $m->first_name ?: $m->name ?: 'du', $coach);
                $sent ? $stats['sent']++ : $stats['skipped']++;
                usleep(200000);
            }
        }
        return $stats;
    }

    /** Einzelne Accountability-Nachricht senden */
    private function sendDailyMessage(int $wid, int $userId, string $name, string $coach): bool
    {
        $activity = $this->getMemberActivity($wid, $userId);
        $message = $this->buildMessage($name, $coach, $activity);
        if (!$message) return false;

        // Als Chat-Nachricht im Bubble senden
        try {
            $this->db->insert(
                "INSERT INTO chat_messages (webapp_id, user_id, role, content, model, created_at)
                 VALUES (?, ?, 'assistant', ?, 'accountability', NOW())",
                [$wid, $userId, $message]
            );

            // Push-Notification (kurze Version)
            $pushText = mb_substr(strip_tags($message), 0, 120);
            $push = new PushService();
            $push->sendToUser($userId, $wid, [
                'title' => $coach, 'body' => $pushText,
                'url' => '/chat', 'tag' => 'gl-accountability'
            ]);

            // Log
            $this->db->insert(
                "INSERT INTO behavioral_notifications_sent (user_id, webapp_id, rule_key, action_type, context_data)
                 VALUES (?, ?, 'accountability_daily', 'chat', ?)",
                [$userId, $wid, json_encode($activity, JSON_UNESCAPED_UNICODE)]
            );
            return true;
        } catch (\Throwable $e) { return false; }
    }

    /** Member-Aktivitaet der letzten 24h sammeln */
    private function getMemberActivity(int $wid, int $userId): array
    {
        $lessons = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM course_progress
             WHERE user_id = ? AND updated_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR) AND completed = 1", [$userId]
        );
        $posts = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$userId, $wid]
        );
        $comments = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM comments c JOIN posts p ON p.id = c.post_id
             WHERE c.user_id = ? AND p.webapp_id = ? AND c.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$userId, $wid]
        );
        $chats = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_messages
             WHERE user_id = ? AND webapp_id = ? AND role = 'user' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$userId, $wid]
        );
        $habits = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM habit_checkins
             WHERE user_id = ? AND DATE(checked_at) = CURDATE()", [$userId]
        );
        $streak = $this->db->queryOne(
            "SELECT COUNT(DISTINCT DATE(created_at)) as days FROM chat_messages
             WHERE user_id = ? AND webapp_id = ? AND role = 'user'
             AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId, $wid]
        );

        $totalActions = ($lessons->cnt ?? 0) + ($posts->cnt ?? 0) + ($comments->cnt ?? 0) + ($chats->cnt ?? 0);

        return [
            'lessons_completed' => (int)($lessons->cnt ?? 0),
            'posts_created' => (int)($posts->cnt ?? 0),
            'comments' => (int)($comments->cnt ?? 0),
            'chat_messages' => (int)($chats->cnt ?? 0),
            'habits_checked' => (int)($habits->cnt ?? 0),
            'active_days_7d' => (int)($streak->days ?? 0),
            'total_actions' => $totalActions,
            'level' => $totalActions >= 5 ? 'active' : ($totalActions >= 1 ? 'moderate' : 'inactive'),
        ];
    }

    /** Nachricht basierend auf Aktivitaetslevel generieren */
    private function buildMessage(string $name, string $coach, array $a): string
    {
        $level = $a['level'];
        $streak = $a['active_days_7d'];

        // Template-Pool pro Level (Variation!)
        $templates = match($level) {
            'active' => [
                "💪 {$name}, gestern war stark! {$a['lessons_completed']} Lektionen, {$a['posts_created']} Posts — weiter so! Was steht heute an?",
                "🔥 {$streak} aktive Tage diese Woche! {$name}, du bist voll im Flow. Was ist heute dein Fokus?",
                "⭐ Hey {$name}! Deine Konstanz zahlt sich aus. Gestern: {$a['total_actions']} Aktionen. Heute wird noch besser!",
                "🚀 {$name}, die Ergebnisse kommen durch Dranbleiben — und genau das machst du! Womit startest du heute?",
            ],
            'moderate' => [
                "👋 Guten Morgen {$name}! Gestern hast du angefangen — heute weitermachen? Nur 10 Minuten reichen.",
                "Hey {$name}! Kleine Schritte zaehlen. Welche eine Sache koenntest du heute erledigen?",
                "🌟 {$name}, du bist auf dem richtigen Weg. Heute eine Lektion oder ein Post — das reicht voellig!",
            ],
            default => [
                "Hey {$name}, ich hab dich vermisst! Nur 5 Minuten — schau dir eine Lektion an. Du schaffst das!",
                "👋 {$name}, neuer Tag, neue Chance! Was waere ein kleiner Schritt den du heute machen koenntest?",
                "Alles klar bei dir, {$name}? Manchmal hilft es, einfach zu starten. Oeffne eine Lektion — der Rest kommt von allein.",
            ],
        };

        // Zufaellig aus Pool waehlen
        return $templates[array_rand($templates)];
    }
}
