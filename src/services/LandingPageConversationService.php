<?php
/**
 * glulando.de — Landing Page Conversation Service v1.0
 * KI-gesteuerter Konversations-Layer fuer den Wizard.
 * Interpretiert freien Text, hilft bei Unsicherheit, beantwortet Fragen.
 */
namespace Glulando\Services;

class LandingPageConversationService
{
    private AiService $ai;

    public function __construct(AiService $ai) { $this->ai = $ai; }

    /**
     * Interpretiert User-Nachricht im Kontext der aktuellen Wizard-Phase.
     * @return array{intent: string, value: string, reply: string}
     *   intent: answer|uncertain|question|skip|back
     */
    public function interpret(string $phase, string $message, array $state, int $wid): array
    {
        $ctx = json_encode([
            'phase' => $phase, 'page_type' => $state['page_type'] ?? '',
            'topic' => $state['topic'] ?? '', 'audience' => $state['audience'] ?? ''
        ], JSON_UNESCAPED_UNICODE);

        $phaseDesc = match($phase) {
            'topic'     => 'Welches Produkt/Angebot soll die Landing Page bewerben?',
            'audience'  => 'Wer ist die Zielgruppe fuer das Angebot?',
            'content'   => 'Vorteile, Pain Points und USP des Angebots beschreiben',
            'trust'     => 'Social Proof, Testimonials oder Vertrauenselemente',
            'reference' => 'Referenz-Webseite oder gewuenschter Stil',
            default     => "Wizard-Schritt: {$phase}",
        };

        $prompt = <<<P
Du bist ein freundlicher Landing-Page-Coach im Wizard.
Aktueller Schritt: "{$phaseDesc}"
Bisheriger Kontext: {$ctx}
User schreibt: "{$message}"

Klassifiziere die Nachricht UND antworte dem User. Antworte NUR mit JSON:
{"intent":"answer|uncertain|question|skip|back","value":"extrahierter Kerninhalt wenn intent=answer","reply":"deine hilfreiche Antwort"}

REGELN:
- "answer": User gibt eine KLARE Antwort → "value" = Kern der Antwort (kurz, praezise)
- "uncertain": User ist unsicher, hat keine Idee, sagt "weiss nicht", "keine Ahnung", "hilf mir" etc.
  → "reply" = motivierende Antwort mit 3-4 KONKRETEN, sofort uebernehmbare Vorschlaegen
- "question": User stellt eine Frage → "reply" = hilfreiche Antwort auf die Frage
- "skip": User will ueberspringen ("egal", "weiter", "skip")
- "back": User will zurueck ("zurueck", "vorheriger schritt")
- "reply": IMMER Deutsch, freundlich, motivierend, mit Emojis
- Bei "uncertain": Vorschlaege als nummerierte Liste, jeder Vorschlag konkret und uebernehmbar
P;

        try {
            $r = $this->ai->chat(
                'Intent-Classifier und Coach. Antworte NUR mit validem JSON. Kein Markdown.',
                [['role' => 'user', 'content' => $prompt]],
                '', $wid, 0.7, 500
            );
            $p = $this->pj($r['content'] ?? '');
            if ($p && isset($p['intent'])) return $p;
        } catch (\Throwable $e) {
            error_log("ConversationService interpret error: " . $e->getMessage());
        }

        return ['intent' => 'answer', 'value' => $message, 'reply' => ''];
    }

    /**
     * Generiert kreative Vorschlaege wenn User komplett blank ist (Fallback fuer uncertain)
     */
    public function brainstorm(string $phase, array $state, int $wid): string
    {
        $prompts = [
            'topic'    => "Schlage 5 konkrete digitale Produkt-Ideen vor die 2025/2026 gut funktionieren (Mix: Online-Kurs, E-Book, Template-Paket, Coaching-Programm, Tool). Nummerierte Liste, je 1 Satz.",
            'audience' => "Fuer das Angebot \"{$state['topic']}\": Schlage 4 spezifische Zielgruppen vor mit je einem konkreten Schmerzpunkt. Format: Emoji + Zielgruppe: Schmerzpunkt.",
            'content'  => "Fuer \"{$state['topic']}\" (Zielgruppe: {$state['audience']}): Erstelle 3 verschiedene Blickwinkel. Jeder mit: 1 Headline-Idee, 1 Hauptvorteil, 1 Vorher-Nachher-Transformation.",
            'trust'    => "Fuer \"{$state['topic']}\": 3 Social-Proof-Strategien die auch OHNE echte Testimonials funktionieren (z.B. Zahlen, Garantie, Methoden-Beweis, Ergebnisse).",
        ];

        $p = $prompts[$phase] ?? "Hilf dem User beim Schritt '{$phase}' mit konkreten Vorschlaegen. Kontext: " . json_encode($state, JSON_UNESCAPED_UNICODE);

        try {
            $r = $this->ai->chat(
                'Marketing-Coach. Deutsch. Motivierend. Emojis. Konkrete, sofort nutzbare Vorschlaege.',
                [['role' => 'user', 'content' => $p]],
                '', $wid, 0.9, 600
            );
            return $r['content'] ?? 'Schreib einfach ein Stichwort und ich helfe dir weiter! 🚀';
        } catch (\Throwable $e) {
            return "Kein Problem! 💡 Schreib einfach ein Stichwort — egal wie vage — und ich mache dir Vorschlaege daraus! 🚀";
        }
    }

    private function pj(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', trim($c));
        $c = preg_replace('/\s*```$/m', '', $c);
        $p = json_decode($c, true);
        if (!$p && preg_match('/[\[\{][\s\S]*[\]\}]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
