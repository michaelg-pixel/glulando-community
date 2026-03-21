<?php
/**
 * glulando.de — Cron: Smart Push + Retention v1.0
 * Laeuft minuetlich. Verarbeitet:
 *   1. Push-Queue (faellige Nachrichten senden)
 *   2. Streak-Warnungen (18:00 fuer gefaehrdete Streaks)
 *   3. Inaktivitaets-Nudges (3/7/14 Tage)
 *   4. Aufgeschobene Task-Erinnerungen
 *   5. Context-Cleanup (abgelaufene Sessions)
 */

require_once __DIR__ . '/../public/index.php';

use Glulando\Core\Database;
use Glulando\Services\SmartPushService;
use Glulando\Services\SessionContextService;

$lockFile = '/tmp/glulando_smart_push.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 120) {
    exit(0); // Bereits laufend
}
file_put_contents($lockFile, getmypid());
register_shutdown_function(fn() => @unlink($lockFile));

$db = Database::getInstance();
$push = new SmartPushService();
$hour = (int)date('G');
$minute = (int)date('i');

// 1. Push-Queue verarbeiten (jede Minute)
$stats = SmartPushService::processPushQueue();
if ($stats['sent'] > 0) {
    error_log("SmartPush Cron: {$stats['sent']} sent, {$stats['failed']} failed");
}

// 2. Streak-Warnungen (einmal um 17:50 — Push fuer 18:00 schedulen)
if ($hour === 17 && $minute >= 50 && $minute < 55) {
    $webapps = $db->query("SELECT id, bubble_coach_name, name FROM webapps WHERE status = 'active'");

    foreach ($webapps as $wa) {
        $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';
        // Members mit aktivem Streak die HEUTE noch nicht eingeloggt sind
        $members = $db->query(
            "SELECT u.id, g.current_streak FROM users u
             JOIN gamification_balances g ON g.user_id = u.id AND g.webapp_id = ?
             WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
             AND u.role = 'member'
             AND g.current_streak >= 2
             AND u.id NOT IN (
                 SELECT DISTINCT user_id FROM user_activity_log
                 WHERE webapp_id = ? AND DATE(created_at) = CURDATE()
             )
             LIMIT 50",
            [$wa->id, $wa->id, $wa->id]
        );

        foreach ($members as $m) {
            $push->scheduleStreakWarning($wa->id, $m->id, $coachName, $m->current_streak);
        }
    }
}

// 3. Inaktivitaets-Nudges (einmal um 10:00)
if ($hour === 10 && $minute >= 0 && $minute < 5) {
    $webapps = $db->query("SELECT id, bubble_coach_name, name FROM webapps WHERE status = 'active'");

    foreach ($webapps as $wa) {
        $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';

        // Inaktive Members (3/7/14 Tage)
        foreach ([3, 7, 14] as $days) {
            $inactive = $db->query(
                "SELECT u.id FROM users u
                 WHERE u.tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?)
                 AND u.role = 'member'
                 AND u.last_login_at IS NOT NULL
                 AND u.last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY)
                 AND u.last_login_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                 LIMIT 30",
                [$wa->id, $days, $days + 1]
            );

            foreach ($inactive as $m) {
                $push->scheduleInactivityNudge($wa->id, $m->id, $coachName, $days);
            }
        }
    }
}

// 4. Aufgeschobene Tasks erinnern (alle 30 Min)
if ($minute % 30 === 0) {
    $due = $db->query(
        "SELECT ac.user_id, ac.webapp_id, ac.context_value, w.bubble_coach_name, w.name as wname
         FROM agent_context ac
         JOIN webapps w ON w.id = ac.webapp_id
         WHERE ac.context_key = 'deferred_task'
         AND ac.expires_at IS NOT NULL
         AND ac.expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 35 MINUTE)"
    );

    foreach ($due as $d) {
        $val = json_decode($d->context_value, true);
        $coachName = $d->bubble_coach_name ?: $d->wname ?: 'Coach';
        if (!empty($val['task'])) {
            $push->scheduleDeferredReminder($d->webapp_id, $d->user_id, $coachName, $val['task']);
        }
    }
}

// 5. Cleanup: abgelaufene Contexts
if ($minute === 0) {
    SessionContextService::cleanup();
}
