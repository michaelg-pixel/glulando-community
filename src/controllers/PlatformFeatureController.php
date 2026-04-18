<?php
/**
 * glulando.de — Platform Feature Controller v1.0
 *
 * SuperAdmin-Endpoints fuer:
 *  - GET  /superadmin/features/catalog     : Katalog (30 Features)
 *  - GET  /superadmin/features/matrix      : Pro-Kunde-Matrix
 *  - PATCH /superadmin/features/toggle     : Typ A/B Toggle (Einzel/Bulk)
 *  - PATCH /superadmin/features/catalog    : Katalog editieren (Preis, Produkt-ID)
 *
 * @author Michael Gluska
 * @since  2026-04-18
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;

class PlatformFeatureController
{
    private Database $db;
    private FeatureService $svc;

    public function __construct()
    {
        $this->db  = Database::getInstance();
        $this->svc = new FeatureService();
    }

    /**
     * GET /superadmin/features/catalog
     * Liefert alle 30 Features mit Metadaten.
     * SuperAdmin sieht auch zukuenftige (available_from Filter aus).
     */
    public function catalog(array $params = []): void
    {
        $features = $this->svc->getCatalog(false);
        $grouped = [];
        foreach ($features as $f) {
            $grouped[$f->category][] = $f;
        }
        Response::success([
            'features' => $features,
            'grouped'  => $grouped,
            'total'    => count($features),
        ]);
    }

    /**
     * PATCH /superadmin/features/catalog
     * Editiert Preise und Digistore-Produkt-IDs.
     * Body: { feature_key, digistore_product_id?, price_eur?, sort_order? }
     */
    public function updateCatalog(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $key  = $data['feature_key'] ?? '';
        if (empty($key)) { Response::error('feature_key erforderlich', 422); return; }

        $f = $this->svc->getFeature($key);
        if (!$f) { Response::error('Feature nicht im Katalog', 404); return; }

        $fields = []; $vals = [];
        foreach (['digistore_product_id', 'price_eur', 'sort_order',
                  'label', 'description'] as $col) {
            if (array_key_exists($col, $data)) {
                $fields[] = "`{$col}` = ?";
                $vals[] = $data[$col];
            }
        }
        if (empty($fields)) { Response::error('Keine Aenderungen', 422); return; }

        $vals[] = $key;
        $this->db->execute(
            "UPDATE platform_features SET " . implode(', ', $fields) .
            " WHERE feature_key = ?",
            $vals
        );
        $this->logAudit('feature_catalog_update', 'platform_feature', (int)$f->id, $data);
        Response::success(['message' => 'Katalog aktualisiert', 'feature' => $key]);
    }

    /**
     * GET /superadmin/features/matrix
     * Optional ?tenant_id=X fuer einzelnen Kunden, sonst alle aktiven Tenants.
     */
    public function matrix(array $params = []): void
    {
        $tenantId = (int)($_GET['tenant_id'] ?? 0);

        if ($tenantId > 0) {
            $webapp = $this->db->queryOne(
                "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
                [$tenantId]
            );
            if (!$webapp) { Response::error('Kein aktive WebApp fuer Tenant', 404); return; }

            $matrix = $this->svc->getMatrixForWebapp((int)$webapp->id, $tenantId);
            Response::success(['tenant_id' => $tenantId,
                               'webapp_id' => (int)$webapp->id,
                               'matrix' => $matrix]);
            return;
        }

        $tenants = $this->db->query(
            "SELECT t.id, t.name, t.subdomain, t.lifetime_upgrades,
                    w.id AS webapp_id,
                    (SELECT COUNT(*) FROM feature_flags ff
                     WHERE ff.webapp_id = w.id AND ff.enabled = 1) AS active_count
             FROM tenants t
             JOIN webapps w ON w.tenant_id = t.id AND w.status = 'active'
             WHERE t.status = 'active'
             ORDER BY t.name ASC"
        );
        Response::success(['tenants' => $tenants]);
    }

    /**
     * PATCH /superadmin/features/toggle
     * Body Einzel: { webapp_id, feature_key, enabled, confirm_ungekauft?: bool }
     * Body Bulk:   { webapp_id, bulk: 'on'|'off' }   (nur non-core)
     *
     * Bei Einzel-Toggle ohne Kauf wird 409 zurueck gegeben (Frontend zeigt Confirm-Dialog).
     */
    public function toggle(array $params = []): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $webappId = (int)($data['webapp_id'] ?? 0);
        if (!$webappId) { Response::error('webapp_id erforderlich', 422); return; }

        $webapp = $this->db->queryOne(
            "SELECT id, tenant_id, name FROM webapps WHERE id = ?",
            [$webappId]
        );
        if (!$webapp) { Response::error('WebApp nicht gefunden', 404); return; }

        if (!empty($data['bulk'])) {
            $this->handleBulk((int)$webapp->id, (int)$webapp->tenant_id,
                              (string)$data['bulk']);
            return;
        }

        $key = $data['feature_key'] ?? '';
        if (empty($key)) { Response::error('feature_key erforderlich', 422); return; }

        $feature = $this->svc->getFeature($key);
        if (!$feature) { Response::error('Feature nicht im Katalog', 404); return; }

        $enabled = (bool)($data['enabled'] ?? false);
        $actorId = $GLOBALS['auth_user']->sub ?? 0;

        if ($enabled && !(int)$feature->is_core) {
            $purchased = $this->svc->hasPurchased((int)$webapp->tenant_id, $key);
            $lifetime  = $this->db->queryOne(
                "SELECT lifetime_upgrades FROM tenants WHERE id = ?",
                [$webapp->tenant_id]
            );
            $isLifetime = $lifetime && (int)$lifetime->lifetime_upgrades === 1;
            $confirm = (bool)($data['confirm_ungekauft'] ?? false);

            if (!$purchased && !$isLifetime && !$confirm) {
                Response::error('Kunde hat nicht gekauft. Mit confirm_ungekauft=true erneut senden.',
                    409, ['purchased' => false, 'lifetime' => $isLifetime,
                          'feature' => $key]);
                return;
            }
        }

        $source = ((int)$feature->is_core === 1) ? 'default' : 'manual';
        $this->svc->setFlag($webappId, $key, $enabled, $source, $actorId);
        $this->logAudit('feature_toggle', 'webapp', $webappId,
            ['feature' => $key, 'enabled' => $enabled, 'source' => $source]);

        Response::success([
            'message' => "'{$feature->label}' " . ($enabled ? 'aktiviert' : 'deaktiviert'),
            'feature' => $key,
            'enabled' => $enabled,
        ]);
    }

    /**
     * Bulk-Toggle: alle non-core Features fuer eine WebApp an/aus.
     * Basis-Features bleiben unveraendert.
     */
    private function handleBulk(int $webappId, int $tenantId, string $mode): void
    {
        if (!in_array($mode, ['on', 'off'], true)) {
            Response::error('bulk muss on|off sein', 422); return;
        }
        $enabled = ($mode === 'on') ? 1 : 0;
        $actorId = $GLOBALS['auth_user']->sub ?? 0;

        $features = $this->db->query(
            "SELECT feature_key FROM platform_features
             WHERE is_core = 0 AND is_meta = 0
               AND (available_from IS NULL OR available_from <= CURDATE())"
        );

        $count = 0;
        foreach ($features as $f) {
            $this->svc->setFlag($webappId, $f->feature_key, (bool)$enabled,
                               'manual', $actorId);
            $count++;
        }
        $this->logAudit('feature_bulk_' . $mode, 'webapp', $webappId,
            ['affected' => $count]);
        Response::success([
            'message' => "Bulk {$mode}: {$count} Features geschaltet",
            'affected' => $count,
        ]);
    }

    private function logAudit(string $action, string $type, int $id, array $data = []): void
    {
        $adminId = $GLOBALS['auth_user']->sub ?? 0;
        $this->db->insert(
            "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id,
                new_value, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$adminId, $action, $type, $id, json_encode($data),
             $_SERVER['REMOTE_ADDR'] ?? '']
        );
    }
}
