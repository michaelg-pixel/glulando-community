<?php
/**
 * glulando.de — Bubble Pipeline v1.1
 * v1.1: FIX — Cache-Hit kostet trotzdem Credits (reduziert, nicht gratis!)
 *       FIX — Budget-Limit auf 80 statt 50 (Power-User nicht ausbremsen)
 *
 * PRE-PIPELINE:  Guard -> Cache (MIT Credits!) -> Budget -> ModelRouter -> Reminder
 * POST-PIPELINE: Analytics -> Quality -> KnowledgeGap -> Cache-Store -> Handoff
 */

namespace Glulando\Services;

class BubblePipeline
{
    private BubbleGuardService $guard;
    private SemanticCacheService $cache;
    private BubbleFeedbackService $feedback;
    private ConversationAnalyticsService $analytics;

    private float $startTime;

    public function __construct()
    {
        $this->guard = new BubbleGuardService();
        $this->cache = new SemanticCacheService();
        $this->feedback = new BubbleFeedbackService();
        $this->analytics = new ConversationAnalyticsService();
        $this->startTime = microtime(true);
    }

    /**
     * PRE-PIPELINE: Vor dem KI-Call.
     *
     * WICHTIG: Cache-Hits kosten trotzdem Credits!
     * Grund: Der User bekommt eine vollwertige Antwort.
     * Wir sparen API-Kosten = hoeherer Gewinn, nicht weniger Umsatz.
     *
     * @return array{proceed: bool, ...extra_data}
     */
    public function pre(int $userId, int $webappId, string $message, array $options = []): array
    {
        $this->startTime = microtime(true);
        $result = ['proceed' => true, 'warnings' => []];

        // ══ 1. GUARD RAILS ══
        $guardCheck = $this->guard->check($userId, $webappId, $message);
        if (!$guardCheck['allowed']) {
            return [
                'proceed'  => false,
                'blocked'  => true,
                'reply'    => $guardCheck['reply'] ?? 'Nachricht konnte nicht verarbeitet werden.',
                'reason'   => $guardCheck['violation'] ?? 'guard',
            ];
        }
        if (!empty($guardCheck['warning'])) {
            $result['warnings'][] = $guardCheck['warning'];
            $result['guard_warning'] = $guardCheck['warning'];
        }

        // ══ 2. SEMANTIC CACHE (VOR Budget — Cache-Hit kostet trotzdem!) ══
        $cached = $this->cache->lookup($webappId, $message);
        if ($cached) {
            $elapsed = round((microtime(true) - $this->startTime) * 1000);

            // ═══ KRITISCH: Cache-Hit = Credits werden trotzdem berechnet! ═══
            // Der User bekommt eine Antwort → er muss zahlen.
            // Der Unterschied: WIR haben 0 API-Kosten → 100% Marge auf Cache-Hits.
            // Das ist der Sinn des Caches: Nicht dem User schenken, sondern UNSERE Kosten senken.

            $sessionId = $options['session_id'] ?? null;

            $this->analytics->log($webappId, $userId, [
                'session_id'  => $sessionId,
                'topic'       => $options['topic'] ?? null,
                'model'       => $cached['model'],
                'tier'        => 'cached',
                'tokens_input' => 0, 'tokens_output' => 0,
                'api_cost'    => 0,
                'credits'     => 1, // Credit wird trotzdem berechnet
                'cache_hit'   => true,
                'response_ms' => $elapsed,
                'quality_score' => null,
            ]);

            return [
                'proceed'       => false,
                'cached'        => true,
                'reply'         => $cached['answer'],
                'model'         => $cached['model'],
                'tokens_saved'  => $cached['tokens_saved'],
                'cache_id'      => $cached['cache_id'],
                'response_ms'   => $elapsed,
                'charge_credits' => true,  // Signal an Controller: Credits abziehen!
                'credit_cost'   => 1,      // Voller Preis — wir sparen nur API-Kosten
            ];
        }

        // ══ 3. TOKEN BUDGET ══
        $creditCost = $options['credit_cost'] ?? 1;
        $sessionId = $options['session_id'] ?? null;
        $budgetCheck = $this->guard->checkBudget($userId, $webappId, $creditCost, $sessionId);
        if (!$budgetCheck['allowed']) {
            return [
                'proceed'  => false,
                'blocked'  => true,
                'reply'    => $budgetCheck['reply'] ?? 'Budget-Limit erreicht.',
                'reason'   => 'budget',
                'budget'   => $budgetCheck,
            ];
        }
        if (!empty($budgetCheck['warning'])) {
            $result['warnings'][] = $budgetCheck['warning'];
            $result['budget_warning'] = $budgetCheck['warning'];
        }
        $result['budget'] = $budgetCheck;

        // ══ 4. SMART MODEL ROUTER ══
        $userRole = $options['user_role'] ?? 'member';
        $routeResult = SmartModelRouter::route($message, $userRole, [
            'has_rag' => $options['has_rag'] ?? false,
        ]);
        $result['model_route'] = $routeResult;

        // ══ 5. SCHEDULED MESSAGE CHECK ══
        if (BubbleGuardService::isReminderRequest($message)) {
            $reminder = $this->guard->scheduleReminder($userId, $webappId, $message);
            if ($reminder) {
                $result['reminder'] = $reminder;
                $result['inject_context'] = "Der User hat eine Erinnerung angefragt. "
                    . "Bestaetigung: Erinnerung fuer '{$reminder['text']}' ist gesetzt ({$reminder['label']}). "
                    . "Bestaetie das freundlich und kurz.";
            }
        }

        return $result;
    }

