<?php
/**
 * glulando.de — WP-Plugin License Controller v1.2 (31.05.2026)
 *
 * Server-Gegenstueck zur Plugin-Boilerplate (license-check.php v1.2+).
 * Bedient die Tabellen wp_plugins / wp_plugin_licenses / wp_plugin_versions /
 * wp_plugin_license_checks / wp_plugin_downloads / wp_plugin_installations /
 * wp_plugin_notices.
 *
 * Endpoints (alle public, kein Auth-Token - Plugin authentifiziert sich per Lizenz-Key):
 *   POST /api/v1/wp-plugin/verify                  - Lizenzpruefung + Health-Daten
 *   POST /api/v1/wp-plugin/check-update            - Update-Pruefung mit Staged Rollout
 *   GET  /api/v1/wp-plugin/download                - ZIP-Download mit signiertem Token
 *   POST /api/v1/webhooks/digistore24/wp-plugin    - DS24-Kauf/Refund (eigener Shop)
 *
 * Versionen:
 *   v1.2 (31.05.2026) - + Health-Tracking (wp/php/mysql/multisite/locale)
 *                       + UPSERT wp_plugin_installations beim verify
 *                       + Staged Rollout in check-update (deterministischer Hash)
 *                       + active Notices (wp_plugin_notices) + Kompatibilitaets-
 *                       Warnungen werden im verify-Response mitgesendet.
 *   v1.1 (31.05.2026) - + check-update, + download (HMAC-Token, 10min TTL).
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

    /** Staged Rollout: Dauer in Stunden bis 100%. */
    private const ROLLOUT_FULL_HOURS = 48;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ================================================================
    // VERIFY  -  POST /api/v1/wp-plugin/verify
    // Body (JSON): { license_key, domain, plugin_slug, plugin_version,
    //                wp_version?, php_version?, mysql_version?,
    //                multisite?, locale? }
    // Antwort:     { data: { valid, status, plan,
    //                         compatibility_notice?, notices? } }
    // ================================================================
    public function verify(array $params = []): void
    {
        $body    = json_decode(file_get_contents('php://input'), true) ?? [];
        $key     = strtoupper(trim((string)($body['license_key'] ?? '')));
        $domain  = $this->normalizeDomain((string)($body['domain'] ?? ''));
        $slug    = trim((string)($body['plugin_slug'] ?? ''));
        $version = substr(trim((string)($body['plugin_version'] ?? '')), 0, 20);

        // Health-Daten (alle optional, alte Plugins senden sie noch nicht)
        $wpVer    = substr(trim((string)($body['wp_version']    ?? '')), 0, 20);
        $phpVer   = substr(trim((string)($body['php_version']   ?? '')), 0, 20);
        $mysqlVer = substr(trim((string)($body['mysql_version'] ?? '')), 0, 40);
        $multi    = !empty($body['multisite']) ? 1 : 0;
        $locale   = substr(trim((string)($body['locale']        ?? '')), 0, 20);

        if ($key === '') { $this->respondVerify(false, 'invalid', '', $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale); return; }

        $lic = $this->db->queryOne("SELECT * FROM wp_plugin_licenses WHERE license_key = ?", [$key]);
        if (!$lic) { $this->respondVerify(false, 'invalid', '', $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale); return; }

        // Plugin-Zuordnung pruefen (Key von Plugin A darf nicht in Plugin B laufen)
        $plugin = $this->db->queryOne("SELECT id, slug, plans FROM wp_plugins WHERE id = ?", [(int)$lic->plugin_id]);
        if ($slug !== '' && $plugin && strcasecmp($plugin->slug, $slug) !== 0) {
            $this->respondVerify(false, 'invalid', '', $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale);
            return;
        }

        // Status / Ablauf
        if ($lic->status !== 'active') {
            $this->respondVerify(false, (string)$lic->status, (string)($lic->plan ?? ''), $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale);
            return;
        }
        if (!empty($lic->expires_at) && strtotime($lic->expires_at) < time()) {
            $this->db->execute("UPDATE wp_plugin_licenses SET status = 'expired' WHERE id = ?", [(int)$lic->id]);
            $this->respondVerify(false, 'expired', (string)($lic->plan ?? ''), $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale);
            return;
        }

        // Domain-Limit (max_domains + domains JSON)
        $domains = json_decode((string)($lic->domains ?? '[]'), true);
        if (!is_array($domains)) $domains = [];
        if ($domain !== '' && !in_array($domain, $domains, true)) {
            if (count($domains) >= (int)$lic->max_domains) {
                $this->respondVerify(false, 'domain_limit', (string)($lic->plan ?? ''), $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale, 'invalid');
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

        // Installations-Upsert (aktueller Stand pro Domain)
        if ($plugin && $domain !== '') {
            $this->upsertInstallation((int)$plugin->id, $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale);
        }

        $plan = (string)($lic->plan ?? '') !== '' ? (string)$lic->plan : 'pro';

        // Kompatibilitaets-Notice + aktive Notices fuer dieses Plugin
        $extras = [];
        if ($plugin) {
            $compat = $this->buildCompatibilityNotice((int)$plugin->id, $wpVer, $phpVer);
            if ($compat !== '') $extras['compatibility_notice'] = $compat;
            $notices = $this->fetchActiveNotices((int)$plugin->id, $version);
            if (!empty($notices)) $extras['notices'] = $notices;
        }

        $this->respondVerify(true, 'active', $plan, $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale, null, $extras);
    }

    /** Einheitliche Antwort + Logging in wp_plugin_license_checks. */
    private function respondVerify(
        bool $valid, string $status, string $plan,
        string $key, string $domain, string $version,
        string $wpVer = '', string $phpVer = '', string $mysqlVer = '',
        int $multi = 0, string $locale = '',
        ?string $resultOverride = null, array $extras = []
    ): void {
        $result = $resultOverride ?? match ($status) {
            'active'   => 'valid',
            'expired'  => 'expired',
            'refunded', 'suspended' => 'revoked',
            'pending'  => 'pending',
            default    => 'invalid',
        };
        try {
            $this->db->insert(
                "INSERT INTO wp_plugin_license_checks
                    (license_key, domain, ip, plugin_version, wp_version, php_version, mysql_version, multisite, locale, result)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [$key, $domain, $_SERVER['REMOTE_ADDR'] ?? null, $version,
                 $wpVer ?: null, $phpVer ?: null, $mysqlVer ?: null, $multi, $locale ?: null, $result]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginVerify] Log-Fehler: ' . $e->getMessage());
        }
        Response::success(array_merge(['valid' => $valid, 'status' => $status, 'plan' => $plan], $extras));
    }

    /** UPSERT in wp_plugin_installations - eine Zeile pro Domain pro Plugin. */
    private function upsertInstallation(
        int $pluginId, string $key, string $domain, string $version,
        string $wpVer, string $phpVer, string $mysqlVer, int $multi, string $locale
    ): void {
        try {
            $this->db->execute(
                "INSERT INTO wp_plugin_installations
                    (plugin_id, license_key, domain, plugin_version, wp_version, php_version, mysql_version, multisite, locale)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    license_key    = VALUES(license_key),
                    plugin_version = VALUES(plugin_version),
                    wp_version     = VALUES(wp_version),
                    php_version    = VALUES(php_version),
                    mysql_version  = VALUES(mysql_version),
                    multisite      = VALUES(multisite),
                    locale         = VALUES(locale),
                    last_seen_at   = CURRENT_TIMESTAMP",
                [$pluginId, $key, $domain, $version ?: null,
                 $wpVer ?: null, $phpVer ?: null, $mysqlVer ?: null, $multi, $locale ?: null]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginVerify] Installations-Upsert-Fehler: ' . $e->getMessage());
        }
    }

    /** Baut eine deutsche Kompatibilitaets-Warnung, wenn das naechste Release WP/PHP des Kunden droppt. */
    private function buildCompatibilityNotice(int $pluginId, string $wpVer, string $phpVer): string
    {
        if ($wpVer === '' && $phpVer === '') return '';
        $latest = $this->db->queryOne(
            "SELECT min_wp_version, min_php_version FROM wp_plugin_versions
             WHERE plugin_id = ? AND is_stable = 1
             ORDER BY released_at DESC, id DESC LIMIT 1",
            [$pluginId]
        );
        if (!$latest) return '';
        $warnings = [];
        if ($wpVer !== '' && !empty($latest->min_wp_version) && version_compare($wpVer, (string)$latest->min_wp_version, '<')) {
            $warnings[] = "Deine WordPress-Version {$wpVer} ist aelter als die minimal unterstuetzte Version {$latest->min_wp_version}. Bitte WordPress aktualisieren.";
        }
        if ($phpVer !== '' && !empty($latest->min_php_version) && version_compare($phpVer, (string)$latest->min_php_version, '<')) {
            $warnings[] = "Deine PHP-Version {$phpVer} ist aelter als die minimal unterstuetzte Version {$latest->min_php_version}. Bitte den Hoster um ein PHP-Upgrade bitten.";
        }
        return implode(' ', $warnings);
    }

    /** Holt aktive Notices fuer das Plugin (alle Notices ODER plugin-spezifische, ggf. Version-gefiltert). */
    private function fetchActiveNotices(int $pluginId, string $currentVersion): array
    {
        try {
            $rows = $this->db->query(
                "SELECT id, title, message, level, cta_label, cta_url, target_versions
                 FROM wp_plugin_notices
                 WHERE active = 1
                   AND (plugin_id = ? OR plugin_id IS NULL)
                   AND (starts_at IS NULL OR starts_at <= NOW())
                   AND (expires_at IS NULL OR expires_at > NOW())
                 ORDER BY created_at DESC
                 LIMIT 5",
                [$pluginId]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginVerify] Notice-Lookup Fehler: ' . $e->getMessage());
            return [];
        }
        $out = [];
        foreach ((array)$rows as $r) {
            // Version-Filter clientseitig
            if (!empty($r->target_versions)) {
                $list = json_decode((string)$r->target_versions, true);
                if (is_array($list) && !in_array($currentVersion, $list, true)) continue;
            }
            $out[] = [
                'id'        => (int)$r->id,
                'title'     => (string)$r->title,
                'message'   => (string)$r->message,
                'level'     => (string)$r->level,
                'cta_label' => (string)($r->cta_label ?? ''),
                'cta_url'   => (string)($r->cta_url ?? ''),
            ];
        }
        return $out;
    }

    // ================================================================
    // CHECK-UPDATE  -  POST /api/v1/wp-plugin/check-update
    // Body (JSON): { license_key, plugin_slug, current_version }
    // Antwort: { data: { has_update, new_version, download_url, package_size,
    //                    changelog, released_at, requires_wp, requires_php,
    //                    sha256? } }
    //
    // Staged Rollout: Phase 'paused' = niemand bekommt Update.
    //                 Phase 'staged' = % der Lizenzen, deterministisch per
    //                                  Hash(license_key + version).
    //                 Phase 'full'   = alle.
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

        // Neueste stabile Version aus wp_plugin_versions
        $latest = $this->db->queryOne(
            "SELECT version, changelog, file_path, file_size, sha256,
                    min_wp_version, min_php_version, released_at,
                    rollout_phase, rollout_percent, rollout_started_at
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

        // Staged-Rollout-Gate
        if ($latest && !$this->isInRollout($key, $latest)) {
            Response::success(['has_update' => false]);
            return;
        }

        // Datei-Pfad ermitteln (Version-Tabelle hat Vorrang, sonst Plugin-Stammeintrag)
        $filePath = $latest->file_path ?? $plugin->zip_path ?? null;
        $size     = (int)($latest->file_size ?? 0);
        if ($size === 0 && is_string($filePath) && is_file($filePath)) {
            $size = (int)@filesize($filePath);
        }
        if ($size === 0) $size = (int)($plugin->zip_size ?? 0);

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
            'sha256'        => (string)($latest->sha256 ?? ''),
        ]);
    }

    /**
     * Entscheidet, ob die Lizenz das Update sehen darf (Staged Rollout).
     * Deterministisch: gleicher Lizenz-Key + gleiche Version -> gleiches Bucket.
     * Bucket 0-99 wird aus dem Hash gezogen; aktuelles Rollout-% kommt aus dem
     * Verlauf seit rollout_started_at (Phase 'staged' nur).
     */
    private function isInRollout(string $key, object $version): bool
    {
        $phase = (string)($version->rollout_phase ?? 'full');
        if ($phase === 'full')   return true;
        if ($phase === 'paused') return false;

        // staged: aktuelles Limit-Prozent berechnen
        $cap = (int)($version->rollout_percent ?? 100);
        if ($cap <= 0)  return false;
        if ($cap >= 100) return true;

        // Bucket aus Lizenz+Version (deterministisch, 0..99)
        $bucket = (int)(hexdec(substr(md5($key . '|' . (string)$version->version), 0, 8)) % 100);
        return $bucket < $cap;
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

        if (!$this->isLicenseUsableForUpdate($key, (int)$plugin->id)) {
            http_response_code(403); echo 'License not valid.'; return;
        }

        $row = $this->db->queryOne(
            "SELECT file_path FROM wp_plugin_versions WHERE plugin_id = ? AND version = ? ORDER BY id DESC LIMIT 1",
            [(int)$plugin->id, $version]
        );
        $filePath = $row->file_path ?? $plugin->zip_path ?? null;
        if (!$filePath || !is_file($filePath)) {
            error_log("[WpPluginDownload] Datei fehlt: plugin={$slug} version={$version} path=" . (string)$filePath);
            http_response_code(404); echo 'Package missing.'; return;
        }

        try {
            $this->db->insert(
                "INSERT INTO wp_plugin_downloads (license_key, plugin_id, version, ip) VALUES (?, ?, ?, ?)",
                [$key, (int)$plugin->id, $version, $_SERVER['REMOTE_ADDR'] ?? null]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginDownload] Log-Fehler: ' . $e->getMessage());
        }

        $filename = (string)($plugin->zip_filename ?? ($slug . '-' . $version . '.zip'));
        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
        if ($safeName === '') $safeName = $slug . '.zip';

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
