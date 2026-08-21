<?php
/**
 * glulando.de — WebinarCommunityMailService v1.3 (21.08.2026)
 *
 * ZWEITE Mail nach der Webinar-Anmeldung: der Community-Zugang.
 *
 * v1.3: + KI-Transparenzhinweis (Art. 50 EU AI Act) in der Zugangsmail und
 *       Protokollierung als consent_log 'ai_disclosure'. Der Workshop-Optin
 *       fragt den Hinweis bewusst NICHT ab — jeder zusaetzliche Haken im
 *       Formular kostet Anmeldungen, und Art. 50 verlangt ohnehin nur
 *       Information, keine Einwilligung. Die Zugangsmail ist der erste
 *       Moment, in dem der Lead ueberhaupt Community-Funktionen sieht; dort
 *       gehoert der Hinweis hin. Geloggt wird erst NACH erfolgreichem
 *       Versand — kein Nachweis fuer eine Mail, die nie rausging.
 * v1.2: FIX Dedup. Die Sperre galt pro E-Mail + Webinar, also EINMALIG fuer
 *       immer. Wer sich zu einem spaeteren Termin desselben Evergreen-
 *       Workshops erneut anmeldet, bekam die Zugangsmail nie wieder — und
 *       damit auch keinen frischen Magic-Link, obwohl der alte laengst
 *       abgelaufen sein kann. Gezaehlt wird jetzt pro ANMELDUNG: gesperrt
 *       ist nur, was seit dem Anlegen dieser Registrierung schon rausging.
 *       Der eigentliche Zweck der Sperre (kein Doppelversand bei mehrfachem
 *       onConfirm) bleibt vollstaendig erhalten.
 * v1.1: + Abschnitt "So funktioniert dein Zugang". Der Teilnehmer hat nie
 *       ein Passwort vergeben (WsfLeadOnboardService legt passwortlos an) —
 *       ohne Erklaerung fragt er sich zwangslaeufig, wo seine Zugangsdaten
 *       bleiben, und der Magic-Link wirkt wie ein Provisorium. Die Mail sagt
 *       jetzt klar: kein Passwort noetig, Link gilt 90 Tage ab dem letzten
 *       Besuch und verlaengert sich bei jedem Besuch (WsfJoinController v1.4),
 *       und wer trotzdem ein festes Passwort will, holt es sich ueber
 *       "Passwort vergessen" auf der Login-Seite.
 *
 * WARUM GETRENNT VON DER RAUM-MAIL: Die Bestaetigungsmail hat genau EINE
 * Aufgabe — den Teilnehmer punktgenau in den Webinarraum bringen. Ein zweiter,
 * gleich grosser Button daneben kostet dort Klickrate. Der Community-Zugang
 * ist ein eigenes Versprechen und verdient eine eigene Mail mit eigenem
 * Betreff, die spaeter im Postfach wiederauffindbar ist.
 *
 * ADDITIV: eigene Datei, wird aus WebinarEmailService::onConfirm() im
 * Hintergrund aufgerufen. Faellt sie aus, geht die Raum-Mail trotzdem raus.
 *
 * VORAUSSETZUNG: Es existiert bereits ein Community-Zugang
 * (webinar_registrations.user_id). Ohne User waere der Magic-Link wertlos —
 * dann wird bewusst NICHTS gesendet, statt auf eine Fehlerseite zu schicken.
 *
 * DEDUP: webinar_email_log, event 'community_access', ab created_at der
 * aktuellen Registrierung.
 *
 * Template-Weg: sendByType('webinar_community', …) mit den Variablen
 * community_url, community_name, webinar_title, login_url, privacy_url.
 * Fehlt das Template, greift der Fallback unten — es geht also von Anfang an
 * eine vollstaendige Mail raus.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WebinarCommunityMailService
{
    /** Muss mit WsfJoinController::TOKEN_DAYS uebereinstimmen. */
    private const TOKEN_DAYS = 90;

    /** Version des KI-Hinweistextes (consent_log.version). */
    private const AI_NOTICE_VERSION = '1.0';

    private Database $db;
    private MailService $mail;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->mail = new MailService();
    }

    /** @return bool true, wenn eine Mail rausging. */
    public function send(int $webappId, int $webinarId, string $email, string $name): bool
    {
        $email = trim($email);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;

        $reg = $this->loadRegistration($webinarId, $email);
        if (!$reg) return false;

        // Ohne Community-Zugang keine Zugangsmail (siehe Kopf).
        if (empty($reg->user_id) || empty($reg->optin_token)) return false;

        if ($this->alreadySent($webinarId, $email, $reg->created_at ?? null)) return false;

        $host       = $this->host($webappId);
        $url        = 'https://' . $host . '/zugang?t=' . urlencode((string)$reg->optin_token) . '&to=feed';
        $loginUrl   = 'https://' . $host . '/login';
        $privacyUrl = 'https://' . $host . '/datenschutz';

        $community = $this->communityName($webappId);
        $title     = (string)($reg->webinar_title ?? 'Workshop');
        $first     = $this->firstName($name);

        $sent = $this->mail->sendByType('webinar_community', $email, $name, [
            'community_url'  => $url,
            'community_name' => $community,
            'webinar_title'  => $title,
            'login_url'      => $loginUrl,
            'privacy_url'    => $privacyUrl,
        ], $webappId);

        if (!$sent) {
            $sent = $this->fallback($email, $first, $community, $title, $url, $loginUrl, $privacyUrl);
        }

        if ($sent) {
            $this->logEvent($webinarId, $email, $webappId);
            $this->logAiDisclosure((int)$reg->user_id);
        }
        return $sent;
    }

    // ───────────────────────────────────────────── Daten

    private function loadRegistration(int $webinarId, string $email): ?object
    {
        try {
            return $this->db->queryOne(
                "SELECT r.optin_token, r.user_id, r.created_at, w.title AS webinar_title
                 FROM webinar_registrations r
                 LEFT JOIN webinars w ON w.id = r.webinar_id
                 WHERE r.webinar_id = ? AND r.email = ?
                 ORDER BY r.id DESC LIMIT 1",
                [$webinarId, $email]
            );
        } catch (\Throwable $e) {
            error_log('[WebinarCommunityMail] load: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * v1.2: Nur Versand SEIT dieser Anmeldung sperrt. Ohne Zeitpunkt
     * (Alt-Datensatz ohne created_at) greift die alte, strengere Regel —
     * lieber einmal zu wenig als eine Dublette.
     */
    private function alreadySent(int $webinarId, string $email, ?string $since): bool
    {
        try {
            if (!empty($since)) {
                $row = $this->db->queryOne(
                    "SELECT id FROM webinar_email_log
                     WHERE webinar_id = ? AND email = ? AND event = 'community_access'
                       AND sent_at >= ? LIMIT 1",
                    [$webinarId, $email, $since]
                );
                return (bool)$row;
            }
            $row = $this->db->queryOne(
                "SELECT id FROM webinar_email_log
                 WHERE webinar_id = ? AND email = ? AND event = 'community_access' LIMIT 1",
                [$webinarId, $email]
            );
            return (bool)$row;
        } catch (\Throwable $e) {
            return false; // im Zweifel senden
        }
    }

    private function logEvent(int $webinarId, string $email, int $webappId): void
    {
        try {
            $this->db->insert(
                "INSERT INTO webinar_email_log (webinar_id, email, event, webapp_id, sent_at)
                 VALUES (?, ?, 'community_access', ?, NOW())",
                [$webinarId, $email, $webappId]
            );
        } catch (\Throwable $e) {
            error_log('[WebinarCommunityMail] log: ' . $e->getMessage());
        }
    }

    /**
     * v1.3: KI-Transparenzhinweis dokumentieren. Einmal pro User — ein
     * zweiter Eintrag bei erneuter Anmeldung zum selben Evergreen-Workshop
     * bringt keinen zusaetzlichen Nachweis, blaeht das Audit-Log aber auf.
     * Fail-silent: der Mailversand ist bereits erfolgt und darf hier nicht
     * nachtraeglich als Fehler gelten.
     */
    private function logAiDisclosure(int $userId): void
    {
        if ($userId <= 0) return;
        try {
            $exists = $this->db->queryOne(
                "SELECT id FROM consent_log
                 WHERE user_id = ? AND consent_type = 'ai_disclosure' LIMIT 1",
                [$userId]
            );
            if ($exists) return;

            $u = $this->db->queryOne("SELECT tenant_id FROM users WHERE id = ? LIMIT 1", [$userId]);
            if (!$u) return;

            $this->db->insert(
                "INSERT INTO consent_log
                   (user_id, tenant_id, consent_type, ref_label, version, action, ip_address, user_agent, created_at)
                 VALUES (?, ?, 'ai_disclosure', 'welcome_mail', ?, 'accepted', ?, 'system/mail', NOW())",
                [$userId, (int)($u->tenant_id ?? 0), self::AI_NOTICE_VERSION, $_SERVER['REMOTE_ADDR'] ?? '']
            );
        } catch (\Throwable $e) {
            error_log('[WebinarCommunityMail] ai_disclosure: ' . $e->getMessage());
        }
    }

    private function communityName(int $webappId): string
    {
        try {
            $wa = $this->db->queryOne("SELECT name FROM webapps WHERE id = ? LIMIT 1", [$webappId]);
            $n = trim((string)($wa->name ?? ''));
            if ($n !== '') return $n;
        } catch (\Throwable $e) { /* Default unten */ }
        return 'Community';
    }

    private function host(int $webappId): string
    {
        try {
            $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ? LIMIT 1", [$webappId]);
            $sub = strtolower(trim((string)($wa->subdomain ?? '')));
            if ($sub !== '' && $sub !== 'glulando' && $sub !== 'www') return "{$sub}.glulando.de";
        } catch (\Throwable $e) { /* Default unten */ }
        return 'glulando.de';
    }

    private function firstName(string $name): string
    {
        $n = trim($name);
        if ($n === '') return 'du';
        $parts = explode(' ', $n);
        return mb_substr($parts[0], 0, 40);
    }

    // ───────────────────────────────────────────── Fallback-Mail

    /**
     * Mobil-taugliches HTML (eine Spalte, grosser Button). Bewusst
     * transaktional (kein marketing-Flag): Zugangsinformation zur gebuchten
     * Anmeldung, keine Werbung.
     */
    private function fallback(string $email, string $first, string $community, string $title, string $url, string $loginUrl, string $privacyUrl): bool
    {
        $esc = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $c = $esc($community);
        $t = $esc($title);
        $f = $esc($first);
        $u = $esc($url);
        $l = $esc($loginUrl);
        $p = $esc($privacyUrl);
        $d = self::TOKEN_DAYS;

        $subject = "Dein Community-Zugang ist da \u{2705}";

        $html = "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'>"
          . "<meta name='viewport' content='width=device-width,initial-scale=1'></head>"
          . "<body style='margin:0;padding:0;background:#f4f4f5;"
          . "font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif;'>"
          . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='padding:28px 14px;'>"
          . "<tr><td align='center'>"
          . "<table role='presentation' width='560' cellspacing='0' cellpadding='0' "
          . "style='max-width:560px;width:100%;background:#fff;border-radius:12px;overflow:hidden;'>"
          . "<tr><td style='background:#0f0f0f;padding:18px 22px;'>"
          . "<span style='color:#e8c97a;font-size:19px;font-weight:700;'>glulando</span></td></tr>"
          . "<tr><td style='padding:28px 22px;'>"
          . "<h1 style='margin:0 0 14px;font-size:21px;line-height:1.3;color:#111827;'>"
          . "Hallo {$f}, dein Zugang zur {$c} ist aktiv</h1>"
          . "<p style='margin:0 0 16px;font-size:15px;line-height:1.6;color:#475569;'>"
          . "Zu deiner Anmeldung f&uuml;r <strong>{$t}</strong> geh&ouml;rt der Zugang zur Community &mdash; "
          . "dort liegen die Zusammenfassung, deine Fragen und der Austausch mit allen anderen Teilnehmern.</p>"
          . "<p style='margin:0 0 20px;font-size:15px;line-height:1.6;color:#475569;'>"
          . "Ein Klick gen&uuml;gt &mdash; beim ersten Besuch f&uuml;hrt dich eine kurze Tour durch alles Wichtige.</p>"
          . "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:0 0 24px;'>"
          . "<tr><td style='background:#10b981;border-radius:50px;'>"
          . "<a href='{$u}' style='display:inline-block;padding:15px 32px;color:#fff;"
          . "text-decoration:none;font-weight:800;font-size:16px;'>Zur Community &rarr;</a></td></tr></table>"

          // v1.1: Die Frage, die sonst garantiert kommt — vorweg beantwortet.
          . "<div style='background:#f1f5f9;border-radius:10px;padding:16px 18px;margin:0 0 20px;'>"
          . "<p style='margin:0 0 10px;font-size:14px;font-weight:800;color:#111827;'>"
          . "So funktioniert dein Zugang</p>"
          . "<p style='margin:0 0 8px;font-size:14px;line-height:1.6;color:#475569;'>"
          . "<strong>Du brauchst kein Passwort.</strong> Der Button oben meldet dich automatisch an.</p>"
          . "<p style='margin:0 0 8px;font-size:14px;line-height:1.6;color:#475569;'>"
          . "Der Link gilt <strong>{$d} Tage ab deinem letzten Besuch</strong> und verl&auml;ngert sich "
          . "jedes Mal, wenn du reinschaust. Speichere die Mail am besten &mdash; sie ist dein Schl&uuml;ssel.</p>"
          . "<p style='margin:0;font-size:14px;line-height:1.6;color:#475569;'>"
          . "Du h&auml;ttest lieber ein festes Passwort? W&auml;hle auf der "
          . "<a href='{$l}' style='color:#1a8c63;'>Login-Seite</a> &bdquo;Passwort vergessen&ldquo; und gib "
          . "genau diese E-Mail-Adresse ein.</p>"
          . "</div>"

          . "<p style='margin:0 0 8px;font-size:13px;color:#64748b;'>"
          . "Falls der Button nicht funktioniert:</p>"
          . "<div style='background:#f8fafc;border-radius:8px;padding:12px 14px;margin:0 0 18px;word-break:break-all;'>"
          . "<a href='{$u}' style='font-size:13px;color:#1a8c63;text-decoration:none;'>{$u}</a></div>"
          . "<p style='margin:0 0 16px;font-size:13px;color:#94a3b8;'>"
          . "Dieser Link ist pers&ouml;nlich &mdash; bitte nicht weitergeben, er &ouml;ffnet deinen Zugang.</p>"

          // v1.3: Transparenzhinweis nach Art. 50 EU AI Act. Bewusst am Ende
          // und in Fussnoten-Groesse: Pflichtinformation, kein Verkaufsargument.
          . "<div style='border-top:1px solid #e2e8f0;padding-top:14px;'>"
          . "<p style='margin:0;font-size:12px;line-height:1.6;color:#94a3b8;'>"
          . "<strong style='color:#64748b;'>Hinweis zu KI-Systemen (Art.&nbsp;50 EU AI Act):</strong> "
          . "In der {$c} kommen KI-gest&uuml;tzte Funktionen zum Einsatz &mdash; etwa Assistenten im Chat, "
          . "Empfehlungen und teilweise automatisch erstellte Inhalte. Solche Inhalte sind als KI-generiert "
          . "gekennzeichnet. Alle Details findest du in der "
          . "<a href='{$p}' style='color:#1a8c63;'>Datenschutzerkl&auml;rung</a>.</p>"
          . "</div>"

          . "</td></tr></table></td></tr></table></body></html>";

        try {
            return $this->mail->send($email, $first, $subject, $html);
        } catch (\Throwable $e) {
            error_log('[WebinarCommunityMail] send: ' . $e->getMessage());
            return false;
        }
    }
}
