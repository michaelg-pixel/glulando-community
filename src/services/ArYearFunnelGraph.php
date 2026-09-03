<?php
/**
 * ArYearFunnelGraph v1.1 (03.09.2026)
 * v1.1: BEGRUESSUNGSMAIL NEU. Die erste Fassung kuendigte an, was folgt:
 *       "ab jetzt bekommst du regelmaessig Empfehlungen von mir". Das ist
 *       ein Satz, den ein Leser nur braucht, um sich abzumelden — er sagt
 *       "hier kommt Werbung", noch bevor irgendein Nutzen sichtbar war.
 *       Die neue Fassung nennt den Nutzen und laesst eine Frage offen, die
 *       die erste Angebotsmail aufgreift. Kein Wort ueber Empfehlungen,
 *       keine Aufzaehlung von Produkten.
 *
 * Bauplan der Dauer-Kampagne (Angebotsmotor).
 *
 * DER ABLAUF — drei Abschnitte:
 *
 *  1) EINSTIEG UND ERSTE SORTIERUNG
 *     Start -> Tag -> Begruessungsmail -> 2 Tage warten
 *           -> geoeffnet?  ja: Tag "aktiv"   nein: Tag "still"
 *     Die Sortierung passiert VOR dem Motor, weil sie danach zu spaet kaeme:
 *     im Motor steht ein Kontakt monatelang.
 *
 *  2) ANGEBOTSMOTOR
 *     Waehlt bei jedem Versandtermin selbst das passende Angebot aus der
 *     Bibliothek. Der Kontakt bleibt hier stehen, bis der Motor nichts mehr
 *     zu tun hat — das ist der Dauerteil der Kampagne.
 *
 *  3) AUSWERTUNG UND NEUSTART
 *     gekauft?   ja  -> Tag "kunde", Funnel-Tag entfernen, Ende
 *                nein-> geklickt?  ja  -> Tag "interessiert", Ende MIT
 *                                         Neustart (bis zu 5 Runden)
 *                                  nein-> Tag "kalt", Ende mit einer
 *                                         weiteren Runde
 *
 * WARUM DER NEUSTART UEBER `end.restart` LAEUFT UND NICHT UEBER EINE KANTE
 * ZURUECK ZUM START: die Pruefung verwirft jeden Ablauf, der im Kreis
 * laeuft — sonst koennte eine Fehlkonfiguration einen Kontakt in Sekunden
 * hundertfach anschreiben. Der Runner kennt dafuer `restart` und setzt den
 * Lauf sauber zurueck, samt Zaehler gegen Endlosschleifen.
 *
 * WARUM KALTE KONTAKTE NUR EINE WEITERE RUNDE BEKOMMEN: wer in Monaten
 * nichts geoeffnet und nichts geklickt hat, wird es auch in Runde drei
 * nicht tun. Weiterzusenden kostet nur Zustellbarkeit.
 */

namespace Glulando\Services;

class ArYearFunnelGraph
{
    private const X_MID = 300;

