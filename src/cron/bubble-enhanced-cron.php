<?php
/**
 * glulando.de — Bubble Enhanced Cron Jobs v2.1
 * v2.1 (12.08.2026): FIX runWeeklyReports() — Admin-Lookup nutzte
 *      `SELECT user_id FROM webapps`, diese Spalte existiert nicht.
 *      Der Push nach erfolgreichem Report waere nie rausgegangen bzw. haette
 *      geworfen. Aufloesung jetzt ueber WeeklyReportService::resolveAdminUserId()
 *      (tenants.owner_user_id). Siehe WeeklyReportService v2.0.
 * v2.0: + Semantic Cache Cleanup, Scheduled Messages, Analytics Cleanup, Guard Log Cleanup, Token Budget Reset
 * v1.0: Habit Reminders, Vision Cleanup, Test-Mode Cleanup, Weekly Reports
 *
 * Wird von run.php eingebunden.
 */

use Glulando\Core\Database;

// ═══════════════════════════════════════════════════
// MINUTELY
// ═══════════════════════════════════════════════════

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
            } catch (\Throwable $e) {}
        }
        if ($sent > 0) echo "  Habits: {$sent} Reminders\n";
    } catch (\Throwable $e) {
        echo "  Habits Error: " . $e->getMessage() . "\n";
    }
}

/**
 * MINUTELY: Scheduled Bubble Messages versenden.
 */
function runScheduledMessages(): void
{
    try {
        $guard = new \Glulando\Services\BubbleGuardService();
        $push = new \Glulando\Services\PushService();
        $db = Database::getInstance();
        $sent = 0;

        $due = $guard->getDueReminders();
        foreach ($due as $r) {
            try {
                // Proaktive Queue fuer Bubble
                $db->insert(
                    "INSERT INTO agent_proactive_queue (webapp_id, user_id, trigger_type, message, priority, created_at)
                     VALUES (?, ?, 'scheduled_reminder', ?, 3, NOW())",
                    [$r->webapp_id, $r->user_id, $r->message]
                );

                // Push-Notification
                $push->send($r->user_id, $r->webapp_id, $r->message, 'Erinnerung', '/dashboard');
                $guard->markSent($r->id, true);
                $sent++;
            } catch (\Throwable $e) {
                $guard->markSent($r->id, false);
            }
        }
        if ($sent > 0) echo "  Scheduled Msgs: {$sent} gesendet\n";
    } catch (\Throwable $e) {
        echo "  Scheduled Msgs Error: " . $e->getMessage() . "\n";
    }
}

// ═══════════════════════════════════════════════════
// DAILY
// ═══════════════════════════════════════════════════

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
                } catch (\Throwable $e) {}
            }
        }
        echo "  Habit-Missed: {$queued} gequeuet\n";
    } catch (\Throwable $e) {
        echo "  Habit-Missed Error: " . $e->getMessage() . "\n";
    }
}

function runVisionCleanup(): void
{
    try {
        $count = \Glulando\Services\AgentVisionService::cleanup(30);
        if ($count > 0) echo "  Vision Cleanup: {$count} Bilder\n";
    } catch (\Throwable $e) {
        echo "  Vision Cleanup Error: " . $e->getMessage() . "\n";
    }
}

function runTestModeCleanup(): void
{
    try {
        $db = Database::getInstance();
        $deleted = $db->execute(
            "DELETE cm FROM coaching_messages cm
             JOIN coaching_sessions cs ON cs.id = cm.session_id
             WHERE cm.is_test_mode = 1 AND cm.created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        );
        if ($deleted > 0) echo "  Test-Mode Cleanup: {$deleted}\n";
    } catch (\Throwable $e) {
        echo "  Test-Mode Cleanup Error: " . $e->getMessage() . "\n";
    }
}

