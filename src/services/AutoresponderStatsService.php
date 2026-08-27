<?php
/**
 * glulando.de — AutoresponderStatsService v1.3 (27.08.2026)
 *
 * v1.3: health() rechnet nicht mehr selbst, sondern fragt
 *       ArDeliverabilityService. Grund: die Uebersicht zeigte die
 *       Lebenszeit-Quote der Liste (bounced/consent-Kontakte), die Seite
 *       "Zustellbarkeit" seit v1.2 die rollierende 30-Tage-Quote gegen
 *       tatsaechlich gesendete Mails. Zwei Seiten, zwei verschiedene
 *       Zahlen fuer dieselbe Sache — und die aeltere war die falsche: sie
 *       konnte nur steigen, egal wie sauber der laufende Versand war.
 *       Die Rueckgabeform bleibt unveraendert (bounce_rate,
 *       complaint_rate, warn), das Frontend musste deshalb nicht
 *       angefasst werden. `window_days` und `sent` kommen ergaenzend
 *       dazu, falls die Oberflaeche den Zeitraum spaeter benennen will.
 * v1.2: + recentCampaigns() — die letzten Aussendungen mit ihren Kennzahlen.
 *       Bewusst NUR Empfaenger, Zugestellt und Fehler: bulk_mail_recipients
 *       kennt keine Oeffnungen und keine Klicks. Eine Oeffnungsrate liesse
 *       sich hier nicht berechnen, nur erfinden.
 * v1.1: growthSeries() liefert je Tag zusaetzlich `u` — die Abmeldungen.
 *       Zugaenge allein sagen nichts ueber das Wachstum einer Liste; erst im
 *       Verhaeltnis zu den Abmeldungen wird sichtbar, ob sie netto waechst.
 *       Datenlage: contacts hat kein unsubscribed_at. Als Zeitpunkt dient
 *       updated_at bei status='unsubscribed'. Das ist eine Naeherung — der
 *       Status ist praktisch endgueltig, spaetere Aenderungen an der Zeile
 *       koennen den Tag aber verschieben. Fuer eine Verlaufskurve genau
 *       genug, fuer Abrechnung nicht.
 * v1.0: Kennzahlen fuer die Startseite.
 *
 * GRUNDSATZ: Nur messen, was tatsaechlich gemessen wurde. Eine Kennzahl,
 * die wie eine Messung aussieht, aber keine ist, zerstoert das Vertrauen in
 * alle Zahlen daneben.
 *
 * Alle Abfragen sind auf `webapp_id` gefiltert — der Mandant kommt vom
 * Aufrufer, nie aus dem Request.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AutoresponderStatsService
{
    /** Schwellen, ab denen AWS eingreift. Der Kunde muss sie vorher sehen. */
    public const BOUNCE_WARN    = 5.0;   // Prozent
    public const COMPLAINT_WARN = 0.1;   // Prozent

    /**
     * Kennzahlen fuer die Startseite.
     *
     * @return array{contacts:array,growth:array,health:array,sequences:int,sending:bool}
     */
    public static function overview(int $webappId): array
    {
        $out = [
            'contacts'  => ['total' => 0, 'confirmed' => 0, 'pending' => 0,
                            'unsubscribed' => 0, 'blocked' => 0],
            'growth'    => ['new_7' => 0, 'new_30' => 0, 'unsub_30' => 0, 'blocked_30' => 0],
            'health'    => ['bounce_rate' => null, 'complaint_rate' => null, 'warn' => false],
            'sequences' => 0,
            'sending'   => false,
        ];
        if ($webappId <= 0) return $out;

        try {
            $db = Database::getInstance();

            $rows = $db->query(
                "SELECT status, COUNT(*) AS c FROM contacts WHERE webapp_id = ? GROUP BY status",
                [$webappId]
            ) ?: [];
            foreach ($rows as $r) {
                $c = (int)$r->c;
                $out['contacts']['total'] += $c;
                switch ((string)$r->status) {
                    case 'confirmed':    $out['contacts']['confirmed'] = $c; break;
                    case 'pending':      $out['contacts']['pending'] = $c; break;
                    case 'unsubscribed': $out['contacts']['unsubscribed'] = $c; break;
                    case 'bounced':
                    case 'complained':   $out['contacts']['blocked'] += $c; break;
                }
            }

            $g = $db->queryOne(
                "SELECT
                    SUM(created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY))  AS new7,
                    SUM(created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS new30,
                    SUM(status = 'unsubscribed'
                        AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS unsub30,
                    SUM(status IN ('bounced','complained')
                        AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS blocked30
                 FROM contacts WHERE webapp_id = ?",
                [$webappId]
            );
            if ($g) {
                $out['growth'] = [
                    'new_7'      => (int)($g->new7 ?? 0),
                    'new_30'     => (int)($g->new30 ?? 0),
                    'unsub_30'   => (int)($g->unsub30 ?? 0),
                    'blocked_30' => (int)($g->blocked30 ?? 0),
                ];
            }

            $s = $db->queryOne(
                "SELECT COUNT(*) AS c FROM email_sequence_enrollments
                 WHERE webapp_id = ? AND status = 'active'",
                [$webappId]
            );
            $out['sequences'] = $s ? (int)$s->c : 0;

            $out['health'] = self::health($webappId);

        } catch (\Throwable $e) {
            error_log('[ARStats] overview: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * Zustellbarkeit — dieselbe Rechnung wie im Bereich "Zustellbarkeit".
     *
     * Gibt null zurueck, solange zu wenig versendet wurde. Bewusst NICHT 0,
     * damit die Oberflaeche "noch keine Daten" von "0 Prozent" unterscheiden
     * kann; sie zeigt bei null einen erklaerenden Hinweis statt einer Zahl.
     */
    private static function health(int $webappId): array
    {
        $w = ArDeliverabilityService::window($webappId);

        return [
            'bounce_rate'    => $w['bounce'],
            'complaint_rate' => $w['complaint'],
            'warn'           => $w['measurable']
                                && ($w['bounce'] >= self::BOUNCE_WARN
                                    || $w['complaint'] >= self::COMPLAINT_WARN),
            'window_days'    => (int)$w['days'],
            'sent'           => (int)$w['sent'],
        ];
    }

    /**
     * Verlauf je Tag: `c` = Neuzugaenge, `u` = Abmeldungen.
     *
     * Fuellt fehlende Tage mit 0 auf — sonst zeichnet das Frontend eine
     * Linie, die Luecken ueberspringt und dadurch Wachstum vortaeuscht.
     *
     * @return array<int,array{d:string,c:int,u:int}>
     */
    public static function growthSeries(int $webappId, int $days = 30): array
    {
        $days = max(7, min(90, $days));
        $new  = [];
        $off  = [];

        try {
            $db = Database::getInstance();

            $rows = $db->query(
                "SELECT DATE(created_at) AS d, COUNT(*) AS c
                 FROM contacts
                 WHERE webapp_id = ? AND created_at >= DATE_SUB(CURDATE(), INTERVAL {$days} DAY)
                 GROUP BY DATE(created_at)",
                [$webappId]
            ) ?: [];
            foreach ($rows as $r) $new[(string)$r->d] = (int)$r->c;

            // Naeherung ueber updated_at — siehe Kopfkommentar v1.1.
            $rows = $db->query(
                "SELECT DATE(updated_at) AS d, COUNT(*) AS c
                 FROM contacts
                 WHERE webapp_id = ? AND status = 'unsubscribed'
                   AND updated_at >= DATE_SUB(CURDATE(), INTERVAL {$days} DAY)
                 GROUP BY DATE(updated_at)",
                [$webappId]
            ) ?: [];
            foreach ($rows as $r) $off[(string)$r->d] = (int)$r->c;

        } catch (\Throwable $e) {
            error_log('[ARStats] growthSeries: ' . $e->getMessage());
        }

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-{$i} days"));
            $out[] = ['d' => $d, 'c' => $new[$d] ?? 0, 'u' => $off[$d] ?? 0];
        }
        return $out;
    }

    /**
     * Letzte Aussendungen mit ihren Kennzahlen.
     *
     * KEINE Oeffnungs- oder Klickrate: bulk_mail_recipients speichert nur
     * sent/failed/skipped. Was hier steht, ist gemessen — der Rest fehlt,
     * bis Tracking existiert.
     *
     * Sortiert nach dem fachlich relevanten Zeitpunkt, nicht nach created_at:
     * eine vor Wochen angelegte, gestern versendete Kampagne gehoert nach oben.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function recentCampaigns(int $webappId, int $limit = 5): array
    {
        if ($webappId <= 0) return [];
        $limit = max(1, min(20, $limit));

        try {
            $rows = Database::getInstance()->query(
                "SELECT id, subject, campaign_type, status,
                        total_recipients, sent_count, failed_count,
                        COALESCE(finished_at, started_at, scheduled_at, created_at) AS ts
                 FROM bulk_mail_campaigns
                 WHERE webapp_id = ?
                 ORDER BY ts DESC
                 LIMIT {$limit}",
                [$webappId]
            ) ?: [];

            return array_map(function ($r) {
                $total = (int)$r->total_recipients;
                $sent  = (int)$r->sent_count;
                return [
                    'id'      => (int)$r->id,
                    'subject' => (string)$r->subject,
                    'type'    => (string)$r->campaign_type,
                    'status'  => (string)$r->status,
                    'total'   => $total,
                    'sent'    => $sent,
                    'failed'  => (int)$r->failed_count,
                    // null statt 0, solange nichts zugestellt werden konnte —
                    // "0 %" und "noch nichts gelaufen" sind nicht dasselbe.
                    'rate'    => $total > 0 ? round($sent / $total * 100) : null,
                    'ts'      => $r->ts !== null ? (string)$r->ts : null,
                ];
            }, $rows);

        } catch (\Throwable $e) {
            error_log('[ARStats] recentCampaigns: ' . $e->getMessage());
            return [];
        }
    }

    /** Die groessten Tags — zeigt, wie die Liste segmentiert ist. */
    public static function topTags(int $webappId, int $limit = 6): array
    {
        $limit = max(1, min(20, $limit));
        try {
            $rows = Database::getInstance()->query(
                "SELECT t.tag_key AS k, t.label AS l, COUNT(a.id) AS c
                 FROM contact_tags t
                 LEFT JOIN contact_tag_assignments a
                        ON a.tag_id = t.id AND a.contact_id IS NOT NULL
                 WHERE t.webapp_id = ?
                 GROUP BY t.id, t.tag_key, t.label
                 HAVING c > 0
                 ORDER BY c DESC
                 LIMIT {$limit}",
                [$webappId]
            ) ?: [];
            return array_map(fn($r) => [
                'key'   => (string)$r->k,
                'label' => $r->l !== null ? (string)$r->l : (string)$r->k,
                'count' => (int)$r->c,
            ], $rows);
        } catch (\Throwable $e) {
            error_log('[ARStats] topTags: ' . $e->getMessage());
            return [];
        }
    }
}
