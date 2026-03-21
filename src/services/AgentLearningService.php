<?php
/**
 * glulando.de — Agent Learning Service v1.0
 * Lernt Muster aus Coach-Community-Interaktionen:
 * - Admin-Stil (Tonfall, Laenge, Emoji-Nutzung)
 * - Community-Patterns (aktive Zeiten, beliebte Themen)
 * - Member-Verhalten (haeufige Fragen, Engagement-Level)
 * - Produkt-Affinitaet (welche Produkte bei wem funktionieren)
 *
 * Confidence: 0.50 (initial) -> 0.95 (gelernt, >20 Samples)
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class AgentLearningService
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Ein Learning speichern oder aktualisieren.
     * Bei bestehendem Key: Confidence steigt, sample_count++.
     */
    public function observe(int $wid, string $type, string $key, array $value): void
    {
        $existing = $this->db->queryOne(
            "SELECT id, confidence, sample_count, learning_value FROM agent_learnings WHERE webapp_id = ? AND learning_type = ? AND learning_key = ?",
            [$wid, $type, $key]
        );

        if ($existing) {
            $newCount = (int)$existing->sample_count + 1;
            // Confidence steigt asymptotisch: 0.50 -> 0.95
            $newConf = min(0.95, 0.50 + (0.45 * (1 - exp(-0.1 * $newCount))));

            // Merge: neue Value mit bestehender zusammenfuehren
            $oldVal = json_decode($existing->learning_value, true) ?: [];
            $merged = $this->mergeValues($oldVal, $value);

            $this->db->execute(
                "UPDATE agent_learnings SET learning_value = ?, confidence = ?, sample_count = ?, last_observed_at = NOW() WHERE id = ?",
                [json_encode($merged, JSON_UNESCAPED_UNICODE), round($newConf, 2), $newCount, $existing->id]
            );
        } else {
            $this->db->insert(
                "INSERT INTO agent_learnings (webapp_id, learning_type, learning_key, learning_value, confidence, sample_count) VALUES (?, ?, ?, ?, 0.50, 1)",
                [$wid, $type, $key, json_encode($value, JSON_UNESCAPED_UNICODE)]
            );
        }
    }

    /**
     * Learnings fuer den System-Prompt abrufen.
     * Nur Learnings mit Confidence >= minConf.
     */
    public function getPromptBlock(int $wid, float $minConf = 0.65): string
    {
        $rows = $this->db->query(
            "SELECT learning_type, learning_key, learning_value, confidence FROM agent_learnings WHERE webapp_id = ? AND confidence >= ? ORDER BY confidence DESC LIMIT 20",
            [$wid, $minConf]
        );

        if (empty($rows)) return '';

        $lines = ["GELERNTE MUSTER (aus bisherigen Interaktionen):"];
        foreach ($rows as $r) {
            $val = json_decode($r->learning_value, true);
            $summary = is_array($val) ? ($val['summary'] ?? json_encode($val, JSON_UNESCAPED_UNICODE)) : (string)$val;
            $conf = round($r->confidence * 100);
            $lines[] = "- [{$r->learning_type}] {$r->learning_key}: {$summary} ({$conf}% sicher)";
        }

        return implode("\n", $lines);
    }

    /**
     * Admin-Schreibstil aus dessen Nachrichten lernen.
     * Aufgerufen wenn Admin im Feed/Chat schreibt.
     */
    public function learnAdminStyle(int $wid, string $text): void
    {
        $wordCount = str_word_count($text);
        $hasEmoji = (bool) preg_match('/[\x{1F600}-\x{1F64F}\x{1F300}-\x{1F5FF}\x{1F680}-\x{1F6FF}\x{1F900}-\x{1F9FF}]/u', $text);
        $hasQuestion = (bool) preg_match('/\?/', $text);
        $sentenceCount = max(1, preg_match_all('/[.!?]+/', $text));
        $avgSentenceLen = round($wordCount / $sentenceCount);

        // Tonfall-Indikatoren
        $isInformal = (bool) preg_match('/\b(hey|hi|cool|mega|krass|geil|alter|digga|bro)\b/i', $text);
        $isMotivating = (bool) preg_match('/\b(super|toll|grossartig|weiter so|schaff|prima|stark|gut gemacht)\b/i', $text);

        $this->observe($wid, 'admin_style', 'writing_metrics', [
            'avg_word_count' => $wordCount,
            'uses_emoji' => $hasEmoji,
            'asks_questions' => $hasQuestion,
            'avg_sentence_length' => $avgSentenceLen,
            'informal' => $isInformal,
            'motivating' => $isMotivating,
            'summary' => $this->buildStyleSummary($wordCount, $hasEmoji, $isInformal, $isMotivating),
        ]);
    }

    /**
     * Community-Pattern: beliebte Themen tracken.
     */
    public function learnTopicPopularity(int $wid, string $topic): void
    {
        $this->observe($wid, 'community_pattern', 'popular_topic_' . mb_substr($topic, 0, 50), [
            'topic' => $topic,
            'summary' => "Haeufig gefragtes Thema: {$topic}",
        ]);
    }

    /**
     * Member-Verhalten: Engagement-Level tracken.
     */
    public function learnMemberEngagement(int $wid, int $userId, string $action): void
    {
        $key = "member_{$userId}_engagement";
        $this->observe($wid, 'member_behavior', $key, [
            'last_action' => $action,
            'summary' => "Member aktiv: {$action}",
        ]);
    }

    /**
     * Produkt-Affinitaet: welche Empfehlungen funktionieren.
     */
    public function learnProductAffinity(int $wid, int $productId, bool $clicked): void
    {
        $key = "product_{$productId}_affinity";
        $action = $clicked ? 'geklickt' : 'ignoriert';
        $this->observe($wid, 'product_affinity', $key, [
            'product_id' => $productId,
            'last_reaction' => $action,
            'summary' => "Produkt #{$productId}: {$action}",
        ]);
    }

    /** Merge alte + neue Values intelligent */
    private function mergeValues(array $old, array $new): array
    {
        foreach ($new as $k => $v) {
            if ($k === 'summary') {
                $old[$k] = $v; // Summary immer ueberschreiben
            } elseif (is_numeric($v) && isset($old[$k]) && is_numeric($old[$k])) {
                // Running average
                $old[$k] = round(($old[$k] + $v) / 2, 1);
            } else {
                $old[$k] = $v;
            }
        }
        return $old;
    }

    /** Stil-Summary generieren */
    private function buildStyleSummary(int $words, bool $emoji, bool $informal, bool $motivating): string
    {
        $parts = [];
        if ($words < 30) $parts[] = 'kurze Nachrichten';
        elseif ($words > 100) $parts[] = 'ausfuehrliche Nachrichten';
        else $parts[] = 'mittellange Nachrichten';

        if ($emoji) $parts[] = 'nutzt Emoji';
        if ($informal) $parts[] = 'informeller Ton';
        if ($motivating) $parts[] = 'motivierender Stil';

        return 'Admin-Stil: ' . implode(', ', $parts);
    }
}