function runEscalationCleanup(): void
{
    try {
        $db = Database::getInstance();
        $deleted = $db->execute(
            "DELETE FROM agent_escalations WHERE status IN ('resolved','dismissed') AND created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)"
        );
        if ($deleted > 0) echo "  Escalation Cleanup: {$deleted}\n";
    } catch (\Throwable $e) {
        echo "  Escalation Cleanup Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY: Semantic Cache — abgelaufene Eintraege loeschen.
 */
function runSemanticCacheCleanup(): void
{
    try {
        $count = \Glulando\Services\SemanticCacheService::cleanup();
        if ($count > 0) echo "  Cache Cleanup: {$count} Eintraege\n";
    } catch (\Throwable $e) {
        echo "  Cache Cleanup Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY: Analytics > 90 Tage loeschen.
 */
function runAnalyticsCleanup(): void
{
    try {
        $count = \Glulando\Services\ConversationAnalyticsService::cleanup();
        if ($count > 0) echo "  Analytics Cleanup: {$count} Eintraege\n";
    } catch (\Throwable $e) {
        echo "  Analytics Cleanup Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY: Guard-Log > 60 Tage loeschen.
 */
function runGuardLogCleanup(): void
{
    try {
        $db = Database::getInstance();
        $deleted = $db->execute(
            "DELETE FROM bubble_guard_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 60 DAY)"
        );
        if ($deleted > 0) echo "  Guard Log Cleanup: {$deleted}\n";
    } catch (\Throwable $e) {
        echo "  Guard Log Cleanup Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY: Token-Budgets von gestern loeschen (Budget ist tagesaktuell).
 */
function runTokenBudgetCleanup(): void
{
    try {
        $db = Database::getInstance();
        $deleted = $db->execute(
            "DELETE FROM bubble_token_budgets WHERE budget_date < DATE_SUB(CURDATE(), INTERVAL 7 DAY)"
        );
        if ($deleted > 0) echo "  Token Budget Cleanup: {$deleted}\n";
    } catch (\Throwable $e) {
        echo "  Token Budget Cleanup Error: " . $e->getMessage() . "\n";
    }
}

/**
 * DAILY: Expired Scheduled Messages bereinigen.
 */
function runScheduledMessagesCleanup(): void
{
    try {
        $db = Database::getInstance();
        // Abgelaufene pending Messages (> 24h ueberfaellig) -> expired
        $expired = $db->execute(
            "UPDATE bubble_scheduled_messages SET status = 'expired'
             WHERE status = 'pending' AND scheduled_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        );
        // Alte sent/cancelled/expired > 30 Tage loeschen
        $deleted = $db->execute(
            "DELETE FROM bubble_scheduled_messages
             WHERE status IN ('sent','cancelled','expired') AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );
        if ($expired > 0 || $deleted > 0) {
            echo "  Scheduled Msgs Cleanup: {$expired} expired, {$deleted} geloescht\n";
        }
    } catch (\Throwable $e) {
        echo "  Scheduled Msgs Cleanup Error: " . $e->getMessage() . "\n";
    }
}

// ═══════════════════════════════════════════════════
// WEEKLY
// ═══════════════════════════════════════════════════

function runWeeklyReports(): void
{
    try {
        $reportService = new \Glulando\Services\WeeklyReportService();
        $push = new \Glulando\Services\PushService();
        $generated = 0;

        $webapps = \Glulando\Services\WeeklyReportService::getWebAppsForReport();
        foreach ($webapps as $wa) {
            try {
                $reportId = $reportService->generate((int)$wa->id);
                if ($reportId) {
                    $generated++;
                    // v2.1: webapps.user_id existiert nicht — Admin ueber Tenant-Owner.
                    $adminId = $reportService->resolveAdminUserId((int)$wa->id);
                    if ($adminId) {
                        try {
                            $push->send($adminId, (int)$wa->id, 'Dein Wochen-Report ist da!', 'Wochen-Report', '/admin/reports');
                        } catch (\Throwable $e) {
                            error_log("[WeeklyReports] push webapp#{$wa->id}: " . $e->getMessage());
                        }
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
