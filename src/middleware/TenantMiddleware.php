<?php
/**
 * glulando.de — Tenant Middleware
 * Löst den aktuellen Tenant über Host-Header auf und injiziert Kontext
 */

namespace Glulando\Middleware;

use Glulando\Core\Auth;
use Glulando\Core\Database;
use Glulando\Core\Response;

class TenantMiddleware
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function handle(array &$params): bool
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';

        // Subdomain auflösen: {name}.glulando.de
        if (preg_match('/^([a-z0-9-]+)\.glulando\.de$/', $host, $m)) {
            $subdomain = $m[1];

            // Spezial-Subdomains überspringen
            if (in_array($subdomain, ['bridge', 'api', 'www', 'mail', 'admin'])) {
                return true;
            }

            $webapp = $this->db->queryOne(
                "SELECT w.*, t.name as tenant_name, t.plan, t.status as tenant_status,
                        t.primary_color as tenant_color, t.logo_url as tenant_logo
                 FROM webapps w
                 JOIN tenants t ON w.tenant_id = t.id
                 WHERE w.subdomain = ? AND w.status = 'active' AND t.status = 'active'",
                [$subdomain]
            );

            if (!$webapp) {
                Response::error('WebApp nicht gefunden oder deaktiviert', 404);
                return false;
            }

            $GLOBALS['tenant'] = $webapp;
            $GLOBALS['tenant_id'] = $webapp->tenant_id;
            $GLOBALS['webapp_id'] = $webapp->id;
            $params['_tenant'] = $webapp;
            return true;
        }

        // Custom Domain auflösen
        $domain = $this->db->queryOne(
            "SELECT cd.*, w.id as webapp_id, w.tenant_id, w.name as webapp_name, w.status
             FROM custom_domains cd
             JOIN webapps w ON cd.webapp_id = w.id
             WHERE cd.domain = ? AND cd.verified = TRUE AND w.status = 'active'",
            [$host]
        );

        if ($domain) {
            $GLOBALS['tenant_id'] = $domain->tenant_id;
            $GLOBALS['webapp_id'] = $domain->webapp_id;
            $params['_tenant'] = $domain;
            return true;
        }

        // Hauptdomain glulando.de → Platform-Tenant
        if ($host === 'glulando.de' || $host === 'localhost' || $host === '127.0.0.1') {
            $platformTenant = $this->db->queryOne(
                "SELECT * FROM tenants WHERE subdomain = 'platform' AND status = 'active'"
            );

            if ($platformTenant) {
                $webapp = $this->db->queryOne(
                    "SELECT * FROM webapps WHERE tenant_id = ? AND status = 'active' LIMIT 1",
                    [$platformTenant->id]
                );

                $GLOBALS['tenant'] = $platformTenant;
                $GLOBALS['tenant_id'] = $platformTenant->id;
                $GLOBALS['webapp_id'] = $webapp->id ?? 0;
                $params['_tenant'] = $platformTenant;
            }
            return true;
        }

        return true;
    }
}
