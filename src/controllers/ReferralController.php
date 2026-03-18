<?php
/**
 * glulando — ReferralController v1
 * Admin: Referral-Programm konfigurieren
 * Member: eigenen Referral-Link sehen + Stats
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ReferralController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN: Referral-Programm verwalten
    // ═══════════════════════════════════════════════════════════

    /** GET /admin/referral/settings */
    public function adminGetSettings(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ?", [$webappId]);
        $settings = $rs[0] ?? null;

        // Stats
        $stats = $this->db->query(
            "SELECT COUNT(*) as total_affiliates,
                    SUM(CASE WHEN a.status = 'active' THEN 1 ELSE 0 END) as active,
                    SUM(a.total_clicks) as total_clicks, SUM(a.credits_earned) as total_credits
             FROM affiliates a WHERE a.webapp_id = ?", [$webappId]
        );

        $rewardStats = $this->db->query(
            "SELECT COUNT(*) as total_rewards,
                    SUM(CASE WHEN status = 'granted' THEN credits_granted ELSE 0 END) as credits_granted,
                    SUM(CASE WHEN status = 'blocked' THEN 1 ELSE 0 END) as blocked
             FROM affiliate_rewards WHERE webapp_id = ?", [$webappId]
        );

        // Admin credit pool balance
        $pool = $this->db->query("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId]);

        Response::success([
            'settings' => $settings ? [
                'enabled' => (bool) $settings->enabled,
                'reward_credits' => (int) $settings->reward_credits,
                'reward_xp' => (int) $settings->reward_xp,
                'min_purchase_amount' => (float) $settings->min_purchase_amount,
                'max_rewards_per_day' => (int) $settings->max_rewards_per_day,
                'welcome_text' => $settings->welcome_text,
            ] : ['enabled' => false, 'reward_credits' => 10, 'reward_xp' => 50, 'min_purchase_amount' => 0, 'max_rewards_per_day' => 5, 'welcome_text' => null],
            'stats' => $stats[0] ?? null,
            'reward_stats' => $rewardStats[0] ?? null,
            'admin_credit_pool' => (int) ($pool[0]->balance ?? 0),
        ]);
    }

    /** PATCH /admin/referral/settings */
    public function adminUpdateSettings(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $data = json_decode(file_get_contents('php://input'), true);
        $enabled = isset($data['enabled']) ? (int) (bool) $data['enabled'] : 0;
        $credits = max(0, min(1000, (int) ($data['reward_credits'] ?? 10)));
        $xp = max(0, min(5000, (int) ($data['reward_xp'] ?? 50)));
        $minPurchase = max(0, (float) ($data['min_purchase_amount'] ?? 0));
        $maxPerDay = max(1, min(100, (int) ($data['max_rewards_per_day'] ?? 5)));
        $text = isset($data['welcome_text']) ? substr(trim($data['welcome_text']), 0, 500) : null;

        $exists = $this->db->query("SELECT webapp_id FROM referral_settings WHERE webapp_id = ?", [$webappId]);
        if (!empty($exists)) {
            $this->db->query(
                "UPDATE referral_settings SET enabled = ?, reward_credits = ?, reward_xp = ?, min_purchase_amount = ?, max_rewards_per_day = ?, welcome_text = ? WHERE webapp_id = ?",
                [$enabled, $credits, $xp, $minPurchase, $maxPerDay, $text, $webappId]
            );
        } else {
            $this->db->query(
                "INSERT INTO referral_settings (webapp_id, enabled, reward_credits, reward_xp, min_purchase_amount, max_rewards_per_day, welcome_text) VALUES (?, ?, ?, ?, ?, ?, ?)",
                [$webappId, $enabled, $credits, $xp, $minPurchase, $maxPerDay, $text]
            );
        }

        Response::success(['message' => 'Referral-Einstellungen gespeichert.']);
    }

    /** GET /admin/referral/members — alle Members mit Referral-Status */
    public function adminMembers(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        $tenantId = $this->db->query("SELECT tenant_id FROM webapps WHERE id = ?", [$webappId]);
        if (empty($tenantId)) { Response::error('Webapp nicht gefunden.', 404); return; }
        $tid = $tenantId[0]->tenant_id;

        $members = $this->db->query(
            "SELECT u.id, u.name, u.email, u.created_at, a.id as affiliate_id, a.promo_code, a.total_clicks, a.total_sales, a.credits_earned, a.status as aff_status
             FROM users u LEFT JOIN affiliates a ON a.user_id = u.id AND a.webapp_id = ?
             WHERE u.tenant_id = ? AND u.role IN ('free','member')
             ORDER BY a.credits_earned DESC, u.created_at DESC LIMIT 100",
            [$webappId, $tid]
        );

        Response::success(['members' => $members]);
    }

    // ═══════════════════════════════════════════════════════════
    // MEMBER: Eigener Referral-Link + Stats
    // ═══════════════════════════════════════════════════════════

    /** GET /referral/my — Member sieht seinen Referral-Link + Stats */
    public function memberDashboard(array $params = []): void
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); return; }
        $userId = $authUser->sub;
        $webappId = $GLOBALS['webapp_id'] ?? null;
        if (!$webappId) { Response::error('WebApp-Kontext fehlt.', 400); return; }

        // Check if referral program is enabled
        $rs = $this->db->query("SELECT * FROM referral_settings WHERE webapp_id = ? AND enabled = 1", [$webappId]);
        if (empty($rs)) { Response::success(['enabled' => false, 'message' => 'Das Referral-Programm ist noch nicht aktiviert.']); return; }
        $settings = $rs[0];

        // Get or create affiliate entry for this member
        $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);

        if (empty($affiliate)) {
            // Auto-create affiliate entry for member
            $user = $this->db->query("SELECT first_name, last_name FROM users WHERE id = ?", [$userId]);
            $baseName = strtolower(preg_replace('/[^a-z0-9]/', '', ($user[0]->first_name ?? '') . ($user[0]->last_name ?? '')));
            $promoCode = ($baseName ?: 'ref') . rand(100, 999);
            $attempts = 0;
            while ($attempts < 10) {
                $ex = $this->db->query("SELECT id FROM affiliates WHERE promo_code = ?", [$promoCode]);
                if (empty($ex)) break;
                $promoCode = $baseName . rand(1000, 9999); $attempts++;
            }
            $this->db->query(
                "INSERT INTO affiliates (user_id, webapp_id, promo_code, status) VALUES (?, ?, ?, 'active')",
                [$userId, $webappId, $promoCode]
            );
            $affiliate = $this->db->query("SELECT * FROM affiliates WHERE user_id = ? AND webapp_id = ?", [$userId, $webappId]);
        }

        $a = $affiliate[0];
        $webapp = $this->db->query("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        $subdomain = $webapp[0]->subdomain ?? 'glulando';
        $referralLink = "https://{$subdomain}.glulando.de/ref/{$a->promo_code}";

        // Recent rewards
        $rewards = $this->db->query(
            "SELECT ar.credits_granted, ar.status, ar.created_at, u.name as referred_name
             FROM affiliate_rewards ar LEFT JOIN users u ON u.id = ar.referred_user_id
             WHERE ar.affiliate_id = ? ORDER BY ar.created_at DESC LIMIT 10", [$a->id]
        );

        Response::success([
            'enabled' => true,
            'referral_link' => $referralLink,
            'promo_code' => $a->promo_code,
            'stats' => [
                'total_clicks' => (int) $a->total_clicks,
                'total_referrals' => (int) $a->total_sales,
                'credits_earned' => (int) $a->credits_earned,
            ],
            'reward_per_referral' => (int) $settings->reward_credits,
            'xp_per_referral' => (int) $settings->reward_xp,
            'welcome_text' => $settings->welcome_text,
            'recent_rewards' => $rewards,
        ]);
    }
}
