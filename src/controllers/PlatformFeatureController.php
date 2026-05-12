<?php
/**
 * glulando.de — Platform Feature Controller v1.0
 *
 * SuperAdmin-Verwaltung des platform_features-Katalogs.
 * Endpoints:
 *   GET   /api/v1/superadmin/features/catalog   → catalog()
 *   PATCH /api/v1/superadmin/features/catalog   → updateCatalog()
 *   GET   /api/v1/superadmin/features/matrix    → matrix() (welcher Tenant hat welches Feature)
 *   PATCH /api/v1/superadmin/features/toggle    → toggle() (manuell aktivieren/deaktivieren)
 *   POST  /api/v1/superadmin/features/test-mail → testMail()
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class PlatformFeatureController
{
    private Database $db;

    private const VALID_CATEGORIES = [
        'basis','builder','sales','coaching','ai_automation','knowledge','engagement','scaling'
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /catalog — alle Features mit Kauf-Statistiken */
    public function catalog(array $params = []): void
    {
        $rows = $this->db->query(
            "SELECT f.id, f.feature_key, f.label, f.icon, f.category, f.description,
                    f.is_core, f.is_meta, f.digistore_product_id, f.digistore_product_id_upgrade,
                    f.price_eur, f.price_eur_upgrade, f.launch_cohort, f.available_from,
                    f.sort_order, f.created_at, f.updated_at,
                    (SELECT COUNT(*) FROM feature_purchases
                       WHERE feature_key = f.feature_key AND status = 'paid') AS purchases_paid,
                    (SELECT COUNT(*) FROM feature_purchases
                       WHERE feature_key = f.feature_key) AS purchases_total,
                    (SELECT COALESCE(SUM(amount_eur),0) FROM feature_purchases
                       WHERE feature_key = f.feature_key AND status = 'paid') AS revenue_eur
             FROM platform_features f
             ORDER BY f.sort_order ASC, f.id ASC"
        );
        Response::success(['features' => $rows, 'count' => count($rows)]);
    }

    /** PATCH /catalog — einzelnes Feature aktualisieren */
    public function updateCatalog(array $params = []): void
    {
        $in = $this->json();
        $id = (int)($in['id'] ?? 0);
        if ($id <= 0) { Response::error('id erforderlich', 422); return; }

        $row = $this->db->queryOne("SELECT id, feature_key FROM platform_features WHERE id = ?", [$id]);
        if (!$row) { Response::error('Feature nicht gefunden', 404); return; }

        $allowed = ['label','icon','category','description','digistore_product_id',
                    'digistore_product_id_upgrade','price_eur','price_eur_upgrade',
                    'launch_cohort','available_from','sort_order','is_core','is_meta'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $v = $in[$k];

            if ($k === 'category') {
                if (!in_array($v, self::VALID_CATEGORIES, true)) continue;
            } elseif (in_array($k, ['price_eur','price_eur_upgrade'], true)) {
                $v = ($v === '' || $v === null) ? null : (float)$v;
            } elseif (in_array($k, ['sort_order','is_core','is_meta'], true)) {
                $v = (int)$v;
            } elseif ($k === 'available_from') {
                $v = $this->parseDate($v);
            } else {
                $v = ($v === null) ? null : trim((string)$v);
                if ($v === '') $v = null;
            }
            $set[] = "$k = ?";
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute(
            "UPDATE platform_features SET " . implode(', ', $set) . ", updated_at = NOW() WHERE id = ?",
            $vals
        );
        $this->logAudit('feature_catalog_update', $id, $in);
        Response::success(['id' => $id], 'Feature aktualisiert');
    }

    /** GET /matrix — Features × Tenants (welcher Tenant hat welches Feature aktiv?) */
    public function matrix(array $params = []): void
    {
        $features = $this->db->query(
            "SELECT id, feature_key, label, icon, category, price_eur, digistore_product_id
             FROM platform_features ORDER BY sort_order ASC"
        );
        $tenants = $this->db->query(
            "SELECT t.id, t.name, t.subdomain,
                    (SELECT id FROM webapps WHERE tenant_id = t.id LIMIT 1) AS webapp_id
             FROM tenants t WHERE t.status = 'active' ORDER BY t.name ASC LIMIT 200"
        );
        $flags = $this->db->query(
            "SELECT webapp_id, feature, enabled, expires_at FROM feature_flags WHERE enabled = 1"
        );
        $map = [];
        foreach ($flags as $f) {
            $map[$f->webapp_id][$f->feature] = ['enabled' => true, 'expires_at' => $f->expires_at];
        }
        Response::success([
            'features' => $features,
            'tenants'  => $tenants,
            'matrix'   => $map,
        ]);
    }

    /** PATCH /toggle — Feature fuer einen Webapp manuell aktivieren/deaktivieren */
    public function toggle(array $params = []): void
    {
        $in = $this->json();
        $wid = (int)($in['webapp_id'] ?? 0);
        $feature = trim((string)($in['feature'] ?? ''));
        $enabled = (bool)($in['enabled'] ?? false);
        if ($wid <= 0 || $feature === '') { Response::error('webapp_id + feature noetig', 422); return; }

        $this->db->execute(
            "INSERT INTO feature_flags (webapp_id, feature, enabled, source)
             VALUES (?, ?, ?, 'manual')
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), source = 'manual', expires_at = NULL",
            [$wid, $feature, (int)$enabled]
        );
        $this->logAudit('feature_manual_toggle', $wid, ['feature' => $feature, 'enabled' => $enabled]);
        Response::success(null, "'{$feature}' " . ($enabled ? 'aktiviert' : 'deaktiviert'));
    }

    /** POST /test-mail — Aktivierungs-Mail-Test (Stub) */
    public function testMail(array $params = []): void
    {
        Response::success(null, 'Test-Mail-Stub (noch nicht implementiert)');
    }

    // ─── Helpers ─────────────────────────────────────────────
    private function parseDate($v): ?string
    {
        if ($v === null || $v === '') return null;
        $ts = strtotime((string)$v);
        return $ts ? date('Y-m-d', $ts) : null;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }

    private function logAudit(string $action, int $id, array $data): void
    {
        try {
            $adminId = $GLOBALS['auth_user']->sub ?? 0;
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
                 VALUES (?, ?, 'platform_feature', ?, ?, ?, NOW())",
                [$adminId, $action, $id, json_encode($data), $_SERVER['REMOTE_ADDR'] ?? '']
            );
        } catch (\Throwable $e) {
            error_log('[PlatformFeatureController] audit log failed: ' . $e->getMessage());
        }
    }
}
