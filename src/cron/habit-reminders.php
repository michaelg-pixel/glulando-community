<?php
/**
 * glulando.de — Habit Reminders Cron v1.0
 * Laeuft minuetlich. Sendet Push-Reminders fuer faellige Habits.
 * Prueft auch verpasste Check-ins von gestern fuer proaktive Bubble-Nachrichten.
 *
 * Cron: * * * * * (jede Minute)
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/config/bootstrap.php';

use Glulando\Services\HabitTrackerService;
use Glulando\Services\PushService;
use Glulando\Services\ProactiveAgentService;
use Glulando\Core\Database;

$lockFile = '/tmp/habit-reminders.lock';
if (file_exists($lockFile) && (time() - filemtime($lockFile)) < 120) {
    exit(0); // Bereits aktiv
}
file_put_contents($lockFile, getmypid());

try {
    $habits = new HabitTrackerService();
    $push = new PushService();
    $sent = 0;

    // 1. Reminders zur aktuellen Minute
    $due = $habits->getDueReminders();
    foreach ($due as $h) {
        $streak = (int) $h->streak_current;
        $msg = $streak > 0
            ? "Zeit fuer \"{$h->title}\"! Dein Streak: {$streak} Tage"
            : "Zeit fuer \"{$h->title}\"! Los geht's!";

        try {
            $push->send($h->user_id, $h->webapp_id, $msg, 'Habit-Erinnerung', '/member/habits');
            $sent++;
        } catch (\Throwable $e) {
            error_log("Habit push failed for user {$h->user_id}: " . $e->getMessage());
        }
    }

    // 2. Einmal taeglich um 09:00: Verpasste Check-ins von gestern (proaktiv)
    if (date('H:i') === '09:00') {
        $db = Database::getInstance();
        $webapps = $db->query("SELECT id FROM webapps WHERE status = 'active'");

        foreach ($webapps as $wa) {
            $missed = $habits->getMissedYesterday($wa->id);
            foreach ($missed as $m) {
                try {
                    // Proaktive Bubble-Nachricht in Queue
                    $db->insert(
                        "INSERT INTO agent_proactive_queue (webapp_id, user_id, trigger_type, message, priority, created_at)
                         VALUES (?, ?, 'habit_missed', ?, 2, NOW())",
                        [$wa->id, $m->user_id, "Du hast gestern \"{$m->title}\" nicht eingecheckt. Alles ok?"]
                    );
                } catch (\Throwable $e) {
                    // Ignore duplicates
                }
            }
        }
    }

    if ($sent > 0) {
        echo date('Y-m-d H:i:s') . " — {$sent} Habit-Reminders gesendet\n";
    }
} catch (\Throwable $e) {
    error_log("Habit Cron Error: " . $e->getMessage());
} finally {
    @unlink($lockFile);
}
