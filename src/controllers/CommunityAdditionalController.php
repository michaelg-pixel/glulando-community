<?php
/**
 * glulando.de — Community Additional Controller v1.1
 *
 * v1.1 03.05.2026: + Auto-Seeding von 10 KI-Experten beim Anlegen einer Zusatz-Community.
 *      Sync-Aufruf von KiExpertSeedingService::seedFromNiche() nach erfolgreichem
 *      webapps-Insert. Niche = $name (Memory: "Niche aus Name ableiten").
 *      Defensive: Seeding-Fehler bricht Community-Erstellung NICHT ab.
 *      Antwort enthaelt seeding-Block mit created/requested/errors fuer Frontend.
 *      set_time_limit(120) wegen AI-Call-Latenz.
 * v1.0: Owner-Self-Service Quota-Logik.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\KiExpertSeedingService;

class CommunityAdditionalController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function quota(array $params = []): void
    {
        $ctx = $this->ownerContext();
        if (!$ctx) { Response::error('Kein Hauptkunden-Kontext gefunden.', 403); return; }

        $children = $this->db->query(
            "SELECT id, name, subdomain, status, created_at
             FROM tenants WHERE parent_tenant_id = ? ORDER BY created_at DESC",
            [$ctx['tenant_id']]
        );

        Response::success([
            'available'        => (int)$ctx['available'],
            'purchased'        => (int)$ctx['purchased'],
            'used'             => count($children),
            'parent_tenant_id' => (int)$ctx['tenant_id'],
            'parent_subdomain' => (string)$ctx['subdomain'],
            'parent_name'      => (string)$ctx['name'],
            'children'         => $children,
        ]);
    }

    public function create(array $params = []): void
    {
        // v1.1: Seeding macht 1 AI-Call mit ~10s Latenz. Standard-FPM-Timeout zu kurz.
        @set_time_limit(120);

        $ctx = $this->ownerContext();
        if (!$ctx) { Response::error('Kein Hauptkunden-Kontext gefunden.', 403); return; }
        if ((int)$ctx['available'] < 1) {
            Response::error('Keine freien Community-Slots. Bitte erst einen Slot \u{00fc}ber Digistore24 erwerben.', 402);
            return;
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
        // v1.1: Niche-Fallback auf Name
        if ($niche === '') $niche = $name;

        // Atomic decrement
        $affected = $this->db->execute(
            "UPDATE tenants SET addon_communities_available = addon_communities_available - 1
             WHERE id = ? AND addon_communities_available > 0",
            [$ctx['tenant_id']]
        );
        if ((int)$affected !== 1) {
            Response::error('Slot konnte nicht reserviert werden (race condition).', 409); return;
        }

        try {
            $tenantId = $this->db->insert(
                "INSERT INTO tenants
                    (owner_user_id, name, subdomain, plan, plan_billing, member_limit,
                     monthly_price_eur, subscription_status, status, tenant_type, parent_tenant_id, created_at)
                 VALUES (?, ?, ?, 'starter', 'monthly', 100, 0, 'active', 'active', 'additional', ?, NOW())",
                [(int)$ctx['owner_user_id'], $name, $subdomain, (int)$ctx['tenant_id']]
            );
            $webappId = $this->db->insert(
                "INSERT INTO webapps
                    (tenant_id, name, subdomain, status, billing_plan, billing_type, billing_price, created_at)
                 VALUES (?, ?, ?, 'active', 'starter', 'monthly', 0, NOW())",
                [$tenantId, $name, $subdomain]
            );
            $this->db->execute("INSERT IGNORE INTO webapp_ai_settings (webapp_id) VALUES (?)", [$webappId]);
        } catch (\Throwable $e) {
            $this->db->execute(
                "UPDATE tenants SET addon_communities_available = addon_communities_available + 1 WHERE id = ?",
                [$ctx['tenant_id']]
            );
            error_log('[CommunityAdditional] create() Fehler: ' . $e->getMessage());
            Response::error('Anlegen fehlgeschlagen: ' . $e->getMessage(), 500); return;
        }

        $this->logAudit('addon_community_created', $tenantId, [
            'parent_id'  => $ctx['tenant_id'],
            'name'       => $name,
            'subdomain'  => $subdomain,
            'owner_user_id' => (int)$ctx['owner_user_id'],
        ]);

        // v1.1: KI-Experten-Seeding (defensive, blockt nicht bei Fehler)
        $seedingResult = $this->triggerExpertSeeding((int)$webappId, $niche, $name);

        Response::success([
            'message'    => "Community '{$name}' angelegt.",
            'tenant_id'  => $tenantId,
            'webapp_id'  => $webappId,
            'subdomain'  => $subdomain,
            'login_url'  => "https://{$subdomain}.glulando.de/login",
            'remaining'  => max(0, (int)$ctx['available'] - 1),
            'seeding'    => $seedingResult,
        ], 201);
    }

    /**
     * v1.1: Defensive Seeding-Trigger. Failure-isolated.
     * @return array{created:int,requested:int,errors:array}
     */
    private function triggerExpertSeeding(int $webappId, string $niche, string $name): array
    {
        try {
            return KiExpertSeedingService::seedFromNiche($webappId, $niche, $name, 'professional');
        } catch (\Throwable $e) {
            error_log("[CommunityAdditional] Seeding-Exception wid={$webappId}: " . $e->getMessage());
            return ['created' => 0, 'requested' => 0, 'errors' => ['exception:' . $e->getMessage()]];
        }
    }

    private function ownerContext(): ?array
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth || empty($auth->sub)) return null;
        $userId = (int)$auth->sub;

        $row = $this->db->queryOne(
            "SELECT t.id AS tenant_id, t.owner_user_id, t.name, t.subdomain, t.tenant_type,
                    t.addon_communities_available, t.addon_communities_purchased
             FROM tenants t
             WHERE t.owner_user_id = ? AND t.tenant_type = 'primary' LIMIT 1",
            [$userId]
        );
        if (!$row) return null;

        return [
            'tenant_id'      => (int)$row->tenant_id,
            'owner_user_id'  => (int)$row->owner_user_id,
            'name'           => (string)$row->name,
            'subdomain'      => (string)$row->subdomain,
            'available'      => (int)$row->addon_communities_available,
            'purchased'      => (int)$row->addon_communities_purchased,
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
