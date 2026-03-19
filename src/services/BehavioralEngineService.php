<?php
/**
 * glulando.de — Behavioral AI Engine v1.4
 * v1.4: Referral-Trigger via ReferralAutomationService
 * v1.3: Fix GROUP BY in qFirstCourse (only_full_group_by)
 * Proaktive KI-Reaktionen basierend auf Member-Verhalten.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class BehavioralEngineService
{
    private Database $db;
    private array $stats = ['checked' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0];
    private ?ReferralAutomationService $referralSvc = null;

    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $webapps = $this->db->query("SELECT DISTINCT webapp_id FROM ai_reaction_rules WHERE active = 1");
        foreach ($webapps as $w) $this->processWebapp((int)$w->webapp_id);
        return $this->stats;
    }

    private function processWebapp(int $wid): void
    {
        $rules = $this->db->query("SELECT * FROM ai_reaction_rules WHERE webapp_id = ? AND active = 1", [$wid]);
        foreach ($rules as $rule) {
            $cfg = json_decode($rule->trigger_config ?? '{}', true) ?: [];
            try {
                $users = $this->findUsers($wid, $rule->trigger_type, $cfg);
            } catch (\Throwable $e) {
                echo "  Rule {$rule->rule_key}: query error — " . $e->getMessage() . "\n";
                continue;
            }
            foreach ($users as $u) {
                $this->stats['checked']++;
                if ($this->inCooldown((int)$u->user_id, $wid, $rule->rule_key, (int)$rule->cooldown_hours)) {
                    $this->stats['skipped']++; continue;
                }
                $this->send($rule, $u, $wid) ? $this->stats['sent']++ : $this->stats['failed']++;
            }
        }
    }

    private function findUsers(int $w, string $type, array $c): array
    {
        // Referral-Trigger an spezialisierten Service delegieren
        if (str_starts_with($type, 'referral_')) {
            return $this->getReferralSvc()->findEligible($w, $type, $c);
        }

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
            default => [],
        };
    }

    // ═══════════════════════════════════════════
    // INAKTIVITÄT
    // ═══════════════════════════════════════════
    private function qInactive(int $w, int $days): array
    {
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email,
                    FROM_UNIXTIME(MAX(s.last_activity)) as last_seen
             FROM users u JOIN sessions s ON s.user_id = u.id
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
               AND u.role = 'member' AND u.status = 'active'
             GROUP BY u.id, u.name, u.first_name, u.email
             HAVING last_seen < DATE_SUB(NOW(), INTERVAL ? DAY)
                AND last_seen > DATE_SUB(NOW(), INTERVAL 30 DAY)", [$w, $days]
        );
    }

    // ═══════════════════════════════════════════
    // KURS-TRIGGER
    // ═══════════════════════════════════════════
    private function qCoursePaused(int $w, int $days, int $minP, int $maxP): array
    {
        return $this->db->query(
            "SELECT cp.user_id, u.name, u.first_name, u.email,
                    c.title as course_title, ROUND(AVG(cp.progress_percent),0) as progress
             FROM course_progress cp
             JOIN users u ON u.id = cp.user_id
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND cp.completed = 0
               AND cp.updated_at < DATE_SUB(NOW(), INTERVAL ? DAY)
               AND cp.updated_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY cp.user_id, cp.course_id, u.name, u.first_name, u.email, c.title
             HAVING progress BETWEEN ? AND ?", [$w, $days, $minP, $maxP]
        );
    }

    private function qQuizFailed(int $w): array
    {
        return $this->db->query(
            "SELECT qa.user_id, u.name, u.first_name, u.email,
                    q.title as quiz_title, qa.percentage as score
             FROM quiz_attempts qa
             JOIN users u ON u.id = qa.user_id
             JOIN quizzes q ON q.id = qa.quiz_id
             WHERE qa.webapp_id = ? AND qa.passed = 0
               AND qa.completed_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$w]
        );
    }

    private function qCourseCompleted(int $w): array
    {
        return $this->db->query(
            "SELECT cp.user_id, u.name, u.first_name, u.email, c.title as course_title
             FROM course_progress cp
             JOIN users u ON u.id = cp.user_id
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND cp.completed = 1
               AND cp.completed_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             GROUP BY cp.user_id, cp.course_id, u.name, u.first_name, u.email, c.title", [$w]
        );
    }

    // ═══════════════════════════════════════════
    // COMMUNITY
    // ═══════════════════════════════════════════
    private function qFirstPost(int $w): array
    {
        return $this->db->query(
            "SELECT p.user_id, u.name, u.first_name, u.email
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
               AND (SELECT COUNT(*) FROM posts p2 WHERE p2.user_id = p.user_id AND p2.webapp_id = ?) = 1
             GROUP BY p.user_id, u.name, u.first_name, u.email", [$w, $w]
        );
    }

    private function qActiveWeek(int $w, int $min): array
    {
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email,
                    (IFNULL(pc.cnt,0) + IFNULL(cc.cnt,0)) as activity
             FROM users u
             LEFT JOIN (SELECT user_id, COUNT(*) as cnt FROM posts WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY user_id) pc ON pc.user_id = u.id
             LEFT JOIN (SELECT c.user_id, COUNT(*) as cnt FROM comments c JOIN posts p ON p.id = c.post_id WHERE p.webapp_id = ? AND c.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY) GROUP BY c.user_id) cc ON cc.user_id = u.id
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
               AND u.role = 'member'
             HAVING activity >= ?", [$w, $w, $w, $min]
        );
    }

    // ═══════════════════════════════════════════
    // CREDITS
    // ═══════════════════════════════════════════
    private function qCreditsLow(int $w, int $thr): array
    {
        return $this->db->query(
            "SELECT uc.user_id, u.name, u.first_name, u.email, uc.balance
             FROM user_credits uc JOIN users u ON u.id = uc.user_id
             WHERE uc.webapp_id = ? AND uc.balance > 0 AND uc.balance < ? AND u.status = 'active'", [$w, $thr]
        );
    }

    private function qNeverBought(int $w): array
    {
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email
             FROM users u
             LEFT JOIN user_credits uc ON uc.user_id = u.id AND uc.webapp_id = ?
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
               AND u.role = 'member' AND u.status = 'active'
               AND (uc.total_purchased IS NULL OR uc.total_purchased = 0)
               AND u.created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)
               AND (SELECT COUNT(*) FROM sessions s WHERE s.user_id = u.id) >= 3", [$w, $w]
        );
    }

    // ═══════════════════════════════════════════
    // POSITIVE VERSTÄRKUNG
    // ═══════════════════════════════════════════
    private function qLoginStreak(int $w, int $days): array
    {
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email,
                    COUNT(DISTINCT DATE(FROM_UNIXTIME(s.last_activity))) as streak
             FROM users u JOIN sessions s ON s.user_id = u.id
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
               AND u.role = 'member'
               AND FROM_UNIXTIME(s.last_activity) > DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY u.id, u.name, u.first_name, u.email
             HAVING streak >= ?", [$w, $days, $days]
        );
    }

    private function qFirstCourse(int $w): array
    {
        return $this->db->query(
            "SELECT cp.user_id, u.name, u.first_name, u.email, c.title as course_title
             FROM course_progress cp
             JOIN users u ON u.id = cp.user_id
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND cp.updated_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
               AND (SELECT COUNT(DISTINCT course_id) FROM course_progress cp2 WHERE cp2.user_id = cp.user_id) = 1
             GROUP BY cp.user_id, u.name, u.first_name, u.email, c.title", [$w]
        );
    }

    // ═══════════════════════════════════════════
    // COOLDOWN + SENDEN
    // ═══════════════════════════════════════════
    private function inCooldown(int $uid, int $wid, string $key, int $hours): bool
    {
        $r = $this->db->query(
            "SELECT 1 FROM behavioral_notifications_sent
             WHERE user_id = ? AND webapp_id = ? AND rule_key = ?
               AND sent_at > DATE_SUB(NOW(), INTERVAL ? HOUR) LIMIT 1", [$uid, $wid, $key, $hours]
        );
        return !empty($r);
    }

    private function send(object $rule, object $user, int $wid): bool
    {
        $msg = $this->personalize($rule->message_template, $user);
        $name = $user->first_name ?: $user->name ?: 'Member';
        $ok = false;

        try {
            // Referral-Regeln: Combo-Send (Push → /chat + Chat-Injection)
            if ($rule->category === 'referral') {
                $ok = $this->getReferralSvc()->sendReferralNudge(
                    (int)$user->user_id, $wid,
                    $this->personalize($rule->title, $user), $msg, $user
                );
            } else {
                switch ($rule->action_type) {
                    case 'push':
                        $push = new PushService();
                        $payload = ['title' => $this->personalize($rule->title, $user), 'body' => $msg, 'url' => '/dashboard'];
                        if (!empty($rule->image_url)) $payload['image'] = $rule->image_url;
                        $r = $push->sendToUser((int)$user->user_id, $wid, $payload);
                        $ok = ($r['sent'] ?? 0) > 0;
                        break;
                    case 'chat':
                        $this->db->insert(
                            "INSERT INTO chat_messages (webapp_id, user_id, role, content, model, created_at) VALUES (?, ?, 'assistant', ?, 'behavioral-engine', NOW())",
                            [$wid, $user->user_id, $msg]
                        );
                        $ok = true;
                        break;
                    case 'email':
                        $mail = new MailService();
                        $subject = $this->personalize($rule->title, $user);
                        $mail->sendRaw($user->email, $name, $subject, "<p>{$msg}</p>", $wid);
                        $ok = true;
                        break;
                }
            }
        } catch (\Throwable $e) {
            echo "  Behavioral #{$rule->id} user {$user->user_id}: " . $e->getMessage() . "\n";
            return false;
        }

        if ($ok) {
            $ctx = json_encode(['name' => $name, 'course' => $user->course_title ?? null, 'progress' => $user->progress ?? null], JSON_UNESCAPED_UNICODE);
            $this->db->insert(
                "INSERT INTO behavioral_notifications_sent (user_id, webapp_id, rule_key, action_type, context_data) VALUES (?, ?, ?, ?, ?)",
                [$user->user_id, $wid, $rule->rule_key, $rule->action_type, $ctx]
            );
        }
        return $ok;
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

    // ═══════════════════════════════════════════
    // DEFAULT-REGELN SEEDEN
    // ═══════════════════════════════════════════
    public static function seedDefaults(int $wid): int
    {
        $db = Database::getInstance();
        $exists = $db->query("SELECT COUNT(*) as c FROM ai_reaction_rules WHERE webapp_id = ?", [$wid]);
        if (($exists[0]->c ?? 0) > 0) return 0;

        $rules = [
            ['inactive_3d','inactivity','Inaktiv seit 3 Tagen','Sanfte Erinnerung nach 3 Tagen Pause','inactive_days','{"days":3}','chat','Hey {name}, alles klar? Du warst ein paar Tage nicht da. Ich hab einen Quick-Tipp fuer dich — schreib mir einfach!',72],
            ['inactive_7d','inactivity','Inaktiv seit 7 Tagen','Push nach einer Woche Pause','inactive_days','{"days":7}','push','Dein Coach vermisst dich, {name}! Hier ist dein naechster Schritt — komm zurueck!',168],
            ['inactive_14d','inactivity','Inaktiv seit 14 Tagen','E-Mail nach zwei Wochen','inactive_days','{"days":14}','email','Wir vermissen dich — dein persoenlicher Plan wartet',336],
            ['course_paused_3d','course','Kurs pausiert (3 Tage)','Member hat Kurs bei 30-70% pausiert','course_paused','{"days":3,"min_pct":30,"max_pct":70}','push','Du bist schon bei {progress}% in "{course_title}" — nur noch ein kleines Stueck!',72],
            ['quiz_failed','course','Quiz nicht bestanden','Ermutigende Nachricht nach Quiz-Fehler','quiz_failed','{}','chat','Kein Problem, {name}! Das Quiz zu "{quiz_title}" war knifflig. Soll ich dir das Thema nochmal erklaeren?',24],
            ['course_done','course','Kurs abgeschlossen','Glueckwunsch + naechster Schritt','course_completed','{}','push','Glueckwunsch {name}! Du hast "{course_title}" abgeschlossen! Was moechtest du als naechstes lernen?',24],
            ['first_post','community','Erster Community-Post','Willkommen in der Community','first_post','{}','chat','Super, dein erster Beitrag! Hast du schon andere Members in deiner Nische entdeckt?',168],
            ['active_week','community','Aktive Woche (5+ Beitraege)','Belohnung fuer Community-Engagement','active_week','{"min_actions":5}','push','Wow {name}, du warst diese Woche super aktiv! Hier ist ein Bonus-Tipp fuer dich.',168],
            ['credits_low','credits','Credits unter 10','Erinnerung Credits nachzukaufen','credits_low','{"threshold":10}','push','Dein Credit-Guthaben wird knapp ({balance} uebrig). Sichere dir Nachschub!',168],
            ['never_bought','credits','Noch nie Credits gekauft','Sanfter Upsell fuer aktive Free-User','never_bought_active','{}','chat','Du nutzt die Plattform richtig gut, {name}! Mit Credits koenntest du noch viel mehr rausholen.',336],
            ['streak_7d','positive','7-Tage Login-Streak','Positive Verstaerkung fuer Disziplin','login_streak','{"days":7}','push','{name}, 7 Tage am Stueck dabei! Deine Disziplin zahlt sich aus.',168],
            ['first_course','positive','Erster Kurs gestartet','Motivation beim Kurs-Start','first_course_started','{}','chat','Super, {name}! Du hast deinen ersten Kurs gestartet: "{course_title}". Ich begleite dich durch jede Lektion!',168],
            ['referral_milestone','referral','Referral nach Meilenstein','Nach Kurs-Abschluss oder Streak Referral empfehlen','referral_milestone','{"min_courses_completed":1}','push','Hey {name}, du rockst das! Verdiene Credits durch Empfehlungen!',720],
            ['referral_social_active','referral','Referral fuer aktive Poster','Aktive Community-Member als Empfehler','referral_social_active','{"min_posts":3,"days":14}','push','{name}, teile das Erlebnis und verdiene Credits!',720],
            ['referral_happy_user','referral','Referral fuer Langzeit-User','Zufriedene User empfehlen gerne','referral_happy_user','{"min_days":14,"min_sessions":7}','push','{name}, kennst du jemanden der profitieren koennte?',720],
        ];
        $cnt = 0;
        foreach ($rules as $r) {
            $db->insert(
                "INSERT IGNORE INTO ai_reaction_rules (webapp_id,rule_key,category,title,description,trigger_type,trigger_config,action_type,message_template,cooldown_hours) VALUES (?,?,?,?,?,?,?,?,?,?)",
                [$wid, $r[0], $r[1], $r[2], $r[3], $r[4], $r[5], $r[6], $r[7], $r[8]]
            );
            $cnt++;
        }
        return $cnt;
    }
}
