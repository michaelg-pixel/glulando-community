<?php
/**
 * glulando.de — BuilderPageController v1.3 (03.07.2026)
 *
 * Phase 1 des KI-Funnel/Page-Builders.
 * Admin-CRUD fuer builder_pages (tenant-scoped via webapp_id).
 * Pages sind Block-JSON: [{"type":"hero","props":{...}}, ...]
 * Rendering: BuilderRenderService (public /p/{slug}).
 * v1.3: list() liefert funnel_name (JOIN builder_funnels) + sortiert nach
 *       Funnel/Step -> Frontend kann nach Funnel gruppieren.
 * v1.2: optin_raw_html — externer Autoresponder-Formular-Code (Seiten-Einst.).
 * v1.1: tracking_code, webhook_url, optin_redirect_url (Seiten-Einstellungen).
 *
 * Routen (routes-builder-admin.php, Auth + Role admin):
 *   GET    /api/v1/admin/builder/pages
 *   GET    /api/v1/admin/builder/pages/{id}
 *   POST   /api/v1/admin/builder/pages
 *   PATCH  /api/v1/admin/builder/pages/{id}
 *   DELETE /api/v1/admin/builder/pages/{id}
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class BuilderPageController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    private function webappId(): int
    {
        return (int)($GLOBALS['webapp_id'] ?? 0);
    }

    private function jsonInput(): array
    {
        $raw = file_get_contents('php://input');
        $d = json_decode($raw ?: '[]', true);
        return is_array($d) ? $d : [];
    }

    /** Slug normalisieren: nur a-z0-9 und Bindestrich. */
    private function normalizeSlug(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = str_replace(['ä','ö','ü','ß'], ['ae','oe','ue','ss'], $s);
        $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
        return trim(substr($s, 0, 120), '-');
    }

    /** URL-Feld: http(s) oder relativer Pfad, sonst null. */
    private function cleanUrl(string $u): ?string
    {
        $u = trim($u);
        if ($u === '') return null;
        return preg_match('#^(https?://|/)#i', $u) ? mb_substr($u, 0, 500) : null;
    }

    /** Block-JSON validieren: Array von Objekten mit type (string) + props (object). */
    private function validateBlocks($blocks): ?string
    {
        if (!is_array($blocks)) return 'blocks muss ein Array sein';
        if (count($blocks) > 40) return 'Maximal 40 Bloecke pro Seite';
        foreach ($blocks as $b) {
            if (!is_array($b) || empty($b['type']) || !is_string($b['type'])) {
                return 'Jeder Block braucht einen type';
            }
            if (isset($b['props']) && !is_array($b['props'])) {
                return 'props muss ein Objekt sein';
            }
        }
        return null;
    }

    // ------------------------------------------------------------ LIST
    public function list(): void
    {
        $wid = $this->webappId();
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }

        // v1.3: Funnel-Name via JOIN, Sortierung Funnel -> Step -> zuletzt geaendert.
        // Einzelseiten (funnel_id NULL) landen ans Ende (funnel_sort = big).
        $rows = $this->db->query(
            "SELECT p.id, p.funnel_id, p.funnel_step, p.slug, p.title, p.status,
                    p.views, p.cta_clicks, p.created_at, p.updated_at,
                    f.name AS funnel_name
               FROM builder_pages p
          LEFT JOIN builder_funnels f ON f.id = p.funnel_id
              WHERE p.webapp_id = ?
           ORDER BY (p.funnel_id IS NULL), p.funnel_id, p.funnel_step,
                    p.updated_at DESC",
            [$wid]
        );

        Response::success(['pages' => array_map(fn($r) => [
            'id'          => (int)$r->id,
            'funnel_id'   => $r->funnel_id !== null ? (int)$r->funnel_id : null,
            'funnel_step' => $r->funnel_step !== null ? (int)$r->funnel_step : null,
            'funnel_name' => $r->funnel_name,
            'slug'        => $r->slug,
            'title'       => $r->title,
            'status'      => $r->status,
            'views'       => (int)$r->views,
            'cta_clicks'  => (int)$r->cta_clicks,
            'url'         => '/p/' . $r->slug,
            'updated_at'  => $r->updated_at,
        ], $rows)]);
    }

    // ------------------------------------------------------------ GET ONE
    public function get(array $params): void
    {
        $wid = $this->webappId();
        $id  = (int)($params['id'] ?? 0);

        $r = $this->db->queryOne(
            "SELECT * FROM builder_pages WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$r) { Response::error('Seite nicht gefunden', 404); return; }

        Response::success(['page' => [
            'id'                 => (int)$r->id,
            'funnel_id'          => $r->funnel_id !== null ? (int)$r->funnel_id : null,
            'funnel_step'        => $r->funnel_step !== null ? (int)$r->funnel_step : null,
            'slug'               => $r->slug,
            'title'              => $r->title,
            'blocks'             => json_decode($r->blocks_json ?: '[]', true) ?: [],
            'meta_title'         => $r->meta_title,
            'meta_description'   => $r->meta_description,
            'tracking_code'      => $r->tracking_code,
            'webhook_url'        => $r->webhook_url,
            'optin_redirect_url' => $r->optin_redirect_url,
            'optin_raw_html'     => $r->optin_raw_html ?? null,
            'status'             => $r->status,
            'views'              => (int)$r->views,
            'cta_clicks'         => (int)$r->cta_clicks,
            'url'                => '/p/' . $r->slug,
        ]]);
    }

    // ------------------------------------------------------------ CREATE
    public function create(): void
    {
        $wid = $this->webappId();
        if ($wid <= 0) { Response::error('Keine Community', 400); return; }

        $in    = $this->jsonInput();
        $title = trim((string)($in['title'] ?? ''));
        if ($title === '') { Response::error('Titel fehlt', 422); return; }

        $slug = $this->normalizeSlug((string)($in['slug'] ?? $title));
        if ($slug === '') { Response::error('Ungueltiger Slug', 422); return; }

        $blocks = $in['blocks'] ?? [];
        if (($err = $this->validateBlocks($blocks)) !== null) {
            Response::error($err, 422); return;
        }

        // Slug-Kollision: Suffix anhaengen
        $base = $slug; $i = 1;
        while ($this->db->queryOne(
            "SELECT id FROM builder_pages WHERE webapp_id = ? AND slug = ? LIMIT 1",
            [$wid, $slug]
        )) {
            $slug = $base . '-' . (++$i);
            if ($i > 50) { Response::error('Slug bereits vergeben', 409); return; }
        }

        $this->db->execute(
            "INSERT INTO builder_pages
               (webapp_id, slug, title, blocks_json, meta_title, meta_description, status)
             VALUES (?, ?, ?, ?, ?, ?, 'draft')",
            [
                $wid, $slug, mb_substr($title, 0, 255),
                json_encode($blocks, JSON_UNESCAPED_UNICODE),
                mb_substr(trim((string)($in['meta_title'] ?? '')), 0, 255) ?: null,
                mb_substr(trim((string)($in['meta_description'] ?? '')), 0, 500) ?: null,
            ]
        );

        $row = $this->db->queryOne(
            "SELECT id FROM builder_pages WHERE webapp_id = ? AND slug = ? LIMIT 1",
            [$wid, $slug]
        );

        Response::success(['id' => (int)($row->id ?? 0), 'slug' => $slug, 'url' => '/p/' . $slug]);
    }

    // ------------------------------------------------------------ UPDATE
    public function update(array $params): void
    {
        $wid = $this->webappId();
        $id  = (int)($params['id'] ?? 0);

        $r = $this->db->queryOne(
            "SELECT id FROM builder_pages WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$id, $wid]
        );
        if (!$r) { Response::error('Seite nicht gefunden', 404); return; }

        $in   = $this->jsonInput();
        $sets = []; $args = [];

        if (isset($in['title'])) {
            $t = trim((string)$in['title']);
            if ($t === '') { Response::error('Titel darf nicht leer sein', 422); return; }
            $sets[] = 'title = ?'; $args[] = mb_substr($t, 0, 255);
        }
        if (isset($in['blocks'])) {
            if (($err = $this->validateBlocks($in['blocks'])) !== null) {
                Response::error($err, 422); return;
            }
            $sets[] = 'blocks_json = ?';
            $args[] = json_encode($in['blocks'], JSON_UNESCAPED_UNICODE);
        }
        if (isset($in['meta_title'])) {
            $sets[] = 'meta_title = ?';
            $args[] = mb_substr(trim((string)$in['meta_title']), 0, 255) ?: null;
        }
        if (isset($in['meta_description'])) {
            $sets[] = 'meta_description = ?';
            $args[] = mb_substr(trim((string)$in['meta_description']), 0, 500) ?: null;
        }
        if (isset($in['tracking_code'])) {
            $sets[] = 'tracking_code = ?';
            $args[] = mb_substr(trim((string)$in['tracking_code']), 0, 10000) ?: null;
        }
        if (isset($in['optin_raw_html'])) {
            $sets[] = 'optin_raw_html = ?';
            $args[] = mb_substr(trim((string)$in['optin_raw_html']), 0, 20000) ?: null;
        }
        if (isset($in['webhook_url'])) {
            $u = trim((string)$in['webhook_url']);
            $sets[] = 'webhook_url = ?';
            $args[] = ($u !== '' && preg_match('#^https?://#i', $u)) ? mb_substr($u, 0, 500) : null;
        }
        if (isset($in['optin_redirect_url'])) {
            $sets[] = 'optin_redirect_url = ?';
            $args[] = $this->cleanUrl((string)$in['optin_redirect_url']);
        }
        if (isset($in['status']) && in_array($in['status'], ['draft', 'published'], true)) {
            $sets[] = 'status = ?'; $args[] = $in['status'];
        }
        if (isset($in['slug'])) {
            $slug = $this->normalizeSlug((string)$in['slug']);
            if ($slug === '') { Response::error('Ungueltiger Slug', 422); return; }
            $dup = $this->db->queryOne(
                "SELECT id FROM builder_pages WHERE webapp_id = ? AND slug = ? AND id <> ? LIMIT 1",
                [$wid, $slug, $id]
            );
            if ($dup) { Response::error('Slug bereits vergeben', 409); return; }
            $sets[] = 'slug = ?'; $args[] = $slug;
        }

        if (!$sets) { Response::error('Keine Aenderungen', 422); return; }

        $args[] = $id; $args[] = $wid;
        $this->db->execute(
            "UPDATE builder_pages SET " . implode(', ', $sets) .
            " WHERE id = ? AND webapp_id = ?",
            $args
        );

        Response::success(['updated' => true]);
    }

    // ------------------------------------------------------------ DELETE
    public function delete(array $params): void
    {
        $wid = $this->webappId();
        $id  = (int)($params['id'] ?? 0);

        $this->db->execute(
            "DELETE FROM builder_pages WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        Response::success(['deleted' => true]);
    }
}
