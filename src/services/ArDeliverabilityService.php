<?php
/**
 * ArDeliverabilityService v1.0 (27.08.2026)
 *
 * Zustellkennzahlen fuer den Bereich "Zustellbarkeit".
 *
 * WARUM NEU: die Quoten wurden bisher als bounced/consent-Kontakte
 * gerechnet. Das ist eine Lebenszeit-Quote der LISTE: sie kann nur
 * steigen und nie fallen. Nach einem Jahr steht dort Rot, obwohl der
 * laufende Versand sauber ist — und der Kunde kann nichts dagegen tun.
 * Anbieter messen anders: Rueckmeldungen geteilt durch die im selben
 * Zeitraum GESENDETEN Mails. Genau das macht diese Klasse.
 *
 * QUELLE DER RUECKMELDUNGEN ist mail_suppression.created_at und nicht
 * contacts.updated_at: ein Kontakt wird aus vielen Gruenden angefasst,
 * das Datum wandert dabei mit. Die Sperrzeile entsteht dagegen genau
 * einmal, im Moment des Ereignisses.
 *
 * COLLATION: contacts.email ist utf8mb4_unicode_ci, mail_suppression.email
 * ist utf8mb4_general_ci. Ein JOIN ohne COLLATE wirft
 * "Illegal mix of collations" — jede Abfrage hier setzt es deshalb
 * ausdruecklich.
 *
 * Fail-silent: jede Methode liefert im Fehlerfall neutrale Werte, nie
 * eine Ausnahme. Die Seite darf an einer Kennzahl nicht scheitern.
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class ArDeliverabilityService
{
    /** Messfenster der angezeigten Quoten in Tagen. */
    public const WINDOW_DAYS = 30;

    /** Laenge des Verlaufs in Tagen. */
    public const HISTORY_DAYS = 14;

    /** Unter so vielen gesendeten Mails im Fenster ist jede Quote Zufall. */
    public const MIN_SENDS = 100;

    /** Als Unzustellbarkeit gewertete Sperrgruende. */
    private const BOUNCE_REASONS = "'hard_bounce','blocked','invalid'";

    /**
     * Rollierende Quote ueber $days Tage.
     *
     * bounce/complaint sind null, solange zu wenig gesendet wurde —
     * die Oberflaeche unterscheidet dadurch "noch keine Daten" von
     * "null Prozent".
     */
    public static function window(int $webappId, int $days = self::WINDOW_DAYS): array
    {
        $days = max(1, min(365, $days));
        $out = [
            'days'       => $days,
            'sent'       => 0,
            'bounced'    => 0,
            'complained' => 0,
            'bounce'     => null,
            'complaint'  => null,
            'measurable' => false,
            'min_sends'  => self::MIN_SENDS,
        ];
        if ($webappId <= 0) return $out;

        try {
            $db = Database::getInstance();

            // INTERVAL vertraegt keinen Platzhalter — Wert ist oben begrenzt.
            $s = $db->queryOne(
                "SELECT COUNT(*) AS c FROM ar_mail_sends
                  WHERE webapp_id = ? AND sent_at > (UTC_TIMESTAMP() - INTERVAL {$days} DAY)",
                [$webappId]
            );
            $out['sent'] = $s ? (int)$s->c : 0;

            $r = $db->queryOne(
                "SELECT SUM(s.reason IN (" . self::BOUNCE_REASONS . ")) AS b,
                        SUM(s.reason = 'spam')                          AS k
                   FROM mail_suppression s
                   JOIN contacts c ON c.email = s.email COLLATE utf8mb4_unicode_ci
                  WHERE c.webapp_id = ?
                    AND s.created_at > (UTC_TIMESTAMP() - INTERVAL {$days} DAY)",
                [$webappId]
            );
            $out['bounced']    = $r ? (int)($r->b ?? 0) : 0;
            $out['complained'] = $r ? (int)($r->k ?? 0) : 0;

            if ($out['sent'] >= self::MIN_SENDS) {
                $out['measurable'] = true;
                $out['bounce']     = round($out['bounced'] / $out['sent'] * 100, 2);
                $out['complaint']  = round($out['complained'] / $out['sent'] * 100, 2);
            }
        } catch (\Throwable $e) {
            error_log('[ArDeliv] window: ' . $e->getMessage());
        }
        return $out;
    }

    /**
     * Tagesverlauf. Immer $days Eintraege, auch fuer Tage ohne Versand —
     * eine Luecke in der Kurve waere sonst als Ausfall lesbar.
     *
     * @return list<array{d:string,sent:int,bounced:int,complained:int}>
     */
    public static function history(int $webappId, int $days = self::HISTORY_DAYS): array
    {
        $days = max(2, min(90, $days));

        $map = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = gmdate('Y-m-d', time() - $i * 86400);
            $map[$d] = ['d' => $d, 'sent' => 0, 'bounced' => 0, 'complained' => 0];
        }
        if ($webappId <= 0) return array_values($map);

        try {
            $db = Database::getInstance();

            $sends = $db->query(
                "SELECT DATE(sent_at) AS d, COUNT(*) AS c FROM ar_mail_sends
                  WHERE webapp_id = ? AND sent_at > (UTC_TIMESTAMP() - INTERVAL {$days} DAY)
                  GROUP BY DATE(sent_at)",
                [$webappId]
            ) ?: [];
            foreach ($sends as $row) {
                $d = (string)$row->d;
                if (isset($map[$d])) $map[$d]['sent'] = (int)$row->c;
            }

            $ev = $db->query(
                "SELECT DATE(s.created_at) AS d,
                        SUM(s.reason IN (" . self::BOUNCE_REASONS . ")) AS b,
                        SUM(s.reason = 'spam')                          AS k
                   FROM mail_suppression s
                   JOIN contacts c ON c.email = s.email COLLATE utf8mb4_unicode_ci
                  WHERE c.webapp_id = ?
                    AND s.created_at > (UTC_TIMESTAMP() - INTERVAL {$days} DAY)
                  GROUP BY DATE(s.created_at)",
                [$webappId]
            ) ?: [];
            foreach ($ev as $row) {
                $d = (string)$row->d;
                if (!isset($map[$d])) continue;
                $map[$d]['bounced']    = (int)($row->b ?? 0);
                $map[$d]['complained'] = (int)($row->k ?? 0);
            }
        } catch (\Throwable $e) {
            error_log('[ArDeliv] history: ' . $e->getMessage());
        }
        return array_values($map);
    }

    /**
     * Kurzstand der Absenderdomains — bewusst OHNE Live-DNS-Abfrage.
     * dns_get_record kostet je Eintrag bis zu mehrere Sekunden; die
     * Uebersicht darf davon nicht abhaengen. Gezeigt wird der zuletzt
     * gespeicherte Stand, geprueft wird auf der Domain-Seite.
     */
    public static function domains(int $webappId): array
    {
        $out = ['total' => 0, 'verified' => 0, 'ok' => false, 'items' => []];
        if ($webappId <= 0) return $out;

        try {
            $rows = Database::getInstance()->query(
                "SELECT domain, status, verified_at, checked_at
                   FROM ar_domains WHERE webapp_id = ?
                  ORDER BY (status = 'verified') DESC, domain ASC LIMIT 5",
                [$webappId]
            ) ?: [];
            foreach ($rows as $r) {
                $st = (string)$r->status;
                $out['items'][] = [
                    'domain'  => (string)$r->domain,
                    'status'  => $st,
                    'checked' => $r->checked_at !== null ? (string)$r->checked_at : null,
                ];
                $out['total']++;
                if ($st === 'verified') $out['verified']++;
            }
            $out['ok'] = $out['total'] > 0 && $out['verified'] === $out['total'];
        } catch (\Throwable $e) {
            error_log('[ArDeliv] domains: ' . $e->getMessage());
        }
        return $out;
    }
}
