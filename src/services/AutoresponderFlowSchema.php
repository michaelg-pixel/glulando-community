<?php
/**
 * AutoresponderFlowSchema v2.0 (25.09.2026)
 * v2.0: STARTELEMENT "GEWINNSPIEL AUSGELOST" (start_raffle). Schreibt nach
 *       der Ziehung die Teilnehmer eines Gewinnspiels ein — wahlweise alle
 *       oder nur die Nicht-Gewinner (`who` = all|losers). Typisch: Mail
 *       "Gewinner steht fest" plus erstes Angebot an alle, die leer
 *       ausgegangen sind; die Gewinner laufen ueber den Gewinner-Tag.
 *       Eingeschrieben wird von ArRaffleStartService (Cron) aus der bei der
 *       Ziehung eingefrorenen Teilnehmerliste — nicht aus dem aktuellen Tag,
 *       sonst kaemen Nachzuegler nach Teilnahmeschluss mit hinein.
 * v1.9: STARTELEMENT "LINK GEKLICKT" (start_click). Ein Klick auf einen
 *       bestimmten Link in irgendeiner Kampagnen-Mail des Kontos schreibt
 *       den Kontakt in diese Kampagne ein — z. B. Interesse an Angebot B
 *       in der Strecke zu Angebot A. Spaeter starten = "Warten" direkt
 *       hinter den Start haengen.
 *       Erkannt wird wie bei `clicked_url` ueber ein Textstueck der
 *       Adresse. Mindestens 3 Zeichen und kein reines "https"/"www": ein
 *       zu kurzes Stueck traefe auf fast jeden Klick zu und schriebe die
 *       halbe Liste ein.
 *       Eingeschrieben wird von ArClickStartService (Cron), nicht vom
 *       Runner — Bot-Klicks muessen erst aussortiert sein.
 *
 * v1.8: BEDINGUNG "GEKAUFT" AUF EIN BESTIMMTES PRODUKT. Die Weiche fragte
 *       bisher nur "hat dieser Kontakt ueberhaupt irgendwann etwas
 *       gekauft". Wer zwei Produkte verkauft, konnte damit nicht trennen:
 *       ein Kaeufer von Produkt A galt in der Verkaufsstrecke fuer
 *       Produkt B als Kunde und rutschte in den Ja-Weg — also in die
 *       Auslieferung eines Produkts, das er nie gekauft hat.
 *       Neu: `product_id` bei `check = purchased`. Leer bleibt die alte
 *       Bedeutung (irgendein Kauf), damit bestehende Ablaeufe sich nicht
 *       stillschweigend aendern.
 *       Die Angabe wird NICHT erzwungen — anders als bei `clicked_url`,
 *       wo eine leere Angabe auf alles oder nichts zutraefe. Hier ist
 *       "irgendein Kauf" eine sinnvolle Frage.
 *
 * v1.7: SECHS ELEMENTE AUS DER PALETTE GENOMMEN. `push`, `grant`,
 *       `webhook`, `flow_start`, `flow_stop` und `notify_owner` standen im
 *       Katalog, waren aber an keiner Stelle umgesetzt: der Runner kennt
 *       sie nicht (er schaltet stillschweigend zum naechsten Element
 *       weiter) und der Node-Editor hat keine Felder dafuer ("Dieses
 *       Element hat keine Einstellungen"). Wer sie benutzt hat, hat einen
 *       Ablauf gebaut, der aussieht als funktioniere er.
 *
 *       AUSGEBLENDET STATT UMGESETZT: jedes dieser Elemente ist ein
 *       eigenes Vorhaben (Push braucht ein Nutzerkonto, das ein blosser
 *       Kontakt nicht hat; Freischalten braucht Kurs- und Space-Rechte;
 *       Webhook braucht eine Absicherung gegen interne Adressen). Ein
 *       halb gebautes Element ist schlimmer als keines.
 *
 *       DIE REINIGUNGSREGELN DER SECHS BLEIBEN STEHEN — sie kosten
 *       nichts und die Elemente koennen ohne Suchen wieder eingehaengt
 *       werden. Bestehende Ablaeufe sind nicht betroffen: kein
 *       gespeicherter Knoten hat einen dieser Typen.
 *
 *       Verkettung von Kampagnen laeuft weiterhin ueber Tags: "Tag setzen"
 *       am Ende der einen, "Tag wird vergeben" als Start der naechsten.
 *       Das ist umgesetzt, sichtbar und nachvollziehbar.
 *
 * v1.6: BEDINGUNG AUF EINEN BESTIMMTEN LINK. Bisher kannte die Bedingung
 *       nur "irgendein Klick in irgendeiner Mail dieser Kampagne". Wer
 *       zwei Angebote in einer Strecke bewirbt, konnte die beiden Gruppen
 *       damit nicht trennen. Neu: `clicked_url` mit `url_contains` — ein
 *       Textstueck, das in der angeklickten Adresse vorkommen muss
 *       (z. B. "/partner/"). Bewusst ein Teilstueck und keine ganze URL:
 *       Kampagnen-, Partner- und Sitzungsparameter haengen sonst hinten
 *       dran und keine Adresse waere je exakt gleich.
 *       Die Pruefung verlangt das Textstueck, denn eine leere Angabe
 *       traefe entweder auf alles oder auf nichts zu — beides waere eine
 *       stille Fehlfunktion statt einer Fehlermeldung.
 * v1.5: ANGEBOTSMOTOR. Neuer Knoten `offer_engine`. Er steht fuer eine
 *       Dauer-Kampagne, die nicht aus einer festen Mailkette besteht,
 *       sondern bei jedem Versandtermin neu entscheidet, welches Angebot
 *       aus der Bibliothek zu diesem Kontakt passt. Ein fester Graph
 *       koennte das nicht: bei hundert Angeboten gibt es zu viele moegliche
 *       Reihenfolgen, um sie als Elemente zu zeichnen.
 *       Der Motor zaehlt in validate() als Mailquelle — sonst verweigerte
 *       die Pruefung eine Kampagne, die sehr wohl sendet.
 * v1.4: SAISON-KNOTEN. Ein neuer Knoten `season` haengt einen Monatsblock
 *       an einen Kalendermonat: ja = senden (ggf. nach Warten bis zum
 *       Monatsersten), nein = ueberspringen. Damit steigt jeder Kontakt
 *       einer Jahres-Kampagne im richtigen Monat ein — ohne ihn wuerde
 *       jemand, der im Juni zustimmt, die Neujahrs-Strecke im Juni
 *       bekommen. Rechnung in ArSeasonNode.
 *       Dazu bekommt `end` ein optionales `restart`: die Kette darf von
 *       vorn beginnen, sonst endet eine Jahres-Kampagne im Dezember
 *       endgueltig und der Kontakt sieht nie einen Januar-Block.
 *       MAX_NODES auf 80: zwoelf Monatsbloecke brauchen mehr Platz.
 * v1.3: start_doi bekommt eine optionale `form_id`. Bisher startete das
 *       Element fuer JEDE bestaetigte Anmeldung des Mandanten — wer zwei
 *       Freebies mit zwei Kampagnen betreibt, bekam beide Abfolgen an
 *       jeden Kontakt. 0 = wie bisher, jede Anmeldung.
 * v1.2: Sequenz-Element — mehrere Mails samt Abstaenden in einem Knoten.
 * v1.1: Acht weitere Aufgabenelemente — Push, Kampagne starten/stoppen,
 *       Webhook, A/B-Split, Warten bis Zeitpunkt, Zugang freischalten,
 *       Benachrichtigung an den Betreiber.
 *
 * Bauplan der grafischen Kampagnen: Knotenkatalog, Reinigung und Pruefung.
 *
 * WARUM GETRENNT VOM SERVICE: der Katalog steuert Palette, erlaubte Ports und
 * Validierung gleichzeitig. Er wird auch vom Hermes-Generator (Phase 4) und
 * vom Runner (Phase 3) gebraucht — dort ohne jeden Datenbankzugriff.
 * Diese Klasse ist deshalb bewusst zustandslos.
 *
 * WARUM DER SPLIT yes/no BENUTZT: die Buehne zeichnet zwei Ausgaenge fest
 * als linken und rechten Port. Ein eigenes Portpaar (a/b) haette dort Kanten
 * erzeugt, die diese Pruefung anschliessend verwirft. Beschriftet wird der
 * Split in der Oberflaeche mit A und B.
 *
 * WARUM DIE SEQUENZ KEINE VERZWEIGUNG KANN: sie ersetzt die lange Kette aus
 * Mail/Warten/Mail. Sobald ein Element beides koennte, waere die Uebersicht
 * wieder dahin — verzweigt wird ausserhalb, mit Bedingung oder Split.
 */

