<?php
/**
 * ContentSelfReviewer v1.0
 * Step 4: KI bewertet ihr eigenes Ergebnis und iteriert automatisch.
 *
 * Nach jeder Generierung: Score 1-10 auf mehreren Dimensionen.
 * Bei Score < 7: automatische Ueberarbeitung mit konkretem Feedback.
 * Kostet 1 Extra-Credit — spart Muell-Output.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class ContentSelfReviewer
{
    private Database $db;
    private int $webappId;

    public function __construct(int $webappId)
    {
        $this->db = Database::getInstance();
        $this->webappId = $webappId;
    }

    /**
     * Bewertet generierte Kursstruktur.
     * @return array{score: int, passed: bool, feedback: string, improved?: array}
     */
    public function reviewCourseStructure(array $structure, array $context): array
    {
        $prompt = $this->buildReviewPrompt('course_structure', $structure, $context);
        $review = $this->callReview($prompt);

        if (!$review['passed'] && !empty($review['feedback'])) {
            // Auto-Iteration: Struktur verbessern
            $improved = $this->iterateStructure($structure, $review['feedback'], $context);
            if ($improved) {
                $review['improved'] = $improved;
                $review['iterated'] = true;
            }
        }

        $this->logReview('course_structure', $review, $context);
        return $review;
    }

    /**
     * Bewertet generiertes Kurs-/Webinar-Skript.
     */
    public function reviewScript(string $script, string $type, array $context): array
    {
        $prompt = $this->buildReviewPrompt($type . '_script', ['script' => $script], $context);
        $review = $this->callReview($prompt);

        if (!$review['passed'] && !empty($review['feedback'])) {
            $improved = $this->iterateScript($script, $review['feedback'], $type, $context);
            if ($improved) {
                $review['improved_script'] = $improved;
                $review['iterated'] = true;
            }
        }

        $this->logReview($type . '_script', $review, $context);
        return $review;
    }

    /**
     * Bewertet Webinar-Struktur auf Conversion-Tauglichkeit.
     */
    public function reviewWebinarStructure(array $structure, array $context): array
    {
        $prompt = $this->buildReviewPrompt('webinar_structure', $structure, $context);
        $review = $this->callReview($prompt);

        if (!$review['passed'] && !empty($review['feedback'])) {
            $improved = $this->iterateStructure($structure, $review['feedback'], $context);
            if ($improved) {
                $review['improved'] = $improved;
                $review['iterated'] = true;
            }
        }

        $this->logReview('webinar_structure', $review, $context);
        return $review;
    }

    // ═══════════════════════════════════════════════════════════

    private function buildReviewPrompt(string $type, array $content, array $ctx): array
    {
        $criteria = match ($type) {
            'course_structure' => [
                'transformation_clarity' => 'Ist die Transformation von Punkt A zu Punkt B klar erkennbar?',
                'logical_flow' => 'Bauen die Module logisch aufeinander auf? Gibt es Luecken?',
                'micro_results' => 'Hat jedes Modul ein konkretes, messbares Micro-Ergebnis?',
                'mindset_first' => 'Beginnt der Kurs mit einem Mindset-Shift?',
                'actionable' => 'Gibt es genuegend Umsetzungs-Module (nicht nur Theorie)?',
                'audience_fit' => 'Passt Sprache und Tiefe zur Zielgruppe?',
            ],
            'webinar_structure' => [
                'hook_strength' => 'Ist der Hook stark genug um 30 Sek. Aufmerksamkeit zu halten?',
                'belief_shifts' => 'Gibt es echte Belief-Shifts oder nur Information?',
                'story_element' => 'Ist eine persoenliche Story eingebaut die Vertrauen schafft?',
                'offer_stack' => 'Ist das Angebot als Wert-Stack aufgebaut (Wert >> Preis)?',
                'urgency' => 'Gibt es echte Verknappung (nicht nur kuenstlich)?',
                'content_pitch_ratio' => 'Ist das Content:Pitch Verhaeltnis ca. 65:35?',
            ],
            default => [
                'clarity' => 'Ist der Inhalt klar und verstaendlich?',
                'engagement' => 'Ist der Inhalt fesselnd und nicht langweilig?',
                'structure' => 'Ist die Struktur logisch?',
                'actionable' => 'Gibt es klare Handlungsanweisungen?',
                'tone' => 'Passt die Tonalitaet zur Zielgruppe?',
            ],
        };

        $criteriaText = '';
        foreach ($criteria as $key => $question) {
            $criteriaText .= "- {$key}: {$question}\n";
        }

        $contentJson = json_encode($content, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (mb_strlen($contentJson) > 4000) {
            $contentJson = mb_substr($contentJson, 0, 4000) . '... (gekuerzt)';
        }

        $system = "Du bist ein strenger Content-Reviewer. Bewerte den generierten Content.
Sei ehrlich und konstruktiv. Antworte NUR mit validem JSON.";

        $user = "Bewerte diesen generierten Content:

TYP: {$type}
ZIELGRUPPE: " . ($ctx['audience'] ?? 'nicht angegeben') . "
NISCHE: " . ($ctx['niche'] ?? 'nicht angegeben') . "

CONTENT:
{$contentJson}

BEWERTUNGSKRITERIEN:
{$criteriaText}

JSON-FORMAT:
{
  \"scores\": {
    \"kriterium_1\": 8,
    \"kriterium_2\": 6
  },
  \"average_score\": 7.0,
  \"passed\": true,
  \"strengths\": [\"Staerke 1\", \"Staerke 2\"],
  \"weaknesses\": [\"Schwaeche 1\"],
  \"specific_fixes\": [\"Konkreter Fix 1\", \"Konkreter Fix 2\"],
  \"feedback_for_iteration\": \"Konkretes Feedback falls Score < 7\"
}";

        return ['system' => $system, 'user' => $user];
    }

    private function callReview(array $prompt): array
    {
        $providers = $this->resolveProviders();
        foreach ($providers as $p) {
            $result = AiService::callProviderRaw(
                $p['name'], $p['key'], $p['model'],
                $prompt['system'], $prompt['user']
            );

            if (!empty($result['content'])) {
                $parsed = self::parseJson($result['content']);
                if ($parsed) {
                    $score = (float)($parsed['average_score'] ?? 5);
                    return [
                        'score' => $score,
                        'passed' => $score >= 7.0,
                        'scores' => $parsed['scores'] ?? [],
                        'strengths' => $parsed['strengths'] ?? [],
                        'weaknesses' => $parsed['weaknesses'] ?? [],
                        'fixes' => $parsed['specific_fixes'] ?? [],
                        'feedback' => $parsed['feedback_for_iteration'] ?? '',
                        'iterated' => false,
                    ];
                }
            }
        }

        // Fallback: bei API-Fehler durchlassen
        return ['score' => 7, 'passed' => true, 'feedback' => '', 'iterated' => false];
    }

    private function iterateStructure(array $original, string $feedback, array $ctx): ?array
    {
        $system = "Du bist ein Content-Optimierer. Verbessere die Struktur basierend auf dem Feedback.
Behalte alles Gute bei, fixe nur die Schwaechen. Antworte im selben JSON-Format.";

        $user = "ORIGINAL:\n" . json_encode($original, JSON_UNESCAPED_UNICODE)
            . "\n\nFEEDBACK:\n{$feedback}\n\nVerbessere die Struktur. Nur JSON.";

        $providers = $this->resolveProviders();
        foreach ($providers as $p) {
            $result = AiService::callProviderRaw($p['name'], $p['key'], $p['model'], $system, $user);
            if (!empty($result['content'])) {
                $parsed = self::parseJson($result['content']);
                if ($parsed) return $parsed;
            }
        }
        return null;
    }

    private function iterateScript(string $script, string $feedback, string $type, array $ctx): ?string
    {
        $system = "Verbessere dieses {$type}-Skript basierend auf dem Feedback.
Behalte Tonalitaet und Laenge bei. Antworte NUR mit dem verbesserten Skript.";

        $user = "SKRIPT:\n" . mb_substr($script, 0, 3000)
            . "\n\nFEEDBACK:\n{$feedback}\n\nVerbessere das Skript.";

        $providers = $this->resolveProviders();
        foreach ($providers as $p) {
            $result = AiService::callProviderRaw($p['name'], $p['key'], $p['model'], $system, $user);
            if (!empty($result['content'])) return $result['content'];
        }
        return null;
    }

    private function logReview(string $type, array $review, array $ctx): void
    {
        try {
            $this->db->insert(
                "INSERT INTO content_reviews (webapp_id, content_type, score, passed, review_data, created_at)
                 VALUES (?, ?, ?, ?, ?, NOW())",
                [$this->webappId, $type, $review['score'], $review['passed'] ? 1 : 0,
                 json_encode($review, JSON_UNESCAPED_UNICODE)]
            );
        } catch (\Throwable $e) {}
    }

    private function resolveProviders(): array
    {
        $providers = [];
        $slugs = ['gemini' => 'gemini-2.0-flash', 'anthropic' => 'claude-sonnet-4-5-20250929', 'openai' => 'gpt-4o-mini'];
        foreach ($slugs as $slug => $model) {
            $key = IntegrationKeyHelper::getKeySafe($slug, $this->webappId);
            if (!empty($key)) $providers[] = ['name' => $slug, 'key' => $key, 'model' => $model];
        }
        return $providers;
    }

    private static function parseJson(string $content): ?array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($content)));
        $parsed = json_decode($clean, true);
        if (!$parsed && preg_match('/\{[\s\S]*\}/m', $clean, $m)) $parsed = json_decode($m[0], true);
        return $parsed;
    }
}
