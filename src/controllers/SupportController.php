<?php
/**
 * glulando.de — Support Controller
 * Block 15 (Phase 7C): Support-System mit KI-Tickets, Sprachnachricht, Eskalation.
 *
 * Member-Endpunkte (6):
 * - POST   /support/tickets              → Neues Ticket erstellen
 * - GET    /support/tickets              → Eigene Tickets auflisten
 * - GET    /support/tickets/{id}         → Ticket-Detail mit Nachrichten
 * - POST   /support/tickets/{id}/messages → Nachricht senden (+ KI-Antwort)
 * - POST   /support/tickets/{id}/rate    → Zufriedenheitsbewertung
 * - POST   /support/tickets/{id}/close   → Ticket schließen
 *
 * Admin-Endpunkte (12):
 * - GET    /admin/support/tickets                  → Alle Tickets (Filter)
 * - GET    /admin/support/tickets/{id}             → Ticket-Detail (Admin-Sicht)
 * - PATCH  /admin/support/tickets/{id}             → Status/Priority/Assignment
 * - POST   /admin/support/tickets/{id}/messages    → Admin-Nachricht (text/voice)
 * - POST   /admin/support/tickets/{id}/escalate    → Manuell eskalieren
 * - POST   /admin/support/tickets/{id}/voice-url   → Voice-Upload-URL
 * - POST   /admin/support/tickets/{id}/tts         → Text-zu-Sprache Fallback
 * - GET    /admin/support/stats                    → Support-Statistiken
 * - GET    /admin/support/escalation-rules         → Eskalationsregeln
 * - PATCH  /admin/support/escalation-rules         → Regeln aktualisieren
 * - GET    /admin/support/canned-responses         → Vorlagen
 * - POST   /admin/support/canned-responses         → Vorlage erstellen
 * - DELETE /admin/support/canned-responses/{id}    → Vorlage löschen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SupportService;

class SupportController
{
    private Database $db;
    private SupportService $supportService;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->supportService = new SupportService();
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  MEMBER-ENDPUNKTE (6)                                    ║
    // ╚═══════════════════════════════════════════════════════════╝

    /**
     * POST /api/v1/support/tickets
     * Neues Support-Ticket erstellen + erste KI-Antwort.
     *
     * Body: { "subject": "...", "message": "...", "category": "technical" }
     */
    public function createTicket(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $userId   = $GLOBALS['user_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $subject  = trim($data['subject'] ?? '');
        $message  = trim($data['message'] ?? '');
        $category = $data['category'] ?? 'general';

        if (empty($message)) {
            Response::error('Nachricht erforderlich.', 422);
            return;
        }

        $validCategories = ['technical', 'billing', 'content', 'account', 'general'];
        if (!in_array($category, $validCategories)) {
            $category = 'general';
        }

        if (empty($subject)) {
            $subject = mb_substr($message, 0, 80) . (mb_strlen($message) > 80 ? '...' : '');
        }

        // Ticket erstellen
        $this->db->query(
            "INSERT INTO support_tickets (webapp_id, user_id, subject, category, status, priority, assigned_to, message_count, last_message_at, is_read_by_admin)
             VALUES (?, ?, ?, ?, 'open', 'normal', 'ai', 1, NOW(), FALSE)",
            [$webappId, $userId, $subject, $category]
        );
        $ticketId = $this->db->lastInsertId();

        // User-Nachricht speichern
        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_type)
             VALUES (?, 'user', ?, ?, 'text')",
            [$ticketId, $userId, $message]
        );

        // KI-Antwort generieren
        $aiResult = $this->supportService->generateAiResponse($webappId, $ticketId, $message);

        // KI-Antwort speichern
        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, message, media_type, ai_agent_id)
             VALUES (?, 'ai', ?, 'text', 'support')",
            [$ticketId, $aiResult['response']]
        );

        // Ticket aktualisieren
        $this->db->query(
            "UPDATE support_tickets SET message_count = 2, ai_confidence = ?, last_message_at = NOW(), is_read_by_user = FALSE WHERE id = ?",
            [$aiResult['confidence'], $ticketId]
        );

        // Eskalation?
        if ($aiResult['should_escalate']) {
            $this->supportService->escalateTicket($ticketId, 'Automatische Eskalation bei Ticket-Erstellung');
        }

        Response::success([
            'ticket_id'   => $ticketId,
            'ai_response' => $aiResult['response'],
            'escalated'   => $aiResult['should_escalate'],
        ], 201);
    }

    /**
     * GET /api/v1/support/tickets
     * Eigene Tickets auflisten.
     */
    public function myTickets(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $userId   = $GLOBALS['user_id'];
        $status   = $_GET['status'] ?? null;

        $where  = ['webapp_id = ?', 'user_id = ?'];
        $params = [$webappId, $userId];

        if ($status && in_array($status, ['open', 'in_progress', 'waiting', 'resolved', 'closed'])) {
            $where[] = 'status = ?';
            $params[] = $status;
        }

        $whereClause = implode(' AND ', $where);

        $tickets = $this->db->query(
            "SELECT id, subject, category, status, priority, assigned_to, message_count,
                    is_read_by_user, created_at, updated_at, last_message_at
             FROM support_tickets WHERE {$whereClause}
             ORDER BY last_message_at DESC",
            $params
        );

        Response::success(['tickets' => $tickets]);
    }

    /**
     * GET /api/v1/support/tickets/{id}
     * Ticket-Detail mit Nachrichten.
     */
    public function showTicket(int $id): void
    {
        $userId = $GLOBALS['user_id'];

        $ticket = $this->db->query(
            "SELECT * FROM support_tickets WHERE id = ? AND user_id = ?",
            [$id, $userId]
        );

        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        $messages = $this->db->query(
            "SELECT id, sender_type, message, media_url, media_type, voice_duration_seconds, created_at
             FROM support_messages WHERE ticket_id = ? AND is_internal = FALSE
             ORDER BY created_at ASC",
            [$id]
        );

        // Als gelesen markieren
        $this->db->query("UPDATE support_tickets SET is_read_by_user = TRUE WHERE id = ?", [$id]);

        Response::success([
            'ticket'   => $ticket[0],
            'messages' => $messages,
        ]);
    }

    /**
     * POST /api/v1/support/tickets/{id}/messages
     * Nachricht senden + KI-Antwort erhalten.
     *
     * Body: { "message": "..." }
     */
    public function sendMessage(int $id): void
    {
        $userId   = $GLOBALS['user_id'];
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);
        $message  = trim($data['message'] ?? '');

        if (empty($message)) {
            Response::error('Nachricht erforderlich.', 422);
            return;
        }

        $ticket = $this->db->query(
            "SELECT * FROM support_tickets WHERE id = ? AND user_id = ? AND status NOT IN ('closed')",
            [$id, $userId]
        );

        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden oder geschlossen.', 404);
            return;
        }

        // User-Nachricht speichern
        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_type)
             VALUES (?, 'user', ?, ?, 'text')",
            [$id, $userId, $message]
        );

        $responseData = ['user_message_saved' => true];
        $newCount = ($ticket[0]->message_count ?? 0) + 1;

        // KI-Antwort nur wenn Ticket noch bei AI
        if ($ticket[0]->assigned_to === 'ai') {
            $aiResult = $this->supportService->generateAiResponse($webappId, $id, $message);

            $this->db->query(
                "INSERT INTO support_messages (ticket_id, sender_type, message, media_type, ai_agent_id)
                 VALUES (?, 'ai', ?, 'text', 'support')",
                [$id, $aiResult['response']]
            );

            $newCount++;
            $responseData['ai_response'] = $aiResult['response'];
            $responseData['escalated']   = $aiResult['should_escalate'];

            if ($aiResult['should_escalate']) {
                $this->supportService->escalateTicket($id, 'Automatische Eskalation nach KI-Antwort');
            }

            $this->db->query(
                "UPDATE support_tickets SET ai_confidence = ? WHERE id = ?",
                [$aiResult['confidence'], $id]
            );
        }

        // Ticket aktualisieren
        $this->db->query(
            "UPDATE support_tickets SET
                message_count = ?, last_message_at = NOW(),
                is_read_by_admin = FALSE, is_read_by_user = FALSE,
                status = CASE WHEN status = 'resolved' THEN 'open' ELSE status END
             WHERE id = ?",
            [$newCount, $id]
        );

        Response::success($responseData);
    }

    /**
     * POST /api/v1/support/tickets/{id}/rate
     * Zufriedenheitsbewertung (1-5 Sterne).
     *
     * Body: { "rating": 4, "comment": "Danke!" }
     */
    public function rateTicket(int $id): void
    {
        $userId = $GLOBALS['user_id'];
        $data   = json_decode(file_get_contents('php://input'), true);

        $rating  = (int) ($data['rating'] ?? 0);
        $comment = $data['comment'] ?? null;

        if ($rating < 1 || $rating > 5) {
            Response::error('Bewertung muss zwischen 1 und 5 sein.', 422);
            return;
        }

        $ticket = $this->db->query(
            "SELECT id FROM support_tickets WHERE id = ? AND user_id = ?",
            [$id, $userId]
        );

        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        $this->db->query(
            "UPDATE support_tickets SET satisfaction_rating = ?, satisfaction_comment = ? WHERE id = ?",
            [$rating, $comment, $id]
        );

        Response::success(['message' => 'Bewertung gespeichert. Danke!']);
    }

    /**
     * POST /api/v1/support/tickets/{id}/close
     * Ticket schließen.
     */
    public function closeTicket(int $id): void
    {
        $userId = $GLOBALS['user_id'];

        $ticket = $this->db->query(
            "SELECT id FROM support_tickets WHERE id = ? AND user_id = ?",
            [$id, $userId]
        );

        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        $this->db->query(
            "UPDATE support_tickets SET status = 'closed', closed_at = NOW() WHERE id = ?",
            [$id]
        );

        Response::success(['message' => 'Ticket geschlossen.']);
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  ADMIN-ENDPUNKTE (12)                                    ║
    // ╚═══════════════════════════════════════════════════════════╝

    /**
     * GET /api/v1/admin/support/tickets
     * Alle Tickets der WebApp (Filter + Pagination).
     */
    public function adminTickets(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $limit    = 50;
        $offset   = ($page - 1) * $limit;
        $status   = $_GET['status'] ?? null;
        $priority = $_GET['priority'] ?? null;
        $assigned = $_GET['assigned_to'] ?? null;
        $search   = $_GET['search'] ?? null;

        $where  = ['st.webapp_id = ?'];
        $params = [$webappId];

        if ($status && in_array($status, ['open', 'in_progress', 'waiting', 'resolved', 'closed'])) {
            $where[] = 'st.status = ?';
            $params[] = $status;
        }
        if ($priority && in_array($priority, ['low', 'normal', 'high', 'urgent'])) {
            $where[] = 'st.priority = ?';
            $params[] = $priority;
        }
        if ($assigned && in_array($assigned, ['ai', 'human'])) {
            $where[] = 'st.assigned_to = ?';
            $params[] = $assigned;
        }
        if ($search) {
            $where[] = "(st.subject LIKE ? OR u.email LIKE ? OR u.first_name LIKE ?)";
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
        }

        $whereClause = implode(' AND ', $where);

        $tickets = $this->db->query(
            "SELECT st.*, u.email, u.first_name, u.last_name, u.access_level as user_level
             FROM support_tickets st
             LEFT JOIN users u ON u.id = st.user_id
             WHERE {$whereClause}
             ORDER BY
                CASE st.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END,
                st.last_message_at DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $total = $this->db->query("SELECT COUNT(*) as cnt FROM support_tickets st LEFT JOIN users u ON u.id = st.user_id WHERE {$whereClause}", $params);

        // Ungelesene Zähler
        $unread = $this->db->query(
            "SELECT COUNT(*) as cnt FROM support_tickets WHERE webapp_id = ? AND is_read_by_admin = FALSE AND status != 'closed'",
            [$webappId]
        );

        Response::success([
            'tickets'    => $tickets,
            'unread'     => (int) ($unread[0]->cnt ?? 0),
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ]);
    }

    /**
     * GET /api/v1/admin/support/tickets/{id}
     * Admin-Detail mit allen Nachrichten (auch interne).
     */
    public function adminShowTicket(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $ticket = $this->db->query(
            "SELECT st.*, u.email, u.first_name, u.last_name, u.access_level as user_level, u.last_login_at
             FROM support_tickets st
             LEFT JOIN users u ON u.id = st.user_id
             WHERE st.id = ? AND st.webapp_id = ?",
            [$id, $webappId]
        );

        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        $messages = $this->db->query(
            "SELECT * FROM support_messages WHERE ticket_id = ? ORDER BY created_at ASC",
            [$id]
        );

        // Als gelesen markieren
        $this->db->query("UPDATE support_tickets SET is_read_by_admin = TRUE WHERE id = ?", [$id]);

        Response::success([
            'ticket'   => $ticket[0],
            'messages' => $messages,
        ]);
    }

    /**
     * PATCH /api/v1/admin/support/tickets/{id}
     * Status, Priority oder Assignment ändern.
     *
     * Body: { "status": "resolved", "priority": "high", "assigned_to": "human" }
     */
    public function adminUpdateTicket(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        $updates = [];
        $params  = [];

        if (isset($data['status']) && in_array($data['status'], ['open', 'in_progress', 'waiting', 'resolved', 'closed'])) {
            $updates[] = 'status = ?';
            $params[]  = $data['status'];
            if ($data['status'] === 'resolved') {
                $updates[] = 'resolved_at = NOW()';
            }
            if ($data['status'] === 'closed') {
                $updates[] = 'closed_at = NOW()';
            }
        }
        if (isset($data['priority']) && in_array($data['priority'], ['low', 'normal', 'high', 'urgent'])) {
            $updates[] = 'priority = ?';
            $params[]  = $data['priority'];
        }
        if (isset($data['assigned_to']) && in_array($data['assigned_to'], ['ai', 'human'])) {
            $updates[] = 'assigned_to = ?';
            $params[]  = $data['assigned_to'];
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen.', 422);
            return;
        }

        $updates[] = 'is_read_by_user = FALSE';
        $params[] = $id;

        $this->db->query("UPDATE support_tickets SET " . implode(', ', $updates) . " WHERE id = ?", $params);

        Response::success(['message' => 'Ticket aktualisiert.']);
    }

    /**
     * POST /api/v1/admin/support/tickets/{id}/messages
     * Admin-Nachricht senden (Text oder Voice).
     *
     * Body: { "message": "...", "media_url": null, "media_type": "text", "is_internal": false }
     */
    public function adminSendMessage(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $adminId  = $GLOBALS['user_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $ticket = $this->db->query("SELECT * FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        $message    = trim($data['message'] ?? '');
        $mediaUrl   = $data['media_url'] ?? null;
        $mediaType  = $data['media_type'] ?? 'text';
        $isInternal = (bool) ($data['is_internal'] ?? false);
        $voiceDuration = $data['voice_duration_seconds'] ?? null;

        if (empty($message) && empty($mediaUrl)) {
            Response::error('Nachricht oder Medien-URL erforderlich.', 422);
            return;
        }

        $validMediaTypes = ['text', 'voice', 'image'];
        if (!in_array($mediaType, $validMediaTypes)) {
            $mediaType = 'text';
        }

        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_url, media_type, voice_duration_seconds, is_internal)
             VALUES (?, 'human_agent', ?, ?, ?, ?, ?, ?)",
            [$id, $adminId, $message, $mediaUrl, $mediaType, $voiceDuration, (int) $isInternal]
        );

        // Ticket aktualisieren
        $newCount = ($ticket[0]->message_count ?? 0) + 1;
        $newStatus = $ticket[0]->status === 'open' ? 'in_progress' : $ticket[0]->status;

        $this->db->query(
            "UPDATE support_tickets SET
                assigned_to = 'human', status = ?,
                message_count = ?, last_message_at = NOW(),
                is_read_by_user = CASE WHEN ? = FALSE THEN FALSE ELSE is_read_by_user END
             WHERE id = ?",
            [$newStatus, $newCount, (int) $isInternal, $id]
        );

        Response::success(['message' => 'Nachricht gesendet.']);
    }

    /**
     * POST /api/v1/admin/support/tickets/{id}/escalate
     * Manuell eskalieren.
     *
     * Body: { "reason": "Kunde droht mit Kündigung" }
     */
    public function adminEscalate(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);
        $reason   = $data['reason'] ?? 'Manuelle Eskalation durch Admin';

        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        $this->supportService->escalateTicket($id, $reason);

        Response::success(['message' => 'Ticket eskaliert.']);
    }

    /**
     * POST /api/v1/admin/support/tickets/{id}/voice-url
     * Signierte Upload-URL für Sprachnachricht generieren.
     */
    public function adminVoiceUrl(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) {
            Response::error('Ticket nicht gefunden.', 404);
            return;
        }

        $uploadData = $this->supportService->getVoiceUploadUrl($webappId, $id);

        if (!$uploadData) {
            Response::error('Bunny.net nicht konfiguriert. Bitte API-Keys prüfen.', 400);
            return;
        }

        // api_key nicht ans Frontend senden
        unset($uploadData['api_key']);

        Response::success($uploadData);
    }

    /**
     * POST /api/v1/admin/support/tickets/{id}/tts
     * Text-zu-Sprache Fallback.
     *
     * Body: { "text": "Hallo, danke für deine Nachricht..." }
     */
    public function adminTts(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);
        $text     = trim($data['text'] ?? '');

        if (empty($text)) {
            Response::error('Text erforderlich.', 422);
            return;
        }

        $audioData = $this->supportService->textToSpeech($webappId, $text);

        if (!$audioData) {
            Response::error('TTS nicht verfügbar. OpenAI-Key oder Google-TTS-Key erforderlich.', 400);
            return;
        }

        Response::success(['audio_base64' => $audioData]);
    }

    /**
     * GET /api/v1/admin/support/stats
     * Support-Statistiken (Dashboard-Widget).
     */
    public function adminStats(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $overview = $this->db->query(
            "SELECT
                COUNT(*) as total,
                SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_count,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = 'waiting' THEN 1 ELSE 0 END) as waiting,
                SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved,
                SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed_count,
                SUM(CASE WHEN assigned_to = 'human' AND status NOT IN ('resolved','closed') THEN 1 ELSE 0 END) as needs_human,
                SUM(CASE WHEN is_read_by_admin = FALSE AND status != 'closed' THEN 1 ELSE 0 END) as unread,
                AVG(satisfaction_rating) as avg_satisfaction,
                AVG(TIMESTAMPDIFF(MINUTE, created_at, COALESCE(resolved_at, NOW()))) as avg_resolution_minutes
             FROM support_tickets WHERE webapp_id = ?",
            [$webappId]
        );

        // Tickets pro Tag (letzte 14 Tage)
        $daily = $this->db->query(
            "SELECT DATE(created_at) as date, COUNT(*) as count
             FROM support_tickets WHERE webapp_id = ?
             AND created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
             GROUP BY DATE(created_at) ORDER BY date ASC",
            [$webappId]
        );

        // Top-Kategorien
        $categories = $this->db->query(
            "SELECT category, COUNT(*) as count
             FROM support_tickets WHERE webapp_id = ?
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY category ORDER BY count DESC",
            [$webappId]
        );

        // Eskalationsrate
        $escalated = $this->db->query(
            "SELECT
                COUNT(*) as total_30d,
                SUM(CASE WHEN escalated_at IS NOT NULL THEN 1 ELSE 0 END) as escalated_30d
             FROM support_tickets WHERE webapp_id = ?
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$webappId]
        );

        Response::success([
            'overview'        => $overview[0] ?? null,
            'daily_tickets'   => $daily,
            'top_categories'  => $categories,
            'escalation_rate' => $escalated[0] ?? null,
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // ESKALATIONSREGELN
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/support/escalation-rules
     * Eskalationsregeln der WebApp.
     */
    public function getEscalationRules(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $rules = $this->db->query(
            "SELECT * FROM support_escalation_rules WHERE webapp_id = ? ORDER BY rule_type",
            [$webappId]
        );

        // Defaults einfügen wenn leer
        if (empty($rules)) {
            $defaults = [
                ['keyword', '["problem","funktioniert nicht","refund","kündigen","bug","fehler"]', 'notify_admin'],
                ['max_ai_replies', '2', 'assign_human'],
                ['premium_user', '{"enabled":true}', 'assign_human'],
                ['no_satisfaction', '{"threshold":2}', 'notify_admin'],
            ];

            foreach ($defaults as [$type, $value, $action]) {
                $this->db->query(
                    "INSERT INTO support_escalation_rules (webapp_id, rule_type, rule_value, action) VALUES (?, ?, ?, ?)",
                    [$webappId, $type, $value, $action]
                );
            }

            $rules = $this->db->query(
                "SELECT * FROM support_escalation_rules WHERE webapp_id = ? ORDER BY rule_type",
                [$webappId]
            );
        }

        Response::success(['rules' => $rules]);
    }

    /**
     * PATCH /api/v1/admin/support/escalation-rules
     * Eskalationsregeln aktualisieren.
     *
     * Body: { "rules": [{ "rule_type": "keyword", "rule_value": "[...]", "enabled": true }] }
     */
    public function updateEscalationRules(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);
        $rules    = $data['rules'] ?? [];

        $validTypes = ['keyword', 'no_satisfaction', 'premium_user', 'max_ai_replies'];

        foreach ($rules as $rule) {
            $type = $rule['rule_type'] ?? '';
            if (!in_array($type, $validTypes)) continue;

            $value   = $rule['rule_value'] ?? '';
            $action  = $rule['action'] ?? 'notify_admin';
            $enabled = isset($rule['enabled']) ? (int) $rule['enabled'] : 1;

            $this->db->query(
                "INSERT INTO support_escalation_rules (webapp_id, rule_type, rule_value, action, enabled)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE rule_value = ?, action = ?, enabled = ?",
                [$webappId, $type, $value, $action, $enabled, $value, $action, $enabled]
            );
        }

        Response::success(['message' => 'Eskalationsregeln aktualisiert.']);
    }

    // ═══════════════════════════════════════════════════════════
    // CANNED RESPONSES (Vorlagen)
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/admin/support/canned-responses
     * Vorlagen auflisten.
     */
    public function getCannedResponses(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $responses = $this->db->query(
            "SELECT * FROM support_canned_responses WHERE webapp_id = ? ORDER BY usage_count DESC",
            [$webappId]
        );

        Response::success(['canned_responses' => $responses]);
    }

    /**
     * POST /api/v1/admin/support/canned-responses
     * Vorlage erstellen.
     *
     * Body: { "title": "Willkommen", "content": "Danke für...", "category": "general" }
     */
    public function createCannedResponse(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $title    = trim($data['title'] ?? '');
        $content  = trim($data['content'] ?? '');
        $category = $data['category'] ?? 'general';

        if (empty($title) || empty($content)) {
            Response::error('Titel und Inhalt erforderlich.', 422);
            return;
        }

        $this->db->query(
            "INSERT INTO support_canned_responses (webapp_id, title, content, category) VALUES (?, ?, ?, ?)",
            [$webappId, $title, $content, $category]
        );

        Response::success(['message' => 'Vorlage erstellt.', 'id' => $this->db->lastInsertId()], 201);
    }

    /**
     * DELETE /api/v1/admin/support/canned-responses/{id}
     * Vorlage löschen.
     */
    public function deleteCannedResponse(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $resp = $this->db->query("SELECT id FROM support_canned_responses WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($resp)) {
            Response::error('Vorlage nicht gefunden.', 404);
            return;
        }

        $this->db->query("DELETE FROM support_canned_responses WHERE id = ?", [$id]);

        Response::success(['message' => 'Vorlage gelöscht.']);
    }
}
