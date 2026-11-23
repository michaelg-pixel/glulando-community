<?php
/**
 * glulando.de — Mail Service v3.5
 * v3.6 23.11.2026: EIGENER MAILSERVER STATT MAILJET (MailSmtpBridge). Mit
 *       MAIL_TRANSPORT=smtp gehen alle Mails ueber SMTP (AR_SMTP_*). Ohne die
 *       Zeile bleibt alles bei Mailjet.
 * v3.5 22.08.2026: PERSOENLICHE SIGNATUR IN JEDER MAIL (MailSignature v1.0).
 *         Bisher endeten die Kampagnen- und Workshop-Mails direkt im
 *         Rechtstext — ohne Gruss, ohne Absender-Gesicht. Bei einer kalten
 *         Liste ist das genau die Stelle, an der Vertrauen entsteht oder
 *         eben nicht.
 *         Eingebaut an GENAU ZWEI Stellen, damit kein einziges Mail-Template
 *         angefasst werden muss:
 *           - buildEmailHtml()    -> innerhalb der Karte, nach dem CTA
 *           - ensureLegalFooter() -> ueber ensureSignature(), fuer alle
 *             Payload-Mails (WSF/WLC), die keine eigene HTML-Huelle haben
 *         Reihenfolge im fertigen HTML: [Inhalt] [Signatur] [Rechtstext].
 *         Doppeltes Einfuegen ist ueber den Marker gl-mail-sig ausgeschlossen:
 *         buildEmailHtml() setzt die Signatur selbst, ensureSignature()
 *         erkennt das und ueberspringt.
 *         WICHTIG: ensureSignature() laeuft VOR dem Frueh-Ausstieg in
 *         ensureLegalFooter(). Sonst bekaemen ausgerechnet die Mails mit
 *         vollstaendigem eigenen Footer keine Signatur.
 * v3.4 19.08.2026: GETRENNTES MAILJET-UNTERKONTO FUER WERBUNG.
 *         v3.3 hat nur den ABSENDER getrennt — gesendet wurde weiterhin
 *         ueber denselben API-Schluessel. Damit teilen sich Kampagne und
 *         Systemmails Statistik, Sperrliste und Absender-Reputation des
 *         Kontos: sinkt die Reputation durch eine kalte Liste, trifft es
 *         die Zugangs- und Bestaetigungsmails mit.
 *         Neu: Sind MAILJET_API_KEY_MARKETING / MAILJET_API_SECRET_MARKETING
 *         gesetzt, laufen alle Mails mit $marketing = true ueber das
 *         Unterkonto; alles Transaktionale bleibt beim Hauptkonto.
 *         Aufloesung ueber MailjetConfigHelper v1.1.
 *         Ohne die Variablen aendert sich NICHTS — dann sendet wie bisher
 *         ein einziger Schluessel.
 *         WICHTIG bei der Einrichtung: Unterkonten haben EIGENE Absender-
 *         listen. Ist kontakt@michael-gluska.de dort nicht validiert, lehnt
 *         Mailjet jede Kampagnen-Mail ab. DKIM/SPF gelten domainweit.
 *         GRENZE: Das Unterkonto trennt Reputation, Statistik und Sperrliste,
 *         teilt sich aber Zahlungsplan und IP-Pool mit dem Hauptkonto.
 * v3.3 18.08.2026: GETRENNTER ABSENDER FUER WERBUNG. Kampagnen-Mails
 *         (WlcRunnerService, Reaktivierung, Nurture — alles mit
 *         $marketing = true) liefen bisher unter derselben Absenderadresse
 *         wie Passwort-Reset, Magic Link, Double-Opt-in und Kurszugang.
 *         Ein Versand an eine kalte Liste beschaedigt damit die Reputation
 *         GENAU DES Absenders, von dem auch die Zugangsmails kommen — die
 *         Empfaenger-Provider sortieren dann alles davon in den Spam-Ordner,
 *         inklusive der Mails, die ein zahlender Kunde braucht, um in seinen
 *         Kurs zu kommen. Beobachtet am 18.08.: nach rund 480 Kampagnen-
 *         Mails kamen Magic-Link- und DOI-Mails auch bei Gmail nicht mehr an.
 *         Neu: MAIL_FROM_EMAIL_MARKETING / MAIL_FROM_NAME_MARKETING in der
 *         .env. Ist die Adresse gesetzt, gehen ALLE Mails mit
 *         $marketing = true darueber; alles Transaktionale bleibt beim
 *         bisherigen Absender.
 *         WICHTIG: Ohne gesetzte .env-Variable aendert sich NICHTS — dann
 *         gilt weiterhin der eine Absender. Das ist Absicht: eine bei
 *         Mailjet nicht freigeschaltete Absenderadresse wuerde jede
 *         Kampagnen-Mail scheitern lassen. Erst in Mailjet anlegen und
 *         verifizieren, dann in die .env eintragen.
 * v3.2 18.08.2026: MESSAGE-UUID PROTOKOLLIEREN. Nach einer erfolgreichen
 *         Annahme wurde die Mailjet-Antwort komplett verworfen. Damit war
 *         nach dem Versand nur noch bekannt DASS Mailjet die Nachricht
 *         angenommen hat — nicht, welche Nachricht es war. Im Mailjet-
 *         Dashboard laesst sich der weitere Weg (delivered / deferred /
 *         blocked) aber nur ueber die MessageUUID bzw. MessageID
 *         nachschlagen. Jeder Fall "Mail kam nicht an" endete deshalb bei
 *         "angenommen, Rest unbekannt" — genau so am 18.08. bei der
 *         ausgebliebenen Empfehlungs-Opt-in-Mail (User 325).
 *         Neu: pro erfolgreich angenommener Nachricht eine Log-Zeile mit
 *         Empfaenger + UUID + ID, und getLastMessageUuid() fuer Aufrufer,
 *         die den Wert weiterreichen wollen. Reine Diagnose — kein
 *         veraendertes Sende- oder Rueckgabeverhalten, kein Schema-Eingriff.
 * v3.1 18.08.2026: post() wertet jetzt den PER-MESSAGE-STATUS aus.
 *         Mailjet antwortet auf /send mit HTTP 200, auch wenn eine einzelne
 *         Nachricht abgelehnt wurde — der Grund steht in Messages[].Status
 *         bzw. Messages[].Errors. Bisher wurde nur der HTTP-Code geprueft:
 *         jede so abgelehnte Mail galt als versendet, die Oberflaeche meldete
 *         Erfolg und im Log stand nichts. Genau diese Luecke hat am 18.08. die
 *         Fehlersuche beim Workshop-Testversand um Stunden verlaengert.
 *         Zusaetzlich:
 *           - json_encode-Fehler (ungueltiges UTF-8 im Mailtext) fuehrte
 *             vorher zu POSTFIELDS=false und damit zu einem stummen Fehlschlag.
 *             Wird jetzt vor dem Aufruf abgefangen und benannt.
 *           - getLastError() gibt Aufrufern den Klartext-Grund, damit
 *             Diagnose nicht mehr nur im Log landet.
 *         Verhalten sonst unveraendert: true nur, wenn mindestens eine
 *         Nachricht den Status 'success' hat.
 * v3.0 06.08.2026: + SPERRLISTE (MailSuppressionService). send() und
 *         sendMailjetTemplate() pruefen jetzt VOR dem Versand, ob die Adresse
 *         gesperrt ist. Zwei Ebenen:
 *           - hard_bounce/blocked/invalid -> Adresse ist tot, ALLES wird
 *             geblockt, auch transaktionale Mails. Weitere Versuche waeren
 *             wirkungslos und schaedigen die Domain-Reputation.
 *           - spam/unsub -> nur Werbung wird geblockt. Die Adresse lebt, also
 *             muessen Passwort-Reset und Kurszugang weiter ankommen; sonst
 *             sperrt eine Spam-Beschwerde jemanden aus seinem eigenen Konto.
 *         Ohne diese Pruefung sendet das System nach einem Hard Bounce
 *         unbegrenzt weiter an dieselbe tote Adresse — bei Gmail/GMX/Web.de
 *         der schnellste Weg in die Drosselung, und zwar fuer ALLE Mails
 *         inklusive Kurszugaengen und DS24-Bestaetigungen.
 *         Gefuellt wird die Liste von MailjetEventController (Webhook).
 * v2.9 16.06.2026: + sendCommunityWelcome() + sendCommunityWelcomeFallback().
 * v2.8 14.06.2026: Unsubscribe-Check scope-aware ($marketing-Param).
 * v2.7.2: curl_close() entfernt (seit PHP 8.0 wirkungslos).
 * v2.7.1: Bugfix sendAffiliateConfirmation Headline.
 * v2.7: Footer ueberarbeitet (Impressum/Datenschutz auf Plattform-Pages,
 *       1-Click-Abmeldelink, List-Unsubscribe Header RFC 8058).
 * v2.6: sendAffiliateConfirmation ohne Teilen-Button im Footer
 * v2.5: Mailjet-Keys via MailjetConfigHelper aus webapp_api_configs
 * v2.4: Default-Fallback Absender kontakt@glulando.de
 * v2.3: + sendAffiliateConfirmation()
 * v2.2: + sendDoubleOptin()
 * v2.1: + Impressum + Abmeldelink in JEDER Email
 * v2.0: Mailjet API, DB-Templates, Fallbacks
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MailService
{
    private string $apiKey;
    private string $apiSecret;
    /** v3.4: Zugangsdaten des Werbe-Unterkontos. Leer = kein getrenntes Konto. */
    private string $mktApiKey = '';
    private string $mktApiSecret = '';
    private string $fromEmail;
    private string $fromName;
    /** v3.3: Absender fuer $marketing=true. Leer = kein getrennter Absender. */
    private string $marketingFromEmail = '';
    private string $marketingFromName = '';
    private string $baseUrl = 'https://api.mailjet.com/v3.1';
    private Database $db;
    private array $templateCache = [];
    /** v3.1: Klartext-Grund des letzten Fehlschlags (leer = kein Fehler). */
    private string $lastError = '';
    /** v3.2: MessageUUID der zuletzt angenommenen Nachricht (leer = keine). */
    private string $lastMessageUuid = '';

    private const IMPRESSUM_URL   = 'https://glulando.de/legal/impressum';
    private const DATENSCHUTZ_URL = 'https://glulando.de/legal/datenschutz';

    public function __construct()
    {
        $cfg = MailjetConfigHelper::resolve();
        $this->apiKey    = $cfg['key'];
        $this->apiSecret = $cfg['secret'];
        $this->fromEmail = getenv('MAIL_FROM_EMAIL') ?: 'kontakt@glulando.de';
        $this->fromName  = getenv('MAIL_FROM_NAME') ?: 'glulando';

        // v3.4: Unterkonto fuer Werbung, sofern hinterlegt. Beide Schluessel
        // werden EINMAL aufgeloest; die Auswahl passiert dann pro Nachricht
        // in post(), weil dieselbe Instanz beides senden koennen muss
        // (WlcRunnerService haelt genau eine MailService-Instanz).
        if (MailjetConfigHelper::hasMarketingAccount()) {
            $mCfg = MailjetConfigHelper::resolve(null, true);
            if ($mCfg['key'] !== '' && $mCfg['secret'] !== '') {
                $this->mktApiKey    = $mCfg['key'];
                $this->mktApiSecret = $mCfg['secret'];
            }
        }

        // v3.3: Getrennter Werbe-Absender. Bewusst OHNE Default-Adresse —
        // eine nicht bei Mailjet verifizierte Absenderadresse laesst jede
        // Kampagnen-Mail scheitern. Solange die Variable leer ist, bleibt
        // alles beim bisherigen Verhalten.
        $mFrom = trim((string)(getenv('MAIL_FROM_EMAIL_MARKETING') ?: ''));
        if ($mFrom !== '' && filter_var($mFrom, FILTER_VALIDATE_EMAIL)) {
            $this->marketingFromEmail = $mFrom;
            $this->marketingFromName  = trim((string)(getenv('MAIL_FROM_NAME_MARKETING') ?: '')) ?: $this->fromName;
        }

        $this->db = Database::getInstance();
    }

    public function isConfigured(): bool
    {
        // v3.6: Mit MAIL_TRANSPORT=smtp zaehlt der eigene Mailserver, nicht Mailjet.
        if (MailSmtpBridge::enabled()) return MailSmtpBridge::configured();
        return !empty($this->apiKey) && !empty($this->apiSecret);
    }

    /** v3.1: Grund des letzten Fehlschlags, fuer Diagnose im Aufrufer. */
    public function getLastError(): string { return $this->lastError; }

    /**
     * v3.2: MessageUUID der zuletzt von Mailjet angenommenen Nachricht.
     * Damit laesst sich der weitere Zustellweg im Mailjet-Dashboard
     * nachschlagen. Leer, wenn nichts gesendet wurde oder Mailjet keine
     * UUID geliefert hat.
     */
    public function getLastMessageUuid(): string { return $this->lastMessageUuid; }

    /**
     * v3.3: Absender-Block je nach Art der Mail.
     * Werbung nur dann ueber die eigene Adresse, wenn eine gueltige
     * konfiguriert ist — sonst bleibt es beim Standard-Absender.
     */
    private function fromBlock(bool $marketing): array
    {
        if ($marketing && $this->marketingFromEmail !== '') {
            return ['Email' => $this->marketingFromEmail, 'Name' => $this->marketingFromName];
        }
        return ['Email' => $this->fromEmail, 'Name' => $this->fromName];
    }

    /** v3.3: Ist ein getrennter Werbe-Absender aktiv? (fuer Admin-Anzeigen) */
    public function hasSeparateMarketingSender(): bool { return $this->marketingFromEmail !== ''; }

    /** v3.4: Laeuft Werbung ueber ein eigenes Mailjet-Unterkonto? */
    public function hasSeparateMarketingAccount(): bool { return $this->mktApiKey !== ''; }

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

    public function sendDoubleOptin(string $toEmail, string $toName, string $verifyUrl, ?int $webappId = null): bool
    {
        $sent = $this->sendByType('double_optin', $toEmail, $toName, ['verify_url' => $verifyUrl], $webappId);
        if (!$sent && $this->isConfigured()) return $this->sendDoubleOptinFallback($toEmail, $toName, $verifyUrl);
        return $sent;
    }

    public function sendCommunityWelcome(string $toEmail, string $toName, string $communityName, string $loginUrl, ?int $webappId = null): bool
    {
        $sent = $this->sendByType('community_welcome', $toEmail, $toName, ['community_name' => $communityName, 'login_url' => $loginUrl], $webappId);
        if (!$sent && $this->isConfigured()) return $this->sendCommunityWelcomeFallback($toEmail, $toName, $communityName, $loginUrl);
        return $sent;
    }

    /** v2.6: Teilen-Button am Email-Ende entfernt — Link + Copy-Texte stehen im Body. */
    public function sendAffiliateConfirmation(string $toEmail, string $toName, string $digistoreId, string $promoLink): bool
    {
        $subject = "Dein Affiliate-Link ist aktiv, {$toName}!";

        $waText  = htmlspecialchars("Hey,\n\nich wollte dir kurz was zeigen — ich bin gerade einer Community beigetreten, die wirklich anders ist.\n\nKostenlos reinschauen:\n{$promoLink}\n\nLohnt sich. \u{1F609}");
        $mailTxt = htmlspecialchars("Betreff: Kurze Empfehlung von mir\n\nHallo,\n\nich m\u{00F6}chte dir kurz eine Community empfehlen, die ich gerade selbst nutze.\n\nEinfach kostenfrei reinschnuppern \u{2014} ohne Verpflichtung:\n{$promoLink}\n\nViele Gr\u{00FC}\u{00DF}e,\n{$toName}");

        $body = "
<p style='font-size:15px;line-height:1.6;color:#475569;margin:0 0 16px;'>Hallo {$toName},</p>
<p style='font-size:15px;line-height:1.6;color:#475569;margin:0 0 20px;'>deine Affiliate-ID <strong style='color:#1e293b;'>{$digistoreId}</strong> wurde gespeichert. Dein pers&ouml;nlicher Partner-Link ist ab sofort aktiv:</p>

<div style='background:#f1f5f9;border-radius:8px;padding:14px 18px;margin:0 0 24px;word-break:break-all;'>
  <span style='font-family:monospace;font-size:14px;color:#4f46e5;'>{$promoLink}</span>
</div>

<p style='font-size:13px;font-weight:700;color:#1e293b;text-transform:uppercase;letter-spacing:.5px;margin:0 0 10px;'>WhatsApp-Text (kopieren &amp; senden)</p>
<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin:0 0 16px;font-size:13px;color:#475569;white-space:pre-line;'>{$waText}</div>

<p style='font-size:13px;font-weight:700;color:#1e293b;text-transform:uppercase;letter-spacing:.5px;margin:0 0 10px;'>E-Mail-Text (kopieren &amp; senden)</p>
<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin:0 0 24px;font-size:13px;color:#475569;white-space:pre-line;'>{$mailTxt}</div>

<p style='font-size:13px;color:#94a3b8;'>Jeder Kauf &uuml;ber deinen Link = <strong style='color:#1e293b;'>30% Provision</strong>, automatisch &uuml;ber Digistore24 ausgezahlt.</p>
";

        $html = $this->buildEmailHtml("Dein Partner-Link ist aktiv! \u{2713}", $body, '', '', $toEmail);
        return $this->send($toEmail, $toName, $subject, $html);
    }

    public function sendCreditWarning(string $toEmail, string $toName, int $balance, ?int $webappId = null): bool
    { $sent = $this->sendByType('credit_warning', $toEmail, $toName, ['credits' => $balance], $webappId);
      if (!$sent && $this->isConfigured()) return $this->sendCreditWarningFallback($toEmail, $toName, $balance);
      return $sent; }

    public function sendReEngagement(string $toEmail, string $toName, string $lastActivity = '', ?int $webappId = null): bool
    { $sent = $this->sendByType('re_engage', $toEmail, $toName, ['last_activity' => $lastActivity], $webappId);
      if (!$sent && $this->isConfigured()) return $this->sendReEngagementFallback($toEmail, $toName);
      return $sent; }

    public function sendNurture(string $toEmail, string $toName, int $day, string $niche = '', ?int $webappId = null): bool
    { $sent = $this->sendByType("nurture_day_{$day}", $toEmail, $toName, ['day' => $day, 'niche' => $niche], $webappId);
      if (!$sent && $this->isConfigured()) return $this->sendNurtureFallback($toEmail, $toName, $day, $niche);
      return $sent; }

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

    // ═══ RAW SEND (Sperrliste + Legal-Footer + Unsub-Check) ═══

    /**
     * @param bool $marketing  true = Werbung/Newsletter/Reaktivierung. Wird bei
     *        Abmeldung (scope 'marketing') geblockt. false (default) = transaktionale
     *        System-Mail, laeuft IMMER durch (Passwort-Reset, Zugangsdaten, etc.) —
     *        AUSSER die Adresse ist als tot gesperrt (hard bounce/blocked).
     *        v3.3: steuert zusaetzlich den Absender (siehe fromBlock()).
     *        v3.4: steuert zusaetzlich das Mailjet-Konto (siehe post()).
     */
    public function send(string $toEmail, string $toName, string $subject, string $htmlBody, string $textBody = '', bool $marketing = false): bool
    {
        $this->lastError = '';

        if (!$this->isConfigured()) {
            $this->lastError = 'Mailjet nicht konfiguriert';
            error_log('MailService: Mailjet nicht konfiguriert');
            return false;
        }

        // v3.0: Sperrliste ZUERST. Eine tote Adresse (hard bounce/blocked)
        // blockt alles; eine Beschwerde/Abmeldung nur Werbung.
        if (MailSuppressionService::isSuppressed($toEmail, $marketing ? 'marketing' : 'all')) {
            $this->lastError = 'Adresse steht auf der Sperrliste';
            error_log("MailService: skip {$toEmail} (Sperrliste, marketing=" . ($marketing ? '1' : '0') . ")");
            return false;
        }

        // v2.8: Unsubscribe-Check NUR fuer Marketing-/Newsletter-/Reaktivierungs-Mails.
        if ($marketing && UnsubscribeService::isUnsubscribed($toEmail, 'marketing')) {
            $this->lastError = 'Adresse hat den Newsletter abbestellt';
            error_log("MailService: skip {$toEmail} (newsletter unsubscribed)");
            return false;
        }

        $unsubUrl = UnsubscribeService::makeUrl($toEmail);
        $htmlBody = $this->ensureLegalFooter($htmlBody, $unsubUrl);

        $payload = [
            'Messages' => [[
                // v3.3: Werbung ueber den getrennten Absender, sofern konfiguriert.
                'From'     => $this->fromBlock($marketing),
                'To'       => [['Email' => $toEmail, 'Name' => $toName]],
                'Subject'  => $subject,
                'HTMLPart' => $htmlBody,
                'TextPart' => $textBody ?: strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody)),
                // RFC 8058 / RFC 2369 — One-Click Unsubscribe Header (Gmail/Yahoo Pflicht ab 2024)
                'Headers'  => [
                    'List-Unsubscribe'      => '<' . $unsubUrl . '>',
                    'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
                ],
            ]],
        ];

        return $this->post('/send', $payload, $marketing);
    }

    /**
     * @param bool $marketing  siehe send(). Default false (transaktional).
     */
    public function sendMailjetTemplate(string $toEmail, string $toName, int $templateId, array $variables = [], string $subject = '', bool $marketing = false): bool
    {
        $this->lastError = '';
        if (!$this->isConfigured()) { $this->lastError = 'Mailjet nicht konfiguriert'; return false; }
        // v3.0: Sperrliste auch hier — sonst umgeht der Template-Weg den Schutz.
        if (MailSuppressionService::isSuppressed($toEmail, $marketing ? 'marketing' : 'all')) {
            $this->lastError = 'Adresse steht auf der Sperrliste';
            return false;
        }
        if ($marketing && UnsubscribeService::isUnsubscribed($toEmail, 'marketing')) {
            $this->lastError = 'Adresse hat den Newsletter abbestellt';
            return false;
        }
        $unsubUrl = UnsubscribeService::makeUrl($toEmail);
        $message = [
            // v3.3: gleicher Absender-Wechsel wie in send().
            'From' => $this->fromBlock($marketing),
            'To' => [['Email' => $toEmail, 'Name' => $toName]],
            'TemplateID' => $templateId,
            'TemplateLanguage' => true,
            'Variables' => $variables,
            'Headers' => [
                'List-Unsubscribe'      => '<' . $unsubUrl . '>',
                'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
            ],
        ];
        if ($subject) $message['Subject'] = $subject;
        // v3.4: Template-Weg nutzt dasselbe Konto wie send().
        // ACHTUNG: Mailjet-Templates gehoeren zum Konto, in dem sie angelegt
        // wurden — eine TemplateID aus dem Hauptkonto existiert im Unterkonto
        // nicht. Werbe-Templates muessen dort separat angelegt werden.
        return $this->post('/send', ['Messages' => [$message]], $marketing);
    }

    // ═══ SIGNATUR + LEGAL FOOTER ═══

    /**
     * v3.5: Persoenliche Signatur (Foto + Gruss) anhaengen, sofern noch nicht
     * vorhanden. buildEmailHtml() setzt sie bereits selbst INNERHALB der Karte —
     * dort wuerde ein zweiter Block hinter der Karte auf grauem Grund landen.
     * Der Marker aus MailSignature verhindert genau das.
     */
    private function ensureSignature(string $html): string
    {
        if (MailSignature::isPresent($html)) return $html;

        $sig = MailSignature::html();
        if (str_contains($html, '</body>')) {
            return str_replace('</body>', $sig . '</body>', $html);
        }
        return $html . $sig;
    }

    private function ensureLegalFooter(string $html, string $unsubUrl): string
    {
        // v3.5: VOR dem Frueh-Ausstieg. Mails mit vollstaendigem eigenen Footer
        // (Impressum + Unsub) wuerden sonst als einzige ohne Signatur rausgehen.
        $html = $this->ensureSignature($html);

        $hasImpressum = (stripos($html, 'glulando.de/legal/impressum') !== false)
                     || (stripos($html, '/legal/impressum') !== false);
        $hasUnsub     = stripos($html, '/unsubscribe?t=') !== false;
        if ($hasImpressum && $hasUnsub) return $html;

        $footer = $this->buildLegalFooter($unsubUrl);
        if (str_contains($html, '</body>')) {
            return str_replace('</body>', $footer . '</body>', $html);
        }
        $lastTable = strrpos($html, '</table>');
        if ($lastTable !== false) {
            return substr($html, 0, $lastTable) . '</table>' . $footer . substr($html, $lastTable + 8);
        }
        return $html . $footer;
    }

    private function buildLegalFooter(string $unsubUrl): string
    {
        return '
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-top:24px;">
<tr><td align="center" style="padding:16px;border-top:1px solid #e2e8f0;">
    <p style="margin:0 0 8px;font-size:11px;line-height:1.5;color:#94a3b8;font-family:-apple-system,BlinkMacSystemFont,sans-serif;">
        Du erh&auml;ltst diese E-Mail weil du Mitglied einer Community auf glulando.de bist.<br>
        <a href="' . $unsubUrl . '" style="color:#64748b;text-decoration:underline;">Vom Newsletter abmelden (1 Klick)</a>
    </p>
    <p style="margin:0;font-size:11px;line-height:1.5;color:#94a3b8;font-family:-apple-system,BlinkMacSystemFont,sans-serif;">
        <a href="' . self::IMPRESSUM_URL . '" style="color:#64748b;text-decoration:underline;">Impressum</a> &middot;
        <a href="' . self::DATENSCHUTZ_URL . '" style="color:#64748b;text-decoration:underline;">Datenschutz</a><br>
        glulando.de &mdash; Michael Gluska &middot; &copy; ' . date('Y') . '
    </p>
</td></tr>
</table>';
    }

    // ═══ FALLBACK-TEMPLATES ═══

    private function sendWelcomeFallback(string $toEmail, string $toName, int $credits): bool
    {
        $subject = "Willkommen bei glulando, {$toName}!";
        $html = $this->buildEmailHtml("Willkommen bei glulando!", "<p>Hallo {$toName},</p><p>dein Konto ist eingerichtet und du hast <strong>{$credits} Gratis-Credits</strong> bekommen.</p><p>Starte jetzt dein Onboarding!</p>", "Onboarding starten", "https://glulando.de/onboarding", $toEmail);
        return $this->send($toEmail, $toName, $subject, $html);
    }

    private function sendDoubleOptinFallback(string $toEmail, string $toName, string $verifyUrl): bool
    {
        $subject = "Bitte best\u{00E4}tige deine Email-Adresse";
        $body = "<p>Hallo {$toName},</p>"
              . "<p>fast geschafft! Bitte best\u{00E4}tige deine Email-Adresse mit einem Klick auf den Button. "
              . "Erst danach ist dein Konto aktiv und du kannst dich einloggen.</p>"
              . "<p style='color:#64748b;font-size:13px;'>Der Link ist 48 Stunden g\u{00FC}ltig. "
              . "Falls du dich nicht registriert hast, kannst du diese Email ignorieren.</p>";
        $html = $this->buildEmailHtml("Email-Adresse best\u{00E4}tigen", $body, "Jetzt best\u{00E4}tigen", $verifyUrl, $toEmail);
        return $this->send($toEmail, $toName, $subject, $html);
    }

    private function sendCommunityWelcomeFallback(string $toEmail, string $toName, string $communityName, string $loginUrl): bool
    {
        $cn = htmlspecialchars($communityName, ENT_QUOTES, 'UTF-8');
        $subject = "Dein Zugang zur {$communityName} ist da \u{1F680}";

        $body = "<p style='margin:0 0 16px;'>Hallo {$toName},</p>"
              . "<p style='margin:0 0 16px;'>willkommen in der <strong>{$cn}</strong>! Dein Zugang ist aktiv \u{2013} "
              . "du kannst sofort loslegen.</p>"
              . "<p style='margin:0 0 8px;'>Speichere dir deinen Login am besten direkt als Lesezeichen, "
              . "damit du ihn jederzeit wiederfindest:</p>"
              . "<div style='background:#f1f5f9;border-radius:8px;padding:12px 16px;margin:0 0 24px;word-break:break-all;'>"
              . "<a href='{$loginUrl}' style='font-family:monospace;font-size:14px;color:#4f46e5;text-decoration:none;'>{$loginUrl}</a></div>"
              . "<p style='font-weight:700;color:#1e293b;margin:0 0 10px;'>Warum sich das Reinschauen f\u{00FC}r dich lohnt:</p>"
              . "<p style='margin:0 0 12px;'>Die Community ist deine Abk\u{00FC}rzung beim Online-Geld-verdienen:</p>"
              . "<ul style='margin:0 0 20px;padding-left:20px;color:#475569;line-height:1.7;'>"
              . "<li><strong>10 KI-Experten</strong> beantworten deine Fragen \u{2013} einfach posten und du bekommst praxisnahe Tipps</li>"
              . "<li><strong>Punkte sammeln</strong> durch Einloggen, Posten und Kommentieren \u{2013} damit schaltest du Kurse frei</li>"
              . "<li><strong>Passiv Geld verdienen</strong>, indem du Produkte weiterempfiehlst</li>"
              . "<li><strong>Echter Austausch</strong> mit Menschen, die dasselbe Ziel haben wie du</li>"
              . "</ul>"
              . "<p style='margin:0 0 8px;'>Je aktiver du bist, desto mehr holst du raus \u{2013} mehr Punkte, mehr Wissen, "
              . "mehr M\u{00F6}glichkeiten. Schau am besten gleich heute rein und sammle deine ersten Punkte.</p>";

        $html = $this->buildEmailHtml("Willkommen in der {$cn}!", $body, "Jetzt einloggen", $loginUrl, $toEmail);
        // transaktional: kein $marketing-Flag -> laeuft auch bei Abmeldung durch
        return $this->send($toEmail, $toName, $subject, $html);
    }

    private function sendCreditWarningFallback(string $toEmail, string $toName, int $balance): bool
    {
        $html = $this->buildEmailHtml("Nur noch {$balance} Credits", "<p>Hallo {$toName},</p><p>dein KI-Coach hat noch <strong>{$balance} Credits</strong>. Lade jetzt nach.</p>", "Credits aufladen", "https://glulando.de/credits", $toEmail);
        return $this->send($toEmail, $toName, "{$toName}, deine Credits gehen zur Neige", $html);
    }

    private function sendReEngagementFallback(string $toEmail, string $toName): bool
    {
        $html = $this->buildEmailHtml("Wir vermissen dich!", "<p>Hallo {$toName},</p><p>dein KI-Coach wartet darauf, mit dir weiterzumachen.</p>", "Jetzt weitermachen", "https://glulando.de/chat", $toEmail);
        return $this->send($toEmail, $toName, "{$toName}, dein KI-Coach wartet auf dich", $html, '', true);
    }

    private function sendNurtureFallback(string $toEmail, string $toName, int $day, string $niche): bool
    {
        $fallback = [1 => ['subject' => "Tag 1: Dein Startplan wartet, {$toName}", 'headline' => 'Schritt 1: Dein Plan steht', 'cta' => 'Aufgabe 1 starten'], 2 => ['subject' => "Tag 2: Dein Coach hat eine Idee", 'headline' => 'Schritt 2: Momentum aufbauen', 'cta' => 'Weiter mit Tag 2'], 3 => ['subject' => "Tag 3: Community entdecken", 'headline' => 'Schritt 3: Von anderen lernen', 'cta' => 'Community entdecken'], 5 => ['subject' => "Tag 5: Halbzeit!", 'headline' => 'Halbzeit-Check', 'cta' => 'Coach fragen'], 7 => ['subject' => "Tag 7: Woche 1 geschafft!", 'headline' => 'Woche 1 geschafft!', 'cta' => 'Woche 2 starten']];
        if (!isset($fallback[$day])) return false;
        $f = $fallback[$day];
        $html = $this->buildEmailHtml($f['headline'], "<p>Hallo {$toName},</p><p>Tag {$day} deiner Reise.</p>", $f['cta'], "https://glulando.de/chat", $toEmail);
        return $this->send($toEmail, $toName, $f['subject'], $html, '', true);
    }

    // ═══ HTML BUILDER ═══

    /** v2.7: $recipientEmail Pflicht-Param fuer Token-Footer. */
    private function buildEmailHtml(string $headline, string $body, string $ctaText = '', string $ctaUrl = '', string $recipientEmail = ''): string
    {
        $ctaBlock = '';
        if ($ctaText && $ctaUrl) {
            $ctaBlock = "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background-color:#4f46e5;border-radius:8px;padding:14px 28px;'><a href='{$ctaUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>{$ctaText}</a></td></tr></table>";
        }

        // v3.5: Signatur INNERHALB der weissen Karte, direkt nach dem CTA.
        // Wuerde sie erst in ensureSignature() angehaengt, landete sie hinter
        // der Karte auf grauem Grund.
        $sigBlock = MailSignature::html();

        $unsubUrl = $recipientEmail ? UnsubscribeService::makeUrl($recipientEmail) : (rtrim(getenv('APP_URL') ?: 'https://glulando.de', '/') . '/unsubscribe');

        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background-color:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>
<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background-color:#f4f4f5;padding:32px 16px;'>
<tr><td align='center'>
    <table role='presentation' width='560' cellspacing='0' cellpadding='0' style='background-color:#fff;border-radius:8px;overflow:hidden;'>
        <tr><td style='background-color:#0f0f0f;padding:20px 24px;'><span style='color:#e8c97a;font-size:20px;font-weight:700;'>glulando</span></td></tr>
        <tr><td style='padding:32px 24px;'>
            <h1 style='margin:0 0 16px;font-size:22px;color:#1e293b;'>{$headline}</h1>
            <div style='font-size:15px;line-height:1.6;color:#475569;'>{$body}</div>
            {$ctaBlock}
            {$sigBlock}
        </td></tr>
        <tr><td style='padding:16px 24px;background-color:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;line-height:1.6;'>
            <a href='{$unsubUrl}' style='color:#64748b;text-decoration:underline;'>Vom Newsletter abmelden (1 Klick)</a><br><br>
            <a href='" . self::IMPRESSUM_URL . "' style='color:#64748b;text-decoration:underline;'>Impressum</a> &middot;
            <a href='" . self::DATENSCHUTZ_URL . "' style='color:#64748b;text-decoration:underline;'>Datenschutz</a><br>
            glulando.de &mdash; Michael Gluska &middot; &copy; " . date('Y') . "
        </td></tr>
    </table>
</td></tr>
</table>
</body></html>";
    }

    // ═══ HTTP (Mailjet API) ═══

    /**
     * v3.1: Erfolg heisst NICHT "HTTP 200". Mailjet antwortet auf /send auch
     * dann mit 200, wenn eine Nachricht abgelehnt wurde — erkennbar nur an
     * Messages[].Status ('success' vs 'error') und Messages[].Errors.
     * Nur wenn mindestens eine Nachricht 'success' meldet, gilt der Aufruf
     * als erfolgreich. Andere Endpunkte ohne Messages-Block bleiben
     * unveraendert bei der reinen HTTP-Bewertung.
     *
     * v3.2: Bei Erfolg werden Empfaenger + MessageUUID + MessageID
     * protokolliert. Ohne die UUID laesst sich im Mailjet-Dashboard nicht
     * nachvollziehen, was NACH der Annahme passiert ist (zugestellt,
     * verzoegert, vom Empfaenger-Server abgewiesen) — jede Nachfrage
     * "Mail kam nicht an" endete sonst bei "angenommen, Rest unbekannt".
     *
     * v3.4: $marketing waehlt das Mailjet-Konto. Ist kein Unterkonto
     * hinterlegt, wird still das Hauptkonto genutzt — die Trennung ist
     * optional, ihr Fehlen darf nie einen Versand verhindern. Im Log steht
     * das verwendete Konto, sonst waere bei gemischten Absendern nicht
     * nachvollziehbar, welcher Schluessel gesendet hat.
     */
    private function post(string $endpoint, array $data, bool $marketing = false): bool
    {
        $this->lastError = '';
        $this->lastMessageUuid = '';

        // v3.6: Eigener Mailserver statt Mailjet (MAIL_TRANSPORT=smtp). Gleiche Nachricht, anderer Weg.
        if (MailSmtpBridge::enabled()) {
            $r = MailSmtpBridge::deliver($data);
            $this->lastMessageUuid = $r['id'];
            if (!$r['ok']) {
                $this->lastError = 'SMTP: ' . $r['error'];
                error_log('MailService (smtp): ' . $this->lastError);
            }
            return $r['ok'];
        }

        $useMarketing = $marketing && $this->mktApiKey !== '' && $this->mktApiSecret !== '';
        $key    = $useMarketing ? $this->mktApiKey    : $this->apiKey;
        $secret = $useMarketing ? $this->mktApiSecret : $this->apiSecret;
        $konto  = $useMarketing ? 'werbung' : 'system';

        // Ungueltiges UTF-8 im Mailtext liess json_encode false liefern —
        // CURLOPT_POSTFIELDS bekam dann false und der Versand schlug stumm fehl.
        $json = json_encode($data);
        if ($json === false) {
            $this->lastError = 'Payload nicht kodierbar: ' . json_last_error_msg();
            error_log('MailService: ' . $this->lastError);
            return false;
        }

        $ch = curl_init($this->baseUrl . $endpoint);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_USERPWD => "{$key}:{$secret}"]);
        $body = curl_exec($ch); $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); $error = curl_error($ch);

        if ($error) {
            $this->lastError = 'cURL: ' . $error;
            error_log("MailService cURL ({$konto}): {$error}");
            return false;
        }

        $d = json_decode((string)$body, true);

        if ($httpCode >= 400) {
            $this->lastError = "HTTP {$httpCode}: " . (string)($d['Messages'][0]['Errors'][0]['ErrorMessage'] ?? $d['ErrorMessage'] ?? "HTTP {$httpCode}");
            error_log("MailService ({$konto}): " . $this->lastError);
            return false;
        }

        if (is_array($d) && !empty($d['Messages']) && is_array($d['Messages'])) {
            $ok = 0;
            $reasons = [];
            $accepted = [];
            foreach ($d['Messages'] as $m) {
                if (!is_array($m)) continue;
                $status = strtolower(trim((string)($m['Status'] ?? '')));
                if ($status === 'success') {
                    $ok++;
                    // v3.2: Empfaenger + UUID einsammeln. Mailjet liefert pro
                    // Empfaenger einen Eintrag unter To[] zurueck.
                    $tos = (isset($m['To']) && is_array($m['To'])) ? $m['To'] : [];
                    foreach ($tos as $t) {
                        if (!is_array($t)) continue;
                        $uuid = trim((string)($t['MessageUUID'] ?? ''));
                        if ($uuid !== '' && $this->lastMessageUuid === '') $this->lastMessageUuid = $uuid;
                        $accepted[] = trim((string)($t['Email'] ?? '?'))
                            . ' uuid=' . ($uuid !== '' ? $uuid : '-')
                            . ' id=' . (string)($t['MessageID'] ?? '-');
                    }
                    continue;
                }
                $errs = (isset($m['Errors']) && is_array($m['Errors'])) ? $m['Errors'] : [];
                if ($errs) {
                    foreach ($errs as $e) {
                        if (!is_array($e)) continue;
                        $reasons[] = trim((string)($e['ErrorCode'] ?? '') . ' ' . (string)($e['ErrorMessage'] ?? ''));
                    }
                } else {
                    $reasons[] = 'Status ' . ($status !== '' ? $status : 'unbekannt');
                }
            }
            if ($ok === 0) {
                $this->lastError = 'Mailjet lehnt ab: ' . mb_substr(implode(' | ', array_slice($reasons, 0, 3)), 0, 240);
                error_log("MailService ({$konto}): " . $this->lastError);
                return false;
            }
            if ($accepted) {
                error_log("MailService [{$konto}]: angenommen -> " . mb_substr(implode(' | ', array_slice($accepted, 0, 5)), 0, 400));
            }
        }

        return true;
    }
}
