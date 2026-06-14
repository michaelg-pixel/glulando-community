<?php
/**
 * glulando.de — Support Controller v2.6
 * v2.6: + adminDeleteTicket: Admin kann GESCHLOSSENE Tickets endgültig löschen
 *       (inkl. zugehöriger support_messages). Nur status='closed' erlaubt.
 * v2.5: adminTickets: Sortierung Status → Priorität → last_message_at DESC
 *       (vorher nur Prio + Datum → frische offene Tickets landeten unten)
 * v2.4: + u.role as user_role in saTickets/saShowTicket SELECTs.
 *       Frontend kann so Plattform-Anfragen (Admin → SuperAdmin) von
 *       Member-Tickets unterscheiden und mit Badge markieren.
 * v2.3: BUGFIX — K\u{FC}rze String jetzt mit Double Quotes (Single Quotes interpretieren \u{} nicht)
 * v2.2: createTicket + sendMessage: KI antwortet delayed (~20 min) via Cron
 *       statt sofort. Menschliche Admin-UX: Member denkt es ist echter Support.
 * v2.1: Alle Methoden nutzen array $params = [] (Router v2.3 Kompatibilität)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\SupportService;

class SupportController
{
    private Database $db;
    private SupportService $supportService;

    // Verzögerung der KI-Antwort in Minuten (Min/Max für natürliche Variation)
    private const AI_DELAY_MIN = 18;
    private const AI_DELAY_MAX = 24;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->supportService = new SupportService();
    }

    // ══════════════════════════════════════════════════════
    //  MEMBER-ENDPUNKTE
    // ══════════════════════════════════════════════════════

    public function createTicket(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $userId   = $GLOBALS['user_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $subject  = trim($data['subject'] ?? '');
        $message  = trim($data['message'] ?? '');
        $category = $data['category'] ?? 'general';

        if (empty($message)) { Response::error('Nachricht erforderlich.', 422); return; }

        $validCategories = ['technical', 'billing', 'content', 'account', 'general'];
        if (!in_array($category, $validCategories)) $category = 'general';
        if (empty($subject)) $subject = mb_substr($message, 0, 80) . (mb_strlen($message) > 80 ? '...' : '');

        $this->db->query(
            "INSERT INTO support_tickets (webapp_id, user_id, subject, category, status, priority, assigned_to, message_count, last_message_at, is_read_by_admin)
             VALUES (?, ?, ?, ?, 'open', 'normal', 'ai', 1, NOW(), FALSE)",
            [$webappId, $userId, $subject, $category]
        );
        $ticketId = $this->db->lastInsertId();

        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_type) VALUES (?, 'user', ?, ?, 'text')",
            [$ticketId, $userId, $message]
        );

        // KI-Antwort wird delayed via Cron (support-ai-cron.php) geschrieben — fühlt sich wie echter Admin an.
        $delay = random_int(self::AI_DELAY_MIN, self::AI_DELAY_MAX);
        $this->db->query(
            "UPDATE support_tickets SET ai_response_due_at = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?",
            [$delay, $ticketId]
        );

        Response::success([
            'ticket_id' => $ticketId,
            'message'   => "Ticket erstellt. Wir melden uns in K\u{FC}rze bei dir.",
        ], 201);
    }

    public function myTickets(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $userId   = $GLOBALS['user_id'];
        $status   = $_GET['status'] ?? null;

        $where  = ['webapp_id = ?', 'user_id = ?'];
        $p = [$webappId, $userId];

        if ($status && in_array($status, ['open', 'in_progress', 'waiting', 'resolved', 'closed'])) {
            $where[] = 'status = ?'; $p[] = $status;
        }

        $tickets = $this->db->query(
            "SELECT id, subject, category, status, priority, assigned_to, message_count, is_read_by_user, created_at, updated_at, last_message_at
             FROM support_tickets WHERE " . implode(' AND ', $where) . " ORDER BY last_message_at DESC", $p
        );
        Response::success(['tickets' => $tickets]);
    }

    public function showTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $userId = $GLOBALS['user_id'];
        $ticket = $this->db->query("SELECT * FROM support_tickets WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $messages = $this->db->query(
            "SELECT id, sender_type, message, media_url, media_type, voice_duration_seconds, created_at
             FROM support_messages WHERE ticket_id = ? AND is_internal = FALSE ORDER BY created_at ASC", [$id]
        );
        $this->db->query("UPDATE support_tickets SET is_read_by_user = TRUE WHERE id = ?", [$id]);
        Response::success(['ticket' => $ticket[0], 'messages' => $messages]);
    }

    public function sendMessage(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $userId   = $GLOBALS['user_id'];
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);
        $message  = trim($data['message'] ?? '');

        if (empty($message)) { Response::error('Nachricht erforderlich.', 422); return; }

        $ticket = $this->db->query(
            "SELECT * FROM support_tickets WHERE id = ? AND user_id = ? AND status NOT IN ('closed')", [$id, $userId]
        );
        if (empty($ticket)) { Response::error('Ticket nicht gefunden oder geschlossen.', 404); return; }

        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_type) VALUES (?, 'user', ?, ?, 'text')",
            [$id, $userId, $message]
        );

        $newCount = ($ticket[0]->message_count ?? 0) + 1;

        // Falls KI zuständig: KI-Antwort delayed schedulen statt sofort zu generieren
        if ($ticket[0]->assigned_to === 'ai') {
            $delay = random_int(self::AI_DELAY_MIN, self::AI_DELAY_MAX);
            $this->db->query(
                "UPDATE support_tickets SET
                    message_count = ?,
                    last_message_at = NOW(),
                    is_read_by_admin = FALSE,
                    ai_response_due_at = DATE_ADD(NOW(), INTERVAL ? MINUTE),
                    status = CASE WHEN status = 'resolved' THEN 'open' ELSE status END
                 WHERE id = ?",
                [$newCount, $delay, $id]
            );
        } else {
            // Ticket ist einem Menschen zugewiesen — kein Scheduling
            $this->db->query(
                "UPDATE support_tickets SET message_count = ?, last_message_at = NOW(), is_read_by_admin = FALSE,
                    status = CASE WHEN status = 'resolved' THEN 'open' ELSE status END WHERE id = ?",
                [$newCount, $id]
            );
        }

        Response::success(['user_message_saved' => true]);
    }

    public function rateTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $userId = $GLOBALS['user_id'];
        $data   = json_decode(file_get_contents('php://input'), true);
        $rating = (int) ($data['rating'] ?? 0);
        $comment = $data['comment'] ?? null;

        if ($rating < 1 || $rating > 5) { Response::error('Bewertung muss zwischen 1 und 5 sein.', 422); return; }

        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $this->db->query("UPDATE support_tickets SET satisfaction_rating = ?, satisfaction_comment = ? WHERE id = ?", [$rating, $comment, $id]);

        // Bei schlechter Bewertung (<=2) automatisch eskalieren → Push+Email an Admin
        if ($rating <= 2) {
            $this->supportService->escalateTicket((int) $id, "Member unzufrieden (Bewertung: {$rating}/5)" . ($comment ? ": {$comment}" : ''));
        }

        Response::success(['message' => 'Bewertung gespeichert. Danke!']);
    }

    public function closeTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $userId = $GLOBALS['user_id'];
        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ? AND user_id = ?", [$id, $userId]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $this->db->query("UPDATE support_tickets SET status = 'closed', closed_at = NOW() WHERE id = ?", [$id]);
        Response::success(['message' => 'Ticket geschlossen.']);
    }

    // ══════════════════════════════════════════════════════
    //  ADMIN-ENDPUNKTE
    // ══════════════════════════════════════════════════════

    public function adminTickets(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $page     = max(1, (int) ($_GET['page'] ?? 1));
        $limit    = 50;
        $offset   = ($page - 1) * $limit;

        $where  = ['st.webapp_id = ?'];
        $p = [$webappId];
        $this->applyTicketFilters($where, $p);

        $whereClause = implode(' AND ', $where);
        // v2.5: Sortierung Status → Priorität → letztes Update DESC
        $tickets = $this->db->query(
            "SELECT st.*, u.email, u.first_name, u.last_name, u.access_level as user_level
             FROM support_tickets st LEFT JOIN users u ON u.id = st.user_id
             WHERE {$whereClause}
             ORDER BY
                CASE st.status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 WHEN 'waiting' THEN 2 WHEN 'resolved' THEN 3 ELSE 4 END,
                CASE st.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END,
                st.last_message_at DESC
             LIMIT {$limit} OFFSET {$offset}", $p
        );

        $total = $this->db->query("SELECT COUNT(*) as cnt FROM support_tickets st LEFT JOIN users u ON u.id = st.user_id WHERE {$whereClause}", $p);
        $unread = $this->db->query("SELECT COUNT(*) as cnt FROM support_tickets WHERE webapp_id = ? AND is_read_by_admin = FALSE AND status != 'closed'", [$webappId]);

        Response::success([
            'tickets'    => $tickets,
            'unread'     => (int) ($unread[0]->cnt ?? 0),
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ]);
    }

    // v2.6: Geschlossenes Ticket endgültig löschen (inkl. Nachrichten)
    public function adminDeleteTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];

        $ticket = $this->db->query("SELECT id, status FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }
        if ($ticket[0]->status !== 'closed') { Response::error('Nur geschlossene Tickets können gelöscht werden.', 422); return; }

        $this->db->query("DELETE FROM support_messages WHERE ticket_id = ?", [$id]);
        $this->db->query("DELETE FROM support_tickets WHERE id = ?", [$id]);

        Response::success(['message' => 'Ticket gelöscht.']);
    }

    public function adminShowTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $ticket = $this->db->query(
            "SELECT st.*, u.email, u.first_name, u.last_name, u.access_level as user_level, u.last_login_at
             FROM support_tickets st LEFT JOIN users u ON u.id = st.user_id WHERE st.id = ? AND st.webapp_id = ?",
            [$id, $webappId]
        );
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $messages = $this->db->query("SELECT * FROM support_messages WHERE ticket_id = ? ORDER BY created_at ASC", [$id]);
        $this->db->query("UPDATE support_tickets SET is_read_by_admin = TRUE WHERE id = ?", [$id]);
        Response::success(['ticket' => $ticket[0], 'messages' => $messages]);
    }

    public function adminUpdateTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }
        $this->performTicketUpdate($id, $data);
    }

    public function adminSendMessage(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $adminId  = $GLOBALS['user_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $ticket = $this->db->query("SELECT * FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }
        $this->performSendMessage($id, $adminId, $data, $ticket[0]);
    }

    public function adminEscalate(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);
        $reason   = $data['reason'] ?? 'Manuelle Eskalation durch Admin';

        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $this->supportService->escalateTicket($id, $reason);
        Response::success(['message' => 'Ticket eskaliert.']);
    }

    public function adminVoiceUrl(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $uploadData = $this->supportService->getVoiceUploadUrl($webappId, $id);
        if (!$uploadData) { Response::error('Bunny.net nicht konfiguriert.', 400); return; }
        unset($uploadData['api_key']);
        Response::success($uploadData);
    }

    public function adminTts(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);
        $text     = trim($data['text'] ?? '');
        if (empty($text)) { Response::error('Text erforderlich.', 422); return; }

        $audioData = $this->supportService->textToSpeech($webappId, $text);
        if (!$audioData) { Response::error('TTS nicht verfügbar.', 400); return; }
        Response::success(['audio_base64' => $audioData]);
    }

    public function adminStats(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $overview = $this->db->query(
            "SELECT COUNT(*) as total, SUM(status='open') as open_count, SUM(status='in_progress') as in_progress,
                    SUM(status='waiting') as waiting, SUM(status='resolved') as resolved, SUM(status='closed') as closed_count,
                    SUM(assigned_to='human' AND status NOT IN ('resolved','closed')) as needs_human,
                    SUM(is_read_by_admin=FALSE AND status!='closed') as unread,
                    AVG(satisfaction_rating) as avg_satisfaction
             FROM support_tickets WHERE webapp_id = ?", [$webappId]
        );
        Response::success(['overview' => $overview[0] ?? null]);
    }

    public function getEscalationRules(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $rules = $this->db->query("SELECT * FROM support_escalation_rules WHERE webapp_id = ? ORDER BY rule_type", [$webappId]);

        if (empty($rules)) {
            $defaults = [
                ['keyword', '["problem","funktioniert nicht","refund","k\u00fcndigen","bug","fehler","entt\u00e4uscht","unzufrieden","schlecht"]', 'notify_admin'],
                ['max_ai_replies', '2', 'assign_human'],
                ['premium_user', '{"enabled":true}', 'assign_human'],
                ['no_satisfaction', '{"threshold":2}', 'notify_admin'],
            ];
            foreach ($defaults as [$type, $value, $action]) {
                $this->db->query("INSERT INTO support_escalation_rules (webapp_id, rule_type, rule_value, action) VALUES (?, ?, ?, ?)", [$webappId, $type, $value, $action]);
            }
            $rules = $this->db->query("SELECT * FROM support_escalation_rules WHERE webapp_id = ? ORDER BY rule_type", [$webappId]);
        }
        Response::success(['rules' => $rules]);
    }

    public function updateEscalationRules(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $rules = $data['rules'] ?? [];
        $validTypes = ['keyword', 'no_satisfaction', 'premium_user', 'max_ai_replies'];

        foreach ($rules as $rule) {
            $type = $rule['rule_type'] ?? '';
            if (!in_array($type, $validTypes)) continue;
            $value = $rule['rule_value'] ?? '';
            $action = $rule['action'] ?? 'notify_admin';
            $enabled = isset($rule['enabled']) ? (int) $rule['enabled'] : 1;

            $this->db->query(
                "INSERT INTO support_escalation_rules (webapp_id, rule_type, rule_value, action, enabled) VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE rule_value = ?, action = ?, enabled = ?",
                [$webappId, $type, $value, $action, $enabled, $value, $action, $enabled]
            );
        }
        Response::success(['message' => 'Eskalationsregeln aktualisiert.']);
    }

    public function getCannedResponses(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $responses = $this->db->query("SELECT * FROM support_canned_responses WHERE webapp_id = ? ORDER BY usage_count DESC", [$webappId]);
        Response::success(['canned_responses' => $responses]);
    }

    public function createCannedResponse(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $title = trim($data['title'] ?? '');
        $content = trim($data['content'] ?? '');
        $category = $data['category'] ?? 'general';

        if (empty($title) || empty($content)) { Response::error('Titel und Inhalt erforderlich.', 422); return; }

        $this->db->query("INSERT INTO support_canned_responses (webapp_id, title, content, category) VALUES (?, ?, ?, ?)", [$webappId, $title, $content, $category]);
        Response::success(['message' => 'Vorlage erstellt.', 'id' => $this->db->lastInsertId()], 201);
    }

    public function deleteCannedResponse(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $resp = $this->db->query("SELECT id FROM support_canned_responses WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($resp)) { Response::error('Vorlage nicht gefunden.', 404); return; }
        $this->db->query("DELETE FROM support_canned_responses WHERE id = ?", [$id]);
        Response::success(['message' => 'Vorlage gelöscht.']);
    }

    // ══════════════════════════════════════════════════════
    //  SUPERADMIN-ENDPUNKTE — Cross-Tenant
    // ══════════════════════════════════════════════════════

    public function saTickets(array $params = []): void
    {
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;

        $where  = ['1=1'];
        $p = [];

        $status   = $_GET['status'] ?? null;
        $priority = $_GET['priority'] ?? null;
        $assigned = $_GET['assigned_to'] ?? null;
        $search   = $_GET['search'] ?? null;
        $category = $_GET['category'] ?? null;

        if ($status && in_array($status, ['open', 'in_progress', 'waiting', 'resolved', 'closed'])) { $where[] = 'st.status = ?'; $p[] = $status; }
        if ($priority && in_array($priority, ['low', 'normal', 'high', 'urgent'])) { $where[] = 'st.priority = ?'; $p[] = $priority; }
        if ($assigned && in_array($assigned, ['ai', 'human'])) { $where[] = 'st.assigned_to = ?'; $p[] = $assigned; }
        if ($category && in_array($category, ['technical', 'billing', 'content', 'account', 'general'])) { $where[] = 'st.category = ?'; $p[] = $category; }
        if ($search) {
            $where[] = "(st.subject LIKE ? OR u.email LIKE ? OR u.first_name LIKE ? OR CAST(st.id AS CHAR) LIKE ? OR t.name LIKE ?)";
            $s = "%{$search}%";
            $p = array_merge($p, [$s, $s, $s, $s, $s]);
        }

        $whereClause = implode(' AND ', $where);

        $tickets = $this->db->query(
            "SELECT st.*, u.email as user_email, u.first_name as user_first_name, u.last_name as user_last_name,
                    u.role as user_role,
                    t.name as tenant_name, w.name as webapp_name
             FROM support_tickets st LEFT JOIN users u ON u.id = st.user_id
             LEFT JOIN webapps w ON w.id = st.webapp_id LEFT JOIN tenants t ON t.id = w.tenant_id
             WHERE {$whereClause}
             ORDER BY CASE st.status WHEN 'open' THEN 0 WHEN 'in_progress' THEN 1 WHEN 'waiting' THEN 2 ELSE 3 END,
                CASE st.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END,
                st.last_message_at DESC
             LIMIT {$limit} OFFSET {$offset}", $p
        );

        $total = $this->db->query(
            "SELECT COUNT(*) as cnt FROM support_tickets st LEFT JOIN users u ON u.id = st.user_id LEFT JOIN webapps w ON w.id = st.webapp_id LEFT JOIN tenants t ON t.id = w.tenant_id WHERE {$whereClause}", $p
        );
        $unread = $this->db->query("SELECT COUNT(*) as cnt FROM support_tickets WHERE is_read_by_admin = FALSE AND status NOT IN ('closed','resolved')");

        Response::success([
            'tickets'    => $tickets,
            'unread'     => (int) ($unread[0]->cnt ?? 0),
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ]);
    }

    public function saShowTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $ticket = $this->db->query(
            "SELECT st.*, u.email as user_email, u.first_name as user_first_name, u.last_name as user_last_name,
                    u.access_level as user_level, u.role as user_role, u.last_login_at,
                    t.name as tenant_name, w.name as webapp_name
             FROM support_tickets st LEFT JOIN users u ON u.id = st.user_id
             LEFT JOIN webapps w ON w.id = st.webapp_id LEFT JOIN tenants t ON t.id = w.tenant_id
             WHERE st.id = ?", [$id]
        );
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }

        $messages = $this->db->query(
            "SELECT sm.*, u.first_name as sender_name, u.email as sender_email
             FROM support_messages sm LEFT JOIN users u ON u.id = sm.sender_id
             WHERE sm.ticket_id = ? ORDER BY sm.created_at ASC", [$id]
        );
        $this->db->query("UPDATE support_tickets SET is_read_by_admin = TRUE WHERE id = ?", [$id]);
        Response::success(['ticket' => $ticket[0], 'messages' => $messages]);
    }

    public function saUpdateTicket(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $data = json_decode(file_get_contents('php://input'), true);
        $ticket = $this->db->query("SELECT id FROM support_tickets WHERE id = ?", [$id]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }
        $this->performTicketUpdate($id, $data);
    }

    public function saSendMessage(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $adminId = $GLOBALS['user_id'];
        $data    = json_decode(file_get_contents('php://input'), true);
        $ticket = $this->db->query("SELECT * FROM support_tickets WHERE id = ?", [$id]);
        if (empty($ticket)) { Response::error('Ticket nicht gefunden.', 404); return; }
        $this->performSendMessage($id, $adminId, $data, $ticket[0]);
    }

    public function saCreateTicket(array $params = []): void
    {
        $adminId = $GLOBALS['user_id'];
        $data    = json_decode(file_get_contents('php://input'), true);

        $subject  = trim($data['subject'] ?? '');
        $message  = trim($data['message'] ?? '');
        $priority = $data['priority'] ?? 'normal';
        $category = $data['category'] ?? 'general';

        if (empty($subject) || empty($message)) { Response::error('Betreff und Nachricht erforderlich.', 422); return; }

        $validPriorities = ['low', 'normal', 'high', 'urgent'];
        if (!in_array($priority, $validPriorities)) $priority = 'normal';
        $validCategories = ['technical', 'billing', 'content', 'account', 'general'];
        if (!in_array($category, $validCategories)) $category = 'general';

        $webappId = (int) ($data['webapp_id'] ?? $GLOBALS['webapp_id'] ?? 1);
        $userId   = (int) ($data['user_id'] ?? $adminId);

        $this->db->query(
            "INSERT INTO support_tickets (webapp_id, user_id, subject, category, status, priority, assigned_to, message_count, last_message_at, is_read_by_admin, is_read_by_user)
             VALUES (?, ?, ?, ?, 'open', ?, 'human', 1, NOW(), TRUE, FALSE)",
            [$webappId, $userId, $subject, $category, $priority]
        );
        $ticketId = $this->db->lastInsertId();

        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_type) VALUES (?, 'human_agent', ?, ?, 'text')",
            [$ticketId, $adminId, $message]
        );
        Response::success(['ticket_id' => $ticketId, 'message' => 'Ticket erstellt.'], 201);
    }

    public function saStats(array $params = []): void
    {
        $overview = $this->db->query(
            "SELECT COUNT(*) as total, SUM(status = 'open') as open_count, SUM(status = 'in_progress') as in_progress,
                    SUM(status = 'waiting') as waiting, SUM(status = 'resolved') as resolved, SUM(status = 'closed') as closed_count,
                    SUM(assigned_to = 'human' AND status NOT IN ('resolved','closed')) as needs_human,
                    SUM(is_read_by_admin = FALSE AND status != 'closed') as unread,
                    AVG(satisfaction_rating) as avg_satisfaction,
                    AVG(TIMESTAMPDIFF(MINUTE, created_at, COALESCE(resolved_at, NOW()))) as avg_resolution_minutes
             FROM support_tickets"
        );

        $daily = $this->db->query(
            "SELECT DATE(created_at) as date, COUNT(*) as count FROM support_tickets WHERE created_at >= DATE_SUB(NOW(), INTERVAL 14 DAY) GROUP BY DATE(created_at) ORDER BY date ASC"
        );
        $categories = $this->db->query(
            "SELECT category, COUNT(*) as count FROM support_tickets WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY category ORDER BY count DESC"
        );
        $byWebApp = $this->db->query(
            "SELECT w.name as webapp_name, COUNT(st.id) as ticket_count, SUM(st.status = 'open') as open_count
             FROM support_tickets st LEFT JOIN webapps w ON w.id = st.webapp_id
             WHERE st.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY st.webapp_id ORDER BY ticket_count DESC LIMIT 10"
        );

        Response::success(['overview' => $overview[0] ?? null, 'daily_tickets' => $daily, 'top_categories' => $categories, 'by_webapp' => $byWebApp]);
    }

    // ══════════════════════════════════════════════════════
    //  PRIVATE HELPERS
    // ══════════════════════════════════════════════════════

    private function applyTicketFilters(array &$where, array &$params): void
    {
        $status   = $_GET['status'] ?? null;
        $priority = $_GET['priority'] ?? null;
        $assigned = $_GET['assigned_to'] ?? null;
        $search   = $_GET['search'] ?? null;

        if ($status && in_array($status, ['open', 'in_progress', 'waiting', 'resolved', 'closed'])) { $where[] = 'st.status = ?'; $params[] = $status; }
        if ($priority && in_array($priority, ['low', 'normal', 'high', 'urgent'])) { $where[] = 'st.priority = ?'; $params[] = $priority; }
        if ($assigned && in_array($assigned, ['ai', 'human'])) { $where[] = 'st.assigned_to = ?'; $params[] = $assigned; }
        if ($search) {
            $where[] = "(st.subject LIKE ? OR u.email LIKE ? OR u.first_name LIKE ?)";
            $params = array_merge($params, ["%{$search}%", "%{$search}%", "%{$search}%"]);
        }
    }

    private function performTicketUpdate(int $id, array $data): void
    {
        $updates = []; $params = [];

        if (isset($data['status']) && in_array($data['status'], ['open', 'in_progress', 'waiting', 'resolved', 'closed'])) {
            $updates[] = 'status = ?'; $params[] = $data['status'];
            if ($data['status'] === 'resolved') $updates[] = 'resolved_at = NOW()';
            if ($data['status'] === 'closed') $updates[] = 'closed_at = NOW()';
        }
        if (isset($data['priority']) && in_array($data['priority'], ['low', 'normal', 'high', 'urgent'])) { $updates[] = 'priority = ?'; $params[] = $data['priority']; }
        if (isset($data['assigned_to']) && in_array($data['assigned_to'], ['ai', 'human'])) { $updates[] = 'assigned_to = ?'; $params[] = $data['assigned_to']; }
        if (empty($updates)) { Response::error('Keine Änderungen.', 422); return; }

        $updates[] = 'is_read_by_user = FALSE';
        $params[] = $id;
        $this->db->query("UPDATE support_tickets SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(['message' => 'Ticket aktualisiert.']);
    }

    private function performSendMessage(int $id, int $senderId, array $data, object $ticket): void
    {
        $message    = trim($data['message'] ?? '');
        $mediaUrl   = $data['media_url'] ?? null;
        $mediaType  = $data['media_type'] ?? 'text';
        $isInternal = (bool) ($data['is_internal'] ?? false);
        $voiceDuration = $data['voice_duration_seconds'] ?? null;

        if (empty($message) && empty($mediaUrl)) { Response::error('Nachricht oder Medien-URL erforderlich.', 422); return; }

        $validMediaTypes = ['text', 'voice', 'image'];
        if (!in_array($mediaType, $validMediaTypes)) $mediaType = 'text';

        $this->db->query(
            "INSERT INTO support_messages (ticket_id, sender_type, sender_id, message, media_url, media_type, voice_duration_seconds, is_internal)
             VALUES (?, 'human_agent', ?, ?, ?, ?, ?, ?)",
            [$id, $senderId, $message, $mediaUrl, $mediaType, $voiceDuration, (int) $isInternal]
        );

        $newCount  = ($ticket->message_count ?? 0) + 1;
        $newStatus = $ticket->status === 'open' ? 'in_progress' : $ticket->status;

        // Admin hat geantwortet → KI-Queue canceln (ai_response_due_at = NULL)
        $this->db->query(
            "UPDATE support_tickets SET assigned_to = 'human', status = ?, message_count = ?, last_message_at = NOW(),
                ai_response_due_at = NULL,
                is_read_by_user = CASE WHEN ? = FALSE THEN FALSE ELSE is_read_by_user END WHERE id = ?",
            [$newStatus, $newCount, (int) $isInternal, $id]
        );
        Response::success(['message' => 'Nachricht gesendet.']);
    }
}
