<?php
/**
 * glulando.de — WpPluginZipController v1.1 (21.05.2026)
 *
 * v1.1: Limit auf 90 MB erhoeht (Headroom unter Cloudflares 100-MB-Cap),
 *       klarere Upload-Fehlermeldungen (INI/FORM-Size, post_max_size).
 * v1.0: Initial.
 *
 * Verwaltet die eigentliche Plugin-.zip-Datei (Upload + Download).
 * Speicherung NICHT-oeffentlich unter storage/wp-plugins/{id}/ — Download
 * nur lizenzgebunden ueber separaten Endpoint.
 *
 * Endpoints:
 *   POST /api/v1/superadmin/wp-plugins/{id}/upload-zip    (SuperAdmin, multipart "file")
 *   GET  /api/v1/superadmin/wp-plugins/{id}/download-zip  (SuperAdmin, Test-Download)
 *   GET  /api/v1/wp-plugin/download/{id}?k={license_key}  (public, lizenzgebunden)
 *        -> einsetzbar in Community-UI UND in E-Mails (?k=LIZENZSCHLUESSEL)
 *
 * Limit-Kette (niedrigstes gewinnt): Code 90 MB < PHP 200 MB < Cloudflare 100 MB.
 * Ueber 100 MB blockt Cloudflare (Free/Pro) den Upload vor dem Server.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WpPluginZipController
{
    private const MAX_SIZE = 90 * 1024 * 1024; // 90 MB — Headroom unter Cloudflare 100 MB

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /* ── SUPERADMIN: UPLOAD ─────────────────────────────────────────── */
    public function upload(array $params): void
    {
        if (!$this->isSuperAdmin()) { Response::error('SuperAdmin erforderlich', 403); return; }

        $id = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Plugin-ID fehlt', 400); return; }

        $plugin = $this->db->queryOne("SELECT id, slug, zip_path FROM wp_plugins WHERE id = ?", [$id]);
        if (!$plugin) { Response::error('Plugin nicht gefunden', 404); return; }

        // Upload-Fehler klar unterscheiden (sonst irrefuehrend bei zu grossen Dateien)
        $err = (int)($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if (empty($_FILES['file']) || $err === UPLOAD_ERR_NO_FILE) {
            Response::error('Keine Datei empfangen. Hinweis: ueber 100 MB blockiert Cloudflare den Upload bereits vor dem Server.', 422);
            return;
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            Response::error('Datei ueberschreitet das Server-Upload-Limit.', 422); return;
        }
        if ($err !== UPLOAD_ERR_OK) {
            Response::error('Upload-Fehler (Code ' . $err . ').', 422); return;
        }
        $file = $_FILES['file'];

        if ((int)$file['size'] <= 0) { Response::error('Datei ist leer.', 422); return; }
        if ((int)$file['size'] > self::MAX_SIZE) { Response::error('Datei zu gross (max. 90 MB).', 422); return; }

        $ext = strtolower((string)pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        if ($ext !== 'zip') { Response::error('Nur .zip-Dateien erlaubt.', 422); return; }

        // Magic-Bytes pruefen (PK\x03\x04 / leeres Archiv PK\x05\x06)
        $fh = @fopen($file['tmp_name'], 'rb');
        $magic = $fh ? fread($fh, 4) : '';
        if ($fh) fclose($fh);
        if (substr($magic, 0, 2) !== 'PK') { Response::error('Datei ist kein gueltiges ZIP-Archiv.', 422); return; }

        $dir = $this->storageDir($id);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            Response::error('Speicherverzeichnis konnte nicht erstellt werden.', 500); return;
        }

        // Altes ZIP entfernen
        if (!empty($plugin->zip_path)) {
            $old = $this->root() . '/' . ltrim((string)$plugin->zip_path, '/');
            if (is_file($old)) @unlink($old);
        }

        $safeSlug = preg_replace('/[^a-z0-9\-]/', '', strtolower((string)$plugin->slug)) ?: 'plugin';
        $storedName = $safeSlug . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.zip';
        $target = $dir . '/' . $storedName;

        if (!move_uploaded_file($file['tmp_name'], $target)) {
            Response::error('Datei konnte nicht gespeichert werden.', 500); return;
        }
        @chmod($target, 0644);

        $relPath = 'storage/wp-plugins/' . $id . '/' . $storedName;
        $origName = $this->sanitizeFilename((string)$file['name']);

        $this->db->execute(
            "UPDATE wp_plugins
                SET zip_path = ?, zip_filename = ?, zip_size = ?, zip_uploaded_at = NOW()
              WHERE id = ?",
            [$relPath, $origName, (int)$file['size'], $id]
        );

        Response::success([
            'message'         => 'Plugin-Datei hochgeladen',
            'zip_filename'    => $origName,
            'zip_size'        => (int)$file['size'],
            'zip_uploaded_at' => date('Y-m-d H:i:s'),
            'download_url'    => 'https://community.glulando.de/api/v1/wp-plugin/download/' . $id . '?k=LIZENZSCHLUESSEL',
            'admin_test_url'  => 'https://community.glulando.de/api/v1/superadmin/wp-plugins/' . $id . '/download-zip',
        ]);
    }

    /* ── SUPERADMIN: TEST-DOWNLOAD ──────────────────────────────────── */
    public function adminDownload(array $params): void
    {
        if (!$this->isSuperAdmin()) { Response::error('SuperAdmin erforderlich', 403); return; }
        $id = (int)($params['id'] ?? 0);
        $plugin = $id > 0 ? $this->db->queryOne("SELECT * FROM wp_plugins WHERE id = ?", [$id]) : null;
        if (!$plugin) { Response::error('Plugin nicht gefunden', 404); return; }
        $this->stream($plugin);
    }

    /* ── PUBLIC: LIZENZGEBUNDENER DOWNLOAD ──────────────────────────── */
    public function download(array $params): void
    {
        $id  = (int)($params['id'] ?? 0);
        $key = strtoupper(trim((string)($_GET['k'] ?? $_GET['key'] ?? '')));

        if ($id <= 0)   { Response::error('Plugin-ID fehlt', 400); return; }
        if ($key === '') { Response::error('Lizenz-Schluessel fehlt (?k=...).', 401); return; }

        $plugin = $this->db->queryOne("SELECT * FROM wp_plugins WHERE id = ?", [$id]);
        if (!$plugin) { Response::error('Plugin nicht gefunden', 404); return; }

        $license = $this->db->queryOne(
            "SELECT id, status, expires_at FROM wp_plugin_licenses
              WHERE license_key = ? AND plugin_id = ? LIMIT 1",
            [$key, $id]
        );
        if (!$license) { Response::error('Lizenz ungueltig fuer dieses Plugin.', 403); return; }
        if ((string)$license->status !== 'active') {
            Response::error('Lizenz nicht aktiv (Status: ' . $license->status . ').', 403); return;
        }
        if (!empty($license->expires_at) && strtotime((string)$license->expires_at) < time()) {
            Response::error('Lizenz abgelaufen.', 403); return;
        }

        $this->stream($plugin);
    }

    /* ── HELPERS ────────────────────────────────────────────────────── */
    private function stream(object $plugin): void
    {
        if (empty($plugin->zip_path)) { Response::error('Noch keine Plugin-Datei hinterlegt.', 404); return; }

        // Pfad-Traversal-Schutz: nur innerhalb storage/wp-plugins erlaubt
        $abs  = $this->root() . '/' . ltrim((string)$plugin->zip_path, '/');
        $real = realpath($abs);
        $base = realpath($this->root() . '/storage/wp-plugins');
        if ($real === false || $base === false || strpos($real, $base) !== 0 || !is_file($real)) {
            Response::error('Datei nicht gefunden.', 404); return;
        }

        $downloadName = $plugin->zip_filename ?: (($plugin->slug ?? 'plugin') . '.zip');
        $downloadName = $this->sanitizeFilename((string)$downloadName) ?: 'plugin.zip';

        if (ob_get_level()) @ob_end_clean();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . filesize($real));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($real);
        exit;
    }

    private function isSuperAdmin(): bool
    {
        $u = $GLOBALS['auth_user'] ?? null;
        return $u && (($u->role ?? null) === 'superadmin');
    }

    private function root(): string
    {
        // src/controllers -> Projekt-Root
        return dirname(__DIR__, 2);
    }

    private function storageDir(int $id): string
    {
        return $this->root() . '/storage/wp-plugins/' . $id;
    }

    private function sanitizeFilename(string $name): string
    {
        $name = basename($name);
        $name = preg_replace('/[^A-Za-z0-9._\-]/', '_', $name);
        return mb_substr((string)$name, 0, 200);
    }
}
