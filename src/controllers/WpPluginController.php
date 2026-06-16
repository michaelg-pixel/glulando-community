<?php
/**
 * WpPluginController v2.0.1 (16.06.2026)
 *
 * v2.0.1 (16.06.2026):
 *   - Bugfix: owner_user_id liegt auf `tenants`, nicht `webapps`. Beide
 *     Filter-Queries (promotableWebapps + target_webapp_id-Validierung)
 *     joinen jetzt tenants und filtern t.owner_user_id IN (1,18).
 * v2.0 (16.06.2026):
 *   - Ziel-Community-Auswahl (target_webapp_id) zeigt nur EIGENE Communities,
 *     erkannt am owner_user_id (Michaels beide Accounts: 1 + 18). Kunden-
 *     Communities (fremder Owner) erscheinen nicht mehr. Konstante
 *     OWN_OWNER_IDS. Promote-Block bleibt auf tenant_id=1.
 * v1.9 (16.06.2026):
 *   - Ziel-Community-Auswahl zeigte ALLE oeffentlichen Communities (verworfen,
 *     da auch Kunden-Communities sichtbar waren).
 * v1.8 (12.06.2026):
 *   - + target_webapp_id (Ziel-Community fuer DS24-Danke-Seite). Steuert,
 *     in welche eigene Community (Subdomain) der Kaeufer nach dem Kauf
 *     geleitet wird. NULL = Hauptcommunity (app.glulando.de). Schreibbar
 *     via create()/update(), validiert + lesbar via normalize().
 * v1.7 (30.05.2026):
 *   - + promote_end_at (Zeitfenster-Ende). Nach Ablauf bewerben KI-Experten
 *     das Plugin nicht mehr. Schreibbar/lesbar/validiert analog start_at.
 * v1.6 (30.05.2026):
 *   - + Promote-Felder (promote_enabled, promote_start_at, promote_webapp_ids)
 *     schreibbar via update() + lesbar via normalize(). Steuert, ob/ab wann/in
 *     welchen Communities KI-Experten das Plugin organisch bewerben (Drafts).
 *   - + promotableWebapps() Endpoint: Liste der eigenen aktiven Communities
 *     zur Auswahl im UI.
 * v1.5 (21.05.2026):
 *   - normalize() exponiert zip-Status (has_zip, zip_filename, zip_size,
 *     zip_uploaded_at) fuer den .zip-Upload-Patch. zip_path bleibt intern.
 * v1.4 (20.05.2026):
 *   - + support_space_id (Verknuepfung zu Q&A-Space in Plattform-Community).
 *   - + availableSpaces() Endpoint: Liste der Q&A-Spaces in webapp_id=1.
 * v1.3.1: JSON_CONTAINS Bugfix.
 * v1.3: + is_bundle / bundled_plugin_ids.
 * v1.2: generateCover via WpPluginCoverService.
 * v1.1: + cover_url + thank_you_text + generateCover.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WpPluginCoverService;

class WpPluginController
{
    private const PLATFORM_WEBAPP_ID = 1;

    /** v2.0: Michaels eigene Account-IDs. Communities, deren Tenant diesem
     *  owner_user_id gehoert, gelten als "eigene" und sind als Ziel-Community
     *  waehlbar. owner_user_id liegt auf `tenants`. */
    private const OWN_OWNER_IDS = [1, 18];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function index(): void
    {
        $rows = $this->db->query(
            "SELECT p.*,
                    c.title AS linked_course_title,
                    s.name  AS support_space_name,
                    (SELECT COUNT(*) FROM wp_plugin_licenses l
                       WHERE l.plugin_id = p.id) AS license_count,
                    (SELECT COUNT(*) FROM wp_plugin_licenses l
                       WHERE l.plugin_id = p.id AND l.status = 'active') AS active_license_count
               FROM wp_plugins p
          LEFT JOIN courses c ON c.id = p.linked_course_id
          LEFT JOIN community_spaces s ON s.id = p.support_space_id
           ORDER BY p.created_at DESC"
        );

        $plugins = array_map([$this, 'normalize'], $rows);
        Response::success(['plugins' => $plugins]);
    }

    public function show(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $row = $this->db->queryOne(
            "SELECT p.*, c.title AS linked_course_title, s.name AS support_space_name
               FROM wp_plugins p
          LEFT JOIN courses c ON c.id = p.linked_course_id
          LEFT JOIN community_spaces s ON s.id = p.support_space_id
              WHERE p.id = ?",
            [$id]
        );
        if (!$row) { Response::error('Plugin nicht gefunden', 404); return; }

        Response::success(['plugin' => $this->normalize($row)]);
    }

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
                 ds24_product_id, linked_course_id, support_space_id,
                 target_webapp_id, plans,
                 cover_url, thank_you_text, status,
                 is_bundle, bundled_plugin_ids)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $payload['slug'], $payload['name'], $payload['description'],
                $payload['current_version'], $payload['ds24_product_id'],
                $payload['linked_course_id'], $payload['support_space_id'],
                $payload['target_webapp_id'],
                $payload['plans'] !== null ? json_encode($payload['plans']) : null,
                $payload['cover_url'], $payload['thank_you_text'], $payload['status'],
                $payload['is_bundle'] ? 1 : 0,
                $payload['bundled_plugin_ids'] !== null
                    ? json_encode($payload['bundled_plugin_ids']) : null,
            ]
        );
        Response::success(['id' => $this->db->lastInsertId(), 'message' => 'Plugin angelegt']);
    }

    public function update(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $existing = $this->db->queryOne("SELECT * FROM wp_plugins WHERE id = ?", [$id]);
        if (!$existing) { Response::error('Plugin nicht gefunden', 404); return; }

        $data = $this->readJson();
        [$err, $payload] = $this->validate($data, true, (int)$existing->id);
        if ($err) { Response::error($err, 400); return; }

        $set = []; $vals = [];
        foreach (['slug','name','description','current_version',
                  'ds24_product_id','linked_course_id','support_space_id',
                  'target_webapp_id',
                  'status','cover_url','thank_you_text',
                  'promote_enabled','promote_start_at','promote_end_at'] as $f) {
            if (array_key_exists($f, $data)) {
                $set[] = "$f = ?";
                $vals[] = $payload[$f];
            }
        }
        if (array_key_exists('plans', $data)) {
            $set[] = "plans = ?";
            $vals[] = $payload['plans'] !== null ? json_encode($payload['plans']) : null;
        }
        if (array_key_exists('is_bundle', $data)) {
            $set[] = "is_bundle = ?";
            $vals[] = $payload['is_bundle'] ? 1 : 0;
        }
        if (array_key_exists('bundled_plugin_ids', $data)) {
            $set[] = "bundled_plugin_ids = ?";
            $vals[] = $payload['bundled_plugin_ids'] !== null
                ? json_encode($payload['bundled_plugin_ids']) : null;
        }
        if (array_key_exists('promote_webapp_ids', $data)) {
            $set[] = "promote_webapp_ids = ?";
            $vals[] = $payload['promote_webapp_ids'] !== null
                ? json_encode($payload['promote_webapp_ids']) : null;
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

    public function destroy(array $params): void
    {
        $id = (int)($params['id'] ?? 0);
        if (!$id) { Response::error('ID fehlt', 400); return; }

        $licenseCount = $this->db->queryOne(
            "SELECT COUNT(*) AS c FROM wp_plugin_licenses WHERE plugin_id = ?",
            [$id]
        );
        if ($licenseCount && (int)$licenseCount->c > 0) {
            Response::error('Plugin hat Lizenzen \u2014 bitte zuerst entfernen oder deaktivieren.', 409);
            return;
        }

        $usedInBundle = $this->db->queryOne(
            "SELECT id, name FROM wp_plugins
              WHERE is_bundle = 1
                AND JSON_CONTAINS(bundled_plugin_ids, ?, '$')
              LIMIT 1",
            [json_encode($id)]
        );
        if ($usedInBundle) {
            Response::error('Plugin ist Bestandteil eines Bundles ("' . $usedInBundle->name . '") \u2014 bitte zuerst entfernen.', 409);
            return;
        }

        $this->db->execute("DELETE FROM wp_plugins WHERE id = ?", [$id]);
        Response::success(['message' => 'Plugin geloescht']);
    }

    public function availableCourses(): void
    {
        $rows = $this->db->query(
            "SELECT id, title, status, category
               FROM courses
              WHERE webapp_id = ? AND status IN ('draft','published')
           ORDER BY status = 'published' DESC, id DESC LIMIT 200",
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

    /**
     * v1.4: Verfuegbare Spaces der Plattform-Community fuer Plugin-Verknuepfung.
     * Bevorzugt q&a-Type Spaces, aber alle aktiven werden gelistet.
     */
    public function availableSpaces(): void
    {
        $rows = $this->db->query(
            "SELECT id, name, slug, space_type, icon
               FROM community_spaces
              WHERE webapp_id = ?
                AND status = 'active'
                AND (is_archived = 0 OR is_archived IS NULL)
           ORDER BY space_type = 'qa' DESC, sort_order ASC, name ASC
              LIMIT 100",
            [self::PLATFORM_WEBAPP_ID]
        );
        $spaces = array_map(fn($r) => [
            'id'         => (int)$r->id,
            'name'       => $r->name,
            'slug'       => $r->slug,
            'space_type' => $r->space_type,
            'icon'       => $r->icon,
        ], $rows);
        Response::success(['spaces' => $spaces]);
    }

    /**
     * v1.6: Communities zur Ziel-/Promote-Auswahl.
     * v2.0.1: Nur EIGENE Communities (tenants.owner_user_id IN OWN_OWNER_IDS).
     *       Damit erscheinen Michaels Themen-Communities (z.B. digitale-
     *       produkte-community), aber keine Kunden-Communities. Promote-Gating
     *       bleibt serverseitig in validate() zusaetzlich auf tenant_id=1.
     */
    public function promotableWebapps(): void
    {
        $ph = implode(',', array_fill(0, count(self::OWN_OWNER_IDS), '?'));
        $rows = $this->db->query(
            "SELECT w.id, w.name, w.subdomain, w.niche
               FROM webapps w
               JOIN tenants t ON t.id = w.tenant_id
              WHERE w.status = 'active'
                AND t.owner_user_id IN ($ph)
           ORDER BY w.id ASC LIMIT 200",
            self::OWN_OWNER_IDS
        );
        $webapps = array_map(fn($r) => [
            'id'        => (int)$r->id,
            'name'      => $r->name,
            'subdomain' => $r->subdomain,
            'niche'     => $r->niche ?? null,
        ], $rows);
        Response::success(['webapps' => $webapps]);
    }

    public function generateCover(array $params): void
    {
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
                (string)$plugin->slug, (string)$plugin->name,
                (string)($plugin->description ?? '')
            );
            if (empty($result['success']) || empty($result['url'])) {
                Response::error('KI-Cover fehlgeschlagen: ' . ($result['error'] ?? 'unbekannt'), 500);
                return;
            }
            $this->db->execute("UPDATE wp_plugins SET cover_url = ? WHERE id = ?", [$result['url'], $id]);
            Response::success([
                'cover_url'      => $result['url'],
                'cover_url_ds24' => $result['url_ds24'] ?? $result['url'],
                'message'        => 'Cover generiert',
            ]);
        } catch (\Throwable $e) {
            error_log('[WpPluginCoverGen] ' . $e->getMessage());
            Response::error('Cover-Generierung fehlgeschlagen: ' . $e->getMessage(), 500);
        }
    }

    /* ── HELPERS ──────────────────────────────────────────────────── */
    private function readJson(): array
    {
        $raw = file_get_contents('php://input') ?: '';
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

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

        // v1.4: Support-Space-Validierung (nur Spaces in Plattform-Community)
        $spaceId = null;
        if (array_key_exists('support_space_id', $data) && $data['support_space_id'] !== null && $data['support_space_id'] !== '') {
            $spaceId = (int)$data['support_space_id'];
            $exists = $this->db->queryOne(
                "SELECT id FROM community_spaces WHERE id = ? AND webapp_id = ? LIMIT 1",
                [$spaceId, self::PLATFORM_WEBAPP_ID]
            );
            if (!$exists) return ['Support-Space nicht gefunden (muss in Plattform-Community sein)', []];
        }

        // v2.0.1: Ziel-Community-Validierung. NULL/leer = Hauptcommunity.
        // Nur eigene Communities (tenants.owner_user_id IN OWN_OWNER_IDS).
        $targetWebappId = null;
        if (array_key_exists('target_webapp_id', $data) && $data['target_webapp_id'] !== null && $data['target_webapp_id'] !== '') {
            $targetWebappId = (int)$data['target_webapp_id'];
            $ph = implode(',', array_fill(0, count(self::OWN_OWNER_IDS), '?'));
            $exists = $this->db->queryOne(
                "SELECT w.id FROM webapps w
                   JOIN tenants t ON t.id = w.tenant_id
                  WHERE w.id = ? AND w.status = 'active'
                    AND t.owner_user_id IN ($ph) LIMIT 1",
                array_merge([$targetWebappId], self::OWN_OWNER_IDS)
            );
            if (!$exists) return ['Ziel-Community nicht gefunden (nur eigene aktive Communities erlaubt)', []];
        }

        $plans = null;
        if (array_key_exists('plans', $data) && $data['plans'] !== null && $data['plans'] !== '') {
            if (is_string($data['plans'])) $plans = json_decode($data['plans'], true);
            elseif (is_array($data['plans'])) $plans = $data['plans'];
            if ($plans !== null && !is_array($plans)) return ['Plans muss JSON-Objekt sein', []];
        }

        $coverUrl = null;
        if (array_key_exists('cover_url', $data) && $data['cover_url'] !== null) {
            $coverUrl = trim((string)$data['cover_url']);
            if ($coverUrl === '') $coverUrl = null;
            elseif (strlen($coverUrl) > 500) return ['cover_url zu lang', []];
        }

        $thankYou = null;
        if (array_key_exists('thank_you_text', $data) && $data['thank_you_text'] !== null) {
            $thankYou = trim((string)$data['thank_you_text']);
            if ($thankYou === '') $thankYou = null;
            elseif (strlen($thankYou) > 5000) return ['thank_you_text zu lang', []];
        }

        // v1.6: Promote-Gating
        $promoteEnabled = null;
        if (array_key_exists('promote_enabled', $data)) {
            $promoteEnabled = !empty($data['promote_enabled']) ? 1 : 0;
        }

        $promoteStartAt = null;
        if (array_key_exists('promote_start_at', $data)) {
            $raw = $data['promote_start_at'];
            if ($raw === null || $raw === '') {
                $promoteStartAt = null;
            } else {
                $ts = strtotime((string)$raw);
                if ($ts === false) return ['promote_start_at ungueltiges Datum', []];
                $promoteStartAt = date('Y-m-d H:i:s', $ts);
            }
        }

        // v1.7: Promote-Ende (Zeitfenster)
        $promoteEndAt = null;
        if (array_key_exists('promote_end_at', $data)) {
            $raw = $data['promote_end_at'];
            if ($raw === null || $raw === '') {
                $promoteEndAt = null;
            } else {
                $ts = strtotime((string)$raw);
                if ($ts === false) return ['promote_end_at ungueltiges Datum', []];
                $promoteEndAt = date('Y-m-d H:i:s', $ts);
            }
        }
        // Plausibilitaet: Ende muss nach Start liegen
        if ($promoteStartAt !== null && $promoteEndAt !== null
            && strtotime($promoteEndAt) <= strtotime($promoteStartAt)) {
            return ['Promote-Ende muss nach dem Start liegen', []];
        }

        $promoteWebappIds = null;
        if (array_key_exists('promote_webapp_ids', $data) && $data['promote_webapp_ids'] !== null) {
            $raw = $data['promote_webapp_ids'];
            if (is_string($raw)) $raw = json_decode($raw, true);
            if (!is_array($raw)) return ['promote_webapp_ids muss Array sein', []];
            $promoteWebappIds = [];
            foreach ($raw as $wid) {
                $wid = (int)$wid;
                if ($wid <= 0) continue;
                if (!in_array($wid, $promoteWebappIds, true)) $promoteWebappIds[] = $wid;
            }
            if (!empty($promoteWebappIds)) {
                $placeholders = implode(',', array_fill(0, count($promoteWebappIds), '?'));
                // Promote nur in der echten Plattform-Community (tenant_id=1)
                $valid = $this->db->query(
                    "SELECT id FROM webapps WHERE id IN ($placeholders) AND tenant_id = ?",
                    array_merge($promoteWebappIds, [self::PLATFORM_WEBAPP_ID])
                );
                if (count($valid) !== count($promoteWebappIds)) {
                    return ['Mindestens eine Community gehoert nicht zur Plattform (nur eigene erlaubt)', []];
                }
            }
        }

        // Bundle-Logik
        $isBundle = !empty($data['is_bundle']);
        $bundleIds = null;
        if (array_key_exists('bundled_plugin_ids', $data) && $data['bundled_plugin_ids'] !== null) {
            $raw = $data['bundled_plugin_ids'];
            if (is_string($raw)) $raw = json_decode($raw, true);
            if (!is_array($raw)) return ['bundled_plugin_ids muss Array sein', []];

            $bundleIds = [];
            foreach ($raw as $pid) {
                $pid = (int)$pid;
                if ($pid <= 0) continue;
                if ($existingId && $pid === $existingId) return ['Bundle darf sich nicht selbst enthalten', []];
                if (!in_array($pid, $bundleIds, true)) $bundleIds[] = $pid;
            }
            if (!empty($bundleIds)) {
                $placeholders = implode(',', array_fill(0, count($bundleIds), '?'));
                $items = $this->db->query(
                    "SELECT id, name, is_bundle FROM wp_plugins WHERE id IN ($placeholders)",
                    $bundleIds
                );
                if (count($items) !== count($bundleIds)) return ['Mindestens ein bundle-item nicht gefunden', []];
                foreach ($items as $it) {
                    if ((int)$it->is_bundle === 1) return ['Bundle darf kein anderes Bundle enthalten ("' . $it->name . '")', []];
                }
            }
        }
        if ($isBundle && empty($bundleIds)) return ['Bundle muss mindestens 1 Plugin enthalten', []];
        if (!$isBundle && !empty($bundleIds)) $isBundle = true;

        return [null, [
            'slug'               => $slug,
            'name'               => $name,
            'description'        => isset($data['description']) ? trim((string)$data['description']) : null,
            'current_version'    => isset($data['current_version']) ? trim((string)$data['current_version']) : null,
            'ds24_product_id'    => isset($data['ds24_product_id']) ? trim((string)$data['ds24_product_id']) ?: null : null,
            'linked_course_id'   => $courseId,
            'support_space_id'   => $spaceId,
            'target_webapp_id'   => $targetWebappId,
            'plans'              => $plans,
            'status'             => $status,
            'cover_url'          => $coverUrl,
            'thank_you_text'     => $thankYou,
            'promote_enabled'    => $promoteEnabled,
            'promote_start_at'   => $promoteStartAt,
            'promote_end_at'     => $promoteEndAt,
            'promote_webapp_ids' => $promoteWebappIds,
            'is_bundle'          => $isBundle,
            'bundled_plugin_ids' => $bundleIds,
        ]];
    }

    private function normalize(object $row): array
    {
        $bundleIds = [];
        if (!empty($row->bundled_plugin_ids)) {
            $decoded = json_decode((string)$row->bundled_plugin_ids, true);
            if (is_array($decoded)) {
                foreach ($decoded as $pid) {
                    $pid = (int)$pid;
                    if ($pid > 0) $bundleIds[] = $pid;
                }
            }
        }
        $bundleItems = [];
        if (!empty($bundleIds)) {
            $placeholders = implode(',', array_fill(0, count($bundleIds), '?'));
            $items = $this->db->query(
                "SELECT id, slug, name, status FROM wp_plugins WHERE id IN ($placeholders)",
                $bundleIds
            );
            foreach ($items as $it) {
                $bundleItems[] = [
                    'id' => (int)$it->id, 'slug' => $it->slug,
                    'name' => $it->name, 'status' => $it->status,
                ];
            }
        }

        $promoteWebappIds = [];
        if (!empty($row->promote_webapp_ids)) {
            $decoded = json_decode((string)$row->promote_webapp_ids, true);
            if (is_array($decoded)) {
                foreach ($decoded as $wid) {
                    $wid = (int)$wid;
                    if ($wid > 0) $promoteWebappIds[] = $wid;
                }
            }
        }

        return [
            'id'                  => (int)$row->id,
            'slug'                => $row->slug,
            'name'                => $row->name,
            'description'         => $row->description,
            'current_version'     => $row->current_version,
            'ds24_product_id'     => $row->ds24_product_id,
            'linked_course_id'    => $row->linked_course_id !== null ? (int)$row->linked_course_id : null,
            'linked_course_title' => $row->linked_course_title ?? null,
            'support_space_id'    => $row->support_space_id !== null ? (int)$row->support_space_id : null,
            'support_space_name'  => $row->support_space_name ?? null,
            'target_webapp_id'    => isset($row->target_webapp_id) && $row->target_webapp_id !== null ? (int)$row->target_webapp_id : null,
            'plans'               => $row->plans ? json_decode($row->plans, true) : null,
            'cover_url'           => $row->cover_url ?? null,
            'thank_you_text'      => $row->thank_you_text ?? null,
            'status'              => $row->status,
            'promote_enabled'     => isset($row->promote_enabled) ? (bool)$row->promote_enabled : false,
            'promote_start_at'    => $row->promote_start_at ?? null,
            'promote_end_at'      => $row->promote_end_at ?? null,
            'promote_webapp_ids'  => $promoteWebappIds,
            'promote_last_run_at' => $row->promote_last_run_at ?? null,
            'is_bundle'           => isset($row->is_bundle) ? (bool)$row->is_bundle : false,
            'bundled_plugin_ids'  => $bundleIds,
            'bundle_items'        => $bundleItems,
            'has_zip'             => !empty($row->zip_path),
            'zip_filename'        => $row->zip_filename ?? null,
            'zip_size'            => isset($row->zip_size) && $row->zip_size !== null ? (int)$row->zip_size : null,
            'zip_uploaded_at'     => $row->zip_uploaded_at ?? null,
            'license_count'       => isset($row->license_count) ? (int)$row->license_count : 0,
            'active_license_count'=> isset($row->active_license_count) ? (int)$row->active_license_count : 0,
            'created_at'          => $row->created_at,
            'updated_at'          => $row->updated_at,
        ];
    }
}
