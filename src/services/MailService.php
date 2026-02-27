<?php
/**
 * glulando.de — Mail Service
 * Block 6: Mailjet API Integration (Transactional Emails).
 *
 * Mailjet v3.1 Send API — kein SDK, pure cURL.
 * Unterstützt: Einzelmails, Template-basierte Mails, Bulk.
 */

namespace Glulando\Services;

class MailService
{
    private string $apiKey;
    private string $apiSecret;
    private string $fromEmail;
    private string $fromName;
    private string $baseUrl = 'https://api.mailjet.com/v3.1';

    public function __construct()
    {
        $this->apiKey = getenv('MAILJET_API_KEY') ?: '';
        $this->apiSecret = getenv('MAILJET_API_SECRET') ?: '';
        $this->fromEmail = getenv('MAIL_FROM_EMAIL') ?: 'noreply@glulando.de';
        $this->fromName = getenv('MAIL_FROM_NAME') ?: 'glulando';
    }

    /**
     * Ist Mailjet konfiguriert?
     */
    public function isConfigured(): bool
    {
        return !empty($this->apiKey) && !empty($this->apiSecret);
    }

    /**
     * Einzelne E-Mail senden.
     *
     * @param string $toEmail    Empfänger-E-Mail
     * @param string $toName     Empfänger-Name
     * @param string $subject    Betreff
     * @param string $htmlBody   HTML-Inhalt
     * @param string $textBody   Plaintext-Fallback (optional)
     * @return bool Erfolgreich gesendet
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
     * E-Mail mit Mailjet-Template senden.
     *
     * @param string $toEmail       Empfänger
     * @param string $toName        Name
     * @param int    $templateId    Mailjet Template-ID
     * @param array  $variables     Template-Variablen
     * @param string $subject       Betreff (optional, überschreibt Template-Subject)
     * @return bool
     */
    public function sendTemplate(string $toEmail, string $toName, int $templateId, array $variables = [], string $subject = ''): bool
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

    /**
     * Willkommens-E-Mail senden.
     */
    public function sendWelcome(string $toEmail, string $toName, int $credits = 10): bool
    {
        $subject = "Willkommen bei glulando, {$toName}! 🚀";

        $html = $this->buildEmailHtml(
            "Willkommen bei glulando!",
            "<p>Hallo {$toName},</p>
            <p>schön, dass du dabei bist! Dein Konto ist eingerichtet und du hast <strong>{$credits} Gratis-Credits</strong> bekommen.</p>
            <p><strong>Dein erster Schritt:</strong><br>
            Starte jetzt dein Onboarding — dein persönlicher KI-Coach wartet auf dich und erstellt dir in 3 Minuten einen maßgeschneiderten Startplan.</p>",
            "Onboarding starten",
            "https://glulando.de/onboarding"
        );

        return $this->send($toEmail, $toName, $subject, $html);
    }

    /**
     * Credit-Warnung senden (< 10 Credits).
     */
    public function sendCreditWarning(string $toEmail, string $toName, int $balance): bool
    {
        $subject = "{$toName}, deine Credits gehen zur Neige ⚡";

        $html = $this->buildEmailHtml(
            "Nur noch {$balance} Credits übrig",
            "<p>Hallo {$toName},</p>
            <p>dein KI-Coach hat noch <strong>{$balance} Credits</strong> zur Verfügung. Damit dein Fortschritt nicht stoppt, lade jetzt nach.</p>
            <p>Das beliebteste Paket: <strong>300 Credits für 24€</strong> — reicht für ca. 300 Coach-Gespräche.</p>",
            "Credits aufladen",
            "https://glulando.de/credits"
        );

        return $this->send($toEmail, $toName, $subject, $html);
    }

    /**
     * Re-Engagement E-Mail (7 Tage inaktiv).
     */
    public function sendReEngagement(string $toEmail, string $toName, string $lastActivity = ''): bool
    {
        $subject = "{$toName}, dein KI-Coach wartet auf dich 🤖";

        $html = $this->buildEmailHtml(
            "Wir vermissen dich!",
            "<p>Hallo {$toName},</p>
            <p>dein KI-Coach hat sich gemerkt wo du stehst — und wartet darauf, mit dir weiterzumachen.</p>
            <p>Schon <strong>5 Minuten reichen</strong> um den nächsten Schritt in deinem Plan zu machen. Dein Fortschritt geht nicht verloren.</p>",
            "Jetzt weitermachen",
            "https://glulando.de/chat"
        );

        return $this->send($toEmail, $toName, $subject, $html);
    }

