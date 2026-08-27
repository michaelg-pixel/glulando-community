<?php
/**
 * ArYearCoachService v1.1 (27.08.2026)
 * v1.1: Die Liste der schwaechsten Angebote entfaellt bei kleinen
 *       Bibliotheken. Bei sechs Angeboten haetten "beste fuenf" und
 *       "schwaechste fuenf" einander ueberlappt — dieselben Zeilen zweimal
 *       im Prompt, einmal als Vorbild und einmal als Problemfall. Der
 *       Bericht waere entsprechend widerspruechlich geworden.
 *
 * Woechentliche Auswertung einer Dauer-Kampagne. Hier arbeitet die KI —
 * einmal je Kampagne und Woche, nicht bei jedem Versand.
 *
 * DIE ARBEITSTEILUNG:
 *   ArOfferPicker  entscheidet tausendfach, sofort, nach festen Regeln.
 *   Dieser Dienst  schaut einmal die Woche auf das Ergebnis und aendert
 *                  die Regeln — genauer: die Stellschraube `strength`.
 *
 * WARUM DIE STAERKE NICHT DIE KI SETZT: eine Klickrate ist eine Zahl, kein
 * Ermessen. Eine Formel liefert bei gleicher Lage immer dasselbe und laesst
 * sich nachrechnen; ein Sprachmodell taete das nicht. Die KI schreibt
 * stattdessen, was das Ergebnis BEDEUTET und was zu tun waere — dort ist sie
 * unschlagbar und richtet keinen Schaden an.
 *
 * WARUM NICHTS AUTOMATISCH PAUSIERT WIRD: ein Angebot mit schlechter
 * Klickrate kann trotzdem das mit der hoechsten Provision sein. Diese
 * Abwaegung gehoert dem Betreiber. Der Dienst schlaegt vor, er handelt nicht.
 *
 * GLAETTUNG: (Klicks + 1) / (Sendungen + 20). Ohne sie haette ein Angebot
 * mit einem Klick auf drei Sendungen rechnerisch 33 Prozent und wuerde alles
 * andere verdraengen. Mit ihr braucht ein Ausschlag Masse, um zu wirken.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArYearCoachService
{
    /** So oft schaut der Dienst je Kampagne nach. */
    private const EVERY_DAYS = 7;

    /** Erst ab so vielen Sendungen wird die Staerke ueberhaupt angefasst. */
    private const MIN_SENT = 20;

    /** Ab so vielen Sendungen ohne einen Klick gilt ein Angebot als tot. */
    private const DEAD_SENT = 60;

    /** Glaettung: entspricht der Annahme "unbekannt ist etwa durchschnittlich". */
    private const SMOOTH = 20;

    /** Unter so vielen Angeboten waere eine Liste der Schwaechsten sinnlos. */
    private const MIN_FOR_LOW = 9;

    /**
     * Eine faellige Kampagne auswerten. Rueckgabe: 1 wenn etwas passiert ist.
     * Bewusst nur eine je Lauf — der Cron laeuft minuetlich, Eile besteht
     * bei einer Wochenauswertung nicht.
     */
    public static function tick(): int
    {
        $db = Database::getInstance();
        $flow = $db->queryOne(
            "SELECT f.id, f.webapp_id, f.owner_user_id, f.name
               FROM ar_flows f
               JOIN ar_flow_nodes n ON n.flow_id = f.id AND n.type = 'offer_engine'
               LEFT JOIN ar_year_jobs j ON j.flow_id = f.id AND j.kind = 'coach'
              WHERE f.status = 'active'
                AND (j.id IS NULL OR j.updated_at < DATE_SUB(NOW(), INTERVAL "
                    . self::EVERY_DAYS . " DAY))
              ORDER BY j.updated_at IS NOT NULL, j.updated_at ASC
              LIMIT 1"
        );
        if (!$flow) return 0;

        $flowId = (int)$flow->id;
        $wid    = (int)$flow->webapp_id;
        $uid    = (int)$flow->owner_user_id;

        // Sofort stempeln: der Zeitstempel ist zugleich die Sperre. Ohne ihn
        // liefe die Auswertung bei jedem Cron-Durchgang erneut.
        self::touch($flowId, $wid, $uid, 'running');

        try {
            $rows = self::numbers($flowId);
            if (!$rows) {
                self::touch($flowId, $wid, $uid, 'done', 'Noch keine Sendungen.');
                return 1;
            }

            $changed = self::rescore($rows);
            $topics  = self::byTopic($rows);
            $text    = self::advise($wid, (string)$flow->name, $rows, $topics, $changed);

            if ($text !== '' && $uid > 0) {
                (new HermesService())->addStep(
                    $uid, $wid,
                    'Wochenbericht: ' . mb_substr((string)$flow->name, 0, 60),
                    ['detail' => $text, 'phase' => 'offer', 'due_days' => 7]
                );
            }
            self::touch($flowId, $wid, $uid, 'done', $changed . ' Angebote neu bewertet');
        } catch (\Throwable $e) {
            error_log('[ArYearCoach] ' . $e->getMessage());
            self::touch($flowId, $wid, $uid, 'done', 'Fehler bei der Auswertung');
        }
        return 1;
    }

    // ────────────────────────────────────────────── Zahlen

    private static function numbers(int $flowId): array
    {
        try {
            return Database::getInstance()->query(
                "SELECT o.id, o.title, o.topics, o.strength, o.status,
                        (SELECT COUNT(*) FROM ar_year_sends s WHERE s.offer_id = o.id) AS sent,
                        (SELECT COUNT(*) FROM ar_year_sends s
                          WHERE s.offer_id = o.id AND s.clicked_at IS NOT NULL) AS clicks
                   FROM ar_year_offers o
                  WHERE o.flow_id = ? AND o.status = 'active'",
                [$flowId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArYearCoach] numbers: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Staerke an der tatsaechlichen Klickrate ausrichten — relativ zum
     * Durchschnitt der Kampagne, nicht an einem festen Zielwert. Eine
     * Finanzliste klickt anders als eine Fitnessliste; absolute Vorgaben
     * waeren in der einen Nische zu streng und in der anderen wirkungslos.
     *
     * @return int Anzahl geaenderter Angebote
     */
    private static function rescore(array $rows): int
    {
        $sumSent = 0;
        $sumClicks = 0;
        foreach ($rows as $r) { $sumSent += (int)$r->sent; $sumClicks += (int)$r->clicks; }
        if ($sumSent < self::MIN_SENT) return 0;

        $avg = ($sumClicks + 1) / ($sumSent + self::SMOOTH);
        if ($avg <= 0) return 0;

        $db = Database::getInstance();
        $n = 0;
        foreach ($rows as $r) {
            $sent = (int)$r->sent;
            if ($sent < self::MIN_SENT) continue;      // zu duenn, Finger weg
            $rate = ((int)$r->clicks + 1) / ($sent + self::SMOOTH);
            $new  = max(1, min(10, (int)round(5 * $rate / $avg)));
            if ($new === (int)$r->strength) continue;
            try {
                $db->execute("UPDATE ar_year_offers SET strength = ? WHERE id = ?",
                    [$new, (int)$r->id]);
                $r->strength = $new;                   // fuer den Bericht unten
                $n++;
            } catch (\Throwable $e) {
                error_log('[ArYearCoach] rescore: ' . $e->getMessage());
            }
        }
        return $n;
    }

    /** Sendungen und Klicks je Schlagwort — zeigt, was die Liste interessiert. */
    private static function byTopic(array $rows): array
    {
        $t = [];
        foreach ($rows as $r) {
            $list = json_decode((string)($r->topics ?? '[]'), true);
            if (!is_array($list)) continue;
            foreach ($list as $x) {
                $k = mb_strtolower(trim((string)$x));
                if ($k === '') continue;
                if (!isset($t[$k])) $t[$k] = ['sent' => 0, 'clicks' => 0];
                $t[$k]['sent']   += (int)$r->sent;
                $t[$k]['clicks'] += (int)$r->clicks;
            }
        }
        uasort($t, static function ($a, $b) {
            $ra = ($a['clicks'] + 1) / ($a['sent'] + self::SMOOTH);
            $rb = ($b['clicks'] + 1) / ($b['sent'] + self::SMOOTH);
            return $rb <=> $ra;
        });
        return array_slice($t, 0, 12, true);
    }

    // ────────────────────────────────────────────── Bericht

    private static function advise(int $wid, string $name, array $rows,
                                   array $topics, int $changed): string
    {
        $sent = 0; $clicks = 0; $dead = [];
        foreach ($rows as $r) {
            $sent += (int)$r->sent;
            $clicks += (int)$r->clicks;
            if ((int)$r->sent >= self::DEAD_SENT && (int)$r->clicks === 0) {
                $dead[] = (string)$r->title;
            }
        }
        if ($sent < self::MIN_SENT) return '';

        // Nur die Ausschlaege in den Prompt — hundert Zeilen Tabelle
        // kosten Fenster und bringen keine bessere Einschaetzung.
        $sorted = $rows;
        usort($sorted, static function ($a, $b) {
            $ra = ((int)$a->clicks + 1) / ((int)$a->sent + self::SMOOTH);
            $rb = ((int)$b->clicks + 1) / ((int)$b->sent + self::SMOOTH);
            return $rb <=> $ra;
        });
        $line = static function ($r) {
            return '- ' . mb_substr((string)$r->title, 0, 70) . ': '
                . (int)$r->sent . ' Sendungen, ' . (int)$r->clicks . ' Klicks';
        };
        $top = implode("\n", array_map($line, array_slice($sorted, 0, 5)));
        // Bei kleiner Bibliothek stuenden dieselben Angebote oben als
        // Vorbild und unten als Problemfall — der Bericht widerspraeche
        // sich selbst. Dann lieber nur die Besten zeigen.
        $low = count($sorted) >= self::MIN_FOR_LOW
            ? implode("\n", array_map($line, array_slice($sorted, -4)))
            : '';

        $tl = [];
        foreach ($topics as $k => $v) {
            $tl[] = '- ' . $k . ': ' . $v['sent'] . ' Sendungen, ' . $v['clicks'] . ' Klicks';
        }

        $system = "Du bist Hermes, der Begleiter des Betreibers. Du wertest eine "
            . "laufende E-Mail-Kampagne aus und schreibst einen kurzen Wochenbericht "
            . "auf DEUTSCH, Du-Form, sachlich und ohne Werbesprache.\n\n"
            . "AUFBAU:\n"
            . "1. Ein Satz zur Gesamtlage.\n"
            . "2. Was auffaellt — hoechstens drei Punkte, jeder mit der Zahl dahinter.\n"
            . "3. Was du vorschlaegst — hoechstens drei konkrete Schritte.\n\n"
            . "REGELN:\n"
            . "- Hoechstens 160 Woerter. Kein Vorwort, keine Ueberschrift.\n"
            . "- Nenne nur Zahlen, die unten stehen. Rechne nichts hoch und "
            . "erfinde keine Prognosen.\n"
            . "- Eine schwache Klickrate ist KEIN Grund, ein Angebot abzuschalten — "
            . "es kann das mit der hoechsten Provision sein. Schlage vor, entscheide nicht.\n"
            . "- Wenn ein Schlagwort deutlich besser laeuft als die uebrigen, empfiehl, "
            . "mehr Angebote dieser Art aufzunehmen. Das ist der wirksamste Hebel.\n"
            . "- Keine Einkommensversprechen.";

        $user = 'Kampagne: ' . $name . "\n"
            . 'Angebote: ' . count($rows) . "\n"
            . 'Gesamt: ' . $sent . ' Sendungen, ' . $clicks . " Klicks\n"
            . 'Neu bewertet: ' . $changed . " Angebote\n\n"
            . "Beste Angebote:\n" . $top
            . ($low !== '' ? "\n\nSchwaechste Angebote:\n" . $low : '')
            . "\n\nNach Schlagwort:\n" . implode("\n", $tl)
            . ($dead ? "\n\nOhne einen einzigen Klick trotz vieler Sendungen:\n- "
                . implode("\n- ", array_slice($dead, 0, 6)) : '');

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.5, 900);
            return trim((string)($res['content'] ?? ''));
        } catch (\Throwable $e) {
            error_log('[ArYearCoach] ai: ' . $e->getMessage());
            return '';
        }
    }

    // ────────────────────────────────────────────── Merker

    /**
     * Eine Zeile je Kampagne haelt fest, wann zuletzt ausgewertet wurde.
     * Sie liegt in ar_year_jobs, weil dort schon die uebrige Hintergrund-
     * arbeit dieser Kampagne steht — eine eigene Tabelle fuer einen
     * Zeitstempel waere Verwaltung ohne Nutzen.
     */
    private static function touch(int $flowId, int $wid, int $uid,
                                  string $status, string $msg = ''): void
    {
        try {
            $db = Database::getInstance();
            $r = $db->queryOne(
                "SELECT id FROM ar_year_jobs WHERE flow_id = ? AND kind = 'coach' LIMIT 1",
                [$flowId]
            );
            if ($r) {
                $db->execute(
                    "UPDATE ar_year_jobs SET status = ?, message = ?, updated_at = NOW()
                      WHERE id = ?",
                    [$status, mb_substr($msg, 0, 255), (int)$r->id]
                );
                return;
            }
            $db->execute(
                "INSERT INTO ar_year_jobs (flow_id, webapp_id, user_id, kind, status, message)
                 VALUES (?, ?, ?, 'coach', ?, ?)",
                [$flowId, $wid, $uid, $status, mb_substr($msg, 0, 255)]
            );
        } catch (\Throwable $e) {
            error_log('[ArYearCoach] touch: ' . $e->getMessage());
        }
    }
}
