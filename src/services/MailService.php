<?php
/**
 * glulando.de — Mail Service (v2)
 * Block 6: Mailjet API Integration (Transactional Emails).
 *
 * Mailjet v3.1 Send API — kein SDK, pure cURL.
 * Templates werden aus der DB geladen (email_templates Tabelle).
 * Fallback auf hardcodierte Templates wenn kein DB-Eintrag existiert.
 *
 * Template-Variablen: {{user_name}}, {{app_name}}, {{app_url}}, {{credits}} etc.
 * Kunden-Admins können Templates pro WebApp überschreiben.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MailService
{
    private string $apiKey;
    private string $apiSecret;
    private string $fromEmail;
    private string $fromName;
    private string $baseUrl = 'https://api.mailjet.com/v3.1';
    private Database $db;

    /** Cache für geladene Templates (pro Request) */
    private array $templateCache = [];

    public function __construct()
    {
        $this->apiKey    = getenv('MAILJET_API_KEY') ?: '';
        $this->apiSecret = getenv('MAILJET_API_SECRET') ?: '';
        $this->fromEmail = getenv('MAIL_FROM_EMAIL') ?: 'noreply@glulando.de';
        $this->fromName  = getenv('MAIL_FROM_NAME') ?: 'glulando';
        $this->db        = Database::getInstance();
    }

    /**
     * Ist Mailjet konfiguriert?
     */
    public function isConfigured(): bool
    {
        return !empty($this->apiKey) && !empty($this->apiSecret);
    }

    // ═══════════════════════════════════════════════════════════
    //  TEMPLATE ENGINE
    // ═══════════════════════════════════════════════════════════

    /**
     * Template aus DB laden.
     * Priorisierung: webapp-spezifisch > plattformweit (webapp_id=1) > null
     *
     * @param  string   $type      Template-Typ (z.B. 'welcome', 'nurture_day_1')
     * @param  int|null $webappId  WebApp-ID (null = plattformweit)
     * @return object|null         {subject, body_html} oder null
     */
    public function loadTemplate(string $type, ?int $webappId = null): ?object
    {
        $cacheKey = "{$type}_{$webappId}";
        if (isset($this->templateCache[$cacheKey])) {
            return $this->templateCache[$cacheKey];
        }

        $template = null;

        // 1. WebApp-spezifisches Template suchen
        if ($webappId && $webappId !== 1) {
            $template = $this->db->queryOne(
                "SELECT subject, body_html FROM email_templates WHERE type = ? AND webapp_id = ? LIMIT 1",
                [$type, $webappId]
            );
        }

        // 2. Fallback: Plattform-Default (webapp_id = 1)
        if (!$template) {
            $template = $this->db->queryOne(
                "SELECT subject, body_html FROM email_templates WHERE type = ? AND webapp_id = 1 LIMIT 1",
                [$type]
            );
        }

        // 3. Fallback: webapp_id IS NULL (plattformweit)
        if (!$template) {
            $template = $this->db->queryOne(
                "SELECT subject, body_html FROM email_templates WHERE type = ? AND webapp_id IS NULL LIMIT 1",
                [$type]
            );
        }

        $this->templateCache[$cacheKey] = $template;
        return $template;
    }

    /**
     * Template-Variablen ersetzen.
     * Ersetzt {{variable_name}} durch den entsprechenden Wert.
     *
     * @param  string $text      Text mit {{...}} Platzhaltern
     * @param  array  $variables Key-Value-Array ['user_name' => 'Max', ...]
     * @return string            Text mit ersetzten Variablen
     */
    public function replaceVariables(string $text, array $variables): string
    {
        foreach ($variables as $key => $value) {
            $text = str_replace('{{' . $key . '}}', (string) $value, $text);
        }
        return $text;
    }

    /**
     * Standard-Variablen die bei jeder E-Mail verfügbar sind.
     */
    private function defaultVariables(): array
    {
        return [
            'app_name' => $this->fromName ?: 'glulando',
            'app_url'  => getenv('APP_URL') ?: 'https://glulando.de',
            'year'     => date('Y'),
        ];
    }

    // ═══════════════════════════════════════════════════════════
    //  GENERISCHE SEND-METHODE (DB-Template)
    // ═══════════════════════════════════════════════════════════

    /**
     * E-Mail über DB-Template senden.
     * Zentrale Methode: lädt Template, ersetzt Variablen, sendet.
     *
     * @param  string   $type       Template-Typ (z.B. 'welcome')
     * @param  string   $toEmail    Empfänger
     * @param  string   $toName     Empfänger-Name
     * @param  array    $variables  Template-Variablen
     * @param  int|null $webappId   WebApp-ID für webapp-spezifische Templates
     * @return bool                 Erfolgreich gesendet
     */
    public function sendByType(string $type, string $toEmail, string $toName, array $variables = [], ?int $webappId = null): bool
    {
        // Immer user_name setzen
        $variables = array_merge($this->defaultVariables(), ['user_name' => $toName], $variables);

        // Template aus DB laden
        $template = $this->loadTemplate($type, $webappId);

        if ($template) {
            $subject = $this->replaceVariables($template->subject, $variables);
            $html    = $this->replaceVariables($template->body_html, $variables);
            return $this->send($toEmail, $toName, $subject, $html);
        }

        // Kein DB-Template → Fehler loggen
        error_log("MailService: Kein Template gefunden für Typ '{$type}' (webapp_id: {$webappId})");
        return false;
    }

    // ═══════════════════════════════════════════════════════════
    //  CONVENIENCE-METHODEN (nutzen sendByType + Fallback)
    // ═══════════════════════════════════════════════════════════

    /**
     * Willkommens-E-Mail senden.
     */
    public function sendWelcome(string $toEmail, string $toName, int $credits = 10, ?int $webappId = null): bool
    {
        $sent = $this->sendByType('welcome', $toEmail, $toName, [
            'credits' => $credits,
        ], $webappId);

        // Fallback: hardcodiert
        if (!$sent && $this->isConfigured()) {
            return $this->sendWelcomeFallback($toEmail, $toName, $credits);
        }
        return $sent;
    }

    /**
     * Credit-Warnung senden (< 10 Credits).
     */
    public function sendCreditWarning(string $toEmail, string $toName, int $balance, ?int $webappId = null): bool
    {
        $sent = $this->sendByType('credit_warning', $toEmail, $toName, [
            'credits' => $balance,
        ], $webappId);

        if (!$sent && $this->isConfigured()) {
            return $this->sendCreditWarningFallback($toEmail, $toName, $balance);
        }
        return $sent;
    }

    /**
     * Re-Engagement E-Mail (7 Tage inaktiv).
     */
    public function sendReEngagement(string $toEmail, string $toName, string $lastActivity = '', ?int $webappId = null): bool
    {
        $sent = $this->sendByType('re_engage', $toEmail, $toName, [
            'last_activity' => $lastActivity,
        ], $webappId);

        if (!$sent && $this->isConfigured()) {
            return $this->sendReEngagementFallback($toEmail, $toName);
        }
        return $sent;
    }

    /**
     * Nurture-E-Mail (Tag 1-7 Sequenz).
     */
    public function sendNurture(string $toEmail, string $toName, int $day, string $niche = '', ?int $webappId = null): bool
    {
        $type = "nurture_day_{$day}";

        $sent = $this->sendByType($type, $toEmail, $toName, [
            'day'   => $day,
            'niche' => $niche,
        ], $webappId);

        // Fallback: hardcodiert
        if (!$sent && $this->isConfigured()) {
            return $this->sendNurtureFallback($toEmail, $toName, $day, $niche);
        }
        return $sent;
    }

    /**
     * Kurs-Abschluss E-Mail.
     */
    public function sendCourseComplete(string $toEmail, string $toName, string $courseTitle, ?int $webappId = null): bool
    {
        return $this->sendByType('course_complete', $toEmail, $toName, [
            'course_title' => $courseTitle,
        ], $webappId);
    }

    /**
     * Webinar-Erinnerung.
     */
    public function sendWebinarReminder(string $toEmail, string $toName, string $webinarTitle, string $webinarUrl, int $minutesUntil = 15, ?int $webappId = null): bool
    {
        return $this->sendByType('webinar_reminder', $toEmail, $toName, [
            'webinar_title' => $webinarTitle,
            'webinar_url'   => $webinarUrl,
            'minutes_until' => $minutesUntil,
        ], $webappId);
    }

    /**
     * Buchungs-Bestätigung.
     */
    public function sendBookingConfirmation(string $toEmail, string $toName, array $booking, ?int $webappId = null): bool
    {
        return $this->sendByType('booking_confirmation', $toEmail, $toName, [
            'slot_title'   => $booking['slot_title'] ?? '',
            'booking_date' => $booking['date'] ?? '',
            'booking_time' => $booking['time'] ?? '',
            'duration'     => $booking['duration'] ?? 30,
        ], $webappId);
    }

    /**
     * Buchungs-Erinnerung.
     */
    public function sendBookingReminder(string $toEmail, string $toName, array $booking, int $hoursUntil = 24, ?int $webappId = null): bool
    {
        return $this->sendByType('booking_reminder', $toEmail, $toName, [
            'slot_title'   => $booking['slot_title'] ?? '',
            'booking_date' => $booking['date'] ?? '',
            'booking_time' => $booking['time'] ?? '',
            'hours_until'  => $hoursUntil,
        ], $webappId);
    }

    /**
     * Passwort-Reset E-Mail.
     */
    public function sendPasswordReset(string $toEmail, string $toName, string $resetUrl, ?int $webappId = null): bool
    {
        return $this->sendByType('password_reset', $toEmail, $toName, [
            'reset_url' => $resetUrl,
        ], $webappId);
    }

    /**
     * Credit-Kauf Bestätigung.
     */
    public function sendCreditPurchase(string $toEmail, string $toName, int $credits, int $balance, ?int $webappId = null): bool
    {
        return $this->sendByType('credit_purchase', $toEmail, $toName, [
            'credits' => $credits,
            'balance' => $balance,
        ], $webappId);
    }

    /**
     * Account-Löschung Bestätigung.
     */
    public function sendAccountDeleted(string $toEmail, string $toName, ?int $webappId = null): bool
    {
        return $this->sendByType('account_deleted', $toEmail, $toName, [], $webappId);
    }

    /**
     * Support-Ticket Antwort.
     */
    public function sendSupportReply(string $toEmail, string $toName, int $ticketId, string $ticketSubject, string $replyPreview, ?int $webappId = null): bool
    {
        return $this->sendByType('support_reply', $toEmail, $toName, [
            'ticket_id'      => $ticketId,
            'ticket_subject'  => $ticketSubject,
            'reply_preview'   => $replyPreview,
        ], $webappId);
    }

    // ═══════════════════════════════════════════════════════════
    //  RAW SEND (direkt, ohne Template)
    // ═══════════════════════════════════════════════════════════

    /**
     * Einzelne E-Mail senden (raw).
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): bool
    {
        if (!$this->isConfigured()) {
            error_log('MailService: Mailjet nicht konfiguriert (MAILJET_API_KEY/SECRET fehlt)');
            return false;
        }

        $payload = [
            'Messages' => [
                [
                    'From' => [
                        'Email' => $this->fromEmail,
                        'Name'  => $this->fromName,
                    ],
                    'To' => [
                        [
                            'Email' => $toEmail,
                            'Name'  => $toName,
                        ],
                    ],
                    'Subject'  => $subject,
                    'HTMLPart' => $htmlBody,
                    'TextPart' => $textBody ?: strip_tags($htmlBody),
                ],
            ],
        ];

        return $this->post('/send', $payload);
    }

    /**
     * E-Mail mit Mailjet-Template senden (Mailjet-eigene Templates).
     */
    public function sendMailjetTemplate(string $toEmail, string $toName, int $templateId, array $variables = [], string $subject = ''): bool
    {
        if (!$this->isConfigured()) {
            error_log('MailService: Mailjet nicht konfiguriert');
            return false;
        }

        $message = [
            'From' => [
                'Email' => $this->fromEmail,
                'Name'  => $this->fromName,
            ],
            'To' => [
                [
                    'Email' => $toEmail,
                    'Name'  => $toName,
                ],
            ],
            'TemplateID'       => $templateId,
            'TemplateLanguage' => true,
            'Variables'        => $variables,
        ];

        if ($subject) {
            $message['Subject'] = $subject;
        }

        return $this->post('/send', ['Messages' => [$message]]);
    }

    // ═══════════════════════════════════════════════════════════
    //  FALLBACK (hardcodiert, falls kein DB-Template)
    // ═══════════════════════════════════════════════════════════

    private function sendWelcomeFallback(string $toEmail, string $toName, int $credits): bool
    {
        $subject = "Willkommen bei glulando, {$toName}! 🚀";
        $html = $this->buildEmailHtml(
            "Willkommen bei glulando!",
            "<p>Hallo {$toName},</p>
            <p>schön, dass du dabei bist! Dein Konto ist eingerichtet und du hast <strong>{$credits} Gratis-Credits</strong> bekommen.</p>
            <p><strong>Dein erster Schritt:</strong><br>
            Starte jetzt dein Onboarding — dein persönlicher KI-Coach wartet auf dich.</p>",
            "Onboarding starten",
            "https://glulando.de/onboarding"
        );
        return $this->send($toEmail, $toName, $subject, $html);
    }

    private function sendCreditWarningFallback(string $toEmail, string $toName, int $balance): bool
    {
        $subject = "{$toName}, deine Credits gehen zur Neige ⚡";
        $html = $this->buildEmailHtml(
            "Nur noch {$balance} Credits übrig",
            "<p>Hallo {$toName},</p>
            <p>dein KI-Coach hat noch <strong>{$balance} Credits</strong> zur Verfügung. Lade jetzt nach.</p>",
            "Credits aufladen",
            "https://glulando.de/credits"
        );
        return $this->send($toEmail, $toName, $subject, $html);
    }

    private function sendReEngagementFallback(string $toEmail, string $toName): bool
    {
        $subject = "{$toName}, dein KI-Coach wartet auf dich 🤖";
        $html = $this->buildEmailHtml(
            "Wir vermissen dich!",
            "<p>Hallo {$toName},</p>
            <p>dein KI-Coach wartet darauf, mit dir weiterzumachen. Schon 5 Minuten reichen!</p>",
            "Jetzt weitermachen",
            "https://glulando.de/chat"
        );
        return $this->send($toEmail, $toName, $subject, $html);
    }

    private function sendNurtureFallback(string $toEmail, string $toName, int $day, string $niche): bool
    {
        $fallback = [
            1 => ['subject' => "Tag 1: Dein Startplan wartet, {$toName} 📋", 'headline' => 'Schritt 1: Dein Plan steht', 'cta' => 'Aufgabe 1 starten'],
            2 => ['subject' => "Tag 2: Dein Coach hat eine Idee 💡", 'headline' => 'Schritt 2: Momentum aufbauen', 'cta' => 'Weiter mit Tag 2'],
            3 => ['subject' => "Tag 3: Community entdecken 🔥", 'headline' => 'Schritt 3: Von anderen lernen', 'cta' => 'Community entdecken'],
            5 => ['subject' => "Tag 5: Halbzeit! 📊", 'headline' => 'Halbzeit-Check', 'cta' => 'Coach fragen'],
            7 => ['subject' => "Tag 7: Woche 1 geschafft! 🎉", 'headline' => 'Woche 1 — geschafft!', 'cta' => 'Woche 2 starten'],
        ];

        if (!isset($fallback[$day])) return false;

        $f = $fallback[$day];
        $html = $this->buildEmailHtml(
            $f['headline'],
            "<p>Hallo {$toName},</p><p>Tag {$day} deiner Reise — dein KI-Coach hat den nächsten Schritt vorbereitet.</p>",
            $f['cta'],
            "https://glulando.de/chat"
        );
        return $this->send($toEmail, $toName, $f['subject'], $html);
    }

    // ═══════════════════════════════════════════════════════════
    //  HTML BUILDER (Fallback-Layout)
    // ═══════════════════════════════════════════════════════════

    private function buildEmailHtml(string $headline, string $body, string $ctaText = '', string $ctaUrl = ''): string
    {
        $ctaBlock = '';
        if ($ctaText && $ctaUrl) {
            $ctaBlock = "
                <table role='presentation' cellspacing='0' cellpadding='0' style='margin: 24px auto;'>
                    <tr>
                        <td style='background-color: #1E40AF; border-radius: 6px; padding: 14px 28px;'>
                            <a href='{$ctaUrl}' style='color: #ffffff; text-decoration: none; font-weight: 600; font-size: 16px;'>{$ctaText}</a>
                        </td>
                    </tr>
                </table>";
        }

        return "
<!DOCTYPE html>
<html>
<head><meta charset='utf-8'></head>
<body style='margin:0; padding:0; background-color:#f4f4f5; font-family: -apple-system, BlinkMacSystemFont, \"Segoe UI\", sans-serif;'>
<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f4f4f5; padding: 32px 16px;'>
<tr><td align='center'>
    <table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background-color:#ffffff; border-radius:8px; overflow:hidden;'>
        <tr>
            <td style='background-color:#1E40AF; padding: 20px 24px;'>
                <span style='color:#ffffff; font-size:20px; font-weight:700;'>glulando</span>
            </td>
        </tr>
        <tr>
            <td style='padding: 32px 24px;'>
                <h1 style='margin:0 0 16px; font-size:22px; color:#1e293b;'>{$headline}</h1>
                <div style='font-size:15px; line-height:1.6; color:#475569;'>
                    {$body}
                </div>
                {$ctaBlock}
            </td>
        </tr>
        <tr>
            <td style='padding: 16px 24px; background-color:#f8fafc; font-size:12px; color:#94a3b8; text-align:center;'>
                glulando.de — Dein KI-gestütztes Business-Ecosystem<br>
                <a href='https://glulando.de/settings/notifications' style='color:#64748b;'>E-Mail-Einstellungen</a>
            </td>
        </tr>
    </table>
</td></tr>
</table>
</body>
</html>";
    }

    // ═══════════════════════════════════════════════════════════
    //  HTTP (Mailjet API)
    // ═══════════════════════════════════════════════════════════

    private function post(string $endpoint, array $data): bool
    {
        $ch = curl_init($this->baseUrl . $endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($data),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => "{$this->apiKey}:{$this->apiSecret}",
        ]);

        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("MailService cURL Error: {$error}");
            return false;
        }

        if ($httpCode >= 400) {
            $decoded = json_decode($body, true);
            $msg = $decoded['Messages'][0]['Errors'][0]['ErrorMessage'] ?? "HTTP {$httpCode}";
            error_log("MailService Error ({$httpCode}): {$msg}");
            return false;
        }

        return true;
    }
}
