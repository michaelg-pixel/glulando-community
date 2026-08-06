<?php
/**
 * glulando.de — WP-Plugin Update-Check Controller v1.0 (06.08.2026)
 *
 * WordPress-nativer Update-Checker. Das Plugin fragt hier periodisch an;
 * ist eine neuere Version hinterlegt, erscheint das Update direkt unter
 * WordPress → Plugins mit "Jetzt aktualisieren"-Button.
 *
 * URL: POST https://glulando.de/api/v1/wp-plugin/update-check
 *
 * Request (JSON):
 *   { "plugin_slug": "memberpilot",              // PFLICHT
 *     "installed_version": "1.0.0",              // PFLICHT
 *     "license_key": "GLPL-XXXX-...",            // optional, fuer Paket-URL
 *     "domain": "kunde-site.de" }                // optional, nur Logging
 *
 * Response (data):
 *   { update_available, version, requires, tested, requires_php,
 *     changelog, package (nur bei gueltiger Lizenz), homepage, last_updated }
 *
 * SICHERHEIT:
 *  - Versionsinfo ist oeffentlich (unkritisch, steht ohnehin im Changelog).
 *  - Die Download-URL (package) wird NUR bei gueltiger, aktiver Lizenz
 *    ausgeliefert. Ohne package zeigt WordPress den Update-Hinweis an,
 *    der Download scheitert aber — deshalb wird bei ungueltiger Lizenz
 *    gar kein Update gemeldet (sonst Endlos-Fehlschleife beim Kunden).
 *  - Der eigentliche ZIP-Download prueft die Lizenz erneut (WpPluginZipController).
 *
 * KEINE AUTH — wird von WordPress-Installationen direkt aufgerufen.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WpPluginUpdateController
{
    private const BASE_URL = 'https://glulando.de';

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function check(): void
    {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true) ?: $_POST;

        $slug      = strtolower(trim((string)($data['plugin_slug'] ?? '')));
        $installed = trim((string)($data['installed_version'] ?? ''));
        $licKey    = strtoupper(trim((string)($data['license_key'] ?? '')));

        if ($slug === '' || $installed === '') {
            Response::success([
                'update_available' => false,
                'reason'           => 'plugin_slug und installed_version erforderlich',
            ]);
            return;
        }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, description, current_version, changelog,
                    version_released_at, zip_path, requires_wp, tested_wp,
                    requires_php, is_bundle, status
               FROM wp_plugins
              WHERE slug = ? LIMIT 1",
            [$slug]
        );

        if (!$plugin || (int)($plugin->is_bundle ?? 0) === 1
            || (string)$plugin->status === 'disabled') {
            Response::success(['update_available' => false, 'reason' => 'unbekannt']);
            return;
        }

        $latest = trim((string)($plugin->current_version ?? ''));
        $base   = [
            'version'      => $latest,
            'requires'     => (string)($plugin->requires_wp ?? ''),
            'tested'       => (string)($plugin->tested_wp ?? ''),
            'requires_php' => (string)($plugin->requires_php ?? ''),
            'homepage'     => self::BASE_URL . '/plugin/' . rawurlencode($slug),
            'last_updated' => $plugin->version_released_at ?? null,
        ];

        // Keine neuere Version hinterlegt
        if ($latest === '' || version_compare($installed, $latest, '>=')) {
            Response::success(array_merge($base, ['update_available' => false]));
            return;
        }

        // Ohne hinterlegte ZIP kann WordPress nicht aktualisieren
        if (empty($plugin->zip_path)) {
            Response::success(array_merge($base, [
                'update_available' => false,
                'reason'           => 'kein_paket',
            ]));
            return;
        }

        // Lizenz pruefen — nur mit gueltiger Lizenz wird ein Update gemeldet
        $license = $this->resolveLicense($licKey, (int)$plugin->id);
        if (!$license) {
            Response::success(array_merge($base, [
                'update_available' => false,
                'reason'           => 'lizenz_ungueltig',
            ]));
            return;
        }

        $this->touchLicense((int)$license->id);

        Response::success(array_merge($base, [
            'update_available' => true,
            'changelog'        => (string)($plugin->changelog ?? ''),
            'name'             => (string)$plugin->name,
            'description'      => (string)($plugin->description ?? ''),
            'package'          => self::BASE_URL . '/api/v1/wp-plugin/download/'
                                . (int)$plugin->id . '?k=' . urlencode($license->license_key),
        ]));
    }

    /**
     * Aktive, nicht abgelaufene Lizenz zum Key + Plugin.
     * Bewusst streng: abgelaufen/refunded/suspended -> kein Update.
     */
    private function resolveLicense(string $licenseKey, int $pluginId): ?object
    {
        if ($licenseKey === '' || $pluginId <= 0) return null;

        $row = $this->db->queryOne(
            "SELECT id, license_key, status, expires_at
               FROM wp_plugin_licenses
              WHERE license_key = ? AND plugin_id = ?
              LIMIT 1",
            [$licenseKey, $pluginId]
        );
        if (!$row) return null;
        if ((string)$row->status !== 'active') return null;

        if (!empty($row->expires_at) && strtotime((string)$row->expires_at) < time()) {
            return null;
        }
        return $row;
    }

    /** last_check_at hoechstens einmal pro Minute schreiben. */
    private function touchLicense(int $licenseId): void
    {
        try {
            $this->db->execute(
                "UPDATE wp_plugin_licenses
                    SET last_check_at = NOW()
                  WHERE id = ?
                    AND (last_check_at IS NULL
                         OR last_check_at < DATE_SUB(NOW(), INTERVAL 60 SECOND))",
                [$licenseId]
            );
        } catch (\Throwable $e) {
            error_log('[WpPluginUpdate] touchLicense: ' . $e->getMessage());
        }
    }
}
