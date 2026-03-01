<?php
/**
 * glulando.de — Landing Page Controller
 * Salespage, Opt-in, Funnel, Danke-Seiten, VSL-Seiten, Custom
 *
 * Endpunkte (Public):
 * - GET    /p/{slug}                      → Seite rendern (published)
 * - POST   /p/{slug}/optin                → Opt-in Eintragung
 *
 * Endpunkte (Admin):
 * - GET    /admin/landing-pages           → Alle Seiten auflisten
 * - POST   /admin/landing-pages           → Seite erstellen
 * - GET    /admin/landing-pages/{id}      → Seite laden (Edit)
 * - PATCH  /admin/landing-pages/{id}      → Seite bearbeiten
 * - DELETE /admin/landing-pages/{id}      → Seite löschen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LandingPageController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── Public ─────────────────────────────────────────────

    /**
     * GET /api/v1/p/{slug}
     */
    public function showPublic(array $params): void
    {
        $slug = trim($params['slug'] ?? '');
        if (empty($slug)) {
            Response::error('Slug erforderlich.', 400);
        }

        $page = $this->db->queryOne(
            "SELECT * FROM landing_pages WHERE slug = ? AND status = 'published'",
            [$slug]
        );

        if (!$page) {
            Response::error('Seite nicht gefunden.', 404);
        }

        // View-Counter hochzählen
        $this->db->execute(
            "UPDATE landing_pages SET view_count = view_count + 1 WHERE id = ?",
            [$page->id]
        );

        Response::success(['page' => $this->formatPage($page)]);
    }

    /**
     * POST /api/v1/p/{slug}/optin
     */
    public function optinSubmit(array $params): void
    {
        $slug = trim($params['slug'] ?? '');
        $input = $this->getJsonInput();

        $page = $this->db->queryOne(
            "SELECT id, webapp_id, optin_redirect_url FROM landing_pages WHERE slug = ? AND status = 'published' AND optin_enabled = 1",
            [$slug]
        );

        if (!$page) {
            Response::error('Opt-in nicht verfügbar.', 404);
        }

        $email = trim($input['email'] ?? '');
        $name = trim($input['name'] ?? '');

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Gültige E-Mail-Adresse erforderlich.', 422);
        }

        // In email_opt_ins speichern
        $this->db->insert(
            "INSERT INTO email_opt_ins (webapp_id, email, name, source, source_id, opted_in_at)
             VALUES (?, ?, ?, 'landing_page', ?, NOW())
             ON DUPLICATE KEY UPDATE name = VALUES(name), opted_in_at = NOW()",
            [$page->webapp_id, $email, $name, $page->id]
        );

        // Conversion-Counter
        $this->db->execute(
            "UPDATE landing_pages SET conversion_count = conversion_count + 1 WHERE id = ?",
            [$page->id]
        );

        Response::success([
            'redirect_url' => $page->optin_redirect_url ?: null,
        ], 'Erfolgreich eingetragen!');
    }

    // ─── Admin ──────────────────────────────────────────────

    /**
     * GET /api/v1/admin/landing-pages
     */
    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $pages = $this->db->query(
            "SELECT * FROM landing_pages WHERE webapp_id = ? ORDER BY created_at DESC",
            [$webapp->id]
        );

        $items = array_map(fn($p) => $this->formatPage($p), $pages);

        Response::success(['pages' => $items, 'count' => count($items)]);
    }

    /**
     * POST /api/v1/admin/landing-pages
     */
    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $title = trim($input['title'] ?? '');
        if (empty($title)) {
            Response::error('Titel ist erforderlich.', 422);
        }

        // Slug generieren oder übernehmen
        $slug = $this->generateSlug($input['slug'] ?? $title, $webapp->id);

        $id = $this->db->insert(
            "INSERT INTO landing_pages (
                webapp_id, title, slug, page_type,
                headline, subheadline, body_html, hero_image_url,
                cta_text, cta_url, cta_color,
                optin_enabled, optin_headline, optin_button_text, optin_redirect_url,
                template, primary_color, background_color, text_color, font_family, custom_css,
                meta_title, meta_description, og_image_url, tracking_pixel,
                status, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, NOW())",
            [
                $webapp->id,
                $title,
                $slug,
                $input['page_type'] ?? 'salespage',
                $input['headline'] ?? null,
                $input['subheadline'] ?? null,
                $input['body_html'] ?? null,
                $input['hero_image_url'] ?? null,
                $input['cta_text'] ?? 'Jetzt starten',
                $input['cta_url'] ?? null,
                $input['cta_color'] ?? '#1E40AF',
                $input['optin_enabled'] ?? 0,
                $input['optin_headline'] ?? null,
                $input['optin_button_text'] ?? 'Kostenlos eintragen',
                $input['optin_redirect_url'] ?? null,
                $input['template'] ?? 'modern',
                $input['primary_color'] ?? '#1E40AF',
                $input['background_color'] ?? '#FFFFFF',
                $input['text_color'] ?? '#111111',
                $input['font_family'] ?? 'Inter',
                $input['custom_css'] ?? null,
                $input['meta_title'] ?? null,
                $input['meta_description'] ?? null,
                $input['og_image_url'] ?? null,
                $input['tracking_pixel'] ?? null,
                $user->sub,
            ]
        );

        Response::success(['id' => $id, 'slug' => $slug], 'Seite erstellt.', 201);
    }

    /**
     * GET /api/v1/admin/landing-pages/{id}
     */
    public function show(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $pageId = (int) ($params['id'] ?? 0);

        $page = $this->db->queryOne(
            "SELECT * FROM landing_pages WHERE id = ? AND webapp_id = ?",
            [$pageId, $webapp->id]
        );

        if (!$page) {
            Response::error('Seite nicht gefunden.', 404);
        }

        Response::success(['page' => $this->formatPage($page)]);
    }

    /**
     * PATCH /api/v1/admin/landing-pages/{id}
     */
    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $pageId = (int) ($params['id'] ?? 0);

        $page = $this->db->queryOne(
            "SELECT id FROM landing_pages WHERE id = ? AND webapp_id = ?",
            [$pageId, $webapp->id]
        );
        if (!$page) {
            Response::error('Seite nicht gefunden.', 404);
        }

        $allowed = [
            'title', 'slug', 'page_type',
            'headline', 'subheadline', 'body_html', 'hero_image_url',
            'cta_text', 'cta_url', 'cta_color',
            'optin_enabled', 'optin_headline', 'optin_button_text', 'optin_redirect_url',
            'template', 'primary_color', 'background_color', 'text_color', 'font_family', 'custom_css',
            'meta_title', 'meta_description', 'og_image_url', 'tracking_pixel',
            'status',
        ];

        $fields = [];
        $values = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) {
                // Slug validieren
                if ($f === 'slug' && !empty($input[$f])) {
                    $input[$f] = $this->generateSlug($input[$f], $webapp->id, $pageId);
                }
                $fields[] = "{$f} = ?";
                $values[] = $input[$f];
            }
        }

        if (empty($fields)) {
            Response::error('Keine Änderungen.', 422);
        }

        $values[] = $pageId;
        $this->db->execute(
            "UPDATE landing_pages SET " . implode(', ', $fields) . " WHERE id = ?",
            $values
        );

        Response::success(null, 'Seite aktualisiert.');
    }

    /**
     * DELETE /api/v1/admin/landing-pages/{id}
     */
    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $pageId = (int) ($params['id'] ?? 0);

        $page = $this->db->queryOne(
            "SELECT id FROM landing_pages WHERE id = ? AND webapp_id = ?",
            [$pageId, $webapp->id]
        );
        if (!$page) {
            Response::error('Seite nicht gefunden.', 404);
        }

        $this->db->execute("DELETE FROM landing_pages WHERE id = ?", [$pageId]);
        Response::success(null, 'Seite gelöscht.');
    }

    // ─── Helpers ────────────────────────────────────────────

    private function formatPage(object $p): array
    {
        return [
            'id'                => $p->id,
            'webapp_id'         => $p->webapp_id,
            'title'             => $p->title,
            'slug'              => $p->slug,
            'page_type'         => $p->page_type,
            'headline'          => $p->headline,
            'subheadline'       => $p->subheadline,
            'body_html'         => $p->body_html,
            'hero_image_url'    => $p->hero_image_url,
            'cta_text'          => $p->cta_text,
            'cta_url'           => $p->cta_url,
            'cta_color'         => $p->cta_color,
            'optin_enabled'     => (bool) ($p->optin_enabled ?? false),
            'optin_headline'    => $p->optin_headline,
            'optin_button_text' => $p->optin_button_text,
            'optin_redirect_url'=> $p->optin_redirect_url,
            'template'          => $p->template,
            'primary_color'     => $p->primary_color,
            'background_color'  => $p->background_color,
            'text_color'        => $p->text_color,
            'font_family'       => $p->font_family ?? 'Inter',
            'custom_css'        => $p->custom_css,
            'meta_title'        => $p->meta_title,
            'meta_description'  => $p->meta_description,
            'og_image_url'      => $p->og_image_url,
            'tracking_pixel'    => $p->tracking_pixel,
            'status'            => $p->status,
            'view_count'        => (int) ($p->view_count ?? 0),
            'conversion_count'  => (int) ($p->conversion_count ?? 0),
            'created_at'        => $p->created_at,
            'updated_at'        => $p->updated_at ?? null,
        ];
    }

    private function generateSlug(string $input, int $webappId, ?int $excludeId = null): string
    {
        $slug = strtolower(trim($input));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');

        if (empty($slug)) {
            $slug = 'seite-' . time();
        }

        // Eindeutigkeit prüfen
        $check = $excludeId
            ? $this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ? AND id != ?", [$slug, $webappId, $excludeId])
            : $this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ?", [$slug, $webappId]);

        if ($check) {
            $slug .= '-' . substr(md5(microtime()), 0, 4);
        }

        return $slug;
    }

    private function getAuthUser(): object
    {
        $authUser = $GLOBALS['auth_user'] ?? null;
        if (!$authUser) { Response::error('Nicht autorisiert', 401); exit; }
        return $authUser;
    }

    private function getWebApp(object $user): object
    {
        $webapp = $this->db->queryOne(
            "SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$webapp) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $webapp;
    }

    private function getJsonInput(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
