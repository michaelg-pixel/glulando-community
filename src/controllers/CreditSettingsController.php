<?php
/**
 * glulando.de — Admin Credit Settings Controller
 * Admin-Kunde verwaltet Credit-Pakete fuer seine Members.
 *
 * Endpunkte:
 * - GET    /admin/credits/packages     → Pakete der WebApp (oder Global-Defaults)
 * - POST   /admin/credits/packages     → Eigenes Paket erstellen
 * - PATCH  /admin/credits/packages/{id}→ Paket bearbeiten
 * - DELETE /admin/credits/packages/{id}→ Paket loeschen
 * - GET    /admin/credits/stats        → Credit-Statistiken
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
    public function packages(): void
    {
        $wid = $GLOBALS['webapp_id'];

        // WebApp-eigene Pakete laden, sonst globale Defaults
        $packages = $this->db->query(
            "SELECT * FROM credit_packages WHERE webapp_id = ? AND active = 1 ORDER BY sort_order", [$wid]);

        if (empty($packages)) {
            $packages = $this->db->query(
                "SELECT * FROM credit_packages WHERE webapp_id IS NULL AND active = 1 ORDER BY sort_order");
            $isDefault = true;
        } else {
            $isDefault = false;
        }

        Response::success([
            'packages' => $packages,
            'is_default' => $isDefault,
            'hint' => $isDefault ? 'Es werden die Standard-Pakete angezeigt. Erstelle eigene Pakete um sie anzupassen.' : null,
        ]);
    }

    /** POST /admin/credits/packages */
    public function createPackage(): void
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
            "SELECT MAX(sort_order) as mx FROM credit_packages WHERE webapp_id = ?", [$wid]);

        $id = $this->db->insert(
            "INSERT INTO credit_packages (webapp_id, name, credits, price_eur, badge_text, stripe_price_id, active, sort_order)
             VALUES (?, ?, ?, ?, ?, ?, 1, ?)",
            [$wid, $name, $credits, $price, $d['badge_text'] ?? null,
             $d['stripe_price_id'] ?? null, ($maxSort->mx ?? 0) + 1]
        );

        Response::success(['id' => $id], 'Credit-Paket erstellt.', 201);
    }

    /** PATCH /admin/credits/packages/{id} */
    public function updatePackage(int $id): void
    {
        $wid = $GLOBALS['webapp_id'];
        $d = json_decode(file_get_contents('php://input'), true);

        $pkg = $this->db->queryOne("SELECT id FROM credit_packages WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$pkg) { Response::error('Paket nicht gefunden.', 404); return; }

        $allowed = ['name','credits','price_eur','badge_text','stripe_price_id','active','sort_order'];
        $updates = []; $params = [];
        foreach ($d as $k => $v) {
            if (in_array($k, $allowed)) { $updates[] = "`{$k}` = ?"; $params[] = $v; }
        }
        if (empty($updates)) { Response::error('Keine Aenderungen.', 422); return; }
        $params[] = $id;
        $this->db->execute("UPDATE credit_packages SET " . implode(', ', $updates) . " WHERE id = ?", $params);
        Response::success(null, 'Paket aktualisiert.');
    }

    /** DELETE /admin/credits/packages/{id} */
    public function deletePackage(int $id): void
    {
        $wid = $GLOBALS['webapp_id'];
        $pkg = $this->db->queryOne("SELECT id FROM credit_packages WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        if (!$pkg) { Response::error('Paket nicht gefunden.', 404); return; }
        $this->db->execute("DELETE FROM credit_packages WHERE id = ?", [$id]);
        Response::success(null, 'Paket geloescht.');
    }

    /** GET /admin/credits/stats */
    public function stats(): void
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
