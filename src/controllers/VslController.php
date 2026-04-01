<?php
/**
 * glulando.de — VSL Controller v2.3
 * v2.3: Bugfix — return nach Response::error() in allen Methoden
 * v2.2: + Auto-Post in Community bei Veroeffentlichung
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class VslController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── Public (kein Auth) ─────────────────────────────────

    public function showPublic(array $params): void
    {
        $webappId = $GLOBALS['webapp_id'] ?? null;
        $vslId = (int) ($params['id'] ?? 0);

        if (!$webappId || !$vslId) {
            Response::error('VSL nicht gefunden.', 404);
            return;
        }

        $v = $this->db->queryOne(
            "SELECT * FROM vsls WHERE id = ? AND webapp_id = ? AND status = 'published'",
            [$vslId, $webappId]
        );

        if (!$v) {
            Response::error('VSL nicht gefunden oder nicht veroeffentlicht.', 404);
            return;
        }

        $this->db->execute("UPDATE vsls SET view_count = COALESCE(view_count, 0) + 1 WHERE id = ?", [$vslId]);

        Response::success($this->formatVslResponse($v));
    }

    // ─── User/Auth ──────────────────────────────────────────

    public function show(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $vslId = (int) ($params['id'] ?? 0);

        $v = $this->db->queryOne(
            "SELECT * FROM vsls WHERE id = ? AND webapp_id = ? AND status = 'published'",
            [$vslId, $webapp->id]
        );

        if (!$v) {
            Response::error('VSL nicht gefunden oder nicht veroeffentlicht.', 404);
            return;
        }

        Response::success($this->formatVslResponse($v));
    }

    // ─── Admin-Endpunkte ────────────────────────────────────

    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $vsls = $this->db->query(
            "SELECT * FROM vsls WHERE webapp_id = ? ORDER BY created_at DESC",
            [$webapp->id]
        );

        $items = array_map(fn($v) => [
            'id'                => $v->id,
            'title'             => $v->title,
            'video_url'         => $v->video_url,
            'headline'          => $v->headline,
            'subheadline'       => $v->subheadline,
            'cta_enabled'       => (bool) ($v->cta_enabled ?? true),
            'cta_timestamp'     => (int) ($v->cta_timestamp ?? 0),
            'cta_text'          => $v->cta_text,
            'cta_url'           => $v->cta_url,
            'cta_provider'      => $v->cta_provider ?? 'custom',
            'countdown_enabled' => (bool) ($v->countdown_enabled ?? false),
            'countdown_minutes' => (int) ($v->countdown_minutes ?? 0),
            'exit_popup_enabled'=> (bool) ($v->exit_popup_enabled ?? false),
            'exit_popup_text'   => $v->exit_popup_text,
            'background_color'  => $v->background_color ?? '#000000',
            'text_color'        => $v->text_color ?? '#FFFFFF',
            'status'            => $v->status,
            'view_count'        => (int) ($v->view_count ?? 0),
            'created_at'        => $v->created_at,
        ], $vsls);

        Response::success(['vsls' => $items, 'count' => count($items)]);
    }

    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $title = trim($input['title'] ?? '');
        if (empty($title)) {
            Response::error('Titel ist erforderlich.', 422);
            return;
        }

        $id = $this->db->insert(
            "INSERT INTO vsls (webapp_id, user_id, title, video_url, headline, subheadline,
             cta_enabled, cta_timestamp, cta_text, cta_url, cta_provider,
             countdown_enabled, countdown_minutes,
             exit_popup_enabled, exit_popup_text,
             background_color, text_color, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft', NOW())",
            [
                $webapp->id, $user->sub, $title,
                $input['video_url'] ?? null, $input['headline'] ?? null, $input['subheadline'] ?? null,
                $input['cta_enabled'] ?? 1, $input['cta_timestamp'] ?? 0,
                $input['cta_text'] ?? null, $input['cta_url'] ?? null,
                $input['cta_provider'] ?? 'custom',
                $input['countdown_enabled'] ?? 0, $input['countdown_minutes'] ?? 0,
                $input['exit_popup_enabled'] ?? 0, $input['exit_popup_text'] ?? null,
                $input['background_color'] ?? '#000000', $input['text_color'] ?? '#FFFFFF',
            ]
        );

        Response::success(['id' => $id, 'title' => $title], 'VSL erstellt (als Entwurf).', 201);
    }

    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $vslId = (int) ($params['id'] ?? 0);

        $v = $this->db->queryOne("SELECT id FROM vsls WHERE id = ? AND webapp_id = ?", [$vslId, $webapp->id]);
        if (!$v) {
            Response::error('VSL nicht gefunden.', 404);
            return;
        }

        $allowed = ['title', 'video_url', 'headline', 'subheadline',
                     'cta_enabled', 'cta_timestamp', 'cta_text', 'cta_url', 'cta_provider',
                     'countdown_enabled', 'countdown_minutes',
                     'exit_popup_enabled', 'exit_popup_text',
                     'background_color', 'text_color', 'status'];

        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "{$f} = ?";
                $values[] = $input[$f];
            }
        }
        if (empty($fields)) {
            Response::error('Keine Aenderungen.', 422);
            return;
        }

        $values[] = $vslId;
        $this->db->execute("UPDATE vsls SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'VSL aktualisiert.');
    }

    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $vslId = (int) ($params['id'] ?? 0);

        $v = $this->db->queryOne("SELECT id FROM vsls WHERE id = ? AND webapp_id = ?", [$vslId, $webapp->id]);
        if (!$v) {
            Response::error('VSL nicht gefunden.', 404);
            return;
        }

        $this->db->execute("DELETE FROM vsls WHERE id = ?", [$vslId]);
        Response::success(null, 'VSL geloescht.');
    }

    public function togglePublish(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $vslId = (int) ($params['id'] ?? 0);

        $v = $this->db->queryOne(
            "SELECT * FROM vsls WHERE id = ? AND webapp_id = ?",
            [$vslId, $webapp->id]
        );
        if (!$v) {
            Response::error('VSL nicht gefunden.', 404);
            return;
        }

        $oldStatus = $v->status;
        $newStatus = ($input['status'] ?? '') === 'published' ? 'published' : 'draft';
        $this->db->execute("UPDATE vsls SET status = ? WHERE id = ?", [$newStatus, $vslId]);

        $posted = false;
        if ($newStatus === 'published' && $oldStatus !== 'published') {
            $posted = $this->autoPostToCommunity($webapp->id, $user->sub, $v);
        }

        Response::success([
            'status' => $newStatus,
            'community_posted' => $posted,
        ], $newStatus === 'published' ? 'VSL veroeffentlicht!' : 'VSL zurueckgezogen.');
    }

    // ─── Auto-Post in Community ─────────────────────────────

    private function autoPostToCommunity(int $webappId, int $userId, object $vsl): bool
    {
        $existing = $this->db->queryOne(
            "SELECT id FROM posts WHERE webapp_id = ? AND linked_type = 'vsl' AND linked_id = ?",
            [$webappId, $vsl->id]
        );
        if ($existing) return false;

        $title = $vsl->headline ?: $vsl->title;
        $sub = $vsl->subheadline ? "\n" . $vsl->subheadline : '';
        $content = "\xF0\x9F\x8E\xAC Neues Video: {$title}{$sub}\n\n"
                 . "\xE2\x96\xB6\xEF\xB8\x8F Jetzt ansehen \xE2\x86\x92 /vsl/{$vsl->id}";

        $this->db->insert(
            "INSERT INTO posts (webapp_id, user_id, content, media_type, linked_type, linked_id, created_at, last_activity_at)
             VALUES (?, ?, ?, 'none', 'vsl', ?, NOW(), NOW())",
            [$webappId, $userId, $content, $vsl->id]
        );

        return true;
    }

    // ─── Response Format ────────────────────────────────────

    private function formatVslResponse(object $v): array
    {
        return [
            'vsl' => [
                'id'               => $v->id,
                'title'            => $v->title,
                'video_url'        => $v->video_url,
                'headline'         => $v->headline,
                'subheadline'      => $v->subheadline,
                'background_color' => $v->background_color ?? '#000000',
                'text_color'       => $v->text_color ?? '#FFFFFF',
            ],
            'cta' => [
                'enabled'   => (bool) $v->cta_enabled,
                'timestamp' => (int) $v->cta_timestamp,
                'text'      => $v->cta_text,
                'url'       => $v->cta_url,
                'provider'  => $v->cta_provider ?? 'custom',
            ],
            'countdown' => [
                'enabled' => (bool) $v->countdown_enabled,
                'minutes' => (int) $v->countdown_minutes,
            ],
            'exit_popup' => [
                'enabled' => (bool) $v->exit_popup_enabled,
                'text'    => $v->exit_popup_text,
            ],
        ];
    }

    // ─── Helpers ────────────────────────────────────────────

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
