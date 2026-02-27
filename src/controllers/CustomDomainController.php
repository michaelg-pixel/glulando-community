<?php
/**
 * glulando.de — Custom Domain Controller
 * Phase 5b: Custom Domains (2 pro WebApp) mit CNAME-Verification + Let's Encrypt SSL.
 *
 * Features:
 * - 2 Domains pro WebApp (primary + secondary)
 * - DNS CNAME Verification
 * - SSL via acme.sh (Let's Encrypt)
 * - Nginx Dynamic Vhost Generation
 * - White-Label Support (kein glulando-Branding)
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

    // ─── Member: Meine Custom Domains ───────────────────────

    /**
     * GET /api/v1/domains
     * Alle Custom Domains der aktuellen WebApp auflisten.
     */
    public function index(): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $domains = $this->db->query(
            "SELECT id, domain, slot, use_case, cname_target, ssl_status, verified, verified_at, created_at
             FROM custom_domains
             WHERE webapp_id = ?
             ORDER BY slot ASC",
            [$webappId]
        );

        Response::success(['domains' => $domains]);
    }

    // ─── Admin: Domain hinzufügen ───────────────────────────

    /**
     * POST /api/v1/admin/domains
     * Neue Custom Domain anlegen (max 2 pro WebApp).
     *
     * Body: { "domain": "community.meinbusiness.de", "slot": "primary", "use_case": "community" }
     */
    public function create(): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        // Validierung
        $domain  = trim($data['domain'] ?? '');
        $slot    = $data['slot'] ?? 'primary';
        $useCase = $data['use_case'] ?? null;

        if (empty($domain)) {
            Response::error('Domain ist erforderlich.', 422);
            return;
        }

        // Domain-Format validieren
        if (!preg_match('/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*\.[a-z]{2,}$/i', $domain)) {
            Response::error('Ungültiges Domain-Format.', 422);
            return;
        }

        // Keine glulando-Domains erlauben
        if (str_ends_with(strtolower($domain), '.glulando.de')) {
            Response::error('glulando.de-Subdomains können nicht als Custom Domain verwendet werden.', 422);
            return;
        }

        if (!in_array($slot, ['primary', 'secondary'])) {
            Response::error('Slot muss "primary" oder "secondary" sein.', 422);
            return;
        }

        // Max 2 Domains prüfen
        $count = $this->db->query(
            "SELECT COUNT(*) as cnt FROM custom_domains WHERE webapp_id = ?",
            [$webappId]
        );

        if (($count[0]->cnt ?? 0) >= 2) {
            Response::error('Maximum 2 Custom Domains pro WebApp. Lösche erst eine bestehende Domain.', 409);
            return;
        }

        // Slot-Duplikat prüfen
        $slotExists = $this->db->query(
            "SELECT id FROM custom_domains WHERE webapp_id = ? AND slot = ?",
            [$webappId, $slot]
        );

        if (!empty($slotExists)) {
            Response::error("Slot '{$slot}' ist bereits belegt. Lösche die bestehende Domain oder wähle einen anderen Slot.", 409);
            return;
        }

        // Domain global eindeutig prüfen
        $domainExists = $this->db->query(
            "SELECT id, webapp_id FROM custom_domains WHERE domain = ?",
            [strtolower($domain)]
        );

        if (!empty($domainExists)) {
            Response::error('Diese Domain ist bereits registriert.', 409);
            return;
        }

        // Domain anlegen
        $this->db->query(
            "INSERT INTO custom_domains (webapp_id, domain, slot, use_case, cname_target, ssl_status, verified)
             VALUES (?, ?, ?, ?, 'cname.glulando.de', 'pending', 0)",
            [$webappId, strtolower($domain), $slot, $useCase]
        );

        $domainId = $this->db->lastInsertId();

        Response::success([
            'id'     => $domainId,
            'domain' => strtolower($domain),
            'slot'   => $slot,
            'setup_instructions' => [
                'step_1' => 'Gehe zu deinem DNS-Provider (z.B. Namecheap, Cloudflare, IONOS)',
                'step_2' => 'Erstelle einen CNAME-Eintrag:',
                'host'   => $this->extractSubdomain($domain),
                'type'   => 'CNAME',
                'target' => 'cname.glulando.de',
                'step_3' => 'Warte 1-5 Minuten, dann klicke "DNS prüfen"',
                'step_4' => 'Nach Verifizierung wird SSL automatisch ausgestellt.',
            ],
        ], 201);
    }

    /**
     * POST /api/v1/admin/domains/{id}/verify
     * DNS CNAME Verification durchführen.
     */
    public function verify(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $domain = $this->db->query(
            "SELECT * FROM custom_domains WHERE id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        if (empty($domain)) {
            Response::error('Domain nicht gefunden.', 404);
            return;
        }

        $domain = $domain[0];

        if ($domain->verified) {
            Response::success([
                'verified'   => true,
                'ssl_status' => $domain->ssl_status,
                'message'    => 'Domain bereits verifiziert.',
            ]);
            return;
        }

        $cnameValid = $this->verifyCname($domain->domain, $domain->cname_target);

        if (!$cnameValid) {
            Response::error('DNS CNAME nicht gefunden. Bitte stelle sicher, dass der CNAME-Eintrag auf "' . $domain->cname_target . '" zeigt und die DNS-Propagation abgeschlossen ist (kann bis zu 24h dauern).', 422);
            return;
        }

        $this->db->query(
            "UPDATE custom_domains SET verified = 1, verified_at = NOW(), ssl_status = 'pending' WHERE id = ?",
            [$id]
        );

        $sslResult = $this->provisionSsl($domain->domain, $webappId);

        if ($sslResult['success']) {
            $this->db->query(
                "UPDATE custom_domains SET ssl_status = 'active' WHERE id = ?",
                [$id]
            );
        }

        Response::success([
            'verified'   => true,
            'ssl_status' => $sslResult['success'] ? 'active' : 'pending',
            'message'    => $sslResult['success']
                ? 'Domain verifiziert und SSL aktiv! Die Domain ist jetzt live.'
                : 'Domain verifiziert. SSL wird in den nächsten Minuten ausgestellt.',
        ]);
    }

    /**
     * GET /api/v1/admin/domains/{id}/status
     * Aktuellen Status einer Domain abrufen (SSL, Verification).
     */
    public function status(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $domain = $this->db->query(
            "SELECT id, domain, slot, use_case, cname_target, ssl_status, verified, verified_at, created_at
             FROM custom_domains
             WHERE id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        if (empty($domain)) {
            Response::error('Domain nicht gefunden.', 404);
            return;
        }

        $domain = $domain[0];
        $dnsOk = $domain->verified ? true : $this->verifyCname($domain->domain, $domain->cname_target);

        Response::success([
            'domain'      => $domain,
            'dns_ok'      => $dnsOk,
            'fully_active' => $domain->verified && $domain->ssl_status === 'active',
        ]);
    }

    /**
     * PATCH /api/v1/admin/domains/{id}
     * Domain-Einstellungen bearbeiten (use_case, slot).
     */
    public function update(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $data     = json_decode(file_get_contents('php://input'), true);

        $domain = $this->db->query(
            "SELECT * FROM custom_domains WHERE id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        if (empty($domain)) {
            Response::error('Domain nicht gefunden.', 404);
            return;
        }

        $updates = [];
        $params  = [];

        if (isset($data['use_case'])) {
            $validUseCases = ['community', 'landing_page', 'webinar', 'vsl', 'course', 'general'];
            if (!in_array($data['use_case'], $validUseCases)) {
                Response::error('Ungültiger use_case. Erlaubt: ' . implode(', ', $validUseCases), 422);
                return;
            }
            $updates[] = "use_case = ?";
            $params[]  = $data['use_case'];
        }

        if (isset($data['slot'])) {
            if (!in_array($data['slot'], ['primary', 'secondary'])) {
                Response::error('Slot muss "primary" oder "secondary" sein.', 422);
                return;
            }
            $slotTaken = $this->db->query(
                "SELECT id FROM custom_domains WHERE webapp_id = ? AND slot = ? AND id != ?",
                [$webappId, $data['slot'], $id]
            );
            if (!empty($slotTaken)) {
                Response::error("Slot '{$data['slot']}' ist bereits belegt.", 409);
                return;
            }
            $updates[] = "slot = ?";
            $params[]  = $data['slot'];
        }

        if (empty($updates)) {
            Response::error('Keine Änderungen angegeben.', 422);
            return;
        }

        $params[] = $id;
        $this->db->query(
            "UPDATE custom_domains SET " . implode(', ', $updates) . " WHERE id = ?",
            $params
        );

        Response::success(['message' => 'Domain aktualisiert.']);
    }

    /**
     * DELETE /api/v1/admin/domains/{id}
     * Custom Domain entfernen + SSL cleanup.
     */
    public function delete(int $id): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $domain = $this->db->query(
            "SELECT * FROM custom_domains WHERE id = ? AND webapp_id = ?",
            [$id, $webappId]
        );

        if (empty($domain)) {
            Response::error('Domain nicht gefunden.', 404);
            return;
        }

        $domain = $domain[0];

        if ($domain->ssl_status === 'active') {
            $this->revokeSsl($domain->domain);
        }

        $this->removeNginxVhost($domain->domain);

        $this->db->query(
            "DELETE FROM custom_domains WHERE id = ?",
            [$id]
        );

        Response::success(['message' => "Domain '{$domain->domain}' entfernt."]);
    }

    // ─── Interner Endpunkt: Domain-Lookup für Nginx ─────────

    /**
     * GET /api/v1/internal/domain-lookup?domain=community.meinbusiness.de
     * Wird von Nginx (lua) oder dem Proxy aufgerufen um WebApp-ID zu ermitteln.
     */
    public function lookup(): void
    {
        $domain = strtolower(trim($_GET['domain'] ?? ''));

        if (empty($domain)) {
            Response::error('Domain-Parameter fehlt.', 400);
            return;
        }

        $result = $this->db->query(
            "SELECT cd.webapp_id, cd.slot, cd.use_case, cd.ssl_status,
                    w.slug as webapp_slug, w.name as webapp_name,
                    t.id as tenant_id
             FROM custom_domains cd
             JOIN webapps w ON w.id = cd.webapp_id
             JOIN tenants t ON t.id = w.tenant_id
             WHERE cd.domain = ? AND cd.verified = 1 AND cd.ssl_status = 'active'",
            [$domain]
        );

        if (empty($result)) {
            Response::error('Domain nicht registriert oder nicht aktiv.', 404);
            return;
        }

        Response::success($result[0]);
    }

    // ─── SuperAdmin: Alle Custom Domains ────────────────────

    /**
     * GET /api/v1/superadmin/domains
     * Übersicht aller Custom Domains (SuperAdmin-Dashboard).
     */
    public function superadminIndex(): void
    {
        $status = $_GET['status'] ?? null;
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $limit  = 50;
        $offset = ($page - 1) * $limit;

        $where  = "";
        $params = [];

        if ($status === 'pending') {
            $where = "WHERE cd.ssl_status = 'pending'";
        } elseif ($status === 'active') {
            $where = "WHERE cd.ssl_status = 'active' AND cd.verified = 1";
        } elseif ($status === 'failed') {
            $where = "WHERE cd.ssl_status = 'failed'";
        } elseif ($status === 'unverified') {
            $where = "WHERE cd.verified = 0";
        }

        $domains = $this->db->query(
            "SELECT cd.*, w.name as webapp_name, w.slug as webapp_slug, t.company as tenant_company
             FROM custom_domains cd
             JOIN webapps w ON w.id = cd.webapp_id
             JOIN tenants t ON t.id = w.tenant_id
             {$where}
             ORDER BY cd.created_at DESC
             LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        $total = $this->db->query(
            "SELECT COUNT(*) as cnt FROM custom_domains cd {$where}",
            $params
        );

        $stats = $this->db->query(
            "SELECT
                COUNT(*) as total,
                SUM(CASE WHEN verified = 1 AND ssl_status = 'active' THEN 1 ELSE 0 END) as active,
                SUM(CASE WHEN ssl_status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN ssl_status = 'failed' THEN 1 ELSE 0 END) as failed,
                SUM(CASE WHEN verified = 0 THEN 1 ELSE 0 END) as unverified
             FROM custom_domains"
        );

        Response::success([
            'domains' => $domains,
            'stats'   => $stats[0] ?? null,
            'pagination' => [
                'page'  => $page,
                'limit' => $limit,
                'total' => $total[0]->cnt ?? 0,
            ],
        ]);
    }

    /**
     * POST /api/v1/superadmin/domains/{id}/retry-ssl
     * SSL-Ausstellung erneut versuchen.
     */
    public function retrySsl(int $id): void
    {
        $domain = $this->db->query(
            "SELECT * FROM custom_domains WHERE id = ?",
            [$id]
        );

        if (empty($domain)) {
            Response::error('Domain nicht gefunden.', 404);
            return;
        }

        $domain = $domain[0];

        if (!$domain->verified) {
            Response::error('Domain muss erst per DNS verifiziert werden.', 422);
            return;
        }

        $result = $this->provisionSsl($domain->domain, $domain->webapp_id);

        $this->db->query(
            "UPDATE custom_domains SET ssl_status = ? WHERE id = ?",
            [$result['success'] ? 'active' : 'failed', $id]
        );

        Response::success([
            'ssl_status' => $result['success'] ? 'active' : 'failed',
            'message'    => $result['message'] ?? '',
        ]);
    }

    // ─── Hilfsfunktionen ────────────────────────────────────

    private function verifyCname(string $domain, string $expectedTarget): bool
    {
        $records = @dns_get_record($domain, DNS_CNAME);
        if (empty($records)) return false;

        foreach ($records as $record) {
            $target = rtrim($record['target'] ?? '', '.');
            if (strtolower($target) === strtolower(rtrim($expectedTarget, '.'))) {
                return true;
            }
        }
        return false;
    }

    private function provisionSsl(string $domain, int $webappId): array
    {
        $escapedDomain = escapeshellarg($domain);

        $cmd = "sudo /root/.acme.sh/acme.sh --issue -d {$escapedDomain} --webroot /home/glulando/htdocs/glulando.de/public --keylength 2048 2>&1";
        $output = shell_exec($cmd);

        $certPath = "/root/.acme.sh/{$domain}_ecc/fullchain.cer";
        $keyPath  = "/root/.acme.sh/{$domain}_ecc/{$domain}.key";

        if (!file_exists($certPath)) {
            $certPath = "/root/.acme.sh/{$domain}/fullchain.cer";
            $keyPath  = "/root/.acme.sh/{$domain}/{$domain}.key";
        }

        if (!file_exists($certPath)) {
            error_log("[CustomDomain] SSL failed for {$domain}: {$output}");
            return ['success' => false, 'message' => 'SSL-Zertifikat konnte nicht ausgestellt werden.'];
        }

        $this->generateNginxVhost($domain, $certPath, $keyPath, $webappId);
        shell_exec("sudo nginx -t 2>&1 && sudo systemctl reload nginx 2>&1");

        return ['success' => true, 'message' => 'SSL aktiv, Domain ist live.'];
    }

    private function generateNginxVhost(string $domain, string $certPath, string $keyPath, int $webappId): void
    {
        $date = date('Y-m-d H:i:s');
        $vhostConfig = "# Auto-generated by glulando Custom Domain System\n";
        $vhostConfig .= "# Domain: {$domain} | WebApp: {$webappId} | Generated: {$date}\n\n";
        $vhostConfig .= "server {\n    listen 80;\n    server_name {$domain};\n";
        $vhostConfig .= "    return 301 https://\$host\$request_uri;\n}\n\n";
        $vhostConfig .= "server {\n    listen 443 ssl http2;\n    server_name {$domain};\n\n";
        $vhostConfig .= "    ssl_certificate     {$certPath};\n";
        $vhostConfig .= "    ssl_certificate_key {$keyPath};\n";
        $vhostConfig .= "    ssl_protocols       TLSv1.2 TLSv1.3;\n";
        $vhostConfig .= "    ssl_ciphers         HIGH:!aNULL:!MD5;\n\n";
        $vhostConfig .= "    add_header X-Powered-By \"\";\n\n";
        $vhostConfig .= "    root /home/glulando/htdocs/glulando.de/public;\n";
        $vhostConfig .= "    index index.php;\n\n";
        $vhostConfig .= "    location / {\n        try_files \$uri \$uri/ /index.php?\$query_string;\n    }\n\n";
        $vhostConfig .= "    location ~ \\.php\$ {\n";
        $vhostConfig .= "        include fastcgi_params;\n";
        $vhostConfig .= "        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;\n";
        $vhostConfig .= "        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;\n";
        $vhostConfig .= "        fastcgi_param HTTP_X_CUSTOM_DOMAIN {$domain};\n";
        $vhostConfig .= "        fastcgi_param HTTP_X_WEBAPP_ID {$webappId};\n";
        $vhostConfig .= "    }\n\n";
        $vhostConfig .= "    location ^~ /.well-known/acme-challenge/ {\n";
        $vhostConfig .= "        root /home/glulando/htdocs/glulando.de/public;\n    }\n\n";
        $vhostConfig .= "    access_log /var/log/nginx/custom_{$domain}.access.log;\n";
        $vhostConfig .= "    error_log  /var/log/nginx/custom_{$domain}.error.log;\n}\n";

        $filename = str_replace(['/', '\\', '..'], '', $domain);
        file_put_contents("/etc/nginx/sites-enabled/custom_{$filename}.conf", $vhostConfig);
    }

    private function removeNginxVhost(string $domain): void
    {
        $filename = str_replace(['/', '\\', '..'], '', $domain);
        $path = "/etc/nginx/sites-enabled/custom_{$filename}.conf";
        if (file_exists($path)) {
            unlink($path);
            shell_exec("sudo nginx -t 2>&1 && sudo systemctl reload nginx 2>&1");
        }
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
