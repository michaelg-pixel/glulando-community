<?php
/**
 * glulando.de — OfferContextHelper v1.0
 *
 * Liefert eine kompakte Angebots-Liste fuer System-Prompts.
 * Alle aktiven Eintraege aus product_catalog (eigene + Affiliate),
 * gruppiert + mit Preis + Link.
 *
 * Wird von KI-Reply-Generatoren genutzt damit die KI Preise und URLs
 * korrekt nennen kann (kein Halluzinieren mehr noetig).
 *
 * Genutzt in:
 *   - SpaceAutoReplyService::generateReply
 *   - CommunityAiController::buildAiReply
 *   - FakeMemberExpertReplyService::generateExpertResponse
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class OfferContextHelper
{
    private const MAX_OWN = 8;
    private const MAX_AFFILIATE = 6;

    /**
     * Liefert einen Block fuer den System-Prompt mit allen relevanten Angeboten.
     * Wenn der Tenant keine Produkte hat, wird ein leerer String zurueckgegeben.
     */
    public static function getOfferBlock(int $webappId): string
    {
        if ($webappId <= 0) return '';

        $db = Database::getInstance();

        // Eigene Angebote (eigene Coachings/Kurse/Produkte des Admins)
        $own = $db->query(
            "SELECT name, description, price_eur, billing_type, billing_interval, currency,
                    purchase_url, target_audience, benefits, ai_pitch_hint, valid_until
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
                   AND category IN ('product','coaching','credit_pack')
                   AND (valid_from IS NULL OR valid_from <= NOW())
                   AND (valid_until IS NULL OR valid_until > NOW())
             ORDER BY priority DESC, sort_order ASC, id ASC LIMIT ?",
            [$webappId, self::MAX_OWN]
        );

        // Affiliate-Empfehlungen (DS24-Produkte, Admin-Kommission)
        $affiliate = $db->query(
            "SELECT name, description, price_eur, billing_type, currency,
                    affiliate_promo_url, target_audience, benefits, ai_pitch_hint, valid_until
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
                   AND category = 'affiliate'
                   AND (valid_from IS NULL OR valid_from <= NOW())
                   AND (valid_until IS NULL OR valid_until > NOW())
             ORDER BY priority DESC, sort_order ASC, id ASC LIMIT ?",
            [$webappId, self::MAX_AFFILIATE]
        );

        if (empty($own) && empty($affiliate)) return '';

        $block = "\n\n## VERFUEGBARE ANGEBOTE (du DARFST diese mit Preis und Link nennen):\n";

        if (!empty($own)) {
            $block .= "\n### Eigene Angebote des Coaches\n";
            foreach ($own as $p) $block .= self::formatLine($p, $p->purchase_url ?? '');
        }

        if (!empty($affiliate)) {
            $block .= "\n### Affiliate-Empfehlungen (Coach erhaelt Provision)\n";
            foreach ($affiliate as $p) $block .= self::formatLine($p, $p->affiliate_promo_url ?? '');
        }

        $block .= "\n## REGELN:\n";
        $block .= "- Bei Preisfragen: Nenne EXAKT den Preis aus der Liste oben.\n";
        $block .= "- Bei \"Was empfiehlst du fuer X?\": Pick das passendste Angebot, nenne Preis + Link.\n";
        $block .= "- Bei Affiliate: Markier es transparent (\"das nutze ich selbst\" oder \"empfehle ich dir\").\n";
        $block .= "- ERFINDE NIE Preise oder Produkte, die NICHT in der Liste stehen.\n";
        $block .= "- Wenn nichts passt: Sage ehrlich \"da gibt es aktuell kein Angebot von uns\".\n";

        return $block;
    }

    private static function formatLine(object $p, string $url): string
    {
        $name = trim((string)$p->name);
        $price = (float)($p->price_eur ?? 0);
        $cur = strtoupper(trim((string)($p->currency ?? 'EUR')));
        $billingType = $p->billing_type ?? 'one_time';
        $interval = $p->billing_interval ?? null;

        $priceStr = $price > 0
            ? number_format($price, 2, ',', '.') . " {$cur}"
            : 'kostenlos';

        if ($billingType === 'recurring' && $interval) {
            $intMap = ['month' => 'Monat', 'year' => 'Jahr', 'week' => 'Woche'];
            $priceStr .= ' / ' . ($intMap[$interval] ?? $interval);
        } elseif ($billingType === 'one_time' && $price > 0) {
            $priceStr .= ' einmalig';
        }

        $line = "- \"{$name}\" — {$priceStr}\n";

        $audience = trim((string)($p->target_audience ?? ''));
        if ($audience !== '') $line .= "  Fuer: " . mb_substr($audience, 0, 120) . "\n";

        $benefits = trim((string)($p->benefits ?? ''));
        if ($benefits !== '') $line .= "  Hilft bei: " . mb_substr($benefits, 0, 160) . "\n";

        $pitch = trim((string)($p->ai_pitch_hint ?? ''));
        if ($pitch !== '' && $audience === '' && $benefits === '') {
            $line .= "  Pitch: " . mb_substr($pitch, 0, 180) . "\n";
        }

        if ($url !== '') $line .= "  Link: {$url}\n";

        if (!empty($p->valid_until) && strtotime($p->valid_until) > time()) {
            $line .= "  AKTION laeuft noch bis " . date('d.m.Y', strtotime($p->valid_until)) . "\n";
        }

        return $line;
    }
}
