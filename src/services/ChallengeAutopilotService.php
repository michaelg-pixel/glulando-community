<?php
/**
 * glulando.de — Challenge Autopilot Service v1.0
 * KI erstellt und betreut 7-Tage-Challenges automatisch.
 *
 * Flow:
 * 1. KI waehlt passendes Kurs-Thema fuer Challenge
 * 2. Generiert 7 taegliche Aufgaben (Mehrwert zuerst)
 * 3. Tag 6: "Du hast so viel erreicht — hier ist der naechste Level"
 * 4. Tag 7: Kurs-Pitch mit Rabatt fuer Challenge-Teilnehmer
 * 5. Gamification: Punkte, Leaderboard, Badge bei Abschluss
 *
 * Cron: daily — processActiveChallenges() + autoCreate()
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ChallengeAutopilotService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** KI erstellt eine Challenge basierend auf einem Kurs */
    public function autoCreate(int $wid): ?int
    {
        // Schon eine aktive Challenge?
        $active = $this->db->queryOne("SELECT id FROM challenges WHERE webapp_id = ? AND status = 'active'", [$wid]);
        if ($active) return null;

        // Besten Kurs fuer Challenge waehlen (Premium, noch wenig Enrollments)
        $course = $this->db->queryOne(
            "SELECT c.id, c.title, c.description, c.target_audience, c.niche, c.price,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) AS enrollments
             FROM courses c WHERE c.webapp_id = ? AND c.status = 'published' AND c.access_level = 'premium'
             ORDER BY enrollments ASC, c.created_at DESC LIMIT 1", [$wid]
        );
        if (!$course) return null;

        // KI generiert Challenge-Inhalte
        $challenge = $this->generateWithAi($wid, $course);
        if (!$challenge) return null;

        $startsAt = date('Y-m-d 08:00:00', strtotime('+2 days'));
        $endsAt = date('Y-m-d 23:59:59', strtotime('+9 days'));
        $couponCode = 'CH' . strtoupper(substr(md5($wid . time()), 0, 6));

        $chId = $this->db->insert(
            "INSERT INTO challenges (webapp_id, title, description, duration_days, target_course_id, coupon_code, coupon_percent, ai_generated, status, starts_at, ends_at) VALUES (?, ?, ?, 7, ?, ?, 20, 1, 'active', ?, ?)",
            [$wid, $challenge['title'], $challenge['description'], $course->id, $couponCode, $startsAt, $endsAt]
        );

        // Tasks einfuegen
        foreach ($challenge['tasks'] as $i => $task) {
            $this->db->insert(
                "INSERT INTO challenge_tasks (challenge_id, day_number, title, description, task_type, points) VALUES (?, ?, ?, ?, ?, ?)",
                [$chId, $i + 1, $task['title'], $task['description'], $task['type'] ?? 'action', $task['points'] ?? 10]
            );
        }

        // Community-Post ankuendigen
        $this->announceChallenge($wid, $chId, $challenge, $startsAt);

        return $chId;
    }

    /** Cron (daily): Taegliche Challenge-Tasks verarbeiten */
    public function processActiveChallenges(): array
    {
        $stats = ['notified' => 0, 'completed' => 0, 'pitched' => 0];

        $active = $this->db->query("SELECT * FROM challenges WHERE status = 'active' AND starts_at <= NOW()");
        foreach ($active ?: [] as $ch) {
            $currentDay = (int)ceil((time() - strtotime($ch->starts_at)) / 86400);
            if ($currentDay > (int)$ch->duration_days) {
                $this->db->execute("UPDATE challenges SET status = 'ended' WHERE id = ?", [$ch->id]);
                $this->sendCompletionBadges($ch);
                $stats['completed']++;
                continue;
            }

            // Heutige Task an Teilnehmer senden
            $task = $this->db->queryOne("SELECT * FROM challenge_tasks WHERE challenge_id = ? AND day_number = ?", [$ch->id, $currentDay]);
            if (!$task) continue;

            $participants = $this->db->query("SELECT user_id FROM challenge_participants WHERE challenge_id = ? AND status = 'active'", [$ch->id]);
            foreach ($participants ?: [] as $p) {
                $uid = (int)$p->user_id;
                // Push fuer heutige Aufgabe
                try {
                    (new PushService())->sendToUser($uid, (int)$ch->webapp_id,
                        "\xF0\x9F\x94\xA5 Tag {$currentDay}: {$task->title}",
                        mb_substr($task->description, 0, 120),
                        "/challenges/{$ch->id}");
                    $stats['notified']++;
                } catch (\Throwable $e) {}
            }

            // Tag 6: Teaser-Post
            if ($currentDay == (int)$ch->duration_days - 1) {
                $this->postDaySixTeaser($ch);
            }
            // Tag 7: Pitch-Post mit Coupon
            if ($currentDay == (int)$ch->duration_days) {
                $this->postFinalPitch($ch);
                $stats['pitched']++;
            }
        }
        return $stats;
    }

    /** Member nimmt an Challenge teil */
    public function join(int $challengeId, int $userId): bool
    {
        $ch = $this->db->queryOne("SELECT id, status FROM challenges WHERE id = ? AND status = 'active'", [$challengeId]);
        if (!$ch) return false;
        $exists = $this->db->queryOne("SELECT id FROM challenge_participants WHERE challenge_id = ? AND user_id = ?", [$challengeId, $userId]);
        if ($exists) return true;
        $this->db->insert("INSERT INTO challenge_participants (challenge_id, user_id) VALUES (?, ?)", [$challengeId, $userId]);
        return true;
    }

    /** Member schliesst Task ab */
    public function completeTask(int $challengeId, int $userId, int $dayNumber): array
    {
        $task = $this->db->queryOne("SELECT * FROM challenge_tasks WHERE challenge_id = ? AND day_number = ?", [$challengeId, $dayNumber]);
        if (!$task) return ['success' => false];
        $p = $this->db->queryOne("SELECT * FROM challenge_participants WHERE challenge_id = ? AND user_id = ?", [$challengeId, $userId]);
        if (!$p) return ['success' => false];
        $done = json_decode($p->completed_tasks ?? '[]', true);
        if (in_array($dayNumber, $done)) return ['success' => true, 'already' => true];
        $done[] = $dayNumber;
        $newPoints = (int)$p->total_points + (int)$task->points;
        $this->db->execute("UPDATE challenge_participants SET completed_tasks = ?, total_points = ?, current_day = GREATEST(current_day, ?) WHERE id = ?",
            [json_encode($done), $newPoints, $dayNumber, $p->id]);

        // Gamification: Punkte gutschreiben
        $ch = $this->db->queryOne("SELECT webapp_id FROM challenges WHERE id = ?", [$challengeId]);
        if ($ch) {
            try { (new GamificationService())->earnPoints($userId, (int)$ch->webapp_id, (int)$task->points, 'challenge_task', "Challenge Tag {$dayNumber}"); } catch (\Throwable $e) {}
        }
        return ['success' => true, 'points' => $newPoints, 'tasks_done' => count($done)];
    }

    // ═══ Interne Methoden ═══

    private function generateWithAi(int $wid, object $course): ?array
    {
        $key = \Glulando\Helpers\IntegrationKeyHelper::getKey('gemini', $wid);
        if (!$key) return null;
        $prompt = "Erstelle eine 7-Tage-Challenge zum Thema \"{$course->title}\".
Zielgruppe: {$course->target_audience}

REGELN:
- Tag 1-5: Echte, umsetzbare Aufgaben (Mehrwert!)
- Tag 6: Reflexion + Teaser auf den naechsten Level
- Tag 7: Zusammenfassung + natuerlicher Hinweis auf den Kurs

NUR JSON:
{\"title\":\"Challenge-Titel\",\"description\":\"2 Saetze Beschreibung\",\"tasks\":[{\"title\":\"Tag 1: ...\",\"description\":\"Aufgabe...\",\"type\":\"action\",\"points\":10},...]}";

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent?key={$key}");
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 45,
            CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['maxOutputTokens' => 3000, 'temperature' => 0.8]])]);
        $res = curl_exec($ch); curl_close($ch);
        $text = json_decode($res, true)['candidates'][0]['content']['parts'][0]['text'] ?? '';
        if (preg_match('/\{[\s\S]*\}/m', $text, $m)) { $p = json_decode($m[0], true); if ($p && !empty($p['tasks'])) return $p; }
        return null;
    }

    private function announceChallenge(int $wid, int $chId, array $ch, string $startsAt): void
    {
        $admin = $this->db->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$wid]);
        if (!$admin) return;
        $date = date('d.m.', strtotime($startsAt));
        $content = "\xF0\x9F\x94\xA5 {$ch['title']}\n\n{$ch['description']}\n\nStartet am {$date} — 7 Tage, 7 Aufgaben, echte Ergebnisse!\n\nBist du dabei? Kommentiere mit \xF0\x9F\x94\xA5";
        $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, is_ai_generated, metadata, likes_count, comments_count, created_at, last_activity_at) VALUES (?, ?, ?, 1, ?, 0, 0, NOW(), NOW())",
            [$wid, $admin->id, $content, json_encode(['type' => 'challenge_announce', 'challenge_id' => $chId])]);
    }

    private function postDaySixTeaser(object $ch): void
    {
        $admin = $this->db->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [(int)$ch->webapp_id]);
        if (!$admin) return;
        $count = (int)($this->db->queryOne("SELECT COUNT(*) AS c FROM challenge_participants WHERE challenge_id = ? AND status = 'active'", [$ch->id])->c ?? 0);
        $content = "\xF0\x9F\x8F\x86 Tag 6 der {$ch->title}!\n\n{$count} Teilnehmer sind dabei und haben unglaubliche Fortschritte gemacht.\n\nMorgen kommt der letzte Tag — und ein besonderes Angebot fuer alle die weitermachen wollen!";
        $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, is_ai_generated, metadata, likes_count, comments_count, created_at, last_activity_at) VALUES (?, ?, ?, 1, ?, 0, 0, NOW(), NOW())",
            [(int)$ch->webapp_id, $admin->id, $content, json_encode(['type' => 'challenge_teaser', 'challenge_id' => $ch->id])]);
    }

    private function postFinalPitch(object $ch): void
    {
        $admin = $this->db->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [(int)$ch->webapp_id]);
        if (!$admin || !$ch->target_course_id) return;
        $course = $this->db->queryOne("SELECT title, price FROM courses WHERE id = ?", [$ch->target_course_id]);
        if (!$course) return;
        $content = "\xF0\x9F\x8E\x89 Challenge geschafft!\n\nIhr habt 7 Tage lang durchgezogen — Respekt!\n\nWer jetzt den naechsten Schritt gehen will: Der Kurs \"{$course->title}\" vertieft alles was ihr gelernt habt.\n\nMit Code {$ch->coupon_code} bekommt ihr {$ch->coupon_percent}% Rabatt — nur fuer Challenge-Teilnehmer!\n\n\xF0\x9F\x91\x89 /courses/{$ch->target_course_id}";
        $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, is_ai_generated, metadata, likes_count, comments_count, created_at, last_activity_at) VALUES (?, ?, ?, 1, ?, 0, 0, NOW(), NOW())",
            [(int)$ch->webapp_id, $admin->id, $content, json_encode(['type' => 'challenge_pitch', 'challenge_id' => $ch->id, 'coupon' => $ch->coupon_code])]);
    }

    private function sendCompletionBadges(object $ch): void
    {
        $completers = $this->db->query("SELECT user_id, total_points FROM challenge_participants WHERE challenge_id = ? AND status = 'active' AND current_day >= ?", [$ch->id, $ch->duration_days]);
        foreach ($completers ?: [] as $p) {
            $this->db->execute("UPDATE challenge_participants SET status = 'completed', completed_at = NOW() WHERE challenge_id = ? AND user_id = ?", [$ch->id, $p->user_id]);
            $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'challenge_complete', ?, ?, ?, 0, NOW())",
                [$p->user_id, (int)$ch->webapp_id, "\xF0\x9F\x8F\x86 Challenge geschafft!", "Du hast {$p->total_points} Punkte gesammelt!", "/challenges/{$ch->id}"]);
            try { (new GamificationService())->earnPoints((int)$p->user_id, (int)$ch->webapp_id, 50, 'challenge_complete', "Challenge abgeschlossen: {$ch->title}"); } catch (\Throwable $e) {}
        }
    }
}
