<?php
/**
 * glulando.de - Legal Links Helper v1.0 (Helpers)
 *
 * Liefert die rechtlichen Pflichtlinks (Impressum, Datenschutz, AGB,
 * Widerruf) fuer die AKTUELLE Community. Jede Community hat einen eigenen
 * Betreiber - auf Login-/Auth-Seiten muss dessen Impressum erreichbar sein
 * (\u{00A7} 5 DDG: leicht erkennbar, unmittelbar erreichbar, staendig verfuegbar),
 * nicht das der Plattform.
 *
 * Quelle: webapps.footer_links (JSON). Zwei Formate werden akzeptiert:
 *   A) {"impressum":"https://...","datenschutz":"https://...","agb":"..."}
 *   B) [{"label":"Impressum","url":"https://..."}, ...]
 *
 * Fehlt ein Link, greift der Plattform-Fallback auf glulando.de - damit
 * niemals eine Auth-Seite ganz ohne Rechtslinks ausgeliefert wird.
 *
 * Kein Cookie-Banner noetig: auf den Auth-Seiten laufen ausschliesslich
 * technisch notwendige Cookies (Cloudflare Bot-Management, Session),
 * die nach \u{00A7} 25 Abs. 2 TDDDG einwilligungsfrei sind.
 */

namespace Glulando\Helpers;

use Glulando\Core\Database;

class LegalLinksHelper
{
    /** Reihenfolge = Anzeigereihenfolge im Footer */
    private const KEYS = [
        'impressum'   => 'Impressum',
        'datenschutz' => 'Datenschutz',
        'agb'         => 'AGB',
        'widerruf'    => 'Widerruf',
    ];

    /** Plattform-Fallback, wenn der Tenant nichts hinterlegt hat */
    private const FALLBACK = [
        'impressum'   => 'https://glulando.de/legal/impressum',
        'datenschutz' => 'https://glulando.de/legal/datenschutz',
        'agb'         => 'https://glulando.de/legal/agb',
    ];

    private static array $cache = [];

    /**
     * @return array<int,array{label:string,url:string}>
     */
    public static function forWebapp(int $webappId): array
    {
        if (isset(self::$cache[$webappId])) {
            return self::$cache[$webappId];
        }

        $raw = [];
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT footer_links FROM webapps WHERE id = ? LIMIT 1",
                [$webappId]
            );
            if ($row && !empty($row->footer_links)) {
                $raw = is_string($row->footer_links)
                    ? (json_decode($row->footer_links, true) ?: [])
                    : (array)$row->footer_links;
            }
        } catch (\Throwable $e) {
            $raw = [];
        }

        $map = self::normalize(is_array($raw) ? $raw : []);

        // webapp_id <= 1 = Plattform selbst -> eigene relative Routen.
        $isPlatform = ($webappId <= 1);

        $out = [];
        foreach (self::KEYS as $key => $label) {
            $url = $map[$key] ?? '';
            if ($url === '') {
                if ($isPlatform && $key !== 'widerruf') {
                    $url = '/legal/' . $key;
                } elseif (isset(self::FALLBACK[$key])) {
                    $url = self::FALLBACK[$key];
                }
            }
            if ($url !== '') {
                $out[] = ['label' => $label, 'url' => $url];
            }
        }

        return self::$cache[$webappId] = $out;
    }

    /**
     * Fertiges, bereits escaptes HTML-Fragment fuer Standalone-Seiten
     * (verify-email.php, mitglied-login.php etc.).
     */
    public static function html(int $webappId, string $sep = ' &middot; '): string
    {
        $parts = [];
        foreach (self::forWebapp($webappId) as $l) {
            $parts[] = '<a href="' . htmlspecialchars($l['url'], ENT_QUOTES)
                     . '" target="_blank" rel="noopener">'
                     . htmlspecialchars($l['label']) . '</a>';
        }
        return implode($sep, $parts);
    }

    /**
     * Beide JSON-Formate auf ein flaches key => url Mapping bringen.
     */
    private static function normalize(array $raw): array
    {
        $map = [];
        foreach ($raw as $k => $v) {
            // Format A: assoziativ
            if (is_string($k) && is_string($v)) {
                $key = self::matchKey($k);
                if ($key !== null && self::isSafeUrl($v)) {
                    $map[$key] = trim($v);
                }
                continue;
            }
            // Format B: Liste von Objekten
            if (is_array($v)) {
                $label = (string)($v['label'] ?? $v['title'] ?? $v['key'] ?? '');
                $url   = (string)($v['url'] ?? $v['href'] ?? '');
                $key   = self::matchKey($label);
                if ($key !== null && self::isSafeUrl($url)) {
                    $map[$key] = trim($url);
                }
            }
        }
        return $map;
    }

    private static function matchKey(string $label): ?string
    {
        $l = strtolower(trim($label));
        if ($l === '') return null;
        if (str_contains($l, 'impressum'))   return 'impressum';
        if (str_contains($l, 'datenschutz')) return 'datenschutz';
        if (str_contains($l, 'privacy'))     return 'datenschutz';
        if (str_contains($l, 'widerruf'))    return 'widerruf';
        if (str_contains($l, 'agb'))         return 'agb';
        if (str_contains($l, 'gesch'))       return 'agb'; // Geschaeftsbedingungen
        if (str_contains($l, 'terms'))       return 'agb';
        return null;
    }

    /**
     * Nur In-App-Pfade oder http(s)-URLs - kein javascript:, kein //evil.tld.
     */
    private static function isSafeUrl(string $url): bool
    {
        $u = trim($url);
        if ($u === '' || strlen($u) > 500) return false;
        if ($u[0] === '/' && ($u[1] ?? '') !== '/') return true;
        return (bool)preg_match('#^https?://#i', $u);
    }

    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
