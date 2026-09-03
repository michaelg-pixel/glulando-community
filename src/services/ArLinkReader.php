<?php
/**
 * ArLinkReader v1.3 (03.09.2026)
 * v1.3: PAUSE BEI DROSSELUNG. Zwei Digistore-Links im selben Buendel:
 *       der zweite bekam HTTP 429 (zu viele Abrufe kurz nacheinander),
 *       und der sofortige zweite Anlauf lief in dieselbe Sperre — die
 *       andere Browserkennung hilft gegen Bot-Sperren, nicht gegen
 *       Ratenbegrenzung. Jetzt: war eine 429 dabei, wartet der zweite
 *       Anlauf fuenf Sekunden. Dazu ein eigener Grundtext fuer 429,
 *       damit im Fortschritt steht, dass Nachtragen sich lohnt.
 * v1.2: ZWEITER ANLAUF UND EHRLICHER GRUND. In der Praxis fiel rund die
 *       Haelfte der Verkaufsseiten durch — und der Aufrufer erfuhr nur,
 *       DASS nichts kam, nie warum. Drei Aenderungen:
 *       • Zeitgrenze von 10 auf 18 Sekunden. Affiliate-Landingpages haengen
 *         oft an Weiterleitungsketten ueber Tracker; zehn Sekunden reichen
 *         dafuer regelmaessig nicht.
 *       • Fehlgeschlagene Adressen bekommen einen zweiten Versuch mit
 *         anderer Browserkennung und passendem Referer. Das holt die
 *         Bot-Sperren zurueck, die auf die Desktop-Kennung reagieren.
 *       • `reason` je Zeile (HTTP-Code, Zeitueberschreitung, kein Text).
 *         Ohne Grund kann der Import nicht sagen, was zu tun waere.
 *       Dazu ein Rueckfall auf die Seitenbeschreibung (og:description bzw.
 *       meta description), wenn der Fliesstext zu duenn ist: viele Seiten
 *       bauen ihren Inhalt erst per Skript auf, tragen die Beschreibung
 *       aber sauber im Kopf. Fuer die Frage "welches Thema, welche Saison"
 *       genuegt sie.
 * v1.1: Grenze von 20 auf 100 Links.
 *
 * Liest viele Angebotsseiten auf einmal — Grundlage der Dauer-Kampagne.
 *
 * WARUM PARALLEL: nacheinander braucht ein Dutzend Seiten leicht eine halbe
 * Minute. Mit curl_multi laufen acht Abrufe gleichzeitig; die Gesamtdauer
 * richtet sich nach der langsamsten Seite eines Buendels, nicht nach der
 * Summe.
 *
 * WARUM KEIN PREIS-ABRUF: Ds24SalesPageFetcher::fetchByPromolink macht je
 * Link einen weiteren Aufruf ins Haendlersystem. Bei hundert Links
 * verdoppelt das die Wartezeit. Die Produkt-Id kommt aus dem Link selbst.
 */

namespace Glulando\Services;

class ArLinkReader
{
    /** Obergrenze je Kampagne. */
    public const MAX_LINKS = 100;

    /** So viele Seiten holt ein Aufruf von readMany hoechstens. */
    public const CHUNK = 20;

    /** Ab so vielen Zeichen gilt der Fliesstext als brauchbar. */
    private const MIN_TEXT = 120;

    private const PARALLEL = 8;
    private const TIMEOUT  = 18;
    private const EXCERPT  = 1200;

