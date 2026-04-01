<?php
/**
 * glulando.de — Webinar Controller v3.6
 * v3.6 — 2026-04-01: Auto Community Post bei create() + Push-Reminder bei register()
 * v3.5 — 2026-03-14: CRM Lead auto-create bei register() — SmartCRM Integration
 * v3.4 — 2026-03-13: WebinarEmailService Trigger in register() + setStatus()
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WebinarEmailService;
use Glulando\Services\AutoresponderService;
use Glulando\Services\WebinarAutoPostService;

class WebinarController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function index(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $isAdmin = in_array($user->role ?? '', ['admin', 'superadmin', 'customer_admin']);
        if ($isAdmin) { $this->adminIndex($params); return; }

        $webinars = $this->db->query(
            "SELECT id, title, description, thumbnail_url, scheduled_at,
                    duration_minutes, status, type, fake_viewer_count, registration_required
             FROM webinars WHERE webapp_id = ? AND status IN ('upcoming', 'live')
             ORDER BY FIELD(status, 'live', 'upcoming'), scheduled_at ASC",
            [$webapp->id]
        );

        $items = array_map(fn($w) => [
            'id' => $w->id, 'title' => $w->title, 'description' => $w->description,
            'thumbnail_url' => $w->thumbnail_url, 'scheduled_at' => $w->scheduled_at,
            'duration_minutes' => (int) $w->duration_minutes, 'status' => $w->status,
            'type' => $w->type ?? 'evergreen', 'is_live' => $w->status === 'live',
            'viewer_count' => (int) ($w->fake_viewer_count ?? 0) + rand(3, 12),
            'registration_required' => (bool) ($w->registration_required ?? false),
        ], $webinars);
        Response::success(['webinars' => $items, 'count' => count($items)]);
    }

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
        $w = $this->db->queryOne("SELECT * FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        Response::success([
            'webinar' => [
                'id' => $w->id, 'title' => $w->title, 'description' => $w->description,
                'thumbnail_url' => $w->thumbnail_url, 'video_url' => $w->video_url,
                'scheduled_at' => $w->scheduled_at, 'duration_minutes' => (int) $w->duration_minutes,
                'status' => $w->status, 'type' => $w->type ?? 'evergreen',
                'chat_enabled' => (bool) $w->chat_enabled,
                'viewer_count' => (int) ($w->fake_viewer_count ?? 0) + rand(5, 20),
                'replay_available' => (bool) ($w->replay_available ?? true),
                'evergreen_schedule' => $w->evergreen_schedule ? json_decode($w->evergreen_schedule) : null,
            ],
            'cta' => [
                'timestamp' => (int) $w->cta_timestamp, 'text' => $w->cta_text,
                'button_text' => $w->cta_button_text ?? 'Jetzt kaufen', 'url' => $w->cta_url,
            ],
            'offer' => [
                'timestamp' => (int) $w->offer_timestamp, 'title' => $w->offer_title,
                'price' => $w->offer_price ? (float) $w->offer_price : null, 'url' => $w->offer_url,
            ],
            'exit_popup' => [
                'enabled' => (bool) ($w->exit_popup_enabled ?? false),
                'text' => $w->exit_popup_text ?? '',
            ],
        ]);
    }

    public function register(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $webinarId = (int) ($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id, title, slug FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        $input = $this->getJsonInput();

        $this->db->insert("INSERT IGNORE INTO webinar_registrations (webinar_id, user_id, webapp_id, registered_at, confirmed) VALUES (?, ?, ?, NOW(), 1)", [$webinarId, $user->sub, $webapp->id]);
        $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'webinar', ?, ?, ?, 0, NOW())",
            [$user->sub, $webapp->id, "Angemeldet: {$w->title}", "Du bist fuer das Webinar angemeldet.", "/webinars/{$w->id}"]);

        // ═══ Push-Reminder schedulen (24h, 1h, 5min vorher) ═══
        try {
            $autoPost = new WebinarAutoPostService();
            $autoPost->schedulePushReminders(
                (int) $webapp->id,
                (int) $user->sub,
                $webinarId,
                $input['selected_date'] ?? null,
                $input['selected_time'] ?? null
            );
        } catch (\Throwable $e) {
            error_log("WebinarController::register push-reminder error: " . $e->getMessage());
        }

        // Autoresponder-Tag fuer eingeloggte Member
        $memberEmail = null;
        try {
            $memberEmail = $this->db->queryOne("SELECT email, name, first_name, last_name, phone FROM users WHERE id = ?", [$user->sub]);
            if ($memberEmail && $memberEmail->email) {
                $slug = $w->slug ?? 'webinar';
                $ar = new AutoresponderService();
                $ar->subscribe((int)$webapp->id, $memberEmail->email, $memberEmail->name ?? '', [
                    'webinar_registered', 'webinar_' . $slug, 'webinar_confirmed',
                ]);
            }
        } catch (\Throwable $e) {
            error_log("WebinarController::register AR error: " . $e->getMessage());
        }

        // ═══ SmartCRM Integration — Lead automatisch anlegen ═══
        try {
            if ($memberEmail && $memberEmail->email) {
                $existing = $this->db->queryOne(
                    "SELECT id FROM crm_leads WHERE webapp_id = ? AND email = ?",
                    [$webapp->id, $memberEmail->email]
                );
                if (!$existing) {
                    $nameParts = explode(' ', $memberEmail->name ?? '', 2);
                    $firstName = $memberEmail->first_name ?? ($nameParts[0] ?? '');
                    $lastName = $memberEmail->last_name ?? ($nameParts[1] ?? '');
                    $leadId = $this->db->insert(
                        "INSERT INTO crm_leads (webapp_id, user_id, first_name, last_name, email, phone, source, stage, score, value_eur, tags, notes, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, 'webinar', 'new', 30, 0, ?, ?, NOW(), NOW())",
                        [
                            $webapp->id, $user->sub,
                            $firstName, $lastName,
                            $memberEmail->email,
                            $memberEmail->phone ?? '',
                            json_encode(['webinar', $w->slug ?? 'webinar']),
                            "Webinar-Registrierung: {$w->title}"
                        ]
                    );
                    $this->db->insert(
                        "INSERT INTO crm_activities (lead_id, webapp_id, user_id, activity_type, subject, content, completed, created_at)
                         VALUES (?, ?, ?, 'note', ?, ?, 1, NOW())",
                        [$leadId, $webapp->id, $user->sub, 'Webinar-Anmeldung', "Automatisch erstellt: Anmeldung zu \"{$w->title}\""]
                    );
                } else {
                    $this->db->insert(
                        "INSERT INTO crm_activities (lead_id, webapp_id, user_id, activity_type, subject, content, completed, created_at)
                         VALUES (?, ?, ?, 'note', ?, ?, 1, NOW())",
                        [$existing->id, $webapp->id, $user->sub, 'Weitere Webinar-Anmeldung', "Anmeldung zu \"{$w->title}\""]
                    );
                    $oldTags = $this->db->queryOne("SELECT tags FROM crm_leads WHERE id = ?", [$existing->id]);
                    $tags = json_decode($oldTags->tags ?? '[]', true) ?: [];
                    if (!in_array('webinar', $tags)) $tags[] = 'webinar';
                    $slug = $w->slug ?? 'webinar';
                    if (!in_array($slug, $tags)) $tags[] = $slug;
                    $this->db->execute("UPDATE crm_leads SET tags = ?, updated_at = NOW() WHERE id = ?", [json_encode($tags), $existing->id]);
                }
            }
        } catch (\Throwable $e) {
            error_log("WebinarController::register CRM error: " . $e->getMessage());
        }

        Response::success(['registered' => true, 'webinar_id' => $w->id], 'Du bist angemeldet!');
    }

    public function create(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $title = trim($input['title'] ?? '');
        if (empty($title)) { Response::error('Titel ist erforderlich.', 422); }

        $scheduleJson = null;
        if (!empty($input['evergreen_schedule'])) {
            $scheduleJson = is_string($input['evergreen_schedule']) ? $input['evergreen_schedule'] : json_encode($input['evergreen_schedule']);
        }

        $id = $this->db->insert(
            "INSERT INTO webinars (webapp_id, title, description, thumbnail_url, video_url,
             scheduled_at, duration_minutes, status, type,
             chat_enabled, fake_viewer_count, fake_viewer_growth,
             cta_timestamp, cta_text, cta_button_text, cta_url,
             offer_timestamp, offer_title, offer_price, offer_url,
             exit_popup_enabled, exit_popup_text, replay_available, registration_required,
             scarcity_text, scarcity_at_second, seats_total, seats_display, countdown_expires_at,
             evergreen_schedule, slug, landing_template, landing_config, autoresponder_config, thank_you_config,
             created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $webapp->id, $title,
                $input['description'] ?? '', $input['thumbnail_url'] ?? null, $input['video_url'] ?? null,
                $input['scheduled_at'] ?? null, $input['duration_minutes'] ?? 60,
                $input['status'] ?? 'upcoming', 'evergreen',
                $input['chat_enabled'] ?? 1, $input['fake_viewer_count'] ?? 0,
                $input['fake_viewer_growth'] ?? 0.1,
                $input['cta_timestamp'] ?? 0, $input['cta_text'] ?? null, $input['cta_button_text'] ?? 'Jetzt kaufen', $input['cta_url'] ?? null,
                $input['offer_timestamp'] ?? 0, $input['offer_title'] ?? null, $input['offer_price'] ?? null, $input['offer_url'] ?? null,
                $input['exit_popup_enabled'] ?? 0, $input['exit_popup_text'] ?? null,
                $input['replay_available'] ?? 1, $input['registration_required'] ?? 0,
                $input['scarcity_text'] ?? null, $input['scarcity_at_second'] ?? null,
                $input['seats_total'] ?? null, $input['seats_display'] ?? null,
                $input['countdown_expires_at'] ?? null,
                $scheduleJson,
                $input['slug'] ?? null,
                $input['landing_template'] ?? 'classic',
                $input['landing_config'] ?? null,
                $input['autoresponder_config'] ?? null,
                $input['thank_you_config'] ?? null,
            ]
        );

        // ═══ Auto Community Post ═══
        try {
            $autoPost = new WebinarAutoPostService();
            $autoPost->createCommunityPost(
                (int) $webapp->id,
                (int) $user->sub,
                (int) $id,
                $title,
                $input['description'] ?? null,
                $input['scheduled_at'] ?? null,
                $input['thumbnail_url'] ?? null
            );
        } catch (\Throwable $e) {
            error_log("WebinarController::create auto-post error: " . $e->getMessage());
        }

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
                     'chat_enabled', 'fake_viewer_count', 'fake_viewer_growth',
                     'cta_timestamp', 'cta_text', 'cta_button_text', 'cta_url',
                     'offer_timestamp', 'offer_title', 'offer_price', 'offer_url',
                     'exit_popup_enabled', 'exit_popup_text', 'replay_available', 'registration_required',
                     'scarcity_text', 'scarcity_at_second', 'seats_total', 'seats_display', 'countdown_expires_at',
                     'evergreen_schedule',
                     'slug', 'landing_template', 'landing_config', 'autoresponder_config', 'thank_you_config'];

        $fields = []; $values = [];
        foreach ($allowed as $f) {
            if (array_key_exists($f, $input)) {
                $fields[] = "{$f} = ?";
                $val = $input[$f];
                if (in_array($f, ['evergreen_schedule', 'landing_config', 'autoresponder_config', 'thank_you_config']) && !is_string($val) && $val !== null) {
                    $val = json_encode($val);
                }
                $values[] = $val;
            }
        }
        if (empty($fields)) { Response::error('Keine Aenderungen.', 422); }

        $values[] = $webinarId;
        $this->db->execute("UPDATE webinars SET " . implode(', ', $fields) . " WHERE id = ?", $values);
        Response::success(null, 'Webinar aktualisiert.');
    }

    public function saveFakeChats(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $webinarId = (int) ($params['id'] ?? 0);

        $w = $this->db->queryOne("SELECT id FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        $chats = $input['chats'] ?? [];
        if (empty($chats)) { Response::success(null, 'Keine Chat-Nachrichten.'); return; }

        $this->db->execute("DELETE FROM webinar_fake_chats WHERE webinar_id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);

        $count = 0;
        foreach ($chats as $chat) {
            $name = trim($chat['name'] ?? '');
            $message = trim($chat['message'] ?? '');
            $showAt = (int) ($chat['show_at_second'] ?? 0);
            if (empty($name) || empty($message)) continue;

            $this->db->insert(
                "INSERT INTO webinar_fake_chats (webinar_id, webapp_id, name, message, show_at_second) VALUES (?, ?, ?, ?, ?)",
                [$webinarId, $webapp->id, $name, $message, $showAt]
            );
            $count++;
        }

        Response::success(['count' => $count, 'webinar_id' => $webinarId], "{$count} Chat-Nachrichten gespeichert.");
    }

    public function delete(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $webinarId = (int) ($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        // ═══ Geplante Push-Reminder stornieren ═══
        try {
            $autoPost = new WebinarAutoPostService();
            $autoPost->cancelReminders($webinarId);
        } catch (\Throwable $e) {
            error_log("WebinarController::delete cancel-reminders error: " . $e->getMessage());
        }

        $this->db->execute("DELETE FROM webinar_fake_chats WHERE webinar_id = ?", [$webinarId]);
        $this->db->execute("DELETE FROM webinar_registrations WHERE webinar_id = ?", [$webinarId]);
        $this->db->execute("DELETE FROM webinars WHERE id = ?", [$webinarId]);
        Response::success(null, 'Webinar geloescht.');
    }

    public function setStatus(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();
        $webinarId = (int) ($params['id'] ?? 0);
        $w = $this->db->queryOne("SELECT id, replay_available FROM webinars WHERE id = ? AND webapp_id = ?", [$webinarId, $webapp->id]);
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }
        $status = $input['status'] ?? '';
        if (!in_array($status, ['upcoming', 'live', 'ended'])) { Response::error('Status muss upcoming, live oder ended sein.', 422); }
        $this->db->execute("UPDATE webinars SET status = ? WHERE id = ?", [$status, $webinarId]);

        if ($status === 'ended') {
            try {
                $svc = new WebinarEmailService();
                if ($w->replay_available) { $svc->sendReplayEmails($webinarId); }
                $svc->sendNoShowFollowUp($webinarId);
            } catch (\Throwable $e) {
                error_log("WebinarController::setStatus email error: " . $e->getMessage());
            }
        }

        Response::success(['status' => $status], "Webinar-Status: {$status}.");
    }

    private function formatWebinar(object $w): array
    {
        $schedule = null;
        if (!empty($w->evergreen_schedule)) {
            $decoded = json_decode($w->evergreen_schedule, true);
            $schedule = $decoded ?: null;
        }
        return [
            'id' => $w->id, 'title' => $w->title, 'description' => $w->description,
            'thumbnail_url' => $w->thumbnail_url, 'video_url' => $w->video_url,
            'scheduled_at' => $w->scheduled_at, 'duration_minutes' => (int) ($w->duration_minutes ?? 60),
            'status' => $w->status, 'type' => $w->type ?? 'evergreen',
            'chat_enabled' => (bool) ($w->chat_enabled ?? true),
            'fake_viewer_count' => (int) ($w->fake_viewer_count ?? 0),
            'fake_viewer_growth' => (float) ($w->fake_viewer_growth ?? 0.1),
            'cta_timestamp' => (int) ($w->cta_timestamp ?? 0), 'cta_text' => $w->cta_text,
            'cta_button_text' => $w->cta_button_text ?? 'Jetzt kaufen', 'cta_url' => $w->cta_url,
            'offer_timestamp' => (int) ($w->offer_timestamp ?? 0), 'offer_title' => $w->offer_title,
            'offer_price' => $w->offer_price ? (float) $w->offer_price : null, 'offer_url' => $w->offer_url,
            'exit_popup_enabled' => (bool) ($w->exit_popup_enabled ?? false),
            'exit_popup_text' => $w->exit_popup_text ?? '',
            'replay_available' => (bool) ($w->replay_available ?? true),
            'registration_required' => (bool) ($w->registration_required ?? false),
            'registrations_count' => (int) ($w->registrations_count ?? 0),
            'scarcity_text' => $w->scarcity_text ?? null,
            'scarcity_at_second' => $w->scarcity_at_second ? (int) $w->scarcity_at_second : null,
            'seats_total' => $w->seats_total ? (int) $w->seats_total : null,
            'seats_display' => $w->seats_display ? (int) $w->seats_display : null,
            'countdown_expires_at' => $w->countdown_expires_at ?? null,
            'evergreen_schedule' => $schedule,
            'slug' => $w->slug ?? null,
            'landing_template' => $w->landing_template ?? 'classic',
            'landing_config' => $w->landing_config ?? null,
            'autoresponder_config' => $w->autoresponder_config ?? null,
            'thank_you_config' => $w->thank_you_config ?? null,
            'created_at' => $w->created_at,
        ];
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
