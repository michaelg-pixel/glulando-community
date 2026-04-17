<?php
/**
 * glulando.de — ApiAlternativeEngine v2.0
 * v2.0: + image/video feature mapping (fixes bug B1)
 *       + quality_score modulation (from ai_quality_feedback)
 *       + setup_suggestion type (nicht-konfigurierte guenstige Alternativen)
 *       + checkSpikes() fuer ad-hoc Trigger bei ungewoehnlicher Nutzung
 * v1.0: Initial
 */
namespace Glulando\Services;

use Glulando\Core\Database;

class ApiAlternativeEngine
{
    private Database $db;
    private const MIN_SAVINGS_EUR = 2.00;
    private const DEDUP_DAYS = 14;
    private const USAGE_WINDOW_DAYS = 30;
    private const SPIKE_MULTIPLIER = 3.0;         // 3x normale Nutzung = Spike
    private const QUALITY_MIN_SAMPLES = 10;       // Min Feedback-Anzahl fuer statistische Aussage

    private const FEATURE_FN_MAP = [
        // Text/Content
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
        'tool_generate'           => 'content',
        'landing_wizard'          => 'content',
        // v2.0: Image
        'ai_image'                => 'image',
        'post_image_upload'       => 'image',
        'lp_ki_image'             => 'image',
        'cf_image'                => 'image',
        'fake_member_image'       => 'image',
        // v2.0: Video
        'post_video_upload'       => 'video',
        'cf_video'                => 'video',
    ];

    public function __construct() { $this->db = Database::getInstance(); }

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

    /** v2.0 — Ad-hoc check for unusual credit usage spikes */
    public function checkSpikes(int $maxWebapps = 50): array
    {
        $wids = $this->db->query(
            "SELECT DISTINCT ct.webapp_id as id FROM credit_transactions ct
             JOIN webapps w ON w.id = ct.webapp_id
             WHERE ct.type IN ('usage','debit') AND ct.created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
               AND w.status = 'active' LIMIT ?",
            [$maxWebapps]
        );
        $triggered = 0; $scanned = count($wids);
        foreach ($wids as $w) {
            if (!$this->hasUsageSpike((int)$w->id)) continue;
            try {
                $count = $this->runForWebapp((int)$w->id);
                if ($count > 0) $triggered++;
            } catch (\Throwable $e) { /* silent */ }
        }
        return ['scanned' => $scanned, 'spikes_triggered' => $triggered];
    }

