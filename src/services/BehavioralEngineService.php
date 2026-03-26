<?php
/**
 * glulando.de — Behavioral AI Engine v2.2
 * v2.2: Smart Push-URLs statt immer /dashboard — je nach rule_key wird
 *       der User direkt zum relevanten Content verlinkt (/courses, /feed, /credits etc.)
 * v2.1: KI-personalisierte Push-Texte fuer Reactivation (inactive_7d, inactive_14d)
 *       via PushTextPersonalizer (Gemini Flash). Fallback auf Templates.
 * v2.0: UNIFIED — einziges Engagement-System.
 * v1.4: Referral-Trigger
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class BehavioralEngineService
{
    private Database $db;
    private array $stats = ['checked' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'ki' => 0];
    private ?ReferralAutomationService $referralSvc = null;
    private ?PushTextPersonalizer $personalizer = null;
    private array $pushCountCache = [];

    private const MAX_PUSH_PER_DAY = 3;
    private const QUIET_START = 22;
    private const QUIET_END = 8;
    private const KI_RULES = ['inactive_7d', 'inactive_14d'];

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        if ($this->isQuietHour()) { echo "  Behavioral: Ruhezeit\n"; return $this->stats; }
        $webapps = $this->db->query("SELECT DISTINCT webapp_id FROM ai_reaction_rules WHERE active = 1");
        foreach ($webapps as $w) $this->processWebapp((int)$w->webapp_id);
        return $this->stats;
    }

    private function isQuietHour(): bool
    {
        $h = (int)date('G');
        return $h >= self::QUIET_START || $h < self::QUIET_END;
    }

    private function processWebapp(int $wid): void
    {
        $this->pushCountCache = [];
        $rules = $this->db->query("SELECT * FROM ai_reaction_rules WHERE webapp_id = ? AND active = 1", [$wid]);
        foreach ($rules as $rule) {
            $cfg = json_decode($rule->trigger_config ?? '{}', true) ?: [];
            try { $users = $this->findUsers($wid, $rule->trigger_type, $cfg); }
            catch (\Throwable $e) { echo "  Rule {$rule->rule_key}: " . $e->getMessage() . "\n"; continue; }
            foreach ($users as $u) {
                $this->stats['checked']++;
                $uid = (int)$u->user_id;
                if ($this->inCooldown($uid, $wid, $rule->rule_key, (int)$rule->cooldown_hours)) { $this->stats['skipped']++; continue; }
                if ($rule->action_type === 'push' && $this->maxPushReached($uid, $wid)) { $this->stats['skipped']++; continue; }
                $this->send($rule, $u, $wid) ? $this->stats['sent']++ : $this->stats['failed']++;
            }
        }
    }

    private function maxPushReached(int $uid, int $wid): bool
    {
        if (!isset($this->pushCountCache[$uid])) {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) as cnt FROM behavioral_notifications_sent
                 WHERE user_id = ? AND webapp_id = ? AND action_type = 'push' AND DATE(sent_at) = CURDATE()", [$uid, $wid]);
            $this->pushCountCache[$uid] = (int)($r->cnt ?? 0);
        }
        return $this->pushCountCache[$uid] >= self::MAX_PUSH_PER_DAY;
    }

    private function findUsers(int $w, string $type, array $c): array
    {
        if (str_starts_with($type, 'referral_')) return $this->getReferralSvc()->findEligible($w, $type, $c);
        return match($type) {
            'inactive_days'        => $this->qInactive($w, (int)($c['days'] ?? 3)),
            'course_paused'        => $this->qCoursePaused($w, (int)($c['days'] ?? 3), (int)($c['min_pct'] ?? 30), (int)($c['max_pct'] ?? 70)),
            'quiz_failed'          => $this->qQuizFailed($w),
            'course_completed'     => $this->qCourseCompleted($w),
            'first_post'           => $this->qFirstPost($w),
            'active_week'          => $this->qActiveWeek($w, (int)($c['min_actions'] ?? 5)),
            'credits_low'          => $this->qCreditsLow($w, (int)($c['threshold'] ?? 10)),
            'never_bought_active'  => $this->qNeverBought($w),
            'login_streak'         => $this->qLoginStreak($w, (int)($c['days'] ?? 7)),
            'first_course_started' => $this->qFirstCourse($w),
            'welcome_new'          => $this->qWelcomeNew($w, (int)($c['hours'] ?? 48)),
            'streak_at_risk'       => $this->qStreakAtRisk($w, (int)($c['min_streak'] ?? 2)),
            default => [],
        };
    }

    private function qWelcomeNew(int $w, int $hours): array
    {
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email
             FROM users u
             WHERE u.webapp_id = ? AND u.role = 'member' AND u.active = 1
               AND u.created_at > DATE_SUB(NOW(), INTERVAL ? HOUR)
               AND (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id AND p.webapp_id = ?) = 0
               AND (SELECT COUNT(*) FROM chat_messages cm WHERE cm.user_id = u.id AND cm.webapp_id = ? AND cm.role = 'user') = 0",
            [$w, $hours, $w, $w]
        );
    }

    private function qStreakAtRisk(int $w, int $minStreak): array
    {
        return $this->db->query(
            "SELECT g.user_id, u.name, u.first_name, u.email, g.current_streak as streak
             FROM gamification_balances g
             JOIN users u ON u.id = g.user_id
             WHERE g.webapp_id = ? AND g.current_streak >= ?
               AND u.role = 'member' AND u.active = 1
               AND u.id NOT IN (
                   SELECT DISTINCT user_id FROM chat_messages
                   WHERE webapp_id = ? AND DATE(created_at) = CURDATE()
               )
               AND u.id NOT IN (
                   SELECT DISTINCT user_id FROM posts
                   WHERE webapp_id = ? AND DATE(created_at) = CURDATE()
               )", [$w, $minStreak, $w, $w]
        );
    }

    private function qInactive(int $w, int $days): array
    {
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email,
                    DATEDIFF(NOW(), u.last_login_at) as days_inactive
             FROM users u
             WHERE u.webapp_id = ? AND u.role = 'member' AND u.active = 1
               AND u.last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY)
               AND u.last_login_at > DATE_SUB(NOW(), INTERVAL 30 DAY)", [$w, $days]
        );
    }

    private function qCoursePaused(int $w, int $days, int $minP, int $maxP): array
    {
        return $this->db->query(
            "SELECT cp.user_id, u.name, u.first_name, u.email, c.title as course_title, c.id as course_id, ROUND(AVG(cp.progress_percent),0) as progress
             FROM course_progress cp JOIN users u ON u.id = cp.user_id JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND cp.completed = 0 AND cp.updated_at < DATE_SUB(NOW(), INTERVAL ? DAY) AND cp.updated_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY cp.user_id, cp.course_id, u.name, u.first_name, u.email, c.title, c.id
             HAVING progress BETWEEN ? AND ?", [$w, $days, $minP, $maxP]);
    }
    private function qQuizFailed(int $w): array
    {
        return $this->db->query("SELECT qa.user_id, u.name, u.first_name, u.email, q.title as quiz_title, qa.percentage as score FROM quiz_attempts qa JOIN users u ON u.id = qa.user_id JOIN quizzes q ON q.id = qa.quiz_id WHERE qa.webapp_id = ? AND qa.passed = 0 AND qa.completed_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$w]);
    }
    private function qCourseCompleted(int $w): array
    {
        return $this->db->query("SELECT cp.user_id, u.name, u.first_name, u.email, c.title as course_title, c.id as course_id FROM course_progress cp JOIN users u ON u.id = cp.user_id JOIN courses c ON c.id = cp.course_id WHERE c.webapp_id = ? AND cp.completed = 1 AND cp.completed_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) GROUP BY cp.user_id, cp.course_id, u.name, u.first_name, u.email, c.title, c.id", [$w]);
    }
    private function qFirstPost(int $w): array
    {
        return $this->db->query("SELECT p.user_id, u.name, u.first_name, u.email, MAX(p.id) as post_id FROM posts p JOIN users u ON u.id = p.user_id WHERE p.webapp_id = ? AND p.created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) AND (SELECT COUNT(*) FROM posts p2 WHERE p2.user_id = p.user_id AND p2.webapp_id = ?) = 1 GROUP BY p.user_id, u.name, u.first_name, u.email", [$w, $w]);
    }
    private function qActiveWeek(int $w, int $min): array
    {
        return $this->db->query("SELECT u.id as user_id, u.name, u.first_name, u.email, (IFNULL(pc.cnt,0)+IFNULL(cc.cnt,0)) as activity FROM users u LEFT JOIN (SELECT user_id, COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY user_id) pc ON pc.user_id = u.id LEFT JOIN (SELECT c.user_id, COUNT(*) as cnt FROM comments c JOIN posts p ON p.id = c.post_id WHERE p.webapp_id = ? AND c.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY c.user_id) cc ON cc.user_id = u.id WHERE u.webapp_id = ? AND u.role = 'member' HAVING activity >= ?", [$w, $w, $w, $min]);
    }
    private function qCreditsLow(int $w, int $thr): array
    {
        return $this->db->query("SELECT uc.user_id, u.name, u.first_name, u.email, uc.balance FROM user_credits uc JOIN users u ON u.id = uc.user_id WHERE uc.webapp_id = ? AND uc.balance > 0 AND uc.balance < ? AND u.active = 1", [$w, $thr]);
    }
    private function qNeverBought(int $w): array
    {
        return $this->db->query("SELECT u.id as user_id, u.name, u.first_name, u.email FROM users u LEFT JOIN user_credits uc ON uc.user_id = u.id AND uc.webapp_id = ? WHERE u.webapp_id = ? AND u.role = 'member' AND u.active = 1 AND (uc.total_purchased IS NULL OR uc.total_purchased = 0) AND u.created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)", [$w, $w]);
    }
    private function qLoginStreak(int $w, int $days): array
    {
        return $this->db->query("SELECT u.id as user_id, u.name, u.first_name, u.email, COUNT(DISTINCT DATE(FROM_UNIXTIME(s.last_activity))) as streak FROM users u JOIN sessions s ON s.user_id = u.id WHERE u.webapp_id = ? AND u.role = 'member' AND FROM_UNIXTIME(s.last_activity) > DATE_SUB(NOW(), INTERVAL ? DAY) GROUP BY u.id, u.name, u.first_name, u.email HAVING streak >= ?", [$w, $days, $days]);
    }
    private function qFirstCourse(int $w): array
    {
        return $this->db->query("SELECT cp.user_id, u.name, u.first_name, u.email, c.title as course_title, c.id as course_id FROM course_progress cp JOIN users u ON u.id = cp.user_id JOIN courses c ON c.id = cp.course_id WHERE c.webapp_id = ? AND cp.updated_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) AND (SELECT COUNT(DISTINCT course_id) FROM course_progress cp2 WHERE cp2.user_id = cp.user_id) = 1 GROUP BY cp.user_id, u.name, u.first_name, u.email, c.title, c.id", [$w]);
    }

    // ═══ COOLDOWN + SENDEN ═══
    private function inCooldown(int $uid, int $wid, string $key, int $hours): bool
    {
        $r = $this->db->query("SELECT 1 FROM behavioral_notifications_sent WHERE user_id = ? AND webapp_id = ? AND rule_key = ? AND sent_at > DATE_SUB(NOW(), INTERVAL ? HOUR) LIMIT 1", [$uid, $wid, $key, $hours]);
        return !empty($r);
    }

    /**
     * v2.2: Smarte URL-Aufloesung je nach rule_key + User-Context.
     */
    private function resolveUrl(string $ruleKey, object $user): string
    {
        // Spezifische IDs wenn vorhanden
        $postId = (int)($user->post_id ?? 0);
        $courseId = (int)($user->course_id ?? 0);

        return match ($ruleKey) {
            // Post-bezogen: direkt zum Post
            'first_post' => $postId ? "/post/{$postId}" : '/feed',

            // Kurs-bezogen: direkt zum Kurs oder Kurs-Uebersicht
            'course_paused_3d', 'course_done', 'first_course'
                => $courseId ? "/courses/{$courseId}" : '/courses',
            'quiz_failed' => '/courses',

            // Credits
            'credits_low', 'never_bought' => '/credits',

            // Referral
            'referral_milestone', 'referral_social_active', 'referral_happy_user'
                => '/referral',

            // Streak / Engagement → Dashboard
            'streak_warning', 'streak_7d', 'active_week' => '/dashboard',

            // Willkommen / Inaktiv → Dashboard
            'welcome', 'inactive_3d', 'inactive_7d', 'inactive_14d' => '/dashboard',

            default => '/dashboard',
        };
    }

    /**
     * v2.2: Push-URL nutzt resolveUrl() statt hardcoded /dashboard
     * v2.1: KI-Personalisierung fuer Reactivation-Regeln.
     */
    private function send(object $rule, object $user, int $wid): bool
    {
        $name = $user->first_name ?: $user->name ?: 'Member';
        $ok = false;

        // v2.1: KI-personalisierter Text fuer Reactivation
        $msg   = null;
        $title = null;
        $wasKi = false;

        if (in_array($rule->rule_key, self::KI_RULES)
            && $rule->action_type === 'push'
        ) {
            $kiResult = $this->tryReactivationKi(
                $wid, (int)$user->user_id, $name, $user
            );
            if ($kiResult) {
                $title = $kiResult['title'];
                $msg   = $kiResult['body'];
                $wasKi = true;
                $this->stats['ki']++;
            }
        }

        // Fallback: statisches Template
        if (!$msg) {
            $msg   = $this->personalize($rule->message_template, $user);
            $title = $this->personalize($rule->title ?? '', $user);
        }

        // v2.2: Smarte URL statt /dashboard
        $pushUrl = $this->resolveUrl($rule->rule_key, $user);

        try {
            if ($rule->category === 'referral') {
                $ok = $this->getReferralSvc()->sendReferralNudge((int)$user->user_id, $wid, $title, $msg, $user);
            } else {
                switch ($rule->action_type) {
                    case 'push':
                        $push = new PushService();
                        $payload = [
                            'title' => $title,
                            'body' => $msg,
                            'url' => $pushUrl,
                            'tag' => 'gl-' . $rule->rule_key . '-' . $wid,
                            'renotify' => true,
                        ];
                        if (!empty($rule->image_url)) $payload['image'] = $rule->image_url;
                        $r = $push->sendToUser((int)$user->user_id, $wid, $payload);
                        $ok = ($r['sent'] ?? 0) > 0;
                        if ($ok) $this->pushCountCache[(int)$user->user_id] = ($this->pushCountCache[(int)$user->user_id] ?? 0) + 1;
                        break;
                    case 'chat':
                        $this->db->insert("INSERT INTO chat_messages (webapp_id, user_id, role, content, model, created_at) VALUES (?, ?, 'assistant', ?, 'behavioral-engine', NOW())", [$wid, $user->user_id, $msg]);
                        $ok = true;
                        break;
                    case 'email':
                        (new MailService())->sendRaw($user->email, $name, $title, "<p>{$msg}</p>", $wid);
                        $ok = true;
                        break;
                }
            }
        } catch (\Throwable $e) {
            echo "  Behavioral #{$rule->id} user {$user->user_id}: " . $e->getMessage() . "\n";
            return false;
        }

        if ($ok) {
            $source = $wasKi ? 'ki-personalized' : 'template';
            $ctx = json_encode(['name' => $name, 'title' => $title, 'body' => $msg, 'url' => $pushUrl, 'course' => $user->course_title ?? null, 'progress' => $user->progress ?? null, 'category' => $rule->category ?? '', 'source' => $source], JSON_UNESCAPED_UNICODE);
            $this->db->insert("INSERT INTO behavioral_notifications_sent (user_id, webapp_id, rule_key, action_type, context_data) VALUES (?, ?, ?, ?, ?)", [$user->user_id, $wid, $rule->rule_key, $rule->action_type, $ctx]);
        }
        return $ok;
    }

    /**
     * v2.1: KI-personalisierter Reactivation-Push.
     */
    private function tryReactivationKi(
        int $wid, int $userId, string $name, object $user
    ): ?array {
        if (!$this->personalizer) {
            $this->personalizer = new PushTextPersonalizer();
        }

        // Coach-Name laden
        $wa = $this->db->queryOne(
            "SELECT bubble_coach_name, name FROM webapps WHERE id = ?", [$wid]
        );
        $coach = $wa->bubble_coach_name ?: $wa->name ?: 'Dein Coach';

        $daysInactive = (int)($user->days_inactive ?? 7);

        return $this->personalizer->personalize(
            $wid, $userId, 'reactivation', $name, $coach,
            ['days_inactive' => $daysInactive]
        );
    }

    private function getReferralSvc(): ReferralAutomationService
    {
        if (!$this->referralSvc) $this->referralSvc = new ReferralAutomationService();
        return $this->referralSvc;
    }

    private function personalize(string $tpl, object $u): string
    {
        return str_replace(
            ['{name}', '{first_name}', '{course_title}', '{progress}', '{score}', '{balance}', '{quiz_title}', '{streak}', '{activity}'],
            [$u->first_name ?: $u->name ?: 'du', $u->first_name ?: $u->name ?: 'du', $u->course_title ?? '', $u->progress ?? '', $u->score ?? '', $u->balance ?? '', $u->quiz_title ?? '', $u->streak ?? '', $u->activity ?? ''],
            $tpl
        );
    }

    public static function seedDefaults(int $wid): int
    {
        $db = Database::getInstance();
        $exists = $db->query("SELECT COUNT(*) as c FROM ai_reaction_rules WHERE webapp_id = ?", [$wid]);
        if (($exists[0]->c ?? 0) > 0) return 0;

        $rules = [
            ['welcome','onboarding','Willkommen','Push fuer neue Member','welcome_new','{"hours":48}','push','Willkommen, {name}! Entdecke die Community und starte deinen ersten Kurs.',48],
            ['streak_warning','retention','Streak in Gefahr','Push wenn Streak zu brechen droht','streak_at_risk','{"min_streak":2}','push','{name}, dein {streak}-Tage-Streak bricht gleich ab! Kurz reinschauen und Streak retten.',24],
            ['inactive_3d','inactivity','Inaktiv 3 Tage','Sanfte Chat-Erinnerung','inactive_days','{"days":3}','chat','Hey {name}, alles klar? Du warst ein paar Tage nicht da. Schreib mir einfach!',72],
            ['inactive_7d','inactivity','Inaktiv 7 Tage','Push nach einer Woche','inactive_days','{"days":7}','push','{name}, dein Coach vermisst dich! Komm zurueck — dein naechster Schritt wartet!',168],
            ['inactive_14d','inactivity','Inaktiv 14 Tage','E-Mail nach zwei Wochen','inactive_days','{"days":14}','email','Wir vermissen dich — dein persoenlicher Plan wartet',336],
            ['course_paused_3d','course','Kurs pausiert','Kurs bei 30-70% pausiert','course_paused','{"days":3,"min_pct":30,"max_pct":70}','push','Du bist bei {progress}% in "{course_title}" — nur noch ein kleines Stueck!',72],
            ['quiz_failed','course','Quiz nicht bestanden','Ermutigende Chat-Nachricht','quiz_failed','{}','chat','Kein Problem, {name}! Das Quiz war knifflig. Soll ich dir das Thema nochmal erklaeren?',24],
            ['course_done','course','Kurs abgeschlossen','Glueckwunsch-Push','course_completed','{}','push','Glueckwunsch {name}! "{course_title}" abgeschlossen! Was moechtest du als naechstes lernen?',24],
            ['first_post','community','Erster Post','Community-Willkommen','first_post','{}','chat','Super, dein erster Beitrag! Hast du schon andere Members entdeckt?',168],
            ['active_week','community','Aktive Woche','5+ Beitraege Belohnung','active_week','{"min_actions":5}','push','Wow {name}, du warst diese Woche super aktiv! Weiter so!',168],
            ['credits_low','credits','Credits niedrig','Erinnerung','credits_low','{"threshold":10}','push','Dein Credit-Guthaben wird knapp ({balance} uebrig). Sichere dir Nachschub!',168],
            ['never_bought','credits','Nie gekauft','Sanfter Upsell','never_bought_active','{}','chat','Du nutzt die Plattform richtig gut, {name}! Mit Credits koenntest du noch mehr rausholen.',336],
            ['streak_7d','positive','7-Tage Streak','Positive Verstaerkung','login_streak','{"days":7}','push','{name}, 7 Tage am Stueck! Deine Disziplin zahlt sich aus.',168],
            ['first_course','positive','Erster Kurs','Motivation beim Start','first_course_started','{}','chat','Super, {name}! Erster Kurs gestartet: "{course_title}". Ich begleite dich!',168],
            ['referral_milestone','referral','Referral Meilenstein','Nach Kurs-Abschluss','referral_milestone','{"min_courses_completed":1}','push','Hey {name}, verdiene Credits durch Empfehlungen!',720],
            ['referral_social_active','referral','Referral aktiv','Aktive Poster','referral_social_active','{"min_posts":3,"days":14}','push','{name}, teile das Erlebnis und verdiene Credits!',720],
            ['referral_happy_user','referral','Referral Langzeit','Zufriedene User','referral_happy_user','{"min_days":14,"min_sessions":7}','push','{name}, kennst du jemanden der profitieren koennte?',720],
        ];
        $cnt = 0;
        foreach ($rules as $r) {
            $db->insert("INSERT IGNORE INTO ai_reaction_rules (webapp_id,rule_key,category,title,description,trigger_type,trigger_config,action_type,message_template,cooldown_hours) VALUES (?,?,?,?,?,?,?,?,?,?)", [$wid, $r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6], $r[7], $r[8]]);
            $cnt++;
        }
        return $cnt;
    }
}
