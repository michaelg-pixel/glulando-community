<?php
/**
 * glulando.de — Compliance Controller v1.15
 * v1.15 01.07.2026: BUGFIX in adminSaveLegalPage():
 *   Die Save-Response enthielt keine 'id'. Das Frontend (admin-legal-wizard.js)
 *   ruft bei "Speichern & Veroeffentlichen" aber
 *     if (publish && res?.id) API.patch('/admin/legal/'+res.id+'/publish')
 *   auf -> ohne id wurde der Publish-Schritt STILL uebersprungen. Neu
 *   eingepflegte Rechtstexte blieben published=0 und waren oeffentlich
 *   unsichtbar (Kunde: "kann Texte nicht einfuegen / API kaputt"). Fix:
 *   nach dem Upsert die Row per Unique-Key (webapp_id,page_type) lesen und
 *   id + published zurueckgeben.
 * v1.14 03.06.2026: SECURITY/COMPLIANCE-FIX in legalPage():
 *   Der globale Plattform-Fallback (legal_pages.webapp_id IS NULL = Glulandos
 *   EIGENES Impressum/AGB von Michael Gluska) wurde bisher fuer JEDE Community
 *   ausgeliefert, sobald weder eigene noch geerbte Rechtstexte vorhanden waren.
 *   Folge: Auf einer Kunden-Subdomain (z.B. community1.glulando.de) ohne eigene
 *   Pages erschien Glulandos Impressum im Footer einer FREMDEN, ggf. bezahlten
 *   Community -> Haftungs-/Abmahnrisiko (Michael haftet scheinbar als Anbieter).
 *   Fix: globaler Fallback greift NUR noch fuer Plattform-Hosts (isPlatformWebapp).
 *   Kunden-Tenant ohne Pages -> sauberer 404 statt fremdem Impressum.
 * v1.13 16.05.2026: SCHEMA-FIXES in exportMyData() + requestDeletion():
 *   - chat_messages: 'agent_type' → 'agent_key' (Spalte existierte nie, Export crashte mit 500)
 *   - notifications: 'body' → 'message' (Spalte heisst 'message')
 *   Beide Bugs liefen seit Genesis unbemerkt, da exportMyData kaum genutzt
 *   und der notifications-INSERT eine try/catch-Schicht hatte. Mit Auto-Delete
 *   wird beides jetzt aktiv getriggert.
 * v1.12: + cancelMyDeletion()
 * v1.11: Auto-Delete-Integration via DsgvoAutoDeleteService
 * v1.10: legalPage() Plattform-Fallback fuer ALLE Communities
 * v1.9–v1.1: siehe Git-History.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\DsgvoAutoDeleteService;

class ComplianceController
{
    private Database $db;

    private const PLATFORM_WEBAPP_ID = 1;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function effectiveLegalWebappId(int $webappId): int
    {
        if ($webappId <= 0) return $webappId;
        $row = $this->db->queryOne(
            "SELECT t.tenant_type, t.parent_tenant_id
             FROM webapps w JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        if (!$row || ($row->tenant_type ?? null) !== 'additional' || empty($row->parent_tenant_id)) {
            return $webappId;
        }
        $parent = $this->db->queryOne(
            "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active'
             ORDER BY id ASC LIMIT 1",
            [(int)$row->parent_tenant_id]
        );
        return $parent ? (int)$parent->id : $webappId;
    }

    private function ownerFallbackWebappId(int $webappId, string $pageType): ?int
    {
        if ($webappId <= 0) return null;
        $row = $this->db->queryOne(
            "SELECT lp.webapp_id FROM legal_pages lp
             JOIN webapps w ON w.id = lp.webapp_id
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.status = 'active' AND lp.published = TRUE AND lp.page_type = ?
               AND t.owner_user_id = (
                   SELECT t2.owner_user_id FROM webapps w2
                   JOIN tenants t2 ON t2.id = w2.tenant_id
                   WHERE w2.id = ? LIMIT 1
               )
               AND lp.webapp_id <> ?
             ORDER BY lp.webapp_id ASC LIMIT 1",
            [$pageType, $webappId, $webappId]
        );
        return $row ? (int)$row->webapp_id : null;
    }

    /**
     * v1.14: Prueft ob eine webapp_id zur Glulando-PLATTFORM gehoert
     * (Owner = Plattform-Owner user_id 1). Nur fuer solche Hosts darf das
     * globale Plattform-Impressum (webapp_id IS NULL) ausgeliefert werden.
     * Kunden-Communities (owner_user_id != 1) duerfen NIEMALS Glulandos
     * Impressum erben.
     */
    private function isPlatformWebapp(int $webappId): bool
    {
        if ($webappId <= 0) return true; // kein Tenant-Kontext = Plattform-Host
        if ($webappId === self::PLATFORM_WEBAPP_ID) return true;
        $row = $this->db->queryOne(
            "SELECT t.owner_user_id FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             WHERE w.id = ? LIMIT 1",
            [$webappId]
        );
        return $row && (int)$row->owner_user_id === 1;
    }

    public function legalPage(array $params): void
    {
        $type = (string)($params['type'] ?? '');
        $validTypes = ['impressum', 'datenschutz', 'agb', 'avv', 'widerrufsbelehrung'];
        if (!in_array($type, $validTypes)) { Response::error('Ung\u{00fc}ltiger Seitentyp.', 404); return; }
        $webappId  = (int)($GLOBALS['webapp_id'] ?? 0);
        $effective = $this->effectiveLegalWebappId($webappId);

        $candidates = [];
        if ($webappId > 0) $candidates[] = $webappId;
        if ($effective > 0 && $effective !== $webappId) $candidates[] = $effective;
        $owner = $this->ownerFallbackWebappId($webappId, $type);
        if ($owner && !in_array($owner, $candidates, true)) $candidates[] = $owner;

        foreach ($candidates as $wid) {
            $lp = $this->db->queryOne(
                "SELECT title, body_html, updated_at FROM landing_pages
                 WHERE webapp_id = ? AND slug = ? AND status = 'published' AND body_html IS NOT NULL AND body_html <> ''
                 LIMIT 1",
                [$wid, 'legal-' . $type]
            );
            if ($lp && !empty($lp->body_html)) {
                Response::success([
                    'type' => $type, 'title' => $lp->title ?: ucfirst($type),
                    'content' => $lp->body_html, 'version' => 'builder',
                    'updated_at' => $lp->updated_at, 'source_webapp_id' => $wid,
                ]);
                return;
            }
            $result = $this->db->query(
                "SELECT title, content, version, updated_at FROM legal_pages
                 WHERE webapp_id = ? AND page_type = ? AND published = TRUE",
                [$wid, $type]
            );
            if (!empty($result)) {
                $page = $result[0];
                Response::success(['type' => $type, 'title' => $page->title, 'content' => $page->content, 'version' => $page->version, 'updated_at' => $page->updated_at, 'source_webapp_id' => $wid]);
                return;
            }
        }

        // v1.14: Plattform-Fallback (webapp_id IS NULL = Glulando-eigenes
        // Impressum) NUR fuer Plattform-Hosts. Auf Kunden-Tenants wuerde sonst
        // Michael Gluskas Impressum im Footer fremder (ggf. bezahlter)
        // Communities erscheinen -> Haftungs-/Compliance-Risiko.
        if ($this->isPlatformWebapp($webappId)) {
            $result = $this->db->query(
                "SELECT title, content, version, updated_at FROM legal_pages
                 WHERE webapp_id IS NULL AND page_type = ? AND published = TRUE",
                [$type]
            );
            if (!empty($result)) {
                $page = $result[0];
                Response::success(['type' => $type, 'title' => $page->title, 'content' => $page->content, 'version' => $page->version, 'updated_at' => $page->updated_at, 'source_webapp_id' => null]);
                return;
            }
        }

        Response::error('Seite nicht gefunden.', 404);
    }

    public function cookieConsent(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $sessionId = $data['session_id'] ?? bin2hex(random_bytes(16));
        $analytics = (bool)($data['analytics'] ?? false);
        $marketing = (bool)($data['marketing'] ?? false);
        $userId = $GLOBALS['user_id'] ?? null;
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $this->db->query("INSERT INTO cookie_consents (user_id, webapp_id, session_id, consent_essential, consent_analytics, consent_marketing, ip_address, user_agent) VALUES (?, ?, ?, TRUE, ?, ?, ?, ?)", [$userId, $webappId, $sessionId, (int)$analytics, (int)$marketing, $_SERVER['REMOTE_ADDR'] ?? null, mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)]);
        if ($analytics) $this->logConsent($userId, null, 'cookie_analytics', '1.0', 'accepted');
        if ($marketing) $this->logConsent($userId, null, 'cookie_marketing', '1.0', 'accepted');
        Response::success(['session_id' => $sessionId, 'message' => 'Cookie-Einwilligung gespeichert.']);
    }

    public function confirmOptIn(array $params): void
    {
        $token = (string)($params['token'] ?? '');
        $optIn = $this->db->query("SELECT * FROM email_opt_ins WHERE token = ?", [$token]);
        if (empty($optIn)) { Response::error('Ung\u{00fc}ltiger oder abgelaufener Link.', 404); return; }
        if ($optIn[0]->confirmed) { Response::success(['message' => 'Bereits best\u{00e4}tigt.', 'already_confirmed' => true]); return; }
        $this->db->query("UPDATE email_opt_ins SET confirmed = TRUE, confirmed_at = NOW(), ip_address = ? WHERE id = ?", [$_SERVER['REMOTE_ADDR'] ?? null, $optIn[0]->id]);
        Response::success(['message' => 'Email-Adresse erfolgreich best\u{00e4}tigt. Danke!']);
    }

    public function healthCheck(): void
    {
        $checks = [];
        try { $this->db->query("SELECT 1 as ok"); $checks['database'] = ['status' => 'ok']; } catch (\Exception $e) { $checks['database'] = ['status' => 'error', 'message' => 'Verbindung fehlgeschlagen']; }
        $tables = $this->db->query("SELECT COUNT(*) as cnt FROM information_schema.tables WHERE table_schema = DATABASE()");
        $checks['tables'] = ['count' => (int)($tables[0]->cnt ?? 0), 'status' => ($tables[0]->cnt ?? 0) >= 40 ? 'ok' : 'warning'];
        $settings = $this->db->query("SELECT COUNT(*) as cnt FROM platform_settings");
        $checks['platform_settings'] = ['status' => ($settings[0]->cnt ?? 0) > 0 ? 'ok' : 'warning'];
        $maint = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'maintenance_mode'");
        $checks['maintenance_mode'] = ['active' => ($maint[0]->value ?? 'false') === 'true'];
        $allOk = !in_array('error', array_column($checks, 'status'));
        Response::success(['status' => $allOk ? 'healthy' : 'degraded', 'version' => '1.0.0', 'time' => date('c'), 'checks' => $checks]);
    }

    public function exportMyData(): void
    {
        $userId = $GLOBALS['user_id']; $tenantId = $GLOBALS['tenant_id'];
        $user = $this->db->query("SELECT id, email, first_name, last_name, role, access_level, avatar_url, created_at, last_login_at FROM users WHERE id = ?", [$userId]);
        $intent = $this->db->query("SELECT * FROM user_intent_profiles WHERE user_id = ?", [$userId]);
        $posts = $this->db->query("SELECT id, content, media_url, created_at FROM posts WHERE user_id = ? ORDER BY created_at DESC", [$userId]);
        $comments = $this->db->query("SELECT id, post_id, content, created_at FROM comments WHERE user_id = ? ORDER BY created_at DESC", [$userId]);
        // v1.13: agent_type → agent_key (Spalte heisst korrekt agent_key)
        $chats = $this->db->query("SELECT id, role, content, agent_key, created_at FROM chat_messages WHERE user_id = ? ORDER BY created_at DESC LIMIT 500", [$userId]);
        $memory = $this->db->query("SELECT memory_key, memory_value, created_at FROM coach_memory WHERE user_id = ?", [$userId]);
        $progress = $this->db->query("SELECT cp.course_id, c.title, cp.video_id, cp.completed, cp.progress_seconds FROM course_progress cp JOIN courses c ON c.id = cp.course_id WHERE cp.user_id = ?", [$userId]);
        $tickets = $this->db->query("SELECT id, subject, status, created_at FROM support_tickets WHERE user_id = ?", [$userId]);
        $credits = $this->db->query("SELECT type, amount, description, created_at FROM credit_transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 200", [$userId]);
        $consents = $this->db->query("SELECT consent_type, version, action, created_at FROM consent_log WHERE user_id = ? ORDER BY created_at DESC", [$userId]);
        // v1.13: body → message (Spalte heisst korrekt message)
        $notifications = $this->db->query("SELECT type, title, message, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 100", [$userId]);
        Response::success(['export_date' => date('c'), 'dsgvo_article' => 'Art. 20 DSGVO', 'user_profile' => $user[0] ?? null, 'intent_profile' => $intent[0] ?? null, 'posts' => $posts, 'comments' => $comments, 'chat_messages' => $chats, 'coach_memory' => $memory, 'course_progress' => $progress, 'support_tickets' => $tickets, 'credit_history' => $credits, 'consents' => $consents, 'notifications' => $notifications]);
    }

    public function requestDeletion(): void
    {
        $userId = (int)$GLOBALS['user_id']; $tenantId = (int)$GLOBALS['tenant_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $reason = $data['reason'] ?? null;

        $result = DsgvoAutoDeleteService::requestDeletion($userId, $tenantId, $reason);
        if ($result === null) {
            Response::error('Es liegt bereits eine offene L\u{00f6}schanfrage vor.', 409);
            return;
        }

        // v1.13: body → message. try/catch damit DSGVO-Anfrage nicht durch
        // einen Notifications-Insert-Fehler komplett crasht.
        try {
            $superadmins = $this->db->query("SELECT id FROM users WHERE role = 'superadmin'");
            foreach ($superadmins as $admin) {
                $this->db->query(
                    "INSERT INTO notifications (user_id, webapp_id, type, title, message, link) VALUES (?, NULL, 'dsgvo_deletion', 'DSGVO-L\u{00f6}schanfrage', ?, ?)",
                    [$admin->id, "User #{$userId} hat Datenl\u{00f6}schung beantragt. Auto-Loeschung in 7 Tagen.", "/superadmin/compliance/deletions/{$result['request_id']}"]
                );
            }
        } catch (\Throwable $e) {
            error_log('[Compliance] SuperAdmin-Notification fehlgeschlagen: ' . $e->getMessage());
        }

        Response::success([
            'request_id'   => $result['request_id'],
            'scheduled_at' => $result['scheduled_at'],
            'message'      => 'L\u{00f6}schanfrage eingegangen. Die L\u{00f6}schung erfolgt automatisch am ' . date('d.m.Y', strtotime($result['scheduled_at'])) . '. Du erh\u{00e4}ltst eine Best\u{00e4}tigungs-Email mit Cancel-Link.',
        ], 201);
    }

    public function cancelMyDeletion(): void
    {
        $userId = (int)($GLOBALS['user_id'] ?? 0);
        if ($userId <= 0) { Response::error('Nicht angemeldet.', 401); return; }
        $result = DsgvoAutoDeleteService::cancelByUserId($userId);
        if (!($result['ok'] ?? false)) {
            Response::error($result['message'] ?? 'Storno fehlgeschlagen.', 404);
            return;
        }
        Response::success(['message' => $result['message']]);
    }

    public function cancelDeletionByToken(array $params): void
    {
        $token = (string)($params['token'] ?? '');
        $result = DsgvoAutoDeleteService::cancelByToken($token);

        $isOk = $result['ok'] ?? false;
        $message = htmlspecialchars($result['message'] ?? '', ENT_QUOTES, 'UTF-8');
        $color = $isOk ? '#16a34a' : '#dc2626';
        $icon = $isOk ? "\u{2713}" : "\u{26A0}";
        $title = $isOk ? 'Storniert' : 'Fehler';

        header('Content-Type: text/html; charset=utf-8');
        echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><title>DSGVO-Anfrage</title>'
           . '<meta name="viewport" content="width=device-width,initial-scale=1">'
           . '<style>body{font-family:-apple-system,BlinkMacSystemFont,sans-serif;background:#f4f4f5;margin:0;padding:32px 16px;}'
           . '.box{max-width:480px;margin:60px auto;background:#fff;border-radius:12px;padding:40px 32px;text-align:center;box-shadow:0 4px 16px rgba(0,0,0,.06);}'
           . '.icon{font-size:48px;color:' . $color . ';margin-bottom:8px;}'
           . 'h1{color:' . $color . ';margin:0 0 16px;font-size:24px;}'
           . 'p{color:#475569;line-height:1.6;font-size:15px;}'
           . 'a{display:inline-block;margin-top:24px;padding:12px 24px;background:#4f46e5;color:#fff;text-decoration:none;border-radius:8px;font-weight:600;}</style></head>'
           . '<body><div class="box"><div class="icon">' . $icon . '</div><h1>' . $title . '</h1>'
           . '<p>' . $message . '</p>'
           . '<a href="https://glulando.de">Zur\u{00fc}ck zur Startseite</a></div></body></html>';
        exit;
    }

    public function deletionStatus(): void
    {
        $userId = $GLOBALS['user_id'];
        $requests = $this->db->query(
            "SELECT id, status, reason, requested_at, processed_at, deletion_scheduled_at, cancelled_at
             FROM data_deletion_requests
             WHERE user_id = ? ORDER BY requested_at DESC",
            [$userId]
        );
        Response::success(['requests' => $requests]);
    }

    public function myConsents(): void
    {
        $userId = $GLOBALS['user_id'];
        $consents = $this->db->query("SELECT consent_type, version, action, ip_address, created_at FROM consent_log WHERE user_id = ? ORDER BY created_at DESC", [$userId]);
        $currentStatus = []; $seen = [];
        foreach ($consents as $c) { $key = $c->consent_type; if (!isset($seen[$key])) { $currentStatus[$key] = ['status' => $c->action, 'version' => $c->version, 'date' => $c->created_at]; $seen[$key] = true; } }
        Response::success(['current' => $currentStatus, 'history' => $consents]);
    }

    public function updateConsent(): void
    {
        $userId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $type = $data['consent_type'] ?? '';
        $action = $data['action'] ?? '';
        $version = $data['version'] ?? '1.0';
        $validTypes = ['tos', 'datenschutz', 'avv', 'marketing_email', 'cookie_analytics', 'cookie_marketing', 'ai_disclosure'];
        $validActions = ['accepted', 'revoked'];
        if (!in_array($type, $validTypes) || !in_array($action, $validActions)) { Response::error('Ung\u{00fc}ltiger Consent-Typ oder Aktion.', 422); return; }
        $this->logConsent($userId, $GLOBALS['tenant_id'] ?? null, $type, $version, $action);
        Response::success(['message' => "Einwilligung '{$type}' wurde {$action}."]);
    }

    public function adminLegalPages(): void
    {
        $webappId  = (int)($GLOBALS['webapp_id'] ?? 0);
        $effective = $this->effectiveLegalWebappId($webappId);

        $own = $this->db->query("SELECT *, NULL as inherited_from_webapp_id, NULL as inherited_from_name FROM legal_pages WHERE webapp_id = ? ORDER BY page_type", [$effective]);
        $ownTypes = array_column($own, 'page_type');

        $allTypes = ['impressum', 'datenschutz', 'agb', 'avv', 'widerrufsbelehrung'];
        $missingTypes = array_diff($allTypes, $ownTypes);
        $inherited = [];
        foreach ($missingTypes as $t) {
            $fbWid = $this->ownerFallbackWebappId($webappId, $t);
            if (!$fbWid) continue;
            $row = $this->db->queryOne(
                "SELECT lp.*, w.name as inherited_from_name
                 FROM legal_pages lp JOIN webapps w ON w.id = lp.webapp_id
                 WHERE lp.webapp_id = ? AND lp.page_type = ? AND lp.published = TRUE LIMIT 1",
                [$fbWid, $t]
            );
            if ($row) {
                $row->inherited_from_webapp_id = $fbWid;
                $inherited[] = $row;
            }
        }

        Response::success([
            'webapp_pages' => array_merge($own, $inherited),
            'platform_pages' => [],
            'effective_webapp_id' => $effective,
            'inherited_from_parent' => ($effective !== $webappId),
            'shared_across_communities' => true,
        ]);
    }

    public function adminSaveLegalPage(): void
    {
        $webappId  = (int)($GLOBALS['webapp_id'] ?? 0);
        $effective = $this->effectiveLegalWebappId($webappId);
        $data = json_decode(file_get_contents('php://input'), true);
        $type = $data['page_type'] ?? ''; $title = $data['title'] ?? ''; $content = $data['content'] ?? ''; $version = $data['version'] ?? '1.0';
        $validTypes = ['impressum', 'datenschutz', 'agb', 'avv', 'widerrufsbelehrung'];
        if (!in_array($type, $validTypes) || empty($title) || empty($content)) { Response::error('Typ, Titel und Inhalt erforderlich.', 422); return; }
        $this->db->query("INSERT INTO legal_pages (webapp_id, page_type, title, content, version) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = ?, content = ?, version = ?", [$effective, $type, $title, $content, $version, $title, $content, $version]);
        // v1.15: id + published zurueckgeben, damit das Frontend nach "Speichern"
        // direkt "Veroeffentlichen" (PATCH /admin/legal/{id}/publish) aufrufen kann.
        // Vorher fehlte die id -> "Speichern & Veroeffentlichen" veroeffentlichte
        // NIE (res.id war undefined), Texte blieben Entwurf und waren oeffentlich
        // unsichtbar. Unique-Key ist (webapp_id, page_type).
        $saved = $this->db->queryOne("SELECT id, published FROM legal_pages WHERE webapp_id = ? AND page_type = ? LIMIT 1", [$effective, $type]);
        Response::success([
            'id' => $saved ? (int)$saved->id : null,
            'page_type' => $type,
            'published' => $saved ? (bool)$saved->published : false,
            'message' => "Seite '{$type}' gespeichert.",
            'effective_webapp_id' => $effective,
            'shared_across_communities' => true,
        ]);
    }

    public function adminPublishLegalPage(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ung\u{00fc}ltige ID.', 422); return; }
        $webappId  = (int)($GLOBALS['webapp_id'] ?? 0);
        $effective = $this->effectiveLegalWebappId($webappId);
        $page = $this->db->query("SELECT id FROM legal_pages WHERE id = ? AND webapp_id = ?", [$id, $effective]);
        if (empty($page)) { Response::error('Seite nicht gefunden.', 404); return; }
        $this->db->query("UPDATE legal_pages SET published = TRUE, published_at = NOW() WHERE id = ?", [$id]);
        Response::success(['message' => 'Seite ver\u{00f6}ffentlicht.', 'effective_webapp_id' => $effective]);
    }

    public function adminConsentOverview(): void
    {
        $tenantId = $GLOBALS['tenant_id'];
        $summary = $this->db->query("SELECT cl.consent_type, cl.action, COUNT(DISTINCT cl.user_id) as user_count FROM consent_log cl JOIN users u ON u.id = cl.user_id AND u.tenant_id = ? WHERE cl.id IN (SELECT MAX(id) FROM consent_log GROUP BY user_id, consent_type) GROUP BY cl.consent_type, cl.action ORDER BY cl.consent_type", [$tenantId]);
        Response::success(['consent_summary' => $summary]);
    }

    public function adminOptInStatus(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $optIns = $this->db->query("SELECT email, opt_in_type, confirmed, confirmed_at, created_at FROM email_opt_ins WHERE webapp_id = ? ORDER BY created_at DESC LIMIT 100", [$webappId]);
        $stats = $this->db->query("SELECT COUNT(*) as total, SUM(CASE WHEN confirmed = TRUE THEN 1 ELSE 0 END) as confirmed, SUM(CASE WHEN confirmed = FALSE THEN 1 ELSE 0 END) as pending FROM email_opt_ins WHERE webapp_id = ?", [$webappId]);
        Response::success(['opt_ins' => $optIns, 'stats' => $stats[0] ?? null]);
    }

    public function superadminDeletions(): void
    {
        $status = $_GET['status'] ?? null; $where = []; $params = [];
        if ($status && in_array($status, ['pending','processing','completed','cancelled'])) { $where[] = 'dr.status = ?'; $params[] = $status; }
        $whereClause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';
        $requests = $this->db->query("SELECT dr.*, u.email, u.first_name, u.last_name, t.name as tenant_name FROM data_deletion_requests dr JOIN users u ON u.id = dr.user_id LEFT JOIN tenants t ON t.id = dr.tenant_id {$whereClause} ORDER BY dr.requested_at DESC", $params);
        Response::success(['deletion_requests' => $requests]);
    }

    public function superadminProcessDeletion(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ung\u{00fc}ltige ID.', 422); return; }
        $adminId = $GLOBALS['user_id']; $data = json_decode(file_get_contents('php://input'), true);
        $status = $data['status'] ?? ''; $log = $data['deletion_log'] ?? null;
        if (!in_array($status, ['processing','completed','cancelled'])) { Response::error('Ung\u{00fc}ltiger Status.', 422); return; }
        $request = $this->db->query("SELECT * FROM data_deletion_requests WHERE id = ?", [$id]);
        if (empty($request)) { Response::error('Anfrage nicht gefunden.', 404); return; }
        $updates = ['status = ?', 'processed_by = ?']; $sqlParams = [$status, $adminId];
        if ($status === 'completed' || $status === 'cancelled') $updates[] = 'processed_at = NOW()';
        if ($log) { $updates[] = 'deletion_log = ?'; $sqlParams[] = json_encode($log); }
        $sqlParams[] = $id;
        $this->db->query("UPDATE data_deletion_requests SET " . implode(', ', $updates) . " WHERE id = ?", $sqlParams);
        if ($status === 'completed') $this->executeDataDeletion($request[0]->user_id, $request[0]->tenant_id);
        $this->db->query("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address) VALUES (?, 'dsgvo_deletion_processed', 'data_deletion_request', ?, ?, ?)", [$adminId, $id, json_encode(['status' => $status]), $_SERVER['REMOTE_ADDR'] ?? null]);
        Response::success(['message' => "L\u{00f6}schanfrage auf '{$status}' gesetzt."]);
    }

    public function superadminDataExport(array $params): void
    {
        $uid = (int)($params['uid'] ?? $params['id'] ?? 0);
        if ($uid <= 0) { Response::error('Ung\u{00fc}ltige User-ID.', 422); return; }
        $user = $this->db->query("SELECT * FROM users WHERE id = ?", [$uid]);
        if (empty($user)) { Response::error('User nicht gefunden.', 404); return; }
        $posts = $this->db->query("SELECT id, content, created_at FROM posts WHERE user_id = ?", [$uid]);
        $comments = $this->db->query("SELECT id, content, created_at FROM comments WHERE user_id = ?", [$uid]);
        $chats = $this->db->query("SELECT id, role, content, created_at FROM chat_messages WHERE user_id = ? LIMIT 500", [$uid]);
        $memory = $this->db->query("SELECT memory_key, memory_value FROM coach_memory WHERE user_id = ?", [$uid]);
        $credits = $this->db->query("SELECT type, amount, description, created_at FROM credit_transactions WHERE user_id = ? LIMIT 200", [$uid]);
        $consents = $this->db->query("SELECT consent_type, version, action, created_at FROM consent_log WHERE user_id = ?", [$uid]);
        $tickets = $this->db->query("SELECT id, subject, status, created_at FROM support_tickets WHERE user_id = ?", [$uid]);
        $this->db->query("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, ip_address) VALUES (?, 'dsgvo_data_export', 'user', ?, ?)", [$GLOBALS['user_id'], $uid, $_SERVER['REMOTE_ADDR'] ?? null]);
        Response::success(['export_date' => date('c'), 'dsgvo_article' => 'Art. 15 / Art. 20 DSGVO', 'user_profile' => $user[0], 'posts' => $posts, 'comments' => $comments, 'chat_messages' => $chats, 'coach_memory' => $memory, 'credit_history' => $credits, 'consents' => $consents, 'support_tickets' => $tickets]);
    }

    public function superadminConsentStats(): void
    {
        $stats = $this->db->query("SELECT consent_type, action, COUNT(DISTINCT user_id) as users FROM consent_log WHERE id IN (SELECT MAX(id) FROM consent_log GROUP BY user_id, consent_type) GROUP BY consent_type, action ORDER BY consent_type");
        $deletionStats = $this->db->query("SELECT status, COUNT(*) as count FROM data_deletion_requests GROUP BY status");
        $cookieStats = $this->db->query("SELECT COUNT(*) as total, SUM(consent_analytics) as analytics_yes, SUM(consent_marketing) as marketing_yes FROM cookie_consents WHERE revoked_at IS NULL");
        Response::success(['consent_stats' => $stats, 'deletion_stats' => $deletionStats, 'cookie_stats' => $cookieStats[0] ?? null]);
    }

    public function launchChecklist(): void
    {
        $checks = [];
        $legalTypes = ['impressum', 'datenschutz', 'agb'];
        foreach ($legalTypes as $type) { $result = $this->db->query("SELECT COUNT(*) as cnt FROM legal_pages WHERE webapp_id IS NULL AND page_type = ? AND published = TRUE", [$type]); $checks["legal_{$type}"] = ['label' => ucfirst($type) . ' ver\u{00f6}ffentlicht', 'status' => ($result[0]->cnt ?? 0) > 0]; }
        $digi = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'digistore_ipn_password'"); $checks['digistore24'] = ['label' => 'Digistore24 IPN-Passwort hinterlegt', 'status' => !empty($digi[0]->value ?? '')];
        $stripe = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'stripe_secret_key'"); $checks['stripe'] = ['label' => 'Stripe Secret Key hinterlegt', 'status' => !empty($stripe[0]->value ?? '')];
        $webapps = $this->db->query("SELECT COUNT(*) as cnt FROM webapps"); $checks['demo_webapp'] = ['label' => 'Mindestens 1 Demo-WebApp', 'status' => ($webapps[0]->cnt ?? 0) > 0];
        $packages = $this->db->query("SELECT COUNT(*) as cnt FROM credit_packages WHERE active = TRUE"); $checks['credit_packages'] = ['label' => 'Credit-Pakete aktiv', 'status' => ($packages[0]->cnt ?? 0) >= 2];
        $mailjet = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'mailjet_api_key'"); $checks['email'] = ['label' => 'Mailjet API-Key hinterlegt', 'status' => !empty($mailjet[0]->value ?? '')];
        $debug = getenv('APP_DEBUG') ?: 'true'; $checks['debug_off'] = ['label' => 'APP_DEBUG = false', 'status' => $debug === 'false' || $debug === '0'];
        $maint = $this->db->query("SELECT `value` FROM platform_settings WHERE `key` = 'maintenance_mode'"); $checks['maintenance_off'] = ['label' => 'Maintenance Mode deaktiviert', 'status' => ($maint[0]->value ?? 'false') !== 'true'];
        $admins = $this->db->query("SELECT COUNT(*) as cnt FROM users WHERE role = 'superadmin'"); $checks['superadmin'] = ['label' => 'SuperAdmin existiert', 'status' => ($admins[0]->cnt ?? 0) > 0];
        $tables = $this->db->query("SELECT COUNT(*) as cnt FROM information_schema.tables WHERE table_schema = DATABASE()"); $checks['database'] = ['label' => "Datenbank vollst\u{00e4}ndig", 'status' => ($tables[0]->cnt ?? 0) >= 40, 'detail' => (int)($tables[0]->cnt ?? 0) . ' Tabellen'];
        Response::success(['checklist' => $checks]);
    }

    public function launchReadiness(): void
    {
        ob_start(); $this->launchChecklist(); $json = ob_get_clean();
        $data = json_decode($json, true); $checks = $data['data']['checklist'] ?? [];
        $total = count($checks); $passed = count(array_filter($checks, fn($c) => $c['status'] === true));
        $score = $total > 0 ? round(($passed / $total) * 100) : 0;
        $blockers = array_filter($checks, fn($c) => $c['status'] !== true);
        Response::success(['score' => $score, 'passed' => $passed, 'total' => $total, 'ready' => $score >= 80, 'blockers' => array_values($blockers), 'message' => $score === 100 ? 'Bereit!' : ($score >= 80 ? 'Fast bereit.' : 'Noch nicht bereit.')]);
    }

    private function logConsent(?int $userId, ?int $tenantId, string $type, string $version, string $action): void
    {
        if (!$userId) return;
        $this->db->query("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)", [$userId, $tenantId, $type, $version, $action, $_SERVER['REMOTE_ADDR'] ?? null, mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)]);
    }

    private function executeDataDeletion(int $userId, int $tenantId): void
    {
        DsgvoAutoDeleteService::executeDeletion($userId);
    }
}
