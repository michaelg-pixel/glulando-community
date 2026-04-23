<?php
/**
 * glulando.de — QueryIntentClassifier v1.0
 *
 * Erkennt SEMANTISCH (nicht per Keywords) ob eine Community-Frage:
 *  - platform_meta      = User fragt nach DIESER Plattform / diesem Tool / Features / Preise
 *  - general_expertise  = User fragt nach Fachwissen (SEO, Ads, Content, Mindset etc.)
 *  - hybrid             = Beides (z.B. "Wie nutze ich euer Tool fuer SEO?")
 *
 * Provider-agnostisch ueber AiService (Gemini, OpenAI, DeepSeek, Claude, Mistral, Groq).
 *
 * Verhindert Halluzinationen: Expert-Agents antworten nicht mehr mit generischen
 * E-Mail-Marketing-Tipps auf Plattform-Fragen.
 */

namespace Glulando\Services;

class QueryIntentClassifier
{
    /** In-Memory-Cache pro Cron-Laufzeit (gleiche Frage = 1 Call) */
    private static array $cache = [];

    private const VALID_INTENTS = ['platform_meta', 'general_expertise', 'hybrid'];

    /**
     * Klassifiziert eine Frage.
     *
     * @return array{intent: string, confidence: float, reasoning: string}
     */
    public function classify(int $webappId, string $question): array
    {
        $question = trim($question);
        if ($question === '') {
            return $this->fallback('Leere Frage');
        }

        $cacheKey = "w{$webappId}:" . md5(mb_strtolower($question));
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        try {
            $ai     = new AiService();
            $model  = $ai->resolveModel($webappId, 'classifier'); // Fallback auf coaching
            $system = $this->buildSystemPrompt();
            $user   = "Frage des Community-Members:\n\"" . mb_substr($question, 0, 1500) . "\"\n\nAntworte NUR mit JSON.";

            $response = $ai->chat($system, [['role' => 'user', 'content' => $user]], $model, $webappId, 0.1, 200);
            $result   = $this->parseResponse($response['content'] ?? '');

            self::$cache[$cacheKey] = $result;
            return $result;

        } catch (\Throwable $e) {
            error_log("[QueryIntentClassifier] " . $e->getMessage());
            return $this->fallback('Classifier-Fehler: ' . $e->getMessage());
        }
    }

    private function buildSystemPrompt(): string
    {
        return <<<'PROMPT'
Du bist ein Intent-Klassifikator fuer eine Coaching-Community-Plattform.

Analysiere die Frage des Members und bestimme, WORAUF sie sich bezieht:

1. "platform_meta" = Member fragt nach DIESER Plattform / diesem Tool / dieser Software,
   das er gerade benutzt. Typische Indikatoren:
   - "die Plattform", "dieses Tool", "das System", "hier", "eure Software"
   - "Was kostet es?", "Welche Features gibt es?", "Wie funktioniert es?"
   - "Wenn ich mich anmelde, was bekomme ich?"
   - "Wie sind die Limits?", "Gibt es einen Testzeitraum?"
   - Fragen zur Registrierung, zu Abos, zu Preisen, zu Feature-Verfuegbarkeit

2. "general_expertise" = Member fragt nach FACHWISSEN zu einem Themengebiet
   (SEO, Ads, Copywriting, Mindset, Sales, Content, etc.), unabhaengig
   von einer konkreten Plattform. Typische Indikatoren:
   - "Wie schreibe ich einen guten Call-to-Action?"
   - "Welche SEO-Tools empfehlt ihr?" (externe Empfehlung gesucht)
   - "Was macht man bei niedriger CTR?"
   - "Wie baue ich einen E-Mail-Funnel auf?" (Konzept, nicht Tool)

3. "hybrid" = Beides gemischt, z.B.:
   - "Wie nutze ich die KI hier fuer meine SEO-Texte?"
   - "Funktioniert der Funnel-Builder auch fuer Ads-Landingpages?"

WICHTIG:
- Achte auf Kontext: "Wenn ich die KI-Plattform selbst nutzen will, was bekomme ich?"
  → platform_meta (fragt nach DIESEM Tool, nicht nach KI-Plattformen allgemein)
- "Kennt jemand gute E-Mail-Plattformen?" → general_expertise (externe Frage)
- Unklare Faelle → "hybrid" mit niedriger confidence

AUSGABE (NUR dieses JSON, nichts anderes, KEIN Markdown, KEINE Code-Fences):
{"intent":"platform_meta|general_expertise|hybrid","confidence":0.0-1.0,"reasoning":"kurzer Grund (max 15 Woerter)"}
PROMPT;
    }

    /**
     * Parst die KI-Antwort robust (verschiedene Provider liefern leicht unterschiedliche Formate).
     */
    private function parseResponse(string $raw): array
    {
        $raw = trim($raw);

        // Markdown-Fences entfernen falls vorhanden
        $raw = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $raw);
        $raw = trim($raw);

        // JSON extrahieren (erstes {...})
        if (preg_match('/\{.*\}/s', $raw, $m)) {
            $raw = $m[0];
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['intent'])) {
            return $this->fallback('JSON-Parse fehlgeschlagen');
        }

        $intent = strtolower(trim((string)$data['intent']));
        if (!in_array($intent, self::VALID_INTENTS, true)) {
            return $this->fallback('Unbekanntes Intent: ' . $intent);
        }

        $confidence = isset($data['confidence']) ? (float)$data['confidence'] : 0.5;
        $confidence = max(0.0, min(1.0, $confidence));

        $reasoning = isset($data['reasoning']) ? mb_substr((string)$data['reasoning'], 0, 200) : '';

        return [
            'intent'     => $intent,
            'confidence' => round($confidence, 2),
            'reasoning'  => $reasoning,
        ];
    }

    /**
     * Safe Fallback: Bei jedem Problem → general_expertise mit niedriger Confidence.
     * So verhaelt sich das System wie VORHER (kein Regressions-Risiko bei Classifier-Ausfall).
     */
    private function fallback(string $reason): array
    {
        return [
            'intent'     => 'general_expertise',
            'confidence' => 0.3,
            'reasoning'  => 'Fallback: ' . $reason,
        ];
    }

    /** Fuer Tests */
    public static function clearCache(): void
    {
        self::$cache = [];
    }
}
