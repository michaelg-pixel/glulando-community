<?php
/**
 * glulando.de — Bubble Enhanced Cron Jobs v1.0
 * Wird von run.php eingebunden.
 * 
 * Minutely: Habit Reminders (Push + Proaktive Queue)
 * Daily:    Vision Cleanup, Test-Mode Cleanup, Habit Missed-Checkins
 * Weekly:   Weekly Reports fuer alle aktiven WebApps
 */

use Glulando\Core\Database;

/**
 * MINUTELY: Habit Reminder Push-Notifications + Proaktive Bubble-Nachrichten
 */
function runHabitReminders(): void
{
    try {
        $habits = new \Glulando\Services\HabitTrackerService();
        $push = new \Glulando\Services\PushService();
        $sent = 0;

        $due = $habits->getDueReminders();
        foreach ($due as $h) {
            $streak = (int) $h->streak_current;
            $msg = $streak > 0
                ? "Zeit fuer \"{$h->title}\"! Streak: {$streak} Tage"
                : "Zeit fuer \"{$h->title}\"!";

            try {
                $push->send($h->user_id, $h->webapp_id, $msg, 'Habit-Erinnerung', '/member/habits');
                $sent++;
            } catch (\Throwable $e) {
                // Push optional
            }
        }

        if ($sent > 0) echo "  Habits: {$sent} Reminders gesendet\n";
    } catch (\Throwable $e) {
        echo "  Habits Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY (09:00 Block): Verpasste Habit Check-ins -> Proaktive Queue
 */
function runHabitMissedCheckins(): void
{
    try {
        $habits = new \Glulando\Services\HabitTrackerService();
        $db = Database::getInstance();
        $queued = 0;

        $webapps = $db->query("SELECT id FROM webapps WHERE status = 'active'");
        foreach ($webapps as $wa) {
            $missed = $habits->getMissedYesterday($wa->id);
            foreach ($missed as $m) {
                try {
                    $db->insert(
                        "INSERT INTO agent_proactive_queue (webapp_id, user_id, trigger_type, message, priority, created_at)
                         VALUES (?, ?, 'habit_missed', ?, 2, NOW())",
                        [$wa->id, $m->user_id, "Du hast gestern \"{$m->title}\" nicht eingecheckt. Alles ok?"]
                    );
                    $queued++;
                } catch (\Throwable $e) {
                    // Duplikate ignorieren
                }
            }
        }

        echo "  Habit-Missed: {$queued} proaktive Nachrichten gequeuet\n";
    } catch (\Throwable $e) {
        echo "  Habit-Missed Error: " . $e->getMessage() . "\n";
    }
}

/**
 * WEEKLY (Montag): Reports fuer alle aktiven WebApps generieren + Push
 */
function runWeeklyReports(): void
{
    try {
        $reportService = new \Glulando\Services\WeeklyReportService();
        $push = new \Glulando\Services\PushService();
        $db = Database::getInstance();
        $generated = 0;

        $webapps = \Glulando\Services\WeeklyReportService::getWebAppsForReport();
        foreach ($webapps as $wa) {
            try {
                $reportId = $reportService->generate($wa->id);
                if ($reportId) {
                    $generated++;
                    $admin = $db->queryOne("SELECT user_id FROM webapps WHERE id = ?", [$wa->id]);
                    if ($admin) {
                        $push->send($admin->user_id, $wa->id, 'Dein Wochen-Report ist da!', 'Wochen-Report', '/admin/reports');
                    }
                }
            } catch (\Throwable $e) {
                echo "  Report webapp#{$wa->id}: " . $e->getMessage() . "\n";
            }
        }

        echo "  Weekly Reports: {$generated} generiert\n";
    } catch (\Throwable $e) {
        echo "  Weekly Reports Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY: Bubble-Bilder aelter als 30 Tage loeschen
 */
function runVisionCleanup(): void
{
    try {
        $count = \Glulando\Services\AgentVisionService::cleanup(30);
        if ($count > 0) echo "  Vision Cleanup: {$count} Bilder geloescht\n";
    } catch (\Throwable $e) {
        echo "  Vision Cleanup Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY: Test-Mode Nachrichten > 24h loeschen
 */
function runTestModeCleanup(): void
{
    try {
        $db = Database::getInstance();
        $deleted = $db->execute(
            "DELETE cm FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cm.is_test_mode = 1 AND cm.created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        );
        if ($deleted > 0) echo "  Test-Mode Cleanup: {$deleted} Nachrichten\n";
    } catch (\Throwable $e) {
        echo "  Test-Mode Cleanup Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY: Escalations > 90 Tage (resolved/dismissed) loeschen
 */
function runEscalationCleanup(): void
{
    try {
        $db = Database::getInstance();
        $deleted = $db->execute(
            "DELETE FROM agent_escalations WHERE status IN ('resolved','dismissed') AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)"
        );
        if ($deleted > 0) echo "  Escalation Cleanup: {$deleted} Eintraege\n";
    } catch (\Throwable $e) {
        echo "  Escalation Cleanup Error: " . $e->getMessage() . "\n";
    }
}
