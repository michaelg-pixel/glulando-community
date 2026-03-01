<?php
/**
 * glulando.de — Credit Service v2
 * Zentrale Credit-Verwaltung: Prüfen, Abziehen, Aufladen.
 *
 * UPDATE 01.03.2026 #18:
 * - Marge-Schutz: Credits unter Selbstkosten nicht möglich
 * - WebApp-spezifische Credit-Preise (Kunden-Admin Override)
 * - API-Kosten-Tracking pro Feature
 * - Mindest-Credits basierend auf echten API-Kosten
 * - WebApp-Credits (Ebene 1) + User-Credits (Ebene 2)
 *
 * CREDIT-WERT: 1 Credit = €0,09
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class CreditService
{
    private Database $db;

    /** 1 Credit = €0,09 — zentrale Konstante */
    public const CREDIT_VALUE_EUR = 0.09;

    /** Standard-Mindestmarge in Prozent */
    public const DEFAULT_MIN_MARGIN_PCT = 10;

    /** Cache für Feature-Kosten pro WebApp */
    private array $costCache = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    // ═══════════════════════════════════════════════════════════
    // GUTHABEN — User-Credits (Ebene 2)
    // ═══════════════════════════════════════════════════════════

    public function getBalance(int $userId, int $webappId): int
    {
        $row = $this->db->queryOne(
            "SELECT balance FROM user_credits WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return (int) ($row->balance ?? 0);
    }

    public function hasCredits(int $userId, int $webappId, int $required): bool
    {
        return $this->getBalance($userId, $webappId) >= $required;
    }

    // ═══════════════════════════════════════════════════════════
    // GUTHABEN — WebApp-Credits (Ebene 1)
    // ═══════════════════════════════════════════════════════════

    public function getWebappBalance(int $webappId): int
    {
        $row = $this->db->queryOne(
            "SELECT balance FROM webapp_credits WHERE webapp_id = ?",
            [$webappId]
        );
        return (int) ($row->balance ?? 0);
    }

    public function webappHasCredits(int $webappId, int $required): bool
    {
        return $this->getWebappBalance($webappId) >= $required;
    }

    // ═══════════════════════════════════════════════════════════
    // KOSTEN-AUFLÖSUNG MIT MARGE-SCHUTZ
    // ═══════════════════════════════════════════════════════════

    /**
     * Credit-Kosten für ein Feature mit WebApp-Override und Marge-Schutz.
     *
     * Priorität:
     *   1. webapp_credit_costs (Admin hat eigenen Preis gesetzt)
     *   2. credit_costs (Plattform-Default)
     *
     * Marge-Schutz: Gibt niemals weniger als min_credits zurück.
     *
     * @return array{credits: int, api_cost: float, min_credits: int, margin_pct: float, source: string}
     */
    public function getCostDetails(string $featureKey, ?int $webappId = null): array
    {
        $cacheKey = ($webappId ?? 0) . ':' . $featureKey;
        if (isset($this->costCache[$cacheKey])) {
            return $this->costCache[$cacheKey];
        }

        // 1. WebApp-Override prüfen
        if ($webappId) {
            $override = $this->db->queryOne(
                "SELECT credits_override, min_credits, api_cost_eur, margin_pct 
                 FROM webapp_credit_costs WHERE webapp_id = ? AND feature_key = ?",
                [$webappId, $featureKey]
            );
            if ($override) {
                $credits = max((int)$override->credits_override, (int)$override->min_credits);
                $result = [
                    'credits'     => $credits,
                    'api_cost'    => (float)$override->api_cost_eur,
                    'min_credits' => (int)$override->min_credits,
                    'margin_pct'  => $this->calcMarginPct($credits, (float)$override->api_cost_eur),
                    'source'      => 'webapp_override',
                ];
                $this->costCache[$cacheKey] = $result;
                return $result;
            }
        }

        // 2. Plattform-Default
        $default = $this->db->queryOne(
            "SELECT credits_required, api_cost_eur, min_credits FROM credit_costs WHERE feature_key = ?",
            [$featureKey]
        );

        if (!$default) {
            $result = [
                'credits' => 1, 'api_cost' => 0, 'min_credits' => 1,
                'margin_pct' => 100, 'source' => 'fallback',
            ];
            $this->costCache[$cacheKey] = $result;
            return $result;
        }

        $credits = max((int)$default->credits_required, (int)$default->min_credits);
        $result = [
            'credits'     => $credits,
            'api_cost'    => (float)$default->api_cost_eur,
            'min_credits' => (int)$default->min_credits,
            'margin_pct'  => $this->calcMarginPct($credits, (float)$default->api_cost_eur),
            'source'      => 'platform_default',
        ];
        $this->costCache[$cacheKey] = $result;
        return $result;
    }

    /**
     * Einfacher Getter für Abwärtskompatibilität.
     */
    public function getCost(string $featureKey, ?int $webappId = null): int
    {
        return $this->getCostDetails($featureKey, $webappId)['credits'];
    }

    // ═══════════════════════════════════════════════════════════
    // MARGE-KALKULATION
    // ═══════════════════════════════════════════════════════════

    /**
     * Marge in Prozent berechnen.
     */
    public function calcMarginPct(int $credits, float $apiCostEur): float
    {
        $revenue = $credits * self::CREDIT_VALUE_EUR;
        if ($revenue <= 0) return 0;
        return round(($revenue - $apiCostEur) / $revenue * 100, 1);
    }

    /**
     * Mindest-Credits berechnen für gegebene API-Kosten und Mindestmarge.
     */
    public function calcMinCredits(float $apiCostEur, float $minMarginPct = null): int
    {
        $minMarginPct = $minMarginPct ?? self::DEFAULT_MIN_MARGIN_PCT;
        if ($apiCostEur <= 0) return 1;

        // Formel: credits >= api_cost / (credit_value * (1 - margin/100))
        $effectiveValue = self::CREDIT_VALUE_EUR * (1 - $minMarginPct / 100);
        if ($effectiveValue <= 0) return 1;

        return max(1, (int)ceil($apiCostEur / $effectiveValue));
    }

    /**
     * Prüft ob eine Credit-Anzahl die Mindestmarge einhält.
     */
    public function isMarginSafe(int $credits, float $apiCostEur, float $minMarginPct = null): bool
    {
        $minMarginPct = $minMarginPct ?? self::DEFAULT_MIN_MARGIN_PCT;
        return $this->calcMarginPct($credits, $apiCostEur) >= $minMarginPct;
    }

    /**
     * Vollständige Kalkulation für Admin-Dashboard.
     */
    public function calculatePricing(string $featureKey, int $proposedCredits = 0): array
    {
        $default = $this->db->queryOne(
            "SELECT * FROM credit_costs WHERE feature_key = ?",
            [$featureKey]
        );

        if (!$default) {
            return ['error' => 'Feature nicht gefunden'];
        }

        $apiCost = (float)$default->api_cost_eur;
        $minCredits = max(1, (int)$default->min_credits);
        $currentCredits = (int)$default->credits_required;
        $proposed = $proposedCredits > 0 ? $proposedCredits : $currentCredits;

        // Marge-Schutz: Nie unter min_credits
        $safeCredits = max($proposed, $minCredits);

        return [
            'feature_key'     => $featureKey,
            'description'     => $default->description,
            'category'        => $default->category,
            'api_cost_eur'    => $apiCost,
            'credit_value'    => self::CREDIT_VALUE_EUR,
            'min_credits'     => $minCredits,
            'default_credits' => $currentCredits,
            'proposed_credits' => $safeCredits,
            'revenue_eur'     => round($safeCredits * self::CREDIT_VALUE_EUR, 2),
            'margin_eur'      => round($safeCredits * self::CREDIT_VALUE_EUR - $apiCost, 2),
            'margin_pct'      => $this->calcMarginPct($safeCredits, $apiCost),
            'is_safe'         => $safeCredits >= $minCredits,
            'warning'         => $this->calcMarginPct($safeCredits, $apiCost) < 15
                ? 'Marge unter 15% — Preiserhöhung empfohlen'
                : null,
        ];
    }

    // ═══════════════════════════════════════════════════════════
    // CREDITS ABZIEHEN — User-Ebene (Ebene 2)
    // ═══════════════════════════════════════════════════════════

    /**
     * Credits abziehen + Transaction loggen.
     * Mit WebApp-Override-Support und Marge-Schutz.
     */
    public function deduct(int $userId, int $webappId, string $featureKey, string $description = ''): int
    {
        $costDetails = $this->getCostDetails($featureKey, $webappId);
        $cost = $costDetails['credits'];
        $balance = $this->getBalance($userId, $webappId);

        if ($balance < $cost) {
            throw new \RuntimeException(
                "Nicht genug Credits. Benötigt: {$cost}, Vorhanden: {$balance}"
            );
        }

        $newBalance = $balance - $cost;

        $this->db->execute(
            "UPDATE user_credits SET balance = balance - ?, total_used = total_used + ? 
             WHERE user_id = ? AND webapp_id = ? AND balance >= ?",
            [$cost, $cost, $userId, $webappId, $cost]
        );

        $this->db->insert(
            "INSERT INTO credit_transactions 
             (user_id, webapp_id, amount, type, feature_key, description, balance_after, created_at)
             VALUES (?, ?, ?, 'usage', ?, ?, ?, NOW())",
            [$userId, $webappId, -$cost, $featureKey, 
             $description ?: "Nutzung: {$featureKey}", $newBalance]
        );

        return $newBalance;
    }

    // ═══════════════════════════════════════════════════════════
    // CREDITS ABZIEHEN — WebApp-Ebene (Ebene 1)
    // ═══════════════════════════════════════════════════════════

    /**
     * WebApp-Credits abziehen (wenn Admin generiert).
     */
    public function deductWebapp(int $webappId, string $featureKey, string $description = ''): int
    {
        $costDetails = $this->getCostDetails($featureKey, $webappId);
        $cost = $costDetails['credits'];
        $balance = $this->getWebappBalance($webappId);

        if ($balance < $cost) {
            throw new \RuntimeException(
                "Nicht genug WebApp-Credits. Benötigt: {$cost}, Vorhanden: {$balance}"
            );
        }

        $newBalance = $balance - $cost;

        $this->db->execute(
            "UPDATE webapp_credits SET balance = balance - ?, total_used = total_used + ?
             WHERE webapp_id = ? AND balance >= ?",
            [$cost, $cost, $webappId, $cost]
        );

        $this->db->insert(
            "INSERT INTO credit_transactions 
             (webapp_id, user_id, amount, type, feature_key, description, balance_after, created_at)
             VALUES (?, NULL, ?, 'usage', ?, ?, ?, NOW())",
            [$webappId, -$cost, $featureKey, $description ?: "WebApp: {$featureKey}", $newBalance]
        );

        return $newBalance;
    }

    // ═══════════════════════════════════════════════════════════
    // CREDITS GUTSCHREIBEN
    // ═══════════════════════════════════════════════════════════

    /**
     * User-Credits gutschreiben (Kauf, Bonus, Admin).
     */
    public function add(int $userId, int $webappId, int $amount, string $type, string $description = ''): int
    {
        $this->db->execute(
            "INSERT INTO user_credits (user_id, webapp_id, balance, total_purchased, total_used)
             VALUES (?, ?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE balance = balance + ?, total_purchased = total_purchased + ?",
            [$userId, $webappId, $amount, $amount, $amount, $amount]
        );

        $newBalance = $this->getBalance($userId, $webappId);

        $this->db->insert(
            "INSERT INTO credit_transactions (user_id, webapp_id, amount, type, description, balance_after, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$userId, $webappId, $amount, $type, $description, $newBalance]
        );

        return $newBalance;
    }

    /**
     * WebApp-Credits gutschreiben.
     */
    public function addWebapp(int $webappId, int $amount, string $type, string $description = ''): int
    {
        $this->db->execute(
            "INSERT INTO webapp_credits (webapp_id, balance, total_purchased, total_used)
             VALUES (?, ?, ?, 0)
             ON DUPLICATE KEY UPDATE balance = balance + ?, total_purchased = total_purchased + ?",
            [$webappId, $amount, $amount, $amount, $amount]
        );

        $newBalance = $this->getWebappBalance($webappId);

        $this->db->insert(
            "INSERT INTO credit_transactions (webapp_id, user_id, amount, type, description, balance_after, created_at)
             VALUES (?, NULL, ?, ?, ?, ?, NOW())",
            [$webappId, $amount, $type, $description, $newBalance]
        );

        return $newBalance;
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN-OVERRIDE VERWALTUNG
    // ═══════════════════════════════════════════════════════════

    /**
     * Admin setzt eigenen Credit-Preis für ein Feature.
     * Marge-Schutz: Unter min_credits wird automatisch korrigiert.
     */
    public function setWebappCreditCost(int $webappId, string $featureKey, int $credits): array
    {
        $default = $this->db->queryOne(
            "SELECT api_cost_eur, min_credits FROM credit_costs WHERE feature_key = ?",
            [$featureKey]
        );

        if (!$default) {
            throw new \RuntimeException("Feature '{$featureKey}' nicht gefunden.");
        }

        $apiCost = (float)$default->api_cost_eur;
        $minCredits = max(1, (int)$default->min_credits);

        // Marge-Schutz: Nicht unter Minimum
        $safeCredits = max($credits, $minCredits);
        $marginPct = $this->calcMarginPct($safeCredits, $apiCost);
        $corrected = $safeCredits !== $credits;

        $this->db->execute(
            "INSERT INTO webapp_credit_costs (webapp_id, feature_key, credits_override, min_credits, api_cost_eur, margin_pct)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE credits_override = ?, margin_pct = ?",
            [$webappId, $featureKey, $safeCredits, $minCredits, $apiCost, $marginPct, $safeCredits, $marginPct]
        );

        return [
            'feature_key' => $featureKey,
            'credits'     => $safeCredits,
            'min_credits' => $minCredits,
            'margin_pct'  => $marginPct,
            'corrected'   => $corrected,
            'warning'     => $corrected 
                ? "Credits wurden von {$credits} auf {$safeCredits} angehoben (Marge-Schutz)" 
                : ($marginPct < 15 ? 'Marge unter 15%' : null),
        ];
    }

    /**
     * Admin-Override entfernen → zurück zum Plattform-Default.
     */
    public function removeWebappCreditCost(int $webappId, string $featureKey): void
    {
        $this->db->execute(
            "DELETE FROM webapp_credit_costs WHERE webapp_id = ? AND feature_key = ?",
            [$webappId, $featureKey]
        );
    }

    /**
     * Alle Feature-Kosten für eine WebApp abrufen (mit Override-Info).
     */
    public function getAllCosts(int $webappId, ?string $category = null): array
    {
        $where = $category ? "AND cc.category = ?" : "";
        $params = $category ? [$webappId, $category] : [$webappId];

        $rows = $this->db->query(
            "SELECT cc.feature_key, cc.category, cc.description, cc.credits_required, 
                    cc.api_cost_eur, cc.min_credits, cc.api_providers,
                    wcc.credits_override, wcc.margin_pct as override_margin
             FROM credit_costs cc
             LEFT JOIN webapp_credit_costs wcc 
                ON wcc.webapp_id = ? AND wcc.feature_key = cc.feature_key
             WHERE cc.active = 1 {$where}
             ORDER BY cc.category, cc.feature_key",
            $params
        );

        return array_map(function($row) {
            $credits = $row->credits_override ?? $row->credits_required;
            $apiCost = (float)$row->api_cost_eur;

            return [
                'feature_key'     => $row->feature_key,
                'category'        => $row->category,
                'description'     => $row->description,
                'credits'         => (int)$credits,
                'default_credits' => (int)$row->credits_required,
                'min_credits'     => (int)$row->min_credits,
                'api_cost_eur'    => $apiCost,
                'revenue_eur'     => round($credits * self::CREDIT_VALUE_EUR, 2),
                'margin_eur'      => round($credits * self::CREDIT_VALUE_EUR - $apiCost, 2),
                'margin_pct'      => $this->calcMarginPct((int)$credits, $apiCost),
                'has_override'    => $row->credits_override !== null,
                'api_providers'   => $row->api_providers,
                'is_safe'         => (int)$credits >= (int)$row->min_credits,
            ];
        }, $rows);
    }
}