    /**
     * @param int[] $days ISO-Wochentage des Motors
     * @return array{nodes:array,edges:array,tags:array}
     */
    public static function build(string $start, string $name, array $days, int $hour,
                                 int $webappId = 0): array
    {
        $slug = TagService::normalizeKey($name) ?: 'dauer';
        $t = [
            'run'    => mb_substr('funnel-' . $slug, 0, 40),
            'aktiv'  => mb_substr($slug . '-aktiv', 0, 40),
            'still'  => mb_substr($slug . '-still', 0, 40),
            'kunde'  => mb_substr($slug . '-kunde', 0, 40),
            'warm'   => mb_substr($slug . '-interessiert', 0, 40),
            'kalt'   => mb_substr($slug . '-kalt', 0, 40),
        ];
        if ($webappId > 0) self::ensureTags($webappId, $t);

        $n = [];
        $n[] = self::node('n1', $start, [], self::X_MID, 40);
        $n[] = self::node('n2', 'tag_add', ['tag' => $t['run']], self::X_MID, 180);
        $n[] = self::node('n3', 'mail', self::welcome(), self::X_MID, 320);
        $n[] = self::node('n4', 'wait', ['amount' => 2, 'unit' => 'days'], self::X_MID, 460);
        $n[] = self::node('n5', 'condition',
            ['check' => 'opened', 'within_hours' => 72], self::X_MID, 600);
        $n[] = self::node('n6', 'tag_add', ['tag' => $t['aktiv']], 80, 740);
        $n[] = self::node('n7', 'tag_add', ['tag' => $t['still']], 520, 740);
        $n[] = self::node('n8', 'offer_engine',
            ['days' => $days, 'hour' => $hour], self::X_MID, 880);
        $n[] = self::node('n9', 'condition',
            ['check' => 'purchased', 'within_hours' => 168], self::X_MID, 1020);

        // Ja-Weg: Kunde. Der Funnel-Tag faellt weg, damit kein zweiter
        // Ablauf ihn spaeter als Interessenten wieder einsammelt.
        $n[] = self::node('n10', 'tag_add', ['tag' => $t['kunde']], 40, 1160);
        $n[] = self::node('n11', 'tag_remove', ['tag' => $t['run']], 40, 1300);
        $n[] = self::node('n12', 'end', ['restart' => 0], 40, 1440);

        // Nein-Weg: hat er wenigstens geklickt?
        $n[] = self::node('n13', 'condition',
            ['check' => 'clicked', 'within_hours' => 336], 560, 1160);
        $n[] = self::node('n14', 'tag_add', ['tag' => $t['warm']], 420, 1300);
        $n[] = self::node('n15', 'end', ['restart' => 5], 420, 1440);
        $n[] = self::node('n16', 'tag_add', ['tag' => $t['kalt']], 740, 1300);
        $n[] = self::node('n17', 'end', ['restart' => 1], 740, 1440);

        $e = [
            ['n1', 'out', 'n2'],
            ['n2', 'out', 'n3'],
            ['n3', 'out', 'n4'],
            ['n4', 'out', 'n5'],
            ['n5', 'yes', 'n6'],
            ['n5', 'no',  'n7'],
            ['n6', 'out', 'n8'],
            ['n7', 'out', 'n8'],
            ['n8', 'out', 'n9'],
            ['n9', 'yes', 'n10'],
            ['n9', 'no',  'n13'],
            ['n10', 'out', 'n11'],
            ['n11', 'out', 'n12'],
            ['n13', 'yes', 'n14'],
            ['n13', 'no',  'n16'],
            ['n14', 'out', 'n15'],
            ['n16', 'out', 'n17'],
        ];

        $edges = [];
        foreach ($e as $x) $edges[] = ['from' => $x[0], 'port' => $x[1], 'to' => $x[2]];

        return ['nodes' => $n, 'edges' => $edges, 'tags' => array_values($t)];
    }

    // ────────────────────────────────────────────── intern

    private static function node(string $key, string $type, array $cfg, int $x, int $y): array
    {
        return ['key' => $key, 'type' => $type, 'config' => $cfg, 'x' => $x, 'y' => $y];
    }

    /**
     * Die erste Mail hat genau eine Aufgabe: geoeffnet werden — davon haengt
     * die erste Sortierung ab. Deshalb kein Wort ueber Empfehlungen oder
     * Produkte, sondern ein Nutzen und eine offene Frage, die die naechste
     * Mail aufgreift. Der Platzhalter in Kursiv wird vom Nutzer ersetzt;
     * die Mails des Motors schreibt danach die KI.
     */
    private static function welcome(): array
    {
        return [
            'subject'   => 'Kurz vorweg, {name}',
            'body_html' =>
                "<p>Hallo {name},</p>" .
                "<p>gut, dass du da bist. Damit du gleich etwas davon hast: " .
                "<em>hier in einem Satz sagen, was der Leser bei dir bekommt.</em></p>" .
                "<p>Eines vorweg, weil es fast alle falsch machen: " .
                "<em>hier den haeufigsten Denkfehler in deinem Thema nennen.</em> " .
                "Warum das so ist und was stattdessen funktioniert, schreibe ich " .
                "dir in den n\u{00E4}chsten Tagen.</p>" .
                "<p>Bis dahin</p>" .
                "<p><small>Entwurf \u{2014} bitte anpassen.</small></p>",
            'cta_url'   => '',
            'cta_text'  => '',
        ];
    }

    /** Fail-silent: ohne Tag laeuft die Kampagne trotzdem. */
    private static function ensureTags(int $webappId, array $tags): void
    {
        foreach ($tags as $k) {
            try {
                TagService::ensureTag($webappId, (string)$k, null, false);
            } catch (\Throwable $e) {
                error_log('[ArYearGraph] ensureTags: ' . $e->getMessage());
            }
        }
    }
}
