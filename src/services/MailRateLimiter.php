<?php
/**
 * glulando.de Lite — Mail Rate Limiter v1.0
 * 03.05.2026 — Schutz vor Mailjet-Missbrauch durch Bot-Signups.
 *
 * Verwendung:
 *   $rl = new MailRateLimiter();
 *   $check = $rl->checkRegister($_SERVER['REMOTE_ADDR'], $webappId, $email);
 *   if (!$check['ok']) Response::error($check['message'], 429);
 *   $rl->record($ip, $webappId, $email, 'register');
 *
 * Limits (Lite-Default, ueber platform_settings ueberschreibbar):
 *   IP:       3 / Stunde,  10 / Tag
 *   Tenant: 100 / Tag,    500 / Monat
 *   Platform: Soft-Stop bei 80% Mailjet-Quota (separates Monitoring)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MailRateLimiter
{
    private Database $db;

    // Defaults — koennen via platform_settings ueberschrieben werden
    private const IP_PER_HOUR     = 3;
    private const IP_PER_DAY      = 10;
    private const TENANT_PER_DAY  = 100;
    private const TENANT_PER_MONTH = 500;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Prueft alle Limits fuer einen Register-Versuch.
     * Gibt ['ok'=>true] oder ['ok'=>false,'reason'=>..,'message'=>..,'retry_after'=>sek] zurueck.
     */
    public function checkRegister(?string $ip, ?int $webappId, ?string $email = null): array
    {
        $ip = $this->normalizeIp($ip);

        // 1) IP-Limit
        if ($ip !== null) {
            $hour = $this->countSince('ip', $ip, 'register', 3600);
            if ($hour >= $this->limit('rate_ip_per_hour', self::IP_PER_HOUR)) {
                return $this->deny('ip_hour', 'Zu viele Registrierungen von dieser IP. Bitte versuche es in einer Stunde erneut.', 3600);
            }
            $day = $this->countSince('ip', $ip, 'register', 86400);
            if ($day >= $this->limit('rate_ip_per_day', self::IP_PER_DAY)) {
                return $this->deny('ip_day', 'Tageslimit fuer Registrierungen von dieser IP erreicht.', 86400);
            }
        }

        // 2) Tenant-Limit (nur wenn webapp bekannt)
        if ($webappId && $webappId > 0) {
            $tDay = $this->countSinceTenant($webappId, 'register', 86400);
            if ($tDay >= $this->limit('rate_tenant_per_day', self::TENANT_PER_DAY, $webappId)) {
                return $this->deny('tenant_day', 'Diese Community hat ihr Tageslimit fuer neue Anmeldungen erreicht. Bitte versuche es morgen erneut.', 86400);
            }
            $tMonth = $this->countSinceTenant($webappId, 'register', 2592000);
            if ($tMonth >= $this->limit('rate_tenant_per_month', self::TENANT_PER_MONTH, $webappId)) {
                return $this->deny('tenant_month', 'Diese Community hat ihr Monatslimit erreicht.', 2592000);
            }
        }

        // 3) Email-Hash-Limit (gleiche Email mehrfach in kurzer Zeit)
        if ($email) {
            $hash = hash('sha256', strtolower(trim($email)));
            $emailCount = (int)($this->db->queryOne(
                "SELECT COUNT(*) AS cnt FROM mail_rate_limits WHERE email_hash = ? AND action = 'register' AND occurred_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)",
                [$hash]
            )->cnt ?? 0);
            if ($emailCount >= 3) {
                return $this->deny('email_repeat', 'Diese E-Mail wurde mehrfach versucht. Bitte pruefe dein Postfach oder warte 1 Stunde.', 3600);
            }
        }

        return ['ok' => true];
    }

    /**
     * Loggt einen Versuch (egal ob erfolgreich oder nicht — Bot-Schutz).
     */
    public function record(?string $ip, ?int $webappId, ?string $email = null, string $action = 'register'): void
    {
        try {
            $ip = $this->normalizeIp($ip);
            $hash = $email ? hash('sha256', strtolower(trim($email))) : null;

            if ($ip !== null) {
                $this->db->insert(
                    "INSERT INTO mail_rate_limits (scope, scope_value, action, webapp_id, email_hash) VALUES ('ip', ?, ?, ?, ?)",
                    [$ip, $action, $webappId ?: null, $hash]
                );
            }
            if ($webappId && $webappId > 0) {
                $this->db->insert(
                    "INSERT INTO mail_rate_limits (scope, scope_value, action, webapp_id, email_hash) VALUES ('tenant', ?, ?, ?, ?)",
                    [(string)$webappId, $action, $webappId, $hash]
                );
            }
        } catch (\Throwable $e) {
            error_log('[MailRateLimiter] record failed: ' . $e->getMessage());
        }
    }

    /**
     * Cleanup-Job (via Cron, taeglich).
     */
    public function cleanup(int $olderThanDays = 7): int
    {
        try {
            $rows = $this->db->execute(
                "DELETE FROM mail_rate_limits WHERE occurred_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
                [$olderThanDays]
            );
            return (int)$rows;
        } catch (\Throwable $e) {
            error_log('[MailRateLimiter] cleanup failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Tagesverbrauch eines Tenants — fuer SuperAdmin-Dashboard.
     */
    public function tenantUsageToday(int $webappId): array
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS today FROM mail_rate_limits WHERE webapp_id = ? AND scope = 'tenant' AND action = 'register' AND DATE(occurred_at) = CURDATE()",
            [$webappId]
        );
        $month = $this->db->queryOne(
            "SELECT COUNT(*) AS m FROM mail_rate_limits WHERE webapp_id = ? AND scope = 'tenant' AND action = 'register' AND occurred_at > DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$webappId]
        );
        return [
            'today' => (int)($row->today ?? 0),
            'month' => (int)($month->m ?? 0),
            'limit_day' => $this->limit('rate_tenant_per_day', self::TENANT_PER_DAY, $webappId),
            'limit_month' => $this->limit('rate_tenant_per_month', self::TENANT_PER_MONTH, $webappId),
        ];
    }

    private function countSince(string $scope, string $value, string $action, int $seconds): int
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM mail_rate_limits WHERE scope = ? AND scope_value = ? AND action = ? AND occurred_at > DATE_SUB(NOW(), INTERVAL ? SECOND)",
            [$scope, $value, $action, $seconds]
        );
        return (int)($row->cnt ?? 0);
    }

    private function countSinceTenant(int $webappId, string $action, int $seconds): int
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM mail_rate_limits WHERE webapp_id = ? AND scope = 'tenant' AND action = ? AND occurred_at > DATE_SUB(NOW(), INTERVAL ? SECOND)",
            [$webappId, $action, $seconds]
        );
        return (int)($row->cnt ?? 0);
    }

    private function limit(string $key, int $default, ?int $webappId = null): int
    {
        try {
            $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [$key]);
            if ($row && is_numeric($row->value)) return (int)$row->value;
        } catch (\Throwable $e) {}
        return $default;
    }

    private function normalizeIp(?string $ip): ?string
    {
        if (!$ip) return null;
        $ip = trim($ip);
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return null;
        // IPv6 Privacy: nur die ersten 4 Hextets behalten (DSGVO-freundlich)
        if (strpos($ip, ':') !== false) {
            $parts = explode(':', $ip);
            return implode(':', array_slice($parts, 0, 4)) . '::';
        }
        return $ip;
    }

    private function deny(string $reason, string $message, int $retryAfter): array
    {
        return ['ok' => false, 'reason' => $reason, 'message' => $message, 'retry_after' => $retryAfter];
    }
}
