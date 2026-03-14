<?php
/**
 * CoachingNotificationService v1.0
 * 
 * Alle 8 Verbesserungen:
 * 1. Personalisierung durch Coach Memory
 * 2. Smart Timing (Member-Aktivitätszeiten)
 * 3. Reminder-Kaskade (24h Voice, 1h Push, 5min Banner)
 * 4. No-Show Follow-Up mit Recording-Link
 * 5. Handheben-Vorregistrierung (Pre-Questions)
 * 6. Credit-Optimierung (Basis-Voice + dynamischer Satz)
 * 7. Member-Interesse-Score (Voice nur für Inaktive)
 * 8. Warteliste bei vollem Raum
 *
 * Credits: 85% Marge auf ElevenLabs Voice (4 Credits/Member)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CoachingNotificationService
{
    private Database $db;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    // ═══════════════════════════════════════════════════════════
    // HAUPT-FLOW: Session erstellt → Alle Members benachrichtigen
    // ═══════════════════════════════════════════════════════════

    /**
     * Wird aufgerufen wenn Admin eine Session erstellt/plant.
     * Orchestriert alle Notification-Features basierend auf credit_tier.
     */
    public function onSessionCreated(int $roomId): array
    {
        $room = $this->db->queryOne(
            "SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]
        );
        if (!$room || !$room->scheduled_at) return ['error' => 'Kein Termin gesetzt'];

        $tier = $room->credit_tier ?? 'basic';
        $members = $this->getEligibleMembers($room);
        $stats = ['total' => count($members), 'voice' => 0, 'push' => 0, 'credits' => 0];

        if ($tier === 'basic') {
            // Nur einfache Push/In-App — keine Credits
            foreach ($members as $m) {
                $this->scheduleReminder($roomId, $m->user_id, 'reminder_1h', 'push',
                    strtotime($room->scheduled_at) - 3600);
                $stats['push']++;
            }
            return $stats;
        }

        // Smart oder Premium — Credits prüfen
        $featureKey = $tier === 'premium' ? 'coaching_premium' : 'coaching_smart';
        if (!$this->credits->webappHasCredits($room->webapp_id, $this->credits->getCost($featureKey))) {
            return ['error' => 'Nicht genug Credits', 'required' => $this->credits->getCost($featureKey)];
        }

        // Credits abziehen
        $this->credits->deductWebapp($room->webapp_id, $featureKey, "Coaching: {$room->title}");

        foreach ($members as $m) {
            $score = $this->calcInterestScore($m->user_id, $room->webapp_id);
            $timing = $this->getSmartTiming($m->user_id, $room->scheduled_at);

            // Feature 7: Interesse-Score entscheidet Voice vs Push
            if ($tier === 'premium' && $score < 50) {
                // Inaktive Members bekommen Premium Voice (Aufweck-Effekt)
                $this->scheduleVoiceInvite($room, $m, $timing, 'elevenlabs');
                $stats['voice']++;
            } elseif ($tier === 'premium' && $score >= 50) {
                // Aktive Members: Push reicht, spart Credits
                $this->scheduleReminder($roomId, $m->user_id, 'voice_invite', 'push',
                    $timing, $this->buildPersonalizedText($room, $m));
                $stats['push']++;
            } elseif ($tier === 'smart') {
                // Smart: Google TTS für alle (kostenlos)
                $this->scheduleVoiceInvite($room, $m, $timing, 'google_tts');
                $stats['voice']++;
            }

            // Feature 3: Reminder-Kaskade für alle Tiers > basic
            if ($room->reminder_enabled) {
                $sessionTs = strtotime($room->scheduled_at);
                $this->scheduleReminder($roomId, $m->user_id, 'reminder_1h', 'push', $sessionTs - 3600);
                $this->scheduleReminder($roomId, $m->user_id, 'reminder_5min', 'in_app', $sessionTs - 300);
            }
        }

        $stats['credits'] = $this->credits->getCost($featureKey);
        return $stats;
    }

    // ═══════════════════════════════════════════════════════════
    // Feature 1: Personalisierung durch Coach Memory
    // ═══════════════════════════════════════════════════════════

    private function buildPersonalizedText(object $room, object $member): string
    {
        $memories = $this->db->query(
            "SELECT memory_type, content FROM coach_memory 
             WHERE user_id = ? AND webapp_id = ? 
             ORDER BY importance_score DESC LIMIT 3",
            [$member->user_id, $room->webapp_id]
        );

        $name = $member->name ?? 'Hey';
        $base = "Hey {$name}, morgen um " . date('H:i', strtotime($room->scheduled_at)) .
                " Uhr gibt es eine Live-Session: {$room->title}.";

        if (!$memories) return $base;

        // Relevanteste Memory einbauen
        $m = $memories[0];
        $hooks = [
            'struggle' => "Genau das Thema wo du zuletzt Fragen hattest.",
            'goal'     => "Passt perfekt zu deinem Ziel: {$m->content}.",
            'niche'    => "Speziell relevant für deine Nische.",
        ];

        $hook = $hooks[$m->memory_type] ?? "Ich hab was Spannendes für dich vorbereitet.";
        return "{$base} {$hook} Sei dabei!";
    }

    // ═══════════════════════════════════════════════════════════
    // Feature 2: Smart Timing
    // ═══════════════════════════════════════════════════════════

    private function getSmartTiming(int $userId, string $scheduledAt): int
    {
        // Typische Aktivitätszeit des Members ermitteln
        $activity = $this->db->queryOne(
            "SELECT HOUR(created_at) as peak_hour, COUNT(*) as cnt
             FROM credit_transactions WHERE user_id = ? 
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY HOUR(created_at) ORDER BY cnt DESC LIMIT 1",
            [$userId]
        );

        $sessionTs = strtotime($scheduledAt);
        $dayBefore = $sessionTs - 86400;

        if ($activity && $activity->peak_hour) {
            // Nachricht zur typischen Aktivitätszeit am Vortag
            $targetHour = (int)$activity->peak_hour;
            $target = strtotime(date('Y-m-d', $dayBefore) . " {$targetHour}:00:00");
            // Sicherheit: nicht in der Vergangenheit
            if ($target > time()) return $target;
        }

        // Fallback: 24h vorher
        return max($dayBefore, time() + 300);
    }

    // ═══════════════════════════════════════════════════════════
    // Feature 4: No-Show Follow-Up
    // ═══════════════════════════════════════════════════════════

    /**
     * Wird aufgerufen wenn Session endet. Prüft wer nicht da war.
     */
    public function onSessionEnded(int $roomId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room || $room->credit_tier === 'basic') return [];
        if (!$room->noshow_followup_enabled) return [];

        // Alle eingeladenen Members die NICHT teilgenommen haben
        $noShows = $this->db->query(
            "SELECT u.id as user_id, u.name FROM users u
             JOIN group_coaching_reminders r ON r.user_id = u.id AND r.room_id = ?
             WHERE u.id NOT IN (
                 SELECT user_id FROM group_coaching_participants WHERE room_id = ?
             )
             GROUP BY u.id",
            [$roomId, $roomId]
        );

        $stats = ['noshow_count' => count($noShows), 'followups' => 0];

        foreach ($noShows as $ns) {
            if ($room->credit_tier === 'premium') {
                // On-demand: 4 Credits pro No-Show Voice
                if ($this->credits->webappHasCredits($room->webapp_id, 4)) {
                    $this->credits->deductWebapp($room->webapp_id, 'coaching_noshow_voice',
                        "No-Show Follow-Up: {$ns->name}");

                    $text = "Hey {$ns->name}, du hast die Session '{$room->title}' verpasst. ";
                    if ($room->recording_url) {
                        $text .= "Kein Problem — hier ist die Aufnahme für dich. Schau rein!";
                    } else {
                        $text .= "Ich hab eine kurze Zusammenfassung für dich vorbereitet.";
                    }

                    $this->scheduleReminder($roomId, $ns->user_id, 'noshow_followup',
                        'voice', time() + 900, $text, 4);
                    $stats['followups']++;
                }
            } else {
                // Smart: nur Push
                $this->scheduleReminder($roomId, $ns->user_id, 'noshow_followup',
                    'push', time() + 900,
                    "Du hast '{$room->title}' verpasst." .
                    ($room->recording_url ? " Die Aufnahme wartet auf dich!" : ""));
                $stats['followups']++;
            }
        }

        return $stats;
    }

    // ═══════════════════════════════════════════════════════════
    // Feature 6: Credit-Optimierung Voice
    // ═══════════════════════════════════════════════════════════

    private function scheduleVoiceInvite(object $room, object $member, int $timing, string $provider): void
    {
        $text = $this->buildPersonalizedText($room, $member);
        $creditsUsed = $provider === 'elevenlabs' ? 4 : 0;

        $this->scheduleReminder(
            $room->id, $member->user_id, 'voice_invite', 'voice',
            $timing, $text, $creditsUsed
        );
    }

    // ═══════════════════════════════════════════════════════════
    // Feature 7: Member-Interesse-Score (0-100)
    // ═══════════════════════════════════════════════════════════

    private function calcInterestScore(int $userId, int $webappId): int
    {
        $score = 0;

        // Letzte Aktivität
        $lastActive = $this->db->queryOne(
            "SELECT MAX(last_login_at) as la FROM users WHERE id = ?", [$userId]
        );
        if ($lastActive && $lastActive->la) {
            $days = (time() - strtotime($lastActive->la)) / 86400;
            if ($days < 1) $score += 40;
            elseif ($days < 3) $score += 30;
            elseif ($days < 7) $score += 15;
        }

        // Coaching-Teilnahmen letzte 30 Tage
        $participations = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM group_coaching_participants p
             JOIN group_coaching_rooms r ON p.room_id = r.id
             WHERE p.user_id = ? AND r.webapp_id = ? 
             AND p.joined_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$userId, $webappId]
        );
        $score += min(30, (int)($participations->cnt ?? 0) * 10);

        // Chat-Aktivität
        $chats = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM chat_messages 
             WHERE user_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            [$userId]
        );
        $score += min(30, (int)($chats->cnt ?? 0) * 3);

        return min(100, $score);
    }

    // ═══════════════════════════════════════════════════════════
    // Feature 8: Warteliste
    // ═══════════════════════════════════════════════════════════

    public function addToWaitlist(int $roomId, int $userId): array
    {
        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room || !$room->waitlist_enabled) return ['error' => 'Warteliste nicht aktiv'];

        $maxPos = $this->db->queryOne(
            "SELECT COALESCE(MAX(position),0) as p FROM group_coaching_waitlist 
             WHERE room_id = ? AND status = 'waiting'", [$roomId]
        );

        $this->db->insert(
            "INSERT INTO group_coaching_waitlist (room_id, user_id, position) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE status = 'waiting', position = VALUES(position)",
            [$roomId, $userId, ($maxPos->p ?? 0) + 1]
        );

        return ['position' => ($maxPos->p ?? 0) + 1];
    }

    /**
     * Wenn ein Teilnehmer den Raum verlässt → nächster von Warteliste
     */
    public function promoteFromWaitlist(int $roomId): ?int
    {
        $next = $this->db->queryOne(
            "SELECT * FROM group_coaching_waitlist 
             WHERE room_id = ? AND status = 'waiting' ORDER BY position ASC LIMIT 1",
            [$roomId]
        );
        if (!$next) return null;

        $this->db->execute(
            "UPDATE group_coaching_waitlist SET status = 'promoted', notified_at = NOW() WHERE id = ?",
            [$next->id]
        );

        // Push an Member
        $room = $this->db->queryOne("SELECT title, webapp_id FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message) VALUES (?,?,?,?,?)",
            [$next->user_id, $room->webapp_id, 'coaching_waitlist_promoted',
             'Platz frei!', "Ein Platz in '{$room->title}' ist frei geworden. Tritt jetzt bei!"]
        );

        return $next->user_id;
    }

    // ═══════════════════════════════════════════════════════════
    // Feature 5: Pre-Questions (Vorregistrierung)
    // ═══════════════════════════════════════════════════════════

    public function submitPreQuestion(int $roomId, int $userId, string $question): int
    {
        return $this->db->insert(
            "INSERT INTO group_coaching_pre_questions (room_id, user_id, question) VALUES (?,?,?)",
            [$roomId, $userId, $question]
        );
    }

    public function getPreQuestions(int $roomId): array
    {
        return $this->db->query(
            "SELECT q.*, u.name FROM group_coaching_pre_questions q
             JOIN users u ON q.user_id = u.id
             WHERE q.room_id = ? AND q.status = 'open'
             ORDER BY q.upvotes DESC, q.created_at ASC",
            [$roomId]
        );
    }

    /**
     * KI generiert Agenda aus Pre-Questions.
     */
    public function generateAgendaFromQuestions(int $roomId): ?string
    {
        $questions = $this->getPreQuestions($roomId);
        if (empty($questions)) return null;

        $room = $this->db->queryOne("SELECT * FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        $apiCfg = $this->db->queryOne(
            "SELECT * FROM webapp_api_configs WHERE webapp_id = ?", [$room->webapp_id]
        );

        $qList = implode("\n", array_map(fn($q) =>
            "- {$q->name}: {$q->question} ({$q->upvotes} Upvotes)", $questions));

        $prompt = "Erstelle eine strukturierte Coaching-Agenda für '{$room->title}' " .
            "basierend auf diesen Member-Fragen:\n{$qList}\n\n" .
            "Sortiere nach Relevanz. Max 5 Agenda-Punkte. Kurz und knapp.";

        $key = $apiCfg->gemini_api_key ?? getenv('GEMINI_API_KEY');
        if (!$key) return null;

        $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$key}");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode([
                'contents' => [['parts' => [['text' => $prompt]]]],
                'generationConfig' => ['maxOutputTokens' => 400]
            ])
        ]);
        $res = json_decode(curl_exec($ch), true);
        curl_close($ch);

        return $res['candidates'][0]['content']['parts'][0]['text'] ?? null;
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    private function getEligibleMembers(object $room): array
    {
        $levels = "'free','member'";
        if ($room->access_level === 'premium') $levels = "'premium'";
        elseif ($room->access_level === 'member') $levels = "'member','premium'";

        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.email FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
             AND u.role = 'member' AND u.access_level IN ({$levels}) AND u.status = 'active'",
            [$room->webapp_id]
        );
    }

    private function scheduleReminder(int $roomId, int $userId, string $type, string $channel,
                                      int $scheduledFor, ?string $text = null, int $credits = 0): void
    {
        $this->db->insert(
            "INSERT INTO group_coaching_reminders 
             (room_id, user_id, type, channel, scheduled_for, personalization_text, credits_consumed)
             VALUES (?,?,?,?,FROM_UNIXTIME(?),?,?)
             ON DUPLICATE KEY UPDATE status = 'scheduled', scheduled_for = VALUES(scheduled_for)",
            [$roomId, $userId, $type, $channel, $scheduledFor, $text, $credits]
        );
    }
}
