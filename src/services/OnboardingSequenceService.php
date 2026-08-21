<?php
/**
 * glulando.de — OnboardingSequenceService v1.3
 * v1.3 (21.08.2026) — Day-0-Post-Text ist nicht mehr statisch.
 *   Bisher war jeder Willkommens-Post wortgleich; bei mehreren Neuanmeldungen
 *   pro Tag standen identische Posts untereinander im Feed. Jetzt liefert
 *   WelcomePostVariants::build() abwechselnde Texte (6 Varianten, Rotation
 *   ueber die Anzahl bisheriger Day-0-Posts der Webapp). Kein KI-Call.
 * v1.2 (20.08.2026) — vier Fixes an der Community-Begruessung (Day 0):
 *   1) ZEITFENSTER: 'created_at >= NOW() - 2 HOUR' -> 7 TAGE.
 *      Zusammen mit dem 1x-taeglichen Cron (10:00) wurde faktisch nur
 *      begruesst, wer sich zwischen 08:00 und 10:00 registriert hat.
 *      Alle anderen fielen dauerhaft raus und wurden NIE nachgeholt.
 *      Das 7-Tage-Fenster ist zugleich der Nachhol-Lauf: unbegruesste
 *      Bestands-Member der letzten Woche werden automatisch abgearbeitet.
 *      Idempotenz unveraendert ueber NOT EXISTS(agent_onboarding day_number=0).
 *   2) DURCHSATZ: LIMIT bleibt bewusst bei 10 pro Lauf (Flood-Schutz im Feed),
 *      dafuer laeuft der Runner jetzt stuendlich 8-20 Uhr (v1.1) -> bis zu
 *      130/Tag. ORDER BY created_at DESC: neueste Member zuerst.
 *   3) ECHTE BENACHRICHTIGUNG: Das '@Name' im Post ist reiner Text und
 *      erzeugt KEINE Mention. Der Begruesste hat seinen eigenen Welcome-Post
 *      bisher praktisch nie gesehen. Jetzt: notifications-Eintrag + Push,
 *      beide mit Deep-Link /dashboard?openPost={id} (Muster aus
 *      CommentNotificationService v1.3). Der alte Push ging auf '/feed' —
 *      das steht in PushService::DEAD_ROUTES und wurde auf '/dashboard'
 *      umgeschrieben, der Post oeffnete also nie.
 *   4) KEIN AGENT = KEINE MARKIERUNG: Ohne aktiven Fake-Experten wurde kein
 *      Post erstellt, der Member aber trotzdem als 'begruesst' markiert und
 *      damit dauerhaft ausgeschlossen. Jetzt Early-Return.
 *   + BUGFIX Days 1-7: markCompleted() wurde nur fuer Day 0 aufgerufen.
 *     Die 'done'-Pruefung verlangt completed_at IS NOT NULL -> sie griff nie,
 *     jeder Lauf feuerte den Tages-Push erneut. Bei 1x/Tag unauffaellig, beim
 *     stuendlichen Runner (v1.1) waeren es 13 Pushes/Tag/Member gewesen.
 * v1.1: + Day 0 — Sofortige Community-Begruessung via Fake Expert (Post + Push)
 * v1.0: 7-Tage automatische Begleitung neuer Members.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class OnboardingSequenceService
{
    private Database $db;
    private AiService $ai;
    private CreditService $credits;
    private SmartPushService $push;

    /** v1.2: Wie weit zurueck werden unbegruesste Member nachgeholt. */
    private const DAY0_LOOKBACK_DAYS = 7;
    /** v1.2: Max. Begruessungen pro Lauf — Flood-Schutz im Feed. */
    private const DAY0_LIMIT_PER_RUN = 10;

    public function __construct()
    {
        $this->db      = Database::getInstance();
        $this->ai      = new AiService();
        $this->credits = new CreditService();
        $this->push    = new SmartPushService();
    }

    public function startSequence(int $wid, int $userId): bool
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? AND day_number = 1",
            [$wid, $userId]
        );
        if ($existing) return false;
        $this->db->insert(
            "INSERT INTO agent_onboarding (webapp_id, user_id, day_number, step_type) VALUES (?, ?, 1, 'welcome')",
            [$wid, $userId]
        );
        return true;
    }

    public function processAll(int $wid, string $coachName): array
    {
        $stats = ['processed' => 0, 'skipped' => 0];

        // v1.2: Day 0 — alle noch unbegruessten Member der letzten 7 Tage,
        // neueste zuerst, gedeckelt pro Lauf.
        $newMembers = $this->db->query(
            "SELECT u.id, u.first_name, u.name FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
             AND u.role IN ('member','free')
             AND u.created_at >= DATE_SUB(NOW(), INTERVAL " . self::DAY0_LOOKBACK_DAYS . " DAY)
             AND NOT EXISTS (
               SELECT 1 FROM agent_onboarding ao
               WHERE ao.webapp_id = ? AND ao.user_id = u.id AND ao.day_number = 0
             )
             ORDER BY u.created_at DESC
             LIMIT " . self::DAY0_LIMIT_PER_RUN,
            [$wid, $wid]
        );
        foreach ($newMembers as $m) {
            $name = $m->first_name ?: $m->name ?: 'Neues Mitglied';
            $ok = $this->day0CommunityWelcome($wid, (int)$m->id, $name);
            if ($ok) {
                $this->markCompleted($wid, (int)$m->id, 0, $ok['step_type'], $ok['content']);
                $stats['processed']++;
            } else {
                $stats['skipped']++;
            }
            usleep(200000);
        }

        // Days 1–7 wie bisher
        $members = $this->db->query(
            "SELECT u.id, u.first_name, u.name,
                    DATEDIFF(NOW(), u.created_at) + 1 as day_num
             FROM users u
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
             AND u.role IN ('member','free')
             AND u.created_at >= DATE_SUB(NOW(), INTERVAL 8 DAY)
             LIMIT 50",
            [$wid]
        );
        foreach ($members as $m) {
            $dayNum    = min(7, max(1, (int)$m->day_num));
            $memberName = $m->first_name ?: $m->name ?: 'Neues Mitglied';
            $done = $this->db->queryOne(
                "SELECT id FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? AND day_number = ? AND (completed_at IS NOT NULL OR skipped = 1)",
                [$wid, $m->id, $dayNum]
            );
            if ($done) { $stats['skipped']++; continue; }
            $creditCost = in_array($dayNum, [5, 6]) ? 0 : 1;
            if ($creditCost > 0 && !$this->webappHasCredits($wid, $creditCost)) { $stats['skipped']++; continue; }
            $result = $this->executeDay($wid, (int)$m->id, $dayNum, $memberName, $coachName);
            if ($result) {
                // v1.2 BUGFIX: ohne markCompleted() wiederholte sich jeder Tag bei jedem Lauf.
                $this->markCompleted($wid, (int)$m->id, $dayNum, $result['step_type'], $result['content']);
                if ($creditCost > 0) $this->deductCredits($wid, $creditCost, "Onboarding Tag {$dayNum}: {$memberName}");
                $stats['processed']++;
            } else {
                $stats['skipped']++;
            }
            usleep(300000);
        }
        return $stats;
    }

    /**
     * Day 0: Sofortige Community-Begruessung durch Fake Expert.
     * Post im Vorstellungs-Space + echte Benachrichtigung + Push mit Deep-Link.
     */
    private function day0CommunityWelcome(int $wid, int $userId, string $memberName): ?array
    {
        $adminId = $this->getAdminId($wid);
        if (!$adminId) return null;

        // Passenden Expert-Agent waehlen
        $agent = $this->db->queryOne(
            "SELECT id, display_name, avatar_url, specialty FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL
             ORDER BY RAND() LIMIT 1",
            [$wid]
        );
        // v1.2: Ohne Agent kein Post -> Member NICHT als begruesst markieren.
        if (!$agent) return null;

        // Welche Specialties gibt es in dieser Community?
        $specs = $this->db->query(
            "SELECT DISTINCT specialty FROM fake_community_members
             WHERE webapp_id = ? AND is_active = 1 AND specialty IS NOT NULL",
            [$wid]
        );
        $specLabels = array_map(fn($s) => $this->specialtyLabel($s->specialty), $specs);

        // Intro-Space finden
        $space = $this->db->queryOne(
            "SELECT id FROM community_spaces WHERE webapp_id = ? AND status = 'active'
             AND (name LIKE '%vorstellung%' OR name LIKE '%willkommen%' OR name LIKE '%intro%' OR name LIKE '%welcome%')
             LIMIT 1",
            [$wid]
        );
        $spaceId = $space ? (int)$space->id : null;

        $agentName = $agent->display_name;
        $specList  = !empty($specLabels)
            ? implode(', ', array_slice($specLabels, 0, 6))
            : 'Mindset, Strategie, Gewohnheiten';

        // v1.3: Rotierender Text statt immer demselben Post.
        $seed = 0;
        try {
            $row = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM agent_onboarding WHERE webapp_id = ? AND day_number = 0",
                [$wid]
            );
            $seed = (int)($row->c ?? 0);
        } catch (\Throwable $e) {
            $seed = $userId;
        }
        $postContent = WelcomePostVariants::build($memberName, $agentName, $specList, $seed);

        $postId = $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, space_id, fake_member_id,
              display_name_override, avatar_url_override, likes_count, comments_count,
              is_pinned, is_ai_generated, created_at, last_activity_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, 0, 1, NOW(), NOW())",
            [$wid, $adminId, $postContent, $spaceId, $agent->id,
             $agent->display_name, $agent->avatar_url]
        );
        if (!$postId) return null;

        try {
            $this->db->insert(
                "INSERT INTO fake_member_activities (webapp_id, fake_member_id, activity_type, target_post_id, content, created_at)
                 VALUES (?, ?, 'post', ?, ?, NOW())",
                [$wid, $agent->id, $postId, mb_substr($postContent, 0, 200)]
            );
            $this->db->execute(
                "UPDATE fake_community_members SET last_activity_at = NOW() WHERE id = ?",
                [$agent->id]
            );
        } catch (\Throwable $e) { error_log('[Onboarding day0] activity: ' . $e->getMessage()); }

        $this->notifyWelcome($wid, $userId, $agentName, (int)$postId);

        return ['step_type' => 'community_welcome', 'content' => $postContent];
    }

    /**
     * v1.2: Echte Benachrichtigung statt reinem Text-"@Name".
     * In-App-Notification + Push, beide mit /dashboard?openPost={id}.
     */
    private function notifyWelcome(int $wid, int $userId, string $agentName, int $postId): void
    {
        $link  = "/dashboard?openPost={$postId}";
        $msg   = "{$agentName} hat dich in der Vorstellungsrunde begrüßt. Sag kurz Hallo!";

        try {
            $this->db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
                 VALUES (?, ?, 'mention', ?, ?, ?, 0, NOW())",
                [$userId, $wid, '👋 Willkommen!', $msg, $link]
            );
        } catch (\Throwable $e) { error_log('[Onboarding day0] notify: ' . $e->getMessage()); }

        try {
            (new PushService())->sendToUser($userId, $wid, [
                'title' => '👋 Willkommen in der Community!',
                'body'  => $msg,
                'url'   => $link,
                'data'  => ['url' => $link, 'type' => 'welcome'],
                'tag'   => "welcome-{$postId}",
            ]);
        } catch (\Throwable $e) { error_log('[Onboarding day0] push: ' . $e->getMessage()); }
    }

    private function specialtyLabel(string $spec): string
    {
        return match ($spec) {
            'mindset'       => 'Mindset',
            'habits'        => 'Gewohnheiten',
            'goals'         => 'Ziele',
            'relationships' => 'Beziehungen',
            'confidence'    => 'Selbstvertrauen',
            'productivity'  => 'Produktivität',
            'emotional'     => 'Emotionale Intelligenz',
            'resilience'    => 'Resilienz',
            'identity'      => 'Identität',
            'spirituality'  => 'Spiritualität',
            'communication' => 'Kommunikation',
            'leadership'    => 'Leadership',
            'motivation'    => 'Motivation',
            'boundaries'    => 'Grenzen setzen',
            'selfcare'      => 'Selbstfürsorge',
            'fitness'       => 'Fitness',
            'nutrition'     => 'Ernährung',
            'finance'       => 'Finanzen',
            'marketing'     => 'Marketing',
            'sales'         => 'Vertrieb',
            'strategy'      => 'Strategie',
            'seo'           => 'SEO',
            'ads'           => 'Werbeanzeigen',
            'content'       => 'Content',
            'email'         => 'E-Mail-Marketing',
            'tech'          => 'Tech & Tools',
            'design'        => 'Design',
            'crypto'        => 'Krypto',
            'investing'     => 'Investieren',
            'analytics'     => 'Analytics',
            default         => ucfirst($spec),
        };
    }

    private function executeDay(int $wid, int $userId, int $day, string $memberName, string $coachName): ?array
    {
        return match ($day) {
            1 => $this->day1Welcome($wid, $userId, $memberName, $coachName),
            2 => $this->day2FirstLesson($wid, $userId, $memberName, $coachName),
            3 => $this->day3CommunityIntro($wid, $userId, $memberName, $coachName),
            4 => $this->day4Quiz($wid, $userId, $memberName, $coachName),
            5 => $this->day5StreakCelebration($wid, $userId, $memberName, $coachName),
            6 => $this->day6BuddyMatch($wid, $userId, $memberName, $coachName),
            7 => $this->day7WeeklyReport($wid, $userId, $memberName, $coachName),
            default => null,
        };
    }

    private function day1Welcome(int $wid, int $userId, string $name, string $coach): ?array
    {
        $body = "Willkommen {$name}! Ich bin {$coach}, dein persoenlicher Coach. "
            . "Ich begleite dich die naechsten 7 Tage und helfe dir beim Start. "
            . "Oeffne die App und sag mir: Was ist dein wichtigstes Ziel?";
        $this->push->schedule($wid, $userId, 'onboarding_day1', $coach, $body, '/chat');
        return ['step_type' => 'welcome', 'content' => $body];
    }

    private function day2FirstLesson(int $wid, int $userId, string $name, string $coach): ?array
    {
        $course = $this->db->queryOne(
            "SELECT id, title FROM courses WHERE webapp_id = ? AND status = 'published' ORDER BY sort_order ASC, id ASC LIMIT 1",
            [$wid]
        );
        if ($course) {
            $body = "Hey {$name}! Bereit fuer deine erste Lektion? Ich empfehle: \"{$course->title}\". Nur ein paar Minuten — der perfekte Start!";
            $url  = '/courses/' . $course->id;
        } else {
            $body = "Hey {$name}! Tag 2 — schau dich in der Community um. Im Feed findest du Tipps und kannst Fragen stellen.";
            $url  = '/dashboard';
        }
        $this->push->schedule($wid, $userId, 'onboarding_day2', $coach, $body, $url);
        return ['step_type' => 'first_lesson', 'content' => $body];
    }

    private function day3CommunityIntro(int $wid, int $userId, string $name, string $coach): ?array
    {
        $intent = $this->db->queryOne("SELECT niche, experience_level FROM user_intent_profiles WHERE user_id = ?", [$userId]);
        $niche  = $intent->niche ?? '';
        $level  = $intent->experience_level ?? 'Anfaenger';
        try {
            $prompt = "Erstelle einen kurzen Vorstellungstext (max 3 Saetze, Ich-Form) fuer {$name}. Nische: {$niche}. Level: {$level}. Nur den Text.";
            $model  = $this->ai->resolveModel($wid, 'coaching');
            $r      = $this->ai->chat($prompt, [['role' => 'user', 'content' => 'Schreibe.']], $model, $wid, 0.8, 200);
            $introText = trim($r['content'] ?? '');
        } catch (\Exception $e) {
            $introText = "Hey! Ich bin {$name} und freue mich hier zu sein.";
        }
        $body = "Du bist jetzt 2 Tage dabei! Ich habe dir einen Vorstellungstext vorbereitet — du kannst ihn anpassen.";
        try { (new SessionContextService())->set($userId, $wid, 'onboarding_intro_text', ['text' => $introText], 86400 * 3); } catch (\Exception $e) {}
        $this->push->schedule($wid, $userId, 'onboarding_day3', $coach, $body, '/dashboard');
        return ['step_type' => 'community_intro', 'content' => $introText];
    }

    private function day4Quiz(int $wid, int $userId, string $name, string $coach): ?array
    {
        try {
            $micro = new MicroContentService();
            $quiz  = $micro->generateQuiz($wid, $userId, $coach);
            if ($quiz) {
                $this->push->schedule($wid, $userId, 'onboarding_day4', $coach, 'Quick-Quiz! Teste dein Wissen.', '/chat');
                return ['step_type' => 'quiz', 'content' => $quiz['body']];
            }
        } catch (\Exception $e) {}
        $body = "{$name}, Tag 4! Wie laeuft es? Schreib mir im Chat.";
        $this->push->schedule($wid, $userId, 'onboarding_day4', $coach, $body, '/chat');
        return ['step_type' => 'quiz_fallback', 'content' => $body];
    }

    private function day5StreakCelebration(int $wid, int $userId, string $name, string $coach): ?array
    {
        $streak = $this->db->queryOne("SELECT current_streak FROM gamification_balances WHERE user_id = ? AND webapp_id = ?", [$userId, $wid]);
        $s      = (int)($streak->current_streak ?? 0);
        $body   = $s >= 5 ? "5-Tage-Streak! {$name}, du bist on fire!" : "Tag 5, {$name}! Dabei geblieben — das zählt. Was steht heute an?";
        $this->push->schedule($wid, $userId, 'onboarding_day5', $coach, $body, '/dashboard');
        return ['step_type' => 'streak_celebration', 'content' => $body];
    }

    private function day6BuddyMatch(int $wid, int $userId, string $name, string $coach): ?array
    {
        $intent = $this->db->queryOne("SELECT niche FROM user_intent_profiles WHERE user_id = ?", [$userId]);
        $niche  = $intent->niche ?? '';
        $buddy  = null;
        if (!empty($niche)) {
            $buddy = $this->db->queryOne(
                "SELECT u.first_name, u.name FROM users u JOIN user_intent_profiles uip ON uip.user_id = u.id
                 WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                 AND u.role = 'member' AND u.id != ? AND uip.niche LIKE ?
                 AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY RAND() LIMIT 1",
                [$wid, $userId, '%' . mb_substr($niche, 0, 30) . '%']
            );
        }
        if ($buddy) {
            $bn   = $buddy->first_name ?: $buddy->name ?: 'ein Mitglied';
            $body = "Hast du schon {$bn} kennengelernt? Ihr habt aehnliche Ziele!";
            $url  = '/chat-rooms';
        } else {
            $body = "{$name}, schau in der Community vorbei — dort findest du Gleichgesinnte.";
            $url  = '/dashboard';
        }
        $this->push->schedule($wid, $userId, 'onboarding_day6', $coach, $body, $url);
        return ['step_type' => 'buddy_match', 'content' => $body];
    }

    private function day7WeeklyReport(int $wid, int $userId, string $name, string $coach): ?array
    {
        $ld = (int)($this->db->queryOne("SELECT COUNT(*) as c FROM course_progress WHERE user_id = ? AND completed = 1 AND completed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId])->c ?? 0);
        $pc = (int)($this->db->queryOne("SELECT COUNT(*) as c FROM posts WHERE user_id = ? AND webapp_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)", [$userId, $wid])->c ?? 0);
        try {
            $model  = $this->ai->resolveModel($wid, 'coaching');
            $r      = $this->ai->chat("Kurzer motivierender Wochen-Report (max 3 Saetze) fuer {$name}. {$ld} Lektionen, {$pc} Posts. Feiere Erfolge. Sprich als {$coach}.",
                [['role' => 'user', 'content' => 'Report.']], $model, $wid, 0.7, 200);
            $body = trim($r['content'] ?? '');
        } catch (\Exception $e) {
            $body = "Erste Woche geschafft, {$name}! {$ld} Lektionen, {$pc} Posts — ein starker Start.";
        }
        $this->push->schedule($wid, $userId, 'onboarding_day7', "Deine Woche mit {$coach}", mb_substr($body, 0, 200), '/dashboard');
        return ['step_type' => 'weekly_report', 'content' => $body];
    }

    private function markCompleted(int $wid, int $userId, int $day, string $type, string $content): void
    {
        $ex = $this->db->queryOne("SELECT id FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? AND day_number = ?", [$wid, $userId, $day]);
        if ($ex) {
            $this->db->execute("UPDATE agent_onboarding SET step_type = ?, content = ?, completed_at = NOW() WHERE id = ?", [$type, mb_substr($content, 0, 2000), $ex->id]);
        } else {
            $this->db->insert("INSERT INTO agent_onboarding (webapp_id, user_id, day_number, step_type, content, completed_at) VALUES (?, ?, ?, ?, ?, NOW())", [$wid, $userId, $day, $type, mb_substr($content, 0, 2000)]);
        }
    }

    public function getStatus(int $wid, int $userId): array
    {
        $steps = $this->db->query("SELECT day_number, step_type, completed_at, skipped FROM agent_onboarding WHERE webapp_id = ? AND user_id = ? ORDER BY day_number", [$wid, $userId]);
        $completed = 0;
        $days = [];
        foreach ($steps as $s) {
            $days[$s->day_number] = ['type' => $s->step_type, 'completed' => (bool)$s->completed_at, 'skipped' => (bool)$s->skipped];
            if ($s->completed_at) $completed++;
        }
        return ['total_days' => 7, 'completed_days' => $completed, 'progress_pct' => round(($completed / max(1, count($days))) * 100), 'days' => $days];
    }

    private function getAdminId(int $wid): ?int
    {
        $a = $this->db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role IN ('admin','superadmin') LIMIT 1", [$wid]);
        if ($a) return (int)$a->id;
        $t = $this->db->queryOne("SELECT t.owner_user_id FROM tenants t JOIN webapps w ON w.tenant_id = t.id WHERE w.id = ?", [$wid]);
        return $t ? (int)$t->owner_user_id : null;
    }

    private function webappHasCredits(int $wid, int $cost): bool
    { try { return $this->credits->webappHasCredits($wid, $cost); } catch (\Exception $e) { return true; } }

    private function deductCredits(int $wid, int $cost, string $reason): void
    { try { $this->credits->deductWebapp($wid, 'onboarding_sequence', $reason); } catch (\Exception $e) {} }
}