namespace Glulando\Services;

class AutoresponderFlowSchema
{
    /**
     * Zwoelf Monatsbloecke einer Jahres-Kampagne belegen allein rund 35
     * Knoten. 60 waere dafuer zu knapp; oberhalb von 80 wird die Buehne
     * auf dem Telefon unbedienbar.
     */
    public const MAX_NODES = 80;

    /** Hoechstens so viele Mails in einer Sequenz — darueber wird sie unpflegbar. */
    public const MAX_SEQ_STEPS = 20;

    /** Start-Knoten: genau einer je Kampagne. */
    private const EVENTS = ['start_doi', 'start_tag', 'start_purchase', 'start_click', 'start_raffle',
                            'start_manual'];

    /** Erlaubte Pruefungen der Bedingung. */
    private const CHECKS = ['opened', 'clicked', 'clicked_url', 'has_tag', 'purchased'];

    /**
     * Katalog der Knoten. Steuert Palette, Ports und Pruefung gleichzeitig —
     * damit Oberflaeche und Backend nicht auseinanderlaufen koennen.
     *
     * WAS HIER STEHT, MUSS DER RUNNER KOENNEN. Siehe v1.7: ein Element im
     * Katalog, das ArFlowRunnerService nicht verarbeitet, wird kommentarlos
     * uebersprungen — und niemand merkt es.
     * start_click (v1.9) und start_raffle (v2.0) brauchen im Runner keinen
     * eigenen Fall: Start-Knoten schalten dort ohnehin nur ueber 'out'
     * weiter. Eingeschrieben wird von ArClickStartService bzw.
     * ArRaffleStartService.
     */
    public static function catalog(): array
    {
        return [
            ['type' => 'start_doi',      'group' => 'event',  'label' => "Anmeldung best\u{00E4}tigt",
             'hint' => "Startet nach Klick im Best\u{00E4}tigungslink.", 'ports' => ['out']],
            ['type' => 'start_tag',      'group' => 'event',  'label' => 'Tag wird vergeben',
             'hint' => 'Startet, sobald der Kontakt diesen Tag bekommt.', 'ports' => ['out']],
            ['type' => 'start_purchase', 'group' => 'event',  'label' => "Kauf \u{00FC}ber Digistore24",
             'hint' => 'Startet bei verbuchtem Kauf.', 'ports' => ['out']],
            ['type' => 'start_click',    'group' => 'event',  'label' => 'Link geklickt',
             'hint' => 'Startet, wenn ein Kontakt einen bestimmten Link in einer Kampagnen-Mail klickt.',
             'ports' => ['out']],
            ['type' => 'start_raffle',   'group' => 'event',  'label' => 'Gewinnspiel ausgelost',
             'hint' => "Startet nach der Ziehung f\u{00FC}r die Teilnehmer eines Gewinnspiels.",
             'ports' => ['out']],
            ['type' => 'start_manual',   'group' => 'event',  'label' => 'Nur manuell',
             'hint' => 'Du buchst Kontakte selbst ein.', 'ports' => ['out']],

            ['type' => 'sequence',   'group' => 'action', 'label' => 'E-Mail-Sequenz',
             'hint' => "Mehrere Mails mit Abst\u{00E4}nden in einem Element.", 'ports' => ['out']],
            ['type' => 'mail',       'group' => 'action', 'label' => 'E-Mail senden',
             'hint' => '{name} wird durch den Vornamen ersetzt.', 'ports' => ['out']],
            ['type' => 'offer_engine', 'group' => 'action', 'label' => 'Angebotsmotor',
             'hint' => "W\u{00E4}hlt laufend das passende Angebot je Kontakt.", 'ports' => ['out']],
            ['type' => 'wait',       'group' => 'action', 'label' => 'Warten',
             'hint' => 'Pause vor dem naechsten Schritt.', 'ports' => ['out']],
            ['type' => 'wait_until', 'group' => 'action', 'label' => 'Warten bis Zeitpunkt',
             'hint' => 'Wartet auf Wochentag und Uhrzeit.', 'ports' => ['out']],
            ['type' => 'season',     'group' => 'action', 'label' => 'Saison (Monat)',
             'hint' => "Ja = im Monat senden, Nein = Block \u{00FC}berspringen.",
             'ports' => ['yes', 'no']],
            ['type' => 'tag_add',    'group' => 'action', 'label' => 'Tag setzen',
             'hint' => "Markiert den Kontakt \u{2014} startet Kampagnen mit diesem Tag.",
             'ports' => ['out']],
            ['type' => 'tag_remove', 'group' => 'action', 'label' => 'Tag entfernen',
             'hint' => 'Nimmt eine Markierung zurueck.', 'ports' => ['out']],
            ['type' => 'condition',  'group' => 'action', 'label' => 'Bedingung',
             'hint' => 'Teilt den Weg in Ja und Nein.', 'ports' => ['yes', 'no']],
            ['type' => 'split',      'group' => 'action', 'label' => 'A/B-Split',
             'hint' => 'Teilt den Strom zufaellig in zwei Wege.', 'ports' => ['yes', 'no']],
            ['type' => 'end',        'group' => 'action', 'label' => 'Ende',
             'hint' => 'Kontakt verlaesst die Kampagne.', 'ports' => []],
        ];
    }