    /**
     * POST-PIPELINE: Nach dem KI-Call.
     */
    public function post(int $userId, int $webappId, string $question, string $response, array $meta = []): array
    {
        $elapsed = round((microtime(true) - $this->startTime) * 1000);
        $result = [];

        // ══ 1. QUALITY SCORE ══
        $qualityScore = BubbleFeedbackService::scoreResponse(
            $response, $question, $meta['rag_used'] ?? false
        );
        $result['quality_score'] = $qualityScore;

        // ══ 2. ANALYTICS ══
        $tier = $meta['tier'] ?? 'standard';
        $tokensUsed = $meta['tokens_used'] ?? 0;
        $analyticsId = $this->analytics->log($webappId, $userId, [
            'session_id'    => $meta['session_id'] ?? null,
            'topic'         => $meta['topic'] ?? null,
            'model'         => $meta['model'] ?? 'unknown',
            'tier'          => $tier,
            'tokens_input'  => $meta['tokens_input'] ?? 0,
            'tokens_output' => $meta['tokens_output'] ?? $tokensUsed,
            'api_cost'      => SmartModelRouter::getCostEstimate($tier) * ($tokensUsed / 1000),
            'credits'       => $meta['credits_charged'] ?? 0,
            'cache_hit'     => false,
            'response_ms'   => $elapsed,
            'quality_score'  => $qualityScore,
        ]);
        $result['analytics_id'] = $analyticsId;

        // ══ 3. KNOWLEDGE GAP ══
        $ragScore = $meta['rag_max_score'] ?? 1.0;
        $ragChunks = $meta['rag_chunks'] ?? 3;
        if ($ragScore < 0.5 || $ragChunks < 3) {
            $this->feedback->logKnowledgeGap(
                $webappId, $question, $ragScore, $ragChunks, $meta['topic'] ?? null
            );
            $result['knowledge_gap'] = true;
        }

        // ══ 4. CACHE STORE (nur bei gutem Score) ══
        if ($qualityScore >= 3 && mb_strlen($response) > 50) {
            $this->cache->store(
                $webappId, $question, $response,
                $meta['model'] ?? 'unknown', $tokensUsed,
                $meta['rag_sources'] ?? null
            );
            $result['cached'] = true;
        }

        $result['response_ms'] = $elapsed;
        return $result;
    }

    /**
     * Feedback verarbeiten.
     */
    public function handleFeedback(int $webappId, int $userId, string $rating, array $meta = []): void
    {
        $this->feedback->saveFeedback(
            $webappId, $userId, $rating,
            $meta['message_id'] ?? null,
            $meta['session_id'] ?? null,
            $meta['reason'] ?? null,
            $meta['ai_excerpt'] ?? null,
            $meta['user_question'] ?? null,
            $meta['topic'] ?? null
        );

        if ($rating === 'down' && !empty($meta['cache_id'])) {
            $this->cache->invalidateById($meta['cache_id']);
        }
    }

    /**
     * Warning-Block fuer System-Prompt.
     */
    public static function buildWarningBlock(array $preResult): string
    {
        $lines = [];
        if (!empty($preResult['guard_warning'])) $lines[] = "WARNUNG: " . $preResult['guard_warning'];
        if (!empty($preResult['budget_warning'])) $lines[] = $preResult['budget_warning'];
        if (!empty($preResult['inject_context'])) $lines[] = $preResult['inject_context'];
        return empty($lines) ? '' : implode("\n", $lines);
    }
}
