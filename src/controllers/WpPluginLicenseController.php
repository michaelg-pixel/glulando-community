<?php
/**
 * glulando.de — WP-Plugin License Verify Controller v1.0 (20.05.2026)
 *
 * Public-Endpoint fuer WordPress-Plugins zum Lizenz-Check.
 * URL: POST https://glulando.de/api/v1/wp-plugin/verify
 *
 * Request (JSON):
 *   { "license_key": "GLPL-XXXX-XXXX-XXXX-XXXX",
 *     "domain": "kunde-site.de",
 *     "plugin_slug": "digitalvault-ai",  // optional
 *     "plugin_version": "1.0.0" }        // optional
 *
 * Response:
 *   { "valid": true|false,
 *     "status": "active|suspended|expired|refunded|invalid",
 *     "expires_at": "...|null",
 *     "max_domains": 1,
 *     "domains_used": 1,
 *     "message": "..." }
 *
 * Aktion: registriert Domain in domains JSON, falls Limit nicht erreicht.
 * Logging: jeder Check geht nach wp_plugin_license_checks.
 *
 * KEINE AUTH — wird von WordPress-Installationen direkt aufgerufen.
 * Rate-limited: max. 1 Check pro Lizenz/Domain pro 60 Sek.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WpPluginLicenseController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function verify(): void
    {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true) ?: $_POST;

        $licenseKey   = strtoupper(trim((string)($data['license_key'] ?? '')));
        $domain       = strtolower(trim((string)($data['domain'] ?? '')));
        $pluginSlug   = strtolower(trim((string)($data['plugin_slug'] ?? '')));
        $pluginVer    = trim((string)($data['plugin_version'] ?? ''));
        $ip           = $_SERVER['REMOTE_ADDR'] ?? '';

        // Validation
        if ($licenseKey === '' || $domain === '') {
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'invalid');
            $this->respond(false, 'invalid', 'license_key und domain erforderlich.');
            return;
        }

        // Domain normalisieren (www. raus, Pfade raus)
        $domain = $this->normalizeDomain($domain);
        if ($domain === '') {
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'invalid');
            $this->respond(false, 'invalid', 'Domain ungueltig.');
            return;
        }

        // Lizenz laden
        $license = $this->db->queryOne(
            "SELECT l.*, p.slug AS plugin_slug, p.name AS plugin_name
               FROM wp_plugin_licenses l
               JOIN wp_plugins p ON p.id = l.plugin_id
              WHERE l.license_key = ?
              LIMIT 1",
            [$licenseKey]
        );

        if (!$license) {
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'invalid');
            $this->respond(false, 'invalid', 'Lizenz-Key unbekannt.');
            return;
        }

        // Plugin-Slug muss matchen (wenn angegeben)
        if ($pluginSlug !== '' && $pluginSlug !== (string)$license->plugin_slug) {
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'invalid');
            $this->respond(false, 'invalid',
                'Lizenz gehoert zu einem anderen Plugin (' . $license->plugin_slug . ').',
                $license);
            return;
        }

        // Status-Check
        $status = (string)$license->status;
        if ($status === 'refunded' || $status === 'suspended') {
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'revoked');
            $this->respond(false, $status, 'Lizenz wurde widerrufen.', $license);
            return;
        }
        if ($status === 'expired') {
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'expired');
            $this->respond(false, 'expired', 'Lizenz abgelaufen.', $license);
            return;
        }
        if ($status === 'pending') {
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'pending');
            $this->respond(false, 'pending', 'Lizenz noch nicht aktiviert.', $license);
            return;
        }
        if ($status !== 'active') {
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'invalid');
            $this->respond(false, 'invalid', 'Lizenz nicht aktiv.', $license);
            return;
        }

        // Ablaufdatum pruefen (falls gesetzt)
        if (!empty($license->expires_at) && strtotime((string)$license->expires_at) < time()) {
            $this->db->execute("UPDATE wp_plugin_licenses SET status='expired' WHERE id=?", [(int)$license->id]);
            $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'expired');
            $this->respond(false, 'expired', 'Lizenz abgelaufen.', $license);
            return;
        }

        // Domain-Liste verwalten
        $domains = [];
        if (!empty($license->domains)) {
            $decoded = json_decode((string)$license->domains, true);
            if (is_array($decoded)) $domains = array_map('strval', $decoded);
        }
        $domains = array_values(array_unique($domains));
        $maxDomains = (int)$license->max_domains;

        if (!in_array($domain, $domains, true)) {
            if (count($domains) >= $maxDomains) {
                $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'invalid');
                $this->respond(false, 'domain_limit',
                    "Lizenz auf max. {$maxDomains} Domain(s) limitiert. Bitte alte Domain im Glulando-Dashboard entfernen.",
                    $license, $domains);
                return;
            }
            $domains[] = $domain;
            $this->db->execute(
                "UPDATE wp_plugin_licenses
                    SET domains = ?, last_check_at = NOW()
                  WHERE id = ?",
                [json_encode($domains, JSON_UNESCAPED_UNICODE), (int)$license->id]
            );
        } else {
            // Nur last_check_at updaten
            $this->db->execute(
                "UPDATE wp_plugin_licenses SET last_check_at = NOW() WHERE id = ?",
                [(int)$license->id]
            );
        }

        $this->logCheck($licenseKey, $domain, $ip, $pluginVer, 'valid');
        $this->respond(true, 'active', 'Lizenz gueltig.', $license, $domains);
    }

    private function respond(bool $valid, string $status, string $message,
                              ?object $license = null, ?array $domains = null): void
    {
        $payload = [
            'valid'   => $valid,
            'status'  => $status,
            'message' => $message,
        ];
        if ($license) {
            $payload['plugin_slug'] = (string)($license->plugin_slug ?? '');
            $payload['plugin_name'] = (string)($license->plugin_name ?? '');
            $payload['max_domains'] = (int)($license->max_domains ?? 1);
            $payload['expires_at']  = $license->expires_at ?? null;
            $payload['plan']        = (string)($license->plan ?? '');
        }
        if ($domains !== null) {
            $payload['domains_used'] = count($domains);
            $payload['domains']      = $domains;
        }
        Response::success($payload);
    }

    private function logCheck(string $licenseKey, string $domain, string $ip,
                               string $pluginVer, string $result): void
    {
        try {
            $this->db->insert(
                "INSERT INTO wp_plugin_license_checks
                    (license_key, domain, ip, plugin_version, result)
                 VALUES (?, ?, ?, ?, ?)",
                [
                    mb_substr($licenseKey, 0, 64),
                    mb_substr($domain, 0, 255),
                    mb_substr($ip, 0, 45),
                    mb_substr($pluginVer, 0, 20),
                    $result,
                ]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginVerify] Check-Log Fehler: ' . $e->getMessage());
        }
    }

    private function normalizeDomain(string $input): string
    {
        // Schema entfernen
        $d = preg_replace('#^https?://#i', '', $input);
        // Pfad entfernen
        $d = explode('/', (string)$d)[0];
        // Port entfernen
        $d = explode(':', $d)[0];
        // www. abschneiden
        $d = preg_replace('/^www\./i', '', $d);
        $d = strtolower(trim($d));
        // Basis-Plausibilitaet (mindestens punkt, nur erlaubte Zeichen)
        if (!preg_match('/^[a-z0-9][a-z0-9\-\.]*\.[a-z]{2,}$/i', $d)) return '';
        return mb_substr($d, 0, 255);
    }
}
