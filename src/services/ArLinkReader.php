<?php
/**
 * ArLinkReader v1.1 (27.08.2026)
 * v1.1: Grenze von 20 auf 100 Links. Eine Affiliate-Bibliothek mit hundert
 *       Promolinks ist der Regelfall, nicht die Ausnahme. Gelesen wird
 *       dann nicht mehr in einem Rutsch — der Import ruft readMany
 *       stueckweise auf (siehe ar_year_jobs), sonst laeuft ein einzelner
 *       Aufruf in die Zeitgrenze des Webservers.
 *
 * Liest viele Angebotsseiten auf einmal — Grundlage der Dauer-Kampagne.
 *
 * WARUM PARALLEL: nacheinander braucht ein Dutzend Seiten leicht eine halbe
 * Minute, und der Nutzer sitzt die ganze Zeit vor einem Ladebalken. Mit
 * curl_multi laufen acht Abrufe gleichzeitig; die Gesamtdauer richtet sich
 * dann nach der langsamsten Seite eines Buendels, nicht nach der Summe.
 *
 * WARUM KEIN PREIS-ABRUF: Ds24SalesPageFetcher::fetchByPromolink macht je
 * Link einen weiteren Aufruf ins Haendlersystem. Bei einem einzelnen Funnel
 * ist das richtig, bei hundert Links verdoppelt es die Wartezeit. Die
 * Produkt-Id kommt aus dem Link selbst (ohne Netz), Preis und Produktname
 * stehen ohnehin im Seitentext, den die KI liest.
 *
 * WARUM NUR EIN AUSZUG JE SEITE: die Klassifikation bekommt die Seiten
 * buendelweise. Volle Seitentexte waeren zusammen weit ueber dem Fenster;
 * fuer die Frage "welches Thema, welche Saison" genuegt der Anfang.
 */

namespace Glulando\Services;

class ArLinkReader
{
    /** Obergrenze je Kampagne. */
    public const MAX_LINKS = 100;

    /** So viele Seiten holt ein Aufruf von readMany hoechstens. */
    public const CHUNK = 20;

    private const PARALLEL = 8;
    private const TIMEOUT  = 10;
    private const EXCERPT  = 1200;
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
        . '(KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    /**
     * Rohe Eingabe in eine saubere Linkliste. Erlaubt ist eine Adresse je
     * Zeile; alles davor oder dahinter (Nummerierung, Beschriftung) wird
     * ignoriert, weil aus Tabellen kopierte Listen selten sauber sind.
     */
    public static function parse(string $raw, int $max = self::MAX_LINKS): array
    {
        $out = [];
        foreach (preg_split('/[\r\n]+/', $raw) ?: [] as $line) {
            if (!preg_match('~https?://[^\s<>"\']{6,500}~i', $line, $m)) continue;
            $u = rtrim($m[0], '.,;)');
            if (isset($out[$u])) continue;   // doppelte Zeilen still verwerfen
            $out[$u] = true;
            if (count($out) >= max(1, min(self::MAX_LINKS, $max))) break;
        }
        return array_keys($out);
    }

    /**
     * Seiten lesen. Mehr als CHUNK Adressen werden abgeschnitten — der
     * Aufrufer arbeitet die Liste in Stuecken ab und haelt seinen Zeiger
     * selbst. Ohne diese Deckelung liefe ein Import mit hundert Links in
     * die Zeitgrenze und faenge beim naechsten Versuch wieder von vorn an.
     *
     * @return array Liste aus ['url','title','text','product','ok']
     */
    public static function readMany(array $urls): array
    {
        $urls = array_slice(array_values($urls), 0, self::CHUNK);
        $out = [];
        foreach (array_chunk($urls, self::PARALLEL) as $chunk) {
            foreach (self::batch($chunk) as $row) $out[] = $row;
        }
        return $out;
    }

    // ────────────────────────────────────────────── intern

    private static function batch(array $urls): array
    {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($urls as $i => $u) {
            $ch = curl_init($u);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 5,
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT      => self::UA,
                CURLOPT_ENCODING       => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HTTPHEADER     => [
                    'Accept: text/html,application/xhtml+xml,*/*;q=0.8',
                    'Accept-Language: de-DE,de;q=0.9',
                ],
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$i] = $ch;
        }

        $running = null;
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 1.0);
        } while ($running && $status === CURLM_OK);

        $out = [];
        foreach ($urls as $i => $u) {
            $ch   = $handles[$i];
            $body = curl_multi_getcontent($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $ok   = ($body !== null && $body !== false && $code >= 200 && $code < 400);
            $html = $ok ? (string)$body : '';
            $out[] = [
                'url'     => $u,
                'ok'      => $ok,
                'title'   => $ok ? self::title($html) : '',
                'text'    => $ok ? self::excerpt($html) : '',
                'product' => self::product($u),
            ];
        }
        curl_multi_close($mh);
        return $out;
    }

    private static function title(string $html): string
    {
        $t = '';
        if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) $t = $m[1];
        if ($t === '' && preg_match('#<h1[^>]*>(.*?)</h1>#is', $html, $m)) $t = $m[1];
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return mb_substr(trim(preg_replace('/\s+/', ' ', $t) ?? ''), 0, 140);
    }

    private static function excerpt(string $html): string
    {
        $h = preg_replace('#<(script|style|noscript|svg|head)[^>]*>.*?</\1>#is', ' ', $html);
        $h = preg_replace('#<(br|/p|/div|/h[1-6]|/li)[^>]*>#i', "\n", (string)$h);
        $t = html_entity_decode(strip_tags((string)$h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/[ \t]+/', ' ', $t);
        $t = trim(preg_replace('/\n\s*\n+/', "\n", (string)$t) ?? '');
        return mb_substr($t, 0, self::EXCERPT);
    }

    /** Produktkennung aus dem Link — ohne Netzaufruf. */
    private static function product(string $url): array
    {
        $out = ['id' => '', 'source' => ''];
        try {
            $p = Ds24SalesPageFetcher::parsePromolink($url);
            if (!$p) return $out;
            $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($p['product_id'] ?? ''));
            $out['id'] = mb_substr((string)$id, 0, 40);
            // Nur eine reine Zahl ist eine echte Digistore24-Produktnummer;
            // az_/cd_ sind Ersatzschluessel und taugen nicht fuer den IPN.
            $out['source'] = preg_match('/^\d+$/', $out['id']) ? 'ds24'
                : (strncmp($out['id'], 'az_', 3) === 0 ? 'amazon' : 'custom');
        } catch (\Throwable $e) {
            error_log('[ArLinkReader] product: ' . $e->getMessage());
        }
        return $out;
    }
}
