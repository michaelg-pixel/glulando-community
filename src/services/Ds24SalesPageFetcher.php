<?php
/**
 * glulando.de — DS24 Sales-Page Fetcher v1.0 (LITE Phase 3.1)
 *
 * Parst DS24-Promolinks und holt Produkt-Daten aus der oeffentlichen
 * Sales-Page via Open Graph Tags. Funktioniert wie ein Link-Preview
 * (WhatsApp, Slack, Twitter etc.) — keine API noetig, kein Scraping.
 *
 * Promolink-Formate die geparst werden:
 *   https://www.digistore24.com/redir/685858/lars-fit/
 *   digistore24.com/redir/685858/lars-fit
 *   www.digistore24.com/redir/685858/lars-fit/?campaign=xy
 *   https://www.checkout-ds24.com/content/685858/20581/lars-fit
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
            throw new \InvalidArgumentException('Kein gueltiger DS24-Promolink. Erwartet: digistore24.com/redir/{produkt-id}/{affiliate-id}/');
        }
        $pageData = $this->fetchSalesPage($parsed['product_id']);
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

        // /redir/{pid}/{aid}/  oder  /content/{pid}/{contentlink_id}/{aid}/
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
        return null;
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
     * Holt oeffentliche Sales-Page + extrahiert Open Graph + JSON-LD.
     */
    private function fetchSalesPage(string $productId): array
    {
        $url = 'https://www.digistore24.com/product/' . urlencode($productId);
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
            'image_url'      => self::extractMeta($html, 'og:image') ?: '',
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
