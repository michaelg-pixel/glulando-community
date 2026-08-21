<?php
/**
 * glulando.de — Behavioral AI Engine v2.5
 * v2.5: + Trigger 'content_interest' — mehrfach angesehen, nicht gekauft.
 *        Quelle: member_view_log (ViewTrackController + gl-view-tracker.js).
 *        Deckt bezahlte Kurse UND bezahlte/Credit-Spaces ab (UNION ALL),
 *        Dedupe auf 1 Ziel je Member (meistgesehenes gewinnt).
 * v2.4: + Trigger 'video_abandoned' — nutzt video_watch_log (Bunny-GUID) +
 *        course_videos-Mapping. Push wenn Member >=60s in einem Kursvideo war,
 *        seit >=4h nicht zurueckkam (Fenster 48h) und den Kurs nicht
 *        abgeschlossen hat. Rein additiv, keine bestehende Logik geaendert.
 * v2.3: FIX — users.tenant_id statt webapp_id, users.status statt active
 *        FIX — course_progress hat kein webapp_id/progress_percent
 *        FIX — gamification_balances existiert nicht → streak_warning deaktiviert
 * v2.2: Smart Push-URLs
 * v2.1: KI-personalisierte Push-Texte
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

    /** Tenant-ID fuer eine webapp_id holen (cached) */
    private array $tidCache = [];
    private function tid(int $wid): int
    {
        if (!isset($this->tidCache[$wid])) {
            $r = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$wid]);
            $this->tidCache[$wid] = $r ? (int)$r->tenant_id : 0;
        }
        return $this->tidCache[$wid];
    }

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
            'course_paused'        => $this->qCoursePaused($w, (int)($c['days'] ?? 3)),
            'quiz_failed'          => $this->qQuizFailed($w),
            'course_completed'     => $this->qCourseCompleted($w),
            'first_post'           => $this->qFirstPost($w),
            'active_week'          => $this->qActiveWeek($w, (int)($c['min_actions'] ?? 5)),
            'credits_low'          => $this->qCreditsLow($w, (int)($c['threshold'] ?? 10)),
            'never_bought_active'  => $this->qNeverBought($w),
            'login_streak'         => $this->qLoginStreak($w, (int)($c['days'] ?? 7)),
            'first_course_started' => $this->qFirstCourse($w),
            'welcome_new'          => $this->qWelcomeNew($w, (int)($c['hours'] ?? 48)),
            'video_abandoned'      => $this->qVideoAbandoned($w, (int)($c['min_seconds'] ?? 60), (int)($c['gap_hours'] ?? 4)),
            'content_interest'     => $this->qContentInterest($w, (int)($c['min_views'] ?? 3), (int)($c['days'] ?? 14)),
            'streak_at_risk'       => [], // gamification_balances existiert nicht
            default => [],
        };
    }

    // ═══ QUERIES — v2.3: tenant_id + status ═══

    private function qInactive(int $w, int $days): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email,
                    DATEDIFF(NOW(), u.last_login_at) as days_inactive
             FROM users u
             WHERE u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
               AND u.last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY)
               AND u.last_login_at > DATE_SUB(NOW(), INTERVAL 30 DAY)", [$tid, $days]
        );
    }

    private function qWelcomeNew(int $w, int $hours): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email
             FROM users u
             WHERE u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
               AND u.created_at > DATE_SUB(NOW(), INTERVAL ? HOUR)
               AND (SELECT COUNT(*) FROM posts p WHERE p.user_id = u.id AND p.webapp_id = ?) = 0
               AND (SELECT COUNT(*) FROM chat_messages cm WHERE cm.user_id = u.id AND cm.webapp_id = ? AND cm.role = 'user') = 0",
            [$tid, $hours, $w, $w]
        );
    }

    private function qCoursePaused(int $w, int $days): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT cp.user_id, u.name, u.first_name, u.email, c.title as course_title, c.id as course_id
             FROM course_progress cp
             JOIN users u ON u.id = cp.user_id
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND u.tenant_id = ? AND u.status = 'active'
               AND cp.completed = 0
               AND cp.updated_at < DATE_SUB(NOW(), INTERVAL ? DAY)
               AND cp.updated_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY cp.user_id, c.id, u.name, u.first_name, u.email, c.title",
            [$w, $tid, $days]
        );
    }

    private function qQuizFailed(int $w): array
    {
        return $this->db->query(
            "SELECT qa.user_id, u.name, u.first_name, u.email, q.title as quiz_title, qa.percentage as score
             FROM quiz_attempts qa
             JOIN users u ON u.id = qa.user_id
             JOIN quizzes q ON q.id = qa.quiz_id
             WHERE qa.webapp_id = ? AND qa.passed = 0
               AND qa.completed_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)", [$w]
        );
    }

    private function qCourseCompleted(int $w): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT cp.user_id, u.name, u.first_name, u.email, c.title as course_title, c.id as course_id
             FROM course_progress cp
             JOIN users u ON u.id = cp.user_id
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND u.tenant_id = ? AND cp.completed = 1
               AND cp.completed_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
             GROUP BY cp.user_id, c.id, u.name, u.first_name, u.email, c.title",
            [$w, $tid]
        );
    }

    private function qFirstPost(int $w): array
    {
        return $this->db->query(
            "SELECT p.user_id, u.name, u.first_name, u.email, MAX(p.id) as post_id
             FROM posts p JOIN users u ON u.id = p.user_id
             WHERE p.webapp_id = ? AND p.created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
               AND (SELECT COUNT(*) FROM posts p2 WHERE p2.user_id = p.user_id AND p2.webapp_id = ?) = 1
             GROUP BY p.user_id, u.name, u.first_name, u.email", [$w, $w]
        );
    }

    private function qActiveWeek(int $w, int $min): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email,
                    (IFNULL(pc.cnt,0) + IFNULL(cc.cnt,0)) as activity
             FROM users u
             LEFT JOIN (SELECT user_id, COUNT(*) as cnt FROM posts
                        WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
                        GROUP BY user_id) pc ON pc.user_id = u.id
             LEFT JOIN (SELECT c.user_id, COUNT(*) as cnt FROM comments c
                        JOIN posts p ON p.id = c.post_id
                        WHERE p.webapp_id = ? AND c.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
                        GROUP BY c.user_id) cc ON cc.user_id = u.id
             WHERE u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
             HAVING activity >= ?", [$w, $w, $tid, $min]
        );
    }

    private function qCreditsLow(int $w, int $thr): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT uc.user_id, u.name, u.first_name, u.email, uc.balance
             FROM user_credits uc
             JOIN users u ON u.id = uc.user_id
             WHERE uc.webapp_id = ? AND u.tenant_id = ? AND u.status = 'active'
               AND uc.balance > 0 AND uc.balance < ?", [$w, $tid, $thr]
        );
    }

    private function qNeverBought(int $w): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email
             FROM users u
             LEFT JOIN user_credits uc ON uc.user_id = u.id AND uc.webapp_id = ?
             WHERE u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
               AND (uc.total_purchased IS NULL OR uc.total_purchased = 0)
               AND u.created_at < DATE_SUB(NOW(), INTERVAL 3 DAY)", [$w, $tid]
        );
    }

    private function qLoginStreak(int $w, int $days): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT u.id as user_id, u.name, u.first_name, u.email
             FROM users u
             WHERE u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
               AND u.last_login_at > DATE_SUB(NOW(), INTERVAL 1 DAY)
               AND u.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)", [$tid, $days]
        );
    }

    private function qFirstCourse(int $w): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT cp.user_id, u.name, u.first_name, u.email, c.title as course_title, c.id as course_id
             FROM course_progress cp
             JOIN users u ON u.id = cp.user_id
             JOIN courses c ON c.id = cp.course_id
             WHERE c.webapp_id = ? AND u.tenant_id = ?
               AND cp.updated_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)
               AND (SELECT COUNT(DISTINCT cp2.course_id) FROM course_progress cp2 WHERE cp2.user_id = cp.user_id) = 1
             GROUP BY cp.user_id, c.id, u.name, u.first_name, u.email, c.title",
            [$w, $tid]
        );
    }

    /**
     * v2.4: Kursvideo angefangen, aber nicht zurueckgekehrt.
     * video_watch_log.video_id = Bunny-GUID, Mapping via course_videos.video_url LIKE.
     * Bedingungen: >=min_seconds gesehen (48h-Fenster), letzte Aktivitaet >=gap_hours her,
     * Kurs nicht abgeschlossen, Video nicht fast fertig (falls duration_seconds bekannt).
     * COLLATE-Fix noetig (video_watch_log utf8mb4_general_ci vs course_videos utf8mb4_0900_ai_ci).
     * GROUP BY user: 1 Push pro Member, meistgesehenes Video gewinnt.
     */
    private function qVideoAbandoned(int $w, int $minSec, int $gapH): array
    {
        $tid = $this->tid($w);
        return $this->db->query(
            "SELECT vw.user_id, u.name, u.first_name, u.email,
                    SUBSTRING_INDEX(GROUP_CONCAT(c.title ORDER BY vw.total_sec DESC, c.id ASC SEPARATOR '||'), '||', 1) as course_title,
                    CAST(SUBSTRING_INDEX(GROUP_CONCAT(c.id ORDER BY vw.total_sec DESC, c.id ASC), ',', 1) AS UNSIGNED) as course_id,
                    SUBSTRING_INDEX(GROUP_CONCAT(cv.title ORDER BY vw.total_sec DESC, c.id ASC SEPARATOR '||'), '||', 1) as video_title
             FROM (
                 SELECT user_id, video_id, SUM(seconds_watched) as total_sec, MAX(created_at) as last_watch
                 FROM video_watch_log
                 WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 48 HOUR)
                 GROUP BY user_id, video_id
             ) vw
             JOIN users u ON u.id = vw.user_id
             JOIN course_videos cv ON cv.video_url COLLATE utf8mb4_general_ci LIKE CONCAT('%', vw.video_id, '%')
             JOIN courses c ON c.id = cv.course_id
             WHERE u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
               AND c.webapp_id = ?
               AND vw.total_sec >= ?
               AND vw.last_watch < DATE_SUB(NOW(), INTERVAL ? HOUR)
               AND (cv.duration_seconds = 0 OR cv.duration_seconds IS NULL OR vw.total_sec < cv.duration_seconds * 0.9)
               AND NOT EXISTS (SELECT 1 FROM course_progress cp
                               WHERE cp.user_id = vw.user_id AND cp.course_id = c.id AND cp.completed = 1)
             GROUP BY vw.user_id, u.name, u.first_name, u.email",
            [$w, $tid, $w, $minSec, $gapH]
        );
    }

    /**
     * v2.5: Kaufinteresse ohne Kauf — mehrfach angesehen, nicht freigeschaltet.
     * Quelle: member_view_log (gefuellt von ViewTrackController).
     * Zweig 1: bezahlte Kurse (price > 0) ohne aktives course_enrollment.
     * Zweig 2: paid/credits-Spaces ohne aktive community_space_members-Zeile.
     * Dedupe in PHP: je Member nur das meistgesehene Ziel.
     */
    private function qContentInterest(int $w, int $minViews, int $days): array
    {
        $tid = $this->tid($w);

        $rows = $this->db->query(
            "SELECT * FROM (
               SELECT v.user_id, u.name, u.first_name, u.email,
                      c.title AS course_title, c.id AS course_id,
                      'course' AS kind, SUM(v.view_count) AS views
                 FROM member_view_log v
                 JOIN users u ON u.id = v.user_id
                 JOIN courses c ON c.id = v.target_id AND c.webapp_id = ?
                WHERE v.webapp_id = ? AND v.target_type = 'course'
                  AND v.view_date > DATE_SUB(UTC_DATE(), INTERVAL ? DAY)
                  AND u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
                  AND c.status = 'published' AND c.price > 0
                  AND NOT EXISTS (SELECT 1 FROM course_enrollments ce
                                   WHERE ce.user_id = v.user_id AND ce.course_id = c.id
                                     AND ce.status = 'active' AND ce.scope = 'full')
                GROUP BY v.user_id, u.name, u.first_name, u.email, c.id, c.title
               HAVING views >= ?
               UNION ALL
               SELECT v.user_id, u.name, u.first_name, u.email,
                      s.name AS course_title, s.id AS course_id,
                      'space' AS kind, SUM(v.view_count) AS views
                 FROM member_view_log v
                 JOIN users u ON u.id = v.user_id
                 JOIN community_spaces s ON s.id = v.target_id AND s.webapp_id = ?
                WHERE v.webapp_id = ? AND v.target_type = 'space'
                  AND v.view_date > DATE_SUB(UTC_DATE(), INTERVAL ? DAY)
                  AND u.tenant_id = ? AND u.role = 'member' AND u.status = 'active'
                  AND s.status = 'active' AND s.is_archived = 0
                  AND s.access_type IN ('paid','credits')
                  AND NOT EXISTS (SELECT 1 FROM community_space_members sm
                                   WHERE sm.user_id = v.user_id AND sm.space_id = s.id
                                     AND sm.payment_status = 'active')
                GROUP BY v.user_id, u.name, u.first_name, u.email, s.id, s.name
               HAVING views >= ?
             ) x ORDER BY x.views DESC",
            [$w, $w, $days, $tid, $minViews, $w, $w, $days, $tid, $minViews]
        );

        // Je Member nur ein Ziel (Liste ist nach views DESC sortiert).
        $out = []; $seen = [];
        foreach ($rows as $r) {
            $uid = (int)$r->user_id;
            if (isset($seen[$uid])) continue;
            $seen[$uid] = true;
            $out[] = $r;
        }
        return $out;
    }

    // ═══ COOLDOWN + SENDEN ═══

    private function inCooldown(int $uid, int $wid, string $key, int $hours): bool
    {
        $r = $this->db->query("SELECT 1 FROM behavioral_notifications_sent WHERE user_id = ? AND webapp_id = ? AND rule_key = ? AND sent_at > DATE_SUB(NOW(), INTERVAL ? HOUR) LIMIT 1", [$uid, $wid, $key, $hours]);
        return !empty($r);
    }

    private function resolveUrl(string $ruleKey, object $user): string
    {
        $postId = (int)($user->post_id ?? 0);
        $courseId = (int)($user->course_id ?? 0);

        // v2.5: content_interest liefert Kurse UND Spaces -> Ziel nach kind.
        if ($ruleKey === 'content_interest') {
            if (($user->kind ?? '') === 'space') {
                return $courseId ? "/dashboard?openSpace={$courseId}" : '/dashboard';
            }
            return $courseId ? "/courses/{$courseId}" : '/courses';
        }

        return match ($ruleKey) {
            'first_post' => $postId ? "/post/{$postId}" : '/feed',
            'course_paused_3d', 'course_done', 'first_course', 'video_abandoned' => $courseId ? "/courses/{$courseId}" : '/courses',
            'quiz_failed' => '/courses',
            'credits_low', 'never_bought' => '/credits',
            'referral_milestone', 'referral_social_active', 'referral_happy_user' => '/referral',
            'streak_warning', 'streak_7d', 'active_week' => '/dashboard',
            default => '/dashboard',
        };
    }

    private function send(object $rule, object $user, int $wid): bool
    {
        $name = $user->first_name ?: $user->name ?: 'Member';
        $ok = false;
        $msg = null; $title = null; $wasKi = false;

        if (in_array($rule->rule_key, self::KI_RULES) && $rule->action_type === 'push') {
            $kiResult = $this->tryReactivationKi($wid, (int)$user->user_id, $name, $user);
            if ($kiResult) { $title = $kiResult['title']; $msg = $kiResult['body']; $wasKi = true; $this->stats['ki']++; }
        }

        if (!$msg) {
            $msg = $this->personalize($rule->message_template, $user);
            $title = $this->personalize($rule->title ?? '', $user);
        }

        $pushUrl = $this->resolveUrl($rule->rule_key, $user);

        try {
            if ($rule->category === 'referral') {
                $ok = $this->getReferralSvc()->sendReferralNudge((int)$user->user_id, $wid, $title, $msg, $user);
            } else {
                switch ($rule->action_type) {
                    case 'push':
                        $push = new PushService();
                        $payload = ['title' => $title, 'body' => $msg, 'url' => $pushUrl, 'tag' => 'gl-' . $rule->rule_key . '-' . $wid, 'renotify' => true];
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
            $ctx = json_encode(['name' => $name, 'title' => $title, 'body' => $msg, 'url' => $pushUrl, 'course' => $user->course_title ?? null, 'category' => $rule->category ?? '', 'source' => $source], JSON_UNESCAPED_UNICODE);
            $this->db->insert("INSERT INTO behavioral_notifications_sent (user_id, webapp_id, rule_key, action_type, context_data) VALUES (?, ?, ?, ?, ?)", [$user->user_id, $wid, $rule->rule_key, $rule->action_type, $ctx]);
        }
        return $ok;
    }

    private function tryReactivationKi(int $wid, int $userId, string $name, object $user): ?array
    {
        if (!$this->personalizer) $this->personalizer = new PushTextPersonalizer();
        $wa = $this->db->queryOne("SELECT bubble_coach_name, name FROM webapps WHERE id = ?", [$wid]);
        $coach = $wa->bubble_coach_name ?: $wa->name ?: 'Dein Coach';
        $daysInactive = (int)($user->days_inactive ?? 7);
        return $this->personalizer->personalize($wid, $userId, 'reactivation', $name, $coach, ['days_inactive' => $daysInactive]);
    }

    private function getReferralSvc(): ReferralAutomationService
    {
        if (!$this->referralSvc) $this->referralSvc = new ReferralAutomationService();
        return $this->referralSvc;
    }

    private function personalize(string $tpl, object $u): string
    {
        return str_replace(
            ['{name}', '{first_name}', '{course_title}', '{video_title}', '{progress}', '{score}', '{balance}', '{quiz_title}', '{streak}', '{activity}'],
            [$u->first_name ?: $u->name ?: 'du', $u->first_name ?: $u->name ?: 'du', $u->course_title ?? '', $u->video_title ?? '', $u->progress ?? '', $u->score ?? '', $u->balance ?? '', $u->quiz_title ?? '', $u->streak ?? '', $u->activity ?? ''],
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
            ['inactive_3d','inactivity','Inaktiv 3 Tage','Sanfte Chat-Erinnerung','inactive_days','{"days":3}','chat','Hey {name}, alles klar? Du warst ein paar Tage nicht da. Schreib mir einfach!',72],
            ['inactive_7d','inactivity','Inaktiv 7 Tage','Push nach einer Woche','inactive_days','{"days":7}','push','{name}, dein Coach vermisst dich! Komm zurueck — dein naechster Schritt wartet!',168],
            ['inactive_14d','inactivity','Inaktiv 14 Tage','E-Mail nach zwei Wochen','inactive_days','{"days":14}','email','Wir vermissen dich — dein persoenlicher Plan wartet',336],
            ['course_paused_3d','course','Kurs pausiert','Kurs pausiert seit 3 Tagen','course_paused','{"days":3}','push','Du warst bei "{course_title}" dran — nur noch ein kleines Stueck!',72],
            ['quiz_failed','course','Quiz nicht bestanden','Ermutigende Chat-Nachricht','quiz_failed','{}','chat','Kein Problem, {name}! Das Quiz war knifflig. Soll ich dir das Thema nochmal erklaeren?',24],
            ['course_done','course','Kurs abgeschlossen','Glueckwunsch-Push','course_completed','{}','push','Glueckwunsch {name}! "{course_title}" abgeschlossen! Was moechtest du als naechstes lernen?',24],
            ['video_abandoned','course','Video abgebrochen','Kursvideo angefangen, nicht beendet','video_abandoned','{"min_seconds":60,"gap_hours":4}','push','{name}, du warst bei "{course_title}" mittendrin — mach genau da weiter, wo du aufgehoert hast!',72],
            ['content_interest','course','Interesse ohne Kauf','Mehrfach angesehen, nicht freigeschaltet','content_interest','{"min_views":3,"days":14}','push','{name}, "{course_title}" scheint dich zu interessieren — schau es dir in Ruhe an.',336],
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
