<?php
/**
 * glulando.de — Landing Page Controller v2.1
 * v2.1 — 2026-03-14: SmartCRM Hook bei optinSubmit() — Lead auto-create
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

    public function showPublic(array $params): void
    {
        $slug = trim($params['slug'] ?? '');
        if (empty($slug)) { Response::error('Slug erforderlich.', 400); }

        $page = $this->db->queryOne(
            "SELECT * FROM landing_pages WHERE slug = ? AND status = 'published'", [$slug]
        );
        if (!$page) { Response::error('Seite nicht gefunden.', 404); }

        $this->db->execute("UPDATE landing_pages SET view_count = view_count + 1 WHERE id = ?", [$page->id]);
        Response::success(['page' => $this->formatPage($page)]);
    }

    public function optinSubmit(array $params): void
    {
        $slug = trim($params['slug'] ?? '');
        $input = $this->getJsonInput();

        $page = $this->db->queryOne(
            "SELECT id, webapp_id, title, optin_redirect_url FROM landing_pages WHERE slug = ? AND status = 'published' AND optin_enabled = 1", [$slug]
        );
        if (!$page) { Response::error('Opt-in nicht verfügbar.', 404); }

        $email = trim($input['email'] ?? '');
        $name = trim($input['name'] ?? '');
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Gültige E-Mail-Adresse erforderlich.', 422);
        }

        $this->db->insert(
            "INSERT INTO email_opt_ins (webapp_id, email, name, source, source_id, opted_in_at)
             VALUES (?, ?, ?, 'landing_page', ?, NOW())
             ON DUPLICATE KEY UPDATE name = VALUES(name), opted_in_at = NOW()",
            [$page->webapp_id, $email, $name, $page->id]
        );

        $this->db->execute(
            "UPDATE landing_pages SET conversion_count = conversion_count + 1 WHERE id = ?", [$page->id]
        );

        // ═══════════════════════════════════════════════
        // SmartCRM Integration — Lead aus Opt-in erstellen
        // ═══════════════════════════════════════════════
        try {
            $existing = $this->db->queryOne(
                "SELECT id, tags FROM crm_leads WHERE webapp_id = ? AND email = ?",
                [$page->webapp_id, $email]
            );
            if (!$existing) {
                $nameParts = explode(' ', $name, 2);
                $leadId = $this->db->insert(
                    "INSERT INTO crm_leads (webapp_id, first_name, last_name, email, source, stage, score, value_eur, tags, notes, created_at, updated_at)
                     VALUES (?, ?, ?, ?, 'form', 'new', 20, 0, ?, ?, NOW(), NOW())",
                    [
                        $page->webapp_id,
                        $nameParts[0] ?? '', $nameParts[1] ?? '',
                        $email,
                        json_encode(['landing_page', $slug]),
                        "Opt-in: {$page->title} ({$slug})"
                    ]
                );
                $this->db->insert(
                    "INSERT INTO crm_activities (lead_id, webapp_id, activity_type, subject, content, completed, created_at)
                     VALUES (?, ?, 'note', ?, ?, 1, NOW())",
                    [$leadId, $page->webapp_id, 'Landing Page Opt-in', "Automatisch erstellt via Landing Page \"{$page->title}\""]
                );
            } else {
                // Existiert → Activity + Tag updaten
                $this->db->insert(
                    "INSERT INTO crm_activities (lead_id, webapp_id, activity_type, subject, content, completed, created_at)
                     VALUES (?, ?, 'note', ?, ?, 1, NOW())",
                    [$existing->id, $page->webapp_id, 'Erneuter Opt-in', "Landing Page \"{$page->title}\" ({$slug})"]
                );
                $tags = json_decode($existing->tags ?? '[]', true) ?: [];
                if (!in_array($slug, $tags)) { $tags[] = $slug; }
                if (!in_array('landing_page', $tags)) { $tags[] = 'landing_page'; }
                $this->db->execute("UPDATE crm_leads SET tags = ?, updated_at = NOW() WHERE id = ?", [json_encode($tags), $existing->id]);
            }
        } catch (\Throwable $e) {
            error_log("LandingPageController::optinSubmit CRM error: " . $e->getMessage());
        }

        Response::success(['redirect_url' => $page->optin_redirect_url ?: null], 'Erfolgreich eingetragen!');
    }

    // ─── Admin ──────────────────────────────────────────────

    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $pages = $this->db->query("SELECT * FROM landing_pages WHERE webapp_id = ? ORDER BY created_at DESC", [$webapp->id]);
        Response::success(['pages' => array_map(fn($p) => $this->formatPage($p), $pages), 'count' => count($pages)]);
    }

    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $title = trim($input['title'] ?? '');
        if (empty($title)) { Response::error('Titel ist erforderlich.', 422); }

        $slug = $this->generateSlug($input['slug'] ?? $title, $webapp->id);

        $id = $this->db->insert(
            "INSERT INTO landing_pages (
                webapp_id, title, slug, page_type, headline, subheadline, body_html, hero_image_url,
                cta_text, cta_url, cta_color, optin_enabled, optin_headline, optin_button_text, optin_redirect_url,
                template, primary_color, background_color, text_color, font_family, custom_css,
                meta_title, meta_description, og_image_url, tracking_pixel, status, created_by, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', ?, NOW())",
            [
                $webapp->id, $title, $slug,
                $input['page_type'] ?? 'salespage',
                $input['headline'] ?? null, $input['subheadline'] ?? null,
                $input['body_html'] ?? null, $input['hero_image_url'] ?? null,
                $input['cta_text'] ?? 'Jetzt starten', $input['cta_url'] ?? null, $input['cta_color'] ?? '#1E40AF',
                $input['optin_enabled'] ?? 0, $input['optin_headline'] ?? null,
                $input['optin_button_text'] ?? 'Kostenlos eintragen', $input['optin_redirect_url'] ?? null,
                $input['template'] ?? 'modern',
                $input['primary_color'] ?? '#1E40AF', $input['background_color'] ?? '#FFFFFF',
                $input['text_color'] ?? '#111111', $input['font_family'] ?? 'Inter',
                $input['custom_css'] ?? null,
                $input['meta_title'] ?? null, $input['meta_description'] ?? null,
                $input['og_image_url'] ?? null, $input['tracking_pixel'] ?? null,
                $user->sub,
            ]
        );
        Response::success(['id' => $id, 'slug' => $slug], 'Seite erstellt.', 201);
    }

    public function show(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $page = $this->db->queryOne("SELECT * FROM landing_pages WHERE id = ? AND webapp_id = ?", [(int)($params['id'] ?? 0), $webapp->id]);
        if (!$page) { Response::error('Seite nicht gefunden.', 404); }
        Response::success(['page' => $this->formatPage($page)]);
    }

    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $pageId = (int)($params['id'] ?? 0);

        $page = $this->db->queryOne("SELECT id FROM landing_pages WHERE id = ? AND webapp_id = ?", [$pageId, $webapp->id]);
        if (!$page) { Response::error('Seite nicht gefunden.', 404); }

        $allowed = ['title','slug','page_type','headline','subheadline','body_html','hero_image_url',
            'cta_text','cta_url','cta_color','optin_enabled','optin_headline','optin_button_text','optin_redirect_url',
            'template','primary_color','background_color','text_color','font_family','custom_css',
            'meta_title','meta_description','og_image_url','tracking_pixel','status'];

        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) {
                if ($f === 'slug' && !empty($input[$f])) { $input[$f] = $this->generateSlug($input[$f], $webapp->id, $pageId); }
                $fields[] = "{$f} = ?"; $values[] = $input[$f];
            }
        }
        if (empty($fields)) { Response::error('Keine Änderungen.', 422); }

        $values[] = $pageId;
        $this->db->execute("UPDATE landing_pages SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'Seite aktualisiert.');
    }

    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $pageId = (int)($params['id'] ?? 0);
        $page = $this->db->queryOne("SELECT id FROM landing_pages WHERE id = ? AND webapp_id = ?", [$pageId, $webapp->id]);
        if (!$page) { Response::error('Seite nicht gefunden.', 404); }
        $this->db->execute("DELETE FROM landing_pages WHERE id = ?", [$pageId]);
        Response::success(null, 'Seite gelöscht.');
    }

    // ─── Helpers ────────────────────────────────────────────

    private function formatPage(object $p): array
    {
        return [
            'id' => $p->id, 'webapp_id' => $p->webapp_id, 'title' => $p->title, 'slug' => $p->slug,
            'page_type' => $p->page_type, 'headline' => $p->headline, 'subheadline' => $p->subheadline,
            'body_html' => $p->body_html, 'hero_image_url' => $p->hero_image_url,
            'cta_text' => $p->cta_text, 'cta_url' => $p->cta_url, 'cta_color' => $p->cta_color,
            'optin_enabled' => (bool)($p->optin_enabled ?? false),
            'optin_headline' => $p->optin_headline, 'optin_button_text' => $p->optin_button_text,
            'optin_redirect_url' => $p->optin_redirect_url,
            'template' => $p->template, 'primary_color' => $p->primary_color,
            'background_color' => $p->background_color, 'text_color' => $p->text_color,
            'font_family' => $p->font_family ?? 'Inter', 'custom_css' => $p->custom_css,
            'meta_title' => $p->meta_title, 'meta_description' => $p->meta_description,
            'og_image_url' => $p->og_image_url, 'tracking_pixel' => $p->tracking_pixel,
            'status' => $p->status, 'view_count' => (int)($p->view_count ?? 0),
            'conversion_count' => (int)($p->conversion_count ?? 0),
            'created_at' => $p->created_at, 'updated_at' => $p->updated_at ?? null,
        ];
    }

    private function generateSlug(string $input, int $webappId, ?int $excludeId = null): string
    {
        $slug = strtolower(trim($input));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim($slug, '-');
        if (empty($slug)) { $slug = 'seite-' . time(); }
        $check = $excludeId
            ? $this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ? AND id != ?", [$slug, $webappId, $excludeId])
            : $this->db->queryOne("SELECT id FROM landing_pages WHERE slug = ? AND webapp_id = ?", [$slug, $webappId]);
        if ($check) { $slug .= '-' . substr(md5(microtime()), 0, 4); }
        return $slug;
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
