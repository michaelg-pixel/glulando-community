<?php
/**
 * ArSeasonNode v1.0 (27.08.2026)
 *
 * Zeitrechnung fuer den Knoten "Saison" (Monatsblock einer Jahres-Kampagne).
 *
 * WARUM EIGENE DATEI: die Entscheidung ist die einzige Stelle im ganzen
 * Autoresponder, die mit Kalendermonaten rechnet. Im Runner waere sie
 * zwischen Mail-Versand und Tag-Logik untergegangen; hier laesst sie sich
 * einzeln lesen und spaeter ohne Risiko fuer den Versand aendern.
 *
 * DAS PROBLEM: eine Jahres-Kampagne ordnet jedem Monat ein Thema zu
 * (Januar = Vorsaetze, November = Black Friday). Alle vorhandenen Knoten
 * rechnen aber relativ ab Eintritt — ein Kontakt, der im Juni zustimmt,
 * bekaeme sonst die Neujahrs-Strecke im Juni.
 *
 * DIE LOESUNG: die Kette laeuft Januar bis Dezember. Jeder Monatsblock
 * haengt hinter einem Saison-Knoten mit zwei Ausgaengen:
 *
 *   ja   -> Block wird gesendet (ggf. nach Warten bis zum Monatsersten)
 *   nein -> Block wird uebersprungen
 *
 * Damit steigt jeder Kontakt automatisch im richtigen Kalendermonat ein,
 * ohne dass die Kampagne pro Eintrittsmonat neu gebaut werden muesste.
 *
 * DAS UEBERSPRINGEN GILT NUR FUER DEN EINSTIEG. Sobald der erste Block
 * gesendet wurde (`ctx.sn`), wird nicht mehr uebersprungen, sondern bis
 * zum naechsten Vorkommen gewartet — notfalls ins Folgejahr. Ohne diese
 * Unterscheidung wuerde ein Kontakt, der die Kette im Dezember erneut
 * durchlaeuft, alle zwoelf Monate am Stueck ueberspringen.
 */

namespace Glulando\Services;

class ArSeasonNode
{
    /**
     * @param array $cfg ['month'=>1..12,'day'=>1..28,'hour'=>0..23]
     * @param array $ctx Laufzustand; `sn` = Anzahl bereits gesendeter Bloecke
     * @return array{port:string,ts:int} ts = Wartezeitpunkt, 0 = sofort
     */
    public static function decide(array $cfg, array $ctx): array
    {
        $m = max(1, min(12, (int)($cfg['month'] ?? 1)));
        // Nur bis 28: der Februar hat in keinem Jahr mehr Tage, und ein
        // 31. April wuerde von DateTime stillschweigend in den Mai rutschen.
        $d = max(1, min(28, (int)($cfg['day'] ?? 1)));
        $h = max(0, min(23, (int)($cfg['hour'] ?? 9)));

        $tz  = new \DateTimeZone('Europe/Berlin');
        $now = new \DateTime('now', $tz);
        $t   = new \DateTime('now', $tz);
        $t->setDate((int)$now->format('Y'), $m, $d);
        $t->setTime($h, 0);

        // Termin steht noch aus: warten, dann senden.
        if ($t->getTimestamp() > time()) {
            return ['port' => 'yes', 'ts' => $t->getTimestamp()];
        }

        // Termin verstrichen, aber wir sind mitten im Monat: sofort senden.
        // Wer sich am 20. Juni eintraegt, soll den Juni-Block nicht verlieren.
        if ((int)$now->format('n') === $m) {
            return ['port' => 'yes', 'ts' => 0];
        }

        // Monat vorbei. Beim Einstieg ueberspringen, im laufenden Jahres-
        // kreislauf dagegen auf das naechste Vorkommen warten.
        if (empty($ctx['sn'])) {
            return ['port' => 'no', 'ts' => 0];
        }
        $t->modify('+1 year');
        return ['port' => 'yes', 'ts' => $t->getTimestamp()];
    }

    /** Beschriftung fuer Oberflaeche und Vorschau. */
    public static function label(array $cfg): string
    {
        $names = ['', 'Januar', 'Februar', "M\u{00E4}rz", 'April', 'Mai', 'Juni',
            'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
        $m = max(1, min(12, (int)($cfg['month'] ?? 1)));
        $d = max(1, min(28, (int)($cfg['day'] ?? 1)));
        $h = max(0, min(23, (int)($cfg['hour'] ?? 9)));
        return $d . '. ' . $names[$m] . ', ' . $h . ':00 Uhr';
    }
}
