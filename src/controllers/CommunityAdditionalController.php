<?php
/**
 * glulando.de — Community Additional Controller v1.3
 *
 * v1.3 05.05.2026: ASYNC SEEDING.
 *      Bisher blockierte KiExpertSeedingService::seedFromNiche() den
 *      Request fuer 50-150s (10 AI-Calls). Browser-Spinner blieb haengen.
 *      Jetzt: fastcgi_finish_request() + register_shutdown_function →
 *      Response geht sofort zurueck (~200ms), Seeding laeuft im Worker
 *      weiter bis max_execution_time. Gleiches Pattern wie Signup-Flow.
 * v1.2 05.05.2026: SuperAdmin-Bypass.
 * v1.1: + Auto-Seeding von 10 KI-Experten.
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

    private function isSuperAdmin(): bool
    {
        $auth = $GLOBALS['auth_user'] ?? null;
        if (!$auth) return false;
        if (($auth->role ?? '') === 'superadmin') return true;
        if ((int)($auth->tid ?? 0) === 1) return true;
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
                 WHERE owner_user_id = ? AND tenant_type = 'additional'
                 ORDER BY created_at DESC",
                [(int)($auth->sub ?? 0)]
            ) : [];
            Response::success([
                'available'        => 999,
                'purchased'        => 999,
                'used'             => count($children),
                'unlimited'        => true,
                'parent_tenant_id' => $row ? (int)$row->tenant_id : 1,
                'parent_subdomain' => $row->subdomain ?? '',
                'parent_name'      => $row->name ?? 'Master',
                'children'         => $children,
            ]);
            return;
        }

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
            'unlimited'        => false,
            'parent_tenant_id' => (int)$ctx['tenant_id'],
            'parent_subdomain' => (string)$ctx['subdomain'],
            'parent_name'      => (string)$ctx['name'],
            'children'         => $children,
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

        // v1.3: Response SOFORT senden, Seeding async im Hintergrund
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

        // PHP-FPM: Connection schliessen, Worker laeuft weiter
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }

        // Async Seeding (laeuft nach Response-Send)
        $this->runAsyncSeeding((int)$webappId, $niche, $name);
    }

    /**
     * v1.3: Wird NACH fastcgi_finish_request() ausgefuehrt — Browser
     * hat bereits success bekommen, Seeding kann ruhig 60s+ brauchen.
     */
    private function runAsyncSeeding(int $webappId, string $niche, string $name): void
    {
        @set_time_limit(180);
        @ignore_user_abort(true);
        try {
            KiExpertSeedingService::seedFromNiche($webappId, $niche, $name, 'professional');
        } catch (\Throwable $e) {
            error_log("[CommunityAdditional] Async seeding failed wid={$webappId}: " . $e->getMessage());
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
