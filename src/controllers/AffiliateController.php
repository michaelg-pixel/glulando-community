<?php
/**
 * glulando.de — Affiliate Controller v5
 * v5: trackClick() redirected zur Tenant-Subdomain /register?ref={code}
 *     statt static auf glulando.de. Cookie bleibt zusaetzlich gesetzt fuer
 *     Cross-Subdomain-Fallback. Affiliates ohne webapp_id fallen auf
 *     Hostname-Detection oder platform_settings.affiliate_landing_url zurueck.
 * v4: Credits statt €-Provisionen, credits_earned in Stats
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

    public function dashboard(): void
    {
        $userId = $GLOBALS['user_id'];
        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ?", [$userId]);
        if (empty($affiliate)) { Response::success(['enrolled' => false, 'message' => 'Du bist noch kein Affiliate.']); return; }
        $a = $affiliate[0];
        $conversions = $this->db->query("SELECT product_id, sale_amount, commission_amount, status, created_at FROM affiliate_conversions WHERE affiliate_id = ? ORDER BY created_at DESC LIMIT 10", [$a->id]);
        Response::success([
            'enrolled' => true, 'promo_code' => $a->promo_code,
            'total_clicks' => (int) $a->total_clicks, 'total_sales' => (int) $a->total_sales,
            'credits_earned' => (int) $a->credits_earned, 'status' => $a->status,
            'recent_conversions' => $conversions,
            'links' => ['direct' => "https://glulando.de/ref/{$a->promo_code}"],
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
            $promoCode = $baseName . rand(1000, 9999); $attempts++;
        }
        $this->db->query("INSERT INTO affiliates (user_id, promo_code, status, approved_at) VALUES (?, ?, 'active', NOW())", [$userId, $promoCode]);
        Response::success(['affiliate_id' => $this->db->lastInsertId(), 'promo_code' => $promoCode, 'links' => ['direct' => "https://glulando.de/ref/{$promoCode}"], 'message' => 'Du bist jetzt Affiliate!'], 201);
    }

    public function updateSettings(): void
    {
        $userId = $GLOBALS['user_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ?", [$userId]);
        if (empty($affiliate)) { Response::error('Nicht als Affiliate registriert.', 404); return; }
        if (!isset($data['digistore_vendor_id'])) { Response::error('Keine \u{00c4}nderungen.', 422); return; }
        $this->db->query("UPDATE affiliates SET digistore_vendor_id = ? WHERE user_id = ?", [$data['digistore_vendor_id'], $userId]);
        Response::success(['message' => 'Einstellungen aktualisiert.']);
    }

    public function generateLinks(): void
    {
        $userId = $GLOBALS['user_id'];
        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ?", [$userId]);
        if (empty($affiliate)) { Response::error('Nicht als Affiliate registriert.', 404); return; }
        $a = $affiliate[0];
        Response::success(['links' => ['direct' => "https://glulando.de/ref/{$a->promo_code}"], 'promo_code' => $a->promo_code]);
    }

    public function assets(): void
    {
        $assets = $this->db->query("SELECT id, title, category, file_url, dimensions, file_type, language, created_at FROM affiliate_assets WHERE status = 'active' ORDER BY category ASC, created_at DESC");
        $grouped = []; foreach ($assets as $a) { $grouped[$a->category][] = $a; }
        Response::success(['assets' => $grouped]);
    }

    /**
     * v5: Tenant-aware Redirect.
     *   1. Affiliate hat webapp_id  -> https://{subdomain}.glulando.de/register?ref={code}
     *   2. sonst Host ist Subdomain -> aktuelle Subdomain /register?ref={code}
     *   3. sonst Fallback           -> platform_settings.affiliate_landing_url || glulando.de
     * Cookie gl_ref bleibt fuer Cross-Subdomain Tracking gesetzt.
     */
    public function trackClick(string $promoCode): void
    {
        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE promo_code = ? AND status = 'active'", [$promoCode]);
        if (empty($affiliate)) { header('Location: https://glulando.de'); exit; }
        $a = $affiliate[0];

        $this->db->query(
            "INSERT INTO affiliate_clicks (affiliate_id, promo_link, referer_url, ip_address, user_agent) VALUES (?, ?, ?, ?, ?)",
            [$a->id, "https://glulando.de/ref/{$promoCode}", $_SERVER['HTTP_REFERER'] ?? '', $_SERVER['REMOTE_ADDR'] ?? '', substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500)]
        );
        $this->db->query("UPDATE affiliates SET total_clicks = total_clicks + 1 WHERE id = ?", [$a->id]);
        setcookie('gl_ref', $promoCode, time() + (30 * 86400), '/', '.glulando.de', true, true);

        $target = null;
        if (!empty($a->webapp_id)) {
            $wa = $this->db->query("SELECT subdomain FROM webapps WHERE id = ? AND status = 'active'", [$a->webapp_id]);
            if (!empty($wa) && !empty($wa[0]->subdomain)) {
                $target = "https://{$wa[0]->subdomain}.glulando.de/register?ref=" . urlencode($promoCode);
            }
        }
        if (!$target) {
            $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
            if (preg_match('/^([a-z0-9][a-z0-9-]*)\.glulando\.de$/i', $host, $m) && $m[1] !== 'www') {
                $target = "https://{$host}/register?ref=" . urlencode($promoCode);
            } else {
                $landing = $this->db->query("SELECT value FROM platform_settings WHERE `key` = 'affiliate_landing_url'");
                $target = $landing[0]->value ?? 'https://glulando.de';
            }
        }
        header("Location: " . $target);
        exit;
    }

    // \u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550
    // SUPERADMIN
    // \u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550\u2550

    public function superadminIndex(): void
    {
        $status = $_GET['status'] ?? null;
        $page = max(1, (int) ($_GET['page'] ?? 1)); $limit = 50; $offset = ($page - 1) * $limit;
        $where = ""; $params = [];
        if ($status && in_array($status, ['active', 'inactive', 'suspended'])) { $where = "WHERE a.status = ?"; $params[] = $status; }
        $affiliates = $this->db->query("SELECT a.*, u.email, u.first_name, u.last_name FROM affiliates a JOIN users u ON u.id = a.user_id {$where} ORDER BY a.credits_earned DESC, a.created_at DESC LIMIT {$limit} OFFSET {$offset}", $params);
        $total = $this->db->query("SELECT COUNT(*) as cnt FROM affiliates a {$where}", $params);
        $stats = $this->db->query("SELECT COUNT(*) as total_affiliates, SUM(total_clicks) as total_clicks, SUM(total_sales) as total_sales, SUM(credits_earned) as total_credits_earned, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active FROM affiliates");
        Response::success(['affiliates' => $affiliates, 'stats' => $stats[0] ?? null, 'pagination' => ['page' => $page, 'limit' => $limit, 'total' => (int) ($total[0]->cnt ?? 0)]]);
    }

    public function superadminUpdate(array $params = []): void
    {
        $id = $params['id'] ?? 0;
        $data = json_decode(file_get_contents('php://input'), true);
        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE id = ?", [$id]);
        if (empty($affiliate)) { Response::error('Affiliate nicht gefunden.', 404); return; }
        $updates = []; $p = [];
        if (isset($data['status']) && in_array($data['status'], ['active', 'inactive', 'suspended'])) { $updates[] = "status = ?"; $p[] = $data['status']; }
        if (empty($updates)) { Response::error('Keine \u{00c4}nderungen.', 422); return; }
        $p[] = $id;
        $this->db->query("UPDATE affiliates SET " . implode(', ', $updates) . " WHERE id = ?", $p);
        Response::success(['message' => 'Affiliate aktualisiert.']);
    }

    public function superadminCreate(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $email = trim($data['email'] ?? ''); $code = strtoupper(trim($data['promo_code'] ?? ''));
        if (!$email || !$code) { Response::error('E-Mail und Code erforderlich.', 422); return; }
        $user = $this->db->query("SELECT id FROM users WHERE email = ?", [$email]);
        if (empty($user)) { Response::error("User '{$email}' nicht gefunden.", 404); return; }
        $userId = $user[0]->id;
        $exists = $this->db->query("SELECT id FROM affiliates WHERE user_id = ?", [$userId]);
        if (!empty($exists)) { Response::error('User ist bereits Affiliate.', 409); return; }
        $codeExists = $this->db->query("SELECT id FROM affiliates WHERE promo_code = ?", [$code]);
        if (!empty($codeExists)) { Response::error("Code '{$code}' vergeben.", 409); return; }
        $this->db->query("INSERT INTO affiliates (user_id, promo_code, status, approved_at) VALUES (?, ?, 'active', NOW())", [$userId, $code]);
        Response::success(['message' => 'Affiliate angelegt.', 'id' => $this->db->lastInsertId()], 201);
    }

    public function superadminRewardSettings(): void
    {
        $keys = ['affiliate_credit_reward_signup', 'affiliate_credit_reward_purchase', 'affiliate_credit_reward_active'];
        $rows = $this->db->query("SELECT `key`, value FROM platform_settings WHERE `key` IN ('" . implode("','", $keys) . "')");
        $s = []; foreach ($rows as $r) { $s[$r->key] = $r->value; }
        Response::success(['reward_purchase' => (int) ($s['affiliate_credit_reward_purchase'] ?? 0), 'reward_active' => (int) ($s['affiliate_credit_reward_active'] ?? 1)]);
    }

    public function superadminUpdateRewardSettings(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $map = ['reward_purchase' => 'affiliate_credit_reward_purchase', 'reward_active' => 'affiliate_credit_reward_active'];
        foreach ($map as $field => $key) {
            if (isset($data[$field])) {
                $val = (string) (int) $data[$field];
                $exists = $this->db->query("SELECT id FROM platform_settings WHERE `key` = ?", [$key]);
                if (!empty($exists)) { $this->db->query("UPDATE platform_settings SET value = ? WHERE `key` = ?", [$val, $key]); }
                else { $this->db->query("INSERT INTO platform_settings (`key`, value) VALUES (?, ?)", [$key, $val]); }
            }
        }
        Response::success(['message' => 'Reward-Einstellungen gespeichert.']);
    }

    public function superadminFraudStats(): void
    {
        $stats = $this->db->query(
            "SELECT COUNT(*) as total_rewards, SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) as blocked,
                    SUM(CASE WHEN status = 'pending_review' THEN 1 ELSE 0 END) as pending_review,
                    SUM(ip_match) as ip_matches, ROUND(AVG(fraud_score), 1) as avg_score FROM affiliate_rewards"
        );
        $s = $stats[0] ?? null;
        Response::success([
            'total_rewards' => (int) ($s->total_rewards ?? 0), 'blocked' => (int) ($s->blocked ?? 0),
            'pending_review' => (int) ($s->pending_review ?? 0), 'ip_matches' => (int) ($s->ip_matches ?? 0),
            'avg_score' => (float) ($s->avg_score ?? 0),
        ]);
    }

    public function superadminCreateAsset(): void
    {
        $data = json_decode(file_get_contents('php://input'), true);
        $title = $data['title'] ?? ''; $fileUrl = $data['file_url'] ?? '';
        if (!$title || !$fileUrl) { Response::error('title und file_url erforderlich.', 422); return; }
        $validCats = ['banner', 'email_text', 'social_post', 'video', 'pdf', 'other'];
        $category = $data['category'] ?? 'banner';
        if (!in_array($category, $validCats)) { Response::error('Ung\u{00fc}ltige Kategorie.', 422); return; }
        $this->db->query("INSERT INTO affiliate_assets (title, category, file_url, dimensions, file_type, language, status) VALUES (?, ?, ?, ?, ?, ?, 'active')",
            [$title, $category, $fileUrl, $data['dimensions'] ?? null, $data['file_type'] ?? 'image', $data['language'] ?? 'de']);
        Response::success(['message' => 'Asset erstellt.', 'id' => $this->db->lastInsertId()], 201);
    }

    public function superadminTopAffiliates(): void
    {
        $limit = min(50, max(5, (int) ($_GET['limit'] ?? 20)));
        $top = $this->db->query("SELECT a.id, a.promo_code, a.total_clicks, a.total_sales, a.credits_earned, a.status, u.email, u.first_name, u.last_name FROM affiliates a JOIN users u ON u.id = a.user_id WHERE a.status = 'active' ORDER BY a.credits_earned DESC LIMIT {$limit}");
        Response::success(['top_affiliates' => $top]);
    }
}
