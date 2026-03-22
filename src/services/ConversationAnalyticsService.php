<?php
/**
 * glulando.de — Conversation Analytics Service v1.0
 * Loggt jede Bubble-Interaktion: Topic, Modell, Kosten, Qualitaet, Cache-Hits.
 * Admin-Dashboard: Topic-Heatmap, Tageszeit-Peaks, Kosten-Analyse.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ConversationAnalyticsService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Interaktion loggen. Wird nach jeder Bubble-Antwort aufgerufen.
     */
    public function log(int $webappId, int $userId, array $data): int
    {
        $now = new \DateTime('now', new \DateTimeZone('Europe/Berlin'));

        return $this->db->insert(
            "INSERT INTO bubble_conversation_analytics
             (webapp_id, user_id, session_id, topic, model_used, model_tier,
              tokens_input, tokens_output, api_cost_eur, credits_charged,
              cache_hit, response_ms, quality_score, hour_of_day, day_of_week, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [
                $webappId, $userId,
                $data['session_id'] ?? null,
                $data['topic'] ?? null,
                $data['model'] ?? 'unknown',
                $data['tier'] ?? 'standard',
                $data['tokens_input'] ?? 0,
                $data['tokens_output'] ?? 0,
                $data['api_cost'] ?? 0,
                $data['credits'] ?? 0,
                ($data['cache_hit'] ?? false) ? 1 : 0,
                $data['response_ms'] ?? 0,
                $data['quality_score'] ?? null,
                (int) $now->format('G'),
                (int) $now->format('w'),
            ]
        );
    }

    /**
     * Dashboard-Daten fuer Admin.
     */
    public function getDashboard(int $webappId, int $days = 30): array
    {
        return [
            'overview'      => $this->getOverview($webappId, $days),
            'topic_heatmap' => $this->getTopicHeatmap($webappId, $days),
            'hourly_peaks'  => $this->getHourlyPeaks($webappId, $days),
            'model_usage'   => $this->getModelUsage($webappId, $days),
            'cost_savings'  => $this->getCostSavings($webappId, $days),
        ];
    }

    private function getOverview(int $wid, int $days): array
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) as total_messages,
                    COUNT(DISTINCT user_id) as unique_users,
                    COALESCE(SUM(credits_charged), 0) as total_credits,
                    COALESCE(SUM(api_cost_eur), 0) as total_api_cost,
                    COALESCE(AVG(response_ms), 0) as avg_response_ms,
                    COALESCE(AVG(quality_score), 0) as avg_quality,
                    SUM(cache_hit) as cache_hits,
                    COALESCE(AVG(tokens_input + tokens_output), 0) as avg_tokens
             FROM bubble_conversation_analytics
             WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$wid, $days]
        );

        $total = (int) ($row->total_messages ?? 0);
        $cacheHits = (int) ($row->cache_hits ?? 0);

        return [
            'total_messages'  => $total,
            'unique_users'    => (int) ($row->unique_users ?? 0),
            'total_credits'   => (int) ($row->total_credits ?? 0),
            'total_api_cost'  => round((float) ($row->total_api_cost ?? 0), 2),
            'avg_response_ms' => round((float) ($row->avg_response_ms ?? 0)),
            'avg_quality'     => round((float) ($row->avg_quality ?? 0), 1),
            'cache_hit_rate'  => $total > 0 ? round($cacheHits / $total * 100, 1) : 0,
            'avg_tokens'      => round((float) ($row->avg_tokens ?? 0)),
        ];
    }

    private function getTopicHeatmap(int $wid, int $days): array
    {
        return $this->db->query(
            "SELECT topic, COUNT(*) as count,
                    ROUND(AVG(quality_score), 1) as avg_quality,
                    SUM(CASE WHEN cache_hit = 1 THEN 1 ELSE 0 END) as cached
             FROM bubble_conversation_analytics
             WHERE webapp_id = ? AND topic IS NOT NULL
               AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY topic ORDER BY count DESC LIMIT 15",
            [$wid, $days]
        );
    }

    private function getHourlyPeaks(int $wid, int $days): array
    {
        $rows = $this->db->query(
            "SELECT hour_of_day, COUNT(*) as count
             FROM bubble_conversation_analytics
             WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY hour_of_day ORDER BY hour_of_day",
            [$wid, $days]
        );

        // 24h-Array mit 0-Defaults
        $hours = array_fill(0, 24, 0);
        foreach ($rows as $r) { $hours[(int) $r->hour_of_day] = (int) $r->count; }
        return $hours;
    }

    private function getModelUsage(int $wid, int $days): array
    {
        return $this->db->query(
            "SELECT model_tier, COUNT(*) as count,
                    COALESCE(SUM(api_cost_eur), 0) as total_cost,
                    COALESCE(AVG(response_ms), 0) as avg_ms
             FROM bubble_conversation_analytics
             WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY model_tier",
            [$wid, $days]
        );
    }

    private function getCostSavings(int $wid, int $days): array
    {
        // Wenn alles Premium waere vs. tatsaechlich
        $row = $this->db->queryOne(
            "SELECT COALESCE(SUM(api_cost_eur), 0) as actual_cost,
                    COALESCE(SUM((tokens_input + tokens_output) / 1000.0 * 0.006), 0) as would_be_cost,
                    SUM(CASE WHEN cache_hit = 1 THEN (tokens_input + tokens_output) / 1000.0 * 0.006 ELSE 0 END) as cache_saved
             FROM bubble_conversation_analytics
             WHERE webapp_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)",
            [$wid, $days]
        );

        $actual = (float) ($row->actual_cost ?? 0);
        $wouldBe = (float) ($row->would_be_cost ?? 0);
        $cacheSaved = (float) ($row->cache_saved ?? 0);

        return [
            'actual_cost_eur'   => round($actual, 2),
            'without_router_eur' => round($wouldBe, 2),
            'router_saved_eur'  => round(max(0, $wouldBe - $actual), 2),
            'cache_saved_eur'   => round($cacheSaved, 2),
            'total_saved_eur'   => round(max(0, $wouldBe - $actual) + $cacheSaved, 2),
            'saving_pct'        => $wouldBe > 0 ? round((1 - $actual / $wouldBe) * 100, 1) : 0,
        ];
    }

    /**
     * Cleanup alte Analytics (> 90 Tage).
     */
    public static function cleanup(): int
    {
        $db = Database::getInstance();
        return $db->execute(
            "DELETE FROM bubble_conversation_analytics WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY)"
        );
    }
}
