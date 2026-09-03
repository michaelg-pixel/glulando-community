<?php
/**
 * glulando.de — MailSendLogService v1.0 (03.09.2026)
 *
 * Liefert das echte Versandvolumen je Mandant und Tag — den NENNER aller
 * Zustellkennzahlen.
 *
 * WARUM ES DAS BRAUCHT: ArDeliverabilityService rechnete bisher gegen
 * ar_mail_sends. Diese Tabelle ist leer und war es immer (0 Zeilen am
 * 03.09.2026), denn der tatsaechliche Versand laeuft ueber zwei ganz
 * andere Wege: WlcRunnerService (Kampagnen an kalte Listen) und
 * WsfStepExecutor (Workshop-Funnel). Beide schreiben dort nichts hinein.
 * Ergebnis: "sent = 0", "measurable = false" — die Seite Zustellbarkeit
 * konnte gar nichts anzeigen, egal wie gut oder schlecht zugestellt wurde.
 *
 * WARUM SCHNAPPSCHUSS STATT PROTOKOLL: der saubere Weg waere eine Zeile
 * je gesendeter Mail, geschrieben im Versandpfad. Das hiesse aber, in
 * MailService und beide Runner einzugreifen — grosse, laufende Dateien,
 * an denen ein Fehler den kompletten Versand stoppt. Stattdessen liest
 * dieser Dienst die Zaehler, die ohnehin schon gefuehrt werden, und legt
 * die Differenz zum letzten Lauf als Tageswert ab. Kein Eingriff in den
 * Versand, kein Risiko fuer die Auslieferung.
 *
 * DREI QUELLEN, ZWEI VERFAHREN:
 *   wlc  wlc_campaigns.sent_count ist ein reiner Summenzaehler ohne Datum.
 *        Nur er braucht den Schnappschuss (mail_send_counters).
 *   wsf  wsf_run_steps.sent_at existiert je Versand — direkt lesbar.
 *   ar   ar_mail_sends.sent_at ebenso (heute leer, spaeter der
 *        Autoresponder der Kunden).
 *
 * ERSTER LAUF SETZT NUR DIE MARKE: ohne Startwert waere die Differenz die
 * gesamte Historie und wuerde auf den heutigen Tag gebucht — die Seite
 * zeigte einen Versandtag mit tausenden Mails, den es nie gab.
 *
 * Fail-silent: jede Methode faengt ab und liefert neutrale Werte.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MailSendLogService
{
    /** Nur dieser Kanal wird per Schnappschuss gefuehrt, siehe Kopf. */
    private const SNAP_CHANNEL = 'wlc';

    /**
     * Zaehlerstaende einlesen und die Differenz als Tageswert ablegen.
     * Aufruf stuendlich aus cli/cron-hourly.php.
     *
     * @return array{webapps:int,logged:int,baseline:int}
     */
    public static function snapshot(): array
    {
        $out = ['webapps' => 0, 'logged' => 0, 'baseline' => 0];

        try {
            $db = Database::getInstance();

            $rows = $db->query(
                "SELECT webapp_id, COALESCE(SUM(sent_count), 0) AS v
                   FROM wlc_campaigns GROUP BY webapp_id"
            ) ?: [];

            foreach ($rows as $r) {
                $wid = (int)$r->webapp_id;
                $cur = (int)$r->v;
                if ($wid <= 0) continue;
                $out['webapps']++;

                $prev = $db->queryOne(
                    "SELECT cum_value FROM mail_send_counters WHERE channel = ? AND webapp_id = ?",
                    [self::SNAP_CHANNEL, $wid]
                );

                // Erster Lauf: nur die Marke setzen (siehe Kopf).
                if (!$prev) {
                    $db->execute(
                        "INSERT INTO mail_send_counters (channel, webapp_id, cum_value)
                         VALUES (?, ?, ?)",
                        [self::SNAP_CHANNEL, $wid, $cur]
                    );
                    $out['baseline']++;
                    continue;
                }

                // Ein kleinerer Wert heisst: Zaehler wurde zurueckgesetzt
                // (Kampagne geloescht). Dann nur nachfuehren, nichts buchen —
                // eine negative Menge Mails gibt es nicht.
                $delta = $cur - (int)$prev->cum_value;
                if ($delta > 0) {
                    $db->execute(
                        "INSERT INTO mail_send_log (day, webapp_id, channel, sent)
                         VALUES (UTC_DATE(), ?, ?, ?)
                         ON DUPLICATE KEY UPDATE sent = sent + VALUES(sent)",
                        [$wid, self::SNAP_CHANNEL, $delta]
                    );
                    $out['logged'] += $delta;
                }
                if ($delta !== 0) {
                    $db->execute(
                        "UPDATE mail_send_counters SET cum_value = ?
                          WHERE channel = ? AND webapp_id = ?",
                        [$cur, self::SNAP_CHANNEL, $wid]
                    );
                }
            }
        } catch (\Throwable $e) {
            error_log('[MailSendLog] snapshot: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * Versandvolumen je Tag ueber alle Kanaele.
     *
     * @return array<string,int> Schluessel 'Y-m-d' (UTC), immer $days Eintraege
     */
    public static function daily(int $webappId, int $days = 30): array
    {
        $days = max(1, min(365, $days));

        $map = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $map[gmdate('Y-m-d', time() - $i * 86400)] = 0;
        }
        if ($webappId <= 0) return $map;

        try {
            $db = Database::getInstance();

            $rows = $db->query(
                "SELECT DATE_FORMAT(day, '%Y-%m-%d') AS d, SUM(sent) AS c
                   FROM mail_send_log
                  WHERE webapp_id = ? AND day > (UTC_DATE() - INTERVAL {$days} DAY)
                  GROUP BY day",
                [$webappId]
            ) ?: [];
            self::merge($map, $rows);

            // WSF: eine Zeile je Versand, Datum vorhanden.
            $rows = $db->query(
                "SELECT DATE_FORMAT(s.sent_at, '%Y-%m-%d') AS d, COUNT(*) AS c
                   FROM wsf_run_steps s
                   JOIN wsf_runs r ON r.id = s.run_id
                  WHERE r.webapp_id = ? AND s.status = 'sent'
                    AND s.sent_at > (UTC_TIMESTAMP() - INTERVAL {$days} DAY)
                  GROUP BY DATE(s.sent_at)",
                [$webappId]
            ) ?: [];
            self::merge($map, $rows);

            // Autoresponder der Kunden (heute leer, spaeter der Hauptweg).
            $rows = $db->query(
                "SELECT DATE_FORMAT(sent_at, '%Y-%m-%d') AS d, COUNT(*) AS c
                   FROM ar_mail_sends
                  WHERE webapp_id = ?
                    AND sent_at > (UTC_TIMESTAMP() - INTERVAL {$days} DAY)
                  GROUP BY DATE(sent_at)",
                [$webappId]
            ) ?: [];
            self::merge($map, $rows);
        } catch (\Throwable $e) {
            error_log('[MailSendLog] daily: ' . $e->getMessage());
        }

        return $map;
    }

    /** Summe der gesendeten Mails im Fenster. */
    public static function countSince(int $webappId, int $days = 30): int
    {
        return (int)array_sum(self::daily($webappId, $days));
    }

    /**
     * Wird ueberhaupt protokolliert? Trennt in der Oberflaeche
     * "sauber, aber wenig Volumen" von "wir messen gar nicht".
     */
    public static function hasData(int $webappId): bool
    {
        return self::countSince($webappId, 30) > 0;
    }

    /** @param array<string,int> $map */
    private static function merge(array &$map, array $rows): void
    {
        foreach ($rows as $r) {
            $d = (string)($r->d ?? '');
            if ($d !== '' && isset($map[$d])) $map[$d] += (int)($r->c ?? 0);
        }
    }
}
