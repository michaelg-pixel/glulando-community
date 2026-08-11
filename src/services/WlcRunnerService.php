<?php
/**
 * glulando.de — WlcRunnerService v1.0 (11.08.2026)
 *
 * Minuetlicher Runner der Workshop-Lead-Kampagnen (kalte Listen -> Webinar).
 *
 * DER WICHTIGSTE TEIL IST DER STOPP, nicht der Versand: Vor jedem Durchgang
 * wird die Empfaengerliste gegen webinar_registrations abgeglichen. Wer sich
 * angemeldet hat, faellt sofort aus der Sequenz. Ab da uebernimmt der
 * Workshop-Funnel (wsf_*) — Erinnerung, Raum, Community, Verkauf. Ohne diesen
 * Abgleich bekaeme ein Teilnehmer parallel zwei Automatismen, einer davon mit
 * "Du warst noch nicht dabei"-Texten. Genau das kann Mailjet nicht leisten.
 *
 * ZEITBASIS: MySQL laeuft UTC (UTC_TIMESTAMP / gmdate). Das Versandfenster
 * wird dagegen in Europe/Berlin geprueft — 9 bis 20 Uhr meint Ortszeit des
 * Empfaengers, nicht UTC. Deshalb explizit ueber DateTimeZone statt ueber die
 * PHP-Standardzone: im Cron-Kontext ist die nicht garantiert gesetzt.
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
                "SELECT c.id, c.webapp_id, c.webinar_id, c.steps, c.send_from_hour,
                        c.send_to_hour, c.hourly_limit, w.slug, w.title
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

            $stats['converted'] += $this->markRegistered($cid, (int)$c->webinar_id);

            $steps = $this->decodeSteps($c->steps);
            if (empty($steps)) { continue; }

            if (!$this->inWindow((int)$c->send_from_hour, (int)$c->send_to_hour)) {
                $this->closeIfEmpty($cid);
                continue;
            }

            $budget = max(1, min(self::MAX_PER_RUN, (int)ceil(((int)$c->hourly_limit ?: 120) / 60)));
            $due = $this->db->query(
                "SELECT id, email, name, token, step, attempts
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

    // ─────────────────────────────────────────── Anmelde-Stopp

    /**
     * Wer sich fuer das Webinar angemeldet hat, verlaesst die Sequenz.
     * Auch bereits durchgelaufene Empfaenger ('done') werden markiert — nicht
     * um etwas zu stoppen, sondern damit die Kampagnen-Statistik zeigt, was
     * sie tatsaechlich gebracht hat.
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

        try {
            // marketing = true: kalte Liste ist Werbung. MailService prueft
            // damit Sperrliste UND Abmeldung und haengt den Pflicht-Footer an.
            $ok = $mail->send((string)$r->email, $name, $subject, $html, '', true);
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
     * @param array<int,array{offset_hours:int}> $steps
     */
    private function advance(int $rid, int $idx, array $steps): void
    {
        $next = $idx + 1;
        if (!isset($steps[$next])) {
            $this->db->execute(
                "UPDATE wlc_recipients
                 SET step = ?, status = 'done', next_send_at = NULL,
                     last_sent_at = UTC_TIMESTAMP(), attempts = 0, error = NULL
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

    /** @return array<int,array{offset_hours:int,subject:string,html:string}> */
    private function decodeSteps($raw): array
    {
        if (is_array($raw)) return array_values($raw);
        if (!is_string($raw) || $raw === '') return [];
        $d = json_decode($raw, true);
        return is_array($d) ? array_values($d) : [];
    }
}
