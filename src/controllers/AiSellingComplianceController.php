<?php
/**
 * glulando.de — AI Selling Compliance Controller v1.0
 *
 * Verwaltet das EU-KI-VO Art. 5 Opt-in fuer KI-Persona-Verkauf.
 * Default ist OFF (compliant). Admin kann auf eigene Verantwortung opt-in,
 * dabei wird sein Bestaetigungs-Klick mit IP, Timestamp, Disclaimer-Text
 * und Versions-Hash in legal_disclaimer_log persistiert.
 *
 * Endpoints (Admin):
 *   GET  /api/v1/admin/compliance/ai-selling           → Status + History
 *   POST /api/v1/admin/compliance/ai-selling           → Status setzen + Audit
 *
 * Endpoints (SuperAdmin):
 *   GET  /api/v1/superadmin/compliance/{wid}/ai-selling → Audit-Trail je Tenant
 *
 * Audit-Strategie:
 *   - page_type = 'ai_selling_optin'
 *   - disclaimer_text = JSON mit { flags, version, locale, accepted_text }
 *   - jede Aenderung erzeugt einen NEUEN Eintrag (kein UPDATE)
 *   - bei Opt-out wird ebenfalls geloggt mit { action: 'revoked' }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiSellingComplianceGuard;

class AiSellingComplianceController
{
    private Database $db;

    /** Aktuelle Disclaimer-Version. Bei Aenderung dieses Strings muessen
     *  alle Admins neu bestaetigen. Erhoehen wenn Rechtstext angepasst wird. */
    private const DISCLAIMER_VERSION = '2026-05-08-v1';

    /** Pflicht-Disclaimer-Text (DE). Muss vom Admin als ganzer Text bestaetigt werden. */
    private const DISCLAIMER_DE =
        "Ich bestaetige hiermit eigenverantwortlich:\n"
      . "1. Ich aktiviere KI-gestuetzte Verkaufsempfehlungen durch KI-Coach und KI-Experten.\n"
      . "2. Ich habe meine eigene rechtliche Pruefung im Hinblick auf EU-KI-VO Art. 5 (Manipulation, Schutzbeduerftige) durchgefuehrt.\n"
      . "3. Meine AGB und Datenschutzerklaerung bilden den Einsatz dieser KI-Verkaufsfunktionen vollstaendig ab.\n"
      . "4. Ich verwende keine manipulativen oder taeuschenden Techniken und richte mich nicht an Schutzbeduerftige iSv Art. 5 Abs. 1 lit. a/b EU-KI-VO.\n"
      . "5. Ich uebernehme die alleinige Verantwortung fuer alle rechtlichen Folgen aus dem Einsatz dieser Funktion.\n"
      . "6. Glulando uebernimmt keine Haftung fuer Wettbewerbs- oder Aufsichtsverfahren, die aus diesem Opt-in entstehen.";

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/compliance/ai-selling — aktueller Status + History (Admin) */
    public function getStatus(): void
    {
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($wid <= 0) { Response::error('Webapp-Kontext fehlt.', 400); return; }

        $cfg = $this->db->queryOne(
            "SELECT recommend_products, sales_replies_enabled, autopost_use_products,
                    autopost_allow_affiliate
             FROM community_ai_config WHERE webapp_id = ? LIMIT 1",
            [$wid]
        );

        $enabled = $cfg
            ? ((int)$cfg->recommend_products === 1 || (int)$cfg->sales_replies_enabled === 1
               || (int)$cfg->autopost_allow_affiliate === 1)
            : false;

        $history = $this->db->query(
            "SELECT id, user_id, disclaimer_text, ip_address, created_at
             FROM legal_disclaimer_log
             WHERE webapp_id = ? AND page_type = 'ai_selling_optin'
             ORDER BY id DESC LIMIT 50",
            [$wid]
        );

        $parsedHistory = array_map(function($h){
            $meta = json_decode($h->disclaimer_text ?? '', true);
            return [
                'id'         => (int)$h->id,
                'user_id'    => (int)$h->user_id,
                'action'     => $meta['action']  ?? 'accepted',
                'flags'      => $meta['flags']   ?? null,
                'version'    => $meta['version'] ?? null,
                'ip_address' => $h->ip_address,
                'created_at' => $h->created_at,
            ];
        }, $history);

        Response::success([
            'enabled'           => $enabled,
            'flags'             => [
                'recommend_products'       => (int)($cfg->recommend_products ?? 0) === 1,
                'sales_replies_enabled'    => (int)($cfg->sales_replies_enabled ?? 0) === 1,
                'autopost_use_products'    => (int)($cfg->autopost_use_products ?? 0) === 1,
                'autopost_allow_affiliate' => (int)($cfg->autopost_allow_affiliate ?? 0) === 1,
            ],
            'disclaimer_version' => self::DISCLAIMER_VERSION,
            'disclaimer_text'    => self::DISCLAIMER_DE,
            'history'            => $parsedHistory,
        ]);
    }

    /** POST /admin/compliance/ai-selling — setzen + Audit (Admin) */
    public function setStatus(): void
    {
        $wid    = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId = (int)($GLOBALS['auth_user']->sub ?? 0);
        if ($wid <= 0 || $userId <= 0) { Response::error('Auth fehlt.', 401); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $enable = (bool)($data['enable'] ?? false);

        // Bei Opt-IN: Disclaimer muss explizit bestaetigt sein
        if ($enable) {
            $confirmed = (bool)($data['confirmed'] ?? false);
            $confirmedText = (string)($data['disclaimer_text'] ?? '');
            $confirmedVersion = (string)($data['disclaimer_version'] ?? '');

            if (!$confirmed) {
                Response::error('Bestaetigung erforderlich.', 422);
                return;
            }
            if ($confirmedVersion !== self::DISCLAIMER_VERSION) {
                Response::error('Disclaimer-Version ueberholt - Seite neu laden.', 409);
                return;
            }
            if (trim($confirmedText) !== trim(self::DISCLAIMER_DE)) {
                Response::error('Disclaimer-Text manipuliert.', 422);
                return;
            }
        }

        // Sicherstellen dass community_ai_config existiert
        $exists = $this->db->queryOne(
            "SELECT webapp_id FROM community_ai_config WHERE webapp_id = ?",
            [$wid]
        );
        if (!$exists) {
            $this->db->execute(
                "INSERT INTO community_ai_config (webapp_id, enabled) VALUES (?, 1)",
                [$wid]
            );
        }

        // Toggle setzen
        $val = $enable ? 1 : 0;
        $this->db->execute(
            "UPDATE community_ai_config
             SET recommend_products = ?, sales_replies_enabled = ?,
                 autopost_use_products = ?, autopost_allow_affiliate = ?
             WHERE webapp_id = ?",
            [$val, $val, $val, $val, $wid]
        );

        // Cache invalidieren (sonst greifen alte Werte fuer den Request)
        AiSellingComplianceGuard::clearCache();

        // Audit-Eintrag
        $auditPayload = json_encode([
            'action'  => $enable ? 'accepted' : 'revoked',
            'flags'   => [
                'recommend_products'       => $val,
                'sales_replies_enabled'    => $val,
                'autopost_use_products'    => $val,
                'autopost_allow_affiliate' => $val,
            ],
            'version' => self::DISCLAIMER_VERSION,
            'ua'      => mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 200),
        ], JSON_UNESCAPED_UNICODE);

        $this->db->insert(
            "INSERT INTO legal_disclaimer_log
                (webapp_id, user_id, page_type, disclaimer_text, ip_address)
             VALUES (?, ?, 'ai_selling_optin', ?, ?)",
            [$wid, $userId, $auditPayload, $_SERVER['REMOTE_ADDR'] ?? null]
        );

        Response::success([
            'enabled'   => $enable,
            'logged_at' => date('c'),
            'message'   => $enable
                ? 'KI-Verkaufsfunktionen aktiviert. Bestaetigung wurde rechtssicher dokumentiert.'
                : 'KI-Verkaufsfunktionen deaktiviert. Standard-Compliance-Modus aktiv.',
        ]);
    }

    /** GET /superadmin/compliance/{wid}/ai-selling — voller Audit-Trail (SuperAdmin) */
    public function superadminAuditLog(array $params): void
    {
        $wid = (int)($params['wid'] ?? 0);
        if ($wid <= 0) { Response::error('Webapp-ID erforderlich.', 422); return; }

        $tenant = $this->db->queryOne(
            "SELECT w.id, w.name, w.subdomain, t.id AS tenant_id,
                    u.email AS owner_email, u.first_name, u.last_name
             FROM webapps w
             JOIN tenants t ON t.id = w.tenant_id
             LEFT JOIN users u ON u.id = t.owner_user_id
             WHERE w.id = ? LIMIT 1",
            [$wid]
        );
        if (!$tenant) { Response::error('Webapp nicht gefunden.', 404); return; }

        $cfg = $this->db->queryOne(
            "SELECT recommend_products, sales_replies_enabled, autopost_use_products,
                    autopost_allow_affiliate
             FROM community_ai_config WHERE webapp_id = ? LIMIT 1",
            [$wid]
        );

        $log = $this->db->query(
            "SELECT l.id, l.user_id, l.disclaimer_text, l.ip_address, l.created_at,
                    u.email AS actor_email, u.first_name AS actor_first
             FROM legal_disclaimer_log l
             LEFT JOIN users u ON u.id = l.user_id
             WHERE l.webapp_id = ? AND l.page_type = 'ai_selling_optin'
             ORDER BY l.id DESC",
            [$wid]
        );

        $events = array_map(function($e){
            $meta = json_decode($e->disclaimer_text ?? '', true);
            return [
                'id'           => (int)$e->id,
                'action'       => $meta['action']  ?? 'unknown',
                'version'      => $meta['version'] ?? null,
                'flags'        => $meta['flags']   ?? null,
                'user_id'      => (int)$e->user_id,
                'actor_email'  => $e->actor_email,
                'actor_first'  => $e->actor_first,
                'ip_address'   => $e->ip_address,
                'user_agent'   => $meta['ua']      ?? null,
                'created_at'   => $e->created_at,
            ];
        }, $log);

        $isEnabled = $cfg
            ? ((int)$cfg->recommend_products === 1 || (int)$cfg->sales_replies_enabled === 1
               || (int)$cfg->autopost_allow_affiliate === 1)
            : false;

        Response::success([
            'tenant'        => [
                'webapp_id'   => (int)$tenant->id,
                'name'        => $tenant->name,
                'subdomain'   => $tenant->subdomain,
                'owner_email' => $tenant->owner_email,
            ],
            'current_status' => [
                'enabled' => $isEnabled,
                'flags'   => $cfg ? [
                    'recommend_products'       => (int)$cfg->recommend_products === 1,
                    'sales_replies_enabled'    => (int)$cfg->sales_replies_enabled === 1,
                    'autopost_use_products'    => (int)$cfg->autopost_use_products === 1,
                    'autopost_allow_affiliate' => (int)$cfg->autopost_allow_affiliate === 1,
                ] : null,
            ],
            'audit_events'  => $events,
            'total_events'  => count($events),
        ]);
    }
}
