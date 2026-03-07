<?php
/**
 * glulando.de — Credit Calculation Controller
 * Admin-Dashboard API für Credit-Kalkulation mit Marge-Schutz.
 *
 * Endpoints:
 *   GET  /admin/credits/costs          → Alle Feature-Kosten (mit Override-Info)
 *   GET  /admin/credits/costs/:key     → Einzelne Feature-Kalkulation
 *   POST /admin/credits/costs/:key     → Credit-Preis setzen (mit Marge-Schutz)
 *   DELETE /admin/credits/costs/:key   → Override entfernen
 *   GET  /admin/credits/calculator     → Kalkulator für vorgeschlagenen Preis
 *   GET  /admin/credits/overview       → Dashboard-Übersicht Credits
 *   GET  /admin/credits/providers      → API-Provider Kosten
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\CreditService;

class CreditCalcController
{
    private Database $db;
    private CreditService $credits;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->credits = new CreditService();
    }

    /**
     * Alle Feature-Kosten mit Marge-Info.
     * GET /admin/credits/costs?category=webinar
     */
    public function listCosts(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];
        $category = $_GET['category'] ?? null;

        $costs = $this->credits->getAllCosts($webappId, $category);

        $grouped = [];
        foreach ($costs as $cost) {
            $grouped[$cost['category']][] = $cost;
        }

        $totalFeatures = count($costs);
        $overrides = count(array_filter($costs, fn($c) => $c['has_override']));
        $warnings = count(array_filter($costs, fn($c) => $c['margin_pct'] < 15));

        Response::success([
            'costs'    => $category ? $costs : $grouped,
            'summary'  => [
                'total_features'  => $totalFeatures,
                'custom_prices'   => $overrides,
                'margin_warnings' => $warnings,
                'credit_value'    => CreditService::CREDIT_VALUE_EUR,
            ],
            'categories' => array_keys($grouped),
        ]);
    }

    /**
     * Einzelne Feature-Kalkulation.
     * GET /admin/credits/costs/{key}
     */
    public function getCost(array $params = []): void
    {
        $featureKey = $params['key'] ?? '';
        $webappId = $GLOBALS['webapp_id'];
        $proposed = (int)($_GET['proposed'] ?? 0);

        $details = $this->credits->calculatePricing($featureKey, $proposed);
        if (isset($details['error'])) {
            Response::error($details['error'], 404);
            return;
        }

        $override = $this->db->queryOne(
            "SELECT * FROM webapp_credit_costs WHERE webapp_id = ? AND feature_key = ?",
            [$webappId, $featureKey]
        );

        $details['has_override'] = $override !== null;
        $details['override_credits'] = $override ? (int)$override->credits_override : null;

        Response::success($details);
    }

    /**
     * Credit-Preis setzen mit Marge-Schutz.
     * POST /admin/credits/costs/{key} {credits: 40}
     */
    public function setCost(array $params = []): void
    {
        $featureKey = $params['key'] ?? '';
        $webappId = $GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true);
        $credits = (int)($data['credits'] ?? 0);

        if ($credits <= 0) {
            Response::error('Credits müssen > 0 sein.', 422);
            return;
        }

        if (empty($featureKey)) {
            Response::error('Feature-Key erforderlich.', 422);
            return;
        }

        try {
            $result = $this->credits->setWebappCreditCost($webappId, $featureKey, $credits);
            Response::success($result);
        } catch (\RuntimeException $e) {
            Response::error($e->getMessage(), 404);
        }
    }

    /**
     * Override entfernen → zurück zum Plattform-Default.
     * DELETE /admin/credits/costs/{key}
     */
    public function removeCost(array $params = []): void
    {
        $featureKey = $params['key'] ?? '';
        $webappId = $GLOBALS['webapp_id'];
        $this->credits->removeWebappCreditCost($webappId, $featureKey);
        Response::success(['message' => 'Zurückgesetzt auf Plattform-Default.']);
    }

    /**
     * Kalkulator: Was-wäre-wenn für vorgeschlagenen Preis.
     * GET /admin/credits/calculator?feature=webinar_complete_30&credits=40
     */
    public function calculator(array $params = []): void
    {
        $featureKey = $_GET['feature'] ?? '';
        $proposed = (int)($_GET['credits'] ?? 0);

        if (empty($featureKey)) {
            Response::error('Feature-Key erforderlich.', 422);
            return;
        }

        $result = $this->credits->calculatePricing($featureKey, $proposed);
        if (isset($result['error'])) {
            Response::error($result['error'], 404);
            return;
        }

        $scenarios = [];
        $base = $result['min_credits'];
        foreach ([0, 10, 20, 30, 50] as $extraPct) {
            $sc = max($base, (int)ceil($base * (1 + $extraPct / 100)));
            $scenarios[] = [
                'credits'    => $sc,
                'label'      => $extraPct === 0 ? 'Minimum' : "+{$extraPct}%",
                'revenue'    => round($sc * CreditService::CREDIT_VALUE_EUR, 2),
                'margin_eur' => round($sc * CreditService::CREDIT_VALUE_EUR - $result['api_cost_eur'], 2),
                'margin_pct' => $this->credits->calcMarginPct($sc, $result['api_cost_eur']),
            ];
        }

        $result['scenarios'] = $scenarios;
        Response::success($result);
    }

    /**
     * Dashboard-Übersicht: Credits, Verbrauch, Warnungen.
     * GET /admin/credits/overview
     */
    public function overview(array $params = []): void
    {
        $webappId = $GLOBALS['webapp_id'];

        $webappCredits = $this->db->queryOne(
            "SELECT * FROM webapp_credits WHERE webapp_id = ?", [$webappId]
        );

        $usage30d = $this->db->query(
            "SELECT feature_key, description, SUM(ABS(amount)) as total_credits,
                    COUNT(*) as call_count
             FROM credit_transactions
             WHERE webapp_id = ? AND type = 'usage'
             AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY feature_key, description
             ORDER BY total_credits DESC LIMIT 15",
            [$webappId]
        );

        $totalUsed30d = 0;
        $estimatedCost30d = 0;
        foreach ($usage30d as $u) {
            $totalUsed30d += (int)$u->total_credits;
            $cost = $this->db->queryOne(
                "SELECT api_cost_eur FROM credit_costs WHERE feature_key = ?",
                [$u->feature_key]
            );
            $estimatedCost30d += ($cost ? (float)$cost->api_cost_eur : 0) * (int)$u->call_count;
        }

        $allCosts = $this->credits->getAllCosts($webappId);
        $warnings = array_filter($allCosts, fn($c) => $c['margin_pct'] < 15 && $c['api_cost_eur'] > 0);

        $overrides = $this->db->query(
            "SELECT wcc.*, cc.description, cc.credits_required as default_credits
             FROM webapp_credit_costs wcc
             JOIN credit_costs cc ON cc.feature_key = wcc.feature_key
             WHERE wcc.webapp_id = ?",
            [$webappId]
        );

        Response::success([
            'balance' => [
                'current'         => (int)($webappCredits->balance ?? 0),
                'total_purchased' => (int)($webappCredits->total_purchased ?? 0),
                'total_used'      => (int)($webappCredits->total_used ?? 0),
            ],
            'usage_30d' => [
                'total_credits'    => $totalUsed30d,
                'estimated_cost'   => round($estimatedCost30d, 2),
                'estimated_revenue' => round($totalUsed30d * CreditService::CREDIT_VALUE_EUR, 2),
                'estimated_margin'  => round($totalUsed30d * CreditService::CREDIT_VALUE_EUR - $estimatedCost30d, 2),
                'by_feature'       => $usage30d,
            ],
            'margin_warnings' => array_values($warnings),
            'custom_prices'   => $overrides,
            'credit_value'    => CreditService::CREDIT_VALUE_EUR,
        ]);
    }

    /**
     * API-Provider Kosten-Übersicht.
     * GET /admin/credits/providers
     */
    public function providers(array $params = []): void
    {
        $providers = $this->db->query(
            "SELECT * FROM api_provider_costs ORDER BY provider, action_key"
        );

        $grouped = [];
        foreach ($providers as $p) {
            $grouped[$p->provider][] = [
                'action'      => $p->action_key,
                'description' => $p->description,
                'cost_eur'    => (float)$p->cost_eur,
                'cost_unit'   => $p->cost_unit,
                'notes'       => $p->notes,
                'last_verified' => $p->last_verified_at,
            ];
        }

        Response::success([
            'providers' => $grouped,
            'credit_value' => CreditService::CREDIT_VALUE_EUR,
        ]);
    }
}
