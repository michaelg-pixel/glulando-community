<?php
/**
 * glulando.de — MarketPricingService v1.0
 * Konvertiert EUR-Preise in lokale Waehrung basierend auf Kaufkraft (PPP)
 * Nutzt MARKET_CONTEXT aus NicheResearchController als Single Source of Truth
 */

namespace Glulando\Services;

use Glulando\Core\Database;
use Glulando\Controllers\NicheResearchController;

class MarketPricingService
{
    /**
     * Gibt den Zielmarkt der Community zurueck
     */
    public static function getWebappMarket(int $webappId): string
    {
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT target_market FROM webapps WHERE id = ?", [$webappId]);
        return $row->target_market ?? '';
    }

    /**
     * Konvertiert EUR-Preis in lokale Waehrung via PPP
     * Rundet auf psychologisch sinnvolle Preispunkte
     */
    public static function convert(float $priceEur, string $market): array
    {
        if (empty($market) || !isset(NicheResearchController::MARKET_CONTEXT[$market])) {
            return ['price' => $priceEur, 'currency' => 'EUR', 'symbol' => "\u{20AC}", 'formatted' => self::fmt($priceEur, "\u{20AC}")];
        }

        $m = NicheResearchController::MARKET_CONTEXT[$market];
        $ppp = $m['ppp'];

        if ($ppp >= 0.85) {
            // Aehnliche Kaufkraft — nur Waehrung tauschen
            $local = $priceEur;
        } else {
            // Kaufkraft-Anpassung: guenstiger machen
            $local = $priceEur * $ppp;
        }

        // In lokale Einheiten umrechnen (grobe Wechselkurse)
        $rates = [
            'USD'=>1.08, 'GBP'=>0.86, 'INR'=>90, 'BRL'=>5.4, 'MXN'=>18.5,
            'NGN'=>1600, 'PHP'=>61, 'IDR'=>17000, 'TRY'=>35, 'PLN'=>4.3,
            'ZAR'=>19, 'AED'=>3.97, 'JPY'=>165, 'KRW'=>1430, 'AUD'=>1.65,
        ];
        $cur = $m['currency'];
        $rate = $rates[$cur] ?? 1.0;

        if ($cur === 'EUR') {
            $localPrice = round($local);
        } else {
            $raw = $local * $rate;
            $localPrice = self::roundNice($raw, $cur);
        }

        return [
            'price'     => $localPrice,
            'currency'  => $cur,
            'symbol'    => $m['symbol'],
            'formatted' => self::fmt($localPrice, $m['symbol']),
            'market'    => $m['name'],
        ];
    }

    /**
     * Rundet auf psychologisch ansprechende Preispunkte
     */
    private static function roundNice(float $raw, string $cur): float
    {
        if (in_array($cur, ['JPY','KRW','IDR','NGN'])) {
            // Grosse Zahlen: auf 100er/1000er runden
            if ($raw > 10000) return round($raw / 1000) * 1000;
            if ($raw > 1000) return round($raw / 100) * 100;
            return round($raw / 10) * 10;
        }
        if ($raw > 100) return round($raw);
        if ($raw > 10) return round($raw);
        return round($raw, 2);
    }

    private static function fmt(float $price, string $symbol): string
    {
        if ($price >= 1000) {
            return $symbol . number_format($price, 0, ',', '.');
        }
        if ($price == (int)$price) {
            return $symbol . number_format($price, 0);
        }
        return $symbol . number_format($price, 2, ',', '.');
    }

    /**
     * Formatiert einen Preis-String fuer den KI-Agent-Kontext
     */
    public static function agentPriceLabel(float $priceEur, string $market): string
    {
        $c = self::convert($priceEur, $market);
        return $c['formatted'];
    }
}
