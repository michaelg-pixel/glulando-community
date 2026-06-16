<?php
/**
 * glulando.de — Double Opt-in Service v1.4
 * v1.4 16.06.2026: confirmToken() versendet nach erfolgreicher Verifikation
 *       zusaetzlich eine transaktionale Willkommens-Mail mit dynamischem
 *       Login-Link je Community (webapps.subdomain -> {sub}.glulando.de/login).
 *       Grund: Member kommt per DOI sofort rein, vergisst aber spaeter den
 *       Login-Link. Fail-silent — die Verifikation darf nie scheitern.
 * v1.3 13.06.2026: confirmToken() — Autoresponder-Push jetzt NUR mit
 *       dokumentierter Marketing-Einwilligung (consent_log
 *       consent_type='marketing_email'). Vorher wurde JEDER verifizierte
 *       Member an den externen Autoresponder des Admins uebergeben, auch
 *       ohne Newsletter-Opt-in — DSGVO-kritisch. Member ohne Opt-in landen
 *       weiterhin in der Community, aber NICHT im Marketing-Autoresponder.
 *       (Der separate transaktionale Mailjet-Contact-Sync im
 *       EmailVerifyController bleibt unveraendert.)
 * v1.2 05.05.2026: sendWelcome()-Aufruf ENTFERNT (Lite-Cleanup).
 *       Begruessung erfolgt jetzt ausschliesslich ueber den Welcome-Post
 *       des KI-Coaches im Community-Feed (siehe LITE_PLAN §8).
 *       Die alte "Du hast 10 Credits"-Mail nach Email-Verifikation
 *       entfaellt — kein Credits-Modell mehr in Lite.
 * v1.1: FIX audit_log column: user_id → admin_user_id
 * v1.0: Initial — Email-Bestaetigungs-Flow fuer Member-Registrierungen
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

    public function createToken(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $this->db->execute(
            "UPDATE users SET email_verification_token = ?, email_verification_sent_at = NOW() WHERE id = ?",
            [$token, $userId]
        );
        return $token;
    }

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

    public function resend(string $email, int $tenantId, int $webappId): array
    {
        $user = $this->db->queryOne(
            "SELECT id, email_verified_at, email_verification_sent_at FROM users WHERE LOWER(email) = LOWER(?) AND tenant_id = ?",
            [$email, $tenantId]
        );
        if (!$user) return ['ok' => false, 'reason' => 'not_found'];
        if ($user->email_verified_at) return ['ok' => false, 'reason' => 'already_verified'];

        // v1.1: FIX column name admin_user_id
        $recent = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM audit_log
             WHERE admin_user_id = ? AND action = 'email_verification_sent'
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
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, created_at) VALUES (?, 'email_verification_sent', 'user', ?, NOW())",
                [$user->id, $user->id]
            );
        }
        return ['ok' => $sent];
    }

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

        if ($user->email_verified_at) return $user;

        if ($user->email_verification_sent_at) {
            $sentAt = strtotime($user->email_verification_sent_at);
            if ($sentAt && (time() - $sentAt) > (self::TOKEN_TTL_HOURS * 3600)) return null;
        }

        $webappId = (int)($user->signup_webapp_id ?? 0);
        if ($webappId <= 0) {
            $wa = $this->db->queryOne("SELECT id FROM webapps WHERE tenant_id = ? AND status = 'active' ORDER BY id LIMIT 1", [$user->tenant_id]);
            $webappId = (int)($wa->id ?? 0);
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? $user->registration_ip;
        $ua = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);

        $this->db->execute("UPDATE users SET email_verified_at = NOW(), email_verification_token = NULL WHERE id = ?", [$user->id]);

        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'tos', '1.0', 'accepted', ?, ?)", [$user->id, $user->tenant_id, $ip, $ua]);
        $this->db->insert("INSERT INTO consent_log (user_id, tenant_id, consent_type, version, action, ip_address, user_agent) VALUES (?, ?, 'datenschutz', '1.0', 'accepted', ?, ?)", [$user->id, $user->tenant_id, $ip, $ua]);

        if ($webappId > 0) {
            $this->db->execute("INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, role, joined_at) VALUES (?, ?, 'member', NOW())", [$user->id, $webappId]);
            $this->db->execute("UPDATE webapps SET members_count = members_count + 1 WHERE id = ?", [$webappId]);
            $this->db->insert("INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used) VALUES (?, ?, 10, 0, 0) ON DUPLICATE KEY UPDATE balance = balance + 10", [$user->id, $webappId]);
            $this->db->insert("INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at) VALUES (?, ?, 10, 'launch_bonus', 'Willkommens-Bonus: 10 Gratis-Credits', 10, NOW())", [$user->id, $webappId]);
            $this->db->insert("INSERT IGNORE INTO user_intent_profiles (user_id, intent, detected_via) VALUES (?, 'explorer', 'registration')", [$user->id]);
        }

        // v1.1: FIX column name admin_user_id
        $this->db->insert("INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, ip_address, created_at) VALUES (?, 'email_verified', 'user', ?, ?, NOW())", [$user->id, $user->id, $ip]);

        // v1.2: sendWelcome() entfernt — keine "10 Credits"-Mail mehr.
        //       Begruessung erfolgt durch Welcome-Post des KI-Coaches im Feed.
        //
        // v1.4: Zusaetzliche transaktionale Willkommens-Mail mit dynamischem
        //       Login-Link je Community (Member vergisst sonst den Login-Link).
        //       Fail-silent — die Verifikation darf nie scheitern.
        if ($webappId > 0) {
            try {
                $wa = $this->db->queryOne("SELECT name, subdomain FROM webapps WHERE id = ?", [$webappId]);
                $cname = trim((string)($wa->name ?? '')) ?: 'Community';
                $sub = strtolower(trim((string)($wa->subdomain ?? '')));
                $host = ($sub === '' || $sub === 'glulando' || $sub === 'www') ? 'glulando.de' : "{$sub}.glulando.de";
                $loginUrl = "https://{$host}/login";
                $wname = $user->first_name ?: ($user->name ?: 'Nutzer');
                (new MailService())->sendCommunityWelcome($user->email, $wname, $cname, $loginUrl, $webappId);
            } catch (\Throwable $e) {
                error_log("[DoubleOptin] welcome mail failed u#{$user->id}: " . $e->getMessage());
            }
        }

        // v1.3: Externer Autoresponder des Admins (Quentn/KlickTipp/Brevo/...)
        //       NUR mit dokumentierter Newsletter-Einwilligung. Member ohne
        //       marketing_email-Consent werden NICHT exportiert (DSGVO).
        //       Fail-silent — die Verifikation darf nie scheitern.
        if ($webappId > 0 && $this->hasMarketingConsent((int)$user->id)) {
            $name = $user->first_name ?: ($user->name ?: 'Nutzer');
            try {
                (new AutoresponderService())->subscribe($webappId, $user->email, $name);
            } catch (\Throwable $e) {
                error_log("[DoubleOptin] Autoresponder failed u#{$user->id}: " . $e->getMessage());
            }
        }

        return $user;
    }

    /**
     * v1.3: Prueft, ob der Member eine dokumentierte Marketing-Einwilligung
     * (Newsletter-Opt-in) gegeben hat. Quelle: consent_log, gesetzt beim
     * Register (AuthController::register, consent_type='marketing_email').
     */
    private function hasMarketingConsent(int $userId): bool
    {
        if ($userId <= 0) return false;
        try {
            $row = $this->db->queryOne(
                "SELECT 1 AS ok FROM consent_log
                  WHERE user_id = ? AND consent_type = 'marketing_email' AND action = 'accepted'
                  ORDER BY id DESC LIMIT 1",
                [$userId]
            );
            return (bool)($row->ok ?? false);
        } catch (\Throwable $e) {
            error_log("[DoubleOptin] consent check failed u#{$userId}: " . $e->getMessage());
            return false; // im Zweifel NICHT exportieren
        }
    }

    public static function requiresVerification(?object $user): bool
    {
        if (!$user) return false;
        if (!empty($user->email_verified_at)) return false;
        if (in_array($user->role ?? '', ['admin', 'superadmin'], true)) return false;
        return true;
    }
}
