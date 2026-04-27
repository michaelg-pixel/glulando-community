<?php
/**
 * glulando.de — Support KI-Suggest Controller v1.0
 * Admin ruft diesen Endpoint auf um sofort einen KI-Antwort-Vorschlag
 * fuer ein Support-Ticket zu generieren (kein Cron-Delay).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SupportService;

class SupportAiSuggestController
{
    public function suggest(array $params = []): void
    {
        $id       = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $db       = Database::getInstance();

        // Ticket-Zugehoerigkeit pruefen
        $ticket = $db->queryOne(
            "SELECT id, user_id FROM support_tickets WHERE id = ? AND webapp_id = ?",
            [$id, $webappId]
        );
        if (!$ticket) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        // Letzte Member-Nachricht
        $lastMsg = $db->queryOne(
            "SELECT message FROM support_messages
             WHERE ticket_id = ? AND sender_type = 'user'
             ORDER BY created_at DESC LIMIT 1",
            [$id]
        );
        if (!$lastMsg || empty(trim($lastMsg->message))) {
            Response::error('Keine Member-Nachricht gefunden.', 422);
            return;
        }

        // KI-Antwort sofort generieren (kein Cron-Delay)
        $svc    = new SupportService();
        $result = $svc->generateAiResponse($webappId, $id, $lastMsg->message);

        Response::success([
            'suggestion' => $result['response'],
            'confidence' => $result['confidence'],
        ]);
    }
}
