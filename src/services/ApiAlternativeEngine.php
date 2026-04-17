<?php
/**
 * glulando.de — ApiAlternativeEngine v1.0
 * Analysiert pro Tenant die API-Nutzung (via credit_transactions + webapp_api_integrations)
 * und sucht guenstigere Alternativen in provider_routing. Schreibt Vorschlaege in api_suggestions.
 *
 * Aufruf: $engine->runForAll(); (via Cron daily)
 *         $engine->runForWebapp($wid);
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class ApiAlternativeEngine
{
    private Database $db;
    private const MIN_SAVINGS_EUR = 2.00;       // unter 2€/Monat Ersparnis = nicht erwaehnen
    private const DEDUP_DAYS = 14;              // gleicher Vorschlag erst nach 14 Tagen wieder
    private const USAGE_WINDOW_DAYS = 30;       // Nutzung der letzten 30 Tage analysieren

    // Feature-Key -> function_key mapping (in credit_transactions vs provider_routing)
    private const FEATURE_FN_MAP = [
        'community_ai_comment'    => 'content',
        'bubble_chat_message'     => 'chat',
        'chat_message'            => 'chat',
        'fake_member_generate'    => 'content',
        'micro_content'           => 'content',
        'community_post_improve'  => 'content',
        'lp_ki_improve'           => 'content',
        'lp_ki_generate'          => 'content',
        'funnel_analysis'         => 'analysis',
        'onboarding_sequence'     => 'content',
        'course_mass_production'  => 'content',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

    /** Entry point for cron — iterate all active webapps */
    public function runForAll(int $maxWebapps = 200): array
    {
        $wids = $this->db->query(
            "SELECT id FROM webapps WHERE status='active' ORDER BY id ASC LIMIT ?",
            [$maxWebapps]
        );
        $total = 0; $errors = 0;
        foreach ($wids as $w) {
            try { $total += $this->runForWebapp((int)$w->id); }
            catch (\Throwable $e) { $errors++; error_log("[ApiAlt] wid={$w->id}: " . $e->getMessage()); }
        }
        return ['webapps_scanned' => count($wids), 'suggestions_created' => $total, 'errors' => $errors];
    }

    /** Analyze a single webapp, return count of suggestions created */
    public function runForWebapp(int $wid): int
    {
        $created = 0;
        $usage = $this->collectUsage($wid);
        if (empty($usage)) return 0;

        foreach ($usage as $row) {
            $alt = $this->findCheaperAlternative($wid, $row);
            if (!$alt) continue;
            if ($this->isDuplicate($wid, $alt)) continue;
            if ((float)$alt['estimated_savings_eur'] < self::MIN_SAVINGS_EUR) continue;
            $this->insertSuggestion($wid, $alt);
            $created++;
        }
        return $created;
    }

    /** Aggregate credit_transactions by feature_key -> function_key for webapp */
    private function collectUsage(int $wid): array
    {
        $rows = $this->db->query(
            "SELECT feature_key, COUNT(*) as call_count, SUM(ABS(amount)) as total_credits
             FROM credit_transactions
             WHERE webapp_id = ? AND type IN ('usage','debit')
               AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY feature_key HAVING call_count >= 20",
            [$wid, self::USAGE_WINDOW_DAYS]
        );

        $byFunction = [];
        foreach ($rows as $r) {
            $fn = self::FEATURE_FN_MAP[$r->feature_key] ?? null;
            if (!$fn) continue;
            if (!isset($byFunction[$fn])) $byFunction[$fn] = ['function_key' => $fn, 'calls' => 0, 'credits' => 0];
            $byFunction[$fn]['calls'] += (int)$r->call_count;
            $byFunction[$fn]['credits'] += (int)$r->total_credits;
        }
        return array_values($byFunction);
    }

    /** Find cheaper provider in provider_routing for this function_key */
    private function findCheaperAlternative(int $wid, array $usage): ?array
    {
        $fn = $usage['function_key'];
        $current = $this->db->queryOne(
            "SELECT provider_slug, model, cost_per_1k_input, cost_per_1k_output
             FROM provider_routing
             WHERE function_key = ? AND active = 1
             ORDER BY priority ASC LIMIT 1",
            [$fn]
        );
        if (!$current) return null;

        // Only suggest alternative if the current provider is actually configured in this tenant
        $hasCurrent = $this->db->queryOne(
            "SELECT wi.id FROM webapp_api_integrations wi
             JOIN api_providers p ON p.id = wi.provider_id
             WHERE wi.webapp_id = ? AND wi.active = 1 AND p.slug = ? LIMIT 1",
            [$wid, $current->provider_slug]
        );
        if (!$hasCurrent) return null;

        // Find cheaper alternatives for same function_key
        $alts = $this->db->query(
            "SELECT provider_slug, model, cost_per_1k_input, cost_per_1k_output
             FROM provider_routing
             WHERE function_key = ? AND active = 1 AND provider_slug != ?
               AND (cost_per_1k_input + cost_per_1k_output) < (? + ?)
             ORDER BY (cost_per_1k_input + cost_per_1k_output) ASC LIMIT 1",
            [$fn, $current->provider_slug, (float)$current->cost_per_1k_input, (float)$current->cost_per_1k_output]
        );
        if (empty($alts)) return null;
        $best = $alts[0];

        // Estimate savings: extrapolate 30-day usage to monthly, assume avg 1k tokens in+out per call
        $monthlyCalls = $usage['calls'];
        $currentMonthly = $monthlyCalls * ((float)$current->cost_per_1k_input + (float)$current->cost_per_1k_output);
        $altMonthly = $monthlyCalls * ((float)$best->cost_per_1k_input + (float)$best->cost_per_1k_output);
        $savings = max(0, $currentMonthly - $altMonthly);
        if ($savings <= 0) return null;

        $savingsPct = $currentMonthly > 0 ? round(($savings / $currentMonthly) * 100) : 0;
        return [
            'suggestion_type' => 'provider_swap',
            'category' => $this->categoryFor($current->provider_slug),
            'current_provider' => $current->provider_slug,
            'suggested_provider' => $best->provider_slug,
            'function_key' => $fn,
            'title' => '💡 Spare ~' . number_format($savings, 2, ',', '.') . ' EUR/Monat mit ' . $this->providerName($best->provider_slug),
            'reason' => "Du nutzt {$this->providerName($current->provider_slug)} ({$current->model}) fuer {$monthlyCalls} Calls/Monat (~" . number_format($currentMonthly, 2, ',', '.') . "€). {$this->providerName($best->provider_slug)} ({$best->model}) waere {$savingsPct}% guenstiger bei vergleichbarer Qualitaet.",
            'estimated_savings_eur' => $savings,
            'confidence' => 75,
            'payload' => [
                'current_model' => $current->model,
                'suggested_model' => $best->model,
                'monthly_calls' => $monthlyCalls,
                'current_cost_eur' => round($currentMonthly, 2),
                'suggested_cost_eur' => round($altMonthly, 2),
                'savings_pct' => $savingsPct,
            ],
        ];
    }

    private function isDuplicate(int $wid, array $s): bool
    {
        $row = $this->db->queryOne(
            "SELECT id, status FROM api_suggestions
             WHERE webapp_id = ? AND suggestion_type = ?
               AND current_provider = ? AND suggested_provider = ?
               AND (status = 'dismissed' OR created_at >= DATE_SUB(NOW(), INTERVAL ? DAY))
             ORDER BY id DESC LIMIT 1",
            [$wid, $s['suggestion_type'], $s['current_provider'], $s['suggested_provider'], self::DEDUP_DAYS]
        );
        return $row !== null;
    }

    private function insertSuggestion(int $wid, array $s): void
    {
        $this->db->execute(
            "INSERT INTO api_suggestions
             (webapp_id, suggestion_type, category, current_provider, suggested_provider,
              function_key, title, reason, estimated_savings_eur, confidence, payload_json, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
            [
                $wid, $s['suggestion_type'], $s['category'] ?? null,
                $s['current_provider'], $s['suggested_provider'], $s['function_key'] ?? null,
                $s['title'], $s['reason'] ?? null, $s['estimated_savings_eur'],
                $s['confidence'] ?? 70, json_encode($s['payload'] ?? [], JSON_UNESCAPED_UNICODE),
            ]
        );
    }

    private function providerName(string $slug): string
    {
        static $cache = [];
        if (isset($cache[$slug])) return $cache[$slug];
        $r = $this->db->queryOne("SELECT name FROM api_providers WHERE slug = ?", [$slug]);
        return $cache[$slug] = ($r->name ?? ucfirst($slug));
    }

    private function categoryFor(string $slug): string
    {
        $r = $this->db->queryOne("SELECT category FROM api_providers WHERE slug = ?", [$slug]);
        return $r->category ?? 'text';
    }
}
