<?php
/**
 * glulando.de — Webinar Controller
 * Block 8: Webinar-System (EverWebinar-Style).
 *
 * Endpunkte (User):
 * - GET    /webinars                   → Anstehende + laufende Webinare
 * - GET    /webinars/{id}              → Webinar-Raum (Video + Chat + CTA Config)
 * - POST   /webinars/{id}/register     → Für Webinar anmelden
 *
 * Endpunkte (Admin):
 * - POST   /admin/webinars             → Webinar erstellen
 * - PATCH  /admin/webinars/{id}        → Webinar bearbeiten
 * - DELETE /admin/webinars/{id}        → Webinar löschen
 * - PATCH  /admin/webinars/{id}/status → Status ändern (upcoming/live/ended)
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WebinarController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ─── User-Endpunkte ─────────────────────────────────────

    /**
     * GET /api/v1/webinars
     */
    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $webinars = $this->db->query(
            "SELECT id, title, description, thumbnail_url, scheduled_at,
                    duration_minutes, status, fake_viewer_count
             FROM webinars WHERE webapp_id = ? AND status IN ('upcoming', 'live')
             ORDER BY FIELD(status, 'live', 'upcoming'), scheduled_at ASC",
            [$webapp->id]
        );

        $items = array_map(fn($w) => [
            'id'               => $w->id,
            'title'            => $w->title,
            'description'      => $w->description,
            'thumbnail_url'    => $w->thumbnail_url,
            'scheduled_at'     => $w->scheduled_at,
            'duration_minutes' => (int) $w->duration_minutes,
            'status'           => $w->status,
            'is_live'          => $w->status === 'live',
            'viewer_count'     => (int) $w->fake_viewer_count + rand(3, 12), // Dynamisch
        ], $webinars);

        Response::success([
            'webinars' => $items,
            'count'    => count($items),
        ]);
    }

    /**
     * GET /api/v1/webinars/{id}
     * Webinar-Raum: Video, Chat-Config, CTA, Offer.
     */
    public function show(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne(
            "SELECT * FROM webinars WHERE id = ? AND webapp_id = ?",
            [$webinarId, $webapp->id]
        );

        if (!$w) {
            Response::error('Webinar nicht gefunden.', 404);
        }

        Response::success([
            'webinar' => [
                'id'               => $w->id,
                'title'            => $w->title,
                'description'      => $w->description,
                'thumbnail_url'    => $w->thumbnail_url,
                'video_url'        => $w->video_url,
                'scheduled_at'     => $w->scheduled_at,
                'duration_minutes' => (int) $w->duration_minutes,
                'status'           => $w->status,
                'chat_enabled'     => (bool) $w->chat_enabled,
                'viewer_count'     => (int) $w->fake_viewer_count + rand(5, 20),
            ],
            'cta' => [
                'timestamp'    => (int) $w->cta_timestamp,
                'text'         => $w->cta_text,
                'url'          => $w->cta_url,
            ],
            'offer' => [
                'timestamp'    => (int) $w->offer_timestamp,
                'title'        => $w->offer_title,
                'price'        => $w->offer_price ? (float) $w->offer_price : null,
                'url'          => $w->offer_url,
            ],
        ]);
    }

    /**
     * POST /api/v1/webinars/{id}/register
     * Für Webinar anmelden (erstellt Notification bei Start).
     */
    public function register(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne(
            "SELECT id, title, scheduled_at FROM webinars WHERE id = ? AND webapp_id = ?",
            [$webinarId, $webapp->id]
        );

        if (!$w) {
            Response::error('Webinar nicht gefunden.', 404);
        }

        // Notification erstellen
        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
             VALUES (?, ?, 'webinar', ?, ?, ?, 0, NOW())",
            [
                $user->sub, $webapp->id,
                "Angemeldet: {$w->title}",
                "Du bist für das Webinar am " . date('d.m.Y H:i', strtotime($w->scheduled_at)) . " angemeldet.",
                "/webinars/{$w->id}",
            ]
        );

        Response::success([
            'registered' => true,
            'webinar_id' => $w->id,
            'title'      => $w->title,
        ], 'Du bist angemeldet!');
    }

    // ─── Admin-Endpunkte ────────────────────────────────────

    /**
     * POST /api/v1/admin/webinars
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

        $id = $this->db->insert(
            "INSERT INTO webinars (webapp_id, title, description, thumbnail_url, video_url,
             scheduled_at, duration_minutes, status, chat_enabled, fake_viewer_count,
             cta_timestamp, cta_text, cta_url, offer_timestamp, offer_title, offer_price, offer_url, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'upcoming', ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $webapp->id,
                $title,
                $input['description'] ?? '',
                $input['thumbnail_url'] ?? null,
                $input['video_url'] ?? null,
                $input['scheduled_at'] ?? null,
                $input['duration_minutes'] ?? 60,
                $input['chat_enabled'] ?? 1,
                $input['fake_viewer_count'] ?? 0,
                $input['cta_timestamp'] ?? 0,
                $input['cta_text'] ?? null,
                $input['cta_url'] ?? null,
                $input['offer_timestamp'] ?? 0,
                $input['offer_title'] ?? null,
                $input['offer_price'] ?? null,
                $input['offer_url'] ?? null,
            ]
        );

        Response::success(['id' => $id, 'title' => $title], 'Webinar erstellt.', 201);
    }

    /**
     * PATCH /api/v1/admin/webinars/{id}
     */
    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne(
            "SELECT id FROM webinars WHERE id = ? AND webapp_id = ?",
            [$webinarId, $webapp->id]
        );
        if (!$w) {
            Response::error('Webinar nicht gefunden.', 404);
        }

        $allowed = ['title', 'description', 'thumbnail_url', 'video_url', 'scheduled_at',
                     'duration_minutes', 'chat_enabled', 'fake_viewer_count',
                     'cta_timestamp', 'cta_text', 'cta_url',
                     'offer_timestamp', 'offer_title', 'offer_price', 'offer_url'];

        $fields = [];
        $values = [];
        foreach ($allowed as $f) {
            if (isset($input[$f])) {
                $fields[] = "{$f} = ?";
                $values[] = $input[$f];
            }
        }

        if (empty($fields)) {
            Response::error('Keine Änderungen.', 422);
        }

        $values[] = $webinarId;
        $this->db->execute(
            "UPDATE webinars SET " . implode(', ', $fields) . " WHERE id = ?",
            $values
        );

        Response::success(null, 'Webinar aktualisiert.');
    }

    /**
     * DELETE /api/v1/admin/webinars/{id}
     */
    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne(
            "SELECT id FROM webinars WHERE id = ? AND webapp_id = ?",
            [$webinarId, $webapp->id]
        );
        if (!$w) {
            Response::error('Webinar nicht gefunden.', 404);
        }

        $this->db->execute("DELETE FROM webinars WHERE id = ?", [$webinarId]);
        Response::success(null, 'Webinar gelöscht.');
    }

    /**
     * PATCH /api/v1/admin/webinars/{id}/status
     * Body: { "status": "live" }
     */
    public function setStatus(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne(
            "SELECT id FROM webinars WHERE id = ? AND webapp_id = ?",
            [$webinarId, $webapp->id]
        );
        if (!$w) {
            Response::error('Webinar nicht gefunden.', 404);
        }

        $status = $input['status'] ?? '';
        if (!in_array($status, ['upcoming', 'live', 'ended'])) {
            Response::error('Status muss upcoming, live oder ended sein.', 422);
        }

        $this->db->execute(
            "UPDATE webinars SET status = ? WHERE id = ?",
            [$status, $webinarId]
        );

        Response::success(['status' => $status], "Webinar-Status: {$status}.");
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