    public static function ports(string $type): ?array
    {
        foreach (self::catalog() as $c) {
            if ($c['type'] === $type) return $c['ports'];
        }
        return null;
    }

    /**
     * Taugt das Textstueck als Klick-Kennung? Zu kurz oder nur ein
     * Adressbestandteil wie "https" traefe auf nahezu jeden Klick zu.
     */
    public static function usableNeedle(string $needle): bool
    {
        $n = trim($needle);
        if (mb_strlen($n) < 3) return false;
        return !preg_match('~^(https?:?/{0,2}|www\.?|\.?(de|com|net|org))$~i', $n);
    }

    /** Formale Reinigung: unbekannte Typen, Ports und Kanten ins Nichts fliegen raus. */
    public static function sanitize(array $nodes, array $edges): array
    {
        if (count($nodes) > self::MAX_NODES) {
            return ['ok' => false, 'msg' => 'Zu viele Elemente (max. ' . self::MAX_NODES . ').'];
        }

        $outNodes = [];
        $keys = [];
        foreach ($nodes as $n) {
            $key  = preg_replace('/[^a-z0-9_-]/i', '', (string)($n['key'] ?? ''));
            $type = (string)($n['type'] ?? '');
            if ($key === '' || isset($keys[$key]) || self::ports($type) === null) continue;
            $keys[$key] = true;
            $outNodes[] = [
                'key'    => mb_substr($key, 0, 24),
                'type'   => $type,
                'config' => self::cleanConfig($type, $n['config'] ?? []),
                'x'      => max(0, min(20000, (int)($n['x'] ?? 0))),
                'y'      => max(0, min(20000, (int)($n['y'] ?? 0))),
            ];
        }
        if (!$outNodes) return ['ok' => false, 'msg' => 'Kein Element vorhanden.'];

        $types = array_column($outNodes, 'type', 'key');
        $outEdges = [];
        $seen = [];
        foreach ($edges as $e) {
            $from = (string)($e['from'] ?? '');
            $to   = (string)($e['to'] ?? '');
            $port = (string)($e['port'] ?? 'out');
            if (!isset($types[$from], $types[$to]) || $from === $to) continue;
            $allowed = self::ports($types[$from]) ?: [];
            if (!in_array($port, $allowed, true)) continue;
            $sig = $from . '|' . $port;
            if (isset($seen[$sig])) continue; // je Ausgang genau ein Weg
            $seen[$sig] = true;
            $outEdges[] = ['from' => $from, 'port' => $port, 'to' => $to];
        }

        return ['ok' => true, 'nodes' => $outNodes, 'edges' => $outEdges];
    }

