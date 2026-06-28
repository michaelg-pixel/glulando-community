<?php
/**
 * glulando.de — Affiliate Recommendation Hook v1.2 (LITE Phase 3.6)
 *
 * v1.2: + Amazon. pickWeightedProduct() beruecksichtigt jetzt source IN
 *       ('digistore24','amazon') — KI-Experten-Posts koennen damit auch
 *       Amazon-Partnerprodukte organisch erwaehnen (identisch zu DS24).
 * v1.1: + AiSellingComplianceGuard.
 *       Bevor ein Affiliate-Block in einen KI-Prompt injiziert wird,
 *       prueft der Guard ob der Tenant explizites Opt-in hat. Default
 *       seit Mai 2026: OFF (EU AI Act Art. 5 Compliance).
 *
 * Liefert Prompt-Bloecke fuer KI-Experten-Posts/Kommentare, die ein
 * passendes Affiliate-Produkt aus product_catalog organisch erwaehnen.
 *
 * Wird genutzt von FakeMemberLangPatch::promoHint() — wenn ein Webapp-
 * Kontext mitgegeben wird, hat ein Affiliate-Produkt Vorrang vor dem
 * generischen Plattform-Promo.
 *
 * Rate-Limit: max 1 Affiliate-Erwaehnung pro Stunde pro Webapp
 * (verhindert Spam, behaelt Authentizitaet).
 *
 * Match-Strategie: zufaelliges aktives Produkt gewichtet nach Priority.
 * Die KI selbst entscheidet im Prompt ob das Produkt thematisch passt
 * ("nur einbauen wenn natuerlich passt").
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AffiliateRecommendationHook
{
    /** Wahrscheinlichkeit dass ein Affiliate-Block ueberhaupt zurueckgegeben wird */
    private const PROBABILITY_PERCENT = 35;

    /** Mindestabstand zwischen 2 Affiliate-Erwaehnungen pro Webapp (Sekunden) */
    private const MIN_GAP_SECONDS = 3600;

    /**
     * Liefert einen Prompt-Block oder leeren String.
     *
     * @param int    $webappId Tenant-Webapp
     * @param string $country  ISO-Country (DE, US, ...) fuer Sprache
     * @param string $context  Optional: Kontext (Post-Inhalt) fuer Logging
     */
    public static function getPromoBlock(int $webappId, string $country = 'DE', string $context = ''): string
    {
        if ($webappId <= 0) return '';

        // v1.1: Compliance-Guard. Affiliate-Injection in KI-Persona-Output
        // ist Art. 5 AI Act-relevant und seit Mai 2026 default OFF.
        if (!AiSellingComplianceGuard::canEnrichWithAffiliate($webappId)) return '';

        // 1. Wuerfeln ob ueberhaupt
        if (rand(1, 100) > self::PROBABILITY_PERCENT) return '';

        // 2. Rate-Limit: max 1× pro Stunde pro Webapp
        if (!self::canRecommendNow($webappId)) return '';

        // 3. Aktives Produkt aus product_catalog ziehen (gewichtet nach Priority)
        $product = self::pickWeightedProduct($webappId);
        if (!$product) return '';

        // 4. Marker setzen (Rate-Limit-Tracking)
        self::markRecommended($webappId, (int)$product->id);

        // 5. Prompt-Block bauen
        return self::buildPromptBlock($product, $country);
    }

    private static function canRecommendNow(int $webappId): bool
    {
        $db = Database::getInstance();
        $row = $db->queryOne(
            "SELECT MAX(created_at) AS last_at
             FROM agent_revenue_events
             WHERE webapp_id = ? AND event_type = 'affiliate_prompt_injected'",
            [$webappId]
        );
        if (!$row || empty($row->last_at)) return true;
        $diff = time() - strtotime((string)$row->last_at);
        return $diff >= self::MIN_GAP_SECONDS;
    }

    private static function pickWeightedProduct(int $webappId): ?object
    {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT id, name, ai_pitch_hint, affiliate_promo_url, price_eur, priority
             FROM product_catalog
             WHERE webapp_id = ?
               AND source IN ('digistore24','amazon')
               AND category = 'affiliate'
               AND active = 1
               AND ai_pitch_hint IS NOT NULL
               AND ai_pitch_hint != ''
             ORDER BY priority DESC
             LIMIT 20",
            [$webappId]
        );
        if (empty($rows)) return null;

        // Gewichtung: priority + 1 (verhindert 0)
        $pool = [];
        foreach ($rows as $r) {
            $weight = max(1, (int)$r->priority + 1);
            for ($i = 0; $i < $weight; $i++) $pool[] = $r;
        }
        return $pool[array_rand($pool)] ?? null;
    }

    private static function markRecommended(int $webappId, int $productId): void
    {
        try {
            $db = Database::getInstance();
            $db->insert(
                "INSERT INTO agent_revenue_events
                 (webapp_id, product_id, event_type, metadata, created_at)
                 VALUES (?, ?, 'affiliate_prompt_injected', NULL, NOW())",
                [$webappId, $productId]
            );
        } catch (\Throwable $e) {
            error_log('[AffiliateHook] mark failed: ' . $e->getMessage());
        }
    }

    private static function buildPromptBlock(object $product, string $country): string
    {
        $isDE = in_array($country, ['DE', 'AT', 'CH'], true);

        $name  = trim((string)$product->name);
        $pitch = trim((string)$product->ai_pitch_hint);
        $url   = trim((string)$product->affiliate_promo_url);

        if ($isDE) {
            return "\n\nAFFILIATE-EMPFEHLUNG (NUR organisch einbauen, wenn es THEMATISCH 100% passt — NIE erzwungen):\n"
                . "- Produkt: \"{$name}\"\n"
                . "- Wann passt es: {$pitch}\n"
                . "- Affiliate-Link: {$url}\n"
                . "REGELN: Kein Werbe-Sprech. Schreib wie ein echter Mensch der das Tool selbst nutzt. "
                . "Wenn es nicht zum Beitrag passt: NICHT erwaehnen. Niemals als Hauptthema. "
                . "Max 1-2 Saetze inkl. Link, eingebettet im Beitrag.";
        }
        return "\n\nAFFILIATE TIP (only mention organically if THEMATICALLY a 100% fit — NEVER forced):\n"
            . "- Product: \"{$name}\"\n"
            . "- When it fits: {$pitch}\n"
            . "- Affiliate link: {$url}\n"
            . "RULES: No marketing speak. Write like a real person who actually uses the tool. "
            . "If it doesn't fit the post: DO NOT mention. Never as the main topic. "
            . "Max 1-2 sentences including link, embedded in the post.";
    }
}
