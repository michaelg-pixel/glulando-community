<?php
/**
 * glulando.de - AI Selling Compliance Guard v1.1
 *
 * v1.1: canEnrichWithAffiliate() + canReferenceOwnProducts() lesen jetzt
 *       community_ai_config.compliance_opt_in statt der zirkulaeren
 *       autopost_allow_affiliate / autopost_use_products Spalten.
 *       Vorher: Gate-Flag war identisch mit dem Feld das es gaten sollte
 *       → einmal auf 0 gesetzt, konnte der Admin es per UI nie wieder
 *       aktivieren. Jetzt: compliance_opt_in ist der separate Gate-Flag
 *       (gesetzt vom SuperAdmin), autopost_allow_affiliate/use_products
 *       bleiben die echten Feature-Toggles des Admins.
 *
 * v1.0: Zentrale Compliance-Stelle fuer EU AI Act Art. 5 (Manipulation)
 *       und Art. 50 (Transparenz). KI-Personas duerfen NICHT direkt
 *       Affiliate-/Verkaufsempfehlungen aussprechen.
 *       Defensive Strategie: Bei DB-Fehler oder fehlender Config -> DENY.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiSellingComplianceGuard
{
    /** Cache pro Request - vermeidet DB-Last bei mehrfachen Checks. */
    private static array $cache = [];

    /**
     * Darf die KI proaktiv Sales-/Verkaufs-Posts im Feed erstellen?
     */
    public static function canDoProactiveSales(int $webappId): bool
    {
        return self::flag($webappId, 'recommend_products');
    }

    /**
     * Darf die KI im Chat Verkaufs-Antworten geben?
     */
    public static function canSendSalesReply(int $webappId): bool
    {
        return self::flag($webappId, 'sales_replies_enabled');
    }

    /**
     * Darf eine KI-Antwort/Post mit Affiliate-Links angereichert werden?
     * Gate: compliance_opt_in (SuperAdmin setzt das) — NICHT autopost_allow_affiliate
     * (das waere zirkulaer: man koennte das Feld nie wieder per UI aktivieren).
     */
    public static function canEnrichWithAffiliate(int $webappId): bool
    {
        return self::flag($webappId, 'compliance_opt_in');
    }

    /**
     * Darf die KI eigene Produkte/Kurse in Auto-Posts referenzieren?
     * Gate: compliance_opt_in — gleiche Logik wie canEnrichWithAffiliate.
     */
    public static function canReferenceOwnProducts(int $webappId): bool
    {
        return self::flag($webappId, 'compliance_opt_in');
    }

    /**
     * Strippt Affiliate-/Marketing-Links aus einem KI-Output.
     */
    public static function stripAffiliateLinks(string $text): string
    {
        $patterns = [
            '#https?://(?:www\.)?digistore24\.com\S*#i',
            '#https?://(?:www\.)?amzn\.(?:to|de)\S*#i',
            '#https?://(?:www\.)?amazon\.\S+/\S*tag=\S+#i',
            '#\?ref=[a-z0-9_\-]+#i',
            '#\?aff=[a-z0-9_\-]+#i',
            '#/aff/[a-z0-9_\-/]+#i',
        ];
        $cleaned = preg_replace($patterns, '', $text);
        $cleaned = preg_replace("/\n{3,}/", "\n\n", $cleaned);
        return trim($cleaned ?? $text);
    }

    /**
     * Zusatz-Regel fuer KI-System-Prompts wenn kein Sales-Opt-in.
     */
    public static function systemPromptCompliance(int $webappId): string
    {
        if (self::canSendSalesReply($webappId)) {
            return '';
        }
        return "\n\nWICHTIG (Compliance):\n"
            . "Du bist eine KI und wirst als KI-Assistent gekennzeichnet. "
            . "Empfiehl KEINE Produkte, Kurse, Affiliate-Links oder kostenpflichtige Angebote. "
            . "Wenn jemand nach einem Produkt fragt, antworte: \"Schau dir die Empfehlungen "
            . "in der Sidebar an - dort findest du kuratierte Produkte vom Coach.\" "
            . "Konzentriere dich auf hilfreiches Wissen, Coaching, Erklaerungen und Motivation.\n";
    }

    /**
     * Interner Flag-Check mit Request-Cache.
     * Bei DB-Fehler oder fehlender Config: false (deny by default).
     */
    private static function flag(int $webappId, string $column): bool
    {
        if ($webappId <= 0) return false;

        $cacheKey = "{$webappId}:{$column}";
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        try {
            $db = Database::getInstance();
            $allowed = [
                'recommend_products',
                'sales_replies_enabled',
                'compliance_opt_in',
            ];
            if (!in_array($column, $allowed, true)) {
                return self::$cache[$cacheKey] = false;
            }
            $row = $db->queryOne(
                "SELECT `{$column}` AS v FROM community_ai_config WHERE webapp_id = ? LIMIT 1",
                [$webappId]
            );
            $val = $row ? (int)$row->v === 1 : false;
            return self::$cache[$cacheKey] = $val;
        } catch (\Throwable $e) {
            error_log("[AiSellingComplianceGuard] DB error for webapp {$webappId}: " . $e->getMessage());
            return self::$cache[$cacheKey] = false;
        }
    }

    /** Cache invalidieren nach Settings-Aenderung. */
    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
