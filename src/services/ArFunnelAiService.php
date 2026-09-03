<?php
/**
 * ArFunnelAiService v1.7 (03.09.2026)
 * v1.7: BRIDGE-SEITEN BRECHEN NICHT MEHR AB. Ein Digistore24-Promolink
 *       landet oft auf einer FunnelCockpit-Zwischenseite mit ~200 Zeichen
 *       Text — der Entwurf scheiterte dann an "Seite konnte nicht gelesen
 *       werden". Jetzt gilt: reicht der Seitentext nicht, wird bei einem
 *       echten DS24-Produkt die Produktseite als Textquelle nachgeladen.
 *       Liegen Produktname oder eine Nutzer-Vorgabe vor, genuegt weniger
 *       Text. Das Lesen selbst steckt in ArPageReader (folgt zusaetzlich
 *       <meta refresh>- und JS-Weiterleitungen, prueft den Host gegen SSRF).
 * v1.6: Nach der Bedingung wird wieder gesendet — seq3 fuer Klicker,
 *       seq2 fuer Nicht-Klicker. Bei einer Verkaufsseite bleibt seq2 die
 *       Nachfass-Strecke und seq3 leer (dort steht die Dankes-Mail).
 * v1.5: Messgroesse getrennt vom Funnel-Typ ('purchase' oder 'click'):
 *       bei fremden Affiliate-Produkten kommt kein IPN bei uns an.
 * v1.4: Funnel-Art wird erkannt (sale/lead) — eine Freebie-Seite braucht
 *       eine andere Strecke als eine Verkaufsseite.
 * v1.3: Geruest (Elemente/Verbindungen) liegt in ArFunnelGraph.
 * v1.2: Digistore24-Link wird erkannt (Produkt-Id, Name, Preis).
 * v1.1: Entwurf und Aufbau getrennt (draft/graph).
 *
 * Baut aus einer Angebotsseite (URL) einen kompletten Kampagnen-Graphen
 * fuer die Buehne: Tags setzen/entfernen, Sequenzen, Wartezeiten,
 * Bedingung und Abschluss.
 *
 * WARUM DIE KI NICHT DEN GRAPHEN BAUT: ein von der KI erfundener Graph
 * kann Kreise, doppelte Startelemente oder Kanten ins Nichts enthalten —
 * AutoresponderFlowSchema::validate wuerde ihn ablehnen, und der Nutzer
 * saehe nur eine Fehlermeldung. Deshalb steht das Geruest fest im Code
 * (ArFunnelGraph, immer gueltig), die KI liefert nur die Inhalte.
 *
 * WARUM KEINE LINKS AUS DER KI: Sprachmodelle erfinden URLs. Der Link zur
 * Seite wird serverseitig eingesetzt, die KI schreibt nur den Platzhalter
 * {{LINK}}.
 */

namespace Glulando\Services;

class ArFunnelAiService
{
    /**
     * Schritt 1: Seite lesen und Texte schreiben lassen.
     *
     * @return array{ok:bool,msg:string,draft?:array}
     */
    public static function draft(int $wid, string $url, string $extra = ''): array
    {
        $prod = self::product($url);
        $page = ArPageReader::text($url);

        // Promolinks landen oft auf duennen Bridge-Seiten. Der echte
        // Angebotstext steht dann auf der Digistore24-Produktseite.
        if (mb_strlen($page) < ArPageReader::MIN_TEXT
            && $prod['source'] === 'ds24' && $prod['id'] !== '') {
            $alt = ArPageReader::text('https://www.digistore24.com/product/' . rawurlencode($prod['id']));
            if (mb_strlen($alt) > mb_strlen($page)) $page = $alt;
        }

        // Mit gesichertem Produktnamen oder eigener Vorgabe traegt auch wenig
        // Seitentext. Ohne beides waeren die Mails geraten — dann Abbruch.
        $min = ($prod['name'] !== '' || $extra !== '') ? 80 : ArPageReader::MIN_TEXT;
        if (mb_strlen($page) < $min) {
            return ['ok' => false, 'msg' => 'Die Seite liefert zu wenig Text — bei '
                . 'Weiterleitungs- und Bridge-Seiten ist das normal. Bitte den Link der '
                . 'eigentlichen Verkaufsseite eintragen oder das Angebot im Wunschfeld '
                . 'kurz beschreiben.'];
        }

        $data = self::ask($wid, $page, $url, $extra, $prod);
        if (!$data) {
            return ['ok' => false, 'msg' => 'Die KI hat keine verwertbare Antwort geliefert.'];
        }

        $data['product'] = $prod;
        $d = self::clean($data, $url);
        if (count($d['seq1']) < 2) {
            return ['ok' => false, 'msg' => 'Die KI hat zu wenige Mails geliefert.'];
        }
        return ['ok' => true, 'msg' => 'Entwurf erstellt.', 'draft' => $d];
    }

