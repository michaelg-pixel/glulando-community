<?php
/**
 * WpPluginController v1.2
 *
 * SuperAdmin-CRUD für den WP-Plugin-Katalog.
 * Doku: docs/WP_PLUGIN_MANAGER.md
 *
 * v1.2 (20.05.2026):
 *   - generateCover nutzt jetzt WpPluginCoverService (Hochformat 768x1024
 *     + DS24-Variante 500x667), nicht mehr AiCoverGeneratorService.
 *   - + cover_url_ds24 in Response (separate URL fuer DS24-Upload).
 * v1.1 (20.05.2026):
 *   - + cover_url + thank_you_text Felder (DS24-Danke-Seite Support)
 *   - + generateCover-Endpoint
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WpPluginCoverService;

class WpPluginController
{
    private const PLATFORM_WEBAPP_ID = 1;

    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /* ────────────────────────────────────────────────────────────────
       LIST
       ──────────────────────────────────────────────────────────────── */
    public function index(): void
    {
        $rows = $this->db->query(
            "SELECT p.*,
                    c.title AS linked_course_title,
                    (SELECT COUNT(*) FROM wp_plugin_licenses l
                       WHERE l.plugin_id = p.id) AS license_count,
                    (SELECT COUNT(*) FROM wp_plugin_licenses l
                       WHERE l.plugin_id = p.id AND l.status = 'active') AS active_license_count
               FROM wp_plugins p
          LEFT JOIN courses c ON c.id = p.linked_course_id
           ORDER BY p.created_at DESC"
        );

        $plugins = array_map([$this, 'normalize'], $rows);
        Response::success(['plugins' => $plugins]);
    }

    /* ────────────────────────────────────────────────────────────────
       SHOW
       ──────────────────────────────────────────────────────────────── */
    public function show(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $row = $this->db->queryOne(
            "SELECT p.*, c.title AS linked_course_title
               FROM wp_plugins p
          LEFT JOIN courses c ON c.id = p.linked_course_id
              WHERE p.id = ?",
            [$id]
        );
        if (!$row) { Response::error('Plugin nicht gefunden', 404); return; }

        Response::success(['plugin' => $this->normalize($row)]);
    }

    /* ────────────────────────────────────────────────────────────────
       CREATE
       ──────────────────────────────────────────────────────────────── */
    public function create(): void
    {
        $data = $this->readJson();
        [$err, $payload] = $this->validate($data, false);
        if ($err) { Response::error($err, 400); return; }

        $existing = $this->db->queryOne(
            "SELECT id FROM wp_plugins WHERE slug = ? LIMIT 1",
            [$payload['slug']]
        );
        if ($existing) { Response::error('Slug bereits vergeben', 409); return; }

        $this->db->insert(
            "INSERT INTO wp_plugins
                (slug, name, description, current_version,
                 ds24_product_id, linked_course_id, plans,
                 cover_url, thank_you_text, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $payload['slug'],
                $payload['name'],
                $payload['description'],
                $payload['current_version'],
                $payload['ds24_product_id'],
                $payload['linked_course_id'],
                $payload['plans'] !== null ? json_encode($payload['plans']) : null,
                $payload['cover_url'],
                $payload['thank_you_text'],
                $payload['status'],
            ]
        );
        $id = $this->db->lastInsertId();

        Response::success([
            'id' => $id,
            'message' => 'Plugin angelegt',
        ]);
    }

    /* ────────────────────────────────────────────────────────────────
       UPDATE (partial)
       ──────────────────────────────────────────────────────────────── */
    public function update(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $existing = $this->db->queryOne("SELECT * FROM wp_plugins WHERE id = ?", [$id]);
        if (!$existing) { Response::error('Plugin nicht gefunden', 404); return; }

        $data = $this->readJson();
        [$err, $payload] = $this->validate($data, true, (int)$existing->id);
        if ($err) { Response::error($err, 400); return; }

        $set = [];
        $vals = [];
        foreach (['slug','name','description','current_version',
                  'ds24_product_id','linked_course_id','status',
                  'cover_url','thank_you_text'] as $f) {
            if (array_key_exists($f, $data)) {
                $set[] = "$f = ?";
                $vals[] = $payload[$f];
            }
        }
        if (array_key_exists('plans', $data)) {
            $set[] = "plans = ?";
            $vals[] = $payload['plans'] !== null ? json_encode($payload['plans']) : null;
        }

        if (empty($set)) {
            Response::success(['id' => $id, 'message' => 'Nichts zu aktualisieren']);
            return;
        }

        $vals[] = $id;
        $this->db->execute(
            "UPDATE wp_plugins SET " . implode(', ', $set) . " WHERE id = ?",
            $vals
        );

        Response::success(['id' => $id, 'message' => 'Plugin aktualisiert']);
    }

    /* ────────────────────────────────────────────────────────────────
       DESTROY
       ──────────────────────────────────────────────────────────────── */
    public function destroy(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $licenseCount = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM wp_plugin_licenses WHERE plugin_id = ?",
            [$id]
        );
        if ($licenseCount && (int)$licenseCount->c > 0) {
            Response::error(
                'Plugin hat aktive Lizenzen — bitte zuerst Lizenzen entfernen oder Plugin auf "disabled" setzen.',
                409
            );
            return;
        }

        $this->db->execute("DELETE FROM wp_plugins WHERE id = ?", [$id]);
        Response::success(['message' => 'Plugin geloescht']);
    }

    /* ────────────────────────────────────────────────────────────────
       AVAILABLE COURSES (für Dropdown im Anlegen-Dialog)
       ──────────────────────────────────────────────────────────────── */
    public function availableCourses(): void
    {
        $rows = $this->db->query(
            "SELECT id, title, status, category
               FROM courses
              WHERE webapp_id = ?
                AND status IN ('draft','published')
           ORDER BY status = 'published' DESC, id DESC
              LIMIT 200",
            [self::PLATFORM_WEBAPP_ID]
        );

        $courses = array_map(fn($r) => [
            'id'       => (int)$r->id,
            'title'    => $r->title ?? ('Kurs #' . $r->id),
            'status'   => $r->status,
            'category' => $r->category,
        ], $rows);

        Response::success(['courses' => $courses]);
    }

    /* ────────────────────────────────────────────────────────────────
       GENERATE COVER (v1.2)
       Hochformat 3D-Cover via WpPluginCoverService.
       Nutzt Plattform-API-Keys (webapp_id=1).
       ──────────────────────────────────────────────────────────────── */
    public function generateCover(array $params): void
    {
        // Lang laufender Endpoint — Frontend-Retry verhindern
        @set_time_limit(180);
        @ignore_user_abort(true);

        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $plugin = $this->db->queryOne(
            "SELECT id, slug, name, description FROM wp_plugins WHERE id = ?",
            [$id]
        );
        if (!$plugin) { Response::error('Plugin nicht gefunden', 404); return; }

        try {
            $result = WpPluginCoverService::generate(
                (string)$plugin->slug,
                (string)$plugin->name,
                (string)($plugin->description ?? '')
            );

            if (empty($result['success']) || empty($result['url'])) {
                Response::error(
                    'KI-Cover fehlgeschlagen: ' . ($result['error'] ?? 'unbekannt'),
                    500
                );
                return;
            }

            // Hochformat-URL speichern (768x1024)
            $this->db->execute(
                "UPDATE wp_plugins SET cover_url = ? WHERE id = ?",
                [$result['url'], $id]
            );

            Response::success([
                'cover_url'      => $result['url'],       // 768x1024 — fuer Danke-Seite
                'cover_url_ds24' => $result['url_ds24'] ?? $result['url'], // 500x667 — fuer DS24-Upload
                'message'        => 'Cover generiert',
            ]);
        } catch (\Throwable $e) {
            error_log('[WpPluginCoverGen] ' . $e->getMessage());
            Response::error('Cover-Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /* ────────────────────────────────────────────────────────────────
       HELPERS
       ──────────────────────────────────────────────────────────────── */
    private function readJson(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    /**
     * @return array{0:?string,1:array} [errorMessage, normalizedPayload]
     */
    private function validate(array $data, bool $isPatch, int $existingId = 0): array
    {
        $slug = isset($data['slug']) ? trim((string)$data['slug']) : null;
        $name = isset($data['name']) ? trim((string)$data['name']) : null;

        if (!$isPatch) {
            if (!$slug) return ['Slug fehlt', []];
            if (!$name) return ['Name fehlt', []];
        }
        if ($slug !== null && !preg_match('/^[a-z0-9][a-z0-9\-]{1,99}$/', $slug)) {
            return ['Slug ungueltig (nur a-z, 0-9, "-", min. 2 Zeichen)', []];
        }

        $status = $data['status'] ?? 'beta';
        if (!in_array($status, ['active','disabled','beta'], true)) {
            return ['Ungueltiger Status', []];
        }

        $courseId = null;
        if (array_key_exists('linked_course_id', $data) && $data['linked_course_id'] !== null && $data['linked_course_id'] !== '') {
            $courseId = (int)$data['linked_course_id'];
            $exists = $this->db->queryOne(
                "SELECT id FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
                [$courseId, self::PLATFORM_WEBAPP_ID]
            );
            if (!$exists) return ['Verknuepfter Kurs nicht gefunden', []];
        }

        $plans = null;
        if (array_key_exists('plans', $data) && $data['plans'] !== null && $data['plans'] !== '') {
            if (is_string($data['plans'])) {
                $plans = json_decode($data['plans'], true);
            } elseif (is_array($data['plans'])) {
                $plans = $data['plans'];
            }
            if ($plans !== null && !is_array($plans)) {
                return ['Plans muss JSON-Objekt sein', []];
            }
        }

        $coverUrl = null;
        if (array_key_exists('cover_url', $data) && $data['cover_url'] !== null) {
            $coverUrl = trim((string)$data['cover_url']);
            if ($coverUrl === '') $coverUrl = null;
            elseif (strlen($coverUrl) > 500) return ['cover_url zu lang (max. 500 Zeichen)', []];
        }

        $thankYou = null;
        if (array_key_exists('thank_you_text', $data) && $data['thank_you_text'] !== null) {
            $thankYou = trim((string)$data['thank_you_text']);
            if ($thankYou === '') $thankYou = null;
            elseif (strlen($thankYou) > 5000) return ['thank_you_text zu lang (max. 5000 Zeichen)', []];
        }

        return [null, [
            'slug'              => $slug,
            'name'              => $name,
            'description'       => isset($data['description']) ? trim((string)$data['description']) : null,
            'current_version'   => isset($data['current_version']) ? trim((string)$data['current_version']) : null,
            'ds24_product_id'   => isset($data['ds24_product_id']) ? trim((string)$data['ds24_product_id']) ?: null : null,
            'linked_course_id'  => $courseId,
            'plans'             => $plans,
            'status'            => $status,
            'cover_url'         => $coverUrl,
            'thank_you_text'    => $thankYou,
        ]];
    }

    /**
     * DB-Row in JSON-freundliches Array konvertieren
     */
    private function normalize(object $row): array
    {
        return [
            'id'                  => (int)$row->id,
            'slug'                => $row->slug,
            'name'                => $row->name,
            'description'         => $row->description,
            'current_version'     => $row->current_version,
            'ds24_product_id'     => $row->ds24_product_id,
            'linked_course_id'    => $row->linked_course_id !== null ? (int)$row->linked_course_id : null,
            'linked_course_title' => $row->linked_course_title ?? null,
            'plans'               => $row->plans ? json_decode($row->plans, true) : null,
            'cover_url'           => $row->cover_url ?? null,
            'thank_you_text'      => $row->thank_you_text ?? null,
            'status'              => $row->status,
            'license_count'       => isset($row->license_count) ? (int)$row->license_count : 0,
            'active_license_count'=> isset($row->active_license_count) ? (int)$row->active_license_count : 0,
            'created_at'          => $row->created_at,
            'updated_at'          => $row->updated_at,
        ];
    }
}
