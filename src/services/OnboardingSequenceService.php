<?php
/**
 * glulando.de — Onboarding Sequence Service v1.0
 * 7-Tage automatische Begleitung neuer Members.
 *
 * Tag 1: Begruessung + 3 Fragen (Ziel, Erfahrung, Erwartung)
 * Tag 2: Personalisierte Lektion-Empfehlung
 * Tag 3: Community-Vorstellung (KI-generierter Text)
 * Tag 4: Quiz aus dem Kurs-Content
 * Tag 5: Streak-Feier + Motivations-Push
 * Tag 6: Buddy-Match Vorschlag
 * Tag 7: Wochen-Report + Produkt-Empfehlung
 *
 * Kosten: 5 Credits pro Member (Tag 1,2,3,4,7 je 1 Credit)
 * Wird vom Cron (hourly, 10:00) getriggert.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class OnboardingSequenceService
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private SmartPushService $push;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->credits = new CreditService();
        $this->push = new SmartPushService();
    }

    /**
     * Startet die 7-Tage-Sequenz fuer einen neuen Member.
     * Aufgerufen bei Registrierung oder manuell.
     */
    public function startSequence(int $wid, int $userId): bool
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? AND day_number = 1",
            [$wid, $userId]
        );
        if ($existing) return false; // Bereits gestartet

        // Tag 1 sofort anlegen
        $this->db->insert(
            "INSERT INTO agent_onboarding (webapp_id, user_id, day_number, step_type) VALUES (?, ?, 1, 'welcome')",
            [$wid, $userId]
        );
        return true;
    }

    /**
     * Cron: Verarbeitet faellige Onboarding-Steps.
     * Prueft welche Members welchen Tag erreicht haben.
     */
    public function processAll(int $wid, string $coachName): array
    {
        $stats = ['processed' => 0, 'skipped' => 0];

        // Members die in den letzten 7 Tagen registriert wurden
        $members = $this->db->query(
            "SELECT u.id, u.first_name, u.name, u.created_at,
                    DATEDIFF(NOW(), u.created_at) + 1 as day_num
             FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
             AND u.role = 'member'
             AND u.created_at >= DATE_SUB(NOW(), INTERVAL 8 DAY)
             AND u.created_at < DATE_SUB(NOW(), INTERVAL 0 DAY)
             LIMIT 50",
            [$wid]
        );

        foreach ($members as $m) {
            $dayNum = min(7, max(1, (int)$m->day_num));
            $memberName = $m->first_name ?: $m->name ?: 'Neues Mitglied';

            // Pruefen ob dieser Tag schon verarbeitet wurde
            $done = $this->db->queryOne(
                "SELECT id FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? AND day_number = ? AND (completed_at IS NOT NULL OR skipped = 1)",
                [$wid, $m->id, $dayNum]
            );
            if ($done) { $stats['skipped']++; continue; }

            // Credits pruefen (Tag 5+6 kostenlos)
            $creditCost = in_array($dayNum, [5, 6]) ? 0 : 1;
            if ($creditCost > 0 && !$this->webappHasCredits($wid, $creditCost)) {
                $stats['skipped']++;
                continue;
            }

            $result = $this->executeDay($wid, $m->id, $dayNum, $memberName, $coachName);
            if ($result) {
                if ($creditCost > 0) {
                    $this->deductCredits($wid, $creditCost, "Onboarding Tag {$dayNum}: {$memberName}");
                }
                $stats['processed']++;
            } else {
                $stats['skipped']++;
            }

            usleep(300000); // 300ms zwischen Members
        }

        return $stats;
    }

    /** Einzelnen Tag ausfuehren */
    private function executeDay(int $wid, int $userId, int $day, string $memberName, string $coachName): bool
    {
        $result = match($day) {
            1 => $this->day1Welcome($wid, $userId, $memberName, $coachName),
            2 => $this->day2FirstLesson($wid, $userId, $memberName, $coachName),
            3 => $this->day3CommunityIntro($wid, $userId, $memberName, $coachName),
            4 => $this->day4Quiz($wid, $userId, $memberName, $coachName),
            5 => $this->day5StreakCelebration($wid, $userId, $memberName, $coachName),
            6 => $this->day6BuddyMatch($wid, $userId, $memberName, $coachName),
            7 => $this->day7WeeklyReport($wid, $userId, $memberName, $coachName),
            default => null,
        };

        if ($result) {
            $this->markCompleted($wid, $userId, $day, $result['step_type'], $result['content'] ?? '');
            return true;
        }
        return false;
    }

    /** Tag 1: Begruessung */
    private function day1Welcome(int $wid, int $userId, string $name, string $coach): ?array
    {
        $title = $coach;
        $body = "Willkommen {$name}! Ich bin {$coach}, dein persoenlicher Coach. "
            . "Ich begleite dich die naechsten 7 Tage und helfe dir beim Start. "
            . "Oeffne die App und sag mir: Was ist dein wichtigstes Ziel?";

        $this->push->schedule($wid, $userId, 'onboarding_day1', $title, $body, '/chat');
        return ['step_type' => 'welcome', 'content' => $body];
    }

    /** Tag 2: Erste Lektion empfehlen */
    private function day2FirstLesson(int $wid, int $userId, string $name, string $coach): ?array
    {
        // Ersten verfuegbaren Kurs finden
        $course = $this->db->queryOne(
            "SELECT id, title FROM courses WHERE webapp_id = ? AND status = 'published' ORDER BY sort_order ASC, id ASC LIMIT 1",
            [$wid]
        );

        if ($course) {
            $body = "Hey {$name}! Bereit fuer deine erste Lektion? "
                . "Ich empfehle dir: \"{$course->title}\". Nur ein paar Minuten — der perfekte Start!";
            $url = '/courses/' . $course->id;
        } else {
            $body = "Hey {$name}! Tag 2 — schau dich in der Community um. "
                . "Im Feed findest du Tipps und kannst Fragen stellen.";
            $url = '/feed';
        }

        $this->push->schedule($wid, $userId, 'onboarding_day2', $coach, $body, $url);
        return ['step_type' => 'first_lesson', 'content' => $body];
    }

    /** Tag 3: Community-Vorstellung (KI-generiert) */
    private function day3CommunityIntro(int $wid, int $userId, string $name, string $coach): ?array
    {
        // Intent-Profil laden fuer personalisierten Text
        $intent = $this->db->queryOne(
            "SELECT niche, experience_level, intent FROM user_intent_profiles WHERE user_id = ?",
            [$userId]
        );

        $niche = $intent->niche ?? '';
        $level = $intent->experience_level ?? 'Anfaenger';

        try {
            $prompt = "Erstelle einen kurzen Vorstellungstext (max 3 Saetze) fuer ein Community-Mitglied. "
                . "Name: {$name}. Nische: {$niche}. Level: {$level}. "
                . "Der Text soll freundlich, authentisch und einladend klingen. "
                . "Formuliere in der Ich-Form. Nur den Text, keinen Titel.";

            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Schreibe den Vorstellungstext.']], $model, $wid, 0.8, 200);
            $introText = trim($result['content'] ?? '');
        } catch (\Exception $e) {
            $introText = "Hey! Ich bin {$name} und freue mich hier zu sein. Ich bin gespannt was ich hier alles lernen kann!";
        }

        $body = "Du bist jetzt 2 Tage dabei! Zeit, die Community kennenzulernen. "
            . "Ich habe dir einen Vorstellungstext vorbereitet — du kannst ihn anpassen.";

        // Intro-Text als Session-Context speichern (fuer den Chat)
        try {
            $session = new SessionContextService();
            $session->set($userId, $wid, 'onboarding_intro_text', [
                'text' => $introText,
                'day' => 3,
            ], 86400 * 3);
        } catch (\Exception $e) {}

        $this->push->schedule($wid, $userId, 'onboarding_day3', $coach, $body, '/feed');
        return ['step_type' => 'community_intro', 'content' => $introText];
    }

    /** Tag 4: Quiz */
    private function day4Quiz(int $wid, int $userId, string $name, string $coach): ?array
    {
        // MicroContentService fuer Quiz nutzen
        try {
            $micro = new MicroContentService();
            $quiz = $micro->generateQuiz($wid, $userId, $coach);
            if ($quiz) {
                $body = "Quick-Quiz! Teste dein Wissen aus den ersten Tagen.";
                $this->push->schedule($wid, $userId, 'onboarding_day4', $coach, $body, '/chat');
                return ['step_type' => 'quiz', 'content' => $quiz['body']];
            }
        } catch (\Exception $e) {}

        // Fallback: einfacher Motivations-Push
        $body = "{$name}, Tag 4! Wie laeuft es bisher? Schreib mir im Chat — ich helfe dir weiter.";
        $this->push->schedule($wid, $userId, 'onboarding_day4', $coach, $body, '/chat');
        return ['step_type' => 'quiz_fallback', 'content' => $body];
    }

    /** Tag 5: Streak-Feier (kostenlos, kein KI-Call) */
    private function day5StreakCelebration(int $wid, int $userId, string $name, string $coach): ?array
    {
        $streak = $this->db->queryOne(
            "SELECT current_streak FROM gamification_balances WHERE user_id = ? AND webapp_id = ?",
            [$userId, $wid]
        );
        $s = (int)($streak->current_streak ?? 0);

        if ($s >= 5) {
            $body = "5-Tage-Streak! {$name}, du bist on fire! Die meisten geben nach 3 Tagen auf — du nicht. Weiter so!";
        } elseif ($s >= 3) {
            $body = "{$s} Tage Streak! {$name}, toller Start. Heute ist Tag 5 — halte den Schwung!";
        } else {
            $body = "Tag 5, {$name}! Du bist dabei geblieben. Das ist schon ein Erfolg. Was steht heute an?";
        }

        $this->push->schedule($wid, $userId, 'onboarding_day5', $coach, $body, '/dashboard');
        return ['step_type' => 'streak_celebration', 'content' => $body];
    }

    /** Tag 6: Buddy-Match (kostenlos) */
    private function day6BuddyMatch(int $wid, int $userId, string $name, string $coach): ?array
    {
        // Aktiven Member mit aehnlichem Profil finden
        $intent = $this->db->queryOne(
            "SELECT niche FROM user_intent_profiles WHERE user_id = ?", [$userId]
        );
        $niche = $intent->niche ?? '';

        $buddy = null;
        if (!empty($niche)) {
            $buddy = $this->db->queryOne(
                "SELECT u.id, u.first_name, u.name FROM users u
                 JOIN user_intent_profiles uip ON uip.user_id = u.id
                 WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                 AND u.role = 'member' AND u.id != ?
                 AND uip.niche LIKE ?
                 AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                 ORDER BY RAND() LIMIT 1",
                [$wid, $userId, '%' . mb_substr($niche, 0, 30) . '%']
            );
        }

        if ($buddy) {
            $buddyName = $buddy->first_name ?: $buddy->name ?: 'ein anderes Mitglied';
            $body = "Hast du schon {$buddyName} kennengelernt? Ihr habt aehnliche Ziele. Tauscht euch aus!";
            $url = '/chat-rooms';
        } else {
            $body = "{$name}, schau mal in der Community vorbei! Dort findest du Gleichgesinnte.";
            $url = '/feed';
        }

        $this->push->schedule($wid, $userId, 'onboarding_day6', $coach, $body, $url);
        return ['step_type' => 'buddy_match', 'content' => $body];
    }

    /** Tag 7: Wochen-Report + optionale Produkt-Empfehlung */
    private function day7WeeklyReport(int $wid, int $userId, string $name, string $coach): ?array
    {
        // Stats der ersten Woche
        $lessons = $this->db->queryOne("SELECT COUNT(*) as cnt FROM course_progress WHERE user_id = ? AND completed = 1 AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId]);
        $posts = $this->db->queryOne("SELECT COUNT(*) as cnt FROM posts WHERE user_id = ? AND webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId, $wid]);
        $chats = $this->db->queryOne("SELECT COUNT(*) as cnt FROM chat_messages WHERE user_id = ? AND webapp_id = ? AND role = 'user' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId, $wid]);

        $ld = (int)($lessons->cnt ?? 0);
        $pc = (int)($posts->cnt ?? 0);
        $cm = (int)($chats->cnt ?? 0);

        try {
            $prompt = "Erstelle einen kurzen, motivierenden Wochen-Report (max 4 Saetze) fuer {$name}. "
                . "Erste Woche abgeschlossen! Stats: {$ld} Lektionen, {$pc} Posts, {$cm} Chat-Nachrichten. "
                . "Feiere die Erfolge, ermutige weiter zu machen. Sprich als {$coach}. Du/dein.";

            $model = $this->ai->resolveModel($wid, 'coaching');
            $result = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Erstelle den Report.']], $model, $wid, 0.7, 300);
            $body = trim($result['content'] ?? '');
        } catch (\Exception $e) {
            $body = "Erste Woche geschafft, {$name}! {$ld} Lektionen, {$pc} Posts — ein toller Start. Die naechste Woche wird noch besser!";
        }

        $this->push->schedule($wid, $userId, 'onboarding_day7', "Deine Woche mit {$coach}", mb_substr($body, 0, 200), '/dashboard');
        return ['step_type' => 'weekly_report', 'content' => $body];
    }

    /** Schritt als erledigt markieren */
    private function markCompleted(int $wid, int $userId, int $day, string $type, string $content): void
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? AND day_number = ?",
            [$wid, $userId, $day]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE agent_onboarding SET step_type = ?, content = ?, completed_at = NOW() WHERE id = ?",
                [$type, mb_substr($content, 0, 2000), $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO agent_onboarding (webapp_id, user_id, day_number, step_type, content, completed_at) VALUES (?, ?, ?, ?, ?, NOW())",
                [$wid, $userId, $day, $type, mb_substr($content, 0, 2000)]
            );
        }
    }

    /** Onboarding-Status eines Members */
    public function getStatus(int $wid, int $userId): array
    {
        $steps = $this->db->query(
            "SELECT day_number, step_type, completed_at, skipped FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? ORDER BY day_number",
            [$wid, $userId]
        );

        $completed = 0;
        $days = [];
        foreach ($steps as $s) {
            $days[$s->day_number] = [
                'type' => $s->step_type,
                'completed' => (bool)$s->completed_at,
                'skipped' => (bool)$s->skipped,
            ];
            if ($s->completed_at) $completed++;
        }

        return [
            'total_days' => 7,
            'completed_days' => $completed,
            'progress_pct' => round(($completed / 7) * 100),
            'days' => $days,
        ];
    }

    private function webappHasCredits(int $wid, int $cost): bool
    {
        try { return $this->credits->webappHasCredits($wid, $cost); }
        catch (\Exception $e) { return true; }
    }

    private function deductCredits(int $wid, int $cost, string $reason): void
    {
        try { $this->credits->deductWebapp($wid, 'onboarding_sequence', $reason); }
        catch (\Exception $e) {}
    }
}