    /** Inhaltliche Pruefung — entscheidet, ob aktiviert werden darf. */
    public static function validate(array $nodes, array $edges): array
    {
        $starts = array_filter($nodes, static fn($n) => in_array($n['type'], self::EVENTS, true));
        if (count($starts) === 0) return ['ok' => false, 'msg' => 'Es fehlt ein Startelement.'];
        if (count($starts) > 1)   return ['ok' => false, 'msg' => 'Es darf nur ein Startelement geben.'];

        $mails = array_filter($nodes, static fn($n) => $n['type'] === 'mail');
        $seqs  = array_filter($nodes, static fn($n) => $n['type'] === 'sequence');
        // Der Angebotsmotor sendet ebenfalls — seine Texte stehen nur nicht
        // im Ablauf, sondern in der Bibliothek der Kampagne.
        $engines = array_filter($nodes, static fn($n) => $n['type'] === 'offer_engine');
        if (!$mails && !$seqs && !$engines) {
            return ['ok' => false, 'msg' => 'Ohne E-Mail sendet die Kampagne nichts.'];
        }

        foreach ($mails as $m) {
            if (trim((string)($m['config']['subject'] ?? '')) === ''
                || trim((string)($m['config']['body_html'] ?? '')) === '') {
                return ['ok' => false, 'msg' => 'Eine E-Mail hat noch keinen Betreff oder Text.'];
            }
        }
        foreach ($seqs as $s) {
            $steps = $s['config']['steps'] ?? [];
            if (!$steps) return ['ok' => false, 'msg' => 'Eine Sequenz enthaelt noch keine Mail.'];
            foreach ($steps as $st) {
                if (trim((string)($st['subject'] ?? '')) === ''
                    || trim((string)($st['body_html'] ?? '')) === '') {
                    return ['ok' => false,
                        'msg' => 'Eine Mail in der Sequenz hat keinen Betreff oder Text.'];
                }
            }
        }
        foreach ($engines as $e) {
            if (!($e['config']['days'] ?? [])) {
                return ['ok' => false, 'msg' => 'Dem Angebotsmotor fehlt mindestens ein Versandtag.'];
            }
        }
        foreach ($nodes as $n) {
            if ($n['type'] === 'start_tag' && ($n['config']['tag'] ?? '') === '') {
                return ['ok' => false, 'msg' => 'Dem Startelement fehlt der Tag.'];
            }
            if ($n['type'] === 'start_click'
                && !self::usableNeedle((string)($n['config']['url_contains'] ?? ''))) {
                return ['ok' => false,
                    'msg' => 'Dem Startelement fehlt ein eindeutiger Textteil des Links '
                        . '(mind. 3 Zeichen, z. B. ?ref=webinar).'];
            }
            if ($n['type'] === 'start_raffle' && (int)($n['config']['raffle_id'] ?? 0) <= 0) {
                return ['ok' => false, 'msg' => 'Dem Startelement fehlt das Gewinnspiel.'];
            }
            if (in_array($n['type'], ['tag_add', 'tag_remove'], true)
                && ($n['config']['tag'] ?? '') === '') {
                return ['ok' => false, 'msg' => 'Einem Tag-Element fehlt der Tag.'];
            }
            // Ohne Textstueck traefe die Pruefung auf alles oder nichts zu.
            if ($n['type'] === 'condition'
                && ($n['config']['check'] ?? '') === 'clicked_url'
                && trim((string)($n['config']['url_contains'] ?? '')) === '') {
                return ['ok' => false,
                    'msg' => 'Der Bedingung fehlt der Textteil des Links (z. B. /partner/).'];
            }
            if ($n['type'] === 'condition'
                && ($n['config']['check'] ?? '') === 'has_tag'
                && ($n['config']['tag'] ?? '') === '') {
                return ['ok' => false, 'msg' => 'Der Bedingung fehlt der Tag.'];
            }
        }

        $start = array_values($starts)[0]['key'];
        $next = [];
        foreach ($edges as $e) $next[$e['from']][] = $e['to'];

        // Erreichbarkeit: Breitensuche vom Start.
        $seen  = [$start => true];
        $queue = [$start];
        while ($queue) {
            $cur = array_shift($queue);
            foreach ($next[$cur] ?? [] as $to) {
                if (isset($seen[$to])) continue;
                $seen[$to] = true;
                $queue[] = $to;
            }
        }
        if (count($seen) < count($nodes)) {
            return ['ok' => false, 'msg' => 'Nicht alle Elemente sind mit dem Start verbunden.'];
        }

        // Kreise: Kahn-Verfahren. Bleibt etwas uebrig, laeuft der Ablauf im Kreis.
        $indeg = [];
        foreach ($seen as $k => $_) $indeg[$k] = 0;
        foreach ($edges as $e) {
            if (isset($indeg[$e['to']])) $indeg[$e['to']]++;
        }
        $queue = [];
        foreach ($indeg as $k => $d) if ($d === 0) $queue[] = $k;
        $done = 0;
        while ($queue) {
            $cur = array_shift($queue);
            $done++;
            foreach ($next[$cur] ?? [] as $to) {
                if (--$indeg[$to] === 0) $queue[] = $to;
            }
        }
        if ($done < count($seen)) {
            return ['ok' => false, 'msg' => "Der Ablauf l\u{00E4}uft im Kreis."];
        }
        return ['ok' => true, 'msg' => 'Bereit.'];
    }

