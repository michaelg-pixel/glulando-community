<?php
/**
 * glulando.de — Compliance Controller
 * Block 16 (Phase 8): DSGVO-Compliance, Legal Pages, Cookie-Consent, Daten-Export/Löschung.
 *
 * Öffentliche Endpunkte (4):
 * - GET    /legal/{type}                  → Legal-Page anzeigen (Impressum, Datenschutz, AGB)
 * - POST   /cookie-consent                → Cookie-Einwilligung speichern
 * - GET    /email/confirm/{token}          → Double-Opt-In bestätigen
 * - GET    /launch/health                  → System-Health-Check (öffentlich)
 *
 * Member-Endpunkte (5):
 * - GET    /privacy/my-data               → Eigene Daten exportieren (DSGVO Art.20)
 * - POST   /privacy/delete-request        → Datenlöschung beantragen (DSGVO Art.17)
 * - GET    /privacy/delete-status          → Status der Löschanfrage
 * - GET    /privacy/consents              → Eigene Einwilligungen einsehen
 * - POST   /privacy/consents              → Einwilligung erteilen/widerrufen
 *
 * Admin-Endpunkte (7):
 * - GET    /admin/legal                    → Alle Legal Pages
 * - POST   /admin/legal                    → Legal Page erstellen/aktualisieren
 * - PATCH  /admin/legal/{id}/publish       → Legal Page veröffentlichen
 * - GET    /admin/compliance/consents      → Einwilligungs-Übersicht
 * - GET    /admin/compliance/opt-ins       → Double-Opt-In Status
 *
 * SuperAdmin-Endpunkte (6):
 * - GET    /superadmin/compliance/deletions        → Löschanfragen
 * - PATCH  /superadmin/compliance/deletions/{id}   → Löschanfrage bearbeiten
 * - POST   /superadmin/compliance/data-export/{uid} → Daten-Export für User
 * - GET    /superadmin/compliance/consent-stats     → Consent-Statistiken
 * - GET    /superadmin/launch/checklist             → Launch-Checklist
 * - GET    /superadmin/launch/readiness             → Launch-Readiness-Score
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ComplianceController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  ÖFFENTLICHE ENDPUNKTE (4)                               ║
    // ╚═══════════════════════════════════════════════════════════╝

    /**
     * GET /api/v1/legal/{type}
     * Impressum, Datenschutz, AGB, AVV, Widerrufsbelehrung.
     * Zuerst WebApp-spezifisch, dann Plattform-Fallback.
     */
    public function legalPage(string $type): void
    {
        $validTypes = ['impressum', 'datenschutz', 'agb', 'avv', 'widerrufsbelehrung'];
        if (!in_array($type, $validTypes)) {
            Response::error('Ungültiger Seitentyp.', 404);
            return;
        }

        $webappId = $GLOBALS['webapp_id'] ?? null;

        // WebApp-spezifisch zuerst
        $page = null;
        if ($webappId) {
            $result = $this->db->query(
                "SELECT title, content, version, updated_at FROM legal_pages
                 WHERE webapp_id = ? AND page_type = ? AND published = TRUE",
                [$webappId, $type]
            );
            if (!empty($result)) $page = $result[0];
        }

        // Plattform-Fallback
        if (!$page) {
            $result = $this->db->query(
                "SELECT title, content, version, updated_at FROM legal_pages
                 WHERE webapp_id IS NULL AND page_type = ? AND published = TRUE",
                [$type]
            );
            if (!empty($result)) $page = $result[0];
        }

        if (!$page) {
            Response::error('Seite nicht gefunden.', 404);
            return;
        }

        Response::success([
            'type'       => $type,
            'title'      => $page->title,
            'content'    => $page->content,
            'version'    => $page->version,
            'updated_at' => $page->updated_at,
        ]);
    }

    /**
     * POST /api/v1/cookie-consent
     * Cookie-Einwilligung speichern.
     *
     * Body: { "session_id": "abc123", "analytics": true, "marketing": false }
     */
    public function cookieConsent(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        $sessionId = $data['session_id'] ?? bin2hex(random_bytes(16));
        $analytics = (bool) ($data['analytics'] ?? false);
        $marketing = (bool) ($data['marketing'] ?? false);
        $userId    = $GLOBALS['user_id'] ?? null;
        $webappId  = $GLOBALS['webapp_id'] ?? null;

        $this->db->query(
            "INSERT INTO cookie_consents (user_id, webapp_id, session_id, consent_essential, consent_analytics, consent_marketing, ip_address, user_agent)
             VALUES (?, ?, ?, TRUE, ?, ?, ?, ?)",
            [
                $userId, $webappId, $sessionId,
                (int) $analytics, (int) $marketing,
                $_SERVER['REMOTE_ADDR'] ?? null,
                mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            ]
        );

        // Consent-Log
        if ($analytics) {
            $this->logConsent($userId, null, 'cookie_analytics', '1.0', 'accepted');
        }
        if ($marketing) {
            $this->logConsent($userId, null, 'cookie_marketing', '1.0', 'accepted');
        }

        Response::success([
            'session_id' => $sessionId,
            'message'    => 'Cookie-Einwilligung gespeichert.',
        ]);
    }

    /**
     * GET /api/v1/email/confirm/{token}
     * Double-Opt-In Bestätigung.
     */
    public function confirmOptIn(string $token): void
    {
        $optIn = $this->db->query(
            "SELECT * FROM email_opt_ins WHERE token = ?",
            [$token]
        );

        if (empty($optIn)) {
            Response::error('Ungültiger oder abgelaufener Link.', 404);
            return;
        }

        if ($optIn[0]->confirmed) {
            Response::success(['message' => 'Bereits bestätigt.', 'already_confirmed' => true]);
            return;
        }

        $this->db->query(
            "UPDATE email_opt_ins SET confirmed = TRUE, confirmed_at = NOW(), ip_address = ? WHERE id = ?",
            [$_SERVER['REMOTE_ADDR'] ?? null, $optIn[0]->id]
        );

        Response::success(['message' => 'Email-Adresse erfolgreich bestätigt. Danke!']);
    }

    /**
     * GET /api/v1/launch/health
     * System-Health-Check (öffentlich).
     */
    public function healthCheck(): void
    {
        $checks = [];

        // DB-Check
        try {
            $dbResult = $this->db->query("SELECT 1 as ok");
            $checks['database'] = ['status' => 'ok'];
        } catch (\Exception $e) {
            $checks['database'] = ['status' => 'error', 'message' => 'Verbindung fehlgeschlagen'];
        }

        // Tabellen-Anzahl
        $tables = $this->db->query("SELECT COUNT(*) as cnt FROM information_schema.tables WHERE table_schema = DATABASE()");
        $checks['tables'] = ['count' => (int) ($tables[0]->cnt ?? 0), 'status' => ($tables[0]->cnt ?? 0) >= 40 ? 'ok' : 'warning'];

        // Platform-Settings
        $settings = $this->db->query("SELECT COUNT(*) as cnt FROM platform_settings");
        $checks['platform_settings'] = ['status' => ($settings[0]->cnt ?? 0) > 0 ? 'ok' : 'warning'];

        // Maintenance Mode
        $maint = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'maintenance_mode'");
        $checks['maintenance_mode'] = ['active' => ($maint[0]->value ?? 'false') === 'true'];

        $allOk = !in_array('error', array_column($checks, 'status'));

        Response::success([
            'status'  => $allOk ? 'healthy' : 'degraded',
            'version' => '1.0.0',
            'time'    => date('c'),
            'checks'  => $checks,
        ]);
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  MEMBER-ENDPUNKTE (5) — DSGVO                            ║
    // ╚═══════════════════════════════════════════════════════════╝

    /**
     * GET /api/v1/privacy/my-data
     * DSGVO Art.20: Eigene Daten als JSON exportieren.
     */
    public function exportMyData(): void
    {
        $userId   = $GLOBALS['user_id'];
        $tenantId = $GLOBALS['tenant_id'];

        // Profil
        $user = $this->db->query(
            "SELECT id, email, first_name, last_name, role, access_level, avatar_url, created_at, last_login_at
             FROM users WHERE id = ?",
            [$userId]
        );

        // Intent-Profil
        $intent = $this->db->query("SELECT * FROM user_intent_profiles WHERE user_id = ?", [$userId]);

        // Posts
        $posts = $this->db->query(
            "SELECT id, content, media_url, created_at FROM posts WHERE user_id = ? ORDER BY created_at DESC",
            [$userId]
        );

        // Kommentare
        $comments = $this->db->query(
            "SELECT id, post_id, content, created_at FROM comments WHERE user_id = ? ORDER BY created_at DESC",
            [$userId]
        );

        // Chat-Nachrichten
        $chats = $this->db->query(
            "SELECT id, role, content, agent_type, created_at FROM chat_messages WHERE user_id = ? ORDER BY created_at DESC LIMIT 500",
            [$userId]
        );

        // Coach-Memory
        $memory = $this->db->query("SELECT memory_key, memory_value, created_at FROM coach_memory WHERE user_id = ?", [$userId]);

        // Kursfortschritt
        $progress = $this->db->query(
            "SELECT cp.course_id, c.title, cp.video_id, cp.completed, cp.progress_seconds
             FROM course_progress cp JOIN courses c ON c.id = cp.course_id WHERE cp.user_id = ?",
            [$userId]
        );

        // Support-Tickets
        $tickets = $this->db->query(
            "SELECT id, subject, status, created_at FROM support_tickets WHERE user_id = ?",
            [$userId]
        );

        // Credit-Transaktionen
        $credits = $this->db->query(
            "SELECT type, amount, description, created_at FROM credit_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 200",
            [$userId]
        );

        // Einwilligungen
        $consents = $this->db->query(
            "SELECT consent_type, version, action, created_at FROM consent_log WHERE user_id = ? ORDER BY created_at DESC",
            [$userId]
        );

        // Notifications
        $notifications = $this->db->query(
            "SELECT type, title, body, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100",
            [$userId]
        );

        Response::success([
            'export_date'    => date('c'),
            'dsgvo_article'  => 'Art. 20 DSGVO — Recht auf Datenübertragbarkeit',
            'user_profile'   => $user[0] ?? null,
            'intent_profile' => $intent[0] ?? null,
            'posts'          => $posts,
            'comments'       => $comments,
            'chat_messages'  => $chats,
            'coach_memory'   => $memory,
            'course_progress' => $progress,
            'support_tickets' => $tickets,
            'credit_history' => $credits,
            'consents'       => $consents,
            'notifications'  => $notifications,
        ]);
    }

    /**
     * POST /api/v1/privacy/delete-request
     * DSGVO Art.17: Datenlöschung beantragen.
     *
     * Body: { "reason": "Möchte mein Konto löschen" }
     */
    public function requestDeletion(): void
    {
        $userId   = $GLOBALS['user_id'];
        $tenantId = $GLOBALS['tenant_id'];
        $data     = json_decode(file_get_contents('php://input'), true);
        $reason   = $data['reason'] ?? null;

        // Bereits offene Anfrage?
        $existing = $this->db->query(
            "SELECT id FROM data_deletion_requests WHERE user_id = ? AND status IN ('pending','processing')",
            [$userId]
        );

        if (!empty($existing)) {
            Response::error('Es liegt bereits eine offene Löschanfrage vor.', 409);
            return;
        }

        $this->db->query(
            "INSERT INTO data_deletion_requests (user_id, tenant_id, reason) VALUES (?, ?, ?)",
            [$userId, $tenantId, $reason]
        );

        $requestId = $this->db->lastInsertId();

        // SuperAdmin benachrichtigen
        $superadmins = $this->db->query("SELECT id FROM users WHERE role = 'superadmin'");
        foreach ($superadmins as $admin) {
            $this->db->query(
                "INSERT INTO notifications (user_id, webapp_id, type, title, body, link)
                 VALUES (?, NULL, 'dsgvo_deletion', 'DSGVO-Löschanfrage', ?, ?)",
                [
                    $admin->id,
                    "User #{$userId} hat Datenlöschung beantragt.",
                    "/superadmin/compliance/deletions/{$requestId}",
                ]
            );
        }

        Response::success([
            'request_id' => $requestId,
            'message'    => 'Löschanfrage eingegangen. Wird innerhalb von 30 Tagen bearbeitet (DSGVO Art. 17).',
        ], 201);
    }

    /**
     * GET /api/v1/privacy/delete-status
     * Status der eigenen Löschanfrage.
     */
    public function deletionStatus(): void
    {
        $userId = $GLOBALS['user_id'];

        $requests = $this->db->query(
            "SELECT id, status, reason, requested_at, processed_at FROM data_deletion_requests WHERE user_id = ? ORDER BY requested_at DESC",
            [$userId]
        );

        Response::success(['requests' => $requests]);
    }

    /**
     * GET /api/v1/privacy/consents
     * Eigene Einwilligungen einsehen.
     */
    public function myConsents(): void
    {
        $userId = $GLOBALS['user_id'];

        $consents = $this->db->query(
            "SELECT consent_type, version, action, ip_address, created_at
             FROM consent_log WHERE user_id = ? ORDER BY created_at DESC",
            [$userId]
        );

        // Aktuelle Status pro Typ berechnen
        $currentStatus = [];
        $seen = [];
        foreach ($consents as $c) {
            $key = $c->consent_type;
            if (!isset($seen[$key])) {
                $currentStatus[$key] = [
                    'status'  => $c->action,
                    'version' => $c->version,
                    'date'    => $c->created_at,
                ];
                $seen[$key] = true;
            }
        }

        Response::success([
            'current'  => $currentStatus,
            'history'  => $consents,
        ]);
    }

    /**
     * POST /api/v1/privacy/consents
     * Einwilligung erteilen oder widerrufen.
     *
     * Body: { "consent_type": "marketing_email", "action": "accepted", "version": "1.0" }
     */
    public function updateConsent(): void
    {
        $userId = $GLOBALS['user_id'];
        $data   = json_decode(file_get_contents('php://input'), true);

        $type    = $data['consent_type'] ?? '';
        $action  = $data['action'] ?? '';
        $version = $data['version'] ?? '1.0';

        $validTypes   = ['tos', 'datenschutz', 'avv', 'marketing_email', 'cookie_analytics', 'cookie_marketing'];
        $validActions = ['accepted', 'revoked'];

        if (!in_array($type, $validTypes) || !in_array($action, $validActions)) {
            Response::error('Ungültiger Consent-Typ oder Aktion.', 422);
            return;
        }

        $this->logConsent($userId, $GLOBALS['tenant_id'] ?? null, $type, $version, $action);

        Response::success(['message' => "Einwilligung '{$type}' wurde {$action}."]);
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  ADMIN-ENDPUNKTE (5)                                     ║
    // ╚═══════════════════════════════════════════════════════════╝

    /**
     * GET /api/v1/admin/legal
     * Alle Legal Pages der WebApp + Plattform-Defaults.
     */
    public function adminLegalPages(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $webappPages = $this->db->query(
            "SELECT * FROM legal_pages WHERE webapp_id = ? ORDER BY page_type",
            [$webappId]
        );

        $platformPages = $this->db->query(
            "SELECT * FROM legal_pages WHERE webapp_id IS NULL ORDER BY page_type"
        );

        Response::success([
            'webapp_pages'   => $webappPages,
            'platform_pages' => $platformPages,
        ]);
    }

    /**
     * POST /api/v1/admin/legal
     * Legal Page erstellen oder aktualisieren.
     *
     * Body: { "page_type": "impressum", "title": "Impressum", "content": "...", "version": "1.0" }
     */
    public function adminSaveLegalPage(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $type    = $data['page_type'] ?? '';
        $title   = $data['title'] ?? '';
        $content = $data['content'] ?? '';
        $version = $data['version'] ?? '1.0';

        $validTypes = ['impressum', 'datenschutz', 'agb', 'avv', 'widerrufsbelehrung'];
        if (!in_array($type, $validTypes) || empty($title) || empty($content)) {
            Response::error('Typ, Titel und Inhalt erforderlich.', 422);
            return;
        }

        $this->db->query(
            "INSERT INTO legal_pages (webapp_id, page_type, title, content, version)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE title = ?, content = ?, version = ?",
            [$webappId, $type, $title, $content, $version, $title, $content, $version]
        );

        Response::success(['message' => "Seite '{$type}' gespeichert."]);
    }

    /**
     * PATCH /api/v1/admin/legal/{id}/publish
     * Legal Page veröffentlichen.
     */
    public function adminPublishLegalPage(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $page = $this->db->query("SELECT id FROM legal_pages WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($page)) {
            Response::error('Seite nicht gefunden.', 404);
            return;
        }

        $this->db->query(
            "UPDATE legal_pages SET published = TRUE, published_at = NOW() WHERE id = ?",
            [$id]
        );

        Response::success(['message' => 'Seite veröffentlicht.']);
    }

    /**
     * GET /api/v1/admin/compliance/consents
     * Einwilligungsübersicht aller Members.
     */
    public function adminConsentOverview(): void
    {
        $tenantId = $GLOBALS['tenant_id'];

        // Wer hat was akzeptiert?
        $summary = $this->db->query(
            "SELECT cl.consent_type, cl.action, COUNT(DISTINCT cl.user_id) as user_count
             FROM consent_log cl
             JOIN users u ON u.id = cl.user_id AND u.tenant_id = ?
             WHERE cl.id IN (
                 SELECT MAX(id) FROM consent_log GROUP BY user_id, consent_type
             )
             GROUP BY cl.consent_type, cl.action
             ORDER BY cl.consent_type",
            [$tenantId]
        );

        Response::success(['consent_summary' => $summary]);
    }

    /**
     * GET /api/v1/admin/compliance/opt-ins
     * Double-Opt-In Status der WebApp.
     */
    public function adminOptInStatus(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $optIns = $this->db->query(
            "SELECT email, opt_in_type, confirmed, confirmed_at, created_at
             FROM email_opt_ins WHERE webapp_id = ?
             ORDER BY created_at DESC LIMIT 100",
            [$webappId]
        );

        $stats = $this->db->query(
            "SELECT
                COUNT(*) as total,
                SUM(CASE WHEN confirmed = TRUE THEN 1 ELSE 0 END) as confirmed,
                SUM(CASE WHEN confirmed = FALSE THEN 1 ELSE 0 END) as pending
             FROM email_opt_ins WHERE webapp_id = ?",
            [$webappId]
        );

        Response::success([
            'opt_ins' => $optIns,
            'stats'   => $stats[0] ?? null,
        ]);
    }

    // ╔═══════════════════════════════════════════════════════════╗
    // ║  SUPERADMIN-ENDPUNKTE (6)                                ║
    // ╚═══════════════════════════════════════════════════════════╝

    /**
     * GET /api/v1/superadmin/compliance/deletions
     * Alle Löschanfragen.
     */
    public function superadminDeletions(): void
    {
        $status = $_GET['status'] ?? null;

        $where = [];
        $params = [];
        if ($status && in_array($status, ['pending', 'processing', 'completed', 'cancelled'])) {
            $where[] = 'dr.status = ?';
            $params[] = $status;
        }

        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

        $requests = $this->db->query(
            "SELECT dr.*, u.email, u.first_name, u.last_name, t.name as tenant_name
             FROM data_deletion_requests dr
             JOIN users u ON u.id = dr.user_id
             LEFT JOIN tenants t ON t.id = dr.tenant_id
             {$whereClause}
             ORDER BY dr.requested_at DESC",
            $params
        );

        Response::success(['deletion_requests' => $requests]);
    }

    /**
     * PATCH /api/v1/superadmin/compliance/deletions/{id}
     * Löschanfrage bearbeiten (processing / completed / cancelled).
     *
     * Body: { "status": "completed", "deletion_log": {...} }
     */
    public function superadminProcessDeletion(int $id): void
    {
        $adminId = $GLOBALS['user_id'];
        $data    = json_decode(file_get_contents('php://input'), true);
        $status  = $data['status'] ?? '';
        $log     = $data['deletion_log'] ?? null;

        if (!in_array($status, ['processing', 'completed', 'cancelled'])) {
            Response::error('Ungültiger Status.', 422);
            return;
        }

        $request = $this->db->query("SELECT * FROM data_deletion_requests WHERE id = ?", [$id]);
        if (empty($request)) {
            Response::error('Anfrage nicht gefunden.', 404);
            return;
        }

        $updates = ['status = ?', 'processed_by = ?'];
        $params  = [$status, $adminId];

        if ($status === 'completed' || $status === 'cancelled') {
            $updates[] = 'processed_at = NOW()';
        }
        if ($log) {
            $updates[] = 'deletion_log = ?';
            $params[]  = json_encode($log);
        }

        $params[] = $id;
        $this->db->query(
            "UPDATE data_deletion_requests SET " . implode(', ', $updates) . " WHERE id = ?",
            $params
        );

        // Bei Completed: User-Daten tatsächlich löschen
        if ($status === 'completed') {
            $this->executeDataDeletion($request[0]->user_id, $request[0]->tenant_id);
        }

        // Audit-Log
        $this->db->query(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address)
             VALUES (?, 'dsgvo_deletion_processed', 'data_deletion_request', ?, ?, ?)",
            [$adminId, $id, json_encode(['status' => $status]), $_SERVER['REMOTE_ADDR'] ?? null]
        );

        Response::success(['message' => "Löschanfrage auf '{$status}' gesetzt."]);
    }

    /**
     * POST /api/v1/superadmin/compliance/data-export/{uid}
     * Daten-Export für beliebigen User (SuperAdmin).
     */
    public function superadminDataExport(int $uid): void
    {
        $user = $this->db->query("SELECT * FROM users WHERE id = ?", [$uid]);
        if (empty($user)) {
            Response::error('User nicht gefunden.', 404);
            return;
        }

        // Gleiche Logik wie exportMyData, aber für beliebigen User
        $posts    = $this->db->query("SELECT id, content, created_at FROM posts WHERE user_id = ?", [$uid]);
        $comments = $this->db->query("SELECT id, content, created_at FROM comments WHERE user_id = ?", [$uid]);
        $chats    = $this->db->query("SELECT id, role, content, created_at FROM chat_messages WHERE user_id = ? LIMIT 500", [$uid]);
        $memory   = $this->db->query("SELECT memory_key, memory_value FROM coach_memory WHERE user_id = ?", [$uid]);
        $credits  = $this->db->query("SELECT type, amount, description, created_at FROM credit_transactions WHERE user_id = ? LIMIT 200", [$uid]);
        $consents = $this->db->query("SELECT consent_type, version, action, created_at FROM consent_log WHERE user_id = ?", [$uid]);
        $tickets  = $this->db->query("SELECT id, subject, status, created_at FROM support_tickets WHERE user_id = ?", [$uid]);

        // Audit-Log
        $this->db->query(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, ip_address)
             VALUES (?, 'dsgvo_data_export', 'user', ?, ?)",
            [$GLOBALS['user_id'], $uid, $_SERVER['REMOTE_ADDR'] ?? null]
        );

        Response::success([
            'export_date'   => date('c'),
            'dsgvo_article' => 'Art. 15 / Art. 20 DSGVO',
            'user_profile'  => $user[0],
            'posts'         => $posts,
            'comments'      => $comments,
            'chat_messages' => $chats,
            'coach_memory'  => $memory,
            'credit_history' => $credits,
            'consents'      => $consents,
            'support_tickets' => $tickets,
        ]);
    }

    /**
     * GET /api/v1/superadmin/compliance/consent-stats
     * Plattform-weite Consent-Statistiken.
     */
    public function superadminConsentStats(): void
    {
        $stats = $this->db->query(
            "SELECT consent_type, action, COUNT(DISTINCT user_id) as users
             FROM consent_log
             WHERE id IN (SELECT MAX(id) FROM consent_log GROUP BY user_id, consent_type)
             GROUP BY consent_type, action
             ORDER BY consent_type"
        );

        $deletionStats = $this->db->query(
            "SELECT status, COUNT(*) as count FROM data_deletion_requests GROUP BY status"
        );

        $cookieStats = $this->db->query(
            "SELECT
                COUNT(*) as total,
                SUM(consent_analytics) as analytics_yes,
                SUM(consent_marketing) as marketing_yes
             FROM cookie_consents WHERE revoked_at IS NULL"
        );

        Response::success([
            'consent_stats'  => $stats,
            'deletion_stats' => $deletionStats,
            'cookie_stats'   => $cookieStats[0] ?? null,
        ]);
    }

    /**
     * GET /api/v1/superadmin/launch/checklist
     * Launch-Checklist: Alle Voraussetzungen prüfen.
     */
    public function launchChecklist(): void
    {
        $checks = [];

        // 1. Legal Pages vorhanden?
        $legalTypes = ['impressum', 'datenschutz', 'agb'];
        foreach ($legalTypes as $type) {
            $result = $this->db->query(
                "SELECT COUNT(*) as cnt FROM legal_pages WHERE webapp_id IS NULL AND page_type = ? AND published = TRUE",
                [$type]
            );
            $checks["legal_{$type}"] = [
                'label'  => ucfirst($type) . ' veröffentlicht',
                'status' => ($result[0]->cnt ?? 0) > 0,
            ];
        }

        // 2. Digistore24 konfiguriert?
        $digi = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'digistore_ipn_password'");
        $checks['digistore24'] = [
            'label'  => 'Digistore24 IPN-Passwort hinterlegt',
            'status' => !empty($digi[0]->value ?? ''),
        ];

        // 3. Stripe konfiguriert?
        $stripe = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'");
        $checks['stripe'] = [
            'label'  => 'Stripe Secret Key hinterlegt',
            'status' => !empty($stripe[0]->value ?? ''),
        ];

        // 4. Mindestens 1 WebApp existiert?
        $webapps = $this->db->query("SELECT COUNT(*) as cnt FROM webapps");
        $checks['demo_webapp'] = [
            'label'  => 'Mindestens 1 Demo-WebApp',
            'status' => ($webapps[0]->cnt ?? 0) > 0,
        ];

        // 5. Credit-Pakete angelegt?
        $packages = $this->db->query("SELECT COUNT(*) as cnt FROM credit_packages WHERE active = TRUE");
        $checks['credit_packages'] = [
            'label'  => 'Credit-Pakete aktiv',
            'status' => ($packages[0]->cnt ?? 0) >= 2,
        ];

        // 6. Email-Konfiguration?
        $mailjet = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'mailjet_api_key'");
        $checks['email'] = [
            'label'  => 'Mailjet API-Key hinterlegt',
            'status' => !empty($mailjet[0]->value ?? ''),
        ];

        // 7. APP_DEBUG off?
        $debug = getenv('APP_DEBUG') ?: 'true';
        $checks['debug_off'] = [
            'label'  => 'APP_DEBUG = false',
            'status' => $debug === 'false' || $debug === '0',
        ];

        // 8. Maintenance Mode off?
        $maint = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'maintenance_mode'");
        $checks['maintenance_off'] = [
            'label'  => 'Maintenance Mode deaktiviert',
            'status' => ($maint[0]->value ?? 'false') !== 'true',
        ];

        // 9. Mindestens 1 Admin-User?
        $admins = $this->db->query("SELECT COUNT(*) as cnt FROM users WHERE role = 'superadmin'");
        $checks['superadmin'] = [
            'label'  => 'SuperAdmin existiert',
            'status' => ($admins[0]->cnt ?? 0) > 0,
        ];

        // 10. Tabellen vollständig?
        $tables = $this->db->query("SELECT COUNT(*) as cnt FROM information_schema.tables WHERE table_schema = DATABASE()");
        $checks['database'] = [
            'label'  => "Datenbank vollständig (≥40 Tabellen)",
            'status' => ($tables[0]->cnt ?? 0) >= 40,
            'detail' => (int) ($tables[0]->cnt ?? 0) . ' Tabellen',
        ];

        Response::success(['checklist' => $checks]);
    }

    /**
     * GET /api/v1/superadmin/launch/readiness
     * Launch-Readiness-Score (0-100%).
     */
    public function launchReadiness(): void
    {
        // Checklist aufrufen und Score berechnen
        ob_start();
        $this->launchChecklist();
        $json = ob_get_clean();

        $data = json_decode($json, true);
        $checks = $data['data']['checklist'] ?? [];

        $total  = count($checks);
        $passed = count(array_filter($checks, fn($c) => $c['status'] === true));
        $score  = $total > 0 ? round(($passed / $total) * 100) : 0;

        $blockers = array_filter($checks, fn($c) => $c['status'] !== true);

        Response::success([
            'score'    => $score,
            'passed'   => $passed,
            'total'    => $total,
            'ready'    => $score >= 80,
            'blockers' => array_values($blockers),
            'message'  => $score === 100 ? '🚀 Bereit für Launch!' :
                         ($score >= 80 ? '⚠️ Fast bereit — nur noch kleinere Punkte offen.' :
                         '❌ Noch nicht bereit — kritische Punkte offen.'),
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ═══════════════════════════════════════════════════════════

    private function logConsent(?int $userId, ?int $tenantId, string $type, string $version, string $action): void
    {
        if (!$userId) return;

        $this->db->query(
            "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?)",
            [
                $userId, $tenantId, $type, $version, $action,
                $_SERVER['REMOTE_ADDR'] ?? null,
                mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            ]
        );
    }

    /**
     * Tatsächliche Datenlöschung (DSGVO Art. 17).
     * Löscht alle personenbezogenen Daten, behält anonymisierte Aggregate.
     */
    private function executeDataDeletion(int $userId, int $tenantId): void
    {
        // Chat-Nachrichten löschen
        $this->db->query("DELETE FROM chat_messages WHERE user_id = ?", [$userId]);

        // Coach-Memory löschen
        $this->db->query("DELETE FROM coach_memory WHERE user_id = ?", [$userId]);

        // Support-Messages (User-Nachrichten anonymisieren)
        $this->db->query(
            "UPDATE support_messages SET message = '[gelöscht — DSGVO]', sender_id = NULL, media_url = NULL
             WHERE sender_id = ? AND sender_type = 'user'",
            [$userId]
        );

        // Support-Tickets anonymisieren
        $this->db->query(
            "UPDATE support_tickets SET user_id = NULL, satisfaction_comment = NULL WHERE user_id = ?",
            [$userId]
        );

        // Posts anonymisieren
        $this->db->query(
            "UPDATE posts SET content = '[gelöscht — DSGVO]', user_id = NULL, media_url = NULL WHERE user_id = ?",
            [$userId]
        );

        // Kommentare anonymisieren
        $this->db->query(
            "UPDATE comments SET content = '[gelöscht — DSGVO]', user_id = NULL WHERE user_id = ?",
            [$userId]
        );

        // Likes löschen
        $this->db->query("DELETE FROM likes WHERE user_id = ?", [$userId]);

        // Notifications löschen
        $this->db->query("DELETE FROM notifications WHERE user_id = ?", [$userId]);

        // Push-Subscriptions löschen
        $this->db->query("DELETE FROM push_subscriptions WHERE user_id = ?", [$userId]);

        // Kursfortschritt löschen
        $this->db->query("DELETE FROM course_progress WHERE user_id = ?", [$userId]);

        // Intent-Profil löschen
        $this->db->query("DELETE FROM user_intent_profiles WHERE user_id = ?", [$userId]);

        // Cookie-Consents löschen
        $this->db->query("DELETE FROM cookie_consents WHERE user_id = ?", [$userId]);

        // User anonymisieren (nicht komplett löschen — Audit-Trail)
        $this->db->query(
            "UPDATE users SET
                email = CONCAT('deleted_', id, '@anonymized.local'),
                first_name = 'Gelöscht', last_name = 'DSGVO',
                password_hash = '', avatar_url = NULL,
                status = 'deleted'
             WHERE id = ?",
            [$userId]
        );
    }
}
