<?php
/**
 * glulando.de — WP-Plugin License Admin Controller v1.2 (12.06.2026)
 *
 * v1.2: + destroy() — Lizenz komplett loeschen (inkl. Verify-Check-Log).
 *        Plugin verliert beim naechsten Verify-Call die Lizenz
 *        (verify => 'invalid', Key unbekannt).
 * v1.1 Bugfix: removeDomain liest `domain` jetzt aus Query-String UND Body
 * (frontend API.del() unterstützt kein Body → Query-String).
 *
 * SuperAdmin-Endpoints fuer Lizenz-Uebersicht + Analytics.
 *
 * Endpoints:
 *   GET    /superadmin/wp-plugins/licenses                   — Liste mit Filter
 *   GET    /superadmin/wp-plugins/licenses/{id}              — Detail incl. Check-Log
 *   PATCH  /superadmin/wp-plugins/licenses/{id}              — Status/max_domains aendern
 *   DELETE /superadmin/wp-plugins/licenses/{id}              — Lizenz komplett loeschen
 *   DELETE /superadmin/wp-plugins/licenses/{id}/domain?domain=X — Einzelne Domain freigeben
 *   GET    /superadmin/wp-plugins/analytics                  — Dashboard-Stats
 *   GET    /superadmin/wp-plugins/checks                     — Letzte Verify-Calls (Debug)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WpPluginLicenseAdminController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /* ────────────────────────────────────────────────────────────────
       LIZENZ-LISTE mit Filter
       ──────────────────────────────────────────────────────────────── */
    public function index(): void
    {
        $q        = trim((string)($_GET['q'] ?? ''));
        $status   = (string)($_GET['status'] ?? 'all');
        $pluginId = (int)($_GET['plugin_id'] ?? 0);
        $limit    = max(1, min(200, (int)($_GET['limit'] ?? 50)));
        $offset   = max(0, (int)($_GET['offset'] ?? 0));

        $where  = [];
        $params = [];

        if ($q !== '') {
            $where[] = "(l.license_key LIKE ? OR l.customer_email LIKE ? OR l.ds24_order_id LIKE ?)";
            $like = '%' . $q . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        if ($status !== 'all' && in_array($status, ['pending','active','suspended','expired','refunded'], true)) {
            $where[] = "l.status = ?";
            $params[] = $status;
        }
        if ($pluginId > 0) {
            $where[] = "l.plugin_id = ?";
            $params[] = $pluginId;
        }

        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $total = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM wp_plugin_licenses l {$whereSql}",
            $params
        );

        $rows = $this->db->query(
            "SELECT l.id, l.license_key, l.customer_email, l.plan, l.status,
                    l.max_domains, l.domains, l.ds24_order_id,
                    l.purchased_at, l.activated_at, l.expires_at, l.last_check_at,
                    p.id AS plugin_id, p.slug AS plugin_slug, p.name AS plugin_name
               FROM wp_plugin_licenses l
               JOIN wp_plugins p ON p.id = l.plugin_id
               {$whereSql}
              ORDER BY l.id DESC
              LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $licenses = array_map([$this, 'normalizeLicense'], $rows);

        $plugins = $this->db->query("SELECT id, slug, name FROM wp_plugins ORDER BY name ASC");

        Response::success([
            'licenses' => $licenses,
            'total'    => (int)($total->c ?? 0),
            'limit'    => $limit,
            'offset'   => $offset,
            'plugins'  => array_map(fn($p) => [
                'id' => (int)$p->id, 'slug' => $p->slug, 'name' => $p->name,
            ], $plugins),
        ]);
    }

    /* ────────────────────────────────────────────────────────────────
       LIZENZ-DETAIL inkl. Check-Log
       ──────────────────────────────────────────────────────────────── */
    public function show(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $license = $this->db->queryOne(
            "SELECT l.*, p.slug AS plugin_slug, p.name AS plugin_name
               FROM wp_plugin_licenses l
               JOIN wp_plugins p ON p.id = l.plugin_id
              WHERE l.id = ?",
            [$id]
        );
        if (!$license) { Response::error('Lizenz nicht gefunden', 404); return; }

        $checks = $this->db->query(
            "SELECT id, domain, ip, plugin_version, result, checked_at
               FROM wp_plugin_license_checks
              WHERE license_key = ?
              ORDER BY id DESC
              LIMIT 50",
            [$license->license_key]
        );

        Response::success([
            'license' => $this->normalizeLicense($license),
            'checks'  => array_map(fn($c) => [
                'id'             => (int)$c->id,
                'domain'         => $c->domain,
                'ip'             => $c->ip,
                'plugin_version' => $c->plugin_version,
                'result'         => $c->result,
                'checked_at'     => $c->checked_at,
            ], $checks),
        ]);
    }

    /* ────────────────────────────────────────────────────────────────
       LIZENZ AKTUALISIEREN (status, max_domains, expires_at)
       ──────────────────────────────────────────────────────────────── */
    public function update(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $existing = $this->db->queryOne("SELECT * FROM wp_plugin_licenses WHERE id = ?", [$id]);
        if (!$existing) { Response::error('Lizenz nicht gefunden', 404); return; }

        $raw = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true) ?: [];

        $set = []; $vals = [];

        if (array_key_exists('status', $data)) {
            $s = (string)$data['status'];
            if (!in_array($s, ['pending','active','suspended','expired','refunded'], true)) {
                Response::error('Ungueltiger Status', 400); return;
            }
            $set[] = 'status = ?'; $vals[] = $s;
        }

        if (array_key_exists('max_domains', $data)) {
            $m = max(1, min(100, (int)$data['max_domains']));
            $set[] = 'max_domains = ?'; $vals[] = $m;
        }

        if (array_key_exists('expires_at', $data)) {
            $val = trim((string)$data['expires_at']);
            $set[] = 'expires_at = ?';
            $vals[] = $val !== '' ? $val : null;
        }

        if (empty($set)) {
            Response::success(['id' => $id, 'message' => 'Nichts zu aktualisieren']);
            return;
        }

        $vals[] = $id;
        $this->db->execute(
            "UPDATE wp_plugin_licenses SET " . implode(', ', $set) . " WHERE id = ?",
            $vals
        );

        Response::success(['id' => $id, 'message' => 'Lizenz aktualisiert']);
    }

    /* ────────────────────────────────────────────────────────────────
       LIZENZ KOMPLETT LÖSCHEN
       Entfernt Lizenz + zugehoerige Verify-Checks. Plugin verliert beim
       naechsten Verify-Call seine Lizenz (verify => 'invalid', Key unbekannt).
       ──────────────────────────────────────────────────────────────── */
    public function destroy(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $license = $this->db->queryOne(
            "SELECT id, license_key FROM wp_plugin_licenses WHERE id = ?",
            [$id]
        );
        if (!$license) { Response::error('Lizenz nicht gefunden', 404); return; }

        // Verify-Check-Log derselben Lizenz mitloeschen
        $this->db->execute(
            "DELETE FROM wp_plugin_license_checks WHERE license_key = ?",
            [$license->license_key]
        );
        $this->db->execute("DELETE FROM wp_plugin_licenses WHERE id = ?", [$id]);

        Response::success(['id' => $id, 'message' => 'Lizenz gelöscht']);
    }

    /* ────────────────────────────────────────────────────────────────
       EINZELNE DOMAIN AUS LIZENZ ENTFERNEN
       v1.1: liest 'domain' aus Query-String ODER Body (Frontend nutzt
             Query-String weil API.del() keinen Body unterstuetzt)
       ──────────────────────────────────────────────────────────────── */
    public function removeDomain(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        // Domain aus Query-String ODER JSON-Body lesen
        $domain = (string)($_GET['domain'] ?? '');
        if ($domain === '') {
            $raw = file_get_contents('php://input') ?: '';
            $data = json_decode($raw, true) ?: [];
            $domain = (string)($data['domain'] ?? '');
        }
        $domain = strtolower(trim($domain));
        if ($domain === '') { Response::error('domain fehlt', 400); return; }

        $license = $this->db->queryOne("SELECT id, domains FROM wp_plugin_licenses WHERE id = ?", [$id]);
        if (!$license) { Response::error('Lizenz nicht gefunden', 404); return; }

        $domains = [];
        if (!empty($license->domains)) {
            $d = json_decode((string)$license->domains, true);
            if (is_array($d)) $domains = array_map('strval', $d);
        }
        $domains = array_values(array_filter($domains, fn($x) => strtolower($x) !== $domain));

        $this->db->execute(
            "UPDATE wp_plugin_licenses SET domains = ? WHERE id = ?",
            [json_encode($domains, JSON_UNESCAPED_UNICODE), $id]
        );

        Response::success(['id' => $id, 'domains' => $domains]);
    }

    /* ────────────────────────────────────────────────────────────────
       ANALYTICS-DASHBOARD
       ──────────────────────────────────────────────────────────────── */
    public function analytics(): void
    {
        $totals = $this->db->queryOne(
            "SELECT
                COUNT(*) AS total_licenses,
                SUM(status = 'active')    AS active,
                SUM(status = 'refunded')  AS refunded,
                SUM(status = 'suspended') AS suspended,
                SUM(status = 'expired')   AS expired,
                SUM(status = 'pending')   AS pending
             FROM wp_plugin_licenses"
        );

        $sales30d = (int)($this->db->queryOne(
            "SELECT COUNT(*) AS c FROM wp_plugin_licenses
              WHERE purchased_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        )->c ?? 0);
        $sales7d = (int)($this->db->queryOne(
            "SELECT COUNT(*) AS c FROM wp_plugin_licenses
              WHERE purchased_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        )->c ?? 0);

        $topPlugins = $this->db->query(
            "SELECT p.id, p.slug, p.name,
                    COUNT(l.id) AS total,
                    SUM(l.status='active')   AS active,
                    SUM(l.status='refunded') AS refunded
               FROM wp_plugins p
          LEFT JOIN wp_plugin_licenses l ON l.plugin_id = p.id
           GROUP BY p.id
           ORDER BY total DESC
              LIMIT 10"
        );

        $chartRows = $this->db->query(
            "SELECT DATE(purchased_at) AS d, COUNT(*) AS c
               FROM wp_plugin_licenses
              WHERE purchased_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
           GROUP BY DATE(purchased_at)"
        );
        $byDay = [];
        foreach ($chartRows as $r) $byDay[(string)$r->d] = (int)$r->c;
        $chart = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} day"));
            $chart[] = ['date' => $d, 'count' => $byDay[$d] ?? 0];
        }

        $checks24h = $this->db->queryOne(
            "SELECT
                COUNT(*) AS total,
                SUM(result = 'valid')   AS valid,
                SUM(result = 'invalid') AS invalid,
                SUM(result = 'expired') AS expired,
                SUM(result = 'revoked') AS revoked
             FROM wp_plugin_license_checks
             WHERE checked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)"
        );

        Response::success([
            'totals' => [
                'total_licenses' => (int)($totals->total_licenses ?? 0),
                'active'         => (int)($totals->active ?? 0),
                'refunded'       => (int)($totals->refunded ?? 0),
                'suspended'      => (int)($totals->suspended ?? 0),
                'expired'        => (int)($totals->expired ?? 0),
                'pending'        => (int)($totals->pending ?? 0),
            ],
            'sales_7d'    => $sales7d,
            'sales_30d'   => $sales30d,
            'top_plugins' => array_map(fn($p) => [
                'id'       => (int)$p->id,
                'slug'     => $p->slug,
                'name'     => $p->name,
                'total'    => (int)($p->total ?? 0),
                'active'   => (int)($p->active ?? 0),
                'refunded' => (int)($p->refunded ?? 0),
            ], $topPlugins),
            'chart_30d'  => $chart,
            'checks_24h' => [
                'total'   => (int)($checks24h->total ?? 0),
                'valid'   => (int)($checks24h->valid ?? 0),
                'invalid' => (int)($checks24h->invalid ?? 0),
                'expired' => (int)($checks24h->expired ?? 0),
                'revoked' => (int)($checks24h->revoked ?? 0),
            ],
        ]);
    }

    /* ────────────────────────────────────────────────────────────────
       VERIFY-CHECK LOG (Debug)
       ──────────────────────────────────────────────────────────────── */
    public function checks(): void
    {
        $limit  = max(1, min(200, (int)($_GET['limit'] ?? 100)));
        $result = (string)($_GET['result'] ?? 'all');

        $where = []; $params = [];
        if ($result !== 'all' && in_array($result, ['valid','invalid','expired','revoked','pending'], true)) {
            $where[] = 'result = ?'; $params[] = $result;
        }
        $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

        $rows = $this->db->query(
            "SELECT id, license_key, domain, ip, plugin_version, result, checked_at
               FROM wp_plugin_license_checks
               {$whereSql}
              ORDER BY id DESC
              LIMIT {$limit}",
            $params
        );

        $checks = array_map(fn($c) => [
            'id'             => (int)$c->id,
            'license_key'    => $c->license_key,
            'domain'         => $c->domain,
            'ip'             => $c->ip,
            'plugin_version' => $c->plugin_version,
            'result'         => $c->result,
            'checked_at'     => $c->checked_at,
        ], $rows);

        Response::success(['checks' => $checks]);
    }

    /* ────────────────────────────────────────────────────────────────
       HELPER
       ──────────────────────────────────────────────────────────────── */
    private function normalizeLicense(object $r): array
    {
        $domains = [];
        if (!empty($r->domains)) {
            $d = json_decode((string)$r->domains, true);
            if (is_array($d)) $domains = array_map('strval', $d);
        }
        return [
            'id'             => (int)$r->id,
            'license_key'    => $r->license_key,
            'customer_email' => $r->customer_email,
            'plan'           => $r->plan,
            'status'         => $r->status,
            'max_domains'    => (int)$r->max_domains,
            'domains'        => $domains,
            'domains_used'   => count($domains),
            'ds24_order_id'  => $r->ds24_order_id,
            'purchased_at'   => $r->purchased_at,
            'activated_at'   => $r->activated_at,
            'expires_at'     => $r->expires_at,
            'last_check_at'  => $r->last_check_at,
            'plugin_id'      => (int)($r->plugin_id ?? 0),
            'plugin_slug'    => $r->plugin_slug ?? null,
            'plugin_name'    => $r->plugin_name ?? null,
        ];
    }
}
