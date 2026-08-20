<?php
/**
 * glulando.de — DS24 Sales-Page Fetcher v1.5 (LITE Phase 3.6)
 *
 * Parst Promolinks (DS24 / Custom-Domain / Amazon) und holt Produkt-Daten
 * aus der oeffentlichen Sales-Page via Open Graph — wie ein Link-Preview.
 *
 * v1.5: Fetch-Haertung. Viele Funnel-Builder-Seiten (FunnelCockpit, Systeme,
 *       ClickFunnels) blocken Bot-User-Agents oder liefern nur gzip aus —
 *       Ergebnis: leerer Name + kein Bild. Jetzt: echter Browser-UA,
 *       CURLOPT_ENCODING (gzip/deflate/br), 5 Redirects, ein Retry.
 *       Zusaetzlich erweiterte Bild-Erkennung: og:image:secure_url,
 *       twitter:image:src, <link rel="image_src">, JSON-LD "image" —
 *       plus Filter gegen Tracking-Pixel. Fehlt der Titel komplett, wird
 *       der Domainname als Namens-Fallback genutzt (statt "").
 * v1.4: Amazon-Fallbacks (Titel aus URL-Slug, Bild aus ASIN via Bild-CDN).
 * v1.3: Amazon-Partnerlinks (Tag bleibt 1:1 erhalten), Pseudo-ID az_{...}.
 * v1.2: Bild-Fallback twitter:image + erstes echtes Inhaltsbild.
 * v1.1: Custom-Domain-Promolinks (#aff= / ?aff=), Pseudo-ID cd_{8-hex}.
 * v1.0: redir/content-Links auf digistore24.com / checkout-ds24.com
 *
 * Returns:
 *   ['product_id' => '685858', 'affiliate_id' => 'lars-fit',
 *    'name' => '...', 'description' => '...', 'image_url' => '...',
 *    'price_eur' => 97.00, 'sales_page_url' => '...']
 */

namespace Glulando\Services;

class Ds24SalesPageFetcher
{
    private const TIMEOUT_SECONDS = 10;

    /** v1.5: Echter Browser-UA — Bot-UAs werden von Funnel-Buildern geblockt. */
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';
    /** v1.5: Zweiter Versuch als Social-Crawler — manche Seiten liefern nur diesem OG-Tags. */
    private const USER_AGENT_RETRY = 'facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)';

    /**
     * Hauptfunktion: parst Link + fetcht Sales-Page + extrahiert Daten.
     *
     * @throws \InvalidArgumentException bei ungueltiger URL
     */
    public function fetchByPromolink(string $promolink): array
    {
        $parsed = self::parsePromolink($promolink);
        if (!$parsed) {
            throw new \InvalidArgumentException('Kein gueltiger Promolink. Erwartet: digistore24.com/redir/{produkt-id}/{affiliate-id}/, eine Sales-Page mit #aff=... oder ein Amazon-Partnerlink.');
        }

        $isAmazon = !empty($parsed['is_amazon']);
        if ($isAmazon || !empty($parsed['is_custom_domain'])) {
            $pageData = $this->fetchUrl($parsed['sales_page_source']);
        } else {
            $pageData = $this->fetchSalesPage($parsed['product_id']);
        }

        // v1.4: Amazon-Fallbacks (Titel aus Slug, Bild aus ASIN)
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

        // v1.5: Namens-Fallback aus der Domain, damit das Feld nie leer bleibt.
        if (trim((string)($pageData['name'] ?? '')) === '' && !empty($parsed['sales_page_source'])) {
            $pageData['name'] = self::nameFromHost((string)$parsed['sales_page_source']);
        }

        unset($parsed['is_custom_domain'], $parsed['is_amazon'], $parsed['sales_page_source']);
        return array_merge($parsed, $pageData);
    }

