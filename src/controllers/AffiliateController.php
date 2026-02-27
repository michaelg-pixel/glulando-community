<?php
/**
 * glulando.de — Affiliate Controller
 * Block 12 (Phase 6b): Affiliate-Programm mit Digistore24 Integration.
 *
 * Features:
 * - Affiliate-Registrierung (opt-in)
 * - Promo-Link Generator mit QR-Code
 * - Click-Tracking + Conversion-Tracking
 * - Werbematerial (Assets) Verwaltung
 * - Affiliate Dashboard (Stats, Earnings)
 * - SuperAdmin: Affiliate-Verwaltung + Top-Affiliates
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AffiliateController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // AFFILIATE DASHBOARD (für eingeloggte User)
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/affiliate/dashboard
     * Affiliate-Dashboard: Stats, Earnings, letzte Conversions.
     */
    public function dashboard(): void
    {
        $userId = $GLOBALS['user_id'];

        $affiliate = $this->db->query(
            "SELECT * FROM affiliates WHERE user_id = ?",
            [$userId]
        );

        if (empty($affiliate)) {
            Response::success([
                'enrolled'  => false,
                'message'   => 'Du bist noch kein Affiliate. Registriere dich um Provisionen zu verdienen.',
            ]);
            return;
        }

        $affiliate = $affiliate[0];

        // Letzte 10 Conversions
        $conversions = $this->db->query(
            "SELECT product_id, sale_amount, commission_amount, status, created_at
             FROM affiliate_conversions
             WHERE affiliate_id = ?
             ORDER BY created_at DESC
             LIMIT 10",
            [$affiliate->id]
        );

        // Stats letzte 30 Tage
        $stats30d = $this->db->query(
            "SELECT
                COUNT(*) as clicks_30d,
                SUM(converted) as conversions_30d
             FROM affiliate_clicks
             WHERE affiliate_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$affiliate->id]
        );

        $earnings30d = $this->db->query(
            "SELECT SUM(commission_amount) as total
             FROM affiliate_conversions
             WHERE affiliate_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$affiliate->id]
        );

        Response::success([
            'enrolled'        => true,
            'promo_code'      => $affiliate->promo_code,
            'commission_rate'  => (float) $affiliate->commission_rate,
            'total_clicks'    => (int) $affiliate->total_clicks,
            'total_sales'     => (int) $affiliate->total_sales,
            'total_earnings'  => (float) $affiliate->total_earnings,
            'status'          => $affiliate->status,
            'stats_30d'       => [
                'clicks'      => (int) ($stats30d[0]->clicks_30d ?? 0),
                'conversions' => (int) ($stats30d[0]->conversions_30d ?? 0),
                'earnings'    => (float) ($earnings30d[0]->total ?? 0),
            ],
            'recent_conversions' => $conversions,
            'links' => [
                'direct'     => "https://glulando.de/ref/{$affiliate->promo_code}",
                'digistore'  => $affiliate->digistore_vendor_id
                    ? "https://www.digistore24.com/product/PRODUCT_ID?voucher={$affiliate->digistore_vendor_id}"
                    : null,
            ],
        ]);
    }

    /**
     * POST /api/v1/affiliate/register
     * Als Affiliate registrieren (opt-in).
     *
     * Body: { "digistore_vendor_id": "VENDOR123" } (optional)
     */
    public function register(): void
    {
        $userId = $GLOBALS['user_id'];
        $data   = json_decode(file_get_contents('php://input'), true);

        // Bereits registriert?
        $existing = $this->db->query("SELECT id FROM affiliates WHERE user_id = ?", [$userId]);
        if (!empty($existing)) {
            Response::error('Du bist bereits als Affiliate registriert.', 409);
            return;
        }

        // Promo-Code generieren
        $user = $this->db->query("SELECT first_name, last_name FROM users WHERE id = ?", [$userId]);
        $baseName = strtolower(preg_replace('/[^a-z0-9]/', '', ($user[0]->first_name ?? '') . ($user[0]->last_name ?? '')));
        $promoCode = $baseName ?: 'ref';
        $promoCode .= rand(100, 999);

        // Eindeutigkeit sicherstellen
        $attempts = 0;
        while ($attempts < 10) {
            $exists = $this->db->query("SELECT id FROM affiliates WHERE promo_code = ?", [$promoCode]);
            if (empty($exists)) break;
            $promoCode = $baseName . rand(1000, 9999);
            $attempts++;
        }

        $digistoreVendorId = $data['digistore_vendor_id'] ?? null;

        $this->db->query(
            "INSERT INTO affiliates (user_id, digistore_vendor_id, promo_code, commission_rate, status, approved_at)
             VALUES (?, ?, ?, 30.00, 'active', NOW())",
            [$userId, $digistoreVendorId, $promoCode]
        );

        $affiliateId = $this->db->lastInsertId();

        Response::success([
            'affiliate_id' => $affiliateId,
            'promo_code'   => $promoCode,
            'links' => [
                'direct' => "https://glulando.de/ref/{$promoCode}",
            ],
            'message' => 'Du bist jetzt Affiliate! Teile deinen Link und verdiene 30% Provision.',
        ], 201);
    }

    /**
     * PATCH /api/v1/affiliate/settings
     * Affiliate-Einstellungen bearbeiten.
     *
     * Body: { "digistore_vendor_id": "NEWVENDOR123" }
     */
    public function updateSettings(): void
    {
        $userId = $GLOBALS['user_id'];
        $data   = json_decode(file_get_contents('php://input'), true);

        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ?", [$userId]);
        if (empty($affiliate)) {
            Response::error('Nicht als Affiliate registriert.', 404);
            return;
        }

        $updates = [];
        $params  = [];

        if (isset($data['digistore_vendor_id'])) {
            $updates[] = "digistore_vendor_id = ?";
            $params[]  = $data['digistore_vendor_id'];
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen angegeben.', 422);
            return;
        }

        $params[] = $userId;
        $this->db->query(
            "UPDATE affiliates SET " . implode(', ', $updates) . " WHERE user_id = ?",
            $params
        );

        Response::success(['message' => 'Affiliate-Einstellungen aktualisiert.']);
    }

    /**
     * GET /api/v1/affiliate/links
     * Promo-Links generieren für verschiedene Produkte.
     */
    public function generateLinks(): void
    {
        $userId = $GLOBALS['user_id'];

        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ?", [$userId]);
        if (empty($affiliate)) {
            Response::error('Nicht als Affiliate registriert.', 404);
            return;
        }

        $affiliate = $affiliate[0];

        // Digistore24 Produkt-IDs aus Settings
        $products = $this->db->query(
            "SELECT `key`, value FROM platform_settings WHERE `key` LIKE 'digistore_product_%'"
        );

        $links = [
            'direct' => "https://glulando.de/ref/{$affiliate->promo_code}",
        ];

        foreach ($products as $p) {
            $planName = str_replace('digistore_product_', '', $p->key);
            $links["digistore_{$planName}"] = "https://www.digistore24.com/product/{$p->value}?voucher=" .
                ($affiliate->digistore_vendor_id ?: $affiliate->promo_code);
        }

        Response::success(['links' => $links, 'promo_code' => $affiliate->promo_code]);
    }

    /**
     * GET /api/v1/affiliate/assets
     * Werbematerial zum Download.
     */
    public function assets(): void
    {
        $assets = $this->db->query(
            "SELECT id, title, category, file_url, dimensions, file_type, language, created_at
             FROM affiliate_assets
             WHERE status = 'active'
             ORDER BY category ASC, created_at DESC"
        );

        // Nach Kategorie gruppieren
        $grouped = [];
        foreach ($assets as $a) {
            $grouped[$a->category][] = $a;
        }

        Response::success(['assets' => $grouped]);
    }

    // ═══════════════════════════════════════════════════════════
    // CLICK TRACKING (öffentlich)
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /ref/{promo_code}
     * Affiliate-Link Click tracken + Redirect.
     */
    public function trackClick(string $promoCode): void
    {
        $affiliate = $this->db->query(
            "SELECT * FROM affiliates WHERE promo_code = ? AND status = 'active'",
            [$promoCode]
        );

        if (empty($affiliate)) {
            // Redirect zur Startseite ohne Tracking
            header('Location: https://glulando.de');
            exit;
        }

        $affiliate = $affiliate[0];

        // Click loggen
        $this->db->query(
            "INSERT INTO affiliate_clicks (affiliate_id, promo_link, referer_url, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?)",
            [
                $affiliate->id,
                "https://glulando.de/ref/{$promoCode}",
                $_SERVER['HTTP_REFERER'] ?? '',
                $_SERVER['REMOTE_ADDR'] ?? '',
                substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
            ]
        );

        // Click-Counter erhöhen
        $this->db->query(
            "UPDATE affiliates SET total_clicks = total_clicks + 1 WHERE id = ?",
            [$affiliate->id]
        );

        // Cookie setzen (30 Tage)
        setcookie('gl_ref', $promoCode, time() + (30 * 86400), '/', '.glulando.de', true, true);

        // Redirect zur Landing Page
        $landingPage = $this->db->query(
            "SELECT value FROM platform_settings WHERE `key` = 'affiliate_landing_url'"
        );
        $redirectUrl = $landingPage[0]->value ?? 'https://glulando.de';

        header("Location: {$redirectUrl}");
        exit;
    }

    // ═══════════════════════════════════════════════════════════
    // SUPERADMIN: AFFILIATE-VERWALTUNG
    // ═══════════════════════════════════════════════════════════

    /**
     * GET /api/v1/superadmin/affiliates
     * Alle Affiliates mit Stats.
     */
    public function superadminIndex(): void
    {
        $status = $_GET['status'] ?? null;
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;

        $where  = "";
        $params = [];

        if ($status && in_array($status, ['active', 'inactive', 'suspended'])) {
            $where = "WHERE a.status = ?";
            $params[] = $status;
        }

        $affiliates = $this->db->query(
            "SELECT a.*, u.email, u.first_name, u.last_name
             FROM affiliates a
             JOIN users u ON u.id = a.user_id
             {$where}
             ORDER BY a.total_earnings DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $total = $this->db->query(
            "SELECT COUNT(*) as cnt FROM affiliates a {$where}",
            $params
        );

        // Gesamt-Stats
        $stats = $this->db->query(
            "SELECT
                COUNT(*) as total_affiliates,
                SUM(total_clicks) as total_clicks,
                SUM(total_sales) as total_sales,
                SUM(total_earnings) as total_earnings,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active
             FROM affiliates"
        );

        Response::success([
            'affiliates' => $affiliates,
            'stats'      => $stats[0] ?? null,
            'pagination' => [
                'page'  => $page,
                'limit' => $limit,
                'total' => (int) ($total[0]->cnt ?? 0),
            ],
        ]);
    }

    /**
     * PATCH /api/v1/superadmin/affiliates/{id}
     * Affiliate bearbeiten (Status, Provision).
     *
     * Body: { "status": "suspended", "commission_rate": 25.00 }
     */
    public function superadminUpdate(int $id): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE id = ?", [$id]);
        if (empty($affiliate)) {
            Response::error('Affiliate nicht gefunden.', 404);
            return;
        }

        $updates = [];
        $params  = [];

        if (isset($data['status']) && in_array($data['status'], ['active', 'inactive', 'suspended'])) {
            $updates[] = "status = ?";
            $params[]  = $data['status'];
        }

        if (isset($data['commission_rate'])) {
            $rate = (float) $data['commission_rate'];
            if ($rate < 0 || $rate > 100) {
                Response::error('Provisions-Rate muss zwischen 0 und 100 liegen.', 422);
                return;
            }
            $updates[] = "commission_rate = ?";
            $params[]  = $rate;
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen angegeben.', 422);
            return;
        }

        $params[] = $id;
        $this->db->query(
            "UPDATE affiliates SET " . implode(', ', $updates) . " WHERE id = ?",
            $params
        );

        Response::success(['message' => 'Affiliate aktualisiert.']);
    }

    /**
     * POST /api/v1/superadmin/affiliates/assets
     * Werbematerial hochladen/erstellen.
     *
     * Body: { "title": "Banner 1200x628", "category": "banner", "file_url": "...", "dimensions": "1200x628" }
     */
    public function superadminCreateAsset(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);

        $title     = $data['title'] ?? '';
        $category  = $data['category'] ?? 'banner';
        $fileUrl   = $data['file_url'] ?? '';
        $dimensions = $data['dimensions'] ?? null;
        $fileType  = $data['file_type'] ?? 'image';
        $language  = $data['language'] ?? 'de';

        if (empty($title) || empty($fileUrl)) {
            Response::error('title und file_url sind erforderlich.', 422);
            return;
        }

        $validCategories = ['banner', 'email_text', 'social_post', 'video', 'pdf', 'other'];
        if (!in_array($category, $validCategories)) {
            Response::error('Ungültige Kategorie. Erlaubt: ' . implode(', ', $validCategories), 422);
            return;
        }

        $this->db->query(
            "INSERT INTO affiliate_assets (title, category, file_url, dimensions, file_type, language, status)
             VALUES (?, ?, ?, ?, ?, ?, 'active')",
            [$title, $category, $fileUrl, $dimensions, $fileType, $language]
        );

        Response::success(['message' => 'Asset erstellt.', 'id' => $this->db->lastInsertId()], 201);
    }

    /**
     * GET /api/v1/superadmin/affiliates/top
     * Top-Affiliates Ranking.
     */
    public function superadminTopAffiliates(): void
    {
        $limit = min(50, max(5, (int) ($_GET['limit'] ?? 20)));

        $top = $this->db->query(
            "SELECT a.id, a.promo_code, a.total_clicks, a.total_sales, a.total_earnings,
                    a.commission_rate, a.status,
                    u.email, u.first_name, u.last_name
             FROM affiliates a
             JOIN users u ON u.id = a.user_id
             WHERE a.status = 'active'
             ORDER BY a.total_earnings DESC
             LIMIT {$limit}"
        );

        Response::success(['top_affiliates' => $top]);
    }
}
