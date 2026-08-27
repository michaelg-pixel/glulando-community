<?php
/**
 * ArFunnelGraph v1.3 (27.08.2026)
 * v1.3: NACH DER BEDINGUNG WIRD WIEDER GESENDET. Bisher endete der
 *       Ja-Weg bei einer Freebie-Kampagne nach zwei Tag-Elementen — der
 *       Kontakt hatte geklickt, also Interesse gezeigt, und bekam
 *       daraufhin nichts mehr. Das war der teuerste Punkt im ganzen
 *       Ablauf. Jetzt haengt dort `seq3`: die Strecke fuer Klicker.
 *       Der Nein-Weg hatte das ueber `seq2` schon, wurde bei `lead` aber
 *       nie gefuellt — das behebt ArFunnelAiService.
 * v1.2: WORAN DER ERFOLG GEMESSEN WIRD, IST JETZT EIGENSTAENDIG. Bisher
 *       hing es an der Funnel-Art. Das war falsch: bei einem fremden
 *       Affiliate-Produkt gibt es zwar einen Kauf, aber der IPN geht an den
 *       Verkaeufer, nicht an uns — contacts.meta.purchased bleibt leer und
 *       ALLE landen im Nein-Weg, auch die Kaeufer. Deshalb entscheidet
 *       $measure getrennt: 'purchase' (eigenes Produkt mit eingerichtetem
 *       IPN) oder 'click' (Klick auf den Angebotslink). Die Dankes-Mail
 *       haengt daran mit — "Danke fuer deinen Kauf" nach einem blossen
 *       Klick waere gelogen.
 * v1.1: ZWEI FUNNEL-ARTEN. Bei einer Freebie-/Anmeldeseite ergibt eine
 *       Kauf-Bedingung keinen Sinn — es gibt nichts zu kaufen. Dort wird
 *       stattdessen auf "Link geklickt" geprueft und in interessiert/kalt
 *       einsortiert; die Dankes-Mail nach dem Kauf entfaellt.
 *
 * Das Geruest der KI-Kampagne: Elemente und Verbindungen. Fest verdrahtet,
 * damit AutoresponderFlowSchema::validate den Ablauf nie ablehnt — kein
 * Kreis, ein Startelement, alles vom Start erreichbar.
 *
 * WARUM AUS ArFunnelAiService HERAUSGELOEST: dort geht es um Texte (Seite
 * lesen, KI, Reinigung). Hier um Struktur. Zusammen waere die Datei ueber
 * 400 Zeilen, und jede Aenderung am Geruest ein Risiko fuer die Textseite.
 *
 * VERSANDZEIT: die erste Mail geht sofort raus — wer sich gerade
 * eingetragen hat, erwartet sie jetzt. Alle weiteren laufen ueber ein
 * "Warten bis Zeitpunkt" und landen damit morgens statt um drei Uhr
 * nachts. Das wirkt, weil die Abstaende in der Sequenz ganze Tage sind:
 * einmal auf die Uhrzeit gesetzt, bleibt die ganze Kette darauf.
 */

namespace Glulando\Services;

