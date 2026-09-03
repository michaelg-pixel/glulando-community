<?php
/**
 * ArOfferPicker v1.3 (03.09.2026)
 * v1.3: NACHFASSEN BEI NICHT GEOEFFNET. Bisher zeigte der Motor jedes
 *       Angebot genau einmal — wer die Mail nicht geoeffnet hatte, bekam
 *       beim naechsten Termin ein anderes Thema, und das Angebot war
 *       verbrannt, ohne je gesehen worden zu sein. Vor der Wertung fragt
 *       pick() jetzt ArOfferFollowUp, ob die letzte Sendung unbeachtet
 *       blieb; wenn ja, kommt dasselbe Angebot mit einem anderen
 *       Aufhaenger noch einmal.
 *       WARUM VOR DER WERTUNG UND NICHT ALS BONUS DARIN: als Punktzuschlag
 *       haette die Ermuedung (-70 fuer kuerzlich Gesendetes) ihn sofort
 *       wieder aufgefressen. Beides im selben Rechenweg unterzubringen
 *       hiesse, zwei gegenlaeufige Regeln gegeneinander zu justieren.
 * v1.2: Bereits gekaufte Produkte fallen aus der Auswahl. Der Kaeufer
 *       bekommt sonst weiter "letzte Chance" fuer etwas, das er schon
 *       besitzt — der haeufigste Abmeldegrund nach einem Kauf. Gefiltert
 *       wird in derselben Abfrage (ar_contact_purchases), damit die
 *       Wertung unveraendert bleibt und keine zusaetzliche Runde noetig
 *       ist. Angebote ohne Produkt-Id bleiben immer drin: ohne Kennung
 *       laesst sich ein Kauf nicht zuordnen, und ein stiller Ausschluss
 *       waere schlimmer als eine Mail zu viel.
 * v1.1: markReaction bekommt die Kampagne mit. Ohne sie traf der Vermerk
 *       die juengste Sendung des Kontakts ueberhaupt — bei jemandem, der in
 *       zwei Dauer-Kampagnen laeuft, waere die Reaktion in der falschen
 *       gelandet und haette dort Interesse vorgetaeuscht.
 *
 * Waehlt fuer EINEN Kontakt das naechste Angebot aus der Bibliothek einer
 * Dauer-Kampagne — und bestimmt, ob er ueberhaupt noch angeschrieben wird.
 *
 * WARUM KEINE KI AN DIESER STELLE: bei 2.000 Kontakten und vier Mails je
 * Woche sind das 8.000 Entscheidungen woechentlich. Ein Sprachmodell waere
 * dafuer zu teuer, zu langsam und vor allem nicht nachvollziehbar — bei
 * gleicher Lage kaeme zweimal etwas anderes heraus, und niemand koennte
 * erklaeren, warum ein Kontakt Angebot 47 bekommen hat. Die Punktwertung
 * ist sofort, kostenlos und pruefbar.
 * Die KI arbeitet eine Ebene hoeher: Hermes wertet woechentlich aus und
 * schreibt `strength` fort — dort ist ein Aufruf je Kampagne genug.
 *
 * DIE VIER FAKTOREN (Summe 100, plus Abzuege):
 *   Saison    40  Bedarf, der von selbst da ist, muss nicht erzeugt werden.
 *   Interesse 40  Woran der Kontakt bisher geklickt hat.
 *   Staerke   20  Ertragserwartung des Angebots.
 *   Ermuedung  -  Kuerzlich Gesendetes faellt zurueck.
 *
 * WARUM DIE ERMUEDUNG SO SCHWER WIEGT: ohne sie gewinnt dasselbe starke
 * Angebot jede Runde. Vier Mails die Woche mit demselben Link sind kein
 * Funnel, sondern ein Abmeldegrund.
 *
 * KALTSTART: ohne einen einzigen Klick weiss die Wertung nichts ueber das
 * Interesse. Dann bekommen Themen, die dieser Kontakt noch nie gesehen
 * hat, einen Zuschlag — die ersten Wochen suchen, danach vertiefen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ArOfferPicker
{
    /** So weit zurueck schaut die Wertung. */
    private const HISTORY = 60;

    /** So lange bleibt ein bereits gesendetes Angebot gesperrt (Tage). */
    private const COOLDOWN_DAYS = 45;

    /** Ab so vielen Mails ohne jede Reaktion wird der Takt gestreckt. */
    private const SLOW_AFTER = 12;

    /** Ab so vielen Mails ohne jede Reaktion endet der Versand. */
    private const STOP_AFTER = 20;

    /**
     * Takt fuer diesen Kontakt.
     *
     * @return array{mode:string,every_days:int,reason:string}
     *         normal = Regeltakt der Kampagne, slow = einmal woechentlich,
     *         stop   = kein Versand mehr
     */
    public static function cadence(int $flowId, int $contactId): array
    {
        $rows = self::history($flowId, $contactId);
        if (!$rows) {
            return ['mode' => 'normal', 'every_days' => 0, 'reason' => ''];
        }

        // Die juengsten Sendungen zuerst. Sobald eine Reaktion auftaucht,
        // ist die Strecke unterbrochen und der Kontakt gilt als lebendig.
        $silent = 0;
        foreach ($rows as $r) {
            if (!empty($r->clicked_at) || !empty($r->opened_at)) break;
            $silent++;
        }

        if ($silent >= self::STOP_AFTER) {
            return ['mode' => 'stop', 'every_days' => 0,
                'reason' => $silent . ' Mails ohne Reaktion'];
        }
        if ($silent >= self::SLOW_AFTER) {
            return ['mode' => 'slow', 'every_days' => 7,
                'reason' => $silent . ' Mails ohne Reaktion'];
        }
        return ['mode' => 'normal', 'every_days' => 0, 'reason' => ''];
    }

    /**
     * Naechstes Angebot samt Aufhaenger.
     *
     * @return array|null ['offer'=>object,'mail'=>object,'score'=>int] oder
     *                    null, wenn nichts Sendbares uebrig ist
     */
    public static function pick(int $flowId, int $contactId, ?int $month = null): ?array
    {
        $offers = self::offers($flowId, $contactId);
        if (!$offers) return null;

        $month = $month ?: (int)(new \DateTime('now', new \DateTimeZone('Europe/Berlin')))->format('n');
        $hist  = self::history($flowId, $contactId);

        // Letzte Sendung unbeachtet geblieben? Dann dasselbe Angebot noch
        // einmal, mit einem Aufhaenger, den dieser Kontakt nicht hatte.
        $again = ArOfferFollowUp::due($hist, $offers);
        if ($again) {
            $m = self::mail($again, $contactId);
            if ($m) return ['offer' => $again, 'mail' => $m, 'score' => 0, 'followup' => true];
        }

        $interest = self::interest($hist, $offers);   // Schlagwort => Gewicht
        $cold     = !$interest;
        $seen     = [];                                // offer_id => letzter Versand
        $recentTopics = [];                            // Themen der letzten drei Mails
        $i = 0;
        foreach ($hist as $r) {
            $oid = (int)$r->offer_id;
            if (!isset($seen[$oid])) $seen[$oid] = strtotime((string)$r->sent_at);
            if ($i < 3 && isset($offers[$oid])) {
                foreach (self::topics($offers[$oid]) as $t) $recentTopics[$t] = true;
            }
            $i++;
        }

        $best = null;
        $bestScore = -999;
        foreach ($offers as $o) {
            $s = self::score($o, $month, $interest, $seen, $recentTopics, $cold);
            if ($s <= $bestScore) continue;
            // Ein Angebot ohne fertigen Text kann nicht gewinnen — sonst
            // stuende der Versand still, waehrend die Texte noch entstehen.
            $mail = self::mail($o, $contactId);
            if (!$mail) continue;
            $best = ['offer' => $o, 'mail' => $mail, 'score' => $s];
            $bestScore = $s;
        }
        return $best;
    }

    /** Versand festhalten — Grundlage jeder spaeteren Entscheidung. */
    public static function record(int $flowId, int $contactId, int $offerId, int $mailId): void
    {
        try {
            Database::getInstance()->execute(
                "INSERT INTO ar_year_sends (flow_id, contact_id, offer_id, mail_id, sent_at)
                 VALUES (?, ?, ?, ?, NOW())",
                [$flowId, $contactId, $offerId, $mailId]
            );
        } catch (\Throwable $e) {
            error_log('[ArOfferPicker] record: ' . $e->getMessage());
        }
    }

    /**
     * Reaktion vermerken. Aufruf aus ArTrackingService, sobald ein
     * Zaehlpixel oder eine Weiterleitung anschlaegt.
     *
     * WARUM DIE JUENGSTE SENDUNG: eine Zuordnung ueber die Mail-Id waere
     * genauer, liegt im Zaehldienst aber nicht vor — dort ist nur bekannt,
     * zu welcher Kampagne und welchem Kontakt die Mail gehoerte. Da der
     * Motor demselben Kontakt fruehestens nach einem Tag erneut schreibt,
     * ist die juengste Sendung praktisch immer die gemeinte.
     */
    public static function markReaction(int $flowId, int $contactId, string $kind): void
    {
        if ($flowId <= 0 || $contactId <= 0) return;
        $col = $kind === 'clicked' ? 'clicked_at' : 'opened_at';
        try {
            Database::getInstance()->execute(
                "UPDATE ar_year_sends SET {$col} = NOW()
                  WHERE flow_id = ? AND contact_id = ? AND {$col} IS NULL
                  ORDER BY sent_at DESC LIMIT 1",
                [$flowId, $contactId]
            );
        } catch (\Throwable $e) {
            error_log('[ArOfferPicker] mark: ' . $e->getMessage());
        }
    }

    // ────────────────────────────────────────────── Wertung

    private static function score(object $o, int $month, array $interest,
                                  array $seen, array $recentTopics, bool $cold): int
    {
        $topics = self::topics($o);
        $score = 0;

        // Saison: der Monat selbst zaehlt voll, der Nachbarmonat halb —
        // sonst faellt ein Angebot am Monatsersten schlagartig aus.
        $months = self::months($o);
        if (!$months) {
            $score += 15;                       // ganzjaehrig: solide Mitte
        } elseif (in_array($month, $months, true)) {
            $score += 40;
        } elseif (array_intersect(self::around($month), $months)) {
            $score += 20;
        }

        // Interesse
        if ($interest) {
            $max = max($interest);
            $hit = 0;
            foreach ($topics as $t) {
                if (isset($interest[$t])) $hit = max($hit, $interest[$t]);
            }
            $score += $max > 0 ? (int)round(40 * $hit / $max) : 0;
        }

        // Staerke
        $score += (int)round(2 * max(1, min(10, (int)$o->strength)));

        // Ermuedung
        $oid = (int)$o->id;
        if (isset($seen[$oid])) {
            $days = (int)floor((time() - $seen[$oid]) / 86400);
            $score -= $days < self::COOLDOWN_DAYS ? 70 : 15;
        }
        foreach ($topics as $t) {
            if (isset($recentTopics[$t])) { $score -= 25; break; }
        }

        // Kaltstart: Unbekanntes bevorzugen, um Interesse ueberhaupt zu finden.
        if ($cold && !isset($seen[$oid])) {
            $fresh = true;
            foreach ($topics as $t) {
                if (isset($recentTopics[$t])) { $fresh = false; break; }
            }
            if ($fresh) $score += 15;
        }

        return $score;
    }

    /** Schlagworte gewichten: was geklickt wurde, zaehlt dreifach. */
    private static function interest(array $hist, array $offers): array
    {
        $w = [];
        foreach ($hist as $r) {
            if (empty($r->clicked_at)) continue;
            $o = $offers[(int)$r->offer_id] ?? null;
            if (!$o) continue;
            foreach (self::topics($o) as $t) {
                $w[$t] = ($w[$t] ?? 0) + 3;
            }
        }
        return $w;
    }

    /** Ein Aufhaenger, den dieser Kontakt zu diesem Angebot noch nicht hatte. */
    private static function mail(object $o, int $contactId): ?object
    {
        try {
            $rows = Database::getInstance()->query(
                "SELECT m.* FROM ar_year_mails m
                  WHERE m.offer_id = ? AND m.status = 'ready'
                    AND m.subject <> '' AND m.body_html IS NOT NULL
                    AND NOT EXISTS (SELECT 1 FROM ar_year_sends s
                                     WHERE s.contact_id = ? AND s.mail_id = m.id)
                  ORDER BY m.id ASC LIMIT 1",
                [(int)$o->id, $contactId]
            );
            return $rows ? $rows[0] : null;
        } catch (\Throwable $e) {
            error_log('[ArOfferPicker] mail: ' . $e->getMessage());
            return null;
        }
    }

    // ────────────────────────────────────────────── Daten

    /**
     * Angebote der Kampagne — ohne die, die dieser Kontakt bereits
     * gekauft hat (v1.2).
     *
     * Der Vergleich laeuft ueber webapp_id des Angebots, nicht ueber einen
     * uebergebenen Wert: so kann eine Sperre nie in einen fremden
     * Mandanten wirken.
     */
    private static function offers(int $flowId, int $contactId = 0): array
    {
        try {
            $rows = Database::getInstance()->query(
                "SELECT o.id, o.url, o.title, o.topics, o.months, o.strength,
                        o.hook, o.product_id
                   FROM ar_year_offers o
                  WHERE o.flow_id = ? AND o.status = 'active'
                    AND (o.product_id IS NULL OR o.product_id = ''
                         OR NOT EXISTS (
                             SELECT 1 FROM ar_contact_purchases p
                              WHERE p.webapp_id  = o.webapp_id
                                AND p.contact_id = ?
                                AND p.product_id = o.product_id))",
                [$flowId, $contactId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArOfferPicker] offers: ' . $e->getMessage());
            return [];
        }
        $out = [];
        foreach ($rows as $r) $out[(int)$r->id] = $r;
        return $out;
    }

    private static function history(int $flowId, int $contactId): array
    {
        try {
            return Database::getInstance()->query(
                "SELECT offer_id, mail_id, sent_at, opened_at, clicked_at
                   FROM ar_year_sends WHERE flow_id = ? AND contact_id = ?
                  ORDER BY sent_at DESC LIMIT " . self::HISTORY,
                [$flowId, $contactId]
            ) ?: [];
        } catch (\Throwable $e) {
            error_log('[ArOfferPicker] history: ' . $e->getMessage());
            return [];
        }
    }

    /** @return string[] */
    private static function topics(object $o): array
    {
        $t = json_decode((string)($o->topics ?? '[]'), true);
        if (!is_array($t)) return [];
        $out = [];
        foreach ($t as $x) {
            $s = mb_strtolower(trim((string)$x));
            if ($s !== '') $out[] = mb_substr($s, 0, 40);
        }
        return array_slice(array_unique($out), 0, 8);
    }

    /** @return int[] */
    private static function months(object $o): array
    {
        $m = json_decode((string)($o->months ?? '[]'), true);
        if (!is_array($m)) return [];
        $out = [];
        foreach ($m as $x) {
            $i = (int)$x;
            if ($i >= 1 && $i <= 12) $out[] = $i;
        }
        return array_values(array_unique($out));
    }

    /** Vor- und Folgemonat, mit Uebergang ueber den Jahreswechsel. */
    private static function around(int $m): array
    {
        return [$m === 1 ? 12 : $m - 1, $m === 12 ? 1 : $m + 1];
    }
}
