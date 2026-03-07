<?php
/**
 * glulando.de — Admin Credit Settings Controller v2
 * Admin-Kunde verwaltet Credit-Pakete fuer seine Members.
 *
 * REGEL: < 200 Zeilen!
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CreditSettingsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /** GET /admin/credits/packages */
    public function packages(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];

        $packages = $this->db->query(
            "SELECT * FROM credit_packages WHERE webapp_id = ? AND active = 1 ORDER BY sort_order", [$wid]);

        if (!empty($packages)) {
            Response::success(['packages' => $packages, 'is_default' => false, 'hint' => null]);
            return;
        }

        $packages = $this->db->query(
            "SELECT * FROM credit_packages WHERE webapp_id IS NULL AND active = 1 ORDER BY sort_order");

        $isSuperAdmin = ($GLOBALS['auth_user']->role ?? '') === 'superadmin';
        Response::success([
            'packages'   => $packages,
            'is_default' => !$isSuperAdmin,
            'editable'   => $isSuperAdmin,
            'hint'       => $isSuperAdmin
                ? 'Du bearbeitest die globalen Standard-Pakete.'
                : 'Es werden die Standard-Pakete angezeigt. Erstelle eigene Pakete um sie anzupassen.',
        ]);
    }

    /** POST /admin/credits/packages */
    public function createPackage(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);

        $name = trim($d['name'] ?? '');
        $credits = (int)($d['credits'] ?? 0);
        $price = (float)($d['price_eur'] ?? 0);

        if (empty($name) || $credits < 1 || $price <= 0) {
            Response::error('Name, Credits (>0) und Preis (>0) erforderlich.', 422); return;
        }

        $maxSort = $this->db->queryOne(
            "SELECT MAX(sort_order) as mx FROM credit_packages WHERE webapp_id = ? OR webapp_id IS NULL", [$wid]);

        $id = $this->db->insert(
            "INSERT INTO credit_packages (webapp_id, name, credits, price_eur, badge_text, stripe_price_id, digistore_product_id, active, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)",
            [$wid, $name, $credits, $price, $d['badge_text'] ?? null,
             $d['stripe_price_id'] ?? null, $d['digistore_product_id'] ?? null,
             ($maxSort->mx ?? 0) + 1]
        );

        Response::success(['id' => $id], 'Credit-Paket erstellt.', 201);
    }

    /** PATCH /admin/credits/packages/{id} */
    public function updatePackage(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'];
        $isSuperAdmin = ($GLOBALS['auth_user']->role ?? '') === 'superadmin';
        $d = json_decode(file_get_contents('php://input'), true);

        $pkg = $this->db->queryOne(
            "SELECT id, webapp_id FROM credit_packages WHERE id = ?", [$id]);

        if (!$pkg) {
            Response::error('Paket nicht gefunden.', 404); return;
        }

        $isOwnPackage = $pkg->webapp_id !== null && (int)$pkg->webapp_id === (int)$wid;
        $isGlobalPackage = $pkg->webapp_id === null;

        if (!$isOwnPackage && !($isGlobalPackage && $isSuperAdmin)) {
            Response::error('Keine Berechtigung fuer dieses Paket.', 403); return;
        }

        $allowed = ['name','credits','price_eur','badge_text','stripe_price_id','digistore_product_id','active','sort_order'];
        $updates = []; $vals = [];
        foreach ($d as $k => $v) {
            if (in_array($k, $allowed)) { $updates[] = "`{$k}` = ?"; $vals[] = $v; }
        }
        if (empty($updates)) { Response::error('Keine Aenderungen.', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE credit_packages SET " . implode(', ', $updates) . " WHERE id = ?", $vals);
        Response::success(null, 'Paket aktualisiert.');
    }

    /** DELETE /admin/credits/packages/{id} */
    public function deletePackage(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $wid = $GLOBALS['webapp_id'];
        $isSuperAdmin = ($GLOBALS['auth_user']->role ?? '') === 'superadmin';

        $pkg = $this->db->queryOne("SELECT id, webapp_id FROM credit_packages WHERE id = ?", [$id]);
        if (!$pkg) { Response::error('Paket nicht gefunden.', 404); return; }

        $isOwnPackage = $pkg->webapp_id !== null && (int)$pkg->webapp_id === (int)$wid;
        $isGlobalPackage = $pkg->webapp_id === null;

        if (!$isOwnPackage && !($isGlobalPackage && $isSuperAdmin)) {
            Response::error('Keine Berechtigung.', 403); return;
        }

        $this->db->execute("DELETE FROM credit_packages WHERE id = ?", [$id]);
        Response::success(null, 'Paket geloescht.');
    }

    /** GET /admin/credits/stats */
    public function stats(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $balance = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$wid]);
        $usage30d = $this->db->queryOne(
            "SELECT COALESCE(SUM(ABS(amount)),0) as used, COUNT(*) as txns
             FROM credit_transactions WHERE webapp_id = ? AND type='usage'
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$wid]);
        $topFeatures = $this->db->query(
            "SELECT description, SUM(ABS(amount)) as total
             FROM credit_transactions WHERE webapp_id = ? AND type='usage'
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY description ORDER BY total DESC LIMIT 5", [$wid]);

        Response::success([
            'balance' => (int)($balance->balance ?? 0),
            'usage_30d' => (int)($usage30d->used ?? 0),
            'transactions_30d' => (int)($usage30d->txns ?? 0),
            'top_features' => $topFeatures,
        ]);
    }
}
