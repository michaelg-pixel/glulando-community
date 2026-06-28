<?php
/**
 * glulando.de — DS24 Sales-Page Fetcher v1.4 (LITE Phase 3.6)
 *
 * Parst DS24-Promolinks und holt Produkt-Daten aus der oeffentlichen
 * Sales-Page via Open Graph Tags. Funktioniert wie ein Link-Preview
 * (WhatsApp, Slack, Twitter etc.) — keine API noetig, kein Scraping.
 *
 * v1.4: Amazon-Fallbacks. Amazon blockt Server-Fetches haeufig (403) oder
 *       liefert nur einen generischen "Amazon"-Titel ohne Bild. Dann wird der
 *       Titel aus dem URL-Slug (/{titel}/dp/{ASIN}) gezogen und das Produktbild
 *       aus der ASIN ueber das Amazon-Bild-CDN gebaut (laedt im Endnutzer-Browser).
 * v1.3: + Amazon-Partnerprogramm-Links. Der Admin fuegt seinen fertigen
 *       Amazon-Partnerlink (Tracking-Tag ?tag=... bereits enthalten) ein.
 *       Wir speichern ihn 1:1 (kein Link-Bauen, kein Tag-Anhaengen) und
 *       ziehen Titel/Bild/Preis ueber die bestehende fetchUrl()-OG-Extraktion.
 *       Pseudo-Produkt-ID: az_{8-hex} (analog cd_ bei Custom-Domain).
 *       Erkannte Domains: amazon.de/.com/.co.uk/.fr/.it/.es/.nl + amzn.to/eu.
 * v1.2: + Bild-Fallback. Wenn og:image fehlt (viele WP-Salespages haben keins),
 *       wird twitter:image bzw. das erste echte Inhaltsbild aus dem HTML gezogen
 *       (data:-Platzhalter, Icons/Logos werden uebersprungen). Relative URLs werden
 *       absolut gemacht.
 * v1.1: + Custom-Domain-Promolinks (eigene Sales-Page + #aff= / ?aff=).
 *       DS24 generiert zunehmend Marktplatz-Links auf Vendor-Domains,
 *       z.B. https://onlinekurse-von-experten.com/?page_id=8273#aff=fmd2039
 *       Hier gibt es keine numerische DS24-Produkt-ID in der URL — die
 *       Affiliate-ID steckt im #aff= Fragment (oder ?aff= Query).
 *       Wir speichern den Link 1:1, ziehen die aff-ID, und fetchen die
 *       Open-Graph-Daten direkt von der Custom-Domain.
 * v1.0: redir/content-Links auf digistore24.com / checkout-ds24.com
 *
 * Promolink-Formate die geparst werden:
 *   https://www.digistore24.com/redir/685858/lars-fit/
 *   digistore24.com/redir/685858/lars-fit
 *   https://www.checkout-ds24.com/content/685858/20581/lars-fit
 *   https://meine-domain.de/?page_id=8273#aff=fmd2039        (v1.1)
 *   https://meine-domain.de/kurs/?aff=fmd2039                (v1.1)
 *   https://www.amazon.de/dp/B0XXXX?tag=meintag-21           (v1.3)
 *   https://amzn.to/3xYzAbc                                  (v1.3)
 *
 * Returns:
 *   ['product_id' => '685858', 'affiliate_id' => 'lars-fit',
 *    'name' => '...', 'description' => '...', 'image_url' => '...',
 *    'price_eur' => 97.00, 'sales_page_url' => '...']
 */

namespace Glulando\Services;

class Ds24SalesPageFetcher
{
    private const TIMEOUT_SECONDS = 8;
    private const USER_AGENT = 'Mozilla/5.0 (compatible; GlulandoBot/1.0; +https://glulando.de)';

