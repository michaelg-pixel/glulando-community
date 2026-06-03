<?php
/**
 * glulando.de — Community Additional Controller v1.9
 *
 * v1.9 03.06.2026: isSuperAdmin() erlaubt zusaetzlich Plattform-Inhaber per
 *      UNLIMITED_USER_IDS (user id 1 + 18 = kontakt@michael-gluska.de).
 *      Grund: id 18 hat Rolle 'admin' (nicht superadmin) und keinen
 *      primary-Tenant von community.glulando.de -> ownerContext() fand nur
 *      andere primary-Tenants mit available=0 -> "Keine freien Slots".
 *      Jetzt greift der Super-Bypass (unbegrenztes Anlegen).
 *
 * v1.8 01.06.2026: quota() liefert zusaetzlich slot_payment_missed (+ _at,
 *      order_id) aus dem Primary-Tenant. Das Admin-Dashboard-Banner liest
 *      dieses Flag und zeigt bei Slot-Abo-Zahlungsausfall einen Hinweis mit
 *      DS24-Zahlungslink. Kein Zugang wird gesperrt (reines Reminder-Banner).
 *
 * v1.7 28.05.2026: quota() children-Query filtert jetzt status != 'deleted'.
 *      Sonst zaehlte eine geloeschte Zusatz-Community (CommunityListController::
 *      delete() setzt tenants.status='deleted' + bucht Slot zurueck) weiterhin
 *      als 'used' -> Upsell-Anzeige "X von Y" inkonsistent mit available.
 *
 * v1.6 21.05.2026: + ensureAiConfig() — legt community_ai_config beim Anlegen
 *      an und setzt enabled=1 + auto_comment=1 + autopost_enabled=1. Vorher
 *      wurde die Zeile gar nicht angelegt -> jede neue Community startete mit
 *      ausgeschalteter KI (enabled=0), AutoPost + Experten-Replies liefen nicht
 *      bis der Admin manuell speicherte. Frequenz/Tage/Zeiten kommen aus den
 *      Spalten-Defaults. Betraf alle ueber den +Button erstellten Communities.
 *
 * v1.5 18.05.2026: + inheritGlobalsFromParent() — Beim Anlegen einer neuen
 *      Community werden automatisch vom Parent-Tenant kopiert:
 *        - Rechtstexte (impressum, datenschutz, agb, widerrufsbelehrung)
 *        - AVV-Vertrag (data_processing, signed_at-Eintrag)
 *        - DS24-Vendor-ID (webapp_api_configs.digistore_vendor_id)
 *      Affiliate-Produkte + Branding/Logo bleiben strikt community-spezifisch.
 *      Damit erscheinen nach Anlegen nur noch Branding + Affiliate-Produkte
 *      im "Pflicht-Schritte"-Block.
 *
 * v1.4 05.05.2026: + user_community_memberships (Owner als moderator).
 * v1.3 05.05.2026: ASYNC SEEDING via fastcgi_finish_request().
 * v1.2 05.05.2026: SuperAdmin-Bypass.
 * v1.1: + Auto-Seeding KI-Experten.
 * v1.0: Owner-Self-Service Quota-Logik.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\KiExpertSeedingService;
use Glulando\Services\ContentCalendarSeedingService;

class CommunityAdditionalController
{
    private Database $db;

    // v1.9: User-IDs mit unbegrenztem Anlegen-Recht (Plattform-Inhaber).
    // 1 = michael.gluska@gmail.com, 18 = kontakt@michael-gluska.de
    private const UNLIMITED_USER_IDS = [1, 18];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function isSuperAdmin(): bool
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) return false;
        if (($auth->role ?? '') === 'superadmin') return true;
        if ((int)($auth->tid ?? 0) === 1) return true;
        if (in_array((int)($auth->sub ?? 0), self::UNLIMITED_USER_IDS, true)) return true;
        return false;
    }

    public function quota(array $params = []): void
    {
        if ($this->isSuperAdmin()) {
            $auth = $GLOBALS['auth_user'];
            $row = $this->db->queryOne(
                "SELECT id AS tenant_id, name, subdomain FROM tenants WHERE id=? LIMIT 1",
                [(int)($auth->tid ?? 1)]
            );
            $children = $row ? $this->db->query(
                "SELECT id, name, subdomain, status, created_at FROM tenants
                 WHERE owner_user_id = ? AND tenant_type = 'additional' AND status != 'deleted'
                 ORDER BY created_at DESC",
                [(int)($auth->sub ?? 0)]
            ) : [];
            Response::success([
                'available'           => 999,
                'purchased'           => 999,
                'used'                => count($children),
                'unlimited'           => true,
                'parent_tenant_id'    => $row ? (int)$row->tenant_id : 1,
                'parent_subdomain'    => $row->subdomain ?? '',
                'parent_name'         => $row->name ?? 'Master',
                'slot_payment_missed' => false,
                'children'            => $children,
            ]);
            return;
        }

        $ctx = $this->ownerContext();
        if (!$ctx) { Response::error('Kein Hauptkunden-Kontext gefunden.', 403); return; }

        $children = $this->db->query(
            "SELECT id, name, subdomain, status, created_at
             FROM tenants WHERE parent_tenant_id = ? AND status != 'deleted' ORDER BY created_at DESC",
            [$ctx['tenant_id']]
        );

        Response::success([
            'available'             => (int)$ctx['available'],
            'purchased'             => (int)$ctx['purchased'],
            'used'                  => count($children),
            'unlimited'             => false,
            'parent_tenant_id'      => (int)$ctx['tenant_id'],
            'parent_subdomain'      => (string)$ctx['subdomain'],
            'parent_name'           => (string)$ctx['name'],
            // v1.8: Banner-Flag fuer Slot-Abo-Zahlungsausfall.
            'slot_payment_missed'   => (bool)$ctx['slot_payment_missed'],
            'slot_payment_order_id' => (string)$ctx['slot_payment_order_id'],
            'children'              => $children,
        ]);
    }

    public function create(array $params = []): void
    {
        @set_time_limit(180);

        $isSuper = $this->isSuperAdmin();
        $ctx = $this->ownerContext();

        if (!$isSuper) {
            if (!$ctx) { Response::error('Kein Hauptkunden-Kontext gefunden.', 403); return; }
            if ((int)$ctx['available'] < 1) {
                Response::error("Keine freien Community-Slots. Bitte erst einen Slot \u{00fc}ber Digistore24 erwerben.", 402);
                return;
            }
        }

        $data = json_decode(file_get_contents('php://input'), true) ?: [];
        $subdomain = strtolower(trim($data['subdomain'] ?? ''));
        $name = trim($data['name'] ?? '');
        $niche = trim($data['niche'] ?? '');

        if (!preg_match('/^[a-z0-9][a-z0-9-]*[a-z0-9]$/', $subdomain) || strlen($subdomain) < 3 || strlen($subdomain) > 32) {
            Response::error("Ung\u{00fc}ltige Subdomain (3\u{2013}32 Zeichen, a\u{2013}z, 0\u{2013}9, -).", 422); return;
        }
        if (!empty($this->db->query("SELECT id FROM tenants WHERE subdomain=? LIMIT 1", [$subdomain]))) {
            Response::error('Subdomain bereits vergeben.', 409); return;
        }
        if (!empty($this->db->query("SELECT id FROM webapps WHERE subdomain=? LIMIT 1", [$subdomain]))) {
            Response::error('Subdomain bereits vergeben (webapp).', 409); return;
        }
        if (in_array($subdomain, ['www','app','api','admin','community','mail','blog','support','help','docs','status','setup','login','register','superadmin','static','cdn','assets','test','staging','dev'], true)) {
            Response::error('Subdomain ist reserviert.', 422); return;
        }

        if ($name === '') $name = ucfirst(str_replace('-', ' ', $subdomain));
        if ($niche === '') $niche = $name;

        if (!$isSuper) {
            $affected = $this->db->execute(
                "UPDATE tenants SET addon_communities_available = addon_communities_available - 1
                 WHERE id = ? AND addon_communities_available > 0",
                [$ctx['tenant_id']]
            );
            if ((int)$affected !== 1) {
                Response::error('Slot konnte nicht reserviert werden (race condition).', 409); return;
            }
        }

        $auth = $GLOBALS['auth_user'];
        $ownerId = $isSuper ? (int)($auth->sub ?? 1) : (int)$ctx['owner_user_id'];
        $parentId = $isSuper ? (int)($auth->tid ?? 1) : (int)$ctx['tenant_id'];

        try {
            $tenantId = $this->db->insert(
                "INSERT INTO tenants
                    (owner_user_id, name, subdomain, plan, plan_billing, member_limit,
                     monthly_price_eur, subscription_status, status, tenant_type, parent_tenant_id, created_at)
                 VALUES (?, ?, ?, 'starter', 'monthly', 100, 0, 'active', 'active', 'additional', ?, NOW())",
                [$ownerId, $name, $subdomain, $parentId]
            );
            $webappId = $this->db->insert(
                "INSERT INTO webapps
                    (tenant_id, name, subdomain, status, billing_plan, billing_type, billing_price, created_at)
                 VALUES (?, ?, ?, 'active', 'starter', 'monthly', 0, NOW())",
                [$tenantId, $name, $subdomain]
            );
            $this->db->execute("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);

            // v1.4: Owner als moderator zur Community hinzufuegen,
            // damit sie in /admin/communities erscheint.
            $this->db->execute(
                "INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at, created_at)
                 VALUES (?, ?, 'moderator', NOW(), NOW())",
                [$ownerId, $webappId]
            );
            $this->db->execute("INSERT IGNORE INTO webapp_credits (webapp_id, balance) VALUES (?, 0)", [$webappId]);

            // v1.6: Community-KI direkt scharf schalten (enabled=1) + AutoPost an.
            // Sonst startet jede neue Community mit ausgeschalteter KI und der
            // Admin muesste erst manuell speichern. Frequenz/Tage/Zeiten kommen
            // aus den Spalten-Defaults der Tabelle.
            $this->ensureAiConfig((int)$webappId);

            // v1.5: Globale Pflicht-Items vom Parent vererben (best-effort).
            $this->inheritGlobalsFromParent((int)$parentId, (int)$tenantId, (int)$webappId, (int)$ownerId);
        } catch (\Throwable $e) {
            if (!$isSuper) {
                $this->db->execute(
                    "UPDATE tenants SET addon_communities_available = addon_communities_available + 1 WHERE id = ?",
                    [$ctx['tenant_id']]
                );
            }
            error_log('[CommunityAdditional] create() Fehler: ' . $e->getMessage());
            Response::error('Anlegen fehlgeschlagen: ' . $e->getMessage(), 500); return;
        }

        $this->logAudit('addon_community_created', $tenantId, [
            'parent_id'     => $parentId,
            'name'          => $name,
            'subdomain'     => $subdomain,
            'owner_user_id' => $ownerId,
            'super_bypass'  => $isSuper,
        ]);

        $remaining = $isSuper ? 999 : max(0, (int)$ctx['available'] - 1);

        Response::success([
            'message'    => "Community '{$name}' angelegt. KI-Experten werden im Hintergrund erstellt.",
            'tenant_id'  => $tenantId,
            'webapp_id'  => $webappId,
            'subdomain'  => $subdomain,
            'login_url'  => "https://{$subdomain}.glulando.de/login",
            'remaining'  => $remaining,
            'unlimited'  => $isSuper,
            'seeding'    => ['status' => 'queued', 'requested' => 10],
        ], 201);

        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }

        $this->runAsyncSeeding((int)$webappId, $niche, $name);
    }

    /**
     * v1.6: Legt community_ai_config an (falls noch nicht vorhanden) und
     * schaltet die Community-KI scharf. Idempotent dank INSERT IGNORE +
     * gezieltem UPDATE. Frequenz/Tage/Zeiten = Spalten-Defaults
     * (3x/Woche, Mo/Mi/Fr, 09:00-20:00).
     */
    private function ensureAiConfig(int $webappId): void
    {
        if ($webappId <= 1) return;
        try {
            $this->db->execute(
                "INSERT IGNORE INTO community_ai_config (webapp_id) VALUES (?)",
                [$webappId]
            );
            $this->db->execute(
                "UPDATE community_ai_config
                 SET enabled = 1, auto_comment = 1, autopost_enabled = 1, updated_at = NOW()
                 WHERE webapp_id = ?",
                [$webappId]
            );
        } catch (\Throwable $e) {
            error_log("[CommunityAdditional] ensureAiConfig failed wid={$webappId}: " . $e->getMessage());
        }
    }

    /**
     * v1.5: Kopiert globale Pflicht-Items vom Parent-Tenant zur neuen Community.
     * Best-effort — Fehler werden geloggt aber nicht zurueckgegeben, weil die
     * Community ansonsten erfolgreich angelegt wurde.
     */
    private function inheritGlobalsFromParent(int $parentTid, int $newTid, int $newWid, int $ownerId): void
    {
        try {
            // Parent-Webapp ermitteln
            $pw = $this->db->queryOne(
                "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' ORDER BY id LIMIT 1",
                [$parentTid]
            );
            $parentWid = $pw ? (int)$pw->id : 0;
            if ($parentWid <= 0) return;

            // 1) Rechtstexte (impressum, datenschutz, agb, widerrufsbelehrung) kopieren.
            //    Nur einfuegen wenn fuer den page_type noch nichts existiert.
            $this->db->execute(
                "INSERT INTO legal_pages (webapp_id, page_type, title, content, version, published, published_at, created_at, updated_at)
                 SELECT ?, lp.page_type, lp.title, lp.content, lp.version, lp.published, lp.published_at, NOW(), NOW()
                 FROM legal_pages lp
                 WHERE lp.webapp_id = ?
                   AND lp.published = 1
                   AND NOT EXISTS (
                       SELECT 1 FROM legal_pages lp2
                       WHERE lp2.webapp_id = ? AND lp2.page_type = lp.page_type
                   )",
                [$newWid, $parentWid, $newWid]
            );

            // 2) AVV-Vertrag uebernehmen (signed_at vom Parent).
            $this->db->execute(
                "INSERT INTO contracts (tenant_id, type, version, signed_at, signed_by_user_id, ip_address, user_agent, created_at)
                 SELECT ?, c.type, c.version, c.signed_at, c.signed_by_user_id, c.ip_address, c.user_agent, NOW()
                 FROM contracts c
                 WHERE c.tenant_id = ?
                   AND c.type = 'data_processing'
                   AND c.signed_at IS NOT NULL
                   AND NOT EXISTS (
                       SELECT 1 FROM contracts c2
                       WHERE c2.tenant_id = ? AND c2.type = 'data_processing' AND c2.signed_at IS NOT NULL
                   )
                 LIMIT 1",
                [$newTid, $parentTid, $newTid]
            );

            // 3) DS24-Vendor-ID kopieren (webapp_api_configs.digistore_vendor_id).
            $parentCfg = $this->db->queryOne(
                "SELECT digistore_vendor_id FROM webapp_api_configs
                 WHERE webapp_id = ? AND digistore_vendor_id IS NOT NULL AND digistore_vendor_id != '' LIMIT 1",
                [$parentWid]
            );
            $vendorId = $parentCfg ? trim((string)$parentCfg->digistore_vendor_id) : '';
            if ($vendorId !== '') {
                $this->db->execute(
                    "INSERT INTO webapp_api_configs (webapp_id, digistore_vendor_id, created_at, updated_at)
                     VALUES (?, ?, NOW(), NOW())
                     ON DUPLICATE KEY UPDATE digistore_vendor_id = VALUES(digistore_vendor_id), updated_at = NOW()",
                    [$newWid, $vendorId]
                );
            }

            // 4) tenants.ds24_affiliate_id (falls am Parent gesetzt) ebenfalls uebernehmen.
            $this->db->execute(
                "UPDATE tenants t1
                 JOIN tenants t2 ON t2.id = ?
                 SET t1.ds24_affiliate_id = t2.ds24_affiliate_id
                 WHERE t1.id = ?
                   AND (t1.ds24_affiliate_id IS NULL OR t1.ds24_affiliate_id = '')
                   AND t2.ds24_affiliate_id IS NOT NULL AND t2.ds24_affiliate_id != ''",
                [$parentTid, $newTid]
            );
        } catch (\Throwable $e) {
            error_log("[CommunityAdditional] inheritGlobalsFromParent failed parent={$parentTid} new={$newTid}: " . $e->getMessage());
        }
    }

    /**
     * v1.6: Seedet KI-Experten UND 30-Tage-Content-Kalender (inkl. KI-Coach).
     * Vorher fehlte der ContentCalendar-Aufruf -> neue Communities hatten
     * keine vorgeplanten Posts und keinen Welcome-Coach.
     */
    private function runAsyncSeeding(int $webappId, string $niche, string $name): void
    {
        @set_time_limit(180);
        @ignore_user_abort(true);
        try {
            KiExpertSeedingService::seedFromNiche($webappId, $niche, $name, 'professional');
        } catch (\Throwable $e) {
            error_log("[CommunityAdditional] Async expert seeding failed wid={$webappId}: " . $e->getMessage());
        }
        try {
            ContentCalendarSeedingService::seedForWebapp($webappId, $niche, $name, 'friendly');
        } catch (\Throwable $e) {
            error_log("[CommunityAdditional] Async calendar seeding failed wid={$webappId}: " . $e->getMessage());
        }
    }

    private function ownerContext(): ?array
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth || empty($auth->sub)) return null;
        $userId = (int)$auth->sub;

        $row = $this->db->queryOne(
            "SELECT t.id AS tenant_id, t.owner_user_id, t.name, t.subdomain, t.tenant_type,
                    t.addon_communities_available, t.addon_communities_purchased,
                    t.slot_payment_missed, t.slot_payment_missed_at, t.slot_payment_order_id
             FROM tenants t
             WHERE t.owner_user_id = ? AND t.tenant_type = 'primary' LIMIT 1",
            [$userId]
        );
        if (!$row) return null;

        return [
            'tenant_id'             => (int)$row->tenant_id,
            'owner_user_id'         => (int)$row->owner_user_id,
            'name'                  => (string)$row->name,
            'subdomain'             => (string)$row->subdomain,
            'available'             => (int)$row->addon_communities_available,
            'purchased'             => (int)$row->addon_communities_purchased,
            'slot_payment_missed'   => (int)($row->slot_payment_missed ?? 0),
            'slot_payment_order_id' => (string)($row->slot_payment_order_id ?? ''),
        ];
    }

    private function logAudit(string $action, int $entityId, array $data): void
    {
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
             VALUES (?, ?, 'tenant', ?, ?, ?, NOW())",
            [$adminId, $action, $entityId, json_encode($data), $_SERVER['REMOTE_ADDR'] ?? '']
        );
    }
}
