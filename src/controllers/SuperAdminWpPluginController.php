<?php
/**
 * glulando.de — SuperAdmin WP-Plugin Controller v1.2 (31.05.2026)
 *
 * Verwaltet die Plugin-Verteilung: Upload neuer Versionen, Staged Rollout,
 * Health-Statistiken (WP/PHP-Version-Verteilung), Notice-Push ans Plugin-Dashboard.
 *
 * Endpoints (alle hinter AuthMiddleware + RoleMiddleware::superadmin()):
 *   GET    /api/v1/superadmin/wp-plugins                        Liste + Health-Kennzahlen
 *   GET    /api/v1/superadmin/wp-plugins/{id}                   Detail (Versionen, Installationen, letzte Checks)
 *   PATCH  /api/v1/superadmin/wp-plugins/{id}                   Plugin-Stamm (slug, name, plans, ds24_product_id)
 *   POST   /api/v1/superadmin/wp-plugins/{id}/versions          Neue Version anlegen (ZIP-Upload)
 *   PATCH  /api/v1/superadmin/wp-plugins/{id}/versions/{vid}    Rollout-Phase/Prozent aendern
 *   DELETE /api/v1/superadmin/wp-plugins/{id}/versions/{vid}    Version entfernen (nur wenn nicht aktuell)
 *   GET    /api/v1/superadmin/wp-plugins/health                 Globale Health-Matrix (WP-/PHP-Versionen)
 *   GET    /api/v1/superadmin/wp-plugins/notices                Liste aktiver Notices
 *   POST   /api/v1/superadmin/wp-plugins/notices                Neue Notice anlegen
 *   PATCH  /api/v1/superadmin/wp-plugins/notices/{nid}          Notice aendern/aktivieren/deaktivieren
 *   DELETE /api/v1/superadmin/wp-plugins/notices/{nid}          Notice loeschen
 *
 * v1.2 (31.05.2026)
 *   - FIX Storage-Pfad: war hardcoded /var/www/glulando/storage (Hostinger
 *     hat andere Pfade -> @mkdir scheiterte). Jetzt relativ zum Repo
 *     (dirname(__DIR__, 2) . '/storage/wp-plugins'), konsistent mit
 *     storage/logs/ und storage/rag/. Override via ENV WP_PLUGIN_STORAGE_DIR.
 *     Das Verzeichnis liegt OUTSIDE web-root (public/), kein HTTP-Zugriff -
 *     Downloads laufen ausschliesslich ueber das signierte Token.
 *
 * v1.1 (31.05.2026)
 *   - BUGFIX: created_by wurde aus $_SESSION['user_id'] gelesen, das aber im
 *     glulando-Backend nicht existiert. Korrekter Zugriff: $GLOBALS['auth_user']->sub
 *     (gesetzt von AuthMiddleware).
 *   - + audit_log Eintraege fuer uploadVersion, updateVersion, deleteVersion,
 *     update(plugin), noticesCreate/Update/Delete - damit nachverfolgt werden
 *     kann, wer wann was ausgerollt hat.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperAdminWpPluginController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Storage-Verzeichnis fuer Plugin-ZIPs.
     * Liegt OUTSIDE public/ - kein direkter HTTP-Zugriff, Downloads nur via Token.
     * Override per ENV WP_PLUGIN_STORAGE_DIR moeglich (z.B. fuer externen Mount).
     */
    private function storageDir(): string
    {
        $env = getenv('WP_PLUGIN_STORAGE_DIR');
        if ($env && trim((string)$env) !== '') {
            return rtrim((string)$env, '/');
        }
        // src/controllers/ -> dirname x2 = Repo-Root, dann /storage/wp-plugins
        return dirname(__DIR__, 2) . '/storage/wp-plugins';
    }

    // ================================================================
    // PLUGIN LIST + DETAIL
    // ================================================================
    public function index(): void
    {
        $rows = $this->db->query(
            "SELECT p.id, p.slug, p.name, p.current_version, p.status, p.ds24_product_id,
                    p.zip_uploaded_at, p.created_at,
                    (SELECT COUNT(*) FROM wp_plugin_licenses l
                       WHERE l.plugin_id = p.id AND l.status = 'active') AS active_licenses,
                    (SELECT COUNT(*) FROM wp_plugin_installations i
                       WHERE i.plugin_id = p.id
                         AND i.last_seen_at > NOW() - INTERVAL 14 DAY) AS active_installs,
                    (SELECT COUNT(*) FROM wp_plugin_versions v WHERE v.plugin_id = p.id) AS version_count
               FROM wp_plugins p
              ORDER BY p.name ASC"
        );
        Response::success(['plugins' => $rows]);
    }

    public function show(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $plugin = $this->db->queryOne("SELECT * FROM wp_plugins WHERE id = ?", [$id]);
        if (!$plugin) { Response::error('Plugin nicht gefunden.', 404); return; }

        $versions = $this->db->query(
            "SELECT id, version, changelog, is_stable, rollout_phase, rollout_percent,
                    rollout_started_at, file_path, file_size, sha256,
                    min_wp_version, min_php_version, released_at
               FROM wp_plugin_versions
              WHERE plugin_id = ?
              ORDER BY released_at DESC, id DESC",
            [$id]
        );

        $versionDistribution = $this->db->query(
            "SELECT plugin_version, COUNT(*) AS installs
               FROM wp_plugin_installations
              WHERE plugin_id = ? AND last_seen_at > NOW() - INTERVAL 30 DAY
              GROUP BY plugin_version
              ORDER BY installs DESC",
            [$id]
        );

        $wpDist = $this->db->query(
            "SELECT wp_version, COUNT(*) AS installs
               FROM wp_plugin_installations
              WHERE plugin_id = ? AND last_seen_at > NOW() - INTERVAL 30 DAY AND wp_version IS NOT NULL
              GROUP BY wp_version ORDER BY installs DESC LIMIT 20",
            [$id]
        );
        $phpDist = $this->db->query(
            "SELECT php_version, COUNT(*) AS installs
               FROM wp_plugin_installations
              WHERE plugin_id = ? AND last_seen_at > NOW() - INTERVAL 30 DAY AND php_version IS NOT NULL
              GROUP BY php_version ORDER BY installs DESC LIMIT 20",
            [$id]
        );

        $recentChecks = $this->db->query(
            "SELECT lc.checked_at, lc.domain, lc.plugin_version, lc.wp_version, lc.php_version, lc.result
               FROM wp_plugin_license_checks lc
               JOIN wp_plugin_licenses l ON l.license_key = lc.license_key
              WHERE l.plugin_id = ?
              ORDER BY lc.checked_at DESC LIMIT 50",
            [$id]
        );

        $downloads = $this->db->queryOne(
            "SELECT COUNT(*) AS total,
                    COUNT(DISTINCT license_key) AS unique_licenses
               FROM wp_plugin_downloads
              WHERE plugin_id = ? AND downloaded_at > NOW() - INTERVAL 30 DAY",
            [$id]
        );

        Response::success([
            'plugin'   => $plugin,
            'versions' => $versions,
            'health'   => [
                'plugin_versions' => $versionDistribution,
                'wp_versions'     => $wpDist,
                'php_versions'    => $phpDist,
            ],
            'recent_checks' => $recentChecks,
            'downloads_30d' => [
                'total'            => (int)($downloads->total ?? 0),
                'unique_licenses'  => (int)($downloads->unique_licenses ?? 0),
            ],
        ]);
    }

    public function update(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $plugin = $this->db->queryOne("SELECT id FROM wp_plugins WHERE id = ?", [$id]);
        if (!$plugin) { Response::error('Plugin nicht gefunden.', 404); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $updates = []; $vals = [];

        foreach (['slug','name','description','ds24_product_id','cover_url','thank_you_text'] as $field) {
            if (array_key_exists($field, $data)) {
                $updates[] = "{$field} = ?";
                $vals[] = is_string($data[$field]) ? trim((string)$data[$field]) : $data[$field];
            }
        }
        if (isset($data['status']) && in_array($data['status'], ['active','disabled','beta'], true)) {
            $updates[] = 'status = ?'; $vals[] = $data['status'];
        }
        if (array_key_exists('plans', $data)) {
            $updates[] = 'plans = ?';
            $vals[] = is_array($data['plans']) ? json_encode($data['plans']) : (string)$data['plans'];
        }

        if (!$updates) { Response::error('Keine Aenderungen.', 422); return; }

        $vals[] = $id;
        $this->db->execute("UPDATE wp_plugins SET " . implode(', ', $updates) . " WHERE id = ?", $vals);
        $this->logAudit('wp_plugin_update', 'wp_plugin', $id, ['changed' => array_keys($data)]);
        Response::success(['message' => 'Plugin aktualisiert.']);
    }

    // ================================================================
    // VERSION-UPLOAD (multipart/form-data: zip + JSON-Felder)
    // ================================================================
    public function uploadVersion(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $plugin = $this->db->queryOne("SELECT * FROM wp_plugins WHERE id = ?", [$id]);
        if (!$plugin) { Response::error('Plugin nicht gefunden.', 404); return; }

        if (empty($_FILES['zip']) || ($_FILES['zip']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Response::error('Keine gueltige ZIP-Datei hochgeladen.', 422);
            return;
        }

        $version       = trim((string)($_POST['version'] ?? ''));
        $changelog     = (string)($_POST['changelog'] ?? '');
        $minWp         = trim((string)($_POST['min_wp_version'] ?? ''));
        $minPhp        = trim((string)($_POST['min_php_version'] ?? ''));
        $isStable      = !empty($_POST['is_stable']) ? 1 : 1; // Default 1
        $rolloutPhase  = (string)($_POST['rollout_phase'] ?? 'staged');
        $rolloutPct    = (int)($_POST['rollout_percent'] ?? 10);

        if (!in_array($rolloutPhase, ['paused','staged','full'], true)) $rolloutPhase = 'staged';
        if ($rolloutPct < 0)   $rolloutPct = 0;
        if ($rolloutPct > 100) $rolloutPct = 100;

        if ($version === '' || !preg_match('/^\d+\.\d+(\.\d+)?(-[a-z0-9.]+)?$/i', $version)) {
            Response::error('Bitte gueltige Versionsnummer angeben (z.B. 1.2.3).', 422);
            return;
        }

        $exists = $this->db->queryOne(
            "SELECT id FROM wp_plugin_versions WHERE plugin_id = ? AND version = ?",
            [$id, $version]
        );
        if ($exists) { Response::error('Diese Version existiert bereits.', 409); return; }

        // Stamm-Verzeichnis + Plugin-Unterverzeichnis sicherstellen
        $baseDir = $this->storageDir();
        if (!is_dir($baseDir) && !@mkdir($baseDir, 0775, true) && !is_dir($baseDir)) {
            error_log('[SA-WpPlugin] Storage-Stamm nicht anlegbar: ' . $baseDir);
            Response::error('Storage-Verzeichnis konnte nicht angelegt werden. Bitte storage/wp-plugins manuell anlegen und schreibbar machen.', 500);
            return;
        }
        $dir = $baseDir . '/' . $plugin->slug;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            error_log('[SA-WpPlugin] Plugin-Verzeichnis nicht anlegbar: ' . $dir);
            Response::error('Plugin-Storage-Verzeichnis konnte nicht angelegt werden.', 500);
            return;
        }

        $safeVersion  = preg_replace('/[^A-Za-z0-9.-]/', '_', $version);
        $targetFile   = $dir . '/' . $plugin->slug . '-' . $safeVersion . '.zip';

        if (!@move_uploaded_file($_FILES['zip']['tmp_name'], $targetFile)) {
            Response::error('Upload konnte nicht gespeichert werden.', 500);
            return;
        }

        $size   = (int)@filesize($targetFile);
        $sha256 = hash_file('sha256', $targetFile);

        $newId = $this->db->insert(
            "INSERT INTO wp_plugin_versions
                (plugin_id, version, changelog, file_path, file_size, sha256,
                 is_stable, rollout_phase, rollout_percent, rollout_started_at,
                 min_wp_version, min_php_version, released_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?, ?, NOW())",
            [$id, $version, $changelog, $targetFile, $size, $sha256,
             $isStable, $rolloutPhase, $rolloutPct,
             $minWp ?: null, $minPhp ?: null]
        );

        $this->db->execute(
            "UPDATE wp_plugins
                SET current_version = ?, zip_path = ?, zip_filename = ?, zip_size = ?,
                    zip_uploaded_at = NOW(), changelog = ?, version_released_at = NOW()
              WHERE id = ?",
            [$version, $targetFile, basename($targetFile), $size, $changelog, $id]
        );

        $this->logAudit('wp_plugin_version_upload', 'wp_plugin_version', $newId, [
            'plugin_id' => $id, 'plugin_slug' => $plugin->slug, 'version' => $version,
            'file_size' => $size, 'sha256' => $sha256,
            'rollout_phase' => $rolloutPhase, 'rollout_percent' => $rolloutPct,
        ]);

        Response::success([
            'message' => 'Version angelegt.',
            'version' => [
                'id' => $newId, 'version' => $version, 'file_size' => $size,
                'sha256' => $sha256, 'rollout_phase' => $rolloutPhase, 'rollout_percent' => $rolloutPct,
            ],
        ]);
    }

    public function updateVersion(array $params = []): void
    {
        $id  = (int)($params['id']  ?? 0);
        $vid = (int)($params['vid'] ?? 0);

        $row = $this->db->queryOne(
            "SELECT id, version, rollout_phase, rollout_percent FROM wp_plugin_versions WHERE id = ? AND plugin_id = ?",
            [$vid, $id]
        );
        if (!$row) { Response::error('Version nicht gefunden.', 404); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $updates = []; $vals = [];

        if (isset($data['rollout_phase']) && in_array($data['rollout_phase'], ['paused','staged','full'], true)) {
            $updates[] = 'rollout_phase = ?'; $vals[] = $data['rollout_phase'];
            if ($data['rollout_phase'] === 'staged') {
                $updates[] = 'rollout_started_at = COALESCE(rollout_started_at, NOW())';
            }
        }
        if (array_key_exists('rollout_percent', $data)) {
            $pct = (int)$data['rollout_percent'];
            if ($pct < 0 || $pct > 100) { Response::error('rollout_percent 0-100.', 422); return; }
            $updates[] = 'rollout_percent = ?'; $vals[] = $pct;
        }
        if (array_key_exists('is_stable', $data)) {
            $updates[] = 'is_stable = ?'; $vals[] = !empty($data['is_stable']) ? 1 : 0;
        }
        if (array_key_exists('changelog', $data)) {
            $updates[] = 'changelog = ?'; $vals[] = (string)$data['changelog'];
        }
        if (array_key_exists('min_wp_version', $data)) {
            $v = trim((string)$data['min_wp_version']);
            $updates[] = 'min_wp_version = ?'; $vals[] = $v !== '' ? $v : null;
        }
        if (array_key_exists('min_php_version', $data)) {
            $v = trim((string)$data['min_php_version']);
            $updates[] = 'min_php_version = ?'; $vals[] = $v !== '' ? $v : null;
        }

        if (!$updates) { Response::error('Keine Aenderungen.', 422); return; }

        $vals[] = $vid;
        $this->db->execute(
            "UPDATE wp_plugin_versions SET " . implode(', ', $updates) . " WHERE id = ?",
            $vals
        );

        $this->logAudit('wp_plugin_version_update', 'wp_plugin_version', $vid, [
            'plugin_id' => $id, 'version' => $row->version, 'changed' => array_keys($data),
            'old' => ['rollout_phase' => $row->rollout_phase, 'rollout_percent' => $row->rollout_percent],
            'new' => array_intersect_key($data, array_flip(['rollout_phase','rollout_percent','is_stable'])),
        ]);
        Response::success(['message' => 'Version aktualisiert.']);
    }

    public function deleteVersion(array $params = []): void
    {
        $id  = (int)($params['id']  ?? 0);
        $vid = (int)($params['vid'] ?? 0);

        $row = $this->db->queryOne(
            "SELECT v.*, p.current_version
               FROM wp_plugin_versions v
               JOIN wp_plugins p ON p.id = v.plugin_id
              WHERE v.id = ? AND v.plugin_id = ?",
            [$vid, $id]
        );
        if (!$row) { Response::error('Version nicht gefunden.', 404); return; }

        if ((string)$row->version === (string)$row->current_version) {
            Response::error('Die aktuelle Version kann nicht geloescht werden. Erst eine neuere veroeffentlichen.', 422);
            return;
        }

        if (!empty($row->file_path) && is_file($row->file_path)) {
            @unlink($row->file_path);
        }
        $this->db->execute("DELETE FROM wp_plugin_versions WHERE id = ?", [$vid]);

        $this->logAudit('wp_plugin_version_delete', 'wp_plugin_version', $vid, [
            'plugin_id' => $id, 'version' => $row->version, 'file_path' => $row->file_path,
        ]);
        Response::success(['message' => 'Version geloescht.']);
    }

    // ================================================================
    // HEALTH-MATRIX (global)
    // ================================================================
    public function health(): void
    {
        $byWp = $this->db->query(
            "SELECT wp_version, COUNT(*) AS installs
               FROM wp_plugin_installations
              WHERE last_seen_at > NOW() - INTERVAL 30 DAY AND wp_version IS NOT NULL
              GROUP BY wp_version
              ORDER BY installs DESC LIMIT 30"
        );
        $byPhp = $this->db->query(
            "SELECT php_version, COUNT(*) AS installs
               FROM wp_plugin_installations
              WHERE last_seen_at > NOW() - INTERVAL 30 DAY AND php_version IS NOT NULL
              GROUP BY php_version
              ORDER BY installs DESC LIMIT 30"
        );
        $byPlugin = $this->db->query(
            "SELECT p.id, p.slug, p.name, p.current_version,
                    COUNT(i.id) AS installs,
                    SUM(CASE WHEN i.plugin_version = p.current_version THEN 1 ELSE 0 END) AS up_to_date
               FROM wp_plugins p
               LEFT JOIN wp_plugin_installations i
                      ON i.plugin_id = p.id AND i.last_seen_at > NOW() - INTERVAL 30 DAY
              GROUP BY p.id, p.slug, p.name, p.current_version
              ORDER BY installs DESC"
        );
        $totals = $this->db->queryOne(
            "SELECT COUNT(DISTINCT domain) AS unique_domains,
                    COUNT(*) AS total_installs
               FROM wp_plugin_installations
              WHERE last_seen_at > NOW() - INTERVAL 30 DAY"
        );

        $stale = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM wp_plugin_installations
              WHERE last_seen_at <= NOW() - INTERVAL 30 DAY"
        );

        Response::success([
            'totals'   => [
                'unique_domains' => (int)($totals->unique_domains ?? 0),
                'total_installs' => (int)($totals->total_installs ?? 0),
                'stale'          => (int)($stale->cnt ?? 0),
            ],
            'by_wp'     => $byWp,
            'by_php'    => $byPhp,
            'by_plugin' => $byPlugin,
            'storage_dir' => $this->storageDir(),
            'storage_ok'  => is_dir($this->storageDir()) && is_writable($this->storageDir()),
        ]);
    }

    // ================================================================
    // NOTICES
    // ================================================================
    public function noticesIndex(): void
    {
        $rows = $this->db->query(
            "SELECT n.id, n.plugin_id, p.name AS plugin_name, n.title, n.message, n.level,
                    n.cta_label, n.cta_url, n.starts_at, n.expires_at, n.active,
                    n.target_versions, n.created_at
               FROM wp_plugin_notices n
               LEFT JOIN wp_plugins p ON p.id = n.plugin_id
              ORDER BY n.created_at DESC LIMIT 200"
        );
        Response::success(['notices' => $rows]);
    }

    public function noticesCreate(): void
    {
        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $title   = trim((string)($data['title']   ?? ''));
        $message = trim((string)($data['message'] ?? ''));
        if ($title === '' || $message === '') {
            Response::error('Titel und Nachricht sind Pflicht.', 422);
            return;
        }
        $level = (string)($data['level'] ?? 'info');
        if (!in_array($level, ['info','warning','error','success'], true)) $level = 'info';

        $pluginId = !empty($data['plugin_id']) ? (int)$data['plugin_id'] : null;
        $startsAt  = !empty($data['starts_at'])  ? (string)$data['starts_at']  : null;
        $expiresAt = !empty($data['expires_at']) ? (string)$data['expires_at'] : null;
        $ctaLabel  = !empty($data['cta_label']) ? substr((string)$data['cta_label'], 0, 100) : null;
        $ctaUrl    = !empty($data['cta_url'])   ? substr((string)$data['cta_url'],   0, 500) : null;
        $targetVer = (isset($data['target_versions']) && is_array($data['target_versions']))
                     ? json_encode($data['target_versions']) : null;

        $newId = $this->db->insert(
            "INSERT INTO wp_plugin_notices
                (plugin_id, target_versions, title, message, level, cta_label, cta_url,
                 starts_at, expires_at, active, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, COALESCE(?, NOW()), ?, 1, ?)",
            [$pluginId, $targetVer, $title, $message, $level, $ctaLabel, $ctaUrl,
             $startsAt, $expiresAt, $this->currentUserId()]
        );

        $this->logAudit('wp_plugin_notice_create', 'wp_plugin_notice', $newId, [
            'title' => $title, 'level' => $level, 'plugin_id' => $pluginId,
        ]);
        Response::success(['message' => 'Notice erstellt.', 'id' => $newId]);
    }

    public function noticesUpdate(array $params = []): void
    {
        $nid = (int)($params['nid'] ?? 0);
        $row = $this->db->queryOne("SELECT id FROM wp_plugin_notices WHERE id = ?", [$nid]);
        if (!$row) { Response::error('Notice nicht gefunden.', 404); return; }

        $data = json_decode(file_get_contents('php://input'), true) ?? [];
        $updates = []; $vals = [];

        foreach (['title','message','cta_label','cta_url','starts_at','expires_at'] as $f) {
            if (array_key_exists($f, $data)) {
                $updates[] = "{$f} = ?";
                $val = is_string($data[$f]) ? trim((string)$data[$f]) : $data[$f];
                $vals[] = $val === '' ? null : $val;
            }
        }
        if (isset($data['level']) && in_array($data['level'], ['info','warning','error','success'], true)) {
            $updates[] = 'level = ?'; $vals[] = $data['level'];
        }
        if (array_key_exists('active', $data)) {
            $updates[] = 'active = ?'; $vals[] = !empty($data['active']) ? 1 : 0;
        }
        if (array_key_exists('target_versions', $data)) {
            $updates[] = 'target_versions = ?';
            $vals[] = is_array($data['target_versions']) ? json_encode($data['target_versions']) : null;
        }

        if (!$updates) { Response::error('Keine Aenderungen.', 422); return; }

        $vals[] = $nid;
        $this->db->execute("UPDATE wp_plugin_notices SET " . implode(', ', $updates) . " WHERE id = ?", $vals);

        $this->logAudit('wp_plugin_notice_update', 'wp_plugin_notice', $nid, [
            'changed' => array_keys($data),
        ]);
        Response::success(['message' => 'Notice aktualisiert.']);
    }

    public function noticesDelete(array $params = []): void
    {
        $nid = (int)($params['nid'] ?? 0);
        $this->db->execute("DELETE FROM wp_plugin_notices WHERE id = ?", [$nid]);
        $this->logAudit('wp_plugin_notice_delete', 'wp_plugin_notice', $nid, []);
        Response::success(['message' => 'Notice geloescht.']);
    }

    // ================================================================
    // INTERNAL HELPERS
    // ================================================================

    /**
     * Aktuelle User-ID aus dem von AuthMiddleware injizierten Payload holen.
     * Tolerant gegen Objekt vs. Array, da das Auth-Pattern variabel ist.
     */
    private function currentUserId(): ?int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u) return null;
        if (is_object($u)) {
            return (int)($u->sub ?? $u->id ?? 0) ?: null;
        }
        if (is_array($u)) {
            return (int)($u['sub'] ?? $u['id'] ?? 0) ?: null;
        }
        return null;
    }

    private function logAudit(string $action, string $entityType, int $entityId, array $data = []): void
    {
        $adminId = $this->currentUserId() ?? 0;
        try {
            $this->db->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, new_value, ip_address, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [$adminId, $action, $entityType, $entityId, json_encode($data), $_SERVER['REMOTE_ADDR'] ?? '']
            );
        } catch (\Throwable $e) {
            error_log('[SA-WpPlugin] Audit fail: ' . $e->getMessage());
        }
    }
}
