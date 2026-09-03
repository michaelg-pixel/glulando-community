<?php
/**
 * ArPageReader v1.0 (03.09.2026)
 *
 * Holt den sichtbaren Text einer fremden Seite. Ausgelagert aus
 * ArFunnelAiService, weil Promolinks selten direkt auf der Verkaufsseite
 * landen: FunnelCockpit & Co. schieben eine Bridge-Seite mit ~200 Zeichen
 * dazwischen und leiten per <meta refresh> oder JavaScript weiter. cURL
 * folgt nur HTTP-Weiterleitungen — der Rest muss hier passieren.
 *
 * SSRF: Der Nutzer gibt die URL vor. Ohne Host-Pruefung koennte er den
 * Server auf interne Dienste schicken und sich die Antwort ueber den
 * KI-Entwurf zurueckgeben lassen. Deshalb urlAllowed() bei JEDEM Sprung.
 */

namespace Glulando\Services;

class ArPageReader
{
    /** Weniger Text gilt als "Seite nicht gelesen". */
    public const MIN_TEXT = 250;

    private const TIMEOUT = 12;
    private const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 '
        . '(KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';

    /** Sichtbarer Text der Seite, max. 7000 Zeichen. Leer, wenn es nicht klappt. */
    public static function text(string $url, int $depth = 0): string
    {
        if ($depth > 2 || !self::urlAllowed($url)) return '';

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => self::TIMEOUT,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_USERAGENT      => self::UA,
            CURLOPT_ENCODING       => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HTTPHEADER     => [
                'Accept: text/html,application/xhtml+xml,*/*;q=0.8',
                'Accept-Language: de-DE,de;q=0.9',
            ],
        ]);
        // Eine Weiterleitung darf nicht auf file:// oder gopher:// wechseln.
        if (defined('CURLOPT_PROTOCOLS_STR')) {
            curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'http,https');
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS_STR, 'http,https');
        } else {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        $body  = curl_exec($ch);
        $code  = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $final = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 400) return '';

        $html = (string)$body;
        $txt  = self::htmlToText($html);

        // Duenne Bridge-Seite: Ziel steckt in <meta refresh> oder JS.
        if (mb_strlen($txt) < self::MIN_TEXT) {
            $next = self::followMeta($html, $final !== '' ? $final : $url);
            if ($next !== '') {
                $deep = self::text($next, $depth + 1);
                if (mb_strlen($deep) > mb_strlen($txt)) return $deep;
            }
        }

        // Bei JS-gerenderten Seiten sind die OG-Angaben oft der einzige
        // serverseitig gelieferte Text — voranstellen statt verwerfen.
        $meta = trim(self::metaTag($html, 'og:title') . "\n"
              . self::metaTag($html, 'og:description') . "\n"
              . self::metaTag($html, 'description'));
        if ($meta !== '') $txt = trim($meta . "\n" . $txt);

        return mb_substr($txt, 0, 7000);
    }

    private static function htmlToText(string $html): string
    {
        $h = preg_replace('#<(script|style|noscript|svg)[^>]*>.*?</\1>#is', ' ', $html);
        $h = preg_replace('#<(br|/p|/div|/h[1-6]|/li)[^>]*>#i', "\n", (string)$h);
        $t = html_entity_decode(strip_tags((string)$h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('/[ \t]+/', ' ', $t);
        $t = preg_replace('/\n\s*\n+/', "\n", (string)$t);
        return trim((string)$t);
    }

    /** Ziel einer <meta refresh>- oder JS-Weiterleitung, absolut. Sonst ''. */
    private static function followMeta(string $html, string $base): string
    {
        $cand = '';
        if (preg_match('#<meta[^>]+http-equiv=["\']?refresh["\']?[^>]*content=["\'][^"\']*url=([^"\'>]+)#i', $html, $m)) {
            $cand = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        } elseif (preg_match('#location\.(?:href|replace)\s*\(?\s*=?\s*["\']([^"\']{8,500})["\']#i', $html, $m)) {
            $cand = trim($m[1]);
        }
        if ($cand === '') return '';
        if (!preg_match('#^https?://#i', $cand)) {
            $p = parse_url($base);
            if (empty($p['host'])) return '';
            $origin = ($p['scheme'] ?? 'https') . '://' . $p['host'];
            $cand = strpos($cand, '/') === 0 ? $origin . $cand : $origin . '/' . ltrim($cand, '/');
        }
        return $cand === $base ? '' : $cand;
    }

    private static function metaTag(string $html, string $name): string
    {
        $q = preg_quote($name, '#');
        $pats = [
            '#<meta[^>]+(?:property|name)=["\']' . $q . '["\'][^>]*content=["\']([^"\']*)["\']#i',
            '#<meta[^>]+content=["\']([^"\']*)["\'][^>]*(?:property|name)=["\']' . $q . '["\']#i',
        ];
        foreach ($pats as $p) {
            if (preg_match($p, $html, $m) && trim($m[1]) !== '') {
                return trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        return '';
    }

    /** Nur oeffentlich erreichbare http(s)-Hosts. */
    private static function urlAllowed(string $url): bool
    {
        $p      = parse_url($url);
        $scheme = strtolower((string)($p['scheme'] ?? ''));
        $host   = (string)($p['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '') return false;
        if (preg_match('/(^|\.)localhost$/i', $host)) return false;

        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            $a = @gethostbynamel($host);
            if (is_array($a)) foreach ($a as $ip) $ips[] = $ip;
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if (is_array($aaaa)) {
                foreach ($aaaa as $r) {
                    if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
                }
            }
        }
        if (!$ips) return false;
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return false;
        }
        return true;
    }
}