class ArFunnelGraph
{
    /**
     * @param array  $d       Entwurf aus ArFunnelAiService::clean()
     * @param string $measure 'purchase' (eigener IPN) oder 'click'
     * @return array{nodes:array,edges:array}
     */
    public static function build(string $start, array $d, int $hour = 9,
                                 string $measure = 'purchase'): array
    {
        $hour = max(0, min(23, $hour));
        $slug = $d['tag'];
        $tLead = mb_substr('funnel-' . $slug, 0, 40);
        $tBuy  = mb_substr('kunde-' . $slug, 0, 40);
        $tNo   = mb_substr('kein-kauf-' . $slug, 0, 40);

        $seq1 = $d['seq1'];
        $first = array_shift($seq1);          // Mail 1 wird ein eigenes Element
        if ($seq1) $seq1[0]['delay_amount'] = 0;   // direkt im Zeitfenster senden

        $startCfg = [];
        if ($start === 'start_tag') {
            $startCfg = ['tag' => mb_substr('lead-' . $slug, 0, 40)];
        } elseif ($start === 'start_purchase' && ($d['product']['source'] ?? '') === 'ds24') {
            // Ohne Produkt-Id wuerde jeder beliebige Kauf die Kampagne starten.
            $startCfg = ['product_id' => $d['product']['id']];
        }

        $seq2 = $d['seq2'];
        $hasSeq2 = count($seq2) > 0;

        // Ohne eigenen IPN ist kein Kauf messbar — dann wird der Klick auf
        // den Angebotslink zum Signal. Der Runner zaehlt ihn, weil alle
        // Links in den Funnel-Mails ueber die Zaehl-Weiterleitung laufen.
        $click = $measure === 'click';
        $check = $click ? 'clicked' : 'purchased';
        if ($click) {
            $tBuy = mb_substr('interessiert-' . $slug, 0, 40);
            $tNo  = mb_substr('kalt-' . $slug, 0, 40);
        }

        // Klicker-Strecke: nur sinnvoll, wenn der Klick das Signal war. Bei
        // gemessenem Kauf steht dort die Dankes-Mail — beides zusammen waere
        // eine Verkaufsstrecke an jemanden, der bereits gekauft hat.
        $seq3 = is_array($d['seq3'] ?? null) ? $d['seq3'] : [];
        $hasSeq3 = $click && count($seq3) > 0;
        if ($hasSeq3) $seq3[0]['delay_amount'] = 0;   // sofort im Zeitfenster

        $endY = $hasSeq3 ? 2180 : 1900;

        $n = [
            ['key' => 'n1', 'type' => $start,    'config' => $startCfg, 'x' => 300, 'y' => 40],
            ['key' => 'n2', 'type' => 'tag_add', 'config' => ['tag' => $tLead], 'x' => 300, 'y' => 180],
            ['key' => 'n3', 'type' => 'mail',    'config' => self::mail($first), 'x' => 300, 'y' => 320],
            ['key' => 'n4', 'type' => 'wait_until',
             'config' => ['weekday' => 0, 'hour' => $hour], 'x' => 300, 'y' => 460],
            ['key' => 'n5', 'type' => 'sequence', 'config' => ['steps' => $seq1], 'x' => 300, 'y' => 600],
            ['key' => 'n6', 'type' => 'condition',
             'config' => ['check' => $check, 'within_hours' => 168], 'x' => 300, 'y' => 840],

            // Ja-Weg: Kaeufer bzw. Interessenten
            ['key' => 'n7', 'type' => 'tag_add',    'config' => ['tag' => $tBuy], 'x' => 40, 'y' => 1480],
            ['key' => 'n8', 'type' => 'tag_remove', 'config' => ['tag' => $tLead], 'x' => 40, 'y' => 1620],

            ['key' => 'n13', 'type' => 'tag_add',    'config' => ['tag' => $tNo], 'x' => 580, 'y' => 1480],
            ['key' => 'n14', 'type' => 'tag_remove', 'config' => ['tag' => $tLead], 'x' => 580, 'y' => 1620],
            ['key' => 'n15', 'type' => 'end',        'config' => [], 'x' => 300, 'y' => $endY],
        ];

        $e = [
            ['from' => 'n1', 'port' => 'out', 'to' => 'n2'],
            ['from' => 'n2', 'port' => 'out', 'to' => 'n3'],
            ['from' => 'n3', 'port' => 'out', 'to' => 'n4'],
            ['from' => 'n4', 'port' => 'out', 'to' => 'n5'],
            ['from' => 'n5', 'port' => 'out', 'to' => 'n6'],
            ['from' => 'n6', 'port' => 'yes', 'to' => 'n7'],
            ['from' => 'n7', 'port' => 'out', 'to' => 'n8'],
            ['from' => 'n13', 'port' => 'out', 'to' => 'n14'],
            ['from' => 'n14', 'port' => 'out', 'to' => 'n15'],
        ];

        // Was nach dem Ja-Weg passiert. Genau eine der drei Moeglichkeiten,
        // sonst haette n8 zwei Ausgaenge — sanitize wirft den zweiten weg.
        if (!$click) {
            // Dankes-Mail nur bei wirklich gemessenem Kauf.
            $n[] = ['key' => 'n9', 'type' => 'mail', 'config' => [
                'subject'   => $d['thanks']['subject'],
                'body_html' => $d['thanks']['body_html'],
                'cta_url'   => '',
                'cta_text'  => '',
            ], 'x' => 40, 'y' => 1760];
            $e[] = ['from' => 'n8', 'port' => 'out', 'to' => 'n9'];
            $e[] = ['from' => 'n9', 'port' => 'out', 'to' => 'n15'];
        } elseif ($hasSeq3) {
            // Wer geklickt hat, kennt das Angebot — hier wird vertieft.
            $n[] = ['key' => 'n16', 'type' => 'wait_until',
                'config' => ['weekday' => 0, 'hour' => $hour], 'x' => 40, 'y' => 1760];
            $n[] = ['key' => 'n17', 'type' => 'sequence',
                'config' => ['steps' => $seq3], 'x' => 40, 'y' => 1900];
            $e[] = ['from' => 'n8',  'port' => 'out', 'to' => 'n16'];
            $e[] = ['from' => 'n16', 'port' => 'out', 'to' => 'n17'];
            $e[] = ['from' => 'n17', 'port' => 'out', 'to' => 'n15'];
        } else {
            $e[] = ['from' => 'n8', 'port' => 'out', 'to' => 'n15'];
        }

        // Nachfass-Strecke nur, wenn es Mails dafuer gibt. Eine leere Sequenz
        // wuerde das Backend beim Aktivieren zu Recht ablehnen.
        if ($hasSeq2) {
            $n[] = ['key' => 'n10', 'type' => 'wait_until',
                'config' => ['weekday' => 0, 'hour' => $hour], 'x' => 580, 'y' => 1040];
            $n[] = ['key' => 'n11', 'type' => 'sequence',
                'config' => ['steps' => $seq2], 'x' => 580, 'y' => 1180];
            $n[] = ['key' => 'n12', 'type' => 'condition',
                'config' => ['check' => $check, 'within_hours' => 72], 'x' => 580, 'y' => 1340];

            $e[] = ['from' => 'n6',  'port' => 'no',  'to' => 'n10'];
            $e[] = ['from' => 'n10', 'port' => 'out', 'to' => 'n11'];
            $e[] = ['from' => 'n11', 'port' => 'out', 'to' => 'n12'];
            $e[] = ['from' => 'n12', 'port' => 'yes', 'to' => 'n7'];
            $e[] = ['from' => 'n12', 'port' => 'no',  'to' => 'n13'];
        } else {
            $e[] = ['from' => 'n6', 'port' => 'no', 'to' => 'n13'];
        }

        return ['nodes' => $n, 'edges' => $e];
    }

    /** Ein Sequenz-Schritt als eigenstaendiges Mail-Element. */
    private static function mail($s): array
    {
        $s = is_array($s) ? $s : [];
        return [
            'subject'   => (string)($s['subject'] ?? ''),
            'body_html' => (string)($s['body_html'] ?? ''),
            'cta_url'   => (string)($s['cta_url'] ?? ''),
            'cta_text'  => (string)($s['cta_text'] ?? ''),
        ];
    }
}
