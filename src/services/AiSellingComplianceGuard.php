<?php
/**
 * glulando.de - AI Selling Compliance Guard v1.0
 *
 * Zentrale Compliance-Stelle fuer EU AI Act Art. 5 (Manipulation) und Art. 50
 * (Transparenz). KI-Personas (KI-Coach, KI-Experten) duerfen NICHT direkt
 * Affiliate-/Verkaufsempfehlungen aussprechen, weil sie als Menschen
 * wahrgenommen werden koennen und damit manipulativ wirken.
 *
 * Architektur:
 *  - Defaults in community_ai_config sind auf 0 (compliant) gesetzt.
 *  - Tenants koennen explizit opt-in - dafuer brauchen sie eigene Rechts-
 *    pruefung (DPA, Risikoanalyse). UI fuer den Toggle: SuperAdmin oder
 *    Tenant-Settings (kommt in spaeterer Iteration).
 *  - Affiliate-Empfehlungen laufen sauber getrennt ueber das
 *    `recommendation`-Widget mit klarem "Werbung"-Label.
 *
 * Nutzung in betroffenen Services:
 *  if (!AiSellingComplianceGuard::canDoProactiveSales($webappId)) return;
 *  if (!AiSellingComplianceGuard::canSendSalesReply($webappId)) return false;
 *  if (!AiSellingComplianceGuard::canEnrichWithAffiliate($webappId)) return $text;
 *
 * Defensive Strategie: Bei DB-Fehler oder fehlender Config -> immer DENY.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AiSellingComplianceGuard
{
    /** Cache pro Request - vermeidet DB-Last bei mehrfachen Checks. */
    private static array $cache = [];

    /**
     * Darf die KI proaktiv Sales-/Verkaufs-Posts im Feed erstellen?
     * Trifft: ProactiveSalesPostService, GcAutonomousSalesService.
     */
    public static function canDoProactiveSales(int $webappId): bool
    {
        return self::flag($webappId, 'recommend_products');
    }

    /**
     * Darf die KI im Chat (KI-Coach, Sales-Chat-Room) Verkaufs-Antworten geben?
     * Trifft: SalesChatResponder, SalesReplyService.
     */
    public static function canSendSalesReply(int $webappId): bool
    {
        return self::flag($webappId, 'sales_replies_enabled');
    }

    /**
     * Darf eine KI-Antwort/Post mit Affiliate-Links angereichert werden?
     * Trifft: AffiliateAiEnricher, AffiliateRecommendationHook,
     * ContextualAffiliateRecommender.
     */
    public static function canEnrichWithAffiliate(int $webappId): bool
    {
        return self::flag($webappId, 'autopost_allow_affiliate');
    }

    /**
     * Darf die KI ueberhaupt eigene Produkte/Kurse in Auto-Posts referenzieren?
     * Eigene Produkte sind weniger heikel als Affiliate, aber wenn die KI als
     * Persona auftritt, gilt: nur mit Opt-in.
     */
    public static function canReferenceOwnProducts(int $webappId): bool
    {
        return self::flag($webappId, 'autopost_use_products');
    }

    /**
     * Strippt Affiliate-/Marketing-Links aus einem KI-Output.
     * Wird als Fallback genutzt, falls die KI trotz System-Prompt-Regeln
     * Links einbaut. Behaelt eigene Domain-Links (glulando.de) unberuehrt.
     */
    public static function stripAffiliateLinks(string $text): string
    {
        // Digistore24, Amazon, klassische Affiliate-Patterns
        $patterns = [
            '#https?://(?:www\.)?digistore24\.com\S*#i',
            '#https?://(?:www\.)?amzn\.(?:to|de)\S*#i',
            '#https?://(?:www\.)?amazon\.\S+/\S*tag=\S+#i',
            '#\?ref=[a-z0-9_\-]+#i',
            '#\?aff=[a-z0-9_\-]+#i',
            '#/aff/[a-z0-9_\-/]+#i',
        ];
        $cleaned = preg_replace($patterns, '', $text);
        // Doppelte Zeilenumbrueche aufraeumen
        $cleaned = preg_replace("/\n{3,}/", "\n\n", $cleaned);
        return trim($cleaned ?? $text);
    }

    /**
     * Liefert Zusatz-Regel fuer KI-System-Prompts. Wenn Compliance-Mode aktiv,
     * wird der KI explizit mitgegeben dass sie KEINE Verkaufsempfehlungen
     * aussprechen darf. Das wird in AgentSystemPromptBuilder eingehaengt.
     */
    public static function systemPromptCompliance(int $webappId): string
    {
        if (self::canSendSalesReply($webappId)) {
            return ''; // Tenant hat opt-in, keine Einschraenkung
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
            $db  = Database::getInstance();
            // Whitelist der zulaessigen Spalten - kein User-Input direkt!
            $allowed = [
                'recommend_products',
                'sales_replies_enabled',
                'autopost_use_products',
                'autopost_allow_affiliate',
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

    /** Test/SuperAdmin-Helper - Cache invalidieren nach Settings-Aenderung. */
    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
