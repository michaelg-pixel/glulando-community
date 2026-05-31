<?php
/**
 * glulando.de — WP-Plugin License Controller v1.1 (31.05.2026)
 *
 * Server-Gegenstueck zur Plugin-Boilerplate (license-check.php v1.1+).
 * Bedient die Tabellen wp_plugins / wp_plugin_licenses / wp_plugin_versions /
 * wp_plugin_license_checks / wp_plugin_downloads.
 *
 * Endpoints (alle public, kein Auth-Token — Plugin authentifiziert sich per Lizenz-Key):
 *   POST /api/v1/wp-plugin/verify                  - Lizenzpruefung
 *   POST /api/v1/wp-plugin/check-update            - Update-Pruefung (Plugin fragt Server)
 *   GET  /api/v1/wp-plugin/download                - ZIP-Download mit signiertem Token
 *   POST /api/v1/webhooks/digistore24/wp-plugin    - DS24-Kauf/Refund (eigener Shop)
 *
 * Unterschied zum Member-Webhook: KEIN webapp/tenant-Kontext. Plugin-Kaeufe sind
 * global (eigener Shop). Plugin-Zuordnung ueber wp_plugins.ds24_product_id;
 * Plan kommt aus wp_plugins.plans (Mapping product_id->plan, Fallback 'pro').
 *
 * Versionen:
 *   v1.1 (31.05.2026) - + check-update, + download (HMAC-Token, 10min TTL),
 *                       + Logging in wp_plugin_downloads, + Trial-Fallback im verify
 *                       (status='active' + plan='trial' wird ausgeliefert).
 *   v1.0 (25.05.2026) - Erstfassung Verify + DS24-Webhook.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;

class WpPluginLicenseController
{
    private Database $db;

    /** Download-Token TTL (Sekunden). Kurz halten, damit Links nicht weitergegeben werden. */
    private const DOWNLOAD_TTL = 600;

    /** platform_settings-Key fuer das HMAC-Geheimnis (wird bei Bedarf automatisch erzeugt). */
    private const SECRET_KEY = 'wp_plugin_download_secret';

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ================================================================
    // VERIFY  -  POST /api/v1/wp-plugin/verify
    // Body (JSON): { license_key, domain, plugin_slug, plugin_version }
    // Antwort:     { data: { valid, status, plan } }
    // ================================================================
    public function verify(array $params = []): void
    {
        $body    = json_decode(file_get_contents('php://input'), true) ?? [];
        $key     = strtoupper(trim((string)($body['license_key'] ?? '')));
        $domain  = $this->normalizeDomain((string)($body['domain'] ?? ''));
        $slug    = trim((string)($body['plugin_slug'] ?? ''));
        $version = substr(trim((string)($body['plugin_version'] ?? '')), 0, 20);

        if ($key === '') { $this->respondVerify(false, 'invalid', '', $key, $domain, $version); return; }

        $lic = $this->db->queryOne("SELECT * FROM wp_plugin_licenses WHERE license_key = ?", [$key]);
        if (!$lic) { $this->respondVerify(false, 'invalid', '', $key, $domain, $version); return; }

        // Plugin-Zuordnung pruefen (Key von Plugin A darf nicht in Plugin B laufen)
        $plugin = $this->db->queryOne("SELECT id, slug, plans FROM wp_plugins WHERE id = ?", [(int)$lic->plugin_id]);
        if ($slug !== '' && $plugin && strcasecmp($plugin->slug, $slug) !== 0) {
            $this->respondVerify(false, 'invalid', '', $key, $domain, $version);
            return;
        }

        // Status / Ablauf
        if ($lic->status !== 'active') {
            $this->respondVerify(false, (string)$lic->status, (string)($lic->plan ?? ''), $key, $domain, $version);
            return;
        }
        if (!empty($lic->expires_at) && strtotime($lic->expires_at) < time()) {
            $this->db->execute("UPDATE wp_plugin_licenses SET status = 'expired' WHERE id = ?", [(int)$lic->id]);
            $this->respondVerify(false, 'expired', (string)($lic->plan ?? ''), $key, $domain, $version);
            return;
        }

        // Domain-Limit (max_domains + domains JSON)
        $domains = json_decode((string)($lic->domains ?? '[]'), true);
        if (!is_array($domains)) $domains = [];
        if ($domain !== '' && !in_array($domain, $domains, true)) {
            if (count($domains) >= (int)$lic->max_domains) {
                $this->respondVerify(false, 'domain_limit', (string)($lic->plan ?? ''), $key, $domain, $version, 'invalid');
                return;
            }
            $domains[] = $domain;
            $this->db->execute("UPDATE wp_plugin_licenses SET domains = ? WHERE id = ?", [json_encode($domains), (int)$lic->id]);
        }

        // Erfolg
        $this->db->execute(
            "UPDATE wp_plugin_licenses SET last_check_at = NOW(), activated_at = COALESCE(activated_at, NOW()) WHERE id = ?",
            [(int)$lic->id]
        );
        $plan = (string)($lic->plan ?? '') !== '' ? (string)$lic->plan : 'pro';
        $this->respondVerify(true, 'active', $plan, $key, $domain, $version);
    }

    /** Einheitliche Antwort + Logging in wp_plugin_license_checks. */
    private function respondVerify(bool $valid, string $status, string $plan, string $key, string $domain, string $version, ?string $resultOverride = null): void
    {
        $result = $resultOverride ?? match ($status) {
            'active'   => 'valid',
            'expired'  => 'expired',
            'refunded', 'suspended' => 'revoked',
            'pending'  => 'pending',
            default    => 'invalid',
        };
        try {
            $this->db->insert(
                "INSERT INTO wp_plugin_license_checks (license_key, domain, ip, plugin_version, result) VALUES (?, ?, ?, ?, ?)",
                [$key, $domain, $_SERVER['REMOTE_ADDR'] ?? null, $version, $result]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginVerify] Log-Fehler: ' . $e->getMessage());
        }
        Response::success(['valid' => $valid, 'status' => $status, 'plan' => $plan]);
    }

    // ================================================================
    // CHECK-UPDATE  -  POST /api/v1/wp-plugin/check-update
    // Body (JSON): { license_key, plugin_slug, current_version }
    // Antwort: { data: { has_update, new_version, download_url, package_size,
    //                    changelog, released_at, requires_wp, requires_php } }
    //
    // Hinweis: Wenn keine gueltige Lizenz vorliegt, antworten wir NICHT mit Fehler,
    // sondern mit has_update=false. Das verhindert, dass abgelaufene Lizenzen
    // mit WP-Update-Notices nerven; die "Lizenz abgelaufen"-Notice kommt vom verify.
    // ================================================================
    public function checkUpdate(array $params = []): void
    {
        $body    = json_decode(file_get_contents('php://input'), true) ?? [];
        $key     = strtoupper(trim((string)($body['license_key'] ?? '')));
        $slug    = trim((string)($body['plugin_slug'] ?? ''));
        $current = (string)($body['current_version'] ?? '0.0.0');

        if ($slug === '') { Response::error('plugin_slug required', 400); return; }

        $plugin = $this->db->queryOne("SELECT * FROM wp_plugins WHERE slug = ?", [$slug]);
        if (!$plugin) { Response::success(['has_update' => false]); return; }

        // Lizenz pruefen (soft-fail: ohne gueltige Lizenz kein Update-Hinweis)
        if (!$this->isLicenseUsableForUpdate($key, (int)$plugin->id)) {
            Response::success(['has_update' => false]);
            return;
        }

        // Neueste stabile Version aus wp_plugin_versions; Fallback auf wp_plugins.current_version
        $latest = $this->db->queryOne(
            "SELECT version, changelog, file_path, min_wp_version, min_php_version, released_at
             FROM wp_plugin_versions
             WHERE plugin_id = ? AND is_stable = 1
             ORDER BY released_at DESC, id DESC LIMIT 1",
            [(int)$plugin->id]
        );

        $newVersion = $latest->version ?? (string)($plugin->current_version ?? '');
        if ($newVersion === '' || version_compare($current, $newVersion, '>=')) {
            Response::success(['has_update' => false]);
            return;
        }

        // Datei-Pfad ermitteln (Version-Tabelle hat Vorrang, sonst Plugin-Stammeintrag)
        $filePath = $latest->file_path ?? $plugin->zip_path ?? null;
        $size     = is_string($filePath) && is_file($filePath) ? (int)@filesize($filePath) : (int)($plugin->zip_size ?? 0);

        $token   = $this->makeDownloadToken($key, $slug, $newVersion);
        $baseUrl = $this->buildBaseUrl();

        Response::success([
            'has_update'    => true,
            'new_version'   => $newVersion,
            'download_url'  => $baseUrl . '/api/v1/wp-plugin/download?token=' . $token,
            'package_size'  => $size,
            'changelog'     => (string)($latest->changelog ?? $plugin->changelog ?? ''),
            'released_at'   => (string)($latest->released_at ?? $plugin->version_released_at ?? ''),
            'requires_wp'   => (string)($latest->min_wp_version ?? ''),
            'requires_php'  => (string)($latest->min_php_version ?? ''),
        ]);
    }

    /** Pruefung, ob die Lizenz zum Plugin gehoert UND aktiv ist (ohne neuen Domain-Eintrag). */
    private function isLicenseUsableForUpdate(string $key, int $pluginId): bool
    {
        if ($key === '') return false;
        $lic = $this->db->queryOne("SELECT * FROM wp_plugin_licenses WHERE license_key = ?", [$key]);
        if (!$lic) return false;
        if ((int)$lic->plugin_id !== $pluginId) return false;
        if ($lic->status !== 'active') return false;
        if (!empty($lic->expires_at) && strtotime($lic->expires_at) < time()) return false;
        return true;
    }

    // ================================================================
    // DOWNLOAD  -  GET /api/v1/wp-plugin/download?token=XXX
    // Streamt das ZIP. Token = base64url(json) . '.' . hmac.
    // ================================================================
    public function download(array $params = []): void
    {
        $token = (string)($_GET['token'] ?? '');
        $payload = $this->verifyDownloadToken($token);
        if (!$payload) { http_response_code(403); echo 'Invalid or expired token.'; return; }

        $key     = strtoupper((string)($payload['k'] ?? ''));
        $slug    = (string)($payload['s'] ?? '');
        $version = (string)($payload['v'] ?? '');

        $plugin = $this->db->queryOne("SELECT * FROM wp_plugins WHERE slug = ?", [$slug]);
        if (!$plugin) { http_response_code(404); echo 'Plugin not found.'; return; }

        // Lizenz erneut pruefen (Token allein reicht nicht — Lizenz koennte zwischenzeitlich refunded sein)
        if (!$this->isLicenseUsableForUpdate($key, (int)$plugin->id)) {
            http_response_code(403); echo 'License not valid.'; return;
        }

        // Datei-Pfad: erst Versionseintrag, dann Plugin-Stamm
        $row = $this->db->queryOne(
            "SELECT file_path FROM wp_plugin_versions WHERE plugin_id = ? AND version = ? ORDER BY id DESC LIMIT 1",
            [(int)$plugin->id, $version]
        );
        $filePath = $row->file_path ?? $plugin->zip_path ?? null;
        if (!$filePath || !is_file($filePath)) {
            error_log("[WpPluginDownload] Datei fehlt: plugin={$slug} version={$version} path=" . (string)$filePath);
            http_response_code(404); echo 'Package missing.'; return;
        }

        // Logging
        try {
            $this->db->insert(
                "INSERT INTO wp_plugin_downloads (license_key, plugin_id, version, ip) VALUES (?, ?, ?, ?)",
                [$key, (int)$plugin->id, $version, $_SERVER['REMOTE_ADDR'] ?? null]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginDownload] Log-Fehler: ' . $e->getMessage());
        }

        // Streamen
        $filename = (string)($plugin->zip_filename ?? ($slug . '-' . $version . '.zip'));
        // Sicherheit: nur ASCII-Dateiname im Header
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
        if ($safeName === '') $safeName = $slug . '.zip';

        // Output-Buffer leeren, falls aktiv
        while (ob_get_level() > 0) { ob_end_clean(); }

        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $safeName . '"');
        header('Content-Length: ' . (int)filesize($filePath));
        header('Cache-Control: private, max-age=0, no-cache');
        header('Pragma: no-cache');

        readfile($filePath);
        exit;
    }

    /** HMAC-signiertes Token: base64url(json).hex(hmac). */
    private function makeDownloadToken(string $key, string $slug, string $version): string
    {
        $payload = [
            'k'   => $key,
            's'   => $slug,
            'v'   => $version,
            'exp' => time() + self::DOWNLOAD_TTL,
        ];
        $body = $this->b64urlEncode((string)json_encode($payload));
        $sig  = hash_hmac('sha256', $body, $this->getDownloadSecret());
        return $body . '.' . $sig;
    }

    /** Liefert das entschluesselte Payload bei gueltiger Signatur + nicht abgelaufenem TTL. */
    private function verifyDownloadToken(string $token): ?array
    {
        if ($token === '' || !str_contains($token, '.')) return null;
        [$body, $sig] = explode('.', $token, 2);
        $expected = hash_hmac('sha256', $body, $this->getDownloadSecret());
        if (!hash_equals($expected, $sig)) return null;
        $data = json_decode($this->b64urlDecode($body), true);
        if (!is_array($data)) return null;
        if (empty($data['exp']) || (int)$data['exp'] < time()) return null;
        return $data;
    }

    /** Holt das HMAC-Geheimnis aus platform_settings, erzeugt es bei Bedarf. */
    private function getDownloadSecret(): string
    {
        static $cached = null;
        if ($cached !== null) return $cached;
        try {
            $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ?", [self::SECRET_KEY]);
            if ($row && !empty($row->value)) { return $cached = (string)$row->value; }
        } catch (\Throwable $e) {
            error_log('[WpPlugin] Secret-Lookup Fehler: ' . $e->getMessage());
        }
        // Generieren + persistieren
        try {
            $new = bin2hex(random_bytes(32));
            $this->db->execute(
                "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                [self::SECRET_KEY, $new]
            );
            return $cached = $new;
        } catch (\Throwable $e) {
            error_log('[WpPlugin] Secret-Erzeugung fehlgeschlagen, Fallback auf APP_KEY: ' . $e->getMessage());
            return $cached = (string)(getenv('APP_KEY') ?: 'glulando-fallback-secret');
        }
    }

    private function b64urlEncode(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
    private function b64urlDecode(string $s): string
    {
        $pad = strlen($s) % 4;
        if ($pad) $s .= str_repeat('=', 4 - $pad);
        return (string)base64_decode(strtr($s, '-_', '+/'), true);
    }

    private function buildBaseUrl(): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host   = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        return $scheme . '://' . $host;
    }

    // ================================================================
    // DS24-WEBHOOK - POST /api/v1/webhooks/digistore24/wp-plugin
    // ================================================================
    public function digistoreWebhook(array $params = []): void
    {
        $data = $_POST;
        if (!$this->verifyIpn($data)) {
            error_log('[WpPluginDS24] Ungueltige IPN-Signatur');
            Response::error('Ungueltige Signatur.', 403);
            return;
        }

        $event     = (string)($data['event'] ?? '');
        $email     = trim((string)($data['email'] ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id'] ?? '');
        $firstName = (string)($data['address_first_name'] ?? '');
        $lastName  = (string)($data['address_last_name'] ?? '');

        error_log("[WpPluginDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Order: {$orderId}");

        $plugin = $this->db->queryOne("SELECT * FROM wp_plugins WHERE ds24_product_id = ?", [$productId]);
        if (!$plugin) {
            error_log("[WpPluginDS24] Kein Plugin fuer Produkt {$productId} - ignoriert");
            Response::success(['message' => 'No matching plugin']);
            return;
        }

        match ($event) {
            'payment', 'subscription_payment' => $this->handlePayment($plugin, $email, $productId, $orderId, $firstName, $lastName),
            'refund', 'chargeback' => $this->handleRefund($orderId),
            default => error_log("[WpPluginDS24] Unbehandelter Event: {$event}"),
        };

        Response::success(['message' => 'OK']);
    }

    private function handlePayment(object $plugin, string $email, string $productId, string $orderId, string $firstName, string $lastName): void
    {
        if ($email === '' || $orderId === '') return;

        $existing = $this->db->queryOne("SELECT id, status FROM wp_plugin_licenses WHERE ds24_order_id = ?", [$orderId]);
        if ($existing) {
            if ($existing->status !== 'active') {
                $this->db->execute("UPDATE wp_plugin_licenses SET status = 'active' WHERE id = ?", [(int)$existing->id]);
            }
            error_log("[WpPluginDS24] Order {$orderId} bereits vorhanden (Lizenz #{$existing->id})");
            return;
        }

        $plan = $this->mapPlan($plugin, $productId);
        $key  = $this->generateUniqueKey();

        $licId = $this->db->insert(
            "INSERT INTO wp_plugin_licenses
                (plugin_id, license_key, customer_email, plan, max_domains, domains, ds24_order_id, status, purchased_at, activated_at)
             VALUES (?, ?, ?, ?, 1, '[]', ?, 'active', NOW(), NOW())",
            [(int)$plugin->id, $key, $email, $plan, $orderId]
        );

        $this->sendLicenseMail($email, $firstName, $lastName, $plugin, $key, $plan);
        error_log("[WpPluginDS24] Lizenz #{$licId} angelegt: {$key} ({$plan}) fuer {$email}");
    }

    private function handleRefund(string $orderId): void
    {
        if ($orderId === '') return;
        $lic = $this->db->queryOne("SELECT id FROM wp_plugin_licenses WHERE ds24_order_id = ?", [$orderId]);
        if (!$lic) { error_log("[WpPluginDS24] Refund: keine Lizenz zu Order {$orderId}"); return; }
        $this->db->execute("UPDATE wp_plugin_licenses SET status = 'refunded' WHERE id = ?", [(int)$lic->id]);
        error_log("[WpPluginDS24] Lizenz #{$lic->id} auf 'refunded' gesetzt (Order {$orderId})");
    }

    /** Plan aus wp_plugins.plans (Mapping product_id->plan), sonst 'pro'. */
    private function mapPlan(object $plugin, string $productId): string
    {
        $plans = json_decode((string)($plugin->plans ?? ''), true);
        if (is_array($plans)) {
            if (isset($plans[$productId]) && is_string($plans[$productId])) return $plans[$productId];
            foreach ($plans as $row) {
                if (is_array($row) && (string)($row['product_id'] ?? '') === $productId && !empty($row['plan'])) {
                    return (string)$row['plan'];
                }
            }
        }
        return 'pro';
    }

    private function generateUniqueKey(): string
    {
        do {
            $key = $this->generateKey();
            $hit = $this->db->queryOne("SELECT id FROM wp_plugin_licenses WHERE license_key = ?", [$key]);
        } while ($hit);
        return $key;
    }

    private function generateKey(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // ohne 0/O/1/I
        $groups = [];
        for ($g = 0; $g < 4; $g++) {
            $s = '';
            for ($i = 0; $i < 4; $i++) $s .= $chars[random_int(0, strlen($chars) - 1)];
            $groups[] = $s;
        }
        return 'GLPL-' . implode('-', $groups);
    }

    private function sendLicenseMail(string $email, string $firstName, string $lastName, object $plugin, string $key, string $plan): void
    {
        $name = trim("{$firstName} {$lastName}") ?: 'Kunde';
        $subject = "Dein Lizenz-Key fuer {$plugin->name}";
        $body = "Hallo {$name},\n\n"
              . "vielen Dank fuer deinen Kauf von \"{$plugin->name}\"!\n\n"
              . "Dein Lizenz-Key:\n{$key}\n\n"
              . "So aktivierst du ihn:\n"
              . "1. Plugin in WordPress installieren und aktivieren\n"
              . "2. Einstellungen -> {$plugin->name} Lizenz oeffnen\n"
              . "3. Key eintragen und speichern\n\n"
              . "Updates erhaeltst du ab jetzt automatisch ueber WordPress.\n\n"
              . "Viel Erfolg!\n";
        try {
            (new MailService())->send($email, $subject, $body);
        } catch (\Throwable $e) {
            error_log('[WpPluginDS24] Mail-Fehler: ' . $e->getMessage());
        }
    }

    /**
     * Globale DS24-IPN-Signaturpruefung (sha1, wie MemberDigistoreController).
     * Passphrase aus ENV DIGISTORE_IPN_PASSWORD oder platform_settings.digistore_ipn_password.
     * Ohne Passphrase: WARN + durchlassen (Setup-Phase) - analog Member-Webhook.
     */
    private function verifyIpn(array $data): bool
    {
        $ipnPassword = getenv('DIGISTORE_IPN_PASSWORD') ?: '';
        if ($ipnPassword === '') {
            try {
                $row = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'digistore_ipn_password'");
                if ($row && !empty($row->value)) $ipnPassword = (string)$row->value;
            } catch (\Throwable $e) {
                error_log('[WpPluginDS24] IPN-Lookup Fehler: ' . $e->getMessage());
            }
        }
        if ($ipnPassword === '') {
            error_log('[WpPluginDS24] WARN: Keine IPN-Passphrase konfiguriert - Signatur wird NICHT geprueft.');
            return true;
        }

        $shaSign = $data['sha_sign'] ?? '';
        unset($data['sha_sign']);
        ksort($data);
        $signString = '';
        foreach ($data as $key => $value) {
            if ($value !== '') $signString .= strtoupper($key) . '=' . $value . $ipnPassword;
        }
        return hash_equals(strtoupper(sha1($signString)), strtoupper((string)$shaSign));
    }

    private function normalizeDomain(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST) ?: $url;
        return preg_replace('/^www\./i', '', strtolower(trim($host)));
    }
}
