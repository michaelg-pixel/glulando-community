<?php
/**
 * glulando.de — Push Register Controller v1.3
 * v1.3: FIX — Push-Consent in consent_log tracken (fehlte bisher)
 * v1.2: DSGVO — ai_profiling Consent in consent_log tracken
 * v1.1: FIX — Membership anlegen bei Push-Registrierung
 * v1.0: Lightweight push-only registration
 */

namespace Glulando\Controllers;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ReferralFraudService;

class PushRegisterController
{
    private Database $db;
    private Auth $auth;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->auth = new Auth();
    }

    /**
     * POST /api/v1/push/register
     * Body: { first_name, last_name?, ref_code?, ai_consent?, ai_consent_text? }
     * Returns: JWT token for push subscription
     */
    public function register(array $params = []): void
    {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $firstName = trim($input['first_name'] ?? '');
        $lastName  = trim($input['last_name'] ?? '');
        $refCode   = trim($input['ref_code'] ?? '');
        $aiConsent = !empty($input['ai_consent']);
        $aiConsentText = trim($input['ai_consent_text'] ?? '');

        if (empty($firstName)) {
            Response::error('Name ist erforderlich', 422);
        }

        $name = trim($firstName . ' ' . $lastName);

        // Resolve tenant from host
        $host = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $webapp = $this->auth->resolveTenant($host);
        if (!$webapp) Response::error('WebApp nicht gefunden', 404);

        // Auto-generated placeholder email (unique, clearly identifiable)
        $uid = substr(md5(microtime(true) . random_bytes(8)), 0, 12);
        $placeholderEmail = "push_{$uid}@subscriber.glulando.de";

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        // Create minimal user
        $userId = $this->db->insert(
            "INSERT INTO users (tenant_id, email, password, name, first_name, last_name, role, access_level, status, signup_source_type, registration_ip, email_verified_at, created_at)
             VALUES (?, ?, NULL, ?, ?, ?, 'free', 'free', 'active', 'direct', ?, NOW(), NOW())",
            [$webapp->tenant_id, $placeholderEmail, $name, $firstName, $lastName, $ip]
        );

        // v1.1: Community-Mitgliedschaft anlegen
        $this->db->insert(
            "INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())",
            [$userId, $webapp->id]
        );
        $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$webapp->id]);

        // DSGVO Consent-Logging
        $this->logConsent($userId, $webapp->tenant_id, 'tos', $ip, $ua);
        $this->logConsent($userId, $webapp->tenant_id, 'datenschutz', $ip, $ua);
        // v1.3: Push-Consent immer loggen bei Push-Registrierung
        $this->logConsent($userId, $webapp->tenant_id, 'push', $ip, $ua);

        if ($aiConsent) {
            $this->logConsent($userId, $webapp->tenant_id, 'ai_profiling', $ip, $ua);
        }

        // Track affiliate if ref_code provided
        if ($refCode) {
            $this->trackRef($userId, $webapp->id, $refCode);
        }

        // Intent profile
        $this->db->insert(
            "INSERT INTO user_intent_profiles (user_id, intent, detected_via) VALUES (?, 'explorer', 'push_register')",
            [$userId]
        );

        // Create JWT for push subscription call
        $user = $this->auth->getUserById($userId);
        $accessToken = $this->auth->createAccessToken($user);

        Response::success([
            'user_id'      => $userId,
            'access_token' => $accessToken,
            'name'         => $name,
        ], 'Push-Registrierung erfolgreich', 201);
    }

    private function logConsent(int $userId, int $tenantId, string $type, string $ip, string $ua): void
    {
        try {
            $this->db->insert(
                "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent, created_at) VALUES (?, ?, ?, '1.0', 'accepted', ?, ?, NOW())",
                [$userId, $tenantId, $type, $ip, $ua]
            );
        } catch (\Exception $e) {
            error_log("[PushReg] Consent log failed for {$type}: " . $e->getMessage());
        }
    }

    private function trackRef(int $userId, int $webappId, string $promoCode): void
    {
        try {
            $affiliate = $this->db->query(
                "SELECT id, webapp_id FROM affiliates WHERE promo_code = ? AND status = 'active'",
                [$promoCode]
            );
            if (empty($affiliate)) return;

            $affiliateId = (int) $affiliate[0]->id;
            $affWebappId = $affiliate[0]->webapp_id ? (int) $affiliate[0]->webapp_id : null;
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';

            $this->db->execute(
                "UPDATE users SET referred_by_affiliate_id = ?, registration_ip = ? WHERE id = ?",
                [$affiliateId, $ip, $userId]
            );

            if ($affWebappId) {
                try {
                    $fraud = new ReferralFraudService();
                    $fraud->processJoinReferral($userId, $affiliateId, $affWebappId);
                } catch (\Exception $e) {
                    error_log("[PushReg] Fraud check failed: " . $e->getMessage());
                }
            }
        } catch (\Exception $e) {
            error_log("[PushReg] Referral tracking failed: " . $e->getMessage());
        }
    }
}
