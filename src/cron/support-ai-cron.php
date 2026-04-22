<?php
/**
 * glulando.de — Support KI Auto-Reply Cron v1.0
 * Läuft minutely via run.php
 * Prüft support_tickets.ai_response_due_at <= NOW() und generiert KI-Antwort
 * Auto-Migration: legt ai_response_due_at Spalte beim ersten Lauf an
 */

use Glulando\Core\Database;
use Glulando\Services\SupportService;

function runSupportAiQueue(): void
{
    $db = Database::getInstance();

    // Auto-Migration
    try {
        $col = $db->queryOne(
            "SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'support_tickets'
               AND COLUMN_NAME = 'ai_response_due_at'"
        );
        if (!$col) {
            $db->execute(
                "ALTER TABLE support_tickets
                 ADD COLUMN ai_response_due_at DATETIME NULL DEFAULT NULL AFTER last_message_at,
                 ADD INDEX idx_ai_due (ai_response_due_at)"
            );
            echo "  SupportAI: Spalte ai_response_due_at angelegt\n";
        }
    } catch (\Throwable $e) {
        echo "  SupportAI Migration Error: " . $e->getMessage() . "\n";
        return;
    }

    // Fällige Tickets holen
    $pending = $db->query(
        "SELECT id, webapp_id, user_id, subject
         FROM support_tickets
         WHERE assigned_to = 'ai'
           AND status NOT IN ('closed','resolved')
           AND ai_response_due_at IS NOT NULL
           AND ai_response_due_at <= NOW()
         ORDER BY ai_response_due_at ASC
         LIMIT 20"
    );

    if (empty($pending)) return;

    $svc = new SupportService();
    $sent = 0;
    $escalated = 0;

    foreach ($pending as $ticket) {
        try {
            // Letzte User-Nachricht ermitteln
            $lastMsg = $db->queryOne(
                "SELECT message FROM support_messages
                 WHERE ticket_id = ? AND sender_type = 'user'
                 ORDER BY created_at DESC LIMIT 1",
                [$ticket->id]
            );

            if (!$lastMsg || empty(trim($lastMsg->message))) {
                $db->execute(
                    "UPDATE support_tickets SET ai_response_due_at = NULL WHERE id = ?",
                    [$ticket->id]
                );
                continue;
            }

            // Schutz: wenn Admin (human_agent) zwischenzeitlich geantwortet hat, KI nicht mehr senden
            $humanReply = $db->queryOne(
                "SELECT id FROM support_messages
                 WHERE ticket_id = ? AND sender_type = 'human_agent'
                   AND created_at > (SELECT MAX(created_at) FROM support_messages WHERE ticket_id = ? AND sender_type = 'user')
                 LIMIT 1",
                [$ticket->id, $ticket->id]
            );
            if ($humanReply) {
                $db->execute(
                    "UPDATE support_tickets SET ai_response_due_at = NULL, assigned_to = 'human' WHERE id = ?",
                    [$ticket->id]
                );
                continue;
            }

            // KI-Antwort generieren
            $aiResult = $svc->generateAiResponse(
                (int) $ticket->webapp_id,
                (int) $ticket->id,
                $lastMsg->message
            );

            // Antwort speichern
            $db->execute(
                "INSERT INTO support_messages (ticket_id, sender_type, message, media_type, ai_agent_id)
                 VALUES (?, 'ai', ?, 'text', 'support')",
                [$ticket->id, $aiResult['response']]
            );

            // Ticket aktualisieren
            $db->execute(
                "UPDATE support_tickets SET
                    ai_response_due_at = NULL,
                    ai_confidence = ?,
                    message_count = message_count + 1,
                    last_message_at = NOW(),
                    is_read_by_user = FALSE
                 WHERE id = ?",
                [$aiResult['confidence'], $ticket->id]
            );

            // Eskalation (Push + Email an Admin)
            if (!empty($aiResult['should_escalate'])) {
                $svc->escalateTicket(
                    (int) $ticket->id,
                    'Automatische Eskalation: KI unsicher oder Member unzufrieden'
                );
                $escalated++;
            }

            $sent++;
        } catch (\Throwable $e) {
            error_log("SupportAI Cron #{$ticket->id}: " . $e->getMessage());
            $db->execute(
                "UPDATE support_tickets SET ai_response_due_at = NULL WHERE id = ?",
                [$ticket->id]
            );
        }
    }

    echo "  SupportAI: {$sent} Antworten, {$escalated} eskaliert\n";
}