    /**
     * Hauptfunktion: parst Link + fetcht Sales-Page + extrahiert Daten.
     *
     * @throws \InvalidArgumentException bei ungueltiger URL
     * @throws \RuntimeException wenn Sales-Page nicht erreichbar
     */
    public function fetchByPromolink(string $promolink): array
    {
        $parsed = self::parsePromolink($promolink);
        if (!$parsed) {
            throw new \InvalidArgumentException('Kein gueltiger DS24-Promolink. Erwartet: digistore24.com/redir/{produkt-id}/{affiliate-id}/, eine Sales-Page mit #aff=... oder ein Amazon-Partnerlink.');
        }

        // v1.3: Amazon → Original-URL direkt fetchen (Link 1:1, Tag bleibt drin)
        // v1.1: Custom-Domain → Original-URL direkt fetchen
        $isAmazon = !empty($parsed['is_amazon']);
        if ($isAmazon || !empty($parsed['is_custom_domain'])) {
            $pageData = $this->fetchUrl($parsed['sales_page_source']);
        } else {
            $pageData = $this->fetchSalesPage($parsed['product_id']);
        }

        // v1.4: Amazon-Fallbacks. Amazon blockt Server-Fetches oft (403) oder
        // liefert nur einen generischen "Amazon"-Titel ohne Bild. Dann:
        //  - Titel aus dem URL-Slug (immer vorhanden bei /titel/dp/ASIN-Links)
        //  - Produktbild aus der ASIN (Amazon-Bild-CDN, laedt im Endnutzer-Browser)
        if ($isAmazon) {
            $srcUrl = (string)$parsed['sales_page_source'];
            $name = trim((string)($pageData['name'] ?? ''));
            if ($name === '' || strcasecmp($name, 'amazon') === 0 || mb_strlen($name) < 4) {
                $slugTitle = self::amazonTitleFromUrl($srcUrl);
                if ($slugTitle !== '') $pageData['name'] = $slugTitle;
            }
            if (empty($pageData['image_url'])) {
                $asinImg = self::amazonImageFromAsin((string)$parsed['product_id']);
                if ($asinImg !== '') $pageData['image_url'] = $asinImg;
            }
        }

        // Interne Hilfsfelder nicht nach aussen geben
        unset($parsed['is_custom_domain'], $parsed['is_amazon'], $parsed['sales_page_source']);
        return array_merge($parsed, $pageData);
    }

