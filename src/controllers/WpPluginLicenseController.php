<?php
/**
 * glulando.de - WP-Plugin License Controller v1.4 (12.07.2026)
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
 * ----------------------------------------------------------------------
 * LIZENZ-SCOPES (NEU in v1.4) - "Ein Key fuer alles"
 * ----------------------------------------------------------------------
 * wp_plugin_licenses.scope entscheidet, welche Plugins ein Key freischaltet:
 *
 *   'single'  Nur das Plugin in plugin_id. (Klassisches Einzelprodukt.)
 *   'all'     ALLE Plugins - auch die, die es noch gar nicht gibt.
 *             Das ist die "Pilot Suite". Ein neues Plugin ist damit fuer
 *             jeden Suite-Kunden sofort freigeschaltet, ohne DB-Pflege.
 *   'bundle'  Nur die IDs in scope_plugin_ids (JSON-Array). Fuer feste
 *             Pakete, die bewusst NICHT mitwachsen sollen.
 *
 * Gesteuert wird das ueber wp_plugins.plans des GEKAUFTEN DS24-Produkts:
 *   {"scope":"all","max_domains":3,"default_plan":"pro"}
 *   {"scope":"bundle","plugin_ids":[23,24,25],"max_domains":1}
 *   (kein scope-Feld -> 'single', wie bisher)
 *
 * Zentraler Gate: licenseCoversPlugin(). JEDE Zugriffsentscheidung
 * (verify, check-update, download) laeuft hier durch - kein Bypass.
 * ----------------------------------------------------------------------
 *
 * Versionen:
 *   v1.4 (12.07.2026) + Lizenz-Scopes single/bundle/all ("Ein Key fuer alles")
 *                     + licenseCoversPlugin() als einziger Zugriffs-Gate
 *                     + plugin_id nullable (all-Lizenz haengt an keinem Plugin)
 *                     + max_domains + Plan aus plans-JSON des Produkts
 *                     + Lizenz-Mail listet bei Suite alle enthaltenen Plugins
 *   v1.3 (12.07.2026) KRITISCHE FIXES DS24-IPN:
 *                     * verifyIpn(): sha1 -> SHA512 (DS24 signiert SHA512!)
 *                     * verifyIpn(): ksort -> uksort(strcasecmp)
 *                     * SHASIGN-Legacy, Array-Guard, leere Signatur = abgewiesen
 *                     + Abo-Renewal via expires_at, Kuendigungs-Events
 *   v1.2 (31.05.2026) + Health-Tracking, Staged Rollout, Notices
 *   v1.1 (31.05.2026) + check-update, + download (HMAC-Token)
 *   v1.0 (25.05.2026) Erstfassung
 *
 * WICHTIG - Konfiguration vor Live:
 *   ENV DIGISTORE_IPN_PASSWORD = derselbe Wert wie im DS24-Feld "IPN-Passwort"
 *   (Fallback: platform_settings.digistore_ipn_password)
 *   Ohne diesen Wert laeuft der Webhook UNGEPRUEFT (Setup-Modus, WARN im Log).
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

    /** Laufzeit eines Abo-Zyklus. Jahres-Abo = 1 YEAR. */
    private const SUBSCRIPTION_INTERVAL = '1 YEAR';

    /** Kulanz nach Ablauf, bevor die Lizenz hart auf 'expired' faellt (Zahlungs-Verzoegerung). */
    private const GRACE_DAYS = 3;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ================================================================
    // ZENTRALER ZUGRIFFS-GATE
    // ================================================================

    /**
     * Deckt diese Lizenz das angefragte Plugin ab?
     *
     * DAS ist die einzige Stelle, an der ueber Zugriff entschieden wird.
     * verify(), checkUpdate() und download() rufen ausschliesslich hier an.
     *
     * scope='all'    -> immer true. Auch fuer Plugins, die es beim Kauf
     *                   noch nicht gab. Das ist der Sinn der Suite.
     * scope='bundle' -> nur wenn pluginId in scope_plugin_ids steht.
     * scope='single' -> nur das eine plugin_id. (Default, abwaertskompatibel:
     *                   Altlizenzen ohne scope-Spalte verhalten sich wie bisher.)
     */
    private function licenseCoversPlugin(object $lic, int $pluginId): bool
    {
        $scope = (string)($lic->scope ?? 'single');

        if ($scope === 'all') {
            return true;
        }

        if ($scope === 'bundle') {
            $ids = json_decode((string)($lic->scope_plugin_ids ?? '[]'), true);
            if (!is_array($ids)) return false;
            // int-Vergleich erzwingen: JSON kann "23" oder 23 liefern
            foreach ($ids as $id) {
                if ((int)$id === $pluginId) return true;
            }
            return false;
        }

        // 'single'
        return (int)($lic->plugin_id ?? 0) === $pluginId;
    }

    /**
     * Ist die Lizenz grundsaetzlich brauchbar (aktiv, nicht abgelaufen)?
     * Scope-unabhaengig - prueft nur den Lebenszyklus.
     */
    private function licenseIsLive(object $lic): bool
    {
        if ((string)$lic->status !== 'active') return false;
        if (!empty($lic->expires_at)) {
            $graceTs = strtotime((string)$lic->expires_at) + (self::GRACE_DAYS * 86400);
            if ($graceTs < time()) return false;
        }
        return true;
    }

    // ================================================================
    // VERIFY  -  POST /api/v1/wp-plugin/verify
    // Body (JSON): { license_key, domain, plugin_slug, plugin_version,
    //                wp_version?, php_version?, mysql_version?,
    //                multisite?, locale? }
    // Antwort:     { data: { valid, status, plan, scope, expires_at?,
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

        $H = [$wpVer, $phpVer, $mysqlVer, $multi, $locale]; // Health-Bundle

        if ($key === '') { $this->respondVerify(false, 'invalid', '', $key, $domain, $version, $H); return; }

        $lic = $this->db->queryOne("SELECT * FROM wp_plugin_licenses WHERE license_key = ?", [$key]);
        if (!$lic) { $this->respondVerify(false, 'invalid', '', $key, $domain, $version, $H); return; }

        // Das anfragende Plugin ueber den Slug aufloesen
        $plugin = null;
        if ($slug !== '') {
            $plugin = $this->db->queryOne("SELECT id, slug, name FROM wp_plugins WHERE slug = ?", [$slug]);
            if (!$plugin) {
                // Slug unbekannt -> Plugin ist nicht bei uns registriert
                $this->respondVerify(false, 'invalid', '', $key, $domain, $version, $H);
                return;
            }

            // SCOPE-GATE: deckt die Lizenz genau dieses Plugin ab?
            if (!$this->licenseCoversPlugin($lic, (int)$plugin->id)) {
                error_log("[WpPluginVerify] Key {$key} (scope=" . (string)($lic->scope ?? 'single')
                        . ") deckt Plugin '{$slug}' nicht ab.");
                $this->respondVerify(false, 'invalid', '', $key, $domain, $version, $H);
                return;
            }
        }

        // Status
        if ((string)$lic->status !== 'active') {
            $this->respondVerify(false, (string)$lic->status, (string)($lic->plan ?? ''), $key, $domain, $version, $H);
            return;
        }

        // Ablauf mit Kulanzfenster: erst GRACE_DAYS nach expires_at hart sperren.
        // Verhindert, dass eine verzoegerte DS24-Abbuchung den Kunden aussperrt.
        if (!empty($lic->expires_at)) {
            $graceTs = strtotime((string)$lic->expires_at) + (self::GRACE_DAYS * 86400);
            if ($graceTs < time()) {
                $this->db->execute("UPDATE wp_plugin_licenses SET status = 'expired' WHERE id = ?", [(int)$lic->id]);
                $this->respondVerify(false, 'expired', (string)($lic->plan ?? ''), $key, $domain, $version, $H);
                return;
            }
        }

        // Domain-Limit (max_domains + domains JSON).
        // Bei scope='all' gilt das Limit fuer die GESAMTE Suite, nicht pro Plugin -
        // der Kunde installiert alle Plugins auf derselben Domain, das zaehlt 1x.
        $domains = json_decode((string)($lic->domains ?? '[]'), true);
        if (!is_array($domains)) $domains = [];
        if ($domain !== '' && !in_array($domain, $domains, true)) {
            if (count($domains) >= (int)$lic->max_domains) {
                $this->respondVerify(false, 'domain_limit', (string)($lic->plan ?? ''), $key, $domain, $version, $H, 'invalid');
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

        // Installations-Upsert (aktueller Stand pro Domain UND Plugin)
        if ($plugin && $domain !== '') {
            $this->upsertInstallation((int)$plugin->id, $key, $domain, $version, $wpVer, $phpVer, $mysqlVer, $multi, $locale);
        }

        $plan  = (string)($lic->plan ?? '') !== '' ? (string)$lic->plan : 'pro';
        $scope = (string)($lic->scope ?? 'single');

        // Extras fuer das Plugin
        $extras = ['scope' => $scope];
        if (!empty($lic->expires_at)) {
            $extras['expires_at'] = (string)$lic->expires_at;
            $extras['expires_ts'] = (int)strtotime((string)$lic->expires_at);
        }
        if (!empty($lic->cancelled_at)) {
            $extras['cancelled'] = true;
        }
        if ($plugin) {
            $compat = $this->buildCompatibilityNotice((int)$plugin->id, $wpVer, $phpVer);
            if ($compat !== '') $extras['compatibility_notice'] = $compat;
            $notices = $this->fetchActiveNotices((int)$plugin->id, $version);
            if (!empty($notices)) $extras['notices'] = $notices;
        }

        $this->respondVerify(true, 'active', $plan, $key, $domain, $version, $H, null, $extras);
    }

    /**
     * Einheitliche Antwort + Logging in wp_plugin_license_checks.
     * $health = [wpVer, phpVer, mysqlVer, multisite, locale]
     */
    private function respondVerify(
        bool $valid, string $status, string $plan,
        string $key, string $domain, string $version,
        array $health = [],
        ?string $resultOverride = null, array $extras = []
    ): void {
        $wpVer    = (string)($health[0] ?? '');
        $phpVer   = (string)($health[1] ?? '');
        $mysqlVer = (string)($health[2] ?? '');
        $multi    = (int)($health[3] ?? 0);
        $locale   = (string)($health[4] ?? '');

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
            $warnings[] = "Deine WordPress-Version {$wpVer} ist \u{00e4}lter als die minimal unterst\u{00fc}tzte Version {$latest->min_wp_version}. Bitte WordPress aktualisieren.";
        }
        if ($phpVer !== '' && !empty($latest->min_php_version) && version_compare($phpVer, (string)$latest->min_php_version, '<')) {
            $warnings[] = "Deine PHP-Version {$phpVer} ist \u{00e4}lter als die minimal unterst\u{00fc}tzte Version {$latest->min_php_version}. Bitte den Hoster um ein PHP-Upgrade bitten.";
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

        // Lizenz + Scope pruefen (soft-fail: ohne Berechtigung kein Update-Hinweis)
        if (!$this->isLicenseUsableForUpdate($key, (int)$plugin->id)) {
            Response::success(['has_update' => false]);
            return;
        }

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
     */
    private function isInRollout(string $key, object $version): bool
    {
        $phase = (string)($version->rollout_phase ?? 'full');
        if ($phase === 'full')   return true;
        if ($phase === 'paused') return false;

        $cap = (int)($version->rollout_percent ?? 100);
        if ($cap <= 0)   return false;
        if ($cap >= 100) return true;

        $bucket = (int)(hexdec(substr(md5($key . '|' . (string)$version->version), 0, 8)) % 100);
        return $bucket < $cap;
    }

    /**
     * Darf dieser Key ein Update fuer dieses Plugin ziehen?
     * Laeuft ueber denselben Scope-Gate wie verify() - kein Sonderweg.
     */
    private function isLicenseUsableForUpdate(string $key, int $pluginId): bool
    {
        if ($key === '') return false;
        $lic = $this->db->queryOne("SELECT * FROM wp_plugin_licenses WHERE license_key = ?", [$key]);
        if (!$lic) return false;
        if (!$this->licenseCoversPlugin($lic, $pluginId)) return false;
        return $this->licenseIsLive($lic);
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

        // Scope wird auch hier geprueft - ein geleaktes Token nuetzt nichts,
        // wenn die Lizenz das Plugin gar nicht abdeckt.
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

    /**
     * HMAC-Secret fuer Download-Tokens.
     * Reihenfolge: ENV WP_PLUGIN_SECRET -> platform_settings -> selbst erzeugen.
     */
    private function getDownloadSecret(): string
    {
        static $cached = null;
        if ($cached !== null) return $cached;

        $env = (string)(getenv('WP_PLUGIN_SECRET') ?: '');
        if ($env !== '') return $cached = trim($env);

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
            error_log('[WpPluginDS24] Ungueltige IPN-Signatur - Request abgewiesen');
            Response::error('Ungueltige Signatur.', 403);
            return;
        }

        // DS24 sendet 'event'; 'function_call' ist der deprecated Vorgaenger.
        $event     = $this->normalizeEvent((string)($data['event'] ?? $data['function_call'] ?? ''));
        $email     = trim((string)($data['email'] ?? $data['buyer_email'] ?? ''));
        $productId = (string)($data['product_id'] ?? '');
        $orderId   = (string)($data['order_id'] ?? '');
        $firstName = (string)($data['address_first_name'] ?? $data['buyer_first_name'] ?? '');
        $lastName  = (string)($data['address_last_name']  ?? $data['buyer_last_name']  ?? '');

        error_log("[WpPluginDS24] Event: {$event}, Product: {$productId}, Email: {$email}, Order: {$orderId}");

        // 'test'-Event von DS24 ("Verbindung testen"-Button) immer mit OK quittieren.
        if ($event === 'test') {
            Response::success(['message' => 'OK']);
            return;
        }

        $plugin = $this->db->queryOne("SELECT * FROM wp_plugins WHERE ds24_product_id = ?", [$productId]);
        if (!$plugin) {
            error_log("[WpPluginDS24] Kein Produkt fuer DS24-ID {$productId} - ignoriert");
            Response::success(['message' => 'No matching plugin']); // kein DS24-Retry triggern
            return;
        }

        match ($event) {
            'payment', 'subscription_payment' =>
                $this->handlePayment($plugin, $email, $productId, $orderId, $firstName, $lastName),

            'refund', 'chargeback' =>
                $this->handleRefund($orderId),

            'rebill_cancelled', 'payment_missed', 'rebill_resumed' =>
                $this->handleCancel($orderId, $event),

            default => error_log("[WpPluginDS24] Unbehandelter Event: {$event}"),
        };

        Response::success(['message' => 'OK']);
    }

    /**
     * DS24 sendet Events je nach Anbindung mit oder ohne 'on_'-Praefix
     * ('on_payment' vs. 'payment'). Auf die kurze Form normalisieren.
     */
    private function normalizeEvent(string $event): string
    {
        $e = strtolower(trim($event));
        if (str_starts_with($e, 'on_')) $e = substr($e, 3);
        return $e;
    }

    /**
     * Liest die Scope-Konfiguration aus wp_plugins.plans des gekauften Produkts.
     *
     * Erwartete Formen:
     *   {"scope":"all","max_domains":3,"default_plan":"pro"}
     *   {"scope":"bundle","plugin_ids":[23,24,25],"max_domains":1}
     *   {"<ds24_product_id>":"community"}    <- Alt-Format, weiterhin gueltig
     *
     * Rueckgabe: [scope, pluginIds|null, maxDomains, plan]
     */
    private function resolveScope(object $plugin, string $productId): array
    {
        $plans = json_decode((string)($plugin->plans ?? ''), true);

        // Default: Einzel-Lizenz auf genau dieses Plugin
        $scope       = 'single';
        $pluginIds   = null;
        $maxDomains  = 1;
        $plan        = 'pro';

        if (is_array($plans)) {
            if (!empty($plans['scope']) && is_string($plans['scope'])) {
                $s = strtolower((string)$plans['scope']);
                if (in_array($s, ['single', 'bundle', 'all'], true)) {
                    $scope = $s;
                }
            }
            if ($scope === 'bundle') {
                $ids = $plans['plugin_ids'] ?? [];
                if (is_array($ids) && $ids !== []) {
                    $pluginIds = array_values(array_map('intval', $ids));
                } else {
                    // bundle ohne IDs waere eine tote Lizenz -> auf single zurueckfallen
                    error_log("[WpPluginDS24] WARN: scope=bundle ohne plugin_ids bei Produkt {$productId} - Fallback single.");
                    $scope = 'single';
                }
            }
            if (!empty($plans['max_domains'])) {
                $maxDomains = max(1, (int)$plans['max_domains']);
            }
            if (!empty($plans['default_plan']) && is_string($plans['default_plan'])) {
                $plan = (string)$plans['default_plan'];
            }
        }

        // Alt-Format-Plan-Mapping (product_id -> plan) weiterhin unterstuetzen
        $mapped = $this->mapPlan($plugin, $productId);
        if ($mapped !== '') $plan = $mapped;

        return [$scope, $pluginIds, $maxDomains, $plan];
    }

    /**
     * Erstkauf ODER Folgezahlung eines Abos.
     *
     * Erstkauf:      neue Lizenz mit Scope aus plans-JSON,
     *                expires_at = NOW() + SUBSCRIPTION_INTERVAL.
     * Folgezahlung:  bestehende Lizenz (per ds24_order_id) verlaengern.
     *                expires_at = GREATEST(expires_at, NOW()) + INTERVAL
     *                -> zahlt der Kunde frueh, verliert er keine Restlaufzeit;
     *                   zahlt er spaet, startet der Zyklus ab jetzt.
     *                status zurueck auf 'active', cancelled_at leeren.
     *
     * Bei scope='all' wird plugin_id auf die Bundle-Zeile gesetzt (Herkunft
     * nachvollziehbar), die Zugriffsentscheidung faellt aber ausschliesslich
     * ueber scope - nicht ueber plugin_id.
     */
    private function handlePayment(object $plugin, string $email, string $productId, string $orderId, string $firstName, string $lastName): void
    {
        if ($email === '' || $orderId === '') {
            error_log('[WpPluginDS24] Payment ohne E-Mail oder Order-ID - ignoriert');
            return;
        }

        // Idempotenz + Renewal: ds24_order_id ist UNIQUE, Abo-Folgezahlungen
        // tragen dieselbe order_id wie der Erstkauf.
        $existing = $this->db->queryOne(
            "SELECT id, status, license_key, expires_at FROM wp_plugin_licenses WHERE ds24_order_id = ?",
            [$orderId]
        );

        if ($existing) {
            $this->db->execute(
                "UPDATE wp_plugin_licenses
                    SET status       = 'active',
                        cancelled_at = NULL,
                        expires_at   = DATE_ADD(
                                          GREATEST(COALESCE(expires_at, NOW()), NOW()),
                                          INTERVAL " . self::SUBSCRIPTION_INTERVAL . "
                                       )
                  WHERE id = ?",
                [(int)$existing->id]
            );
            error_log("[WpPluginDS24] Abo verlaengert (Lizenz #{$existing->id}, Order {$orderId})");
            return;
        }

        [$scope, $pluginIds, $maxDomains, $plan] = $this->resolveScope($plugin, $productId);

        $key = $this->generateUniqueKey();

        $licId = $this->db->insert(
            "INSERT INTO wp_plugin_licenses
                (plugin_id, scope, scope_plugin_ids, license_key, customer_email, plan,
                 max_domains, domains, ds24_order_id, status,
                 purchased_at, activated_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, '[]', ?, 'active', NOW(), NOW(),
                     DATE_ADD(NOW(), INTERVAL " . self::SUBSCRIPTION_INTERVAL . "))",
            [
                (int)$plugin->id,
                $scope,
                $pluginIds !== null ? json_encode($pluginIds) : null,
                $key,
                $email,
                $plan,
                $maxDomains,
                $orderId,
            ]
        );

        $this->sendLicenseMail($email, $firstName, $lastName, $plugin, $key, $plan, $scope, $pluginIds, $maxDomains);
        error_log("[WpPluginDS24] Lizenz #{$licId} angelegt: {$key} (scope={$scope}, plan={$plan}, domains={$maxDomains}) fuer {$email}");
    }

    /** Refund / Chargeback -> Lizenz sofort entziehen. */
    private function handleRefund(string $orderId): void
    {
        if ($orderId === '') return;
        $lic = $this->db->queryOne("SELECT id FROM wp_plugin_licenses WHERE ds24_order_id = ?", [$orderId]);
        if (!$lic) { error_log("[WpPluginDS24] Refund: keine Lizenz zu Order {$orderId}"); return; }
        $this->db->execute(
            "UPDATE wp_plugin_licenses SET status = 'refunded', expires_at = NOW() WHERE id = ?",
            [(int)$lic->id]
        );
        error_log("[WpPluginDS24] Lizenz #{$lic->id} auf 'refunded' gesetzt (Order {$orderId})");
    }

    /**
     * Kuendigung / ausgefallene Zahlung / Wiederaufnahme.
     *
     * WICHTIG: bei 'rebill_cancelled' wird NICHT sofort gesperrt - der Kunde hat
     * bis zum Ende der bezahlten Periode Anspruch. Wir merken uns nur cancelled_at.
     * Sobald expires_at (+ Kulanz) erreicht ist, faellt die Lizenz beim naechsten
     * verify() automatisch auf 'expired'. Kein zusaetzlicher Cronjob noetig.
     *
     * 'rebill_resumed' hebt die Kuendigung wieder auf.
     */
    private function handleCancel(string $orderId, string $event): void
    {
        if ($orderId === '') return;

        $lic = $this->db->queryOne(
            "SELECT id, expires_at FROM wp_plugin_licenses WHERE ds24_order_id = ?",
            [$orderId]
        );
        if (!$lic) {
            error_log("[WpPluginDS24] {$event}: keine Lizenz zu Order {$orderId}");
            return;
        }

        if ($event === 'rebill_resumed') {
            $this->db->execute("UPDATE wp_plugin_licenses SET cancelled_at = NULL WHERE id = ?", [(int)$lic->id]);
            error_log("[WpPluginDS24] Lizenz #{$lic->id}: Kuendigung zurueckgenommen (Order {$orderId})");
            return;
        }

        $this->db->execute(
            "UPDATE wp_plugin_licenses SET cancelled_at = COALESCE(cancelled_at, NOW()) WHERE id = ?",
            [(int)$lic->id]
        );
        error_log("[WpPluginDS24] Lizenz #{$lic->id} gekuendigt ({$event}), laeuft bis " . ((string)($lic->expires_at ?? 'unbefristet')));
    }

    /** Alt-Format: Plan aus wp_plugins.plans (product_id -> plan). Leerstring wenn kein Mapping. */
    private function mapPlan(object $plugin, string $productId): string
    {
        $plans = json_decode((string)($plugin->plans ?? ''), true);
        if (is_array($plans)) {
            // Form 1: { "<product_id>": "community" }
            if (isset($plans[$productId]) && is_string($plans[$productId])) return $plans[$productId];
            // Form 2: [ { "product_id": "...", "plan": "..." }, ... ]
            foreach ($plans as $row) {
                if (is_array($row) && (string)($row['product_id'] ?? '') === $productId && !empty($row['plan'])) {
                    return (string)$row['plan'];
                }
            }
        }
        return '';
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

    /**
     * Lizenz-Mail. Bei scope='all' / 'bundle' werden die enthaltenen Plugins
     * aufgelistet - der Kunde soll auf einen Blick sehen, was er hat.
     */
    private function sendLicenseMail(
        string $email, string $firstName, string $lastName,
        object $plugin, string $key, string $plan,
        string $scope = 'single', ?array $pluginIds = null, int $maxDomains = 1
    ): void {
        $name = trim("{$firstName} {$lastName}") ?: 'Kunde';

        // Echte Umlaute (UTF-8) - Mail geht an Endkunden im DACH-Markt.
        $subject = "Dein Lizenz-Key f\u{00fc}r {$plugin->name}";

        $intro = "Hallo {$name},\n\n"
               . "vielen Dank f\u{00fc}r deinen Kauf von \"{$plugin->name}\"!\n\n"
               . "Dein Lizenz-Key:\n{$key}\n\n";

        // Umfang beschreiben
        if ($scope === 'all') {
            $intro .= "Dieser eine Key schaltet ALLE Pilot-Plugins frei -\n"
                    . "auch jedes Plugin, das k\u{00fc}nftig neu dazukommt.\n"
                    . "Du musst nichts nachkaufen und keinen zweiten Key verwalten.\n\n"
                    . $this->renderPluginList()
                    . "\n";
        } elseif ($scope === 'bundle' && $pluginIds) {
            $intro .= "Dieser Key schaltet folgende Plugins frei:\n\n"
                    . $this->renderPluginList($pluginIds)
                    . "\n";
        }

        $domainTxt = $maxDomains === 1
            ? "1 Domain"
            : "{$maxDomains} Domains";

        $body = $intro
              . "So aktivierst du ihn:\n\n"
              . "Schritt 1: Plugin in WordPress installieren und aktivieren\n"
              . "Schritt 2: Im WordPress-Men\u{00fc} den Plugin-Eintrag \"Lizenz\" \u{00f6}ffnen\n"
              . "Schritt 3: Key eintragen und speichern - fertig\n\n"
              . "Bei mehreren Plugins: derselbe Key \u{00fc}berall eintragen.\n\n"
              . "G\u{00fc}ltig f\u{00fc}r: {$domainTxt}\n"
              . "Updates erh\u{00e4}ltst du ab sofort automatisch \u{00fc}ber WordPress.\n\n"
              . "Viel Erfolg!\n";

        try {
            (new MailService())->send($email, $subject, $body);
        } catch (\Throwable $e) {
            error_log('[WpPluginDS24] Mail-Fehler: ' . $e->getMessage());
        }
    }

    /**
     * Rendert die Plugin-Liste fuer die Lizenz-Mail.
     * Ohne $ids: alle verkaufsfaehigen Plugins (scope='all').
     * Mit $ids:  nur die genannten (scope='bundle').
     */
    private function renderPluginList(?array $ids = null): string
    {
        try {
            if ($ids === null) {
                $rows = $this->db->query(
                    "SELECT name FROM wp_plugins
                     WHERE is_bundle = 0 AND status IN ('active','beta')
                     ORDER BY name ASC"
                );
            } else {
                if ($ids === []) return '';
                $ph   = implode(',', array_fill(0, count($ids), '?'));
                $rows = $this->db->query(
                    "SELECT name FROM wp_plugins WHERE id IN ({$ph}) ORDER BY name ASC",
                    array_map('intval', $ids)
                );
            }
        } catch (\Throwable $e) {
            error_log('[WpPluginDS24] Plugin-Liste Fehler: ' . $e->getMessage());
            return '';
        }

        $out = '';
        foreach ((array)$rows as $r) {
            $out .= '  - ' . (string)$r->name . "\n";
        }
        return $out;
    }

    // ================================================================
    // DS24-IPN-SIGNATUR (SHA512)
    // ================================================================

    /**
     * Prueft die DS24-IPN-Signatur.
     *
     * DS24-Regeln (offizielle sha_sign.php von Digistore24):
     *   1. sha_sign UND SHASIGN aus den Parametern entfernen
     *   2. Keys CASE-INSENSITIV sortieren (strcasecmp) - NICHT ksort()
     *   3. Leere Werte ueberspringen (nicht in den Hash-String)
     *   4. Key immer in GROSSBUCHSTABEN in den String
     *   5. Pro Parameter: UPPERKEY=value + PASSPHRASE (ohne Trenner)
     *   6. hash('sha512', $string), Ergebnis in Grossbuchstaben
     *
     * Passphrase: ENV DIGISTORE_IPN_PASSWORD, sonst platform_settings.
     * Ohne Passphrase: WARN + durchlassen (Setup-Phase). Vor Live SETZEN!
     */
    private function verifyIpn(array $data): bool
    {
        $ipnPassword = $this->getIpnPassword();
        if ($ipnPassword === '') {
            error_log('[WpPluginDS24] WARN: Keine IPN-Passphrase konfiguriert - Signatur wird NICHT geprueft. Vor Live DIGISTORE_IPN_PASSWORD setzen!');
            return true;
        }

        // Empfangene Signatur (DS24 sendet 'sha_sign', Legacy-Setups 'SHASIGN')
        $received = strtoupper(trim((string)($data['sha_sign'] ?? $data['SHASIGN'] ?? '')));
        if ($received === '') {
            error_log('[WpPluginDS24] Keine sha_sign im Request - abgewiesen.');
            return false;
        }

        unset($data['sha_sign'], $data['SHASIGN']);

        $expected = $this->buildShaSign($data, $ipnPassword);

        if (!hash_equals($expected, $received)) {
            error_log('[WpPluginDS24] Signatur-Mismatch. Erwartet: ' . substr($expected, 0, 16)
                    . '... Empfangen: ' . substr($received, 0, 16) . '...');
            return false;
        }
        return true;
    }

    /** Baut die SHA512-Signatur exakt nach DS24-Vorgabe. */
    private function buildShaSign(array $params, string $passphrase): string
    {
        // Case-INSENSITIVE nach Key sortieren (DS24-Vorgabe)
        uksort($params, 'strcasecmp');

        $signString = '';
        foreach ($params as $key => $value) {
            // Verschachtelte Felder sind nie Teil der Signatur
            if (is_array($value) || is_object($value)) continue;

            $value = (string)$value;
            if ($value === '') continue; // DS24 ueberspringt leere Werte

            $signString .= strtoupper((string)$key) . '=' . $value . $passphrase;
        }

        return strtoupper(hash('sha512', $signString));
    }

    /** IPN-Passphrase: ENV zuerst, dann platform_settings. */
    private function getIpnPassword(): string
    {
        static $cached = null;
        if ($cached !== null) return $cached;

        $env = (string)(getenv('DIGISTORE_IPN_PASSWORD') ?: '');
        if ($env !== '') return $cached = trim($env);

        try {
            $row = $this->db->queryOne(
                "SELECT `value` FROM platform_settings WHERE `key` = 'digistore_ipn_password'"
            );
            if ($row && !empty($row->value)) return $cached = trim((string)$row->value);
        } catch (\Throwable $e) {
            error_log('[WpPluginDS24] IPN-Lookup Fehler: ' . $e->getMessage());
        }
        return $cached = '';
    }

    private function normalizeDomain(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST) ?: $url;
        return preg_replace('/^www\./i', '', strtolower(trim($host)));
    }
}
