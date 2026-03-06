<?php
/**
 * WebinarLandingController — Öffentliche Webinar-Registrierungsseite + Double Opt-in
 * v1.0 — 2026-03-06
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

        // Legal links from platform_settings or webapp
        $legal = $this->db->queryOne(
            "SELECT value FROM platform_settings WHERE `key` = 'legal_links' LIMIT 1"
        );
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

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Bitte eine gültige E-Mail-Adresse eingeben.', 422);
        }

        $w = $this->db->queryOne(
            "SELECT id, title, webapp_id, autoresponder_config FROM webinars WHERE id = ?",
            [(int)$webinarId]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        // Token generieren
        $token = bin2hex(random_bytes(20));
        $expires = date('Y-m-d H:i:s', strtotime('+48 hours'));

        // Prüfen ob schon pending/confirmed
        $existing = $this->db->queryOne(
            "SELECT id, confirmed FROM webinar_registrations WHERE webinar_id = ? AND email = ?",
            [(int)$webinarId, $email]
        );

        if ($existing && $existing->confirmed) {
            Response::success(['status' => 'already_confirmed'], 'Du bist bereits angemeldet!');
        }

        if ($existing) {
            // Update token
            $this->db->execute(
                "UPDATE webinar_registrations SET optin_token = ?, token_expires_at = ?, name = ?, updated_at = NOW() WHERE id = ?",
                [$token, $expires, $name, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO webinar_registrations (webinar_id, webapp_id, email, name, optin_token, token_expires_at, confirmed, registered_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, NOW())",
                [(int)$webinarId, $w->webapp_id, $email, $name, $token, $expires]
            );
        }

        // Autoresponder-Webhook (falls konfiguriert)
        $ar = $w->autoresponder_config ? json_decode($w->autoresponder_config, true) : [];
        if (!empty($ar['webhook_url'])) {
            $this->pingWebhook($ar['webhook_url'], $email, $name, $ar);
        }

        // Double-Opt-in E-Mail senden
        $confirmUrl = "https://" . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . "/api/v1/webinar-reg/confirm/{$token}";
        $this->sendOptinMail($email, $name, $w->title, $confirmUrl);

        Response::success(['status' => 'pending'], 'Bitte bestätige deine E-Mail-Adresse!');
    }

    /** GET /api/v1/webinar-reg/confirm/{token} — Bestätigt Opt-in */
    public function confirm(string $token = ''): void
    {
        $reg = $this->db->queryOne(
            "SELECT r.*, w.slug FROM webinar_registrations r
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

        // Redirect zur Webinar-Seite oder Danke-Page
        $redirect = $reg->slug ? "/w/{$reg->slug}?confirmed=1" : "/?confirmed=1";
        header("Location: {$redirect}");
        exit;
    }

    private function sendOptinMail(string $email, string $name, string $webinarTitle, string $confirmUrl): void
    {
        $subject = "Bitte bestätige deine Anmeldung: {$webinarTitle}";
        $html = "<h2>Hallo {$name}!</h2>
                 <p>Klicke auf den Button um deine Anmeldung für <strong>{$webinarTitle}</strong> zu bestätigen:</p>
                 <p><a href='{$confirmUrl}' style='background:#1E40AF;color:#fff;padding:14px 28px;border-radius:8px;text-decoration:none;font-weight:700;display:inline-block;'>✅ Anmeldung bestätigen</a></p>
                 <p style='font-size:13px;color:#6B7280;'>Link gültig für 48 Stunden.</p>";

        $headers = "From: noreply@glulando.de\r\nContent-Type: text/html; charset=UTF-8\r\nMIME-Version: 1.0";
        @mail($email, $subject, $html, $headers);
    }

    private function pingWebhook(string $url, string $email, string $name, array $ar): void
    {
        $payload = json_encode(['email' => $email, 'name' => $name, 'list_id' => $ar['list_id'] ?? '']);
        $ctx = stream_context_create(['http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/json\r\nContent-Length: " . strlen($payload),
            'content' => $payload,
            'timeout' => 5,
        ]]);
        @file_get_contents($url, false, $ctx);
    }
}
