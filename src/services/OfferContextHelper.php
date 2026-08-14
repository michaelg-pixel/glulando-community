<?php
/**
 * glulando.de — OfferContextHelper v1.3
 *
 * v1.3 (2026-08-14): + payment_note (product_catalog). Zahlungsmodalitaeten
 *      (z.B. "Ratenzahlung via Klarna moeglich", "alternativ Monatszahlung")
 *      werden jetzt pro Angebot in den Prompt gegeben. Vorher hatte die KI dazu
 *      keine Daten und hat Ratenzahlung faelschlich verneint. Neue Regel:
 *      Zu Zahlungsarten NUR das sagen, was unter "Zahlung" steht — sonst auf
 *      das Bestellformular verweisen.
 * v1.2 (2026-06-14): FIX "kostenlos"-Falle bei Affiliate-Produkten.
 *      Affiliate-Produkte ohne gepflegten Preis (price_eur=0) wurden bisher als
 *      "kostenlos" an die KI gegeben -> KI bewarb kostenpflichtige DS24-Fremd-
 *      produkte faelschlich als gratis (UWG-Risiko). Jetzt:
 *      - Eigene Angebote: price 0 = "kostenlos" (gilt z.B. fuer Freebies, OK).
 *      - Affiliate: price 0 = "Preis auf der Anbieterseite" (NIE "kostenlos").
 *      - Zusatzregel: KI darf Affiliate-Produkte ohne gelisteten Preis NICHT als
 *        kostenlos/gratis bezeichnen.
 * v1.1 (2026-05-11): Produkte ohne URL werden übersprungen — verhindert,
 *      dass die KI halluzinierte Links (z.B. https://example.com) generiert.
 * v1.0: Initiale Version.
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

    public static function getOfferBlock(int $webappId): string
    {
        if ($webappId <= 0) return '';

        $db = Database::getInstance();

        $own = $db->query(
            "SELECT name, description, price_eur, billing_type, billing_interval, payment_note, currency,
                    purchase_url, target_audience, benefits, ai_pitch_hint, valid_until
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
                   AND category IN ('product','coaching','credit_pack')
                   AND purchase_url IS NOT NULL AND purchase_url != ''
                   AND (valid_from IS NULL OR valid_from <= NOW())
                   AND (valid_until IS NULL OR valid_until > NOW())
             ORDER BY priority DESC, sort_order ASC, id ASC LIMIT ?",
            [$webappId, self::MAX_OWN]
        );

        $affiliate = $db->query(
            "SELECT name, description, price_eur, billing_type, payment_note, currency,
                    affiliate_promo_url, target_audience, benefits, ai_pitch_hint, valid_until
             FROM product_catalog
             WHERE webapp_id = ? AND active = 1
                   AND category = 'affiliate'
                   AND affiliate_promo_url IS NOT NULL AND affiliate_promo_url != ''
                   AND (valid_from IS NULL OR valid_from <= NOW())
                   AND (valid_until IS NULL OR valid_until > NOW())
             ORDER BY priority DESC, sort_order ASC, id ASC LIMIT ?",
            [$webappId, self::MAX_AFFILIATE]
        );

        if (empty($own) && empty($affiliate)) return '';

        $block = "\n\n## VERFUEGBARE ANGEBOTE (du DARFST diese mit Preis und Link nennen):\n";

        if (!empty($own)) {
            $block .= "\n### Eigene Angebote des Coaches\n";
            foreach ($own as $p) $block .= self::formatLine($p, $p->purchase_url ?? '', false);
        }

        if (!empty($affiliate)) {
            $block .= "\n### Affiliate-Empfehlungen (Coach erhaelt Provision)\n";
            foreach ($affiliate as $p) $block .= self::formatLine($p, $p->affiliate_promo_url ?? '', true);
        }

        $block .= "\n## REGELN:\n";
        $block .= "- Bei Preisfragen: Nenne EXAKT den Preis aus der Liste oben.\n";
        $block .= "- Bei \"Was empfiehlst du fuer X?\": Pick das passendste Angebot, nenne Preis + Link.\n";
        $block .= "- Bei Affiliate: Markier es transparent (\"empfehle ich dir\").\n";
        $block .= "- ERFINDE NIE Preise, Produkte oder Links, die NICHT in der Liste stehen.\n";
        $block .= "- Steht bei einem Angebot \"Preis auf der Anbieterseite\", dann nenne KEINEN Preis und ";
        $block .= "bezeichne es NIEMALS als kostenlos, gratis oder umsonst. Sag stattdessen, den genauen ";
        $block .= "Preis findet man auf der verlinkten Seite.\n";
        $block .= "- Bezeichne ein Angebot NUR dann als kostenlos, wenn oben ausdruecklich \"kostenlos\" steht.\n";
        // v1.3: Zahlungsarten (Raten, Monatszahlung) nur aus payment_note.
        $block .= "- Bei Fragen zu Ratenzahlung, Monatszahlung oder Zahlungsarten: Antworte AUSSCHLIESSLICH ";
        $block .= "auf Basis der Zeile \"Zahlung:\" beim jeweiligen Angebot. Steht dort nichts, sage NICHT ";
        $block .= "\"nicht moeglich\", sondern verweise auf die Zahlungsarten im Bestellformular.\n";
        $block .= "- Wenn nichts passt: Sage \"da gibt es aktuell kein Angebot\" — KEIN erfundener Link.\n";

        return $block;
    }

    /**
     * @param bool $isAffiliate true = Affiliate-Fremdprodukt. Bei price 0 wird
     *        NICHT "kostenlos" ausgegeben (Preis oft nicht gepflegt), sondern
     *        "Preis auf der Anbieterseite". Eigene Angebote (false) duerfen bei
     *        price 0 weiterhin als "kostenlos" gelten (z.B. Freebies).
     */
    private static function formatLine(object $p, string $url, bool $isAffiliate = false): string
    {
        $name = trim((string)$p->name);
        $price = (float)($p->price_eur ?? 0);
        $cur = strtoupper(trim((string)($p->currency ?? 'EUR')));
        $billingType = $p->billing_type ?? 'one_time';
        $interval = $p->billing_interval ?? null;

        if ($price > 0) {
            $priceStr = number_format($price, 2, ',', '.') . " {$cur}";
        } else {
            // price 0: eigene Angebote = kostenlos (Freebie); Affiliate = unbekannt.
            $priceStr = $isAffiliate ? 'Preis auf der Anbieterseite' : 'kostenlos';
        }

        if ($billingType === 'recurring' && $interval && $price > 0) {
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

        // v1.3: Zahlungsmodalitaeten (Raten / Monatszahlung / Klarna).
        $payment = trim((string)($p->payment_note ?? ''));
        if ($payment !== '') $line .= "  Zahlung: " . mb_substr($payment, 0, 200) . "\n";

        $pitch = trim((string)($p->ai_pitch_hint ?? ''));
        if ($pitch !== '' && $audience === '' && $benefits === '') {
            $line .= "  Pitch: " . mb_substr($pitch, 0, 180) . "\n";
        }

        $line .= "  Link: {$url}\n";

        if (!empty($p->valid_until) && strtotime($p->valid_until) > time()) {
            $line .= "  AKTION laeuft noch bis " . date('d.m.Y', strtotime($p->valid_until)) . "\n";
        }

        return $line;
    }
}
