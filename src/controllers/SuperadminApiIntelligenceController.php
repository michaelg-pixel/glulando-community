<?php
/**
 * glulando.de — SuperadminApiIntelligenceController v1.0
 * Cross-tenant API-usage statistics, quality signals, cost aggregation.
 * Read-only, superadmin-only.
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class SuperadminApiIntelligenceController
{
    private Database $db;
    private const CREDIT_TO_EUR = 0.008;

    public function __construct() { $this->db = Database::getInstance(); }

    /** GET /superadmin/api-intelligence/overview */
    public function overview(): void
    {
        $this->requireSuperadmin();

        $totals = $this->db->queryOne(
            "SELECT
               COUNT(DISTINCT webapp_id) as active_tenants,
               SUM(ABS(amount)) as credits_30d,
               COUNT(*) as calls_30d
             FROM credit_transactions
             WHERE type IN ('usage','debit')
               AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );
        $credits = (int)($totals->credits_30d ?? 0);
        $eur30 = round($credits * self::CREDIT_TO_EUR, 2);

        $suggestions = $this->db->queryOne(
            "SELECT
               SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) as pending,
               SUM(CASE WHEN status='applied' AND acted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as applied_30d,
               SUM(CASE WHEN status='dismissed' AND acted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as dismissed_30d,
               SUM(CASE WHEN status='applied' AND acted_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN estimated_savings_eur ELSE 0 END) as savings_30d
             FROM api_suggestions"
        );

        $feedback = $this->db->queryOne(
            "SELECT COUNT(*) as total, AVG(rating) as avg_rating
             FROM ai_quality_feedback
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );
        $avgRating = $feedback && $feedback->avg_rating !== null ? round(((float)$feedback->avg_rating / 2 + 0.5), 2) : null;

        Response::success([
            'active_tenants' => (int)($totals->active_tenants ?? 0),
            'calls_30d' => (int)($totals->calls_30d ?? 0),
            'credits_30d' => $credits,
            'cost_30d_eur' => $eur30,
            'suggestions_pending' => (int)($suggestions->pending ?? 0),
            'suggestions_applied_30d' => (int)($suggestions->applied_30d ?? 0),
            'suggestions_dismissed_30d' => (int)($suggestions->dismissed_30d ?? 0),
            'savings_realized_30d_eur' => round((float)($suggestions->savings_30d ?? 0), 2),
            'feedback_samples_30d' => (int)($feedback->total ?? 0),
            'platform_quality_score' => $avgRating,
        ]);
    }

    /** GET /superadmin/api-intelligence/providers */
    public function providers(): void
    {
        $this->requireSuperadmin();

        $rows = $this->db->query(
            "SELECT
               provider_slug,
               function_key,
               COUNT(*) as samples,
               AVG(rating) as avg_rating,
               SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as positive,
               SUM(CASE WHEN rating = -1 THEN 1 ELSE 0 END) as negative
             FROM ai_quality_feedback
             WHERE created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
             GROUP BY provider_slug, function_key
             HAVING samples >= 5
             ORDER BY avg_rating DESC, samples DESC"
        );

        $usage = $this->db->query(
            "SELECT provider_slug, COUNT(DISTINCT webapp_id) as tenants
             FROM (
               SELECT DISTINCT ct.webapp_id, pr.provider_slug
               FROM credit_transactions ct
               JOIN provider_routing pr ON pr.active = 1
               WHERE ct.type IN ('usage','debit')
                 AND ct.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             ) x
             GROUP BY provider_slug"
        );
        $usageMap = [];
        foreach ($usage as $u) $usageMap[$u->provider_slug] = (int)$u->tenants;

        $providers = $this->db->query("SELECT slug, name, category FROM api_providers ORDER BY slug");
        $nameMap = [];
        foreach ($providers as $p) $nameMap[$p->slug] = ['name' => $p->name, 'category' => $p->category];

        $result = [];
        foreach ($rows as $r) {
            $score = round(((float)$r->avg_rating / 2 + 0.5), 2);
            $verdict = 'neutral';
            if ($r->samples >= 10) {
                if ($score >= 0.75) $verdict = 'excellent';
                elseif ($score >= 0.6) $verdict = 'good';
                elseif ($score <= 0.4) $verdict = 'poor';
            }
            $result[] = [
                'provider_slug' => $r->provider_slug,
                'provider_name' => $nameMap[$r->provider_slug]['name'] ?? ucfirst($r->provider_slug),
                'category' => $nameMap[$r->provider_slug]['category'] ?? null,
                'function_key' => $r->function_key,
                'samples' => (int)$r->samples,
                'positive' => (int)$r->positive,
                'negative' => (int)$r->negative,
                'score' => $score,
                'verdict' => $verdict,
                'active_tenants' => $usageMap[$r->provider_slug] ?? 0,
            ];
        }

        Response::success(['providers' => $result]);
    }

    /** GET /superadmin/api-intelligence/tenants — top spenders last 30d */
    public function tenants(): void
    {
        $this->requireSuperadmin();

        $rows = $this->db->query(
            "SELECT
               ct.webapp_id,
               w.name as webapp_name,
               t.name as tenant_name,
               SUM(ABS(ct.amount)) as credits_30d,
               COUNT(*) as calls_30d,
               abt.projection_eur as projection_month
             FROM credit_transactions ct
             JOIN webapps w ON w.id = ct.webapp_id
             LEFT JOIN tenants t ON t.id = w.tenant_id
             LEFT JOIN api_budget_tracking abt
               ON abt.webapp_id = ct.webapp_id
               AND abt.provider_slug = '_all_'
               AND abt.period_month = DATE_FORMAT(NOW(), '%Y-%m')
             WHERE ct.type IN ('usage','debit')
               AND ct.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY ct.webapp_id, w.name, t.name, abt.projection_eur
             ORDER BY credits_30d DESC
             LIMIT 20"
        );

        $result = [];
        foreach ($rows as $r) {
            $credits = (int)$r->credits_30d;
            $result[] = [
                'webapp_id' => (int)$r->webapp_id,
                'webapp_name' => $r->webapp_name,
                'tenant_name' => $r->tenant_name,
                'credits_30d' => $credits,
                'cost_30d_eur' => round($credits * self::CREDIT_TO_EUR, 2),
                'calls_30d' => (int)$r->calls_30d,
                'projection_month_eur' => $r->projection_month !== null ? round((float)$r->projection_month, 2) : null,
            ];
        }

        Response::success(['tenants' => $result]);
    }

    /** GET /superadmin/api-intelligence/trends — 90d daily series */
    public function trends(): void
    {
        $this->requireSuperadmin();

        $rows = $this->db->query(
            "SELECT
               DATE(created_at) as day,
               SUM(ABS(amount)) as credits,
               COUNT(DISTINCT webapp_id) as active_tenants,
               COUNT(*) as calls
             FROM credit_transactions
             WHERE type IN ('usage','debit')
               AND created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
             GROUP BY DATE(created_at)
             ORDER BY day ASC"
        );
        $series = [];
        foreach ($rows as $r) {
            $credits = (int)$r->credits;
            $series[] = [
                'day' => $r->day,
                'credits' => $credits,
                'cost_eur' => round($credits * self::CREDIT_TO_EUR, 2),
                'calls' => (int)$r->calls,
                'active_tenants' => (int)$r->active_tenants,
            ];
        }
        Response::success(['series' => $series]);
    }

    private function requireSuperadmin(): void
    {
        $u = $GLOBALS['auth_user'] ?? null;
        if (!$u || ($u->role ?? '') !== 'superadmin') {
            Response::error('Superadmin erforderlich.', 403);
            exit;
        }
    }
}
