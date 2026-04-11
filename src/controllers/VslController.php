<?php
/**
 * glulando.de — VSL Controller v3.2
 * v3.2: FIX script + duration_minutes im INSERT (fuer PPTX-Wizard)
 * v3.1: FIX N+1 query in index, FIX Umlaut slugs
 * v3.0: + Button-Design, Footer, Share-Slug, PPTX-Job-Link
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class VslController
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function showPublic(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $vslId = (int)($params['id'] ?? 0);
        if (!$webappId || !$vslId) { Response::error('VSL nicht gefunden.', 404); return; }
        $v = $this->db->queryOne("SELECT * FROM vsls WHERE id = ? AND webapp_id = ? AND status = 'published'", [$vslId, $webappId]);
        if (!$v) { Response::error('VSL nicht gefunden oder nicht veroeffentlicht.', 404); return; }
        $this->db->execute("UPDATE vsls SET view_count = COALESCE(view_count, 0) + 1 WHERE id = ?", [$vslId]);
        Response::success($this->formatVslResponse($v));
    }

    public function showBySlug(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $slug = trim($params['slug'] ?? '');
        if (!$webappId || !$slug) { Response::error('VSL nicht gefunden.', 404); return; }
        $v = $this->db->queryOne("SELECT * FROM vsls WHERE slug = ? AND webapp_id = ? AND status = 'published'", [$slug, $webappId]);
        if (!$v) { Response::error('VSL nicht gefunden.', 404); return; }
        $this->db->execute("UPDATE vsls SET view_count = COALESCE(view_count, 0) + 1 WHERE id = ?", [$v->id]);
        Response::success($this->formatVslResponse($v));
    }

    public function show(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $vslId = (int)($params['id'] ?? 0);
        $v = $this->db->queryOne("SELECT * FROM vsls WHERE id = ? AND webapp_id = ? AND status = 'published'", [$vslId, $webapp->id]);
        if (!$v) { Response::error('VSL nicht gefunden oder nicht veroeffentlicht.', 404); return; }
        Response::success($this->formatVslResponse($v));
    }

    public function index(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $vsls = $this->db->query("SELECT * FROM vsls WHERE webapp_id = ? ORDER BY created_at DESC", [$webapp->id]);
        $subdomain = $webapp->subdomain ?? '';
        $items = array_map(fn($v) => $this->formatListItem($v, $subdomain), $vsls ?: []);
        Response::success(['vsls' => $items, 'count' => count($items)]);
    }

    /** v3.2: + script, duration_minutes im INSERT */
    public function create(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $title = trim($input['title'] ?? '');
        if (empty($title)) { Response::error('Titel ist erforderlich.', 422); return; }

        $slug = $this->generateSlug($webapp->id, $title);
        $id = $this->db->insert(
            "INSERT INTO vsls (webapp_id, user_id, title, video_url, headline, subheadline, script, duration_minutes,
             cta_enabled, cta_timestamp, cta_text, cta_url, cta_provider,
             cta_bg_color, cta_text_color, cta_border_radius, cta_font_size,
             countdown_enabled, countdown_minutes,
             exit_popup_enabled, exit_popup_text,
             footer_enabled, footer_text, footer_links, footer_bg_color, footer_text_color,
             background_color, text_color, slug, pptx_job_id, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', NOW())",
            [
                $webapp->id, $user->sub, $title,
                $input['video_url'] ?? null, $input['headline'] ?? null, $input['subheadline'] ?? null,
                $input['script'] ?? null, (int)($input['duration_minutes'] ?? 10),
                $input['cta_enabled'] ?? 1, $input['cta_timestamp'] ?? 0,
                $input['cta_text'] ?? null, $input['cta_url'] ?? null, $input['cta_provider'] ?? 'custom',
                $input['cta_bg_color'] ?? '#FF6600', $input['cta_text_color'] ?? '#FFFFFF',
                $input['cta_border_radius'] ?? 8, $input['cta_font_size'] ?? 16,
                $input['countdown_enabled'] ?? 0, $input['countdown_minutes'] ?? 0,
                $input['exit_popup_enabled'] ?? 0, $input['exit_popup_text'] ?? null,
                $input['footer_enabled'] ?? 0, $input['footer_text'] ?? null,
                !empty($input['footer_links']) ? json_encode($input['footer_links']) : null,
                $input['footer_bg_color'] ?? '#111111', $input['footer_text_color'] ?? '#999999',
                $input['background_color'] ?? '#000000', $input['text_color'] ?? '#FFFFFF',
                $slug, $input['pptx_job_id'] ?? null,
            ]
        );
        Response::success(['id' => $id, 'title' => $title, 'slug' => $slug], 'VSL erstellt.', 201);
    }

    public function update(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $vslId = (int)($params['id'] ?? 0);
        $v = $this->db->queryOne("SELECT id FROM vsls WHERE id = ? AND webapp_id = ?", [$vslId, $webapp->id]);
        if (!$v) { Response::error('VSL nicht gefunden.', 404); return; }

        $allowed = ['title', 'video_url', 'headline', 'subheadline', 'script', 'duration_minutes',
            'cta_enabled', 'cta_timestamp', 'cta_text', 'cta_url', 'cta_provider',
            'cta_bg_color', 'cta_text_color', 'cta_border_radius', 'cta_font_size',
            'countdown_enabled', 'countdown_minutes',
            'exit_popup_enabled', 'exit_popup_text',
            'footer_enabled', 'footer_text', 'footer_bg_color', 'footer_text_color',
            'background_color', 'text_color', 'status', 'slug'];

        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) { $fields[] = "{$f} = ?"; $values[] = $input[$f]; }
        }
        if (array_key_exists('footer_links', $input)) {
            $fields[] = "footer_links = ?";
            $values[] = is_array($input['footer_links']) ? json_encode($input['footer_links']) : $input['footer_links'];
        }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); return; }
        $values[] = $vslId;
        $this->db->execute("UPDATE vsls SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'VSL aktualisiert.');
    }

    public function delete(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $vslId = (int)($params['id'] ?? 0);
        $v = $this->db->queryOne("SELECT id FROM vsls WHERE id = ? AND webapp_id = ?", [$vslId, $webapp->id]);
        if (!$v) { Response::error('VSL nicht gefunden.', 404); return; }
        $this->db->execute("DELETE FROM vsls WHERE id = ?", [$vslId]);
        Response::success(null, 'VSL geloescht.');
    }

    public function togglePublish(array $params): void
    {
        $user = $this->getAuthUser(); $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $vslId = (int)($params['id'] ?? 0);
        $v = $this->db->queryOne("SELECT * FROM vsls WHERE id = ? AND webapp_id = ?", [$vslId, $webapp->id]);
        if (!$v) { Response::error('VSL nicht gefunden.', 404); return; }
        $oldStatus = $v->status;
        $newStatus = ($input['status'] ?? '') === 'published' ? 'published' : 'draft';
        if ($newStatus === 'published' && empty($v->slug)) {
            $slug = $this->generateSlug($webapp->id, $v->title ?: 'vsl');
            $this->db->execute("UPDATE vsls SET status = ?, slug = ? WHERE id = ?", [$newStatus, $slug, $vslId]);
        } else {
            $this->db->execute("UPDATE vsls SET status = ? WHERE id = ?", [$newStatus, $vslId]);
        }
        $posted = false;
        if ($newStatus === 'published' && $oldStatus !== 'published') {
            $posted = $this->autoPostToCommunity($webapp->id, $user->sub, $v);
        }
        Response::success(['status' => $newStatus, 'community_posted' => $posted],
            $newStatus === 'published' ? 'VSL veroeffentlicht!' : 'VSL zurueckgezogen.');
    }

    private function generateSlug(int $webappId, string $title): string
    {
        $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue','ß'=>'ss'];
        $title = strtr($title, $map);
        $base = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $title), '-'));
        if (empty($base)) $base = 'vsl';
        $slug = substr($base, 0, 80);
        $existing = $this->db->queryOne("SELECT id FROM vsls WHERE webapp_id = ? AND slug = ?", [$webappId, $slug]);
        if ($existing) $slug .= '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        return $slug;
    }

    private function autoPostToCommunity(int $webappId, int $userId, object $vsl): bool
    {
        $existing = $this->db->queryOne("SELECT id FROM posts WHERE webapp_id = ? AND linked_type = 'vsl' AND linked_id = ?", [$webappId, $vsl->id]);
        if ($existing) return false;
        $title = $vsl->headline ?: $vsl->title;
        $sub = $vsl->subheadline ? "\n" . $vsl->subheadline : '';
        $content = "\xF0\x9F\x8E\xAC Neues Video: {$title}{$sub}\n\n\xE2\x96\xB6\xEF\xB8\x8F Jetzt ansehen \xE2\x86\x92 /vsl/{$vsl->id}";
        $this->db->insert("INSERT INTO posts (webapp_id, user_id, content, media_type, linked_type, linked_id, created_at, last_activity_at) VALUES (?, ?, ?, 'none', 'vsl', ?, NOW(), NOW())", [$webappId, $userId, $content, $vsl->id]);
        return true;
    }

    private function formatListItem(object $v, string $subdomain): array
    {
        $shareUrl = $v->slug ? "https://{$subdomain}.glulando.de/vsl/{$v->slug}" : '';
        return [
            'id' => $v->id, 'title' => $v->title, 'video_url' => $v->video_url,
            'headline' => $v->headline, 'subheadline' => $v->subheadline,
            'cta_enabled' => (bool)($v->cta_enabled ?? true),
            'cta_timestamp' => (int)($v->cta_timestamp ?? 0),
            'cta_text' => $v->cta_text, 'cta_url' => $v->cta_url,
            'cta_provider' => $v->cta_provider ?? 'custom',
            'cta_bg_color' => $v->cta_bg_color ?? '#FF6600',
            'cta_text_color' => $v->cta_text_color ?? '#FFFFFF',
            'cta_border_radius' => (int)($v->cta_border_radius ?? 8),
            'cta_font_size' => (int)($v->cta_font_size ?? 16),
            'countdown_enabled' => (bool)($v->countdown_enabled ?? false),
            'countdown_minutes' => (int)($v->countdown_minutes ?? 0),
            'exit_popup_enabled' => (bool)($v->exit_popup_enabled ?? false),
            'exit_popup_text' => $v->exit_popup_text,
            'footer_enabled' => (bool)($v->footer_enabled ?? false),
            'footer_text' => $v->footer_text,
            'footer_links' => json_decode($v->footer_links ?? '[]', true) ?: [],
            'footer_bg_color' => $v->footer_bg_color ?? '#111111',
            'footer_text_color' => $v->footer_text_color ?? '#999999',
            'background_color' => $v->background_color ?? '#000000',
            'text_color' => $v->text_color ?? '#FFFFFF',
            'slug' => $v->slug, 'share_url' => $shareUrl,
            'status' => $v->status, 'view_count' => (int)($v->view_count ?? 0),
            'created_at' => $v->created_at,
        ];
    }

    private function formatVslResponse(object $v): array
    {
        return [
            'vsl' => [
                'id' => $v->id, 'title' => $v->title,
                'video_url' => $v->video_url, 'headline' => $v->headline,
                'subheadline' => $v->subheadline,
                'background_color' => $v->background_color ?? '#000000',
                'text_color' => $v->text_color ?? '#FFFFFF',
            ],
            'cta' => [
                'enabled' => (bool)$v->cta_enabled,
                'timestamp' => (int)$v->cta_timestamp,
                'text' => $v->cta_text, 'url' => $v->cta_url,
                'provider' => $v->cta_provider ?? 'custom',
                'bg_color' => $v->cta_bg_color ?? '#FF6600',
                'text_color' => $v->cta_text_color ?? '#FFFFFF',
                'border_radius' => (int)($v->cta_border_radius ?? 8),
                'font_size' => (int)($v->cta_font_size ?? 16),
            ],
            'countdown' => ['enabled' => (bool)$v->countdown_enabled, 'minutes' => (int)$v->countdown_minutes],
            'exit_popup' => ['enabled' => (bool)$v->exit_popup_enabled, 'text' => $v->exit_popup_text],
            'footer' => [
                'enabled' => (bool)($v->footer_enabled ?? false),
                'text' => $v->footer_text,
                'links' => json_decode($v->footer_links ?? '[]', true) ?: [],
                'bg_color' => $v->footer_bg_color ?? '#111111',
                'text_color' => $v->footer_text_color ?? '#999999',
            ],
            'slug' => $v->slug,
        ];
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if ($wid) { $w = $this->db->queryOne("SELECT id, tenant_id, subdomain FROM webapps WHERE id = ? AND status = 'active'", [$wid]); if ($w) return $w; }
        $w = $this->db->queryOne("SELECT w.id, w.tenant_id, w.subdomain FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]);
        if (!$w) { Response::error('Keine aktive WebApp gefunden.', 404); exit; }
        return $w;
    }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
