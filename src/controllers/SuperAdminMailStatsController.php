<?php
/**
 * glulando.de Lite — SuperAdmin Mail Stats Controller v1.0
 * 03.05.2026 — Liefert Mail-Verbrauch + Bot-Schutz-Metriken
 * fuer das SuperAdmin-Dashboard.
 *
 * Quelle: mail_rate_limits Tabelle.
 * Schutz: AuthMiddleware + RoleMiddleware::superadmin (via routes-superadmin.php).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminMailStatsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function stats(array $params = []): void
    {
        try {
            $todayTotal = $this->countToday('register');
            $blockedToday = $this->blockedToday();
            $honeypotToday = $this->countToday('honeypot_triggered');
            $turnstileToday = $this->countToday('turnstile_failed');
            $rateLimitToday = $this->countToday('register_blocked');

            // Top 5 Tenants nach Register-Versuchen heute
            $topTenants = $this->db->query(
                "SELECT m.webapp_id, COUNT(*) AS cnt,
                        COALESCE(w.subdomain, CONCAT('webapp_', m.webapp_id)) AS subdomain,
                        COALESCE(w.name, '?') AS name
                 FROM mail_rate_limits m
                 LEFT JOIN webapps w ON w.id = m.webapp_id
                 WHERE m.scope = 'tenant'
                   AND m.action = 'register'
                   AND DATE(m.occurred_at) = CURDATE()
                 GROUP BY m.webapp_id
                 ORDER BY cnt DESC
                 LIMIT 5"
            );

            // Last 7 days — fuer Mini-Trendlinie
            $trend7d = $this->db->query(
                "SELECT DATE(occurred_at) AS day, COUNT(*) AS cnt
                 FROM mail_rate_limits
                 WHERE scope = 'tenant' AND action = 'register'
                   AND occurred_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
                 GROUP BY DATE(occurred_at)
                 ORDER BY day ASC"
            );

            // Auffaelligkeiten: IPs mit > 5 Versuchen heute (potenzielle Bots)
            $suspiciousIps = $this->db->query(
                "SELECT scope_value AS ip, COUNT(*) AS cnt,
                        SUM(CASE WHEN action='register_blocked' THEN 1 ELSE 0 END) AS blocked,
                        SUM(CASE WHEN action='honeypot_triggered' THEN 1 ELSE 0 END) AS honeypot
                 FROM mail_rate_limits
                 WHERE scope = 'ip'
                   AND DATE(occurred_at) = CURDATE()
                 GROUP BY scope_value
                 HAVING cnt > 5
                 ORDER BY cnt DESC
                 LIMIT 10"
            );

            Response::success([
                'today' => [
                    'register_success' => (int)$todayTotal,
                    'blocked_total'    => (int)$blockedToday,
                    'honeypot'         => (int)$honeypotToday,
                    'turnstile_failed' => (int)$turnstileToday,
                    'rate_limited'     => (int)$rateLimitToday,
                ],
                'top_tenants_today' => array_map(function ($r) {
                    return [
                        'webapp_id' => (int)$r->webapp_id,
                        'subdomain' => $r->subdomain,
                        'name'      => $r->name,
                        'count'     => (int)$r->cnt,
                    ];
                }, $topTenants ?: []),
                'trend_7d' => array_map(function ($r) {
                    return ['day' => $r->day, 'count' => (int)$r->cnt];
                }, $trend7d ?: []),
                'suspicious_ips_today' => array_map(function ($r) {
                    return [
                        'ip'       => $r->ip,
                        'count'    => (int)$r->cnt,
                        'blocked'  => (int)$r->blocked,
                        'honeypot' => (int)$r->honeypot,
                    ];
                }, $suspiciousIps ?: []),
                'protection_status' => [
                    'honeypot'     => true,
                    'rate_limit'   => true,
                    'turnstile'    => !empty(getenv('TURNSTILE_SECRET_KEY')),
                ],
            ]);
        } catch (\Throwable $e) {
            error_log('[SuperAdminMailStats] failed: ' . $e->getMessage());
            Response::error('Mail-Stats konnten nicht geladen werden', 500);
        }
    }

    private function countToday(string $action): int
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM mail_rate_limits
             WHERE action = ? AND DATE(occurred_at) = CURDATE()
               AND scope IN ('tenant','ip')",
            [$action]
        );
        // Bei tenant+ip wird doppelt gezaehlt — daher /2 (jede Aktion landet einmal pro Scope)
        $cnt = (int)($row->cnt ?? 0);
        return (int)floor($cnt / 2);
    }

    private function blockedToday(): int
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM mail_rate_limits
             WHERE action IN ('register_blocked','honeypot_triggered','turnstile_failed')
               AND DATE(occurred_at) = CURDATE()
               AND scope = 'ip'"
        );
        return (int)($row->cnt ?? 0);
    }
}