    /**
     * Schritt 2: Elemente und Verbindungen aus dem Entwurf.
     *
     * Der Entwurf kommt aus dem Browser zurueck und wird deshalb erneut
     * durch clean() geschickt — alles andere waere Vertrauen in Daten,
     * die zwischendurch veraendert worden sein koennen.
     *
     * @return array{ok:bool,msg:string,name?:string,nodes?:array,edges?:array}
     */
    public static function graph(array $draft, string $start, string $url,
                                 int $hour = 9, string $measure = ''): array
    {
        $d = self::clean($draft, $url);
        // Zwei Mails sind das Minimum: die erste wird ein eigenes Element,
        // aus dem Rest entsteht die Sequenz. Eine leere Sequenz wuerde das
        // Backend beim Aktivieren zu Recht ablehnen.
        if (count($d['seq1']) < 2) {
            return ['ok' => false, 'msg' => 'Der Entwurf braucht mindestens zwei Mails.'];
        }
        // Ohne Angabe die naheliegende Wahl: eine Freebie-Seite hat keinen
        // Kauf, auf den man warten koennte.
        if (!in_array($measure, ['purchase', 'click'], true)) {
            $measure = $d['type'] === 'lead' ? 'click' : 'purchase';
        }
        $g = ArFunnelGraph::build($start, $d, $hour, $measure);
        return [
            'ok'    => true,
            'msg'   => 'Kampagne erstellt.',
            'name'  => $d['name'],
            'nodes' => $g['nodes'],
            'edges' => $g['edges'],
        ];
    }

    // ────────────────────────────────────────────── Produkt