    /** So lange ruht der zweite Anlauf, wenn eine Drosselung (429) dabei war. */
    private const RETRY_PAUSE = 5;

    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
        . '(KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    /** Zweiter Anlauf mit Telefon-Kennung — viele Sperren greifen nur bei Desktop. */
    private const UA_ALT = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) '
        . 'AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.4 Mobile/15E148 Safari/604.1';

    /**
     * Rohe Eingabe in eine saubere Linkliste. Erlaubt ist eine Adresse je
     * Zeile; alles davor oder dahinter wird ignoriert, weil aus Tabellen
     * kopierte Listen selten sauber sind.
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
     * selbst.
     *
     * Zwei Durchgaenge: der zweite holt nur die Ausfaelle nach. Das kostet
     * bei einer sauberen Liste nichts und rettet bei einer gemischten die
     * Haelfte der Angebote. War eine Drosselung (429) dabei, ruht der
     * zweite Durchgang kurz — sofort wiederholen liefe in dieselbe Sperre.
     *
     * @return array Liste aus ['url','title','text','product','ok','reason']
     */
    public static function readMany(array $urls): array
    {
        $list = array_slice(array_values($urls), 0, self::CHUNK);
        if (!$list) return [];

        $out = [];
        foreach (array_chunk($list, self::PARALLEL, true) as $chunk) {
            foreach (self::batch($chunk, self::UA, false) as $k => $row) $out[$k] = $row;
        }

        $retry = [];
        $throttled = false;
        foreach ($out as $k => $r) {
            if (empty($r['ok'])) {
                $retry[$k] = $r['url'];
                if (strpos((string)($r['reason'] ?? ''), '429') !== false) $throttled = true;
            }
        }
        if ($retry) {
            if ($throttled) sleep(self::RETRY_PAUSE);
            foreach (array_chunk($retry, self::PARALLEL, true) as $chunk) {
                foreach (self::batch($chunk, self::UA_ALT, true) as $k => $row) {
                    if (!empty($row['ok'])) $out[$k] = $row;
                }
            }
        }

        ksort($out);
        return array_values($out);
    }

    // ────────────────────────────────────────────── intern

    /**
     * Ein Buendel holen. Die Schluessel des Eingabefeldes bleiben erhalten,
     * damit der zweite Anlauf seine Treffer an der richtigen Stelle
     * einsetzen kann.
     */
    private static function batch(array $urls, string $ua, bool $referer): array
    {
        $mh = curl_multi_init();
        $handles = [];
        foreach ($urls as $i => $u) {
            $ch = curl_init($u);
            $head = [
                'Accept: text/html,application/xhtml+xml,*/*;q=0.8',
                'Accept-Language: de-DE,de;q=0.9',
            ];
            // Ein passender Referer laesst den Abruf wie einen Klick von der
            // Seite selbst aussehen — genau das erwarten viele Sperren.
            if ($referer) {
                $p = parse_url($u);
                if (!empty($p['host'])) {
                    $head[] = 'Referer: ' . ($p['scheme'] ?? 'https') . '://' . $p['host'] . '/';
                }
            }
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 8,
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_USERAGENT      => $ua,
                CURLOPT_ENCODING       => '',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_HTTPHEADER     => $head,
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
            $cerr = curl_errno($ch);
            curl_multi_remove_handle($mh, $ch);
            curl_close($ch);

            $got  = ($body !== null && $body !== false && $code >= 200 && $code < 400);
            $html = $got ? (string)$body : '';
            $text = $got ? self::text($html) : '';

            $out[$i] = [
                'url'     => $u,
                'ok'      => $got && $text !== '',
                'title'   => $got ? self::title($html) : '',
                'text'    => $text,
                'product' => self::product($u),
                'reason'  => self::reason($got, $code, $cerr, $text),
            ];
        }
        curl_multi_close($mh);
        return $out;
    }

    /** Klartext, warum eine Seite nicht verwertbar war. */
    private static function reason(bool $got, int $code, int $cerr, string $text): string
    {
        if ($got && $text !== '') return '';
        if ($cerr === CURLE_OPERATION_TIMEDOUT) return "Zeit\u{00FC}berschreitung";
        if ($cerr === CURLE_SSL_CACERT || $cerr === CURLE_SSL_PEER_CERTIFICATE) {
            return 'Zertifikat nicht pruefbar';
        }
        if ($cerr !== 0 && $code === 0) return 'Seite nicht erreichbar';
        if ($code === 403 || $code === 401) return 'Abruf gesperrt (HTTP ' . $code . ')';
        if ($code === 404 || $code === 410) return 'Seite gibt es nicht mehr (HTTP ' . $code . ')';
        if ($code === 429) return 'Zu viele Abrufe kurz nacheinander (HTTP 429)';
        if ($code >= 500) return 'Serverfehler der Seite (HTTP ' . $code . ')';
        if ($code >= 400) return 'HTTP ' . $code;
        return 'Kein lesbarer Text (Seite baut sich per Skript auf)';
    }

    /**
     * Text der Seite. Reicht der Fliesstext nicht, wird die Beschreibung
     * aus dem Seitenkopf vorangestellt — bei skriptgetriebenen Seiten ist
     * sie oft das einzige Verwertbare.
     */
    private static function text(string $html): string
    {
        $body = self::excerpt($html);
        if (mb_strlen($body) >= self::MIN_TEXT) return $body;

        $meta = self::meta($html);
        if ($meta === '') return $body;
        return mb_substr(trim($meta . "\n" . $body), 0, self::EXCERPT);
    }

    /** og:description, sonst meta description. */
    private static function meta(string $html): string
    {
        $pat = [
            '#<meta[^>]+property=["\']og:description["\'][^>]+content=["\']([^"\']{20,})["\']#i',
            '#<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']{20,})["\']#i',
            '#<meta[^>]+content=["\']([^"\']{20,})["\'][^>]+property=["\']og:description["\']#i',
        ];
        foreach ($pat as $p) {
            if (preg_match($p, $html, $m)) {
                $t = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                return mb_substr(trim(preg_replace('/\s+/', ' ', $t) ?? ''), 0, 400);
            }
        }
        return '';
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
