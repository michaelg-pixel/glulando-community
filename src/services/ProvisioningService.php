<?php
/**
 * ProvisioningService v2.2 — Lite Auto-Provisioning Worker (Plan §5)
 *
 * v2.2 (2026-05-08): community_ai_config beim Provisioning mit
 *       enabled=1, auto_reply_mode='questions', fake_members_enabled=1.
 *       Vorher griffen DB-Defaults (enabled=0) -> KI antwortete bei
 *       neuen Communities NIE auf Member-Kommentare/Mentions.
 *
 * v2.1: PRICING-PIVOT — 599 EUR Lifetime statt 97 EUR/Monat (Launch-Woche + Upsells).
 *       tenants.plan_billing='lifetime', monthly_price_eur=0
 *       webapps.billing_type='lifetime', billing_price=599.00
 *       member_limit auf 1000 erhoeht (mehr Headroom fuer Lifetime-Kaeufer)
 *
 * v2.0:
 *  - Email-Match-Check, Wave-Seat-Limit
 *  - community_ai_config wird beim Provisioning angelegt
 *  - RESERVED_SUBDOMAINS public const (DRY mit SetupController)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ProvisioningService
{
    public const RESERVED_SUBDOMAINS = [
        'www','app','api','admin','community','mail','blog','support','help',
        'docs','status','setup','login','register','onboarding','superadmin',
        'static','cdn','assets','public','private','test','staging','dev',
    ];

    private const DEFAULT_MAX_ACTIVE_TENANTS = 100;
    private const LITE_LIFETIME_PRICE = 599.00; // v2.1: Launch-Preis

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Token gegen pending_purchases pruefen.
     */
    public function validateToken(string $token): ?object
    {
        if (!$token || strlen($token) < 8) return null;
        $row = $this->db->queryOne(
            "SELECT * FROM pending_purchases
             WHERE setup_token = ?
               AND used_at IS NULL
               AND (expires_at IS NULL OR expires_at > NOW())
             LIMIT 1",
            [$token]
        );
        return $row ?: null;
    }

    /**
     * Hauptmethode — startet Provisioning, gibt Job-UUID zurueck.
     */
    public function provision(object $pendingPurchase, array $form): array
    {
        $email     = strtolower(trim($form['email'] ?? ''));
        $name      = trim($form['name'] ?? '');
        $password  = $form['password'] ?? '';
        $niche     = trim($form['niche'] ?? '');
        $ds24Id    = strtolower(trim($form['ds24_id'] ?? ''));
        $subdomain = strtolower(trim($form['subdomain'] ?? ''));

        // Validierung
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))           throw new \RuntimeException("Ung\u{00FC}ltige E-Mail.");
        if (strlen($name) < 2)                                    throw new \RuntimeException('Name fehlt.');
        if (strlen($password) < 8)                                throw new \RuntimeException('Passwort zu kurz (min. 8 Zeichen).');
        if (strlen($niche) < 2)                                   throw new \RuntimeException('Nische fehlt.');
        if (!preg_match('/^[a-z0-9_\-]{3,40}$/', $ds24Id))        throw new \RuntimeException("Ung\u{00FC}ltige Digistore24-ID.");
        if (!preg_match('/^[a-z0-9\-]{3,32}$/', $subdomain))      throw new \RuntimeException("Ung\u{00FC}ltige Subdomain.");
        if (in_array($subdomain, self::RESERVED_SUBDOMAINS, true)) throw new \RuntimeException('Subdomain ist reserviert.');

        // Email-Match (form-email muss zur DS24-Buyer-Email passen)
        $purchaseEmail = strtolower(trim($pendingPurchase->buyer_email ?? ''));
        if ($purchaseEmail && $email !== $purchaseEmail) {
            throw new \RuntimeException(
                "Die E-Mail-Adresse muss mit der bei Digistore24 verwendeten \u{00FC}bereinstimmen (" .
                substr($purchaseEmail, 0, 3) . '***).'
            );
        }

        // Wave-Seat-Limit
        $maxTenants = $this->getMaxActiveTenants();
        $activeCount = (int)($this->db->queryOne(
            "SELECT COUNT(*) AS c FROM tenants WHERE status = 'active'"
        )->c ?? 0);
        if ($activeCount >= $maxTenants) {
            throw new \RuntimeException(
                "Aktuell sind alle Pl\u{00E4}tze dieser Wave belegt. Bitte sp\u{00E4}ter erneut versuchen oder Support kontaktieren."
            );
        }

        // Existenz-Checks
        if ($this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$subdomain])) {
            throw new \RuntimeException('Subdomain ist bereits vergeben.');
        }
        if ($this->db->queryOne("SELECT id FROM users WHERE email = ?", [$email])) {
            throw new \RuntimeException('Diese E-Mail ist bereits registriert.');
        }

        // Job anlegen
        $jobUuid = $this->uuid();
        $jobId = $this->db->insert(
            "INSERT INTO provisioning_jobs
                (job_uuid, pending_purchase_id, email, niche, ds24_id, subdomain, status, current_step)
             VALUES (?, ?, ?, ?, ?, ?, 'in_progress', 'db')",
            [$jobUuid, $pendingPurchase->id, $email, $niche, $ds24Id, $subdomain]
        );

        try {
            [$tenantId, $webappId, $userId] = $this->createTenantWebappUser(
                $name, $email, $password, $niche, $ds24Id, $subdomain, $pendingPurchase
            );

            $this->createCommunityAiConfig($webappId);

            $this->db->execute(
                "UPDATE pending_purchases SET used_at = NOW() WHERE id = ?",
                [$pendingPurchase->id]
            );

            $completed = ['db', 'branding', 'experts', 'affiliate', 'posts'];
            $redirectUrl = "https://{$subdomain}.glulando.de/login?email=" . rawurlencode($email);

            $this->db->execute(
                "UPDATE provisioning_jobs
                 SET user_id = ?, tenant_id = ?, webapp_id = ?,
                     status = 'done', current_step = NULL,
                     completed_steps = ?, redirect_url = ?
                 WHERE id = ?",
                [$userId, $tenantId, $webappId, json_encode($completed), $redirectUrl, $jobId]
            );

            return ['job_uuid' => $jobUuid];

        } catch (\Throwable $e) {
            $this->db->execute(
                "UPDATE provisioning_jobs SET status = 'error', error_message = ? WHERE id = ?",
                [substr($e->getMessage(), 0, 500), $jobId]
            );
            throw $e;
        }
    }

    public function getJobStatus(string $jobUuid): ?array
    {
        $job = $this->db->queryOne(
            "SELECT job_uuid, status, current_step, completed_steps, error_message, redirect_url
             FROM provisioning_jobs WHERE job_uuid = ?",
            [$jobUuid]
        );
        if (!$job) return null;

        return [
            'job_uuid'     => $job->job_uuid,
            'status'       => $job->status,
            'current'      => $job->current_step,
            'completed'    => $job->completed_steps ? json_decode($job->completed_steps, true) : [],
            'error'        => $job->error_message,
            'redirect_url' => $job->redirect_url,
        ];
    }

    private function createTenantWebappUser(
        string $name, string $email, string $password, string $niche,
        string $ds24Id, string $subdomain, object $pendingPurchase
    ): array {
        $this->db->beginTransaction();
        try {
            $tenantId = $this->db->insert(
                "INSERT INTO tenants
                    (name, subdomain, plan, plan_billing, member_limit, monthly_price_eur,
                     subscription_status, status, ds24_affiliate_id,
                     digistore_order_id, digistore_product_id, tos_accepted_at)
                 VALUES (?, ?, 'starter', 'lifetime', 1000, 0.00,
                         'active', 'active', ?, ?, ?, NOW())",
                [
                    $name . "'s Community",
                    $subdomain,
                    $ds24Id,
                    $pendingPurchase->digistore_order_id,
                    $pendingPurchase->digistore_product_id,
                ]
            );

            $webappId = $this->db->insert(
                "INSERT INTO webapps
                    (tenant_id, name, subdomain, niche, language, status,
                     join_type, visibility, billing_plan, billing_type, billing_price,
                     digistore_order_id, signup_source, primary_color)
                 VALUES (?, ?, ?, ?, 'de', 'active',
                         'free', 'public', 'starter', 'lifetime', ?,
                         ?, 'lite_signup', '#1E40AF')",
                [
                    $tenantId,
                    $name . "'s Community",
                    $subdomain,
                    $niche,
                    self::LITE_LIFETIME_PRICE,
                    $pendingPurchase->digistore_order_id,
                ]
            );

            $nameParts = explode(' ', $name, 2);
            $firstName = $nameParts[0] ?? '';
            $lastName  = $nameParts[1] ?? '';

            $hashed = password_hash($password, PASSWORD_BCRYPT);
            $userId = $this->db->insert(
                "INSERT INTO users
                    (tenant_id, email, password, name, first_name, last_name,
                     role, access_level, status, email_verified_at,
                     onboarding_completed, tos_accepted_at, signup_source_type,
                     signup_webapp_id, active_webapp_id, registration_ip,
                     referral_digistore_id)
                 VALUES (?, ?, ?, ?, ?, ?,
                         'admin', 'premium', 'active', NOW(),
                         0, NOW(), 'direct',
                         ?, ?, ?, ?)",
                [
                    $tenantId, $email, $hashed, $name, $firstName, $lastName,
                    $webappId, $webappId,
                    $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? null,
                    $ds24Id,
                ]
            );

            $this->db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);

            $this->db->commit();
            return [$tenantId, $webappId, $userId];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * v2.2: Lite-Defaults inklusive KI-Reply-System.
     * - enabled=1 + auto_reply_mode='questions' -> Coach antwortet auf Fragen
     * - fake_members_enabled=1 -> Experten reagieren auf @-Mentions
     * - Auto-Post Mo/Mi/Fr 9:00-20:00, 3 Posts/Woche
     */
    private function createCommunityAiConfig(int $webappId): void
    {
        $this->db->execute(
            "INSERT INTO community_ai_config
                (webapp_id, enabled, auto_reply_mode, auto_comment,
                 fake_members_enabled, recommend_products, use_rag,
                 autopost_enabled, autopost_mode, autopost_frequency,
                 autopost_days, autopost_time, autopost_time_end,
                 autopost_campaign_type, autopost_comment_enabled, autopost_comment_count,
                 autopost_comment_delay_min, autopost_comment_delay_max, autopost_comment_style)
             VALUES (?, 1, 'questions', 1,
                     1, 1, 1,
                     1, 'both', 3,
                     '1,3,5', '09:00', '20:00',
                     'mixed', 1, 2, 5, 30, 'mixed')
             ON DUPLICATE KEY UPDATE
                enabled = 1,
                auto_reply_mode = IF(auto_reply_mode = 'off', 'questions', auto_reply_mode),
                fake_members_enabled = 1",
            [$webappId]
        );
    }

    private function getMaxActiveTenants(): int
    {
        $row = $this->db->queryOne(
            "SELECT `value` FROM platform_settings WHERE `key` = 'lite_max_active_tenants' LIMIT 1"
        );
        if ($row && is_numeric($row->value)) {
            return max(1, (int)$row->value);
        }
        return self::DEFAULT_MAX_ACTIVE_TENANTS;
    }

    private function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
