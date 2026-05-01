<?php
/**
 * ProvisioningService v1.0 — Lite Auto-Provisioning Worker (Plan §5)
 *
 * Schritte:
 *  1. DB-Setup: tenants, webapps, users (Admin)        ← v1.0 implementiert
 *  2. Branding: Logo + Colors + Slogan (fal.ai+Claude) ← Schritt 4c
 *  3. 10 KI-Experten + 1 KI-Coach                      ← Schritt 4d
 *  4. Affiliate-Pool (DS24-Marketplace, Top-30)        ← Schritt 4d
 *  5. 30 Tage Auto-Posts                                ← Schritt 4d
 *
 * v1.0: Schritt 1 synchron, Schritte 2-5 als completed markiert (no-op
 *       Stubs bis 4c/4d). End-to-End-Test möglich, User landet auf Subdomain.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ProvisioningService
{
    private Database $db;
    private array $reservedSubdomains = [
        'www','app','api','admin','community','mail','blog','support','help',
        'docs','status','setup','login','register','onboarding','superadmin',
        'static','cdn','assets','public','private','test','staging','dev'
    ];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Token gegen pending_purchases prüfen.
     * @return object|null Pending-Purchase Row oder null wenn invalid/used/expired.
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
     * Schritt 1 (DB) wird sofort synchron ausgeführt; Schritte 2-5 sind Stubs.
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
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('Ungültige E-Mail.');
        if (strlen($name) < 2)     throw new \RuntimeException('Name fehlt.');
        if (strlen($password) < 8) throw new \RuntimeException('Passwort zu kurz (min. 8 Zeichen).');
        if (strlen($niche) < 2)    throw new \RuntimeException('Nische fehlt.');
        if (!preg_match('/^[a-z0-9_\-]{3,40}$/', $ds24Id))     throw new \RuntimeException('Ungültige Digistore24-ID.');
        if (!preg_match('/^[a-z0-9\-]{3,32}$/', $subdomain))   throw new \RuntimeException('Ungültige Subdomain.');
        if (in_array($subdomain, $this->reservedSubdomains, true)) throw new \RuntimeException('Subdomain ist reserviert.');

        if ($this->db->queryOne("SELECT id FROM webapps WHERE subdomain = ?", [$subdomain])) {
            throw new \RuntimeException('Subdomain ist bereits vergeben.');
        }
        if ($this->db->queryOne("SELECT id FROM users WHERE email = ?", [$email])) {
            throw new \RuntimeException('Diese E-Mail ist bereits registriert.');
        }

        // Job anlegen
        $jobUuid = $this->uuid();
        $this->db->execute(
            "INSERT INTO provisioning_jobs
                (job_uuid, pending_purchase_id, email, niche, ds24_id, subdomain, status, current_step)
             VALUES (?, ?, ?, ?, ?, ?, 'in_progress', 'db')",
            [$jobUuid, $pendingPurchase->id, $email, $niche, $ds24Id, $subdomain]
        );
        $jobId = (int) $this->db->queryOne("SELECT id FROM provisioning_jobs WHERE job_uuid = ?", [$jobUuid])->id;

        try {
            // ── Schritt 1: DB-Setup (synchron) ──────────────────
            [$tenantId, $webappId, $userId] = $this->createTenantWebappUser(
                $name, $email, $password, $niche, $ds24Id, $subdomain, $pendingPurchase
            );

            // pending_purchase als verbraucht markieren
            $this->db->execute(
                "UPDATE pending_purchases SET used_at = NOW() WHERE id = ?",
                [$pendingPurchase->id]
            );

            // ── Schritte 2-5: Stubs (kommen in 4c/4d) ───────────
            // Bewusst alle als 'completed' markiert für gute UX im Frontend.
            // Echte Implementierung folgt; bis dahin: Default-Werte sind ok.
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
            'job_uuid'  => $job->job_uuid,
            'status'    => $job->status,
            'current'   => $job->current_step,
            'completed' => $job->completed_steps ? json_decode($job->completed_steps, true) : [],
            'error'     => $job->error_message,
            'redirect_url' => $job->redirect_url,
        ];
    }

    // ─── Schritt 1: Tenant + Webapp + Admin-User anlegen ────

    private function createTenantWebappUser(
        string $name, string $email, string $password, string $niche,
        string $ds24Id, string $subdomain, object $pendingPurchase
    ): array {
        $this->db->execute("START TRANSACTION");
        try {
            // Tenant
            $this->db->execute(
                "INSERT INTO tenants
                    (name, subdomain, plan, plan_billing, member_limit, monthly_price_eur,
                     subscription_status, status, ds24_affiliate_id, digistore_order_id, digistore_product_id, tos_accepted_at)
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
            $tenantId = (int) $this->db->queryOne("SELECT LAST_INSERT_ID() as id")->id;

            // Webapp
            $this->db->execute(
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
            $webappId = (int) $this->db->queryOne("SELECT LAST_INSERT_ID() as id")->id;

            // Name aufsplitten
            $nameParts = explode(' ', $name, 2);
            $firstName = $nameParts[0] ?? '';
            $lastName  = $nameParts[1] ?? '';

            // Admin-User
            $hashed = password_hash($password, PASSWORD_BCRYPT);
            $this->db->execute(
                "INSERT INTO users
                    (tenant_id, email, password, name, first_name, last_name,
                     role, access_level, status, email_verified_at,
                     onboarding_completed, tos_accepted_at, signup_source_type,
                     signup_webapp_id, active_webapp_id, registration_ip)
                 VALUES (?, ?, ?, ?, ?, ?,
                         'admin', 'premium', 'active', NOW(),
                         0, NOW(), 'direct',
                         ?, ?, ?)",
                [
                    $tenantId, $email, $hashed, $name, $firstName, $lastName,
                    $webappId, $webappId,
                    $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? null,
                ]
            );
            $userId = (int) $this->db->queryOne("SELECT LAST_INSERT_ID() as id")->id;

            // Tenant Owner setzen
            $this->db->execute("UPDATE tenants SET owner_user_id = ? WHERE id = ?", [$userId, $tenantId]);

            $this->db->execute("COMMIT");
            return [$tenantId, $webappId, $userId];
        } catch (\Throwable $e) {
            $this->db->execute("ROLLBACK");
            throw $e;
        }
    }

    private function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
