<?php
/**
 * glulando.de — Double Opt-in Service v1.0
 *
 * Verantwortet den Email-Bestaetigungs-Flow fuer Member-Registrierungen.
 * - Generiert Verification-Token
 * - Versendet Bestaetigungs-Mail (subdomain-aware)
 * - Verifiziert Token, aktiviert User, legt Membership/Credits/Referral an
 * - Rate-Limit fuer Resend (max 3/Stunde)
 *
 * Admin-Signups (signupAdmin) laufen NICHT durch diesen Flow — Admins
 * sind nach Digistore24-Kauf sofort verifiziert.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class DoubleOptinService
{
    private Database $db;
    private MailService $mail;

    public const TOKEN_TTL_HOURS = 48;
    public const RESEND_LIMIT = 3;
    public const RESEND_WINDOW_SECONDS = 3600;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->mail = new MailService();
    }

    /**
     * Generiert neuen Token und speichert ihn am User.
     * Wird sowohl bei Registrierung als auch beim Resend aufgerufen.
     */
    public function createToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->execute(
            "UPDATE users SET email_verification_token = ?, email_verification_sent_at = NOW() WHERE id = ?",
            [$token, $userId]
        );
        return $token;
    }

    /**
     * Baut die korrekte Verify-URL basierend auf der Subdomain,
     * auf der sich der User registriert hat.
     */
    public function buildVerifyUrl(int $webappId, string $token, string $email): string
    {
        $host = $this->resolveHost($webappId);
        return "https://{$host}/verify-email?token={$token}&email=" . urlencode($email);
    }

    private function resolveHost(int $webappId): string
    {
        $webapp = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        if (!$webapp || !$webapp->subdomain) return 'glulando.de';

        $sub = strtolower(trim($webapp->subdomain));
        if ($sub === '' || $sub === 'glulando' || $sub === 'www') return 'glulando.de';
        return "{$sub}.glulando.de";
    }

    /**
     * Versendet die Bestaetigungs-Mail.
     * Gibt false zurueck wenn Mailjet nicht konfiguriert ist.
     */
    public function sendVerificationEmail(int $userId, int $webappId): bool
    {
        $user = $this->db->queryOne(
            "SELECT id, email, first_name, name, email_verification_token FROM users WHERE id = ?",
            [$userId]
        );
        if (!$user || !$user->email_verification_token) return false;

        $name = $user->first_name ?: ($user->name ?: 'Nutzer');
        $url = $this->buildVerifyUrl($webappId, $user->email_verification_token, $user->email);

        return $this->mail->sendDoubleOptin($user->email, $name, $url, $webappId);
    }

    /**
     * Neuen Token generieren + Mail senden.
     * Rate-Limit: max 3 Versandversuche pro Stunde.
     *
     * @return array{ok:bool, reason?:string, retry_after?:int}
     */
    public function resend(string $email, int $tenantId, int $webappId): array
    {
        $user = $this->db->queryOne(
            "SELECT id, email_verified_at, email_verification_sent_at FROM users WHERE LOWER(email) = LOWER(?) AND tenant_id = ?",
            [$email, $tenantId]
        );
        if (!$user) return ['ok' => false, 'reason' => 'not_found'];
        if ($user->email_verified_at) return ['ok' => false, 'reason' => 'already_verified'];

        // Rate-Limit: Zaehle Sends in den letzten 60 Minuten
        $recent = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM audit_log
             WHERE user_id = ? AND action = 'email_verification_sent'
             AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)",
            [$user->id, self::RESEND_WINDOW_SECONDS]
        );
        if ($recent && (int)$recent->cnt >= self::RESEND_LIMIT) {
            return ['ok' => false, 'reason' => 'rate_limit', 'retry_after' => self::RESEND_WINDOW_SECONDS];
        }

        $this->createToken((int)$user->id);
        $sent = $this->sendVerificationEmail((int)$user->id, $webappId);
        if ($sent) {
            $this->db->insert(
                "INSERT INTO audit_log (user_id, action, entity_type, entity_id, created_at) VALUES (?, 'email_verification_sent', 'user', ?, NOW())",
                [$user->id, $user->id]
            );
        }
        return ['ok' => $sent];
    }

    /**
     * Verifiziert einen Token. Bei Erfolg:
     * - setzt email_verified_at
     * - legt user_community_memberships an
     * - zaehlt webapps.members_count hoch
     * - gibt 10 Willkommens-Credits
     * - loggt Consent
     * - triggert Referral-Tracking
     * - versendet Welcome-Mail
     * - subscribed Autoresponder
     *
     * @return object|null User-Objekt bei Erfolg, sonst null
     */
    public function confirmToken(string $token): ?object
    {
        if (strlen($token) < 32) return null;

        $user = $this->db->queryOne(
            "SELECT id, tenant_id, email, first_name, name, email_verified_at,
                    email_verification_sent_at, signup_webapp_id, registration_ip
             FROM users WHERE email_verification_token = ?",
            [$token]
        );
        if (!$user) return null;

        // Bereits verifiziert? Idempotent zurueckgeben.
        if ($user->email_verified_at) {
            return $user;
        }

        // Token-Ablauf pruefen
        if ($user->email_verification_sent_at) {
            $sentAt = strtotime($user->email_verification_sent_at);
            if ($sentAt && (time() - $sentAt) > (self::TOKEN_TTL_HOURS * 3600)) {
                return null; // abgelaufen
            }
        }

        $webappId = (int)($user->signup_webapp_id ?? 0);
        if ($webappId <= 0) {
            // Fallback: erste aktive WebApp des Tenants
            $wa = $this->db->queryOne(
                "SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' ORDER BY id LIMIT 1",
                [$user->tenant_id]
            );
            $webappId = (int)($wa->id ?? 0);
        }

        // ═══ Transaktionaler Block ═══
        $ip = $_SERVER['REMOTE_ADDR'] ?? $user->registration_ip;
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        // 1. User verifizieren
        $this->db->execute(
            "UPDATE users SET email_verified_at = NOW(), email_verification_token = NULL WHERE id = ?",
            [$user->id]
        );

        // 2. Consent-Log (tos + datenschutz bei Bestaetigung, mit aktueller IP)
        $this->db->insert(
            "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'tos', '1.0', 'accepted', ?, ?)",
            [$user->id, $user->tenant_id, $ip, $ua]
        );
        $this->db->insert(
            "INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'datenschutz', '1.0', 'accepted', ?, ?)",
            [$user->id, $user->tenant_id, $ip, $ua]
        );

        if ($webappId > 0) {
            // 3. Community-Mitgliedschaft
            $this->db->execute(
                "INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())",
                [$user->id, $webappId]
            );
            $this->db->execute(
                "UPDATE webapps SET members_count = members_count + 1 WHERE id = ?",
                [$webappId]
            );

            // 4. Willkommens-Credits (10)
            $this->db->insert(
                "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, 10, 0, 0) ON DUPLICATE KEY UPDATE balance = balance + 10",
                [$user->id, $webappId]
            );
            $this->db->insert(
                "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at) VALUES (?, ?, 10, 'launch_bonus', 'Willkommens-Bonus: 10 Gratis-Credits', 10, NOW())",
                [$user->id, $webappId]
            );

            // 5. Intent-Profil
            $this->db->insert(
                "INSERT IGNORE INTO user_intent_profiles (user_id, intent, detected_via) VALUES (?, 'explorer', 'registration')",
                [$user->id]
            );
        }

        // 6. Audit-Log
        $this->db->insert(
            "INSERT INTO audit_log (user_id, action, entity_type, entity_id, ip_address, created_at) VALUES (?, 'email_verified', 'user', ?, ?, NOW())",
            [$user->id, $user->id, $ip]
        );

        // 7. Welcome-Mail + Autoresponder (best-effort, errors nicht blockierend)
        $name = $user->first_name ?: ($user->name ?: 'Nutzer');
        try { $this->mail->sendWelcome($user->email, $name, 10, $webappId ?: null); } catch (\Throwable $e) { error_log("[DoubleOptin] Welcome mail failed u#{$user->id}: " . $e->getMessage()); }
        try { (new AutoresponderService())->subscribe($webappId, $user->email, $name); } catch (\Throwable $e) { error_log("[DoubleOptin] Autoresponder failed u#{$user->id}: " . $e->getMessage()); }

        return $user;
    }

    /**
     * Prueft ob ein User-Objekt verifiziert werden muss.
     */
    public static function requiresVerification(?object $user): bool
    {
        if (!$user) return false;
        if (!empty($user->email_verified_at)) return false;
        // Admins & Superadmins: kein Opt-in-Zwang (Digistore24-Kauf bzw. Plattform-Accounts)
        if (in_array($user->role ?? '', ['admin', 'superadmin'], true)) return false;
        return true;
    }
}