    /**
     * Parst Promolink-URL → product_id + affiliate_id.
     * Statisch, keine HTTP-Calls.
     */
    public static function parsePromolink(string $url): ?array
    {
        $url = trim($url);
        if ($url === '') return null;

        // 1) Klassische DS24-Links: /redir/{pid}/{aid}/  oder  /content/{pid}/{contentlink_id}/{aid}/
        $patterns = [
            '#(?:digistore24\.com|checkout-ds24\.com)/redir/([a-zA-Z0-9_-]+)/([a-zA-Z0-9_-]+)#i',
            '#(?:digistore24\.com|checkout-ds24\.com)/content/([a-zA-Z0-9_-]+)/[a-zA-Z0-9_-]+/([a-zA-Z0-9_-]+)#i',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $url, $m)) {
                return [
                    'product_id'    => $m[1],
                    'affiliate_id'  => $m[2],
                    'promolink_url' => self::normalizePromolink($m[1], $m[2]),
                ];
            }
        }

        // 2) v1.3: Amazon-Partnerlink (Tracking-Tag steckt bereits in der URL).
        //    Wir speichern 1:1 und ueberschreiben NICHTS.
        if (self::isAmazonUrl($url)) {
            return [
                'product_id'        => self::deriveAmazonProductId($url),
                'affiliate_id'      => self::extractAmazonTag($url) ?? 'amazon',
                'promolink_url'     => $url,            // Original-Link 1:1 speichern
                'is_amazon'         => true,
                'sales_page_source' => $url,           // Amazon braucht volle URL inkl. Tag
            ];
        }

        // 3) v1.1: Custom-Domain-Sales-Page mit #aff= oder ?aff=
        $aff = self::extractAffParam($url);
        if ($aff !== null && preg_match('#^https?://#i', $url)) {
            return [
                'product_id'        => self::deriveProductIdFromUrl($url),
                'affiliate_id'      => $aff,
                'promolink_url'     => $url,                 // Original-Link 1:1 speichern
                'is_custom_domain'  => true,
                'sales_page_source' => self::stripFragment($url),
            ];
        }

        return null;
    }

    /**
     * v1.3: Erkennt Amazon-Produkt- und Kurzlinks.
     * Amazon-Marktplaetze (DACH-Fokus + gaengige EU) und amzn.to/amzn.eu.
     */
    private static function isAmazonUrl(string $url): bool
    {
        if (!preg_match('#^https?://#i', $url)) return false;
        return (bool)preg_match(
            '#^https?://([a-z0-9-]+\.)?(amazon\.(de|com|co\.uk|fr|it|es|nl|se|pl|com\.be)|amzn\.(to|eu))/#i',
            $url
        );
    }

    /**
     * v1.3: Zieht das Amazon-Tracking-Tag (?tag=... / &tag=...). Optional —
     * bei Kurzlinks (amzn.to) ist es nicht sichtbar, dann null.
     */
    private static function extractAmazonTag(string $url): ?string
    {
        if (preg_match('/[?&]tag=([a-zA-Z0-9_.\-]+)/i', $url, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * v1.3: Deterministische Pseudo-Produkt-ID fuer Amazon.
     * Bevorzugt die ASIN (stabil pro Produkt), sonst Hash der URL ohne Query.
     * Format: az_{...} → erfuellt ^[a-zA-Z0-9_-]{1,50}$
     */
    private static function deriveAmazonProductId(string $url): string
    {
        // ASIN aus /dp/ASIN, /gp/product/ASIN oder /product/ASIN
        if (preg_match('#/(?:dp|gp/product|product)/([A-Z0-9]{10})#i', $url, $m)) {
            return 'az_' . strtoupper($m[1]);
        }
        // Fallback (z.B. amzn.to-Kurzlink): Hash der URL ohne Query/Fragment
        $base = preg_replace('/[?#].*$/', '', $url);
        return 'az_' . substr(sha1($base), 0, 8);
    }

    /**
     * v1.4: Leitet den Produkttitel aus dem Amazon-URL-Slug ab.
     * Amazon-Produktlinks haben das Format /{titel-slug}/dp/{ASIN}/... —
     * der Slug ist eine zuverlaessige Titelquelle, auch wenn der Server-Fetch
     * blockt. Bei Direktlinks (/dp/ASIN ohne Slug) oder Kurzlinks: ''.
     */
    private static function amazonTitleFromUrl(string $url): string
    {
        if (!preg_match('#amazon\.[a-z.]+/([^/?#]+)/(?:dp|gp/product|product)/#i', $url, $m)) {
            return '';
        }
        $slug = rawurldecode($m[1]);
        if (stripos($slug, 'ref=') === 0 || strcasecmp($slug, 'gp') === 0) return '';
        $title = trim(preg_replace('/\s+/', ' ', str_replace('-', ' ', $slug)));
        if (mb_strlen($title) < 4) return '';
        return mb_substr($title, 0, 200);
    }

    /**
     * v1.4: Baut eine Amazon-Produktbild-URL aus der ASIN (Pseudo-ID az_ASIN).
     * Nutzt das oeffentliche Amazon-Bild-CDN (P-Pfad). Diese URL laedt im
     * Endnutzer-Browser zuverlaessig (CDN, kein IP-Block fuer Endkunden) —
     * auch wenn der Server-Fetch der Produktseite selbst blockt.
     * Nur bei echter 10-stelliger ASIN (nicht bei Hash-Pseudo-IDs).
     */
    private static function amazonImageFromAsin(string $pseudoId): string
    {
        if (!preg_match('/^az_([A-Z0-9]{10})$/i', $pseudoId, $m)) return '';
        $asin = strtoupper($m[1]);
        return 'https://images-na.ssl-images-amazon.com/images/P/' . $asin . '.01._SCLZZZZZZZ_.jpg';
    }

    /**
     * Zieht die Affiliate-ID aus #aff=... oder ?aff=... / &aff=...
     */
    private static function extractAffParam(string $url): ?string
    {
        // #aff=xy  (Fragment hat Vorrang, so generiert DS24)
        if (preg_match('/#.*?\baff=([a-zA-Z0-9_.\-]+)/i', $url, $m)) {
            return $m[1];
        }
        // ?aff=xy oder &aff=xy
        if (preg_match('/[?&]aff=([a-zA-Z0-9_.\-]+)/i', $url, $m)) {
            return $m[1];
        }
        return null;
    }

    /**
     * Deterministische, slug-sichere Pseudo-Produkt-ID aus der Sales-Page-URL
     * (ohne Fragment). Dient als ref_digistore_product_id + Dublettencheck.
     * Format: cd_{8-hex} → erfuellt ^[a-zA-Z0-9_-]{1,50}$
     */
    private static function deriveProductIdFromUrl(string $url): string
    {
        return 'cd_' . substr(sha1(self::stripFragment($url)), 0, 8);
    }

    private static function stripFragment(string $url): string
    {
        $pos = strpos($url, '#');
        return $pos === false ? $url : substr($url, 0, $pos);
    }

    public static function normalizePromolink(string $productId, string $affiliateId): string
    {
        $pid = preg_replace('/[^a-zA-Z0-9_-]/', '', $productId);
        $aid = preg_replace('/[^a-zA-Z0-9_-]/', '', $affiliateId);
        return 'https://www.digistore24.com/redir/' . $pid . '/' . $aid . '/';
    }

    public static function buildPromolink(string $productId, string $affiliateId): string
    {
        return self::normalizePromolink($productId, $affiliateId);
    }

    /**
     * Holt oeffentliche DS24-Sales-Page (klassische Produkt-ID).
     */
    private function fetchSalesPage(string $productId): array
    {
        $url = 'https://www.digistore24.com/product/' . urlencode($productId);
        return $this->fetchUrl($url);
    }

    /**
     * v1.1: Holt beliebige Sales-Page-URL + extrahiert OG/JSON-LD.
     */
    private function fetchUrl(string $url): array
    {
        $html = $this->httpGet($url);
        if ($html === null || strlen($html) < 200) {
            return [
                'name' => '', 'description' => '', 'image_url' => '',
                'price_eur' => 0.0, 'sales_page_url' => $url,
                'fetch_status' => 'failed',
            ];
        }
        return [
            'name'           => self::extractMeta($html, 'og:title') ?: self::extractTitle($html) ?: '',
            'description'    => self::extractMeta($html, 'og:description') ?: '',
            'image_url'      => self::extractImage($html, $url),
            'price_eur'      => self::extractPrice($html),
            'sales_page_url' => $url,
            'fetch_status'   => 'ok',
        ];
    }

    private function httpGet(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_USERAGENT      => self::USER_AGENT,
            CURLOPT_HTTPHEADER     => [
                'Accept: text/html,application/xhtml+xml',
                'Accept-Language: de,en;q=0.8',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 400) return null;
        return $body;
    }

    private static function extractMeta(string $html, string $property): string
    {
        // og:title etc. — beide Reihenfolgen (property/name first)
        $patterns = [
            '#<meta[^>]+property=["\']' . preg_quote($property, '#') . '["\'][^>]+content=["\']([^"\']+)["\']#i',
            '#<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']' . preg_quote($property, '#') . '["\']#i',
            '#<meta[^>]+name=["\']' . preg_quote($property, '#') . '["\'][^>]+content=["\']([^"\']+)["\']#i',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $html, $m)) {
                return self::cleanText(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        return '';
    }

    /**
     * v1.2: Bild-URL bestimmen. Reihenfolge:
     *   1. og:image  2. twitter:image  3. erstes echtes Inhaltsbild
     * data:-Platzhalter (lazy-load) sowie Icons/Logos/Spacer werden uebersprungen.
     * Relative URLs werden gegen $baseUrl absolut gemacht.
     */
    private static function extractImage(string $html, string $baseUrl): string
    {
        foreach (['og:image', 'twitter:image'] as $prop) {
            $img = self::extractMeta($html, $prop);
            if ($img !== '' && stripos($img, 'data:') !== 0) {
                return self::absolutizeUrl($img, $baseUrl);
            }
        }
        // Fallback: erstes echtes <img src> (kein data:, kein Icon/Logo/Spacer)
        if (preg_match_all('#<img[^>]+src=["\']([^"\']+)["\']#i', $html, $mm)) {
            foreach ($mm[1] as $src) {
                $src = trim($src);
                if ($src === '' || stripos($src, 'data:') === 0) continue;
                if (preg_match('#(icon|logo|spacer|pixel|blank|cc-icons|placeholder|avatar)#i', $src)) continue;
                return self::absolutizeUrl($src, $baseUrl);
            }
        }
        return '';
    }

    /**
     * v1.2: Macht eine evtl. relative Bild-URL absolut.
     */
    private static function absolutizeUrl(string $u, string $base): string
    {
        $u = trim($u);
        if ($u === '') return '';
        if (preg_match('#^https?://#i', $u)) return $u;
        if (strpos($u, '//') === 0) return 'https:' . $u;
        $p = parse_url($base);
        $origin = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '');
        if ($origin === '://') return $u;
        if (strpos($u, '/') === 0) return $origin . $u;
        return $origin . '/' . ltrim($u, '/');
    }

    private static function extractTitle(string $html): string
    {
        if (preg_match('#<title[^>]*>([^<]+)</title>#i', $html, $m)) {
            return self::cleanText(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return '';
    }

    /**
     * Versucht Preis aus Schema.org JSON-LD oder Microdata zu lesen.
     */
    private static function extractPrice(string $html): float
    {
        // JSON-LD (Schema.org)
        if (preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m)) {
            foreach ($m[1] as $json) {
                $data = json_decode(trim($json), true);
                if (!is_array($data)) continue;
                $price = self::findPriceRecursive($data);
                if ($price > 0) return $price;
            }
        }
        // Open Graph Product-Tag (selten)
        $ogPrice = self::extractMeta($html, 'product:price:amount') ?: self::extractMeta($html, 'og:price:amount');
        if ($ogPrice && is_numeric($ogPrice)) return (float)$ogPrice;
        return 0.0;
    }

    private static function findPriceRecursive(array $data): float
    {
        if (isset($data['offers'])) {
            $offers = $data['offers'];
            if (isset($offers['price']) && is_numeric($offers['price'])) return (float)$offers['price'];
            if (is_array($offers)) {
                foreach ($offers as $o) {
                    if (is_array($o) && isset($o['price']) && is_numeric($o['price'])) return (float)$o['price'];
                }
            }
        }
        if (isset($data['price']) && is_numeric($data['price'])) return (float)$data['price'];
        foreach ($data as $v) {
            if (is_array($v)) { $p = self::findPriceRecursive($v); if ($p > 0) return $p; }
        }
        return 0.0;
    }

    private static function cleanText(string $s): string
    {
        $s = preg_replace('/\s+/', ' ', $s);
        return trim(mb_substr($s, 0, 500));
    }
}
