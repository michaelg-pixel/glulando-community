<?php
/**
 * gc-autopilot-runner.php v3.0 — Workshop-Video Pipeline
 * Daily: Neue Evergreen-Sessions erstellen
 * Minutely: Workshop-Videos generieren + Lifecycle (Auto-Start/End/Pitch)
 */

function runGcAutopilot(): void
{
    try {
        $count = \Glulando\Controllers\GroupCoachingAutopilotController::cronCheck();
        if ($count > 0) echo "  GC-Autopilot: {$count} neue Sessions erstellt\n";
    } catch (\Throwable $e) {
        echo "  GC-Autopilot Error: " . $e->getMessage() . "\n";
    }
    try {
        $db = \Glulando\Core\Database::getInstance();
        $expired = $db->execute("UPDATE gc_autopilot_proposals SET status='expired' WHERE status='pending' AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)");
        if ($expired) echo "  GC-Autopilot: {$expired} Vorschlaege abgelaufen\n";
    } catch (\Throwable $e) {}
}

/** Minutely: Auto-Start + Auto-End + Auto-Pitch Lifecycle */
function runGcLifecycle(): void
{
    try {
        $stats = \Glulando\Controllers\GroupCoachingAutopilotController::cronLifecycle();
        $parts = [];
        if ($stats['started']) $parts[] = "{$stats['started']} gestartet";
        if ($stats['ended']) $parts[] = "{$stats['ended']} beendet";
        if ($stats['pitched']) $parts[] = "{$stats['pitched']} gepitcht";
        if (!empty($parts)) echo "  GC-Lifecycle: " . implode(', ', $parts) . "\n";
    } catch (\Throwable $e) {
        echo "  GC-Lifecycle Error: " . $e->getMessage() . "\n";
    }

    // Workshop-Video Queue verarbeiten
    try {
        $db = \Glulando\Core\Database::getInstance();
        // Nur 1 gleichzeitig (TTS + FFmpeg sind ressourcenintensiv)
        $running = $db->queryOne("SELECT COUNT(*) as c FROM course_generation_queue WHERE task_type='workshop' AND status='processing'");
        if ($running && (int)$running->c > 0) return;

        $task = $db->queryOne("SELECT * FROM course_generation_queue WHERE task_type='workshop' AND status='pending' ORDER BY priority, id LIMIT 1");
        if (!$task) return;

        $db->execute("UPDATE course_generation_queue SET status='processing', started_at=NOW() WHERE id=?", [$task->id]);
        $payload = json_decode($task->payload ?: '{}', true);
        $roomId = (int)($payload['room_id'] ?? 0);

        if (!$roomId) {
            $db->execute("UPDATE course_generation_queue SET status='failed', error_message='Keine room_id', finished_at=NOW() WHERE id=?", [$task->id]);
            return;
        }

        set_time_limit(600);
        ignore_user_abort(true);

        $svc = new \Glulando\Services\WorkshopVideoService();
        $result = $svc->generate($roomId, (int)$task->webapp_id);

        if ($result['success']) {
            $db->execute("UPDATE course_generation_queue SET status='done', result=?, finished_at=NOW() WHERE id=?",
                [json_encode($result), $task->id]);
            echo "  Workshop-Video: Raum #{$roomId} — {$result['duration']}s, {$result['provider']}\n";

            // Credits abziehen
            $credits = match($result['provider'] ?? '') {
                'ElevenLabs' => 8, 'OpenAI TTS' => 5, default => 4
            };
            $bal = $db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id=?", [$task->webapp_id]);
            if ($bal && (int)$bal->balance >= $credits) {
                $db->execute("UPDATE webapp_credits SET balance=balance-? WHERE webapp_id=?", [$credits, $task->webapp_id]);
                $newBal = (int)$bal->balance - $credits;
                $db->insert("INSERT INTO credit_transactions (webapp_id,amount,type,feature_key,balance_after,created_at) VALUES (?,?,'debit','workshop_video',?,NOW())",
                    [$task->webapp_id, -$credits, $newBal]);
            }
        } else {
            $retry = (int)($task->retry_count ?? 0) + 1;
            if ($retry >= 3) {
                $db->execute("UPDATE course_generation_queue SET status='failed', error_message=?, finished_at=NOW() WHERE id=?",
                    [$result['error'] ?? 'Unbekannt', $task->id]);
            } else {
                $db->execute("UPDATE course_generation_queue SET status='pending', retry_count=?, error_message=?, started_at=NULL WHERE id=?",
                    [$retry, $result['error'] ?? '', $task->id]);
            }
            echo "  Workshop-Video Error: " . ($result['error'] ?? 'Unbekannt') . "\n";
        }
    } catch (\Throwable $e) {
        echo "  Workshop-Queue Error: " . $e->getMessage() . "\n";
    }
}
