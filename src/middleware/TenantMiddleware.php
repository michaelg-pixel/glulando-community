<?php
/**
 * glulando.de — Tenant Middleware v3.0
 * v3.0: Subdomain-Migration: 'app' Subdomain als Admin-App-Modus hinzugefügt.
 *       resolvePlatform() fällt jetzt auf 'community' zurück falls 'platform' Tenant
 *       nicht mehr existiert (nach DB-Umbenennung). Rückwärtskompatibel.
 * v2.1: FIX www.glulando.de setzt jetzt Platform-Tenant globals
 *       FIX case-insensitive Host-Matching
 *       FIX Fallback: unbekannte Hosts geben kein hartes Error mehr
 */

namespace Glulando\Middleware;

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
        $host = strtolower(trim($_SERVER['HTTP_HOST'] ?? ''));

        // Port entfernen falls vorhanden
        if (str_contains($host, ':')) {
            $host = explode(':', $host)[0];
        }

        // ── Subdomain auflösen: {name}.glulando.de ──
        if (preg_match('/^([a-z0-9-]+)\.glulando\.de$/', $host, $m)) {
            $subdomain = $m[1];

            // www + admin + app → Admin-App-Modus (kein Tenant-Community)
            // v3.0: 'app' hinzugefügt für neue Admin-App-Subdomain
            if (in_array($subdomain, ['www', 'admin', 'app'])) {
                return $this->resolvePlatform($params);
            }

            // Infrastruktur-Subdomains: kein Tenant noetig
            if (in_array($subdomain, ['bridge', 'api', 'mail'])) {
                return true;
            }

            // Tenant-Subdomain auflösen (community, lars-fitness, ...)
            $webapp = $this->db->queryOne(
                "SELECT w.*, t.name as tenant_name, t.plan, t.status as tenant_status,
                        t.primary_color as tenant_color, t.logo_url as tenant_logo
                 FROM webapps w
                 JOIN tenants t ON w.tenant_id = t.id
                 WHERE w.subdomain = ? AND w.status = 'active' AND t.status = 'active'",
                [$subdomain]
            );

            if (!$webapp) {
                // Auch in tenants-Tabelle prüfen (Subdomain dort gespeichert)
                $tenant = $this->db->queryOne(
                    "SELECT t.id FROM tenants t WHERE t.subdomain = ? AND t.status = 'active'",
                    [$subdomain]
                );
                if ($tenant) {
                    $webapp = $this->db->queryOne(
                        "SELECT w.*, t.name as tenant_name, t.plan, t.status as tenant_status,
                                t.primary_color as tenant_color, t.logo_url as tenant_logo
                         FROM webapps w
                         JOIN tenants t ON w.tenant_id = t.id
                         WHERE w.tenant_id = ? AND w.status = 'active' AND t.status = 'active'
                         LIMIT 1",
                        [$tenant->id]
                    );
                }
            }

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

        // ── Custom Domain auflösen ──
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

        // ── Hauptdomain / localhost → Platform-Tenant ──
        if ($host === 'glulando.de' || $host === 'localhost' || $host === '127.0.0.1' || $host === '') {
            return $this->resolvePlatform($params);
        }

        // Fallback: unbekannter Host → Platform-Tenant (statt leerer Kontext)
        return $this->resolvePlatform($params);
    }

    /**
     * Platform-Tenant auflösen und globals setzen
     * v3.0: Fallback-Kette — platform → community → first active tenant
     *       damit die Migration ohne Ausfall funktioniert.
     */
    private function resolvePlatform(array &$params): bool
    {
        // Versuche zuerst 'platform' (Alt), dann 'community' (Neu)
        $platformTenant = $this->db->queryOne(
            "SELECT * FROM tenants WHERE subdomain IN ('platform', 'community') AND status = 'active' ORDER BY FIELD(subdomain, 'platform', 'community') LIMIT 1"
        );

        // Falls nichts gefunden: nimm ersten aktiven Tenant (absoluter Fallback)
        if (!$platformTenant) {
            $platformTenant = $this->db->queryOne(
                "SELECT * FROM tenants WHERE status = 'active' ORDER BY id ASC LIMIT 1"
            );
        }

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
}
