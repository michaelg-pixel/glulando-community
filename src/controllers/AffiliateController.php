<?php
/**
 * glulando.de — Affiliate Controller v2
 * v2: + superadminCreate, rewardSettings, credit rewards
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

    public function dashboard(): void
    {
        $userId = $GLOBALS['user_id'];
        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ?", [$userId]);

        if (empty($affiliate)) {
            Response::success(['enrolled' => false, 'message' => 'Du bist noch kein Affiliate.']);
            return;
        }

        $a = $affiliate[0];
        $conversions = $this->db->query(
            "SELECT product_id, sale_amount, commission_amount, status, created_at
             FROM affiliate_conversions WHERE affiliate_id = ? ORDER BY created_at DESC LIMIT 10",
            [$a->id]
        );

        $stats30d = $this->db->query(
            "SELECT COUNT(*) as clicks_30d, SUM(converted) as conversions_30d
             FROM affiliate_clicks WHERE affiliate_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$a->id]
        );

        $earnings30d = $this->db->query(
            "SELECT SUM(commission_amount) as total FROM affiliate_conversions
             WHERE affiliate_id = ? AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$a->id]
        );

        Response::success([
            'enrolled' => true, 'promo_code' => $a->promo_code,
            'commission_rate' => (float) $a->commission_rate,
            'total_clicks' => (int) $a->total_clicks, 'total_sales' => (int) $a->total_sales,
            'total_earnings' => (float) $a->total_earnings, 'status' => $a->status,
            'stats_30d' => [
                'clicks' => (int) ($stats30d[0]->clicks_30d ?? 0),
                'conversions' => (int) ($stats30d[0]->conversions_30d ?? 0),
                'earnings' => (float) ($earnings30d[0]->total ?? 0),
            ],
            'recent_conversions' => $conversions,
            'links' => [
                'direct' => "https://glulando.de/ref/{$a->promo_code}",
                'digistore' => $a->digistore_vendor_id
                    ? "https://www.digistore24.com/product/PRODUCT_ID?voucher={$a->digistore_vendor_id}" : null,
            ],
        ]);
    }

    public function register(): void
    {
        $userId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $existing = $this->db->query("SELECT id FROM affiliates WHERE user_id = ?", [$userId]);
        if (!empty($existing)) { Response::error('Bereits als Affiliate registriert.', 409); return; }

        $user = $this->db->query("SELECT first_name, last_name FROM users WHERE id = ?", [$userId]);
        $baseName = strtolower(preg_replace('/[^a-z0-9]/', '', ($user[0]->first_name ?? '') . ($user[0]->last_name ?? '')));
        $promoCode = ($baseName ?: 'ref') . rand(100, 999);

        $attempts = 0;
        while ($attempts < 10) {
            $exists = $this->db->query("SELECT id FROM affiliates WHERE promo_code = ?", [$promoCode]);
            if (empty($exists)) break;
            $promoCode = $baseName . rand(1000, 9999);
            $attempts++;
        }

        $this->db->query(
            "INSERT INTO affiliates (user_id, digistore_vendor_id, promo_code, commission_rate, status, approved_at)
             VALUES (?, ?, ?, 30.00, 'active', NOW())",
            [$userId, $data['digistore_vendor_id'] ?? null, $promoCode]
        );

        Response::success([
            'affiliate_id' => $this->db->lastInsertId(), 'promo_code' => $promoCode,
            'links' => ['direct' => "https://glulando.de/ref/{$promoCode}"],
            'message' => 'Du bist jetzt Affiliate! Teile deinen Link und verdiene 30% Provision.',
        ], 201);
    }

    public function updateSettings(): void
    {
        $userId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);

        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ?", [$userId]);
        if (empty($affiliate)) { Response::error('Nicht als Affiliate registriert.', 404); return; }

        if (!isset($data['digistore_vendor_id'])) { Response::error('Keine Änderungen.', 422); return; }

        $this->db->query("UPDATE affiliates SET digistore_vendor_id = ? WHERE user_id = ?",
            [$data['digistore_vendor_id'], $userId]);
        Response::success(['message' => 'Affiliate-Einstellungen aktualisiert.']);
    }

    public function generateLinks(): void
    {
        $userId = $GLOBALS['user_id'];
        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ?", [$userId]);
        if (empty($affiliate)) { Response::error('Nicht als Affiliate registriert.', 404); return; }

        $a = $affiliate[0];
        $products = $this->db->query("SELECT `key`, value FROM platform_settings WHERE `key` LIKE 'digistore_product_%'");

        $links = ['direct' => "https://glulando.de/ref/{$a->promo_code}"];
        foreach ($products as $p) {
            $planName = str_replace('digistore_product_', '', $p->key);
            $links["digistore_{$planName}"] = "https://www.digistore24.com/product/{$p->value}?voucher=" .
                ($a->digistore_vendor_id ?: $a->promo_code);
        }
        Response::success(['links' => $links, 'promo_code' => $a->promo_code]);
    }

    public function assets(): void
    {
        $assets = $this->db->query(
            "SELECT id, title, category, file_url, dimensions, file_type, language, created_at
             FROM affiliate_assets WHERE status = 'active' ORDER BY category ASC, created_at DESC"
        );
        $grouped = [];
        foreach ($assets as $a) { $grouped[$a->category][] = $a; }
        Response::success(['assets' => $grouped]);
    }

    // ═══════════════════════════════════════════════════════════
    // CLICK TRACKING (öffentlich)
    // ═══════════════════════════════════════════════════════════

    public function trackClick(string $promoCode): void
    {
        $affiliate = $this->db->query(
            "SELECT * FROM affiliates WHERE promo_code = ? AND status = 'active'", [$promoCode]
        );

        if (empty($affiliate)) { header('Location: https://glulando.de'); exit; }
        $a = $affiliate[0];

        $this->db->query(
            "INSERT INTO affiliate_clicks (affiliate_id, promo_link, referer_url, ip_address, user_agent)
             VALUES (?, ?, ?, ?, ?)",
            [$a->id, "https://glulando.de/ref/{$promoCode}", $_SERVER['HTTP_REFERER'] ?? '',
             $_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)]
        );

        $this->db->query("UPDATE affiliates SET total_clicks = total_clicks + 1 WHERE id = ?", [$a->id]);
        setcookie('gl_ref', $promoCode, time() + (30 * 86400), '/', '.glulando.de', true, true);

        $landing = $this->db->query("SELECT value FROM platform_settings WHERE `key` = 'affiliate_landing_url'");
        header("Location: " . ($landing[0]->value ?? 'https://glulando.de'));
        exit;
    }

    // ═══════════════════════════════════════════════════════════
    // SUPERADMIN: AFFILIATE-VERWALTUNG
    // ═══════════════════════════════════════════════════════════

    public function superadminIndex(): void
    {
        $status = $_GET['status'] ?? null;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $limit = 50;
        $offset = ($page - 1) * $limit;

        $where = ""; $params = [];
        if ($status && in_array($status, ['active', 'inactive', 'suspended'])) {
            $where = "WHERE a.status = ?"; $params[] = $status;
        }

        $affiliates = $this->db->query(
            "SELECT a.*, u.email, u.first_name, u.last_name FROM affiliates a
             JOIN users u ON u.id = a.user_id {$where} ORDER BY a.total_earnings DESC
             LIMIT {$limit} OFFSET {$offset}", $params
        );

        $total = $this->db->query("SELECT COUNT(*) as cnt FROM affiliates a {$where}", $params);

        $stats = $this->db->query(
            "SELECT COUNT(*) as total_affiliates, SUM(total_clicks) as total_clicks,
                    SUM(total_sales) as total_sales, SUM(total_earnings) as total_earnings,
                    SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active
             FROM affiliates"
        );

        Response::success([
            'affiliates' => $affiliates, 'stats' => $stats[0] ?? null,
            'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)],
        ]);
    }

    public function superadminUpdate(array $params = []): void
    {
        $id = $params['id'] ?? 0;
        $data = json_decode(file_get_contents('php://input'), true);

        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE id = ?", [$id]);
        if (empty($affiliate)) { Response::error('Affiliate nicht gefunden.', 404); return; }

        $updates = []; $p = [];

        if (isset($data['status']) && in_array($data['status'], ['active', 'inactive', 'suspended'])) {
            $updates[] = "status = ?"; $p[] = $data['status'];
        }
        if (isset($data['commission_rate'])) {
            $rate = (float) $data['commission_rate'];
            if ($rate < 0 || $rate > 100) { Response::error('Rate muss 0-100 sein.', 422); return; }
            $updates[] = "commission_rate = ?"; $p[] = $rate;
        }

        if (empty($updates)) { Response::error('Keine Änderungen.', 422); return; }

        $p[] = $id;
        $this->db->query("UPDATE affiliates SET " . implode(', ', $updates) . " WHERE id = ?", $p);
        Response::success(['message' => 'Affiliate aktualisiert.']);
    }

    /** POST /superadmin/affiliates/create — Affiliate manuell anlegen (by email) */
    public function superadminCreate(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $email = trim($data['email'] ?? '');
        $code = strtoupper(trim($data['promo_code'] ?? ''));
        $rate = (float) ($data['commission_rate'] ?? 30);

        if (!$email || !$code) { Response::error('E-Mail und Code erforderlich.', 422); return; }

        // User finden
        $user = $this->db->query("SELECT id FROM users WHERE email = ?", [$email]);
        if (empty($user)) { Response::error("User mit E-Mail '{$email}' nicht gefunden.", 404); return; }
        $userId = $user[0]->id;

        // Bereits registriert?
        $exists = $this->db->query("SELECT id FROM affiliates WHERE user_id = ?", [$userId]);
        if (!empty($exists)) { Response::error('Dieser User ist bereits Affiliate.', 409); return; }

        // Code eindeutig?
        $codeExists = $this->db->query("SELECT id FROM affiliates WHERE promo_code = ?", [$code]);
        if (!empty($codeExists)) { Response::error("Code '{$code}' bereits vergeben.", 409); return; }

        $this->db->query(
            "INSERT INTO affiliates (user_id, promo_code, commission_rate, status, approved_at) VALUES (?, ?, ?, 'active', NOW())",
            [$userId, $code, $rate]
        );

        Response::success(['message' => 'Affiliate angelegt.', 'id' => $this->db->lastInsertId()], 201);
    }

    /** GET /superadmin/affiliates/reward-settings */
    public function superadminRewardSettings(): void
    {
        $keys = ['affiliate_credit_reward_signup', 'affiliate_credit_reward_purchase', 'affiliate_credit_reward_active'];
        $rows = $this->db->query(
            "SELECT `key`, value FROM platform_settings WHERE `key` IN ('" . implode("','", $keys) . "')"
        );
        $settings = [];
        foreach ($rows as $r) { $settings[$r->key] = $r->value; }

        Response::success([
            'reward_signup'   => (int) ($settings['affiliate_credit_reward_signup'] ?? 0),
            'reward_purchase' => (int) ($settings['affiliate_credit_reward_purchase'] ?? 0),
            'reward_active'   => (int) ($settings['affiliate_credit_reward_active'] ?? 1),
        ]);
    }

    /** PATCH /superadmin/affiliates/reward-settings */
    public function superadminUpdateRewardSettings(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $map = [
            'reward_signup'   => 'affiliate_credit_reward_signup',
            'reward_purchase' => 'affiliate_credit_reward_purchase',
            'reward_active'   => 'affiliate_credit_reward_active',
        ];

        foreach ($map as $field => $key) {
            if (isset($data[$field])) {
                $val = (string) (int) $data[$field];
                $exists = $this->db->query("SELECT id FROM platform_settings WHERE `key` = ?", [$key]);
                if (!empty($exists)) {
                    $this->db->query("UPDATE platform_settings SET value = ? WHERE `key` = ?", [$val, $key]);
                } else {
                    $this->db->query("INSERT INTO platform_settings (`key`, value) VALUES (?, ?)", [$key, $val]);
                }
            }
        }

        Response::success(['message' => 'Reward-Einstellungen gespeichert.']);
    }

    public function superadminCreateAsset(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $title = $data['title'] ?? ''; $fileUrl = $data['file_url'] ?? '';
        if (!$title || !$fileUrl) { Response::error('title und file_url erforderlich.', 422); return; }

        $validCats = ['banner', 'email_text', 'social_post', 'video', 'pdf', 'other'];
        $category = $data['category'] ?? 'banner';
        if (!in_array($category, $validCats)) { Response::error('Ungültige Kategorie.', 422); return; }

        $this->db->query(
            "INSERT INTO affiliate_assets (title, category, file_url, dimensions, file_type, language, status)
             VALUES (?, ?, ?, ?, ?, ?, 'active')",
            [$title, $category, $fileUrl, $data['dimensions'] ?? null, $data['file_type'] ?? 'image', $data['language'] ?? 'de']
        );
        Response::success(['message' => 'Asset erstellt.', 'id' => $this->db->lastInsertId()], 201);
    }

    public function superadminTopAffiliates(): void
    {
        $limit = min(50, max(5, (int) ($_GET['limit'] ?? 20)));
        $top = $this->db->query(
            "SELECT a.id, a.promo_code, a.total_clicks, a.total_sales, a.total_earnings,
                    a.commission_rate, a.status, u.email, u.first_name, u.last_name
             FROM affiliates a JOIN users u ON u.id = a.user_id
             WHERE a.status = 'active' ORDER BY a.total_earnings DESC LIMIT {$limit}"
        );
        Response::success(['top_affiliates' => $top]);
    }
}