    /**
     * Parst Promolink-URL → product_id + affiliate_id. Statisch, keine HTTP-Calls.
     */
    public static function parsePromolink(string $url): ?array
    {
        $url = trim($url);
        if ($url === '') return null;

        // 1) Klassische DS24-Links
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

        // 2) Amazon-Partnerlink (Tag steckt bereits drin → 1:1 speichern)
        if (self::isAmazonUrl($url)) {
            return [
                'product_id'        => self::deriveAmazonProductId($url),
                'affiliate_id'      => self::extractAmazonTag($url) ?? 'amazon',
                'promolink_url'     => $url,
                'is_amazon'         => true,
                'sales_page_source' => $url,
            ];
        }

        // 3) Custom-Domain-Sales-Page mit #aff= oder ?aff=
        $aff = self::extractAffParam($url);
        if ($aff !== null && preg_match('#^https?://#i', $url)) {
            return [
                'product_id'        => self::deriveProductIdFromUrl($url),
                'affiliate_id'      => $aff,
                'promolink_url'     => $url,
                'is_custom_domain'  => true,
                'sales_page_source' => self::stripFragment($url),
            ];
        }

        return null;
    }

    private static function isAmazonUrl(string $url): bool
    {
        if (!preg_match('#^https?://#i', $url)) return false;
        return (bool)preg_match(
            '#^https?://([a-z0-9-]+\.)?(amazon\.(de|com|co\.uk|fr|it|es|nl|se|pl|com\.be)|amzn\.(to|eu))/#i',
            $url
        );
    }

    private static function extractAmazonTag(string $url): ?string
    {
        if (preg_match('/[?&]tag=([a-zA-Z0-9_.\-]+)/i', $url, $m)) return $m[1];
        return null;
    }

    private static function deriveAmazonProductId(string $url): string
    {
        if (preg_match('#/(?:dp|gp/product|product)/([A-Z0-9]{10})#i', $url, $m)) {
            return 'az_' . strtoupper($m[1]);
        }
        $base = preg_replace('/[?#].*$/', '', $url);
        return 'az_' . substr(sha1($base), 0, 8);
    }

    private static function amazonTitleFromUrl(string $url): string
    {
        if (!preg_match('#amazon\.[a-z.]+/([^/?#]+)/(?:dp|gp/product|product)/#i', $url, $m)) return '';
        $slug = rawurldecode($m[1]);
        if (stripos($slug, 'ref=') === 0 || strcasecmp($slug, 'gp') === 0) return '';
        $title = trim(preg_replace('/\s+/', ' ', str_replace('-', ' ', $slug)));
        if (mb_strlen($title) < 4) return '';
        return mb_substr($title, 0, 200);
    }

    private static function amazonImageFromAsin(string $pseudoId): string
    {
        if (!preg_match('/^az_([A-Z0-9]{10})$/i', $pseudoId, $m)) return '';
        return 'https://images-na.ssl-images-amazon.com/images/P/' . strtoupper($m[1]) . '.01._SCLZZZZZZZ_.jpg';
    }

    /**
     * v1.5: Lesbarer Namens-Fallback aus dem Host (easyinstaai.com → Easyinstaai).
     */
    private static function nameFromHost(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (!$host) return '';
        $host = preg_replace('/^www\./i', '', $host);
        $base = explode('.', $host)[0] ?? '';
        $base = trim(str_replace(['-', '_'], ' ', $base));
        if ($base === '') return '';
        return mb_convert_case($base, MB_CASE_TITLE, 'UTF-8');
    }

    private static function extractAffParam(string $url): ?string
    {
        if (preg_match('/#.*?\baff=([a-zA-Z0-9_.\-]+)/i', $url, $m)) return $m[1];
        if (preg_match('/[?&]aff=([a-zA-Z0-9_.\-]+)/i', $url, $m)) return $m[1];
        return null;
    }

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

    private function fetchSalesPage(string $productId): array
    {
        return $this->fetchUrl('https://www.digistore24.com/product/' . urlencode($productId));
    }

