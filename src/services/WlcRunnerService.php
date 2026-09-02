<?php
/**
 * glulando.de — WlcRunnerService v1.3 (02.09.2026)
 *
 * Minuetlicher Runner der Workshop-Lead-Kampagnen (kalte Listen -> Webinar).
 *
 * DER WICHTIGSTE TEIL IST DER STOPP, nicht der Versand: Vor jedem Durchgang
 * wird die Empfaengerliste gegen webinar_registrations abgeglichen. Wer sich
 * angemeldet hat, faellt sofort aus der Sequenz. Ab da uebernimmt der
 * Workshop-Funnel (wsf_*) — Erinnerung, Raum, Community, Verkauf. Ohne diesen
 * Abgleich bekaeme ein Teilnehmer parallel zwei Automatismen, einer davon mit
 * "Du warst noch nicht dabei"-Texten.
 *
 * v1.3: + EXPLIZITER TEXTTEIL (MailTextService).
 *   Bisher wurde send() ohne $textBody aufgerufen. MailService bildet den
 *   text/plain-Teil dann per strip_tags() — der Ankertext bleibt, die URL
 *   faellt weg. Wer die Mail im Textmodus liest, sah "Hier kannst du dir
 *   ansehen, wie das aufgebaut ist" OHNE Link. Genau diese Rueckmeldung kam
 *   am 01.09.2026 zur Kampagne "Lifestyle Rebell": "kein link gefunden".
 *   Bei einer Kampagne, deren einziger Zweck der Klick ist, ist das ein
 *   Totalausfall — nicht fuer die ganze Liste, aber fuer jeden, dessen
 *   Client den Textteil anzeigt.
 *   Jetzt wird der Textteil hier gebaut und uebergeben. Der Pflicht-Footer
 *   (Abmeldelink, Impressum) muss mit: MailService haengt ihn nur an das
 *   HTML an, ein selbst gelieferter Textteil kennt ihn nicht.
 *
 * v1.2: + stop_on_register (Spalte in wlc_campaigns, Standard 1).
 *   Der Anmelde-Stopp ist fuer EINLADUNGS-Kampagnen gedacht. Es gibt aber den
 *   umgekehrten Fall: eine Kampagne, die sich gezielt an Leute richtet, die
 *   das Webinar bereits gesehen haben — etwa ein Angebot im Nachgang. Fuer die
 *   ist der Abgleich toedlich: Jeder Empfaenger steht in
 *   webinar_registrations und wird beim ersten Durchgang auf 'converted'
 *   gesetzt, bevor eine einzige Mail rausgeht.
 *   stop_on_register = 0 schaltet den Abgleich fuer genau diese Kampagne ab.
 *   Standard bleibt 1, bestehende Einladungs-Kampagnen aendern sich nicht.
 *
 * v1.1: + bedingte Schritte (`only_if`).
 *   always   — immer senden
 *   no_open  — nur, wenn keine Oeffnung registriert wurde (opens = 0)
 *   no_click — nur, wenn nie geklickt wurde (clicks = 0)
 *   Trifft die Bedingung nicht zu, wird der Schritt UEBERSPRUNGEN und der
 *   Empfaenger ruecht sofort auf den naechsten vor — er faellt also nicht aus
 *   der Sequenz, er bekommt nur diese eine Mail nicht.
 *
 * WIE VERLAESSLICH SIND DIE SIGNALE:
 *   clicks — kommt aus dem eigenen Redirect (/wlc/go). Verlaesslich.
 *   opens  — kommt aus dem Mailjet-Webhook (Zaehlpixel). Systematisch
 *            verzerrt: Apple Mail Privacy Protection laedt Bilder vorab und
 *            meldet eine Oeffnung, auch wenn niemand die Mail gelesen hat;
 *            umgekehrt melden Clients mit blockierten Bildern (Outlook per
 *            Voreinstellung) nichts, obwohl gelesen wurde. "Keine Oeffnung"
 *            heisst also NICHT "nicht gelesen". Deshalb steuert no_open nur
 *            einen Nachfass mit anderem Betreff — nie einen Ausschluss.
 *            ZUSAETZLICH: Laeuft Werbung ueber ein eigenes Mailjet-Unterkonto
 *            (MailService v3.4), braucht auch DIESES Konto einen eigenen
 *            Webhook — sonst bleibt opens dauerhaft bei 0.
 *
 * ZEITBASIS: MySQL laeuft UTC (UTC_TIMESTAMP / gmdate). Das Versandfenster
 * wird dagegen in Europe/Berlin geprueft — 9 bis 20 Uhr meint Ortszeit des
 * Empfaengers. Explizit ueber DateTimeZone, weil im Cron-Kontext die
 * PHP-Standardzone nicht garantiert gesetzt ist.
 *
 * DROSSELUNG: hourly_limit wird auf ein Minutenbudget heruntergerechnet. Ein
 * Schwall an eine kalte Liste ist der schnellste Weg in die Spam-Ordner von
 * GMX/Web.de und beschaedigt auch die transaktionalen Mails der Plattform.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WlcRunnerService
{
    /** Harte Obergrenze je Minute, unabhaengig von hourly_limit. */
    private const MAX_PER_RUN = 200;
    private const MAX_ATTEMPTS = 3;
    /** Fehlversuch -> erneut probieren nach X Stunden. */
    private const RETRY_HOURS = 3;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** @return array{campaigns:int,sent:int,converted:int,skipped:int,failed:int} */
    public function processDue(): array
    {
        $stats = ['campaigns' => 0, 'sent' => 0, 'converted' => 0, 'skipped' => 0, 'failed' => 0];

        try {
            $camps = $this->db->query(
                "SELECT c.id, c.webapp_id, c.webinar_id, c.stop_on_register, c.steps,
                        c.send_from_hour, c.send_to_hour, c.hourly_limit, w.slug, w.title
                 FROM wlc_campaigns c
                 JOIN webinars w ON w.id = c.webinar_id
                 WHERE c.status = 'running'
                 LIMIT 50"
            );
        } catch (\Throwable $e) {
            error_log('[WlcRunner] Kampagnen: ' . $e->getMessage());
            return $stats;
        }
        if (empty($camps)) return $stats;

        $mail = new MailService();

        foreach ($camps as $c) {
            $stats['campaigns']++;
            $cid = (int)$c->id;

            // Fehlt die Spalte (Migration noch nicht durch), gilt der Stopp —
            // das ist das Verhalten, auf das alle bestehenden Kampagnen bauen.
            if ((int)($c->stop_on_register ?? 1) === 1) {
                $stats['converted'] += $this->markRegistered($cid, (int)$c->webinar_id);
            }

            $steps = $this->decodeSteps($c->steps);
            if (empty($steps)) { continue; }

            if (!$this->inWindow((int)$c->send_from_hour, (int)$c->send_to_hour)) {
                $this->closeIfEmpty($cid);
                continue;
            }

            $budget = max(1, min(self::MAX_PER_RUN, (int)ceil(((int)$c->hourly_limit ?: 120) / 60)));
            $due = $this->db->query(
                "SELECT id, email, name, token, step, attempts, clicks, opens
                 FROM wlc_recipients
                 WHERE campaign_id = ? AND status = 'pending' AND next_send_at <= UTC_TIMESTAMP()
                 ORDER BY next_send_at ASC
                 LIMIT {$budget}",
                [$cid]
            );
            if (empty($due)) { $this->closeIfEmpty($cid); continue; }

            $host   = $this->host((int)$c->webapp_id);
            $ctaUrl = 'https://' . $host . '/wlc/go?t=';

            foreach ($due as $r) {
                $idx = (int)$r->step;
                if (!isset($steps[$idx])) { $this->finish((int)$r->id, 'done'); continue; }

                // Bedingter Schritt: Bedingung nicht erfuellt -> nicht senden,
                // aber sofort auf den naechsten Schritt vorruecken. Der
                // Empfaenger verlaesst die Sequenz dadurch NICHT.
                if (!$this->conditionMet($steps[$idx], $r)) {
                    $this->advance((int)$r->id, $idx, $steps, true);
                    $stats['skipped']++;
                    continue;
                }

                $res = $this->sendOne($mail, $steps[$idx], $r, (string)$c->title, $ctaUrl);

                if ($res === true) {
                    $this->advance((int)$r->id, $idx, $steps);
                    $this->bump($cid, 'sent_count');
                    $stats['sent']++;
                } elseif ($res === 'blocked') {
                    // Sperrliste/Abmeldung — erneutes Senden waere sinnlos.
                    $this->finish((int)$r->id, 'stopped', 'gesperrt oder abgemeldet');
                    $stats['skipped']++;
                } else {
                    $final = ((int)$r->attempts + 1) >= self::MAX_ATTEMPTS;
                    if ($final) {
                        $this->finish((int)$r->id, 'failed', (string)$res);
                        $this->bump($cid, 'failed_count');
                        $stats['failed']++;
                    } else {
                        $this->db->execute(
                            "UPDATE wlc_recipients
                             SET attempts = attempts + 1, error = ?,
                                 next_send_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? HOUR)
                             WHERE id = ?",
                            [mb_substr((string)$res, 0, 240), self::RETRY_HOURS, (int)$r->id]
                        );
                    }
                }
            }
            $this->closeIfEmpty($cid);
        }
        return $stats;
    }

    /**
     * Bedingung eines Schritts pruefen.
     * Unbekannte Werte gelten als 'always' — ein Tippfehler in der Config
     * darf keine Mail still verschlucken.
     *
     * @param array{only_if?:string} $step
     */
    private function conditionMet(array $step, object $r): bool
    {
        $cond = (string)($step['only_if'] ?? 'always');
        if ($cond === 'no_open')  return (int)($r->opens ?? 0) === 0;
        if ($cond === 'no_click') return (int)($r->clicks ?? 0) === 0;
        return true;
    }

    // ─────────────────────────────────────────── Anmelde-Stopp

    /**
     * Wer sich fuer das Webinar angemeldet hat, verlaesst die Sequenz.
     * Auch bereits durchgelaufene Empfaenger ('done') werden markiert — nicht
     * um etwas zu stoppen, sondern damit die Kampagnen-Statistik zeigt, was
     * sie tatsaechlich gebracht hat.
     *
     * Wird nur aufgerufen, wenn die Kampagne stop_on_register = 1 hat.
     */
    private function markRegistered(int $campaignId, int $webinarId): int
    {
        try {
            $n = $this->db->execute(
                "UPDATE wlc_recipients r
                 JOIN webinar_registrations wr
                   ON wr.webinar_id = ? AND LOWER(TRIM(wr.email)) = r.email
                 SET r.status = 'converted', r.converted_at = UTC_TIMESTAMP(), r.next_send_at = NULL
                 WHERE r.campaign_id = ? AND r.status IN ('pending','done')",
                [$webinarId, $campaignId]
            );
        } catch (\Throwable $e) {
            error_log('[WlcRunner] markRegistered: ' . $e->getMessage());
            return 0;
        }
        if ($n > 0) {
            $this->db->execute(
                "UPDATE wlc_campaigns SET converted_count = converted_count + ? WHERE id = ?",
                [$n, $campaignId]
            );
        }
        return (int)$n;
    }

    // ──────────────────────────────────────────────── Versand

    /**
     * @param array{subject:string,html:string} $step
     * @return true|'blocked'|string  true = versendet, sonst Fehlertext
     */
    private function sendOne(MailService $mail, array $step, object $r, string $title, string $ctaBase)
    {
        $name    = trim((string)($r->name ?? ''));
        $vars    = [
            '{{name}}'    => $name !== '' ? $this->firstName($name) : 'Du',
            '{{titel}}'   => $title,
            '{{cta_url}}' => $ctaBase . urlencode((string)$r->token),
        ];
        $subject = strtr((string)($step['subject'] ?? ''), $vars);
        $html    = strtr((string)($step['html'] ?? ''), $vars);
        if ($subject === '' || $html === '') return 'Schritt ohne Betreff oder Inhalt';

        // v1.3: Textteil selbst bauen. Ohne diesen Schritt bildet MailService
        // ihn per strip_tags() und der Empfaenger im Textmodus bekommt eine
        // Mail ohne einen einzigen anklickbaren Link.
        // Ein eigener Textteil traegt seinen Pflicht-Footer selbst — der
        // Footer von MailService landet nur im HTML.
        $text = '';
        try {
            $text = MailTextService::build($html, UnsubscribeService::makeUrl((string)$r->email));
        } catch (\Throwable $e) {
            // Faellt der Textbau aus, lieber die bisherige Notloesung von
            // MailService als gar keine Mail.
            error_log('[WlcRunner] Textteil: ' . $e->getMessage());
            $text = '';
        }

        try {
            // marketing = true: kalte Liste ist Werbung. MailService prueft
            // damit Sperrliste UND Abmeldung und haengt den Pflicht-Footer an.
            $ok = $mail->send((string)$r->email, $name, $subject, $html, $text, true);
        } catch (\Throwable $e) {
            return mb_substr($e->getMessage(), 0, 240);
        }
        if ($ok) return true;

        // send() liefert false sowohl bei Sperre als auch bei API-Fehler.
        // Unterscheiden, sonst wird eine gesperrte Adresse dreimal probiert.
        return $this->isBlocked((string)$r->email) ? 'blocked' : 'Mailversand fehlgeschlagen';
    }

    private function isBlocked(string $email): bool
    {
        try {
            $row = $this->db->queryOne(
                "SELECT 1 AS x FROM mail_suppression WHERE LOWER(TRIM(email)) = ? LIMIT 1", [$email]
            );
            if ($row) return true;
            $row = $this->db->queryOne(
                "SELECT 1 AS x FROM email_unsubscribes WHERE LOWER(TRIM(email)) = ? LIMIT 1", [$email]
            );
            return (bool)$row;
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ──────────────────────────────────────────────── Zustand

    /**
     * Naechster Schritt. Der Abstand wird als DIFFERENZ zum vorherigen Offset
     * gerechnet, nicht absolut ab Import: bei einem Versand ausserhalb des
     * Versandfensters (oder nach Cron-Ausfall) wuerden sonst mehrere Mails
     * direkt hintereinander faellig.
     *
     * $skipped = true: der Schritt wurde nur uebersprungen, nichts versendet.
     * Dann darf last_sent_at nicht gesetzt werden — sonst sieht die Statistik
     * einen Versand, den es nie gab. Der naechste Schritt wird zudem sofort
     * faellig, damit ein uebersprungener Nachfass keine Wartezeit erzeugt.
     *
     * @param array<int,array{offset_hours:int}> $steps
     */
    private function advance(int $rid, int $idx, array $steps, bool $skipped = false): void
    {
        $next = $idx + 1;
        if (!isset($steps[$next])) {
            $this->db->execute(
                "UPDATE wlc_recipients
                 SET step = ?, status = 'done', next_send_at = NULL, attempts = 0, error = NULL,
                     last_sent_at = CASE WHEN ? = 1 THEN last_sent_at ELSE UTC_TIMESTAMP() END
                 WHERE id = ?",
                [$next, $skipped ? 1 : 0, $rid]
            );
            return;
        }

        if ($skipped) {
            // Uebersprungen: der naechste Schritt wird sofort geprueft. Sein
            // eigener Offset ist bereits vergangen, sonst waere dieser hier
            // nicht faellig gewesen.
            $this->db->execute(
                "UPDATE wlc_recipients
                 SET step = ?, attempts = 0, error = NULL, next_send_at = UTC_TIMESTAMP()
                 WHERE id = ?",
                [$next, $rid]
            );
            return;
        }

        $gap = (int)($steps[$next]['offset_hours'] ?? 48) - (int)($steps[$idx]['offset_hours'] ?? 0);
        if ($gap < 1) $gap = 1;

        $this->db->execute(
            "UPDATE wlc_recipients
             SET step = ?, last_sent_at = UTC_TIMESTAMP(), attempts = 0, error = NULL,
                 next_send_at = DATE_ADD(UTC_TIMESTAMP(), INTERVAL ? HOUR)
             WHERE id = ?",
            [$next, $gap, $rid]
        );
    }

    private function finish(int $rid, string $status, ?string $err = null): void
    {
        try {
            $this->db->execute(
                "UPDATE wlc_recipients SET status = ?, next_send_at = NULL, error = ? WHERE id = ?",
                [$status, $err !== null ? mb_substr($err, 0, 240) : null, $rid]
            );
        } catch (\Throwable $e) {
            error_log('[WlcRunner] finish: ' . $e->getMessage());
        }
    }

    private function bump(int $campaignId, string $col): void
    {
        if (!in_array($col, ['sent_count', 'failed_count'], true)) return;
        try {
            $this->db->execute("UPDATE wlc_campaigns SET {$col} = {$col} + 1 WHERE id = ?", [$campaignId]);
        } catch (\Throwable $e) {
            error_log('[WlcRunner] bump: ' . $e->getMessage());
        }
    }

    /** Kampagne beenden, sobald niemand mehr offen ist. */
    private function closeIfEmpty(int $campaignId): void
    {
        try {
            $row = $this->db->queryOne(
                "SELECT COUNT(*) AS n FROM wlc_recipients WHERE campaign_id = ? AND status = 'pending'",
                [$campaignId]
            );
            if ($row && (int)$row->n === 0) {
                $this->db->execute("UPDATE wlc_campaigns SET status = 'done' WHERE id = ? AND status = 'running'",
                    [$campaignId]);
            }
        } catch (\Throwable $e) {
            error_log('[WlcRunner] closeIfEmpty: ' . $e->getMessage());
        }
    }

    // ──────────────────────────────────────────────── Helpers

    /** Versandfenster in Europe/Berlin. from == to -> kein Fenster, immer offen. */
    private function inWindow(int $from, int $to): bool
    {
        if ($from === $to) return true;
        try {
            $h = (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('G');
        } catch (\Throwable $e) {
            return true;
        }
        $from = max(0, min(23, $from));
        $to   = max(0, min(23, $to));
        return $from < $to ? ($h >= $from && $h < $to) : ($h >= $from || $h < $to);
    }

    private function firstName(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name)) ?: [];
        $first = trim((string)($parts[0] ?? ''));
        return $first !== '' ? mb_substr($first, 0, 60) : 'Du';
    }

    private function host(int $webappId): string
    {
        try {
            $wa = $this->db->queryOne("SELECT subdomain FROM webapps WHERE id = ?", [$webappId]);
        } catch (\Throwable $e) {
            return 'glulando.de';
        }
        $sub = strtolower(trim((string)($wa->subdomain ?? '')));
        return ($sub === '' || $sub === 'glulando' || $sub === 'www') ? 'glulando.de' : "{$sub}.glulando.de";
    }

    /** @return array<int,array{offset_hours:int,only_if:string,subject:string,html:string}> */
    private function decodeSteps($raw): array
    {
        if (is_array($raw)) return array_values($raw);
        if (!is_string($raw) || $raw === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? array_values($d) : [];
    }
}