    /**
     * Nurture-E-Mail (Tag 1-7 Sequenz).
     */
    public function sendNurture(string $toEmail, string $toName, int $day, string $niche = ''): bool
    {
        $emails = $this->getNurtureContent($day, $toName, $niche);
        if (!$emails) return false;

        return $this->send($toEmail, $toName, $emails['subject'], $emails['html']);
    }

    // ─── Nurture-Sequenz Inhalte ────────────────────────────

    private function getNurtureContent(int $day, string $name, string $niche): ?array
    {
        $sequences = [
            1 => [
                'subject' => "Tag 1: Dein 7-Tage-Startplan wartet, {$name} 📋",
                'headline' => "Schritt 1: Dein Plan steht",
                'body' => "<p>Hallo {$name},</p>
                    <p>gestern hast du dich angemeldet und dein KI-Coach hat deinen personalisierten Startplan erstellt.</p>
                    <p><strong>Heute ist Tag 1.</strong> Öffne deinen Plan und erledige die erste Aufgabe — das dauert max. 15 Minuten und bringt dich sofort voran.</p>",
                'cta_text' => "Aufgabe 1 starten",
                'cta_url' => "https://glulando.de/chat",
            ],
            2 => [
                'subject' => "Tag 2: Dein Coach hat eine Idee für dich 💡",
                'headline' => "Schritt 2: Momentum aufbauen",
                'body' => "<p>Hallo {$name},</p>
                    <p>Tag 2 — jetzt wird's konkret. Dein KI-Coach hat basierend auf deinen Zielen die nächste Aufgabe vorbereitet.</p>
                    <p><strong>Tipp:</strong> Die erfolgreichsten Mitglieder auf glulando machen jeden Tag mindestens eine kleine Aufgabe. Konsistenz schlägt Perfektion.</p>",
                'cta_text' => "Weiter mit Tag 2",
                'cta_url' => "https://glulando.de/chat",
            ],
            3 => [
                'subject' => "Tag 3: So nutzen andere glulando für {$niche} 🔥",
                'headline' => "Schritt 3: Von anderen lernen",
                'body' => "<p>Hallo {$name},</p>
                    <p>wusstest du, dass unsere Community dir Inspiration und Feedback geben kann?</p>
                    <p><strong>Schau mal in den Community-Feed</strong> — dort teilen andere ihre Fortschritte und Erfahrungen. Stell dich vor und erzähl woran du arbeitest!</p>",
                'cta_text' => "Community entdecken",
                'cta_url' => "https://glulando.de/feed",
            ],
            5 => [
                'subject' => "Tag 5: Halbzeit! Dein Fortschritt 📊",
                'headline' => "Halbzeit-Check",
                'body' => "<p>Hallo {$name},</p>
                    <p>5 Tage dabei — das ist schon mehr als die meisten schaffen. Dein KI-Coach kennt dich jetzt gut genug um dir wirklich gezielte Tipps zu geben.</p>
                    <p><strong>Frag deinen Coach:</strong> \"Was sollte ich diese Woche noch erledigen?\" — du wirst überrascht sein wie präzise die Antwort ist.</p>",
                'cta_text' => "Coach fragen",
                'cta_url' => "https://glulando.de/chat",
            ],
            7 => [
                'subject' => "Tag 7: Woche 1 geschafft! Wie geht's weiter? 🎉",
                'headline' => "Woche 1 — geschafft!",
                'body' => "<p>Hallo {$name},</p>
                    <p><strong>Gratulation!</strong> Du hast deine erste Woche auf glulando abgeschlossen.</p>
                    <p>Dein KI-Coach hat alles gespeichert — deine Ziele, deine Fortschritte, deine Fragen. Er wird mit jeder Woche besser darin, dir genau die richtigen nächsten Schritte zu zeigen.</p>
                    <p>Die Frage ist: Was passiert in den nächsten 83 Tagen? 🚀</p>",
                'cta_text' => "Woche 2 starten",
                'cta_url' => "https://glulando.de/chat",
            ],
        ];

        if (!isset($sequences[$day])) return null;

        $s = $sequences[$day];

        $html = $this->buildEmailHtml($s['headline'], $s['body'], $s['cta_text'], $s['cta_url']);

        return [
            'subject' => $s['subject'],
            'html'    => $html,
        ];
    }

    // ─── HTML Builder ───────────────────────────────────────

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

    // ─── HTTP ───────────────────────────────────────────────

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