    private function fetchUrl(string $url): array
    {
        $html = $this->httpGet($url, self::USER_AGENT);
        // v1.5: Retry als Social-Crawler wenn nichts/zu wenig kam
        if ($html === null || strlen($html) < 200) {
            $html = $this->httpGet($url, self::USER_AGENT_RETRY);
        }
        if ($html === null || strlen($html) < 120) {
            return [
                'name' => '', 'description' => '', 'image_url' => '',
                'price_eur' => 0.0, 'sales_page_url' => $url,
                'fetch_status' => 'failed',
            ];
        }
        return [
            'name'           => self::extractMeta($html, 'og:title') ?: self::extractTitle($html) ?: '',
            'description'    => self::extractMeta($html, 'og:description') ?: self::extractMeta($html, 'description') ?: '',
            'image_url'      => self::extractImage($html, $url),
            'price_eur'      => self::extractPrice($html),
            'sales_page_url' => $url,
            'fetch_status'   => 'ok',
        ];
    }

    private function httpGet(string $url, string $userAgent): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_USERAGENT      => $userAgent,
            CURLOPT_ENCODING       => '', // v1.5: gzip/deflate/br automatisch entpacken
            CURLOPT_HTTPHEADER     => [
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language: de-DE,de;q=0.9,en;q=0.8',
                'Upgrade-Insecure-Requests: 1',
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
        $patterns = [
            '#<meta[^>]+property=["\']' . preg_quote($property, '#') . '["\'][^>]+content=["\']([^"\']+)["\']#i',
            '#<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']' . preg_quote($property, '#') . '["\']#i',
            '#<meta[^>]+name=["\']' . preg_quote($property, '#') . '["\'][^>]+content=["\']([^"\']+)["\']#i',
            '#<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']' . preg_quote($property, '#') . '["\']#i',
        ];
        foreach ($patterns as $p) {
            if (preg_match($p, $html, $m)) {
                return self::cleanText(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }
        return '';
    }

    /**
     * v1.5: Bild-URL bestimmen. Reihenfolge:
     *   og:image → og:image:secure_url → twitter:image(:src)
     *   → <link rel="image_src"> → JSON-LD "image" → erstes echtes <img>
     * data:-Platzhalter, Icons/Logos/Spacer und Tracking-Pixel werden uebersprungen.
     */
    private static function extractImage(string $html, string $baseUrl): string
    {
        $metaProps = ['og:image', 'og:image:secure_url', 'twitter:image', 'twitter:image:src'];
        foreach ($metaProps as $prop) {
            $img = self::extractMeta($html, $prop);
            if ($img !== '' && stripos($img, 'data:') !== 0) {
                return self::absolutizeUrl($img, $baseUrl);
            }
        }

        // <link rel="image_src" href="...">
        if (preg_match('#<link[^>]+rel=["\']image_src["\'][^>]+href=["\']([^"\']+)["\']#i', $html, $m)) {
            if (stripos($m[1], 'data:') !== 0) return self::absolutizeUrl($m[1], $baseUrl);
        }

        // JSON-LD "image": "..."  bzw.  "image": ["..."]
        if (preg_match('#"image"\s*:\s*(?:\[\s*)?["\'](https?://[^"\']+)["\']#i', $html, $m)) {
            if (!self::isJunkImage($m[1])) return $m[1];
        }

        // Fallback: erstes echtes <img src>
        if (preg_match_all('#<img[^>]+src=["\']([^"\']+)["\']#i', $html, $mm)) {
            foreach ($mm[1] as $src) {
                $src = trim($src);
                if ($src === '' || stripos($src, 'data:') === 0) continue;
                if (self::isJunkImage($src)) continue;
                return self::absolutizeUrl($src, $baseUrl);
            }
        }
        return '';
    }

    /**
     * v1.5: Icons, Logos, Spacer und Tracking-Pixel aussortieren.
     */
    private static function isJunkImage(string $src): bool
    {
        return (bool)preg_match(
            '#(icon|logo|spacer|pixel|blank|cc-icons|placeholder|avatar|tracking|1x1|badge|sprite)#i',
            $src
        );
    }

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

    private static function extractPrice(string $html): float
    {
        if (preg_match_all('#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m)) {
            foreach ($m[1] as $json) {
                $data = json_decode(trim($json), true);
                if (!is_array($data)) continue;
                $price = self::findPriceRecursive($data);
                if ($price > 0) return $price;
            }
        }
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
