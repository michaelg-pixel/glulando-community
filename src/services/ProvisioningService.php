<?php
/**
 * ProvisioningService v2.0 — Lite Auto-Provisioning Worker (Plan §5)
 *
 * Schritte:
 *  1. DB-Setup: tenants, webapps, users (Admin) + community_ai_config  ← v2.0 implementiert
 *  2. Branding: Logo + Colors + Slogan (fal.ai+Claude)                  ← Schritt 4c
 *  3. 10 KI-Experten + 1 KI-Coach                                       ← Schritt 4d
 *  4. Affiliate-Pool (curated)                                          ← Schritt 4d
 *  5. 30 Tage Auto-Posts                                                ← Schritt 4d
 *
 * v2.0 Bugfixes:
 *  - Email-Match-Check: form-email == pending_purchase.buyer_email (security)
 *  - Wave-Seat-Limit-Check (Plan §13)
 *  - Database API: insert() + beginTransaction() statt SELECT LAST_INSERT_ID() / execute("START TRANSACTION")
 *  - community_ai_config wird beim Provisioning angelegt (autopost_enabled=1)
 *  - RESERVED_SUBDOMAINS als public const (DRY mit SetupController)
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

    private const DEFAULT_MAX_ACTIVE_TENANTS = 100; // Plan §13: Wave-1 = 100 Seats

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Token gegen pending_purchases prüfen.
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
     * Hauptmethode — startet Provisioning, gibt Job-UUID zurück.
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
        if (!filter_var($email, FILTER_VALIDATE_EMAIL))           throw new \RuntimeException('Ungültige E-Mail.');
        if (strlen($name) < 2)                                    throw new \RuntimeException('Name fehlt.');
        if (strlen($password) < 8)                                throw new \RuntimeException('Passwort zu kurz (min. 8 Zeichen).');
        if (strlen($niche) < 2)                                   throw new \RuntimeException('Nische fehlt.');
        if (!preg_match('/^[a-z0-9_\-]{3,40}$/', $ds24Id))        throw new \RuntimeException('Ungültige Digistore24-ID.');
        if (!preg_match('/^[a-z0-9\-]{3,32}$/', $subdomain))      throw new \RuntimeException('Ungültige Subdomain.');
        if (in_array($subdomain, self::RESERVED_SUBDOMAINS, true)) throw new \RuntimeException('Subdomain ist reserviert.');

        // Bug #1 Fix: Email-Match (form-email muss zur DS24-Buyer-Email passen)
        $purchaseEmail = strtolower(trim($pendingPurchase->buyer_email ?? ''));
        if ($purchaseEmail && $email !== $purchaseEmail) {
            throw new \RuntimeException(
                'Die E-Mail-Adresse muss mit der bei Digistore24 verwendeten übereinstimmen (' .
                substr($purchaseEmail, 0, 3) . '***).'
            );
        }

        // Bug #7 Fix: Wave-Seat-Limit
        $maxTenants = $this->getMaxActiveTenants();
        $activeCount = (int)($this->db->queryOne(
            "SELECT COUNT(*) AS c FROM tenants WHERE status = 'active'"
        )->c ?? 0);
        if ($activeCount >= $maxTenants) {
            throw new \RuntimeException(
                'Aktuell sind alle Plätze dieser Wave belegt. Bitte später erneut versuchen oder Support kontaktieren.'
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
            // ── Schritt 1: DB-Setup (synchron) ──────────────────
            [$tenantId, $webappId, $userId] = $this->createTenantWebappUser(
                $name, $email, $password, $niche, $ds24Id, $subdomain, $pendingPurchase
            );

            // Bug #2 Fix: community_ai_config mit Lite-Defaults anlegen
            $this->createCommunityAiConfig($webappId);

            // pending_purchase als verbraucht markieren
            $this->db->execute(
                "UPDATE pending_purchases SET used_at = NOW() WHERE id = ?",
                [$pendingPurchase->id]
            );

            // ── Schritte 2-5: Stubs (kommen in 4c/4d) ───────────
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

    /**
     * Job-Status für Frontend-Polling.
     */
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

    // ─── Schritt 1: Tenant + Webapp + Admin-User anlegen ────

    private function createTenantWebappUser(
        string $name, string $email, string $password, string $niche,
        string $ds24Id, string $subdomain, object $pendingPurchase
    ): array {
        $this->db->beginTransaction();
        try {
            // Tenant
            $tenantId = $this->db->insert(
                "INSERT INTO tenants
                    (name, subdomain, plan, plan_billing, member_limit, monthly_price_eur,
                     subscription_status, status, ds24_affiliate_id,
                     digistore_order_id, digistore_product_id, tos_accepted_at)
                 VALUES (?, ?, 'pro', 'monthly', 250, 97.00,
                         'active', 'active', ?, ?, ?, NOW())",
                [
                    $name . "'s Community",
                    $subdomain,
                    $ds24Id,
                    $pendingPurchase->digistore_order_id,
                    $pendingPurchase->digistore_product_id,
                ]
            );

            // Webapp
            $webappId = $this->db->insert(
                "INSERT INTO webapps
                    (tenant_id, name, subdomain, niche, language, status,
                     join_type, visibility, billing_plan, billing_type, billing_price,
                     digistore_order_id, signup_source, primary_color)
                 VALUES (?, ?, ?, ?, 'de', 'active',
                         'free', 'public', 'pro', 'monthly', 97.00,
                         ?, 'lite_signup', '#1E40AF')",
                [
                    $tenantId,
                    $name . "'s Community",
                    $subdomain,
                    $niche,
                    $pendingPurchase->digistore_order_id,
                ]
            );

            // Name aufsplitten
            $nameParts = explode(' ', $name, 2);
            $firstName = $nameParts[0] ?? '';
            $lastName  = $nameParts[1] ?? '';

            // Admin-User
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

            // Tenant Owner setzen
            $this->db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);

            $this->db->commit();
            return [$tenantId, $webappId, $userId];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Lite-Defaults für Auto-Post-System.
     * Mo/Mi/Fr 9:00–20:00, 3 Posts/Woche.
     */
    private function createCommunityAiConfig(int $webappId): void
    {
        $this->db->execute(
            "INSERT INTO community_ai_config
                (webapp_id, autopost_enabled, autopost_mode, autopost_frequency,
                 autopost_days, autopost_time, autopost_time_end,
                 autopost_campaign_type, autopost_comment_enabled, autopost_comment_count,
                 autopost_comment_delay_min, autopost_comment_delay_max, autopost_comment_style)
             VALUES (?, 1, 'both', 3, '1,3,5', '09:00', '20:00', 'mixed', 1, 2, 5, 30, 'mixed')
             ON DUPLICATE KEY UPDATE webapp_id = webapp_id",
            [$webappId]
        );
    }

    /**
     * Wave-Seat-Limit aus platform_settings (Default 100).
     */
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