    // ────────────────────────────────────────────── intern

    /**
     * Die Regeln fuer push/grant/webhook/flow_start/flow_stop/notify_owner
     * bleiben stehen, obwohl die Elemente seit v1.7 nicht mehr im Katalog
     * sind: sie kosten nichts und ersparen bei einer spaeteren Umsetzung
     * das Nachbauen. Erreicht werden sie derzeit nicht — sanitize() wirft
     * unbekannte Typen vorher weg.
     */
    private static function cleanConfig(string $type, $cfg): array
    {
        $c = is_array($cfg) ? $cfg : [];
        switch ($type) {
            case 'start_tag':
            case 'tag_add':
            case 'tag_remove':
                $tag = TagService::normalizeKey((string)($c['tag'] ?? ''));
                return $tag !== '' ? ['tag' => $tag] : [];

            case 'start_purchase':
                return ['product_id' => mb_substr(trim((string)($c['product_id'] ?? '')), 0, 40)];

            // Textstueck der Adresse, wie bei der Bedingung clicked_url.
            case 'start_click':
                return ['url_contains' => mb_substr(trim((string)($c['url_contains'] ?? '')), 0, 120)];

            // Gewinnspiel + Zielgruppe. Unbekannte Zielgruppe faellt auf
            // "losers" — an die Gewinner geht meist eine eigene Mail.
            case 'start_raffle':
                return [
                    'raffle_id' => max(0, (int)($c['raffle_id'] ?? 0)),
                    'who'       => ($c['who'] ?? 'losers') === 'all' ? 'all' : 'losers',
                ];

            // 0 = jede bestaetigte Anmeldung. Eine Nummer bindet die Kampagne
            // an genau EIN Anmeldeformular — sonst bekommt ein Kontakt, der
            // sich fuer Freebie A eintraegt, auch die Kampagne zu Freebie B.
            case 'start_doi':
                return ['form_id' => max(0, (int)($c['form_id'] ?? 0))];

            case 'mail':
                return [
                    'subject'   => mb_substr(trim((string)($c['subject'] ?? '')), 0, 200),
                    'body_html' => mb_substr(trim((string)($c['body_html'] ?? '')), 0, 20000),
                    'cta_url'   => mb_substr(trim((string)($c['cta_url'] ?? '')), 0, 500),
                    'cta_text'  => mb_substr(trim((string)($c['cta_text'] ?? '')), 0, 100),
                ];

            /**
             * Versandtage als ISO-Wochentage (1 = Montag). Ohne mindestens
             * einen Tag saende der Motor nie — deshalb faellt eine leere
             * Auswahl auf Montag, Dienstag, Donnerstag, Freitag zurueck.
             * Samstag und Sonntag sind erlaubt, aber nicht vorgegeben.
             */
            case 'offer_engine':
                $days = [];
                foreach ((is_array($c['days'] ?? null) ? $c['days'] : []) as $d) {
                    $v = (int)$d;
                    if ($v >= 1 && $v <= 7) $days[] = $v;
                }
                $days = array_values(array_unique($days));
                sort($days);
                return [
                    'days' => $days ?: [1, 2, 4, 5],
                    'hour' => max(0, min(23, (int)($c['hour'] ?? 9))),
                ];

            // Der Abstand gilt jeweils zur vorherigen Mail. 0 heisst: sofort.
            case 'sequence':
                $raw = is_array($c['steps'] ?? null) ? $c['steps'] : [];
                $steps = [];
                foreach ($raw as $s) {
                    if (!is_array($s)) continue;
                    $subject = mb_substr(trim((string)($s['subject'] ?? '')), 0, 200);
                    $body    = mb_substr(trim((string)($s['body_html'] ?? '')), 0, 20000);
                    if ($subject === '' && $body === '') continue;
                    $unit = in_array(($s['delay_unit'] ?? 'days'), ['minutes', 'hours', 'days'], true)
                        ? (string)$s['delay_unit'] : 'days';
                    $steps[] = [
                        'subject'      => $subject,
                        'body_html'    => $body,
                        'cta_url'      => mb_substr(trim((string)($s['cta_url'] ?? '')), 0, 500),
                        'cta_text'     => mb_substr(trim((string)($s['cta_text'] ?? '')), 0, 100),
                        'delay_amount' => max(0, min(365, (int)($s['delay_amount'] ?? 0))),
                        'delay_unit'   => $unit,
                    ];
                    if (count($steps) >= self::MAX_SEQ_STEPS) break;
                }
                return ['steps' => $steps];

            case 'wait':
                $unit = in_array(($c['unit'] ?? 'days'), ['minutes', 'hours', 'days'], true)
                    ? (string)$c['unit'] : 'days';
                $amt  = max(1, min(365, (int)($c['amount'] ?? 1)));
                return ['amount' => $amt, 'unit' => $unit];

            // 0 = jeder Tag. 1..7 = Montag bis Sonntag (ISO-Zaehlung).
            case 'wait_until':
                return [
                    'weekday' => max(0, min(7, (int)($c['weekday'] ?? 0))),
                    'hour'    => max(0, min(23, (int)($c['hour'] ?? 9))),
                ];

            // Der Tag bleibt bei 28 gedeckelt: der Februar hat nie mehr, und
            // ein 31. April rutschte in DateTime stillschweigend in den Mai.
            case 'season':
                return [
                    'month' => max(1, min(12, (int)($c['month'] ?? 1))),
                    'day'   => max(1, min(28, (int)($c['day'] ?? 1))),
                    'hour'  => max(0, min(23, (int)($c['hour'] ?? 9))),
                ];

            /**
             * `clicked_url` traegt zusaetzlich ein Textstueck der Adresse.
             * Absichtlich ein Teilstueck: an echten Links haengen Kampagnen-,
             * Partner- und Sitzungsparameter, eine exakte Adresse traefe
             * deshalb praktisch nie zu.
             *
             * `purchased` traegt optional eine Produkt-Id. Leer = irgendein
             * Kauf (so war es bis v1.7). Mit Angabe zaehlt nur genau dieses
             * Produkt — sonst gilt der Kaeufer von Produkt A in der Strecke
             * fuer Produkt B faelschlich als Kunde.
             */
            case 'condition':
                $check = in_array(($c['check'] ?? 'opened'), self::CHECKS, true)
                    ? (string)$c['check'] : 'opened';
                $out = ['check' => $check, 'within_hours' => max(1, min(720, (int)($c['within_hours'] ?? 48)))];
                if ($check === 'has_tag') $out['tag'] = TagService::normalizeKey((string)($c['tag'] ?? ''));
                if ($check === 'clicked_url') {
                    $out['url_contains'] = mb_substr(trim((string)($c['url_contains'] ?? '')), 0, 120);
                }
                if ($check === 'purchased') {
                    $out['product_id'] = mb_substr(trim((string)($c['product_id'] ?? '')), 0, 40);
                }
                return $out;

            // Anteil, der ueber den A-Ausgang laeuft. 100 waere kein Split.
            case 'split':
                return ['percent' => max(1, min(99, (int)($c['percent'] ?? 50)))];

            case 'push':
                return [
                    'title' => mb_substr(trim((string)($c['title'] ?? '')), 0, 60),
                    'body'  => mb_substr(trim((string)($c['body'] ?? '')), 0, 160),
                    'url'   => mb_substr(trim((string)($c['url'] ?? '')), 0, 300),
                ];

            case 'grant':
                $kind = in_array(($c['kind'] ?? 'course'), ['course', 'space'], true)
                    ? (string)$c['kind'] : 'course';
                return ['kind' => $kind, 'ref_id' => max(0, (int)($c['ref_id'] ?? 0))];

            // Nur https: ein Webhook traegt Kontaktdaten, unverschluesselt
            // waere das ein Datenschutzproblem, kein Komfortproblem.
            case 'webhook':
                $u = trim((string)($c['url'] ?? ''));
                if (!preg_match('~^https://~i', $u)) $u = '';
                return ['url' => mb_substr($u, 0, 500)];

            case 'flow_start':
            case 'flow_stop':
                return ['flow_id' => max(0, (int)($c['flow_id'] ?? 0))];

            case 'notify_owner':
                $ch = in_array(($c['channel'] ?? 'mail'), ['mail', 'push'], true)
                    ? (string)$c['channel'] : 'mail';
                return [
                    'channel' => $ch,
                    'text'    => mb_substr(trim((string)($c['text'] ?? '')), 0, 200),
                ];

            // 0 = endgueltig Schluss (Normalfall). Eine Zahl erlaubt so viele
            // weitere Durchlaeufe — gedacht fuer Jahres-Kampagnen, die im
            // Dezember sonst enden und nie einen Januar-Block zeigen.
            // Die Obergrenze verhindert eine Dauerschleife bei Fehlbedienung.
            case 'end':
                return ['restart' => max(0, min(5, (int)($c['restart'] ?? 0)))];
        }
        return [];
    }
}
