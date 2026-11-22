<?php
/**
 * ArFunnelAiService v1.8 (22.11.2026)
 * v1.8: ZWEI KI-AUFRUFE STATT EINEM, KLARE FEHLER. Bis zu 12 lange Mails
 *       in einer Antwort liefen ins Zeitlimit oder brachen mitten im JSON
 *       ab — der Nutzer sah nur "502". Jetzt Hauptstrecke und Rest getrennt
 *       (Texte in ArFunnelAiPrompt), kuerzere Mails, und die Meldung sagt,
 *       ob Schluessel, Zeitlimit, Kontingent oder Abbruch die Ursache war.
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

        $ans = self::ask($wid, $page, $url, $extra, $prod);
        if (isset($ans['msg'])) return ['ok' => false, 'msg' => $ans['msg']];
        $data = $ans['data'];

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

    /**
     * Zwei Aufrufe: erst Seitenart und Hauptstrecke, dann der Rest (siehe
     * ArFunnelAiPrompt). Liefert entweder die Daten oder einen Satz, der
     * dem Nutzer sagt, WAS schiefging — ein pauschales "keine verwertbare
     * Antwort" liess bisher offen, ob Schluessel, Zeitlimit oder Anbieter.
     *
     * @return array{data?:array,msg?:string}
     */
    private static function ask(int $wid, string $page, string $url, string $extra, array $prod): array
    {
        $user = ArFunnelAiPrompt::user($url, $page, $extra, $prod);

        $a = self::call($wid, ArFunnelAiPrompt::partA(), $user);
        if (isset($a['msg'])) return $a;
        $data = $a['data'];
        if (!is_array($data['seq1'] ?? null) || count($data['seq1']) < 2) {
            return ['msg' => 'Die KI hat zu wenige Mails fuer die Hauptstrecke geliefert. Bitte erneut versuchen.'];
        }
        $type = ($data['type'] ?? '') === 'lead' ? 'lead' : 'sale';

        $b = self::call($wid, ArFunnelAiPrompt::partB($type),
            $user . ArFunnelAiPrompt::seq1Subjects($data['seq1']));
        if (isset($b['msg'])) return $b;

        foreach (['seq2', 'seq3', 'thanks'] as $k) {
            if (isset($b['data'][$k])) $data[$k] = $b['data'][$k];
        }
        return ['data' => $data];
    }

    /** @return array{data?:array,msg?:string} */
    private static function call(int $wid, string $system, string $user): array
    {
        try {
            $ai  = (new AiService())->setTimeout(150);
            $res = $ai->chat($system, [['role' => 'user', 'content' => $user]],
                $ai->resolveModel($wid), $wid, 0.7, 7000);
        } catch (\Throwable $e) {
            error_log('[ArFunnelAi] ai: ' . $e->getMessage());
            return ['msg' => ArFunnelAiPrompt::explain($e->getMessage())];
        }

        $d = self::parseJson((string)($res['content'] ?? ''));
        if (is_array($d)) return ['data' => $d];

        error_log('[ArFunnelAi] json: ' . (!empty($res['truncated']) ? 'abgeschnitten ' : '')
            . mb_substr((string)($res['content'] ?? ''), 0, 300));
        return ['msg' => !empty($res['truncated'])
            ? 'Die Antwort der KI war zu lang und wurde abgeschnitten. Bitte erneut versuchen '
              . 'oder im Wunschfeld kuerzere Mails verlangen.'
            : 'Die KI hat kein lesbares Ergebnis geliefert. Bitte erneut versuchen.'];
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
