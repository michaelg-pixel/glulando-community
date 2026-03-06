<?php
/**
 * WebinarLandingController — Oeffentliche Webinar-Registrierungsseite + Double Opt-in
 * v2.0 — 2026-03-06: + selected_time/date, thank_you_config
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WebinarLandingController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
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

        // Autoresponder-Webhook
        $ar = $w->autoresponder_config ? json_decode($w->autoresponder_config, true) : [];
        if (!empty($ar['webhook_url'])) {
            $this->pingWebhook($ar['webhook_url'], $email, $name, $ar);
        }

        // Double-Opt-in Mail
        $confirmUrl = "https://" . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . "/api/v1/webinar-reg/confirm/{$token}";
        $timeInfo = $selectedDate && $selectedTime ? " am {$selectedDate} um {$selectedTime} Uhr" : '';
        $this->sendOptinMail($email, $name, $w->title, $confirmUrl, $timeInfo);

        Response::success(['status' => 'pending'], 'Bitte bestaetige deine E-Mail-Adresse!');
    }

    /** GET /api/v1/webinar-reg/confirm/{token} — Bestaetigt Opt-in */
    public function confirm(string $token = ''): void
    {
        $reg = $this->db->queryOne(
            "SELECT r.*, w.slug, w.thank_you_config FROM webinar_registrations r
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

    private function sendOptinMail(string $email, string $name, string $webinarTitle, string $confirmUrl, string $timeInfo = ''): void
    {
        $greeting = $name ? "Hallo {$name}!" : 'Hallo!';
        $subject = "Bitte bestaetige deine Anmeldung: {$webinarTitle}";
        $html = "<div style='font-family:sans-serif;max-width:560px;margin:0 auto;'>
            <h2 style='color:#1e293b;'>{$greeting}</h2>
            <p style='color:#475569;font-size:16px;line-height:1.6;'>Klicke auf den Button, um deine Anmeldung fuer <strong>{$webinarTitle}</strong>{$timeInfo} zu bestätigen:</p>
            <p style='margin:28px 0;'><a href='{$confirmUrl}' style='background:#818cf8;color:#fff;padding:14px 32px;border-radius:10px;text-decoration:none;font-weight:700;font-size:16px;display:inline-block;'>Anmeldung bestätigen</a></p>
            <p style='font-size:13px;color:#94a3b8;'>Link gueltig fuer 48 Stunden. Falls du dich nicht angemeldet hast, ignoriere diese E-Mail.</p>
        </div>";

        $headers = "From: noreply@glulando.de\r\nContent-Type: text/html; charset=UTF-8\r\nMIME-Version: 1.0";
        @mail($email, $subject, $html, $headers);
    }

    private function pingWebhook(string $url, string $email, string $name, array $ar): void
    {
        $payload = json_encode(['email' => $email, 'name' => $name, 'list_id' => $ar['list_id'] ?? '']);
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/json\r\nContent-Length: " . strlen($payload),
            'content' => $payload, 'timeout' => 5,
        ]]);
        @file_get_contents($url, false, $ctx);
    }
}
