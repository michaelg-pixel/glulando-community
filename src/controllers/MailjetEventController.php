<?php
/**
 * glulando.de — MailjetEventController v1.2 (22.11.2026)
 *
 * Empfaengt die Event-Webhooks von Mailjet und pflegt daraus die Sperrliste.
 *
 *   POST /api/webhooks/mailjet?secret=…
 *
 * EINRICHTUNG bei Mailjet (Account Settings -> Event Notifications):
 * diese URL fuer die Events "bounce", "blocked", "spam" und "unsub"
 * eintragen — seit v1.1 zusaetzlich "open". Mailjet sendet einzelne Objekte
 * ODER — bei aktivierter Gruppierung — ein Array davon. Beides wird hier
 * verarbeitet.
 *
 * v1.2: Bounce, Beschwerde und Abmeldung werden zusaetzlich in
 *   contacts.status gespiegelt (bounced / complained / unsubscribed).
 *   Grund: Die Sperrliste verhindert den naechsten Versand, aber die
 *   automatische Aufwaermung des Autoresponders (ArWarmupService::health)
 *   misst Bounce- und Beschwerdequote an contacts.status. Ohne diese
 *   Spiegelung bliebe die Quote immer 0 — die Bremse wuerde bei einer
 *   schlechten Liste nie ausloesen. Nur pending/confirmed werden geaendert;
 *   ein bereits abgemeldeter oder gesperrter Kontakt wird nie "wiederbelebt".
 *
 * v1.1: + Oeffnungen der Lead-Mail-Kampagnen (wlc_recipients.opens).
 *   Nur dafuer gedacht, die bedingten Nachfass-Schritte (only_if = no_open)
 *   zu steuern. Bewusst KEIN Einfluss auf Sperrliste oder Versandrecht.
 *
 *   Warum die Zahl mit Vorsicht zu geniessen ist: der Zaehlpixel ist kein
 *   verlaesslicher Messwert mehr. Apple Mail Privacy Protection laedt Bilder
 *   vorab und meldet eine Oeffnung, ohne dass jemand die Mail gesehen hat;
 *   Clients mit blockierten Bildern (Outlook per Voreinstellung) melden gar
 *   nichts, obwohl gelesen wurde. Deshalb steuert die Zahl ausschliesslich
 *   einen Nachfass mit anderem Betreff — niemals einen Ausschluss.
 *
 *   Zuordnung ueber die E-Mail-Adresse, nicht ueber eine CustomID: MailService
 *   setzt keine. Eine CustomID nachzuruesten hiesse, die zentrale Versand-
 *   methode der gesamten Plattform anzufassen — dafuer ist der Gewinn zu
 *   klein. Preis: oeffnet jemand eine ANDERE Mail von glulando, waehrend er
 *   in einer Kampagne laeuft, zaehlt das hier mit. Folge waere hoechstens
 *   eine nicht gesendete Nachfass-Mail. Vertretbar.
 *
 * ABSICHERUNG: Mailjet signiert Event-Webhooks nicht. Deshalb ein Secret in
 * der URL (MAILJET_WEBHOOK_SECRET in .env), verglichen mit hash_equals.
 * Ohne gesetztes Secret wird der Endpunkt bewusst NICHT offen betrieben,
 * sondern verweigert — ein offener Endpunkt liesse jeden fremde Adressen
 * sperren.
 *
 * ANTWORT IMMER 200: Mailjet wiederholt bei Fehlerstatus und deaktiviert den
 * Webhook nach anhaltenden Problemen. Ein einzelnes unverstandenes Event darf
 * das nicht ausloesen — Fehler landen im Log, nicht im Statuscode.
 *
 * WARUM SOFT BOUNCES NICHT SPERREN: Ein Soft Bounce heisst "Postfach voll"
 * oder "Server gerade nicht erreichbar". Die Adresse lebt. Wer darauf sperrt,
 * verliert echte Empfaenger. Gesperrt wird nur bei hard, blocked, spam, unsub.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Services\MailSuppressionService;

class MailjetEventController
{
    public function webhook(array $params = []): void
    {
        $expected = $_ENV['MAILJET_WEBHOOK_SECRET'] ?? getenv('MAILJET_WEBHOOK_SECRET') ?? '';
        $given = (string)($_GET['secret'] ?? '');
        if (!$expected || !hash_equals((string)$expected, $given)) {
            error_log('[MailjetEvent] Abgewiesen (Secret fehlt oder falsch)');
            $this->ok(['ignored' => true]);
            return;
        }

        $raw = (string)file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (!is_array($data)) { $this->ok(['events' => 0]); return; }

        // Einzel-Event oder Array von Events.
        $events = isset($data['event']) ? [$data] : $data;

        $handled = 0;
        foreach ($events as $ev) {
            if (!is_array($ev)) continue;
            if ($this->handleEvent($ev)) $handled++;
        }

        $this->ok(['events' => count($events), 'suppressed' => $handled]);
    }

    /** @return bool true, wenn eine Sperre gesetzt wurde */
    private function handleEvent(array $ev): bool
    {
        $type  = strtolower(trim((string)($ev['event'] ?? '')));
        $email = strtolower(trim((string)($ev['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) return false;

        $reason = null;
        $detail = null;

        switch ($type) {
            case 'bounce':
                // Nur HARTE Bounces sperren. Mailjet liefert hard_bounce=true
                // bzw. bei aelteren Payloads error_related_to='recipient'.
                $isHard = !empty($ev['hard_bounce'])
                    || (($ev['error_related_to'] ?? '') === 'recipient'
                        && in_array((string)($ev['error'] ?? ''), ['user unknown', 'domain error'], true));
                if (!$isHard) {
                    // Soft Bounce: Postfach voll o.ae. — Adresse lebt, nicht sperren.
                    return false;
                }
                $reason = 'hard_bounce';
                $detail = trim((string)($ev['error'] ?? '') . ' ' . (string)($ev['comment'] ?? ''));
                break;

            case 'blocked':
                $reason = 'blocked';
                $detail = trim((string)($ev['error'] ?? '') . ' ' . (string)($ev['comment'] ?? ''));
                break;

            case 'spam':
                // Beschwerde: Adresse lebt, aber der Mensch will keine Werbung.
                // -> scope 'marketing' (siehe MailSuppressionService).
                $reason = 'spam';
                $detail = (string)($ev['source'] ?? 'complaint');
                break;

            case 'unsub':
                $reason = 'unsub';
                $detail = (string)($ev['mj_list_id'] ?? '');
                break;

            case 'open':
                // v1.1: nur Zaehlung fuer die bedingten Nachfass-Schritte.
                // Keine Sperre, daher false als Rueckgabe.
                $this->trackOpen($email);
                return false;

            default:
                // sent / click interessieren hier nicht. Klicks werden ueber
                // den eigenen Redirect (/wlc/go) gezaehlt — verlaesslicher
                // als Mailjets Link-Umschreibung und ohne Doppelzaehlung.
                return false;
        }

        $ok = MailSuppressionService::suppress(
            $email,
            $reason,
            $detail !== '' ? $detail : null,
            null,
            'mailjet'
        );

        if ($ok) {
            error_log("[MailjetEvent] {$type} -> gesperrt: {$email}");
            $this->markMemberUnreachable($email, $reason);
            $this->markContacts($email, $reason);
        }
        return $ok;
    }

    /**
     * Oeffnung auf laufende Lead-Mail-Empfaenger buchen.
     *
     * Nur Empfaenger, an die tatsaechlich schon etwas rausging
     * (last_sent_at IS NOT NULL) — sonst wuerde eine Oeffnung aus einem
     * anderen Zusammenhang eine Sequenz beeinflussen, die noch gar nicht
     * begonnen hat.
     *
     * Fail-silent: dieser Webhook darf niemals wegen einer Nebensache
     * abbrechen. Mailjet wuerde ihn bei Fehlern irgendwann abschalten — und
     * damit auch die Bounce-Verarbeitung, die wirklich wichtig ist.
     */
    private function trackOpen(string $email): void
    {
        try {
            Database::getInstance()->execute(
                "UPDATE wlc_recipients
                 SET opens = opens + 1, last_open_at = UTC_TIMESTAMP()
                 WHERE email = ?
                   AND status IN ('pending','done')
                   AND last_sent_at IS NOT NULL",
                [$email]
            );
        } catch (\Throwable $e) {
            error_log('[MailjetEvent] trackOpen: ' . $e->getMessage());
        }
    }

    /**
     * Bei toter Adresse (hard bounce/blocked) den Newsletter-Haken am Member
     * zuruecknehmen, damit auch Pfade ausserhalb von MailService nichts mehr
     * versuchen. Fail-silent — reine Zusatzhygiene.
     */
    private function markMemberUnreachable(string $email, string $reason): void
    {
        if (!in_array($reason, ['hard_bounce', 'blocked'], true)) return;
        try {
            Database::getInstance()->execute(
                "UPDATE webinar_registrations SET newsletter_optin = 0 WHERE email = ? AND newsletter_optin = 1",
                [$email]
            );
        } catch (\Throwable $e) {
            error_log('[MailjetEvent] markMemberUnreachable: ' . $e->getMessage());
        }
    }

    /**
     * v1.2: Ereignis in contacts.status spiegeln (Autoresponder).
     *
     * Nur pending/confirmed werden geaendert. Ein Kontakt, der schon
     * abgemeldet, gebounced oder beschwerdefuehrend ist, behaelt seinen
     * Status — die Reihenfolge der Webhooks ist nicht garantiert, und eine
     * spaete Abmeldung darf einen Bounce nicht ueberschreiben.
     *
     * Fail-silent aus demselben Grund wie trackOpen().
     */
    private function markContacts(string $email, string $reason): void
    {
        $status = match ($reason) {
            'hard_bounce', 'blocked' => 'bounced',
            'spam'                   => 'complained',
            'unsub'                  => 'unsubscribed',
            default                  => null,
        };
        if ($status === null) return;

        try {
            Database::getInstance()->execute(
                "UPDATE contacts SET status = ?
                  WHERE email = ? AND status IN ('pending','confirmed')",
                [$status, $email]
            );
        } catch (\Throwable $e) {
            error_log('[MailjetEvent] markContacts: ' . $e->getMessage());
        }
    }

    /** Mailjet erwartet 200 — sonst Wiederholung und irgendwann Abschaltung. */
    private function ok(array $data): void
    {
        http_response_code(200);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['success' => true] + $data);
        exit;
    }
}
