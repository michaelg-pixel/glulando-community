<?php
/**
 * ProductCatalogController.php v1.1 — Unified Product Catalog
 * FIX: insert() mit SQL-Syntax statt ORM-Array
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ProductCatalogController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    private function insertProduct(array $data): int
    {
        $cols = array_keys($data);
        $placeholders = implode(', ', array_fill(0, count($cols), '?'));
        $colStr = implode(', ', array_map(fn($c) => "`$c`", $cols));
        return $this->db->insert(
            "INSERT INTO `product_catalog` ($colStr) VALUES ($placeholders)",
            array_values($data)
        );
    }

    // ═══ ADMIN: Alle Produkte auflisten ═══
    public function index(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $category = $_GET['category'] ?? null;
        $source = $_GET['source'] ?? null;

        $sql = "SELECT pc.*, 
                (SELECT COUNT(*) FROM `product_recommendations` pr WHERE pr.product_id = pc.id) as total_recommendations,
                (SELECT COUNT(*) FROM `product_recommendations` pr WHERE pr.product_id = pc.id AND pr.clicked_at IS NOT NULL) as total_clicks,
                (SELECT COUNT(*) FROM `product_recommendations` pr WHERE pr.product_id = pc.id AND pr.purchased_at IS NOT NULL) as total_conversions
                FROM `product_catalog` pc WHERE pc.webapp_id = ?";
        $p = [$wid];

        if ($category) { $sql .= " AND pc.category = ?"; $p[] = $category; }
        if ($source) { $sql .= " AND pc.source = ?"; $p[] = $source; }

        $sql .= " ORDER BY pc.sort_order ASC, pc.priority DESC, pc.created_at DESC";
        $rows = $this->db->query($sql, $p);

        $cats = $this->db->query(
            "SELECT category, COUNT(*) as cnt FROM `product_catalog` WHERE webapp_id = ? AND active = 1 GROUP BY category",
            [$wid]
        );

        Response::success([
            'products' => $rows,
            'categories' => $cats,
            'total' => count($rows),
        ]);
    }

    // ═══ ADMIN: Einzelnes Produkt ═══
    public function show(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'];
        $product = $this->db->queryOne(
            "SELECT * FROM `product_catalog` WHERE id = ? AND webapp_id = ?",
            [(int) $id, $wid]
        );
        if (!$product) { Response::error('Produkt nicht gefunden.', 404); return; }

        $upsell = null;
        if ($product->upsell_product_id) {
            $upsell = $this->db->queryOne(
                "SELECT id, name, price_eur, category FROM `product_catalog` WHERE id = ? AND webapp_id = ?",
                [$product->upsell_product_id, $wid]
            );
        }

        $stats = $this->db->queryOne(
            "SELECT COUNT(*) as recommendations,
             SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicks,
             SUM(CASE WHEN purchased_at IS NOT NULL THEN 1 ELSE 0 END) as conversions,
             SUM(COALESCE(purchase_value_eur, 0)) as revenue
             FROM `product_recommendations` WHERE product_id = ?",
            [(int) $id]
        );

        Response::success(['product' => $product, 'upsell' => $upsell, 'stats' => $stats]);
    }

    // ═══ ADMIN: Produkt erstellen ═══
    public function store(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        if (empty($input['name'])) { Response::error('Name ist erforderlich.', 422); return; }

        $id = $this->insertProduct([
            'webapp_id'           => $wid,
            'name'                => $input['name'],
            'description'         => $input['description'] ?? null,
            'image_url'           => $input['image_url'] ?? null,
            'price_eur'           => (float) ($input['price_eur'] ?? 0),
            'billing_type'        => $input['billing_type'] ?? 'one_time',
            'billing_interval'    => $input['billing_interval'] ?? null,
            'category'            => $input['category'] ?? 'own_product',
            'source'              => $input['source'] ?? 'manual',
            'purchase_url'        => $input['purchase_url'] ?? null,
            'affiliate_promo_url' => $input['affiliate_promo_url'] ?? null,
            'commission_percent'  => $input['commission_percent'] ?? null,
            'target_audience'     => $input['target_audience'] ?? null,
            'pain_points'         => $input['pain_points'] ?? null,
            'benefits'            => $input['benefits'] ?? null,
            'ai_pitch_hint'       => $input['ai_pitch_hint'] ?? null,
            'priority'            => (int) ($input['priority'] ?? 5),
            'ref_stripe_product_id'    => $input['ref_stripe_product_id'] ?? null,
            'ref_digistore_product_id' => $input['ref_digistore_product_id'] ?? null,
            'ref_course_id'       => $input['ref_course_id'] ?? null,
            'ref_webinar_id'      => $input['ref_webinar_id'] ?? null,
            'points_redeemable'   => (int) ($input['points_redeemable'] ?? 0),
            'points_cost'         => $input['points_cost'] ?? null,
            'ref_reward_id'       => $input['ref_reward_id'] ?? null,
            'upsell_product_id'   => $input['upsell_product_id'] ?? null,
            'valid_from'          => $input['valid_from'] ?? null,
            'valid_until'         => $input['valid_until'] ?? null,
            'sort_order'          => (int) ($input['sort_order'] ?? 0),
        ]);

        Response::success(['id' => $id], 'Produkt erstellt.', 201);
    }

    // ═══ ADMIN: Produkt aktualisieren ═══
    public function update(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'];
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $exists = $this->db->queryOne(
            "SELECT id FROM `product_catalog` WHERE id = ? AND webapp_id = ?",
            [(int) $id, $wid]
        );
        if (!$exists) { Response::error('Produkt nicht gefunden.', 404); return; }

        $allowed = [
            'name','description','image_url','price_eur','billing_type','billing_interval',
            'category','source','purchase_url','affiliate_promo_url','commission_percent',
            'target_audience','pain_points','benefits','ai_pitch_hint','priority',
            'ref_stripe_product_id','ref_digistore_product_id','ref_course_id','ref_webinar_id',
            'points_redeemable','points_cost','ref_reward_id','upsell_product_id',
            'valid_from','valid_until','active','sort_order',
        ];

        $sets = []; $vals = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $input)) {
                $sets[] = "`$field` = ?";
                $vals[] = $input[$field];
            }
        }
        if (empty($sets)) { Response::error('Keine Felder zum Aktualisieren.', 422); return; }

        $vals[] = (int) $id; $vals[] = $wid;
        $this->db->execute(
            "UPDATE `product_catalog` SET " . implode(', ', $sets) . " WHERE id = ? AND webapp_id = ?",
            $vals
        );

        Response::success(null, 'Produkt aktualisiert.');
    }

    // ═══ ADMIN: Produkt loeschen ═══
    public function destroy(string $id = ''): void
    {
        $wid = $GLOBALS['webapp_id'];
        $this->db->execute(
            "DELETE FROM `product_catalog` WHERE id = ? AND webapp_id = ?",
            [(int) $id, $wid]
        );
        Response::success(null, 'Produkt geloescht.');
    }

    // ═══ ADMIN: Konversions-Report ═══
    public function conversionReport(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $days = (int) ($_GET['days'] ?? 30);

        $rows = $this->db->query(
            "SELECT pc.id, pc.name, pc.category, pc.price_eur,
             COUNT(pr.id) as recommendations,
             SUM(CASE WHEN pr.clicked_at IS NOT NULL THEN 1 ELSE 0 END) as clicks,
             SUM(CASE WHEN pr.purchased_at IS NOT NULL THEN 1 ELSE 0 END) as conversions,
             SUM(COALESCE(pr.purchase_value_eur, 0)) as revenue,
             ROUND(SUM(CASE WHEN pr.clicked_at IS NOT NULL THEN 1 ELSE 0 END) / NULLIF(COUNT(pr.id), 0) * 100, 1) as click_rate,
             ROUND(SUM(CASE WHEN pr.purchased_at IS NOT NULL THEN 1 ELSE 0 END) / NULLIF(SUM(CASE WHEN pr.clicked_at IS NOT NULL THEN 1 ELSE 0 END), 0) * 100, 1) as conv_rate
             FROM `product_catalog` pc
             LEFT JOIN `product_recommendations` pr ON pr.product_id = pc.id AND pr.recommended_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             WHERE pc.webapp_id = ?
             GROUP BY pc.id ORDER BY conversions DESC, recommendations DESC",
            [$days, $wid]
        );

        Response::success(['report' => $rows, 'period_days' => $days]);
    }

    // ═══ ADMIN: Bestehende Produkte importieren ═══
    public function importExisting(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $source = $input['source'] ?? 'stripe';
        $imported = 0;

        if ($source === 'stripe') {
            $rows = $this->db->query(
                "SELECT sp.* FROM `stripe_products` sp
                 LEFT JOIN `product_catalog` pc ON pc.ref_stripe_product_id = sp.id AND pc.webapp_id = sp.webapp_id
                 WHERE sp.webapp_id = ? AND sp.active = 1 AND pc.id IS NULL",
                [$wid]
            );
            foreach ($rows as $r) {
                $cat = match ($r->action_type ?? 'membership') {
                    'credits' => 'credit_pack', 'coaching' => 'coaching',
                    'course' => 'course', 'webinar' => 'webinar',
                    default => 'own_product',
                };
                $this->insertProduct([
                    'webapp_id' => $wid, 'name' => $r->name, 'description' => $r->description ?? null,
                    'price_eur' => $r->price_eur ?? 0,
                    'billing_type' => ($r->billing_type ?? '') === 'recurring' ? 'recurring' : 'one_time',
                    'billing_interval' => $r->billing_interval ?? null,
                    'category' => $cat, 'source' => 'stripe',
                    'ref_stripe_product_id' => $r->id, 'priority' => 5,
                ]);
                $imported++;
            }
        } elseif ($source === 'digistore24') {
            $rows = $this->db->query(
                "SELECT dm.* FROM `digistore_product_mappings` dm
                 LEFT JOIN `product_catalog` pc ON pc.ref_digistore_product_id = dm.digistore_product_id AND pc.webapp_id = dm.webapp_id
                 WHERE dm.webapp_id = ? AND dm.active = 1 AND pc.id IS NULL",
                [$wid]
            );
            foreach ($rows as $r) {
                $this->insertProduct([
                    'webapp_id' => $wid,
                    'name' => $r->label ?: 'Digistore Produkt ' . $r->digistore_product_id,
                    'price_eur' => 0,
                    'billing_type' => ($r->billing_type ?? '') === 'lifetime' ? 'one_time' : 'recurring',
                    'category' => 'own_product', 'source' => 'digistore24',
                    'ref_digistore_product_id' => $r->digistore_product_id, 'priority' => 5,
                ]);
                $imported++;
            }
        } elseif ($source === 'courses') {
            $rows = $this->db->query(
                "SELECT c.id, c.title, c.description FROM `courses` c
                 LEFT JOIN `product_catalog` pc ON pc.ref_course_id = c.id AND pc.webapp_id = c.webapp_id
                 WHERE c.webapp_id = ? AND pc.id IS NULL",
                [$wid]
            );
            foreach ($rows as $r) {
                $this->insertProduct([
                    'webapp_id' => $wid, 'name' => $r->title,
                    'description' => mb_substr($r->description ?? '', 0, 500),
                    'price_eur' => 0, 'billing_type' => 'free', 'category' => 'course',
                    'source' => 'ai_generated', 'ref_course_id' => $r->id, 'priority' => 3,
                ]);
                $imported++;
            }
        }

        Response::success(['imported' => $imported, 'source' => $source], "$imported Produkte importiert.");
    }

    // ═══ Tracking ═══
    public function trackClick(string $id = ''): void
    {
        $this->db->execute(
            "UPDATE `product_recommendations` SET clicked_at = NOW() WHERE id = ? AND clicked_at IS NULL",
            [(int) $id]
        );
        Response::success(null, 'Click getrackt.');
    }

    public function trackPurchase(string $id = ''): void
    {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->db->execute(
            "UPDATE `product_recommendations` SET purchased_at = NOW(), purchase_value_eur = ? WHERE id = ?",
            [(float) ($input['value'] ?? 0), (int) $id]
        );
        Response::success(null, 'Kauf getrackt.');
    }
}
