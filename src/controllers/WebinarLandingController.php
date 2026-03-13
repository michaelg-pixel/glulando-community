<?php
/**
 * WebinarLandingController — Oeffentliche Webinar-Registrierungsseite + Double Opt-in
 * v3.0 — 2026-03-13: WebinarEmailService Integration (DOI, Confirm, Autoresponder-Tags)
 * v2.0 — 2026-03-06: + selected_time/date, thank_you_config
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\WebinarEmailService;

class WebinarLandingController
{
    private Database $db;
    private WebinarEmailService $emailService;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->emailService = new WebinarEmailService();
    }

    /** GET /w/{slug} — Renders landing page HTML */
    public function page(string $slug = ''): void
    {
        $w = $this->db->queryOne(
            "SELECT w.*, wa.subdomain FROM webinars w
             JOIN webapps wa ON wa.id = w.webapp_id
             WHERE w.slug = ? AND w.status != 'ended' LIMIT 1",
            [$slug]
        );
        if (!$w) { http_response_code(404); echo '<h1>Seite nicht gefunden</h1>'; exit; }

        $cfg = $w->landing_config ? json_decode($w->landing_config, true) : [];
        $ar  = $w->autoresponder_config ? json_decode($w->autoresponder_config, true) : [];

        $legal = $this->db->queryOne("SELECT value FROM platform_settings WHERE `key` = 'legal_links' LIMIT 1");
        $legalLinks = $legal ? json_decode($legal->value, true) : [];

        $data = [
            'webinar'     => $w,
            'cfg'         => $cfg,
            'ar'          => $ar,
            'legalLinks'  => $legalLinks,
            'template'    => $w->landing_template ?: 'classic',
        ];

        ob_start();
        extract($data);
        require __DIR__ . '/../../public/views/webinar-landing.php';
        $html = ob_get_clean();
        header('Content-Type: text/html; charset=UTF-8');
        echo $html;
        exit;
    }

    /** POST /api/v1/webinar-reg/{id}/submit — Speichert Anmeldung + sendet Double-Opt-in Mail */
    public function submit(string $webinarId = ''): void
    {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $email = trim(strtolower($input['email'] ?? ''));
        $name  = trim($input['name'] ?? '');
        $selectedTime = $input['selected_time'] ?? null;
        $selectedDate = $input['selected_date'] ?? null;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Bitte eine gueltige E-Mail-Adresse eingeben.', 422);
        }

        $w = $this->db->queryOne(
            "SELECT id, title, webapp_id, autoresponder_config, thank_you_config FROM webinars WHERE id = ?",
            [(int)$webinarId]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        $token = bin2hex(random_bytes(20));
        $expires = date('Y-m-d H:i:s', strtotime('+48 hours'));

        $existing = $this->db->queryOne(
            "SELECT id, confirmed FROM webinar_registrations WHERE webinar_id = ? AND email = ?",
            [(int)$webinarId, $email]
        );

        if ($existing && $existing->confirmed) {
            Response::success(['status' => 'already_confirmed'], 'Du bist bereits angemeldet!');
        }

        if ($existing) {
            $this->db->execute(
                "UPDATE webinar_registrations SET optin_token = ?, token_expires_at = ?, name = ?, selected_time = ?, selected_date = ?, updated_at = NOW() WHERE id = ?",
                [$token, $expires, $name, $selectedTime, $selectedDate, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO webinar_registrations (webinar_id, webapp_id, email, name, optin_token, token_expires_at, confirmed, selected_time, selected_date, registered_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, NOW())",
                [(int)$webinarId, $w->webapp_id, $email, $name, $token, $expires, $selectedTime, $selectedDate]
            );
        }

        // DOI-Email + Autoresponder-Tag via WebinarEmailService
        $confirmUrl = "https://" . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . "/api/v1/webinar-reg/confirm/{$token}";
        $this->emailService->onRegister((int)$w->webapp_id, (int)$webinarId, $email, $name, $confirmUrl);

        Response::success(['status' => 'pending'], 'Bitte bestaetige deine E-Mail-Adresse!');
    }

    /** GET /api/v1/webinar-reg/confirm/{token} — Bestaetigt Opt-in */
    public function confirm(string $token = ''): void
    {
        $reg = $this->db->queryOne(
            "SELECT r.*, w.slug, w.thank_you_config, w.webapp_id AS wid FROM webinar_registrations r
             JOIN webinars w ON w.id = r.webinar_id
             WHERE r.optin_token = ? AND r.token_expires_at > NOW() AND r.confirmed = 0",
            [$token]
        );

        if (!$reg) {
            header('Location: /?optin=expired');
            exit;
        }

        $this->db->execute(
            "UPDATE webinar_registrations SET confirmed = 1, confirmed_at = NOW(), optin_token = NULL WHERE id = ?",
            [$reg->id]
        );

        // Bestaetigungs-Email mit Webinar-Link + Autoresponder-Tag
        $this->emailService->onConfirm(
            (int)$reg->wid,
            (int)$reg->webinar_id,
            $reg->email,
            $reg->name ?: 'Teilnehmer'
        );

        // Redirect: thank_you_config redirect_url → slug → home
        $tyConfig = $reg->thank_you_config ? json_decode($reg->thank_you_config, true) : [];
        $redirect = $tyConfig['redirect_url'] ?? '';

        if ($redirect) {
            header("Location: {$redirect}");
        } elseif ($reg->slug) {
            header("Location: /w/{$reg->slug}?confirmed=1");
        } else {
            header("Location: /?confirmed=1");
        }
        exit;
    }
}
