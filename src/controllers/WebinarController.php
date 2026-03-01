<?php
/**
 * glulando.de — Webinar Controller v3
 * UPDATE 01.03.2026 #10: index() erkennt Admin-Kontext automatisch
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

    // ─── User/Admin Endpunkte ───────────────────────────────

    /**
     * GET /api/v1/webinars  oder  /api/v1/admin/webinars
     * Erkennt automatisch ob Admin → alle Felder, oder Member → limitierte Felder
     */
    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $isAdmin = in_array($user->role ?? '', ['admin', 'superadmin', 'customer_admin']);

        if ($isAdmin) {
            $this->adminIndex($params);
            return;
        }

        $webinars = $this->db->query(
            "SELECT id, title, description, thumbnail_url, scheduled_at,
                    duration_minutes, status, type, fake_viewer_count, registration_required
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
            'type'             => $w->type ?? 'evergreen',
            'is_live'          => $w->status === 'live',
            'viewer_count'     => (int) ($w->fake_viewer_count ?? 0) + rand(3, 12),
            'registration_required' => (bool) ($w->registration_required ?? false),
        ], $webinars);

        Response::success(['webinars' => $items, 'count' => count($items)]);
    }

    /**
     * Admin-spezifisch: Gibt ALLE Felder + Registrierungen zurück
     */
    public function adminIndex(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);

        $webinars = $this->db->query(
            "SELECT w.*, (SELECT COUNT(*) FROM webinar_registrations wr WHERE wr.webinar_id = w.id) AS registrations_count
             FROM webinars w WHERE w.webapp_id = ? ORDER BY w.created_at DESC",
            [$webapp->id]
        );

        $items = array_map(fn($w) => $this->formatWebinar($w), $webinars);
        Response::success(['webinars' => $items, 'count' => count($items)]);
    }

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
                'type'             => $w->type ?? 'evergreen',
                'chat_enabled'     => (bool) $w->chat_enabled,
                'viewer_count'     => (int) ($w->fake_viewer_count ?? 0) + rand(5, 20),
                'replay_available' => (bool) ($w->replay_available ?? true),
            ],
            'cta' => [
                'timestamp'    => (int) $w->cta_timestamp,
                'text'         => $w->cta_text,
                'button_text'  => $w->cta_button_text ?? 'Jetzt kaufen',
                'url'          => $w->cta_url,
            ],
            'offer' => [
                'timestamp'    => (int) $w->offer_timestamp,
                'title'        => $w->offer_title,
                'price'        => $w->offer_price ? (float) $w->offer_price : null,
                'url'          => $w->offer_url,
            ],
            'exit_popup' => [
                'enabled' => (bool) ($w->exit_popup_enabled ?? false),
                'text'    => $w->exit_popup_text ?? '',
            ],
        ]);
    }

    public function register(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne(
            "SELECT id, title, scheduled_at FROM webinars WHERE id = ? AND webapp_id = ?",
            [$webinarId, $webapp->id]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        $this->db->insert(
            "INSERT IGNORE INTO webinar_registrations (webinar_id, user_id, registered_at) VALUES (?, ?, NOW())",
            [$webinarId, $user->sub]
        );

        $this->db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at)
             VALUES (?, ?, 'webinar', ?, ?, ?, 0, NOW())",
            [$user->sub, $webapp->id, "Angemeldet: {$w->title}",
             "Du bist für das Webinar angemeldet.", "/webinars/{$w->id}"]
        );

        Response::success(['registered' => true, 'webinar_id' => $w->id], 'Du bist angemeldet!');
    }

    // ─── Admin-Endpunkte ────────────────────────────────────

    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $title = trim($input['title'] ?? '');
        if (empty($title)) { Response::error('Titel ist erforderlich.', 422); }

        $id = $this->db->insert(
            "INSERT INTO webinars (webapp_id, title, description, thumbnail_url, video_url,
             scheduled_at, duration_minutes, status, type,
             chat_enabled, fake_viewer_count,
             cta_timestamp, cta_text, cta_button_text, cta_url,
             offer_timestamp, offer_title, offer_price, offer_url,
             exit_popup_enabled, exit_popup_text, replay_available, registration_required,
             created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $webapp->id, $title,
                $input['description'] ?? '', $input['thumbnail_url'] ?? null, $input['video_url'] ?? null,
                $input['scheduled_at'] ?? null, $input['duration_minutes'] ?? 60,
                $input['status'] ?? 'upcoming', $input['type'] ?? 'evergreen',
                $input['chat_enabled'] ?? 1, $input['fake_viewer_count'] ?? 0,
                $input['cta_timestamp'] ?? 0, $input['cta_text'] ?? null, $input['cta_button_text'] ?? 'Jetzt kaufen', $input['cta_url'] ?? null,
                $input['offer_timestamp'] ?? 0, $input['offer_title'] ?? null, $input['offer_price'] ?? null, $input['offer_url'] ?? null,
                $input['exit_popup_enabled'] ?? 0, $input['exit_popup_text'] ?? null,
                $input['replay_available'] ?? 1, $input['registration_required'] ?? 0,
            ]
        );

        Response::success(['id' => $id, 'title' => $title], 'Webinar erstellt.', 201);
    }

    public function update(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne("SELECT id FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        $allowed = ['title', 'description', 'thumbnail_url', 'video_url', 'scheduled_at',
                     'duration_minutes', 'status', 'type',
                     'chat_enabled', 'fake_viewer_count',
                     'cta_timestamp', 'cta_text', 'cta_button_text', 'cta_url',
                     'offer_timestamp', 'offer_title', 'offer_price', 'offer_url',
                     'exit_popup_enabled', 'exit_popup_text', 'replay_available', 'registration_required'];

        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "{$f} = ?";
                $values[] = $input[$f];
            }
        }
        if (empty($fields)) { Response::error('Keine Änderungen.', 422); }

        $values[] = $webinarId;
        $this->db->execute("UPDATE webinars SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'Webinar aktualisiert.');
    }

    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne("SELECT id FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        $this->db->execute("DELETE FROM webinar_registrations WHERE webinar_id = ?", [$webinarId]);
        $this->db->execute("DELETE FROM webinars WHERE id = ?", [$webinarId]);
        Response::success(null, 'Webinar gelöscht.');
    }

    public function setStatus(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne("SELECT id FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        $status = $input['status'] ?? '';
        if (!in_array($status, ['upcoming', 'live', 'ended'])) {
            Response::error('Status muss upcoming, live oder ended sein.', 422);
        }

        $this->db->execute("UPDATE webinars SET status = ? WHERE id = ?", [$status, $webinarId]);
        Response::success(['status' => $status], "Webinar-Status: {$status}.");
    }

    // ─── Format ─────────────────────────────────────────────

    private function formatWebinar(object $w): array
    {
        return [
            'id'                   => $w->id,
            'title'                => $w->title,
            'description'          => $w->description,
            'thumbnail_url'        => $w->thumbnail_url,
            'video_url'            => $w->video_url,
            'scheduled_at'         => $w->scheduled_at,
            'duration_minutes'     => (int) ($w->duration_minutes ?? 60),
            'status'               => $w->status,
            'type'                 => $w->type ?? 'evergreen',
            'chat_enabled'         => (bool) ($w->chat_enabled ?? true),
            'fake_viewer_count'    => (int) ($w->fake_viewer_count ?? 0),
            'cta_timestamp'        => (int) ($w->cta_timestamp ?? 0),
            'cta_text'             => $w->cta_text,
            'cta_button_text'      => $w->cta_button_text ?? 'Jetzt kaufen',
            'cta_url'              => $w->cta_url,
            'offer_timestamp'      => (int) ($w->offer_timestamp ?? 0),
            'offer_title'          => $w->offer_title,
            'offer_price'          => $w->offer_price ? (float) $w->offer_price : null,
            'offer_url'            => $w->offer_url,
            'exit_popup_enabled'   => (bool) ($w->exit_popup_enabled ?? false),
            'exit_popup_text'      => $w->exit_popup_text ?? '',
            'replay_available'     => (bool) ($w->replay_available ?? true),
            'registration_required'=> (bool) ($w->registration_required ?? false),
            'registrations_count'  => (int) ($w->registrations_count ?? 0),
            'created_at'           => $w->created_at,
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
