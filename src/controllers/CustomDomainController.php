<?php
/**
 * glulando.de — Custom Domain Controller
 * FIX 07.03.2026: Router v2.3 compat (array $params)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class CustomDomainController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $domains = $this->db->query(
            "SELECT id, domain, slot, use_case, cname_target, ssl_status, verified, verified_at, created_at
             FROM custom_domains WHERE webapp_id = ? ORDER BY slot ASC", [$webappId]);
        Response::success(['domains' => $domains]);
    }

    public function create(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $domain = trim($data['domain'] ?? '');
        $slot = $data['slot'] ?? 'primary';
        $useCase = $data['use_case'] ?? null;

        if (empty($domain)) { Response::error('Domain ist erforderlich.', 422); return; }
        if (!preg_match('/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*\.[a-z]{2,}$/i', $domain)) { Response::error('Ungültiges Domain-Format.', 422); return; }
        if (str_ends_with(strtolower($domain), '.glulando.de')) { Response::error('glulando.de-Subdomains nicht erlaubt.', 422); return; }
        if (!in_array($slot, ['primary', 'secondary'])) { Response::error('Slot muss "primary" oder "secondary" sein.', 422); return; }

        $count = $this->db->query("SELECT COUNT(*) as cnt FROM custom_domains WHERE webapp_id = ?", [$webappId]);
        if (($count[0]->cnt ?? 0) >= 2) { Response::error('Maximum 2 Custom Domains pro WebApp.', 409); return; }

        $slotExists = $this->db->query("SELECT id FROM custom_domains WHERE webapp_id = ? AND slot = ?", [$webappId, $slot]);
        if (!empty($slotExists)) { Response::error("Slot '{$slot}' ist bereits belegt.", 409); return; }

        $domainExists = $this->db->query("SELECT id FROM custom_domains WHERE domain = ?", [strtolower($domain)]);
        if (!empty($domainExists)) { Response::error('Diese Domain ist bereits registriert.', 409); return; }

        $this->db->query("INSERT INTO custom_domains (webapp_id, domain, slot, use_case, cname_target, ssl_status, verified) VALUES (?, ?, ?, ?, 'cname.glulando.de', 'pending', 0)", [$webappId, strtolower($domain), $slot, $useCase]);
        $domainId = $this->db->lastInsertId();

        Response::success(['id' => $domainId, 'domain' => strtolower($domain), 'slot' => $slot,
            'setup_instructions' => ['step_1' => 'Gehe zu deinem DNS-Provider', 'step_2' => 'Erstelle einen CNAME-Eintrag:', 'host' => $this->extractSubdomain($domain), 'type' => 'CNAME', 'target' => 'cname.glulando.de', 'step_3' => 'Warte 1-5 Minuten, dann klicke "DNS prüfen"']], 201);
    }

    public function verify(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $domain = $this->db->query("SELECT * FROM custom_domains WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($domain)) { Response::error('Domain nicht gefunden.', 404); return; }
        $domain = $domain[0];
        if ($domain->verified) { Response::success(['verified' => true, 'ssl_status' => $domain->ssl_status, 'message' => 'Domain bereits verifiziert.']); return; }

        $cnameValid = $this->verifyCname($domain->domain, $domain->cname_target);
        if (!$cnameValid) { Response::error('DNS CNAME nicht gefunden. Bitte CNAME auf "' . $domain->cname_target . '" setzen.', 422); return; }

        $this->db->query("UPDATE custom_domains SET verified = 1, verified_at = NOW(), ssl_status = 'pending' WHERE id = ?", [$id]);
        $sslResult = $this->provisionSsl($domain->domain, $webappId);
        if ($sslResult['success']) { $this->db->query("UPDATE custom_domains SET ssl_status = 'active' WHERE id = ?", [$id]); }

        Response::success(['verified' => true, 'ssl_status' => $sslResult['success'] ? 'active' : 'pending',
            'message' => $sslResult['success'] ? 'Domain verifiziert und SSL aktiv!' : 'Domain verifiziert. SSL wird ausgestellt.']);
    }

    public function status(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $domain = $this->db->query("SELECT id, domain, slot, use_case, cname_target, ssl_status, verified, verified_at, created_at FROM custom_domains WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($domain)) { Response::error('Domain nicht gefunden.', 404); return; }
        $domain = $domain[0];
        $dnsOk = $domain->verified ? true : $this->verifyCname($domain->domain, $domain->cname_target);
        Response::success(['domain' => $domain, 'dns_ok' => $dnsOk, 'fully_active' => $domain->verified && $domain->ssl_status === 'active']);
    }

    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $domain = $this->db->query("SELECT * FROM custom_domains WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($domain)) { Response::error('Domain nicht gefunden.', 404); return; }

        $updates = []; $vals = [];
        if (isset($data['use_case'])) {
            $valid = ['community', 'landing_page', 'webinar', 'vsl', 'course', 'general'];
            if (!in_array($data['use_case'], $valid)) { Response::error('Ungültiger use_case.', 422); return; }
            $updates[] = "use_case = ?"; $vals[] = $data['use_case'];
        }
        if (isset($data['slot'])) {
            if (!in_array($data['slot'], ['primary', 'secondary'])) { Response::error('Ungültiger Slot.', 422); return; }
            $slotTaken = $this->db->query("SELECT id FROM custom_domains WHERE webapp_id = ? AND slot = ? AND id != ?", [$webappId, $data['slot'], $id]);
            if (!empty($slotTaken)) { Response::error("Slot '{$data['slot']}' belegt.", 409); return; }
            $updates[] = "slot = ?"; $vals[] = $data['slot'];
        }
        if (empty($updates)) { Response::error('Keine Änderungen.', 422); return; }
        $vals[] = $id;
        $this->db->query("UPDATE custom_domains SET " . implode(', ', $updates) . " WHERE id = ?", $vals);
        Response::success(['message' => 'Domain aktualisiert.']);
    }

    public function delete(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = $GLOBALS['webapp_id'];
        $domain = $this->db->query("SELECT * FROM custom_domains WHERE id = ? AND webapp_id = ?", [$id, $webappId]);
        if (empty($domain)) { Response::error('Domain nicht gefunden.', 404); return; }
        $domain = $domain[0];
        if ($domain->ssl_status === 'active') { $this->revokeSsl($domain->domain); }
        $this->removeNginxVhost($domain->domain);
        $this->db->query("DELETE FROM custom_domains WHERE id = ?", [$id]);
        Response::success(['message' => "Domain '{$domain->domain}' entfernt."]);
    }

    public function lookup(array $params = []): void
    {
        $domain = strtolower(trim($_GET['domain'] ?? ''));
        if (empty($domain)) { Response::error('Domain-Parameter fehlt.', 400); return; }
        $result = $this->db->query(
            "SELECT cd.webapp_id, cd.slot, cd.use_case, cd.ssl_status, w.slug as webapp_slug, w.name as webapp_name, t.id as tenant_id
             FROM custom_domains cd JOIN webapps w ON w.id = cd.webapp_id JOIN tenants t ON t.id = w.tenant_id
             WHERE cd.domain = ? AND cd.verified = 1 AND cd.ssl_status = 'active'", [$domain]);
        if (empty($result)) { Response::error('Domain nicht registriert.', 404); return; }
        Response::success($result[0]);
    }

    public function superadminIndex(array $params = []): void
    {
        $status = $_GET['status'] ?? null;
        $page = max(1, (int)($_GET['page'] ?? 1)); $limit = 50; $offset = ($page - 1) * $limit;
        $where = ""; $p = [];
        if ($status === 'pending') $where = "WHERE cd.ssl_status = 'pending'";
        elseif ($status === 'active') $where = "WHERE cd.ssl_status = 'active' AND cd.verified = 1";
        elseif ($status === 'failed') $where = "WHERE cd.ssl_status = 'failed'";
        elseif ($status === 'unverified') $where = "WHERE cd.verified = 0";

        $domains = $this->db->query("SELECT cd.*, w.name as webapp_name, w.slug as webapp_slug, t.company as tenant_company FROM custom_domains cd JOIN webapps w ON w.id = cd.webapp_id JOIN tenants t ON t.id = w.tenant_id {$where} ORDER BY cd.created_at DESC LIMIT {$limit} OFFSET {$offset}", $p);
        $total = $this->db->query("SELECT COUNT(*) as cnt FROM custom_domains cd {$where}", $p);
        $stats = $this->db->query("SELECT COUNT(*) as total, SUM(CASE WHEN verified = 1 AND ssl_status = 'active' THEN 1 ELSE 0 END) as active, SUM(CASE WHEN ssl_status = 'pending' THEN 1 ELSE 0 END) as pending, SUM(CASE WHEN ssl_status = 'failed' THEN 1 ELSE 0 END) as failed, SUM(CASE WHEN verified = 0 THEN 1 ELSE 0 END) as unverified FROM custom_domains");
        Response::success(['domains' => $domains, 'stats' => $stats[0] ?? null, 'pagination' => ['page' => $page, 'limit' => $limit, 'total' => $total[0]->cnt ?? 0]]);
    }

    public function retrySsl(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $domain = $this->db->query("SELECT * FROM custom_domains WHERE id = ?", [$id]);
        if (empty($domain)) { Response::error('Domain nicht gefunden.', 404); return; }
        $domain = $domain[0];
        if (!$domain->verified) { Response::error('Domain muss erst verifiziert werden.', 422); return; }
        $result = $this->provisionSsl($domain->domain, $domain->webapp_id);
        $this->db->query("UPDATE custom_domains SET ssl_status = ? WHERE id = ?", [$result['success'] ? 'active' : 'failed', $id]);
        Response::success(['ssl_status' => $result['success'] ? 'active' : 'failed', 'message' => $result['message'] ?? '']);
    }

    private function verifyCname(string $domain, string $expectedTarget): bool
    {
        $records = @dns_get_record($domain, DNS_CNAME);
        if (empty($records)) return false;
        foreach ($records as $record) {
            $target = rtrim($record['target'] ?? '', '.');
            if (strtolower($target) === strtolower(rtrim($expectedTarget, '.'))) return true;
        }
        return false;
    }

    private function provisionSsl(string $domain, int $webappId): array
    {
        $d = escapeshellarg($domain);
        shell_exec("sudo /root/.acme.sh/acme.sh --issue -d {$d} --webroot /home/glulando/htdocs/glulando.de/public --keylength 2048 2>&1");
        $certPath = "/root/.acme.sh/{$domain}_ecc/fullchain.cer";
        $keyPath = "/root/.acme.sh/{$domain}_ecc/{$domain}.key";
        if (!file_exists($certPath)) { $certPath = "/root/.acme.sh/{$domain}/fullchain.cer"; $keyPath = "/root/.acme.sh/{$domain}/{$domain}.key"; }
        if (!file_exists($certPath)) return ['success' => false, 'message' => 'SSL konnte nicht ausgestellt werden.'];
        $this->generateNginxVhost($domain, $certPath, $keyPath, $webappId);
        shell_exec("sudo nginx -t 2>&1 && sudo systemctl reload nginx 2>&1");
        return ['success' => true, 'message' => 'SSL aktiv.'];
    }

    private function generateNginxVhost(string $domain, string $certPath, string $keyPath, int $webappId): void
    {
        $vhost = "server {\n    listen 80;\n    server_name {$domain};\n    return 301 https://\$host\$request_uri;\n}\nserver {\n    listen 443 ssl http2;\n    server_name {$domain};\n    ssl_certificate {$certPath};\n    ssl_certificate_key {$keyPath};\n    ssl_protocols TLSv1.2 TLSv1.3;\n    root /home/glulando/htdocs/glulando.de/public;\n    index index.php;\n    location / { try_files \$uri \$uri/ /index.php?\$query_string; }\n    location ~ \\.php\$ { include fastcgi_params; fastcgi_pass unix:/var/run/php/php8.5-fpm.sock; fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name; fastcgi_param HTTP_X_CUSTOM_DOMAIN {$domain}; fastcgi_param HTTP_X_WEBAPP_ID {$webappId}; }\n    location ^~ /.well-known/acme-challenge/ { root /home/glulando/htdocs/glulando.de/public; }\n}\n";
        $filename = str_replace(['/', '\\', '..'], '', $domain);
        file_put_contents("/etc/nginx/sites-enabled/custom_{$filename}.conf", $vhost);
    }

    private function removeNginxVhost(string $domain): void
    {
        $filename = str_replace(['/', '\\', '..'], '', $domain);
        $path = "/etc/nginx/sites-enabled/custom_{$filename}.conf";
        if (file_exists($path)) { unlink($path); shell_exec("sudo nginx -t 2>&1 && sudo systemctl reload nginx 2>&1"); }
    }

    private function revokeSsl(string $domain): void
    {
        $d = escapeshellarg($domain);
        shell_exec("sudo /root/.acme.sh/acme.sh --revoke -d {$d} 2>&1");
        shell_exec("sudo /root/.acme.sh/acme.sh --remove -d {$d} 2>&1");
    }

    private function extractSubdomain(string $domain): string
    {
        $parts = explode('.', $domain);
        return count($parts) > 2 ? $parts[0] : '@';
    }
}
