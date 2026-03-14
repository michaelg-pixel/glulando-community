<?php
/**
 * WebinarLandingController v3.1
 * v3.1 — 2026-03-14: SmartCRM Hook bei confirm() — Lead auto-create bei DOI-Bestätigung
 * v3.0 — 2026-03-13: WebinarEmailService Integration (DOI, Confirm, Autoresponder-Tags)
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

    public function page(string $slug = ''): void
    {
        $w = $this->db->queryOne(
            "SELECT w.*, wa.subdomain FROM webinars w JOIN webapps wa ON wa.id = w.webapp_id WHERE w.slug = ? AND w.status != 'ended' LIMIT 1", [$slug]
        );
        if (!$w) { http_response_code(404); echo '<h1>Seite nicht gefunden</h1>'; exit; }

        $cfg = $w->landing_config ? json_decode($w->landing_config, true) : [];
        $ar = $w->autoresponder_config ? json_decode($w->autoresponder_config, true) : [];
        $legal = $this->db->queryOne("SELECT value FROM platform_settings WHERE `key` = 'legal_links' LIMIT 1");
        $legalLinks = $legal ? json_decode($legal->value, true) : [];

        ob_start();
        $data = ['webinar' => $w, 'cfg' => $cfg, 'ar' => $ar, 'legalLinks' => $legalLinks, 'template' => $w->landing_template ?: 'classic'];
        extract($data);
        require __DIR__ . '/../../public/views/webinar-landing.php';
        $html = ob_get_clean();
        header('Content-Type: text/html; charset=UTF-8');
        echo $html;
        exit;
    }

    public function submit(string $webinarId = ''): void
    {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $email = trim(strtolower($input['email'] ?? ''));
        $name = trim($input['name'] ?? '');
        $selectedTime = $input['selected_time'] ?? null;
        $selectedDate = $input['selected_date'] ?? null;

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Bitte eine gueltige E-Mail-Adresse eingeben.', 422);
        }

        $w = $this->db->queryOne(
            "SELECT id, title, webapp_id, autoresponder_config, thank_you_config FROM webinars WHERE id = ?", [(int)$webinarId]
        );
        if (!$w) { Response::error('Webinar nicht gefunden.', 404); }

        $token = bin2hex(random_bytes(20));
        $expires = date('Y-m-d H:i:s', strtotime('+48 hours'));

        $existing = $this->db->queryOne(
            "SELECT id, confirmed FROM webinar_registrations WHERE webinar_id = ? AND email = ?", [(int)$webinarId, $email]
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

        $confirmUrl = "https://" . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . "/api/v1/webinar-reg/confirm/{$token}";
        $this->emailService->onRegister((int)$w->webapp_id, (int)$webinarId, $email, $name, $confirmUrl);

        Response::success(['status' => 'pending'], 'Bitte bestaetige deine E-Mail-Adresse!');
    }

    public function confirm(string $token = ''): void
    {
        $reg = $this->db->queryOne(
            "SELECT r.*, w.slug, w.title AS webinar_title, w.thank_you_config, w.webapp_id AS wid
             FROM webinar_registrations r JOIN webinars w ON w.id = r.webinar_id
             WHERE r.optin_token = ? AND r.token_expires_at > NOW() AND r.confirmed = 0", [$token]
        );

        if (!$reg) { header('Location: /?optin=expired'); exit; }

        $this->db->execute(
            "UPDATE webinar_registrations SET confirmed = 1, confirmed_at = NOW(), optin_token = NULL WHERE id = ?", [$reg->id]
        );

        $this->emailService->onConfirm((int)$reg->wid, (int)$reg->webinar_id, $reg->email, $reg->name ?: 'Teilnehmer');

        // ═══════════════════════════════════════════════
        // SmartCRM — Lead bei DOI-Bestätigung erstellen
        // ═══════════════════════════════════════════════
        try {
            $existing = $this->db->queryOne(
                "SELECT id, tags FROM crm_leads WHERE webapp_id = ? AND email = ?", [$reg->wid, $reg->email]
            );
            if (!$existing) {
                $nameParts = explode(' ', $reg->name ?? '', 2);
                $slug = $reg->slug ?? 'webinar';
                $leadId = $this->db->insert(
                    "INSERT INTO crm_leads (webapp_id, first_name, last_name, email, source, stage, score, value_eur, tags, notes, created_at, updated_at)
                     VALUES (?, ?, ?, ?, 'webinar', 'new', 35, 0, ?, ?, NOW(), NOW())",
                    [
                        $reg->wid,
                        $nameParts[0] ?? '', $nameParts[1] ?? '',
                        $reg->email,
                        json_encode(['webinar', $slug, 'doi_confirmed']),
                        "Webinar-Anmeldung (DOI bestätigt): {$reg->webinar_title}"
                    ]
                );
                $this->db->insert(
                    "INSERT INTO crm_activities (lead_id, webapp_id, activity_type, subject, content, completed, created_at)
                     VALUES (?, ?, 'note', ?, ?, 1, NOW())",
                    [$leadId, $reg->wid, 'Webinar DOI bestätigt', "Öffentliche Anmeldung + E-Mail bestätigt: \"{$reg->webinar_title}\""]
                );
            } else {
                $this->db->insert(
                    "INSERT INTO crm_activities (lead_id, webapp_id, activity_type, subject, content, completed, created_at)
                     VALUES (?, ?, 'note', ?, ?, 1, NOW())",
                    [$existing->id, $reg->wid, 'Webinar DOI bestätigt', "Bestätigung für: \"{$reg->webinar_title}\""]
                );
                $tags = json_decode($existing->tags ?? '[]', true) ?: [];
                $slug = $reg->slug ?? 'webinar';
                foreach (['webinar', $slug, 'doi_confirmed'] as $t) { if (!in_array($t, $tags)) $tags[] = $t; }
                $this->db->execute("UPDATE crm_leads SET tags = ?, updated_at = NOW() WHERE id = ?", [json_encode($tags), $existing->id]);
            }
        } catch (\Throwable $e) {
            error_log("WebinarLandingController::confirm CRM error: " . $e->getMessage());
        }

        $tyConfig = $reg->thank_you_config ? json_decode($reg->thank_you_config, true) : [];
        $redirect = $tyConfig['redirect_url'] ?? '';
        if ($redirect) { header("Location: {$redirect}"); }
        elseif ($reg->slug) { header("Location: /w/{$reg->slug}?confirmed=1"); }
        else { header("Location: /?confirmed=1"); }
        exit;
    }
}