    /**
     * Erkennt Digistore24-, Custom-Domain- und Amazon-Links. Kein Treffer
     * ist der Normalfall und kein Fehler — dann bleibt alles leer.
     */
    private static function product(string $url): array
    {
        $out = ['id' => '', 'name' => '', 'price' => 0.0, 'source' => ''];
        try {
            $p = Ds24SalesPageFetcher::parsePromolink($url);
            if (!$p) return $out;

            $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($p['product_id'] ?? ''));
            $out['id'] = mb_substr((string)$id, 0, 40);
            // Nur eine reine Zahl ist eine echte Digistore24-Produktnummer.
            // cd_/az_ sind Ersatzschluessel und taugen nicht fuer den IPN.
            $out['source'] = preg_match('/^\d+$/', $out['id']) ? 'ds24'
                : (strncmp($out['id'], 'az_', 3) === 0 ? 'amazon' : 'custom');

            $f = (new Ds24SalesPageFetcher())->fetchByPromolink($url);
            $out['name']  = mb_substr(trim((string)($f['name'] ?? '')), 0, 120);
            $out['price'] = round((float)($f['price_eur'] ?? 0), 2);
        } catch (\Throwable $e) {
            error_log('[ArFunnelAi] product: ' . $e->getMessage());
        }
        return $out;
    }

    private static function cleanProduct($in): array
    {
        $p = is_array($in) ? $in : [];
        $src = (string)($p['source'] ?? '');
        return [
            'id'     => mb_substr(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($p['id'] ?? '')), 0, 40),
            'name'   => mb_substr(trim((string)($p['name'] ?? '')), 0, 120),
            'price'  => max(0.0, min(99999.0, round((float)($p['price'] ?? 0), 2))),
            'source' => in_array($src, ['ds24', 'amazon', 'custom'], true) ? $src : '',
        ];
    }

    // ────────────────────────────────────────────── Entwurf

    /** Vereinheitlicht KI-Antwort und zurueckgereichten Entwurf gleichermassen. */
    private static function clean(array $in, string $url): array
    {
        $slug = TagService::normalizeKey((string)($in['tag'] ?? '')) ?: 'angebot';
        $th   = is_array($in['thanks'] ?? null) ? $in['thanks'] : [];

        return [
            'name'    => mb_substr(trim((string)($in['name'] ?? '')), 0, 120) ?: 'Verkaufs-Kampagne',
            'tag'     => mb_substr($slug, 0, 24),
            // Unbekanntes faellt auf "sale" zurueck: eine fehlende
            // Verkaufsmail auf einer Verkaufsseite waegt schwerer als eine
            // Kauf-Pruefung, die auf einer Freebie-Seite nie zutrifft.
            'type'    => ($in['type'] ?? '') === 'lead' ? 'lead' : 'sale',
            'product' => self::cleanProduct($in['product'] ?? []),
            'seq1'    => self::steps($in['seq1'] ?? [], $url, 5),
            'seq2'    => self::steps($in['seq2'] ?? [], $url, 3),
            // Strecke fuer Klicker. Bei einer Verkaufsseite bleibt sie leer,
            // dort steht auf dem Ja-Weg die Dankes-Mail.
            'seq3'    => self::steps($in['seq3'] ?? [], $url, 3),
            'thanks'  => [
                'subject'   => mb_substr(trim((string)($th['subject'] ?? '')), 0, 200)
                                ?: 'Willkommen an Bord',
                'body_html' => self::linkify((string)($th['body_html'] ?? ''), $url)
                                ?: '<p>Hallo {name},</p><p>vielen Dank f&uuml;r deinen Kauf. '
                                 . 'Du bekommst gleich eine separate Mail mit allen Zugangsdaten.</p>',
            ],
        ];
    }

    /** Rohschritte in das Format der Sequenz bringen. */
    private static function steps($raw, string $url, int $max): array
    {
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $s) {
            if (!is_array($s)) continue;
            $subject = mb_substr(trim((string)($s['subject'] ?? '')), 0, 200);
            $body    = self::linkify((string)($s['body_html'] ?? ''), $url);
            if ($subject === '' || $body === '') continue;
            $unit = in_array(($s['delay_unit'] ?? 'days'), ['minutes', 'hours', 'days'], true)
                ? (string)$s['delay_unit'] : 'days';
            $out[] = [
                'subject'      => $subject,
                'body_html'    => $body,
                'cta_url'      => $url,
                'cta_text'     => 'Zum Angebot',
                'delay_amount' => count($out) === 0 ? 0 : max(0, min(30, (int)($s['delay_amount'] ?? 1))),
                'delay_unit'   => $unit,
            ];
            if (count($out) >= $max) break;
        }
        return $out;
    }

    /**
     * Platzhalter durch den echten Link ersetzen. Fehlt er UND ist noch kein
     * Link im Text, wird einer angehaengt — eine Mail ohne Link waere
     * sinnlos. Die Pruefung auf <a macht den Aufruf wiederholbar: beim
     * zweiten Durchlauf (Entwurf zurueck aus dem Browser) entsteht kein
     * doppelter Link.
     */
    private static function linkify(string $html, string $url): string
    {
        $html = trim(mb_substr($html, 0, 18000));
        if ($html === '') return '';
        $a = '<p><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">'
            . 'Hier geht es zum Angebot</a></p>';
        if (strpos($html, '{{LINK}}') !== false) return str_replace('{{LINK}}', $a, $html);
        if (stripos($html, '<a ') !== false) return $html;
        return $html . $a;
    }

    // ────────────────────────────────────────────── KI

    private static function ask(int $wid, string $page, string $url, string $extra, array $prod): ?array
    {
        $system = "Du bist E-Mail-Texter fuer den deutschen Markt (DACH). "
            . "Du bekommst den Text einer Angebotsseite und schreibst daraus eine "
            . "komplette E-Mail-Strecke in DEUTSCH, Du-Form, warm und konkret.\n\n"
            . "SCHRITT 1 — Art der Seite bestimmen:\n"
            . "- sale: die Seite verkauft etwas (Preis, Kaufen-Knopf, Bestellung).\n"
            . "- lead: die Seite verschenkt etwas gegen die E-Mail-Adresse "
            . "(Freebie, PDF, Checkliste, Webinar-Anmeldung, Warteliste).\n"
            . "Im Zweifel sale.\n\n"
            . "SCHRITT 2 — Mails schreiben. Der Ablauf verzweigt nach seq1 "
            . "danach, ob der Empfaenger reagiert hat. Beide Wege brauchen Mails.\n\n"
            . "BEI sale:\n"
            . "- seq1 = 5 Mails: 1) Einstieg und Nutzen 2) Problem und Loesung "
            . "3) Beweis/Beispiel 4) Einwaende entkraeften 5) klare Kaufaufforderung.\n"
            . "- seq2 = 3 Mails fuer alle, die nicht gekauft haben: letzte Einwaende, "
            . "Zusammenfassung, letzte Erinnerung.\n"
            . "- seq3 = leeres Array.\n"
            . "- thanks = 1 kurze Dankes-Mail nach dem Kauf.\n\n"
            . "BEI lead:\n"
            . "- seq1 = 4 Mails: 1) das Versprochene ausliefern, Link zuerst, kurz halten "
            . "2) erster schneller Nutzen daraus 3) haeufigster Fehler oder Missverstaendnis "
            . "4) weicher Hinweis auf den naechsten Schritt. In seq1 KEINE "
            . "Kaufaufforderung, kein Preis, keine Dringlichkeit.\n"
            . "- seq3 = 3 Mails fuer alle, die den Link GEKLICKT haben. Sie haben "
            . "sich das Angebot bereits angesehen: 1) an das Gesehene anknuepfen und "
            . "den groessten Nutzen vertiefen 2) ein konkretes Beispiel oder der "
            . "haeufigste Einwand 3) klare, freundliche Handlungsaufforderung.\n"
            . "- seq2 = 3 Mails fuer alle, die NICHT geklickt haben: 1) freundlich "
            . "erinnern und den Nutzen neu formulieren 2) ein anderer Blickwinkel "
            . "auf dasselbe Problem 3) letzte Erinnerung, ohne Druck.\n"
            . "- thanks: subject und body_html leer lassen.\n\n"
            . "IMMER:\n"
            . "- body_html: einfaches HTML, nur <p>, <strong>, <ul>, <li>, <br>. "
            . "150 bis 300 Woerter je Mail. {name} wird durch den Vornamen ersetzt.\n"
            . "- Setze in jede Mail von seq1, seq2 und seq3 genau EINMAL den Platzhalter "
            . "{{LINK}} an der Stelle, an der der Link zum Angebot stehen soll. "
            . "ERFINDE NIEMALS URLs, Preise, Zahlen, Studien oder Testimonials, die "
            . "nicht im Seitentext oder in den bekannten Angaben stehen.\n"
            . "- Keine Heils-, Gesundheits- oder Einkommensversprechen (UWG). "
            . "Keine Wortkombinationen wie 'garantiert reich' oder 'sicheres Einkommen'. "
            . "Auch wenn im Seitentext konkrete Verdienstzahlen stehen: NICHT "
            . "uebernehmen und nicht umschreiben.\n"
            . "- delay_amount/delay_unit ist der Abstand zur VORHERIGEN Mail. "
            . "Erste Mail je Strecke: 0. Danach 1 bis 2 Tage.\n\n"
            . "Antworte AUSSCHLIESSLICH mit validem JSON, ohne Markdown:\n"
            . '{"name":"Kampagnenname","type":"sale","tag":"kurz-slug-des-produkts",'
            . '"seq1":[{"subject":"","body_html":"","delay_amount":0,"delay_unit":"days"}],'
            . '"seq2":[{"subject":"","body_html":"","delay_amount":1,"delay_unit":"days"}],'
            . '"seq3":[{"subject":"","body_html":"","delay_amount":1,"delay_unit":"days"}],'
            . '"thanks":{"subject":"","body_html":""}}';

        $user = "Seite: " . $url . "\n\nSeitentext:\n" . $page;

        // Gesicherte Angaben aus dem Haendlersystem. Nur was hier steht, darf
        // als Zahl genannt werden — alles andere waere geraten.
        $facts = [];
        if ($prod['name'] !== '')  $facts[] = 'Produktname: ' . $prod['name'];
        if ($prod['price'] > 0)    $facts[] = 'Preis: ' . number_format($prod['price'], 2, ',', '.') . ' EUR';
        if ($facts) {
            $user .= "\n\nBekannte Angaben (gesichert, duerfen genannt werden):\n"
                . implode("\n", $facts);
        }
        if ($extra !== '') {
            $user .= "\n\nZusaetzliche Vorgabe des Nutzers:\n" . mb_substr($extra, 0, 600);
        }

        try {
            $ai  = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.7, 12000);
        } catch (\Throwable $e) {
            error_log('[ArFunnelAi] ai: ' . $e->getMessage());
            return null;
        }

        $d = self::parseJson((string)($res['content'] ?? ''));
        return is_array($d) ? $d : null;
    }

    private static function parseJson(string $t)
    {
        $t = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($t));
        $d = json_decode($t, true);
        if (is_array($d)) return $d;
        $s = strcspn($t, '{');
        $e = strrpos($t, '}');
        if ($e !== false && $e > $s) return json_decode(substr($t, $s, $e - $s + 1), true);
        return null;
    }
}