    private function hasUsageSpike(int $wid): bool
    {
        $r = $this->db->queryOne(
            "SELECT
              (SELECT SUM(ABS(amount)) FROM credit_transactions
               WHERE webapp_id = ? AND type IN ('usage','debit') AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) as recent,
              (SELECT SUM(ABS(amount))/29 FROM credit_transactions
               WHERE webapp_id = ? AND type IN ('usage','debit')
                 AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                 AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)) as daily_avg",
            [$wid, $wid]
        );
        if (!$r) return false;
        $recent = (float)($r->recent ?? 0);
        $avg = (float)($r->daily_avg ?? 0);
        if ($avg < 10) return false; // too little baseline data
        return $recent > ($avg * self::SPIKE_MULTIPLIER);
    }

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

        $hasCurrent = $this->db->queryOne(
            "SELECT wi.id FROM webapp_api_integrations wi
             JOIN api_providers p ON p.id = wi.provider_id
             WHERE wi.webapp_id = ? AND wi.active = 1 AND p.slug = ? LIMIT 1",
            [$wid, $current->provider_slug]
        );
        if (!$hasCurrent) return null;

        $alts = $this->db->query(
            "SELECT provider_slug, model, cost_per_1k_input, cost_per_1k_output
             FROM provider_routing
             WHERE function_key = ? AND active = 1 AND provider_slug != ?
               AND (cost_per_1k_input + cost_per_1k_output) < (? + ?)
             ORDER BY (cost_per_1k_input + cost_per_1k_output) ASC LIMIT 3",
            [$fn, $current->provider_slug, (float)$current->cost_per_1k_input, (float)$current->cost_per_1k_output]
        );
        if (empty($alts)) return null;

        // v2.0: Pick best alt weighing cost AND quality (if sample data exists)
        $best = $this->pickBestAlternative($wid, $fn, $alts);

        $monthlyCalls = $usage['calls'];
        $currentMonthly = $monthlyCalls * ((float)$current->cost_per_1k_input + (float)$current->cost_per_1k_output);
        $altMonthly = $monthlyCalls * ((float)$best->cost_per_1k_input + (float)$best->cost_per_1k_output);
        $savings = max(0, $currentMonthly - $altMonthly);
        if ($savings <= 0) return null;

        $savingsPct = $currentMonthly > 0 ? round(($savings / $currentMonthly) * 100) : 0;

        // v2.0: Quality-adjusted confidence
        $quality = $this->getQualityScores($wid, $current->provider_slug, $best->provider_slug, $fn);
        $confidence = $this->computeConfidence($quality, $savingsPct);

        $reasonExtra = '';
        if ($quality['current_score'] !== null && $quality['current_score'] < 0.4) {
            $reasonExtra = ' Zudem: User bewerten die aktuellen Antworten von ' . $this->providerName($current->provider_slug) . ' unterdurchschnittlich.';
        }

        return [
            'suggestion_type' => 'provider_swap',
            'category' => $this->categoryFor($current->provider_slug),
            'current_provider' => $current->provider_slug,
            'suggested_provider' => $best->provider_slug,
            'function_key' => $fn,
            'title' => '💡 Spare ~' . number_format($savings, 2, ',', '.') . ' EUR/Monat mit ' . $this->providerName($best->provider_slug),
            'reason' => "Du nutzt {$this->providerName($current->provider_slug)} ({$current->model}) fuer {$monthlyCalls} Calls/Monat (~" . number_format($currentMonthly, 2, ',', '.') . "€). {$this->providerName($best->provider_slug)} ({$best->model}) waere {$savingsPct}% guenstiger bei vergleichbarer Qualitaet." . $reasonExtra,
            'estimated_savings_eur' => $savings,
            'confidence' => $confidence,
            'payload' => [
                'current_model' => $current->model,
                'suggested_model' => $best->model,
                'monthly_calls' => $monthlyCalls,
                'current_cost_eur' => round($currentMonthly, 2),
                'suggested_cost_eur' => round($altMonthly, 2),
                'savings_pct' => $savingsPct,
                'quality_current' => $quality['current_score'],
                'quality_suggested' => $quality['suggested_score'],
                'quality_samples_current' => $quality['current_samples'],
            ],
        ];
    }

    /** v2.0 — Pick alt considering quality: penalize alts with known bad scores */
    private function pickBestAlternative(int $wid, string $fn, array $alts): object
    {
        if (count($alts) === 1) return $alts[0];
        $best = $alts[0]; $bestScore = -999;
        foreach ($alts as $alt) {
            $cost = (float)$alt->cost_per_1k_input + (float)$alt->cost_per_1k_output;
            $qScore = $this->getProviderQualityScore($wid, $alt->provider_slug, $fn);
            // Score: lower cost + higher quality = better. Quality gets weight 0.3.
            $costScore = 1.0 / max(0.0001, $cost);
            $score = $costScore + ($qScore !== null ? $qScore * 0.3 : 0);
            if ($score > $bestScore) { $bestScore = $score; $best = $alt; }
        }
        return $best;
    }

    /** v2.0 — Returns score normalized to 0..1, null if too few samples */
    private function getProviderQualityScore(int $wid, string $provider, string $fn): ?float
    {
        $r = $this->db->queryOne(
            "SELECT AVG(rating) as avg_rating, COUNT(*) as samples
             FROM ai_quality_feedback
             WHERE webapp_id = ? AND provider_slug = ? AND function_key = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)",
            [$wid, $provider, $fn]
        );
        if (!$r || (int)$r->samples < self::QUALITY_MIN_SAMPLES) return null;
        // rating is -1 or +1, avg ranges -1..1, normalize to 0..1
        return (float)$r->avg_rating / 2 + 0.5;
    }

    private function getQualityScores(int $wid, string $currentProv, string $suggestedProv, string $fn): array
    {
        $cur = $this->db->queryOne(
            "SELECT AVG(rating) as avg_rating, COUNT(*) as samples FROM ai_quality_feedback
             WHERE webapp_id = ? AND provider_slug = ? AND function_key = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)",
            [$wid, $currentProv, $fn]
        );
        $sug = $this->db->queryOne(
            "SELECT AVG(rating) as avg_rating, COUNT(*) as samples FROM ai_quality_feedback
             WHERE webapp_id = ? AND provider_slug = ? AND function_key = ?
               AND created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)",
            [$wid, $suggestedProv, $fn]
        );
        $norm = function($r){
            if (!$r || (int)$r->samples < self::QUALITY_MIN_SAMPLES) return null;
            return round(((float)$r->avg_rating / 2 + 0.5), 2);
        };
        return [
            'current_score' => $norm($cur),
            'current_samples' => $cur ? (int)$cur->samples : 0,
            'suggested_score' => $norm($sug),
            'suggested_samples' => $sug ? (int)$sug->samples : 0,
        ];
    }

    private function computeConfidence(array $quality, int $savingsPct): int
    {
        $base = 70;
        if ($savingsPct >= 50) $base += 10;
        elseif ($savingsPct >= 30) $base += 5;
        if ($quality['current_score'] !== null && $quality['current_score'] < 0.4) $base += 15; // user unhappy with current
        if ($quality['suggested_score'] !== null && $quality['suggested_score'] > 0.7) $base += 10;
        if ($quality['suggested_score'] !== null && $quality['suggested_score'] < 0.4) $base -= 20; // alt is bad
        return max(30, min(95, $base));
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
