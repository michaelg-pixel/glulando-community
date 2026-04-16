<?php
/**
 * glulando.de — Mail Service v2.2
 * v2.2: + sendDoubleOptin() fuer Member-Registrierungs-Bestaetigung
 * v2.1: + Impressum + Abmeldelink in JEDER Email (DSGVO/UWG Pflicht)
 *        + sendRaw() Methode fuer EmailSequenceService
 *        Impressum: https://michael-gluska.de/Impressum
 * v2.0: Mailjet API, DB-Templates, Fallbacks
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
    private array $templateCache = [];

    private const IMPRESSUM_URL = 'https://michael-gluska.de/Impressum';

    public function __construct()
    {
        $this->apiKey    = getenv('MAILJET_API_KEY') ?: '';
        $this->apiSecret = getenv('MAILJET_API_SECRET') ?: '';
        $this->fromEmail = getenv('MAIL_FROM_EMAIL') ?: 'noreply@glulando.de';
        $this->fromName  = getenv('MAIL_FROM_NAME') ?: 'glulando';
        $this->db        = Database::getInstance();
    }

    public function isConfigured(): bool { return !empty($this->apiKey) && !empty($this->apiSecret); }

    // ═══ TEMPLATE ENGINE ═══

    public function loadTemplate(string $type, ?int $webappId = null): ?object
    {
        $cacheKey = "{$type}_{$webappId}";
        if (isset($this->templateCache[$cacheKey])) return $this->templateCache[$cacheKey];
        $template = null;
        if ($webappId && $webappId !== 1) $template = $this->db->queryOne("SELECT subject, body_html FROM email_templates WHERE type = ? AND webapp_id = ? LIMIT 1", [$type, $webappId]);
        if (!$template) $template = $this->db->queryOne("SELECT subject, body_html FROM email_templates WHERE type = ? AND webapp_id = 1 LIMIT 1", [$type]);
        if (!$template) $template = $this->db->queryOne("SELECT subject, body_html FROM email_templates WHERE type = ? AND webapp_id IS NULL LIMIT 1", [$type]);
        $this->templateCache[$cacheKey] = $template;
        return $template;
    }

    public function replaceVariables(string $text, array $variables): string
    {
        foreach ($variables as $key => $value) $text = str_replace('{{' . $key . '}}', (string)$value, $text);
        return $text;
    }

    private function defaultVariables(): array
    {
        return ['app_name' => $this->fromName ?: 'glulando', 'app_url' => getenv('APP_URL') ?: 'https://glulando.de', 'year' => date('Y')];
    }

    // ═══ GENERISCHE SEND-METHODEN ═══

    public function sendByType(string $type, string $toEmail, string $toName, array $variables = [], ?int $webappId = null): bool
    {
        $variables = array_merge($this->defaultVariables(), ['user_name' => $toName], $variables);
        $template = $this->loadTemplate($type, $webappId);
        if ($template) {
            $subject = $this->replaceVariables($template->subject, $variables);
            $html = $this->replaceVariables($template->body_html, $variables);
            return $this->send($toEmail, $toName, $subject, $html);
        }
        error_log("MailService: Kein Template fuer '{$type}' (webapp_id: {$webappId})");
        return false;
    }

    /** v2.1: sendRaw — fuer EmailSequenceService und andere direkte Aufrufe */
    public function sendRaw(string $toEmail, string $toName, string $subject, string $htmlBody, ?int $webappId = null): bool
    {
        return $this->send($toEmail, $toName, $subject, $htmlBody);
    }

    // ═══ CONVENIENCE-METHODEN ═══

    public function sendWelcome(string $toEmail, string $toName, int $credits = 10, ?int $webappId = null): bool
    {
        $sent = $this->sendByType('welcome', $toEmail, $toName, ['credits' => $credits], $webappId);
        if (!$sent && $this->isConfigured()) return $this->sendWelcomeFallback($toEmail, $toName, $credits);
        return $sent;
    }

    /**
     * v2.2: Double-Opt-in Bestaetigungs-Mail fuer Member-Registrierung.
     * Nutzt Template 'double_optin' falls vorhanden, sonst Fallback.
     */
    public function sendDoubleOptin(string $toEmail, string $toName, string $verifyUrl, ?int $webappId = null): bool
    {
        $sent = $this->sendByType('double_optin', $toEmail, $toName, ['verify_url' => $verifyUrl], $webappId);
        if (!$sent && $this->isConfigured()) return $this->sendDoubleOptinFallback($toEmail, $toName, $verifyUrl);
        return $sent;
    }

    public function sendCreditWarning(string $toEmail, string $toName, int $balance, ?int $webappId = null): bool
    {
        $sent = $this->sendByType('credit_warning', $toEmail, $toName, ['credits' => $balance], $webappId);
        if (!$sent && $this->isConfigured()) return $this->sendCreditWarningFallback($toEmail, $toName, $balance);
        return $sent;
    }

    public function sendReEngagement(string $toEmail, string $toName, string $lastActivity = '', ?int $webappId = null): bool
    {
        $sent = $this->sendByType('re_engage', $toEmail, $toName, ['last_activity' => $lastActivity], $webappId);
        if (!$sent && $this->isConfigured()) return $this->sendReEngagementFallback($toEmail, $toName);
        return $sent;
    }

    public function sendNurture(string $toEmail, string $toName, int $day, string $niche = '', ?int $webappId = null): bool
    {
        $sent = $this->sendByType("nurture_day_{$day}", $toEmail, $toName, ['day' => $day, 'niche' => $niche], $webappId);
        if (!$sent && $this->isConfigured()) return $this->sendNurtureFallback($toEmail, $toName, $day, $niche);
        return $sent;
    }

    public function sendCourseComplete(string $toEmail, string $toName, string $courseTitle, ?int $webappId = null): bool
    { return $this->sendByType('course_complete', $toEmail, $toName, ['course_title' => $courseTitle], $webappId); }

    public function sendWebinarReminder(string $toEmail, string $toName, string $webinarTitle, string $webinarUrl, int $minutesUntil = 15, ?int $webappId = null): bool
    { return $this->sendByType('webinar_reminder', $toEmail, $toName, ['webinar_title' => $webinarTitle, 'webinar_url' => $webinarUrl, 'minutes_until' => $minutesUntil], $webappId); }

    public function sendBookingConfirmation(string $toEmail, string $toName, array $booking, ?int $webappId = null): bool
    { return $this->sendByType('booking_confirmation', $toEmail, $toName, ['slot_title' => $booking['slot_title'] ?? '', 'booking_date' => $booking['date'] ?? '', 'booking_time' => $booking['time'] ?? '', 'duration' => $booking['duration'] ?? 30], $webappId); }

    public function sendBookingReminder(string $toEmail, string $toName, array $booking, int $hoursUntil = 24, ?int $webappId = null): bool
    { return $this->sendByType('booking_reminder', $toEmail, $toName, ['slot_title' => $booking['slot_title'] ?? '', 'booking_date' => $booking['date'] ?? '', 'booking_time' => $booking['time'] ?? '', 'hours_until' => $hoursUntil], $webappId); }

    public function sendPasswordReset(string $toEmail, string $toName, string $resetUrl, ?int $webappId = null): bool
    { return $this->sendByType('password_reset', $toEmail, $toName, ['reset_url' => $resetUrl], $webappId); }

    public function sendCreditPurchase(string $toEmail, string $toName, int $credits, int $balance, ?int $webappId = null): bool
    { return $this->sendByType('credit_purchase', $toEmail, $toName, ['credits' => $credits, 'balance' => $balance], $webappId); }

    public function sendAccountDeleted(string $toEmail, string $toName, ?int $webappId = null): bool
    { return $this->sendByType('account_deleted', $toEmail, $toName, [], $webappId); }

    public function sendSupportReply(string $toEmail, string $toName, int $ticketId, string $ticketSubject, string $replyPreview, ?int $webappId = null): bool
    { return $this->sendByType('support_reply', $toEmail, $toName, ['ticket_id' => $ticketId, 'ticket_subject' => $ticketSubject, 'reply_preview' => $replyPreview], $webappId); }

    // ═══ RAW SEND (mit automatischem Legal-Footer) ═══

    /**
     * v2.1: Jede Email bekommt automatisch Impressum + Abmeldelink
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = ''): bool
    {
        if (!$this->isConfigured()) {
            error_log('MailService: Mailjet nicht konfiguriert');
            return false;
        }

        // v2.1: Legal-Footer automatisch anfuegen (wenn nicht schon vorhanden)
        $htmlBody = $this->ensureLegalFooter($htmlBody);

        $payload = [
            'Messages' => [[
                'From'     => ['Email' => $this->fromEmail, 'Name' => $this->fromName],
                'To'       => [['Email' => $toEmail, 'Name' => $toName]],
                'Subject'  => $subject,
                'HTMLPart' => $htmlBody,
                'TextPart' => $textBody ?: strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody)),
            ]],
        ];

        return $this->post('/send', $payload);
    }

    public function sendMailjetTemplate(string $toEmail, string $toName, int $templateId, array $variables = [], string $subject = ''): bool
    {
        if (!$this->isConfigured()) return false;
        $message = ['From' => ['Email' => $this->fromEmail, 'Name' => $this->fromName], 'To' => [['Email' => $toEmail, 'Name' => $toName]], 'TemplateID' => $templateId, 'TemplateLanguage' => true, 'Variables' => $variables];
        if ($subject) $message['Subject'] = $subject;
        return $this->post('/send', ['Messages' => [$message]]);
    }

    // ═══ v2.1: LEGAL FOOTER (Impressum + Abmeldelink) ═══

    private function ensureLegalFooter(string $html): string
    {
        if (str_contains($html, self::IMPRESSUM_URL) || str_contains($html, 'Impressum')) {
            return $html;
        }
        $footer = $this->buildLegalFooter();
        if (str_contains($html, '</body>')) {
            return str_replace('</body>', $footer . '</body>', $html);
        }
        $lastTable = strrpos($html, '</table>');
        if ($lastTable !== false) {
            return substr($html, 0, $lastTable) . '</table>' . $footer . substr($html, $lastTable + 8);
        }
        return $html . $footer;
    }

    private function buildLegalFooter(): string
    {
        $unsubUrl = (getenv('APP_URL') ?: 'https://glulando.de') . '/settings';
        return '
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:24px;">
<tr><td align="center" style="padding:16px;border-top:1px solid #e2e8f0;">
    <p style="margin:0 0 8px;font-size:11px;line-height:1.5;color:#94a3b8;font-family:-apple-system,BlinkMacSystemFont,sans-serif;">
        Du erh&auml;ltst diese E-Mail weil du Mitglied einer Community auf glulando.de bist.<br>
        <a href="' . $unsubUrl . '" style="color:#64748b;text-decoration:underline;">E-Mail-Einstellungen &auml;ndern / Abmelden</a>
    </p>
    <p style="margin:0;font-size:11px;line-height:1.5;color:#94a3b8;font-family:-apple-system,BlinkMacSystemFont,sans-serif;">
        <a href="' . self::IMPRESSUM_URL . '" style="color:#64748b;text-decoration:underline;">Impressum</a> &middot;
        <a href="https://michael-gluska.de/Datenschutz" style="color:#64748b;text-decoration:underline;">Datenschutz</a><br>
        glulando.de &mdash; Michael Gluska &middot; &copy; ' . date('Y') . '
    </p>
</td></tr>
</table>';
    }

    // ═══ FALLBACK-TEMPLATES ═══

    private function sendWelcomeFallback(string $toEmail, string $toName, int $credits): bool
    {
        $subject = "Willkommen bei glulando, {$toName}!";
        $html = $this->buildEmailHtml("Willkommen bei glulando!", "<p>Hallo {$toName},</p><p>dein Konto ist eingerichtet und du hast <strong>{$credits} Gratis-Credits</strong> bekommen.</p><p>Starte jetzt dein Onboarding!</p>", "Onboarding starten", "https://glulando.de/onboarding");
        return $this->send($toEmail, $toName, $subject, $html);
    }

    /**
     * v2.2: Fallback fuer Double-Opt-in wenn kein DB-Template existiert.
     */
    private function sendDoubleOptinFallback(string $toEmail, string $toName, string $verifyUrl): bool
    {
        $subject = "Bitte best\xC3\xA4tige deine Email-Adresse";
        $body = "<p>Hallo {$toName},</p>"
              . "<p>fast geschafft! Bitte best\xC3\xA4tige deine Email-Adresse mit einem Klick auf den Button. "
              . "Erst danach ist dein Konto aktiv und du kannst dich einloggen.</p>"
              . "<p style='color:#64748b;font-size:13px;'>Der Link ist 48 Stunden g\xC3\xBCltig. "
              . "Falls du dich nicht registriert hast, kannst du diese Email ignorieren.</p>";
        $html = $this->buildEmailHtml("Email-Adresse best\xC3\xA4tigen", $body, "Jetzt best\xC3\xA4tigen", $verifyUrl);
        return $this->send($toEmail, $toName, $subject, $html);
    }

    private function sendCreditWarningFallback(string $toEmail, string $toName, int $balance): bool
    {
        $html = $this->buildEmailHtml("Nur noch {$balance} Credits", "<p>Hallo {$toName},</p><p>dein KI-Coach hat noch <strong>{$balance} Credits</strong>. Lade jetzt nach.</p>", "Credits aufladen", "https://glulando.de/credits");
        return $this->send($toEmail, $toName, "{$toName}, deine Credits gehen zur Neige", $html);
    }

    private function sendReEngagementFallback(string $toEmail, string $toName): bool
    {
        $html = $this->buildEmailHtml("Wir vermissen dich!", "<p>Hallo {$toName},</p><p>dein KI-Coach wartet darauf, mit dir weiterzumachen.</p>", "Jetzt weitermachen", "https://glulando.de/chat");
        return $this->send($toEmail, $toName, "{$toName}, dein KI-Coach wartet auf dich", $html);
    }

    private function sendNurtureFallback(string $toEmail, string $toName, int $day, string $niche): bool
    {
        $fallback = [1 => ['subject' => "Tag 1: Dein Startplan wartet, {$toName}", 'headline' => 'Schritt 1: Dein Plan steht', 'cta' => 'Aufgabe 1 starten'], 2 => ['subject' => "Tag 2: Dein Coach hat eine Idee", 'headline' => 'Schritt 2: Momentum aufbauen', 'cta' => 'Weiter mit Tag 2'], 3 => ['subject' => "Tag 3: Community entdecken", 'headline' => 'Schritt 3: Von anderen lernen', 'cta' => 'Community entdecken'], 5 => ['subject' => "Tag 5: Halbzeit!", 'headline' => 'Halbzeit-Check', 'cta' => 'Coach fragen'], 7 => ['subject' => "Tag 7: Woche 1 geschafft!", 'headline' => 'Woche 1 geschafft!', 'cta' => 'Woche 2 starten']];
        if (!isset($fallback[$day])) return false;
        $f = $fallback[$day];
        $html = $this->buildEmailHtml($f['headline'], "<p>Hallo {$toName},</p><p>Tag {$day} deiner Reise.</p>", $f['cta'], "https://glulando.de/chat");
        return $this->send($toEmail, $toName, $f['subject'], $html);
    }

    // ═══ HTML BUILDER (v2.1: mit Impressum + Abmeldelink) ═══

    private function buildEmailHtml(string $headline, string $body, string $ctaText = '', string $ctaUrl = ''): string
    {
        $ctaBlock = '';
        if ($ctaText && $ctaUrl) {
            $ctaBlock = "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background-color:#4f46e5;border-radius:8px;padding:14px 28px;'><a href='{$ctaUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>{$ctaText}</a></td></tr></table>";
        }

        $unsubUrl = (getenv('APP_URL') ?: 'https://glulando.de') . '/settings';

        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
    <table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background-color:#fff;border-radius:8px;overflow:hidden;'>
        <tr><td style='background-color:#4f46e5;padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>glulando</span></td></tr>
        <tr><td style='padding:32px 24px;'>
            <h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>{$headline}</h1>
            <div style='font-size:15px;line-height:1.6;color:#475569;'>{$body}</div>
            {$ctaBlock}
        </td></tr>
        <tr><td style='padding:16px 24px;background-color:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;line-height:1.6;'>
            Du erh&auml;ltst diese E-Mail weil du Mitglied einer Community auf glulando.de bist.<br>
            <a href='{$unsubUrl}' style='color:#64748b;text-decoration:underline;'>E-Mail-Einstellungen / Abmelden</a><br><br>
            <a href='" . self::IMPRESSUM_URL . "' style='color:#64748b;text-decoration:underline;'>Impressum</a> &middot;
            <a href='https://michael-gluska.de/Datenschutz' style='color:#64748b;text-decoration:underline;'>Datenschutz</a><br>
            glulando.de &mdash; Michael Gluska &middot; &copy; " . date('Y') . "
        </td></tr>
    </table>
</td></tr>
</table>
</body></html>";
    }

    // ═══ HTTP (Mailjet API) ═══

    private function post(string $endpoint, array $data): bool
    {
        $ch = curl_init($this->baseUrl . $endpoint);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($data), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_USERPWD => "{$this->apiKey}:{$this->apiSecret}"]);
        $body = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch); curl_close($ch);
        if ($error) { error_log("MailService cURL: {$error}"); return false; }
        if ($httpCode >= 400) { $d = json_decode($body, true); error_log("MailService ({$httpCode}): " . ($d['Messages'][0]['Errors'][0]['ErrorMessage'] ?? "HTTP {$httpCode}")); return false; }
        return true;
    }
}
