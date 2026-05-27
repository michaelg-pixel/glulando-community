<?php
/**
 * ProductCatalogController.php v2.5
 * v2.5 (2026-05-27): + validateUrls() — purchase_url/affiliate_promo_url werden
 *      beim Speichern auf Erreichbarkeit geprueft (LinkValidatorService).
 *      Nur sicher kaputte Links (4xx/5xx/DNS) werden abgelehnt, Timeouts
 *      ('unknown') durchgelassen. Verhindert tote Produkt-Links (z.B. interne
 *      /produkt/-Routen die es in Lite nicht gibt) bevor die KI sie pitcht.
 *      Failsafe: Validator-Crash blockiert das Speichern nie.
 * v2.4: + chartData: UNION product_recommendations + product_user_purchases
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\LinkValidatorService;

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

    /**
     * v2.5: Prueft purchase_url + affiliate_promo_url auf Erreichbarkeit.
     * Nur sicher kaputte Links (4xx/5xx/DNS) werden abgelehnt; Timeouts
     * ('unknown') werden durchgelassen (im Zweifel den Admin entscheiden lassen).
     * Validator-Crash darf das Speichern NIE blockieren -> failsafe.
     *
     * @return ?string Fehlermeldung oder null wenn alles ok.
     */
    private function validateUrls(array $input): ?string
    {
        $fields = ['purchase_url' => 'Kauf-Link', 'affiliate_promo_url' => 'Affiliate-Link'];
        foreach ($fields as $field => $label) {
            if (!array_key_exists($field, $input)) continue;
            $url = trim((string) ($input[$field] ?? ''));
            if ($url === '') continue;
            try {
                $r = LinkValidatorService::check($url, 4);
                if (($r['status'] ?? '') === LinkValidatorService::STATUS_BROKEN) {
                    $code = (int) ($r['http_code'] ?? 0);
                    return "{$label} ist nicht erreichbar" . ($code ? " (HTTP {$code})" : '') . ": {$url}";
                }
            } catch (\Throwable $e) {
                error_log("[ProductCatalog] url_check_skipped: " . $e->getMessage());
            }
        }
        return null;
    }

    public function index(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $category = $_GET['category'] ?? null;

        $this->db->execute(
            "DELETE pc FROM `product_catalog` pc
             LEFT JOIN `courses` c ON c.id = pc.ref_course_id
             WHERE pc.webapp_id = ? AND pc.ref_course_id IS NOT NULL AND c.id IS NULL",
            [$wid]
        );
        $this->db->execute(
            "DELETE pc FROM `product_catalog` pc
             LEFT JOIN `webinars` w ON w.id = pc.ref_webinar_id
             WHERE pc.webapp_id = ? AND pc.ref_webinar_id IS NOT NULL AND w.id IS NULL",
            [$wid]
        );

        $sql = "SELECT pc.*,
                c.thumbnail_url as course_thumb,
                w.thumbnail_url as webinar_thumb,
                (SELECT COUNT(*) FROM `product_recommendations` pr WHERE pr.product_id = pc.id) as total_recommendations,
                (SELECT COUNT(*) FROM `product_recommendations` pr WHERE pr.product_id = pc.id AND pr.clicked_at IS NOT NULL) as total_clicks,
                (SELECT COUNT(*) FROM `product_recommendations` pr WHERE pr.product_id = pc.id AND pr.purchased_at IS NOT NULL)
                + (SELECT COUNT(*) FROM `product_user_purchases` pup WHERE pup.product_id = pc.id) as total_conversions
                FROM `product_catalog` pc
                LEFT JOIN `courses` c ON c.id = pc.ref_course_id
                LEFT JOIN `webinars` w ON w.id = pc.ref_webinar_id
                WHERE pc.webapp_id = ?";
        $p = [$wid];
        if ($category) { $sql .= " AND pc.category = ?"; $p[] = $category; }
        $sql .= " ORDER BY pc.sort_order ASC, pc.priority DESC, pc.created_at DESC";

        $rows = $this->db->query($sql, $p);
        foreach ($rows as &$r) {
            if (empty($r->image_url)) {
                $r->image_url = $r->course_thumb ?? $r->webinar_thumb ?? null;
            }
        }

        Response::success(['products' => $rows, 'total' => count($rows)]);
    }

    public function show(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $id = (int) ($params['id'] ?? 0);
        $product = $this->db->queryOne(
            "SELECT pc.*, c.thumbnail_url as course_thumb
             FROM `product_catalog` pc
             LEFT JOIN `courses` c ON c.id = pc.ref_course_id
             WHERE pc.id = ? AND pc.webapp_id = ?",
            [$id, $wid]
        );
        if (!$product) { Response::error('Produkt nicht gefunden.', 404); return; }
        if (empty($product->image_url) && !empty($product->course_thumb)) {
            $product->image_url = $product->course_thumb;
        }

        $stats = $this->db->queryOne(
            "SELECT
             (SELECT COUNT(*) FROM `product_recommendations` WHERE product_id = ?) as recommendations,
             (SELECT SUM(CASE WHEN clicked_at IS NOT NULL THEN 1 ELSE 0 END) FROM `product_recommendations` WHERE product_id = ?) as clicks,
             (SELECT COUNT(*) FROM `product_recommendations` WHERE product_id = ? AND purchased_at IS NOT NULL)
              + (SELECT COUNT(*) FROM `product_user_purchases` WHERE product_id = ?) as conversions,
             (SELECT SUM(COALESCE(purchase_value_eur, 0)) FROM `product_recommendations` WHERE product_id = ? AND purchased_at IS NOT NULL)
              + (SELECT COUNT(*) FROM `product_user_purchases` WHERE product_id = ?) * COALESCE(?, 0) as revenue",
            [$id, $id, $id, $id, $id, $id, $product->price_eur ?? 0]
        );

        Response::success(['product' => $product, 'stats' => $stats]);
    }

    public function store(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        if (empty($input['name'])) { Response::error('Name ist erforderlich.', 422); return; }

        if ($err = $this->validateUrls($input)) { Response::error($err, 422); return; }

        $id = $this->insertProduct([
            'webapp_id'           => $wid,
            'name'                => $input['name'],
            'description'         => $input['description'] ?? null,
            'image_url'           => $input['image_url'] ?? null,
            'price_eur'           => (float) ($input['price_eur'] ?? 0),
            'billing_type'        => $input['billing_type'] ?? 'one_time',
            'billing_interval'    => $input['billing_interval'] ?? null,
            'category'            => $input['category'] ?? 'product',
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

    public function update(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $id = (int) ($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $exists = $this->db->queryOne(
            "SELECT id FROM `product_catalog` WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$exists) { Response::error('Produkt nicht gefunden.', 404); return; }

        if ($err = $this->validateUrls($input)) { Response::error($err, 422); return; }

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
        if (empty($sets)) { Response::error('Keine Felder.', 422); return; }

        $vals[] = $id; $vals[] = $wid;
        $this->db->execute(
            "UPDATE `product_catalog` SET " . implode(', ', $sets) . " WHERE id = ? AND webapp_id = ?",
            $vals
        );
        Response::success(null, 'Produkt aktualisiert.');
    }

    public function destroy(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $id = (int) ($params['id'] ?? 0);
        $this->db->execute("DELETE FROM `product_catalog` WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        Response::success(null, 'Produkt geloescht.');
    }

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
             GROUP BY pc.id ORDER BY conversions DESC",
            [$days, $wid]
        );
        Response::success(['report' => $rows, 'period_days' => $days]);
    }

    /**
     * Daily revenue data grouped by category — combines ALL sources:
     * 1. product_recommendations (agent-tracked, has purchase_value_eur)
     * 2. product_user_purchases (direct Stripe/Digistore, uses product_catalog.price_eur)
     */
    public function chartData(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'];
        $days = (int) ($_GET['days'] ?? 30);

        // UNION: agent conversions + direct purchases
        $rows = $this->db->query(
            "SELECT day, category, SUM(revenue) as revenue, SUM(sales) as sales
             FROM (
                SELECT DATE(pr.purchased_at) as day, pc.category,
                       COALESCE(pr.purchase_value_eur, 0) as revenue, 1 as sales
                FROM `product_recommendations` pr
                JOIN `product_catalog` pc ON pc.id = pr.product_id
                WHERE pc.webapp_id = ? AND pr.purchased_at IS NOT NULL
                  AND pr.purchased_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                UNION ALL
                SELECT DATE(pup.purchased_at) as day, pc.category,
                       COALESCE(pc.price_eur, 0) as revenue, 1 as sales
                FROM `product_user_purchases` pup
                JOIN `product_catalog` pc ON pc.id = pup.product_id
                WHERE pc.webapp_id = ? AND pup.purchased_at IS NOT NULL
                  AND pup.purchased_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             ) combined
             GROUP BY day, category
             ORDER BY day ASC",
            [$wid, $days, $wid, $days]
        );

        $totals = $this->db->queryOne(
            "SELECT SUM(revenue) as revenue, SUM(sales) as sales FROM (
                SELECT COALESCE(pr.purchase_value_eur, 0) as revenue, 1 as sales
                FROM `product_recommendations` pr
                JOIN `product_catalog` pc ON pc.id = pr.product_id
                WHERE pc.webapp_id = ? AND pr.purchased_at IS NOT NULL
                  AND pr.purchased_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
                UNION ALL
                SELECT COALESCE(pc.price_eur, 0) as revenue, 1 as sales
                FROM `product_user_purchases` pup
                JOIN `product_catalog` pc ON pc.id = pup.product_id
                WHERE pc.webapp_id = ? AND pup.purchased_at IS NOT NULL
                  AND pup.purchased_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             ) combined",
            [$wid, $days, $wid, $days]
        );

        Response::success([
            'daily' => $rows,
            'totals' => $totals,
            'period_days' => $days
        ]);
    }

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
                    default => 'product',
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
                    'category' => 'product', 'source' => 'digistore24',
                    'ref_digistore_product_id' => $r->digistore_product_id, 'priority' => 5,
                ]);
                $imported++;
            }
        } elseif ($source === 'courses') {
            $rows = $this->db->query(
                "SELECT c.id, c.title, c.description, c.thumbnail_url FROM `courses` c
                 LEFT JOIN `product_catalog` pc ON pc.ref_course_id = c.id AND pc.webapp_id = c.webapp_id
                 WHERE c.webapp_id = ? AND pc.id IS NULL",
                [$wid]
            );
            foreach ($rows as $r) {
                $this->insertProduct([
                    'webapp_id' => $wid, 'name' => $r->title,
                    'description' => mb_substr($r->description ?? '', 0, 500),
                    'image_url' => $r->thumbnail_url ?? null,
                    'price_eur' => 0, 'billing_type' => 'free', 'category' => 'product',
                    'source' => 'ai_generated', 'ref_course_id' => $r->id, 'priority' => 3,
                ]);
                $imported++;
            }
        }

        Response::success(['imported' => $imported, 'source' => $source], "$imported Produkte importiert.");
    }

    public function trackClick(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $this->db->execute(
            "UPDATE `product_recommendations` SET clicked_at = NOW() WHERE id = ? AND clicked_at IS NULL",
            [$id]
        );
        Response::success(null, 'Click getrackt.');
    }

    public function trackPurchase(array $params = []): void
    {
        $id = (int) ($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->db->execute(
            "UPDATE `product_recommendations` SET purchased_at = NOW(), purchase_value_eur = ? WHERE id = ?",
            [(float) ($input['value'] ?? 0), $id]
        );
        Response::success(null, 'Kauf getrackt.');
    }
}
